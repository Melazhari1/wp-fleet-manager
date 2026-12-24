<?php

namespace Tests\Feature;

use App\Fleet\ShellFactory;
use App\Fleet\SiteSync;
use App\Fleet\Updater;
use App\Jobs\RunUpdate;
use App\Models\Site;
use App\Models\Update;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Fakes\FakeServer;
use Tests\TestCase;

class UpdaterTest extends TestCase
{
    use RefreshDatabase;

    private const GOOD = '<html><body>Fresh bread</body></html>';

    private FakeServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        Http::preventStrayRequests();
        config(['fleet.check_attempts' => 1]);
        $this->server = new FakeServer;
        $this->app->instance(ShellFactory::class, $this->server);
    }

    /** The page depends on the installed version, like on a real site. */
    private function pages(mixed $onNew = self::GOOD, int $newStatus = 200): void
    {
        Http::fake(fn () => $this->server->version === '1.0' ? Http::response(self::GOOD) : Http::response($onNew, $newStatus));
    }

    private function runUpdate(array $site = []): Update
    {
        $update = Site::factory()->create($site)->updates()->create(['type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop']);
        app(Updater::class)->update($update);

        return $update->refresh();
    }

    public function test_a_good_update_is_backed_up_first_and_kept(): void
    {
        $this->pages();
        $update = $this->runUpdate();

        $this->assertSame(Update::SUCCEEDED, $update->status);
        $this->assertSame(['1.0', '2.0'], [$update->from_version, $update->to_version]);
        $order = array_keys(array_filter($this->server->commands, fn ($line) => preg_match('/^tar -czf|db export|plugin update/', $line)));
        $this->assertStringContainsString('tar -czf', $this->server->commands[$order[0]]);
        $this->assertStringContainsString('db export', $this->server->commands[$order[1]]);
        $this->assertStringContainsString('plugin update shop', $this->server->commands[$order[2]]);
        $this->assertFalse($this->server->ran('mv '));
    }

    public function test_a_broken_page_brings_the_old_version_back(): void
    {
        $this->pages('Error', 500);
        $update = $this->runUpdate();

        $this->assertSame(Update::ROLLED_BACK, $update->status);
        $this->assertSame('1.0', $this->server->version);
        $this->assertStringContainsString('error 500', $update->error);
        $this->assertTrue($this->server->ran('rm -f /home/deploy/www/.maintenance'));
        $this->assertFalse($this->server->ran('db import'), 'The database must not be restored unless the site asks for it.');
    }

    public function test_the_database_is_restored_when_the_site_asks_for_it(): void
    {
        $this->pages('Error', 500);
        $this->runUpdate(['restore_database' => true]);

        $this->assertTrue($this->server->ran('db import'));
    }

    public function test_a_page_cut_short_counts_as_broken_even_with_status_200(): void
    {
        $this->pages('<html><body>Fresh bre');

        $this->assertSame(Update::ROLLED_BACK, $this->runUpdate()->status);
    }

    public function test_missing_expected_text_counts_as_broken(): void
    {
        $this->pages('<html><body>Hello world</body></html>');

        $this->assertSame(Update::ROLLED_BACK, $this->runUpdate(['expected_text' => 'Fresh bread'])->status);
    }

    public function test_an_update_command_that_fails_is_rolled_back(): void
    {
        $this->pages();
        $this->server->failOn = 'plugin update';

        $this->assertSame(Update::ROLLED_BACK, $this->runUpdate()->status);
    }

    public function test_an_update_that_installs_nothing_is_not_called_a_success(): void
    {
        $this->pages();
        $this->server->versionAfterUpdate = '1.0';

        $this->assertStringContainsString('did not install', $this->runUpdate()->error);
    }

    public function test_a_site_that_is_already_broken_is_not_touched(): void
    {
        Http::fake(['*' => Http::response('Error', 500)]);
        $update = $this->runUpdate();

        $this->assertSame(Update::FAILED, $update->status);
        $this->assertSame([], $this->server->commands);
    }

    public function test_nothing_is_updated_without_a_backup(): void
    {
        $this->pages();
        foreach (['tar -czf', 'tar -tzf', 'db export'] as $command) {
            $this->server->failOn = $command;
            $this->assertSame(Update::FAILED, $this->runUpdate()->status);
        }
        $this->assertFalse($this->server->ran('plugin update'));
    }

    public function test_a_linked_plugin_folder_is_refused(): void
    {
        $this->pages();
        $this->server->linked = true;
        $update = $this->runUpdate();

        $this->assertSame(Update::FAILED, $update->status);
        $this->assertFalse($this->server->ran('plugin update'));
    }

    public function test_backups_are_never_written_inside_the_website(): void
    {
        $this->pages();
        $this->server->home = '/home/deploy/www';
        $update = $this->runUpdate();

        $this->assertStringContainsString('would be public', $update->error);
        $this->assertFalse($this->server->ran('mkdir'));
    }

    public function test_a_rollback_that_fails_asks_for_attention(): void
    {
        $this->pages('Error', 500);
        $this->server->failOn = 'tar -xzf';
        $update = $this->runUpdate();

        $this->assertSame(Update::ROLLBACK_FAILED, $update->status);
        $this->assertStringContainsString($update->backup_path, $update->error);
        $this->assertFalse($this->server->ran('mv '), 'The current files must stay when the backup cannot be unpacked.');
        $this->assertTrue($update->canRollBack());
    }

    public function test_a_person_can_roll_back_later(): void
    {
        $this->pages();
        $update = $this->runUpdate();
        app(Updater::class)->rollBack($update, withDatabase: true);

        $this->assertSame(Update::ROLLED_BACK, $update->refresh()->status);
        $this->assertTrue($this->server->ran('db import'));
    }

    public function test_old_backups_are_removed_but_not_those_of_a_site_in_trouble(): void
    {
        $this->pages();
        config(['fleet.keep_backups' => 1]);
        $site = Site::factory()->create();
        $make = function (string $status) use ($site) {
            $update = $site->updates()->create(['type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop']);
            $update->update(['status' => $status, 'backup_path' => "/home/deploy/.wp-fleet-backups/update-{$update->id}-abcdefgh"]);

            return $update;
        };
        $trouble = $make(Update::ROLLBACK_FAILED);
        $old = $make(Update::SUCCEEDED);
        $new = $site->updates()->create(['type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop']);
        app(Updater::class)->update($new);

        $this->assertTrue($this->server->ran("rm -rf -- /home/deploy/.wp-fleet-backups/update-{$old->id}-abcdefgh"));
        $this->assertNull($old->refresh()->backup_path);
        $this->assertNotNull($trouble->refresh()->backup_path);
        $this->assertNotNull($new->refresh()->backup_path);
    }

    public function test_a_run_cut_off_by_a_dead_worker_is_not_started_again(): void
    {
        $update = Site::factory()->create()->updates()->create(['type' => 'plugin', 'slug' => 'shop', 'name' => 'Shop', 'status' => Update::RUNNING]);
        app()->call([new RunUpdate($update), 'handle']);

        $this->assertSame(Update::INTERRUPTED, $update->refresh()->status);
        $this->assertSame([], $this->server->commands);
    }

    public function test_sync_reads_versions_and_ignores_warnings_and_unsafe_names(): void
    {
        $row = fn (string $name, string $new) => ['name' => $name, 'title' => 'A &amp; B', 'status' => 'active', 'version' => '1.0', 'update' => $new ? 'available' : 'none', 'update_version' => $new];
        $this->server->pluginList = "PHP Warning: something\n".json_encode([$row('shop', '2.0'), $row('../../etc', '9'), $row('--exec', '9')]);
        $site = Site::factory()->create();
        $site->components()->create(['type' => 'plugin', 'slug' => 'gone', 'name' => 'Gone']);
        app(SiteSync::class)->run($site);

        $this->assertSame('ok', $site->refresh()->sync_status, (string) $site->sync_error);
        $this->assertSame([['shop', 'A & B', '2.0']], $site->components->map(fn ($c) => [$c->slug, $c->name, $c->new_version])->all());
    }
}
