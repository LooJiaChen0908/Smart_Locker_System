<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \LogicException(
                'Development accounts can only be seeded in local and testing environments.'
            );
        }

        foreach (config('portal.development_admins') as $role => $credentials) {
            if (blank($credentials['email']) && blank($credentials['password'])) {
                continue;
            }

            $email = strtolower(trim((string) $credentials['email']));
            $password = (string) $credentials['password'];

            if (
                ! filter_var($email, FILTER_VALIDATE_EMAIL)
                || strlen($password) < 12
                || strlen($password) > 72
            ) {
                throw new \LogicException(
                    'Configure a valid development email and a password of 12 to 72 bytes for '.$role.'.'
                );
            }

            if (! User::where('email', $email)->exists()) {
                $names = [
                    'admin' => 'Parcel Administrator',
                    'security_admin' => 'Security Administrator',
                    'customer' => 'Test Customer',
                ];

                $user = new User;

                $user->forceFill([
                    'name' => $names[$role] ?? 'Test User',
                    'email' => $email,
                    'password' => Hash::make($password),
                    'role' => $role,
                ])->save();
            }
        }

        $this->call(LockerSeeder::class);
    }
}
