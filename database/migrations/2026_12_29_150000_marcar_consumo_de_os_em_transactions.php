<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marca as saídas de estoque antigas que são material de OS (US-PCP-035), achadas pela ligação que cada módulo guardou. Só
 * preenche `sub_type` vazio de `production_sell`; valor, quantidade e estoque não mudam. O consumo da Fabricação e o da facção
 * não têm essas ligações e ficam de fora.
 */
return new class extends Migration
{
    private const SUB_TIPO = 'consumo_os';

    public function up(): void
    {
        foreach (['pcp_consumos', 'comvis_consumos'] as $tabela) {
            if (Schema::hasTable($tabela)) {
                DB::table('transactions as t')->join("{$tabela} as c", fn ($j) => $j->on('c.transaction_id', '=', 't.id')->on('c.business_id', '=', 't.business_id'))
                    ->where('t.type', 'production_sell')->whereNull('t.sub_type')->update(['t.sub_type' => self::SUB_TIPO]);
            }
        }
        if (Schema::hasTable('comvis_ocorrencias')) { // material gasto na instalação: a ligação mora no JSON da ocorrência
            DB::table('comvis_ocorrencias')->where('tipo', 'material')->whereNotNull('dados_json')->select(['id', 'business_id', 'dados_json'])->orderBy('id')->chunkById(500, function ($linhas) {
                foreach ($linhas as $l) {
                    $id = (int) (json_decode((string) $l->dados_json, true)['transaction_id'] ?? 0);
                    if ($id > 0) {
                        DB::table('transactions')->where('id', $id)->where('business_id', $l->business_id)->where('type', 'production_sell')->whereNull('sub_type')->update(['sub_type' => self::SUB_TIPO]);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        DB::table('transactions')->where('type', 'production_sell')->where('sub_type', self::SUB_TIPO)->update(['sub_type' => null]);
    }
};
