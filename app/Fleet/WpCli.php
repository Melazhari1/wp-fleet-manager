<?php

namespace App\Fleet;

use App\Models\Site;

class WpCli
{
    /** Lets WP-CLI work even when a plugin on the site is broken. */
    private const ISOLATED = ['--skip-plugins', '--skip-themes'];

    public function __construct(private readonly Shell $shell, private readonly Site $site) {}

    /** @param list<string> $args */
    public function run(array $args, int $timeout = 90): Result
    {
        return $this->shell->run([$this->site->wp_binary, ...$args, '--path='.$this->site->wp_path, '--no-color'], $timeout);
    }

    /** @param list<string> $args */
    public function must(array $args, int $timeout = 90): string
    {
        $result = $this->run($args, $timeout);
        if (! $result->ok()) {
            throw new FleetException('WP-CLI: '.$result->message());
        }

        return trim($result->output);
    }

    public function coreVersion(): string
    {
        return $this->lastLine($this->must(['core', 'version']));
    }

    public function coreNewVersion(): ?string
    {
        $offers = array_column($this->json($this->must(['core', 'check-update', '--format=json', ...self::ISOLATED])), 'version');
        usort($offers, version_compare(...));

        return end($offers) ?: null;
    }

    public function phpVersion(): ?string
    {
        return $this->json($this->must(['cli', 'info', '--format=json']))['php_version'] ?? null;
    }

    /** @return list<array{slug: string, name: string, status: string, version: string, new_version: ?string}> */
    public function components(string $type): array
    {
        // Plugins stay loaded here: paid ones announce their updates themselves.
        $output = $this->must([$type, 'list', '--fields=name,title,status,version,update,update_version', '--format=json'], 180);
        $components = [];

        foreach ($this->json($output) as $row) {
            if (in_array($row['status'], ['must-use', 'dropin'], true) || ! self::isSafeSlug($row['name'])) {
                continue;
            }
            $components[] = [
                'slug' => $row['name'],
                'name' => html_entity_decode($row['title'] ?: $row['name'], ENT_QUOTES | ENT_HTML5),
                'status' => $row['status'],
                'version' => (string) $row['version'],
                'new_version' => $row['update'] === 'available' ? ((string) $row['update_version'] ?: null) : null,
            ];
        }

        return $components;
    }

    public function version(string $type, string $slug): string
    {
        return $this->lastLine($this->must([$type, 'get', $slug, '--field=version', ...self::ISOLATED]));
    }

    /** The folder that holds all plugins, or all themes. */
    public function directory(string $type): string
    {
        $path = rtrim($this->lastLine($this->must([$type, 'path', ...self::ISOLATED])), '/');
        if (! str_starts_with($path, '/')) {
            throw new FleetException("Unexpected {$type} folder: {$path}");
        }

        return $path;
    }

    public function update(string $type, string $slug): string
    {
        return $this->must([$type, 'update', $slug], 300);
    }

    public function exportDatabase(string $file): void
    {
        $this->must(['db', 'export', $file, ...self::ISOLATED], 600);
    }

    public function importDatabase(string $file): void
    {
        $this->must(['db', 'import', $file, ...self::ISOLATED], 600);
    }

    /** Loads WordPress with all its plugins, which finds crashes the pages may not show. */
    public function boots(): void
    {
        $this->must(['option', 'get', 'home']);
    }

    /** The slug becomes part of a path, so it must be one plain folder or file name. */
    public static function isSafeSlug(string $slug): bool
    {
        return (bool) preg_match('/\A[\p{L}\p{N}_][\p{L}\p{N}_. -]*\z/u', $slug);
    }

    private function lastLine(string $output): string
    {
        return trim(last(explode("\n", $output)));
    }

    /** PHP warnings can come before the JSON, so take the last line that is JSON. */
    private function json(string $output): array
    {
        foreach (array_reverse(explode("\n", $output)) as $line) {
            $line = trim($line);
            if ($line !== '' && in_array($line[0], ['[', '{'], true) && is_array($data = json_decode($line, true))) {
                return $data;
            }
        }
        if ($output === '' || str_contains($output, 'Success:')) {
            return [];
        }
        throw new FleetException('WP-CLI sent an answer that could not be read: '.mb_substr(mb_scrub($output), 0, 300));
    }
}
