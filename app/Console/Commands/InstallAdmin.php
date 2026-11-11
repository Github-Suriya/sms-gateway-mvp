<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit;
use App\Services\GatewaySettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class InstallAdmin extends Command
{
    protected $signature = 'gateway:install-admin {--email=}';

    protected $description = 'Create the installation administrator using a hidden password prompt';

    public function handle(): int
    {
        $email = $this->option('email') ?: $this->ask('Administrator email');
        $password = $this->secret('Password (at least 12 characters, mixed case, number and symbol)');
        $v = Validator::make(compact('email', 'password'), ['email' => 'required|email|max:255', 'password' => ['required', Password::min(12)->mixedCase()->numbers()->symbols()]]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $error) {
                $this->error($error);
            }

return self::FAILURE;
        }

        return DB::transaction(function () use ($email, $password) {
            app(GatewaySettings::class)->locked();
            if (User::where('is_admin', true)->exists()) {
                $this->error('An administrator already exists.');

                return self::FAILURE;
            }
            $user = new User(['name' => 'Administrator', 'email' => $email, 'password' => $password]);
            $user->is_admin = true;
            $user->save();
            Audit::record('admin.installed', 'user', (string) $user->id);
            $this->info('Administrator created. Sending remains disabled.');

            return self::SUCCESS;
        });
    }
}
