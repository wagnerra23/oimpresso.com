<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * UC-COB-15 — permissão de cancelar cobrança (boleto/Pix) no banco pelo app.
 *
 * Decisão [W] 2026-12-11: o cancelamento avulso fica com o Financeiro e não vem junto com "ver".
 * Nasce sem ninguém: o administrador da empresa já passa pelo Gate::before, e os outros papéis
 * recebem a permissão pela tela de papéis.
 */
return new class extends Migration
{
    private const NOME = 'financeiro.cobranca.cancelar';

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
