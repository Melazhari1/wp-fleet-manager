<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateUser extends Command
{
    protected $signature = 'fleet:user {email} {--name=}';

    protected $description = 'Create a user, or change their password. There is no public sign-up.';

    public function handle(): int
    {
        $password = (string) $this->secret('Password (12 characters or more)');
        $check = Validator::make(['email' => $this->argument('email'), 'password' => $password], ['email' => 'required|email', 'password' => 'required|min:12']);
        if ($check->fails()) {
            $this->error($check->errors()->first());

            return self::FAILURE;
        }
        $user = User::firstOrNew(['email' => $this->argument('email')]);
        $user->name = $this->option('name') ?: ($user->name ?: strstr($user->email, '@', true));
        $user->password = $password;
        $user->save();
        $this->info("{$user->email} can log in.");

        return self::SUCCESS;
    }
}
