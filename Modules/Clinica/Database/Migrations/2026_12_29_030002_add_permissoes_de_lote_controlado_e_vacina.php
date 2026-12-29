<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissões de lote recolhido, controlado e vacina nas clínicas que já existem. A clínica nova recebe pela
 * matriz `clinica.niveis`; a antiga já tem os papéis gravados e não passaria por lá. Só os papéis do módulo
 * (`clinica.<nivel>#<empresa>`) recebem, cada um na própria empresa. Nada abre: as telas dependem da função
 * ligada pela clínica. IDEMPOTENTE: firstOrCreate + insertOrIgnore.
 */
return new class extends Migration
{
    private const POR_NIVEL = [
        'responsavel_tecnico' => ['clinica.lote.bloquear', 'clinica.lote.pacientes', 'clinica.controlados', 'clinica.controlados.conferir', 'clinica.vacinas', 'clinica.vacinas.cuidar'],
        'profissional' => ['clinica.controlados', 'clinica.vacinas'],
    ];

    public function up(): void
    {
        foreach (self::POR_NIVEL as $nivel => $permissoes) {
            $papeis = DB::table('roles')->where('guard_name', 'web')->where('name', 'like', 'clinica.'.str_replace('_', '\\_', $nivel).'#%')->pluck('id');
            foreach ($permissoes as $p) {
                $id = (int) Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web'])->id;
                foreach ($papeis->chunk(500) as $lote) {
                    DB::table('role_has_permissions')->insertOrIgnore($lote->map(fn ($papel) => ['permission_id' => $id, 'role_id' => (int) $papel])->values()->all());
                }
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', self::POR_NIVEL['responsavel_tecnico'])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
