<?php

namespace App\Fleet;

use App\Models\Site;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

class SshShell implements Shell
{
    private ?SSH2 $ssh = null;

    public function __construct(private readonly Site $site) {}

    public function run(array $command, int $timeout = 60): Result
    {
        $ssh = $this->connection();
        $ssh->setTimeout($timeout + 20);

        // "timeout" stops the program on the server too. Otherwise a slow update
        // could still be writing files while the rollback runs.
        $output = $ssh->exec(self::quote(['timeout', '-k', '10', (string) $timeout, ...$command]));

        if ($ssh->isTimeout() || $output === false || $ssh->getExitStatus() === false) {
            $this->ssh = null;
            throw new FleetException("The connection to {$this->site->ssh_host} was lost or did not answer in time.");
        }
        $code = (int) $ssh->getExitStatus();
        if ($code === 124) {
            throw new FleetException("\"{$command[0]}\" did not finish in {$timeout} seconds and was stopped.");
        }

        return new Result($code, (string) $output, (string) $ssh->getStdError());
    }

    /** @param list<string> $command */
    public static function quote(array $command): string
    {
        // Not escapeshellarg(): that one follows the app's system, and the servers run Linux.
        return implode(' ', array_map(fn (string $arg) => "'".str_replace("'", "'\\''", $arg)."'", $command));
    }

    private function connection(): SSH2
    {
        if ($this->ssh?->isConnected()) {
            return $this->ssh;
        }
        $site = $this->site;
        $ssh = new SSH2($site->ssh_host, $site->ssh_port, 15);

        try {
            $hostKey = $ssh->getServerPublicHostKey();
        } catch (\Throwable $e) {
            throw new FleetException("The SSH connection failed. {$e->getMessage()}", previous: $e);
        }
        if (! $hostKey) {
            throw new FleetException("{$site->ssh_host} did not send a valid host key.");
        }
        if ($site->ssh_host_key && ! hash_equals($site->ssh_host_key, $hostKey)) {
            throw new FleetException('The server identity changed since the first connection, so nothing was sent. If you moved or reinstalled the server, forget its identity in the site settings.');
        }

        try {
            $loggedIn = $ssh->login($site->ssh_user, PublicKeyLoader::load($site->ssh_private_key));
        } catch (\Throwable $e) {
            throw new FleetException("The SSH login failed. {$e->getMessage()}", previous: $e);
        }
        if (! $loggedIn) {
            throw new FleetException("The server refused the key for user {$site->ssh_user}. Add the public key to ~/.ssh/authorized_keys.");
        }
        if (! $site->ssh_host_key) {
            $site->forceFill(['ssh_host_key' => $hostKey])->saveQuietly();
        }
        $ssh->enableQuietMode(); // keeps errors out of the JSON output

        return $this->ssh = $ssh;
    }
}
