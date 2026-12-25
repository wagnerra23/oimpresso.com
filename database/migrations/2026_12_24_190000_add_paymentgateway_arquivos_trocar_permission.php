<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * UC-PGCNAB-25 — permissão de trocar arquivos com o banco (gerar o envio e aplicar o retorno).
 *
 * Decisão [W] 2026-12-24: quem cuida da cobrança não precisa das configurações da empresa para isso.
 * Nasce sem ninguém: o administrador da empresa já passa pelo Gate::before, e os outros papéis
 * recebem a permissão pela tela de papéis.
 */
return new class extends Migration
{
    private const NOME = 'paymentgateway.arquivos.trocar';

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
