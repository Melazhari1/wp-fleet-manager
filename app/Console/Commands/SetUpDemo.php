<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class SetUpDemo extends Command
{
    protected $signature = 'fleet:demo';

    protected $description = 'Add the three sample WordPress sites of docker-compose.yml';

    public function handle(): int
    {
        if (! app()->isLocal()) {
            $this->error('The demo user has a known password, so this only works with APP_ENV=local.');

            return self::FAILURE;
        }
        $user = User::firstOrCreate(['email' => 'demo@example.com'], ['name' => 'Demo', 'password' => 'demo-password']);
        $sites = ['bakery' => ['Atlas Bakery', 1], 'dentist' => ['Dental Clinic', 2], 'surf' => ['Surf School', 3]];

        foreach ($sites as $key => [$name, $number]) {
            $site = $user->sites()->firstOrCreate(['url' => "http://localhost:810{$number}"], [
                'name' => $name,
                'ssh_host' => '127.0.0.1',
                'ssh_port' => 2200 + $number,
                'ssh_user' => 'www-data',
                'wp_path' => '/var/www/html',
                'wp_binary' => 'wp',
                'check_paths' => ['/', '/wp-login.php'],
                'restore_database' => false,
            ]);
            file_put_contents(base_path("docker/keys/{$key}.pub"), $site->ssh_public_key."\n");
        }
        $this->info('Ready: demo@example.com / demo-password');
        $this->line('Now run: docker compose up -d --build');

        return self::SUCCESS;
    }
}
