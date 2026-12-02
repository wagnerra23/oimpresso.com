<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada associação é uma empresa (ADR 0464 D2/D3, sobre a 0463 D1).
 *
 * O vínculo ficha-da-rede → empresa-da-associação é a coluna `empresa_id`, criada pelo #11766
 * (2026_12_02_000002). Esta migration não cria outra coluna de vínculo; só completa a adesão:
 *
 *  - `empresa_id` passa a ser ÚNICO: uma empresa adere a uma rede só (o índice simples vira único).
 *  - `adesao_codigo_hash` / `adesao_expira_em` — código de adesão gerado pela rede. Só o hash
 *    fica no banco; o código aparece uma vez, para a rede repassar à associação.
 *  - `vinculada_em` — quando a associação aderiu (ou o administrador criou/vinculou a empresa).
 *
 * Idempotente. Nenhum dado muda. Se já houver duas fichas apontando a mesma empresa, o índice
 * único não é criado e a migration avisa (resolver à mão antes; nada é apagado aqui).
 */
return new class extends Migration
{
    private const UNICO = 'assoc_assoc_empresa_unique';

    public function up(): void
    {
        if (! Schema::hasTable('assoc_associacoes') || ! Schema::hasColumn('assoc_associacoes', 'empresa_id')) {
            return;
        }
        if (! Schema::hasColumn('assoc_associacoes', 'adesao_codigo_hash')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->string('adesao_codigo_hash', 64)->nullable()->after('situacao');
                $t->dateTime('adesao_expira_em')->nullable()->after('adesao_codigo_hash');
                $t->dateTime('vinculada_em')->nullable()->after('adesao_expira_em');
                $t->index('adesao_codigo_hash', 'assoc_assoc_adesao_hash_idx');
            });
        }
        if (Schema::hasIndex('assoc_associacoes', self::UNICO)) {
            return;
        }
        $repetidas = DB::table('assoc_associacoes')->whereNotNull('empresa_id')
            ->groupBy('empresa_id')->havingRaw('COUNT(*) > 1')->pluck('empresa_id');
        if ($repetidas->isNotEmpty()) {
            echo '  ! assoc_associacoes.empresa_id repetido ('.$repetidas->implode(', ').'): índice único NÃO criado.'.PHP_EOL;

            return;
        }
        Schema::table('assoc_associacoes', function (Blueprint $t) {
            if (Schema::hasIndex('assoc_associacoes', 'assoc_associacoes_empresa_id_index')) {
                $t->dropIndex('assoc_associacoes_empresa_id_index');
            }
            $t->unique('empresa_id', self::UNICO);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('assoc_associacoes')) {
            return;
        }
        if (Schema::hasIndex('assoc_associacoes', self::UNICO)) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->dropUnique(self::UNICO);
                $t->index('empresa_id');
            });
        }
        if (Schema::hasColumn('assoc_associacoes', 'adesao_codigo_hash')) {
            Schema::table('assoc_associacoes', function (Blueprint $t) {
                $t->dropIndex('assoc_assoc_adesao_hash_idx');
                $t->dropColumn(['adesao_codigo_hash', 'adesao_expira_em', 'vinculada_em']);
            });
        }
    }
};