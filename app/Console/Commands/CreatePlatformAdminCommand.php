<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreatePlatformAdminCommand extends Command
{
    protected $signature = 'platform:create-admin
                            {email : Platform admin email}
                            {--name=Platform Admin : Display name}
                            {--password= : Password (prompted if omitted)}';

    protected $description = 'Create a platform super-admin user (no tenant)';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $name = (string) $this->option('name');
        $password = $this->option('password') ?: $this->secret('Password');

        $validator = Validator::make([
            'email' => $email,
            'name' => $name,
            'password' => $password,
        ], [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $existing = User::query()
            ->where('email', $email)
            ->whereNull('tenant_id')
            ->where('role', UserRole::PlatformAdmin)
            ->first();

        if ($existing) {
            $this->error('A platform admin with this email already exists.');

            return self::FAILURE;
        }

        $user = User::query()->create([
            'tenant_id' => null,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => UserRole::PlatformAdmin,
        ]);

        $this->info("Platform admin created (id={$user->id}, email={$user->email}).");

        return self::SUCCESS;
    }
}
