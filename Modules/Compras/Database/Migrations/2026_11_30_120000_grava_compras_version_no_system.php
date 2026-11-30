<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Grava `system.compras_version` quando ela não existe.
 *
 * Sem a chave, `ModuleUtil::isModuleInstalled('Compras')` responde falso e o `getModuleData` pula o
 * Compras: o menu do módulo (com as abas Lista, Pedidos, Requisições, Devoluções e Fornecedores) e o
 * campo "Método de custo" do cadastro de produto não aparecem, embora as rotas funcionem. O
 * instalador passou a gravar a chave no #9732, mas produção foi instalada antes dele (medido em
 * 2026-11-30: o Gerenciador de Módulos mostra o Compras com versão vazia). Decisão [F] 2026-11-30:
 * gravar por migration em vez de reinstalar pela tela.
 *
 * Idempotente: só insere se a chave não existe; nunca sobrescreve uma versão já gravada. É a mesma
 * chave e o mesmo valor que `InstallController::gravarVersao()` grava.
 */
return new class extends Migration
{
    private const CHAVE = 'compras_version';

    public function up(): void
    {
        if (! Schema::hasTable('system')) {
            return;
        }

        if (DB::table('system')->where('key', self::CHAVE)->exists()) {
            return;
        }

        DB::table('system')->insert([
            'key' => self::CHAVE,
            'value' => (string) config('compras.module_version', '1.0'),
        ]);
    }

    /**
     * Não remove a chave: depois do deploy não dá para saber se ela veio desta migration ou do
     * instalador, e apagá-la esconderia de novo o menu do módulo. Para "desinstalar", use o
     * uninstall do InstallController.
     */
    public function down(): void
    {
    }
};
