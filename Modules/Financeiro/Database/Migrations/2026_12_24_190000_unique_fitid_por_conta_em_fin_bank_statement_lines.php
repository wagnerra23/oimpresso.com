<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O FITID do OFX é único dentro da CONTA, não da empresa: dois bancos usam a mesma numeração, e com o
 * índice (business_id, fitid) a transação da segunda conta era descartada em silêncio (US-FIN-098).
 *
 * Troca o índice, não o dado. `conta_chave` é coluna virtual (não ocupa espaço nem reescreve linha):
 * vale a conta, ou 0 quando a linha foi importada sem conta. Assim a linha sem conta continua sem
 * repetir: num índice único do MySQL, NULL nunca é igual a NULL. Toda linha que cabia no índice antigo
 * cabe no novo, que é mais folgado.
 */
return new class extends Migration
{
    private const TABELA = 'fin_bank_statement_lines';

    private const ANTIGO = 'unique_fitid_per_biz';

    private const NOVO = 'unique_fitid_por_conta';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABELA)) {
            return;
        }
        if (! Schema::hasColumn(self::TABELA, 'conta_chave')) {
            Schema::table(self::TABELA, function (Blueprint $t) {
                $t->unsignedInteger('conta_chave')->virtualAs('coalesce(conta_bancaria_id, 0)')->nullable();
            });
        }
        // O novo nasce antes de o antigo sair: a tabela nunca fica sem proteção contra repetição.
        if (! Schema::hasIndex(self::TABELA, self::NOVO)) {
            Schema::table(self::TABELA, fn (Blueprint $t) => $t->unique(['business_id', 'conta_chave', 'fitid'], self::NOVO));
        }
        if (Schema::hasIndex(self::TABELA, self::ANTIGO)) {
            Schema::table(self::TABELA, fn (Blueprint $t) => $t->dropUnique(self::ANTIGO));
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABELA) || ! Schema::hasColumn(self::TABELA, 'conta_chave')) {
            return;
        }
        // Voltar só é possível enquanto nenhuma conta repetir o FITID de outra: apagar linha de extrato
        // para caber no índice antigo não é opção.
        $repete = DB::table(self::TABELA)->whereNotNull('fitid')
            ->groupBy('business_id', 'fitid')->havingRaw('COUNT(*) > 1')->select('business_id', 'fitid')->limit(1)->get();
        if ($repete->isNotEmpty()) {
            throw new RuntimeException('Há contas diferentes com o mesmo FITID: o índice antigo não aceita essas linhas.');
        }
        if (! Schema::hasIndex(self::TABELA, self::ANTIGO)) {
            Schema::table(self::TABELA, fn (Blueprint $t) => $t->unique(['business_id', 'fitid'], self::ANTIGO));
        }
        if (Schema::hasIndex(self::TABELA, self::NOVO)) {
            Schema::table(self::TABELA, fn (Blueprint $t) => $t->dropUnique(self::NOVO));
        }
        Schema::table(self::TABELA, fn (Blueprint $t) => $t->dropColumn('conta_chave'));
    }
};
