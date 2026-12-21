<?php

namespace Database\Seeders;

use App\Models\Module;
use App\Models\User;
use App\Models\UserModule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

class DATASUSSeeder extends Seeder
{
    private const GUARD_NAME = 'api';
    private const MODULE_NAME = 'datasus';
    private const DEFAULT_PASSWORD = '3c0#54ud3#m7';

    private const ADM_PERMISSIONS = [
        'usuário listar',
        'usuário criar',
        'usuário atualizar',
        'usuário deletar',
        'usuário validar',
        'usuário travar',
        'regra listar',
        'regra criar',
        'regra atualizar',
        'regra deletar',
    ];

    private const MODULE_PERMISSIONS = [
        'voltar',
        'download',
        'sigtap listar',
        'sigtap criar',
        'sigtap atualizar',
        'sigtap deletar',
        'sigtap importar',
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        try {
            DB::beginTransaction();

            $module = Module::firstOrCreate(
                ['name' => self::MODULE_NAME],
                ['url' => 'url do datasus']
            );

            $allPermissionNames = collect(array_merge(
                self::ADM_PERMISSIONS,
                self::MODULE_PERMISSIONS
            ))
                ->map(fn (string $permission) => $module->name . '/' . $permission)
                ->unique()
                ->values();

            foreach ($allPermissionNames as $permissionName) {
                Permission::firstOrCreate([
                    'name'       => $permissionName,
                    'guard_name' => self::GUARD_NAME,
                ]);
            }

            $role = Role::firstOrCreate([
                'name'       => 'admin/' . $module->name,
                'guard_name' => self::GUARD_NAME,
            ]);

            $permissions = Permission::query()
                ->where('guard_name', self::GUARD_NAME)
                ->where('name', 'LIKE', $module->name . '/%')
                ->get();

            $role->syncPermissions($permissions);

            $adminEmail = 'admin.' . $module->name . '@ses.mt.gov.br';

            $user = User::firstOrCreate(
                ['email' => $adminEmail],
                [
                    'name'              => 'Admin ' . $module->name,
                    'module_id'         => $module->id,
                    'is_valid'          => true,
                    'email_verified_at' => now(),
                    'password'          => Hash::make(self::DEFAULT_PASSWORD),
                ]
            );

            if (!$user->hasRole($role)) {
                $user->assignRole($role);
            }

            UserModule::firstOrCreate(
                [
                    'user_id'   => $user->id,
                    'module_id' => $module->id,
                ],
                [
                    'is_editable' => false,
                ]
            );

            DB::commit();

            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error('Erro ao executar DATASUSSeeder: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }
}