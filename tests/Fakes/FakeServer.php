<?php

namespace Tests\Fakes;

use App\Fleet\Result;
use App\Fleet\Shell;
use App\Fleet\ShellFactory;
use App\Models\Site;

/** A server with one plugin, "shop", that remembers every command it was sent. */
class FakeServer extends ShellFactory implements Shell
{
    /** @var list<string> */
    public array $commands = [];

    public string $version = '1.0';

    public string $versionAfterUpdate = '2.0';

    public string $home = '/home/deploy';

    public bool $linked = false;

    /** Commands that contain this text fail. */
    public ?string $failOn = null;

    public string $pluginList = '[]';

    public function for(Site $site): Shell
    {
        return $this;
    }

    public function run(array $command, int $timeout = 60): Result
    {
        $this->commands[] = $line = implode(' ', $command);
        if ($this->failOn && str_contains($line, $this->failOn)) {
            return new Result(1, '', 'it broke');
        }

        if ($command[0] === 'wp') {
            return new Result(0, match ("{$command[1]} {$command[2]}") {
                'plugin get' => $this->version,
                'plugin path' => '/home/deploy/www/wp-content/plugins',
                'plugin update' => $this->version = $this->versionAfterUpdate,
                'plugin list' => $this->pluginList,
                'theme list', 'core check-update' => '[]',
                'core version' => '6.9',
                'cli info' => '{"php_version":"8.3.1"}',
                default => '',
            });
        }
        if ($command[0] === 'mv' && str_contains($command[1], '/old-')) {
            $this->version = '1.0'; // the old files are back
        }

        return match ($line) {
            'printenv HOME' => new Result(0, $this->home."\n"),
            'test -L /home/deploy/www/wp-content/plugins/shop' => new Result($this->linked ? 0 : 1),
            default => new Result(0),
        };
    }

    public function ran(string $text): bool
    {
        return (bool) array_filter($this->commands, fn (string $line) => str_contains($line, $text));
    }
}
