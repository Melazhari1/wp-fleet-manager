<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class SiteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'Bakery',
            'url' => 'https://bakery.test',
            'ssh_host' => 'bakery.test',
            'ssh_port' => 22,
            'ssh_user' => 'deploy',
            'wp_path' => '/home/deploy/www',
            'wp_binary' => 'wp',
            'check_paths' => ['/'],
        ];
    }
}
