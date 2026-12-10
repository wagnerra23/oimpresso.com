<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Apaga `fin_boleto_remessas`, a tabela da emissão antiga de boleto do Financeiro
 * (TituloService → CnabDirectStrategy, removida no #12228). A emissão viva é a do
 * PaymentGateway (`cobrancas`, ADR 0456), e depois do #12229 nenhum código lê esta tabela.
 *
 * Medido em produção antes: 0 linhas (registro em `Modules/Financeiro/Routes/web.php`).
 * Mesmo assim a migration RECUSA apagar se a tabela tiver alguma linha (soft-deletadas
 * incluídas) ou se algum arquivo do Modules/Arquivos apontar para `BoletoRemessa`: o deploy
 * falha visível em vez de perder boleto em silêncio. Mesmo molde da
 * `2026_11_24_120000_drop_rb_boleto_credentials` (ADR 0456).
 *
 * down() recria a estrutura vazia pela migration original (sem dado): o que foi apagado
 * não volta.
 */
return new class extends Migration
{
    private const MODEL = 'Modules\\Financeiro\\Models\\BoletoRemessa';

    public function up(): void
    {
        if (! Schema::hasTable('fin_boleto_remessas')) {
            return;
        }

        $linhas = DB::table('fin_boleto_remessas')->count();
        if ($linhas > 0) {
            throw new RuntimeException(
                "fin_boleto_remessas tem {$linhas} linha(s); confira antes de apagar (a emissão viva é a de cobrancas)."
            );
        }

        if (Schema::hasTable('arquivos') && Schema::hasColumn('arquivos', 'arquivable_type')) {
            $arquivos = DB::table('arquivos')->where('arquivable_type', self::MODEL)->count();
            if ($arquivos > 0) {
                throw new RuntimeException(
                    "{$arquivos} arquivo(s) apontam para BoletoRemessa; confira antes de apagar fin_boleto_remessas."
                );
            }
        }

        Schema::drop('fin_boleto_remessas');
    }

    public function down(): void
    {
        if (Schema::hasTable('fin_boleto_remessas')) {
            return;
        }

        // A migration original declara classe nomeada (não anônima): carrega uma vez e instancia.
        if (! class_exists('CreateFinBoletoRemessasTable', false)) {
            require_once __DIR__ . '/2026_04_25_140101_create_fin_boleto_remessas_table.php';
        }
        (new \CreateFinBoletoRemessasTable())->up();
    }
};
