<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

Artisan::command('tracker:password', function () {
    $password = $this->secret('New password (at least 12 characters)');
    if (! is_string($password) || mb_strlen($password) < 12 || strlen($password) > 72) {
        $this->error('Use at least 12 characters and no more than 72 bytes.');

        return 1;
    }
    if ($password !== $this->secret('Confirm password')) {
        $this->error('Passwords do not match.');

        return 1;
    }
    $path = app()->environmentFilePath();
    if (! File::exists($path)) {
        $this->error('Create .env from .env.example first.');

        return 1;
    }
    $line = "TRACKER_PASSWORD_HASH='".Hash::make($password)."'";
    $env = File::get($path);
    $env = preg_match('/^TRACKER_PASSWORD_HASH=.*$/m', $env)
        ? preg_replace_callback('/^TRACKER_PASSWORD_HASH=.*$/m', fn () => $line, $env)
        : rtrim($env).PHP_EOL.$line.PHP_EOL;
    File::put($path, $env);
    $this->call('config:clear');
    $this->info('Password saved. Existing logins are revoked. Run php artisan config:cache in production.');

    return 0;
})->purpose('Set the single-user password without storing plaintext');
