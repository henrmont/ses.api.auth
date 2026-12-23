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

class TFDSeeder extends Seeder
{
    private const GUARD_NAME = 'api';
    private const MODULE_NAME = 'tfd';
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
        'configuração listar',
        'configuração atualizar',
    ];

    private const MODULE_PERMISSIONS = [
        'voltar',
        'download',
        'paciente listar',
        'paciente criar',
        'paciente atualizar',
        'paciente deletar',
        'paciente validar',
        'paciente acompanhantes',
        'paciente laudos',
        'solicitação listar',
        'solicitação criar',
        'solicitação atualizar',
        'solicitação deletar',
        'solicitação anexos',
        'parecer listar',
        'parecer criar',
        'parecer atualizar',
        'parecer deletar',
        'passagem listar',
        'passagem criar',
        'passagem atualizar',
        'passagem deletar',
        'passagem importar',
        'ajuda de custo listar',
        'ajuda de custo criar',
        'ajuda de custo atualizar',
        'ajuda de custo deletar',
        'pagamento listar',
        'pagamento criar',
        'pagamento atualizar',
        'pagamento deletar',
        'faturamento listar',
        'faturamento criar',
        'faturamento atualizar',
        'faturamento deletar',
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
                ['url' => 'url do tfd']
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

            $adminEmail = 'admin.'.$module->name.'@ses.mt.gov.br';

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
            Log::error('Erro ao executar TFDSeeder: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;
        }
    }
}