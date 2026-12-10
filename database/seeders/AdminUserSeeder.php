<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $superEmail = strtolower(trim((string) config('seed.superadmin.email')));
        $adminEmail = strtolower(trim((string) config('seed.admin.email')));

        if (! filter_var($superEmail, FILTER_VALIDATE_EMAIL) || ! filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || $superEmail === $adminEmail) {
            throw new RuntimeException('Les adresses des administrateurs doivent être valides et distinctes.');
        }

        DB::transaction(function (): void {
            $this->seedAccount('super_admin', 'superadmin');
            $this->seedAccount('admin', 'admin');
        });
    }

    private function seedAccount(string $roleName, string $configKey): void
    {
        /** @var array{email: string, password: string|null, first_name: string, last_name: string, phone: string} $account */
        $account = config("seed.{$configKey}");
        $account['email'] = strtolower(trim($account['email']));
        $existing = User::withTrashed()->where('email', $account['email'])->first();

        if ($existing !== null) {
            if ($existing->trashed() || ! $existing->hasRole($roleName)) {
                throw new RuntimeException('Adresse administrateur déjà utilisée par un autre compte ou un compte supprimé.');
            }

            return;
        }

        $password = $account['password'];
        if (! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('SEED_'.strtoupper($configKey).'_PASSWORD doit contenir au moins 12 caractères pour créer le compte.');
        }

        $user = User::query()->firstOrCreate(
            ['email' => $account['email']],
            [
                'first_name' => $account['first_name'],
                'last_name' => $account['last_name'],
                'phone' => $account['phone'],
                'password' => Hash::make($password),
                'status' => 'active',
                'must_change_password' => true,
            ]
        );

        $role = Role::query()->where('name', $roleName)->firstOrFail();
        $user->roles()->syncWithoutDetaching([$role->id]);
    }
}
