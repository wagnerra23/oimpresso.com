<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Permissão do nível Interno da base de conhecimento: abre `/documentacao`.
 *
 * Nasce SEM dono, de propósito: quem recebe é decisão do [W], pessoa por pessoa, pelo comando
 * `documentacao:nivel-interno`. Quem está em `administrator_usernames` entra sem ela.
 * Não entra no catálogo do editor de papéis: o dono de uma empresa cliente não pode concedê-la.
 */
return new class extends Migration
{
    private const NOME = 'documentacao.interno.ver';

    public function up(): void
    {
        Permission::firstOrCreate(['name' => self::NOME, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::NOME)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
