<?php

namespace App\Fleet;

use App\Models\Site;
use App\Models\Update;
use Closure;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * The promise of the app: check, back up, update, check again, and put the old
 * version back when something is wrong.
 */
class Updater
{
    private const BACKUP_FOLDER = '.wp-fleet-backups';

    public function __construct(private readonly ShellFactory $shells, private readonly PageCheck $pages) {}

    public function update(Update $update): void
    {
        $site = $update->site;
        $shell = $this->shells->for($site);
        $wp = new WpCli($shell, $site);
        $update->update(['status' => Update::RUNNING, 'started_at' => now()]);

        // Until the update starts, any problem just stops the run: the site is untouched.
        try {
            $before = $this->step($update, 'Check the site before', function () use ($site, $wp) {
                $before = $this->pages->run($site);
                $wp->boots();

                return [$before, 'All pages work.'];
            });
            $this->step($update, 'Back up', fn () => [null, $this->backUp($update, $shell, $wp)]);
        } catch (\Throwable $e) {
            $this->finish($update, Update::FAILED, 'Stopped before changing anything. '.$this->explain($e));

            return;
        }

        try {
            $this->step($update, 'Update', function () use ($update, $wp) {
                $wp->update($update->type, $update->slug);
                $version = $wp->version($update->type, $update->slug);
                if ($version === $update->from_version) {
                    throw new FleetException("The version is still {$version}: WordPress did not install the update.");
                }
                $update->update(['to_version' => $version]);

                return [null, "Now on {$version}."];
            });
            $this->step($update, 'Check the site after', function () use ($site, $wp, $before) {
                Sleep::for(config('fleet.settle_seconds'))->seconds();
                $this->pages->run($site, $before);
                $wp->boots();

                return [null, 'All pages still work.'];
            });
        } catch (\Throwable $e) {
            $this->restore($update, $shell, $wp, $site->restore_database, $this->explain($e), $before);

            return;
        }

        $this->finish($update, Update::SUCCEEDED);
        $this->pruneBackups($site, $shell);
    }

    /** A rollback asked for by a person, after the update was finished. */
    public function rollBack(Update $update, bool $withDatabase): void
    {
        $shell = $this->shells->for($update->site);
        $update->update(['status' => Update::RUNNING]);
        $this->restore($update, $shell, new WpCli($shell, $update->site), $withDatabase, null);
    }

    private function backUp(Update $update, Shell $shell, WpCli $wp): string
    {
        $site = $update->site;
        $update->update(['from_version' => $wp->version($update->type, $update->slug)]);

        $target = $this->findTarget($update, $shell, $wp);
        $home = $this->must($shell, ['printenv', 'HOME']);
        if (! str_starts_with($home, '/') || str_starts_with($home.'/', rtrim($site->wp_path, '/').'/')) {
            // The database copy holds personal data. Never put it where a browser could reach it.
            throw new FleetException("The home folder of {$site->ssh_user} ({$home}) is inside the website, so backups there would be public.");
        }
        $root = rtrim($home, '/').'/'.self::BACKUP_FOLDER;
        $folder = "{$root}/update-{$update->id}-".Str::lower(Str::random(8));

        $this->must($shell, ['mkdir', '-p', '-m', '700', $root]);
        $this->must($shell, ['mkdir', '-m', '700', $folder]);
        $this->must($shell, ['tar', '-czf', "{$folder}/files.tar.gz", '-C', dirname($target), '--', basename($target)], 300);
        $this->must($shell, ['tar', '-tzf', "{$folder}/files.tar.gz"], 120); // a backup that cannot be read is no backup
        $wp->exportDatabase("{$folder}/database.sql");
        $update->update(['target_path' => $target, 'backup_path' => $folder]);

        return "Files and database saved in {$folder}";
    }

    private function findTarget(Update $update, Shell $shell, WpCli $wp): string
    {
        if (! WpCli::isSafeSlug($update->slug)) {
            throw new FleetException('This name cannot be used safely as a folder.');
        }
        $path = $wp->directory($update->type).'/'.$update->slug;

        // A linked folder is usually somebody's source code. WordPress would delete it.
        if ($shell->run(['test', '-L', $path])->ok()) {
            throw new FleetException("{$path} is a link to another folder. Updating it would delete the files it points to.");
        }
        if ($shell->run(['test', '-d', $path])->ok()) {
            return $path;
        }
        if ($update->type === 'plugin' && $shell->run(['test', '-f', "{$path}.php"])->ok()) {
            return "{$path}.php"; // a plugin made of a single file, like Hello Dolly
        }
        throw new FleetException("{$path} was not found.");
    }

    /** @param array<string, bool>|null $before */
    private function restore(Update $update, Shell $shell, WpCli $wp, bool $withDatabase, ?string $reason, ?array $before = null): void
    {
        try {
            $this->step($update, 'Roll back', function () use ($update, $shell, $wp, $withDatabase) {
                $this->restoreFiles($update, $shell);
                if ($withDatabase) {
                    $wp->importDatabase("{$update->backup_path}/database.sql");
                }
                $version = $wp->version($update->type, $update->slug);
                if ($version !== $update->from_version) {
                    throw new FleetException("Expected version {$update->from_version} but found {$version}.");
                }

                return [null, "Back on {$version}".($withDatabase ? ', database restored too.' : '.')];
            });
            $this->step($update, 'Check the site after the rollback', function () use ($update, $wp, $before) {
                Sleep::for(config('fleet.settle_seconds'))->seconds();
                $this->pages->run($update->site, $before);
                $wp->boots();

                return [null, 'All pages work again.'];
            });
        } catch (\Throwable $e) {
            $this->finish($update, Update::ROLLBACK_FAILED, trim("{$reason} The rollback did not fix the site: {$this->explain($e)} Backup: {$update->backup_path}"));

            return;
        }

        $this->finish($update, Update::ROLLED_BACK, $reason);
    }

    private function restoreFiles(Update $update, Shell $shell): void
    {
        $folder = $update->backup_path;
        $target = $update->target_path;
        $id = Str::lower(Str::random(6));

        // Unpack first: if that fails, the files on the site have not been touched.
        $this->must($shell, ['mkdir', "{$folder}/old-{$id}"]);
        $this->must($shell, ['tar', '-xzf', "{$folder}/files.tar.gz", '-C', "{$folder}/old-{$id}"], 300);
        if ($shell->run(['test', '-e', $target])->ok()) {
            $this->must($shell, ['mv', $target, "{$folder}/replaced-{$id}"], 300);
        }
        $this->must($shell, ['mv', "{$folder}/old-{$id}/".basename($target), $target], 300);

        // WordPress leaves this file when an update crashes, and then every page says "maintenance".
        $this->must($shell, ['rm', '-f', rtrim($update->site->wp_path, '/').'/.maintenance']);
    }

    private function pruneBackups(Site $site, Shell $shell): void
    {
        $old = $site->updates()->whereNotNull('backup_path')
            ->whereIn('status', [Update::SUCCEEDED, Update::ROLLED_BACK])
            ->latest('id')->get()->skip(config('fleet.keep_backups'));

        foreach ($old as $update) {
            try {
                // The only recursive delete in the app, so the path is checked in full.
                if (preg_match('~\A/[^\0]*/'.preg_quote(self::BACKUP_FOLDER).'/update-'.$update->id.'-[a-z0-9]{8}\z~', $update->backup_path)) {
                    $this->must($shell, ['rm', '-rf', '--', $update->backup_path], 120);
                    $update->update(['backup_path' => null]);
                }
            } catch (\Throwable $e) {
                report($e); // the update itself went well
            }
        }
    }

    /** @param Closure(): array{mixed, string} $work returns a value and a line for the report */
    private function step(Update $update, string $name, Closure $work): mixed
    {
        $steps = $update->steps;
        $index = count($steps);
        $save = function (string $status, ?string $detail = null) use ($update, &$steps, $index, $name) {
            $steps[$index] = [
                'name' => $name, 'status' => $status, 'detail' => $detail,
                'started_at' => $steps[$index]['started_at'] ?? now()->toIso8601String(),
                'finished_at' => $status === 'running' ? null : now()->toIso8601String(),
            ];
            $update->update(['steps' => $steps]);
        };

        $save('running');
        try {
            [$value, $detail] = $work();
        } catch (\Throwable $e) {
            $save('failed', $this->explain($e));
            throw $e;
        }
        $save('done', $detail);

        return $value;
    }

    private function finish(Update $update, string $status, ?string $error = null): void
    {
        $update->update(['status' => $status, 'error' => $error, 'finished_at' => now()]);
        $result = match ($status) {
            Update::SUCCEEDED => "updated from {$update->from_version} to {$update->to_version}",
            Update::ROLLED_BACK => "rolled back to {$update->from_version}",
            Update::ROLLBACK_FAILED => 'rollback failed, the site needs attention',
            default => 'update stopped, nothing changed',
        };
        $update->site->log("{$update->name}: {$result}", $update->user_id);
    }

    /** @param list<string> $command */
    private function must(Shell $shell, array $command, int $timeout = 60): string
    {
        $result = $shell->run($command, $timeout);
        if (! $result->ok()) {
            throw new FleetException("{$command[0]}: ".$result->message());
        }

        return trim($result->output);
    }

    private function explain(\Throwable $e): string
    {
        if ($e instanceof FleetException) {
            return $e->getMessage();
        }
        report($e);

        return 'Unexpected error, see the application log.';
    }
}
