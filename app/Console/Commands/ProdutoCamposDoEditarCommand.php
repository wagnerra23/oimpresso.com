<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * UC-PEDIT-42 · conta, por empresa, quantos produtos usam hoje cada campo que o Editar novo apagava (só leitura).
 *
 * Até 25/12/2026 salvar pela tela nova apagava a segunda unidade, religava o envio à loja virtual e deixava o estoque
 * mínimo com 2 casas. O histórico do produto não guardava esses campos, então não há como listar os atingidos: a
 * conta diz só em quais empresas isso podia acontecer. Quem perdeu o dado já não aparece aqui; para achar, compare
 * com uma cópia de segurança.
 *
 *   php artisan produto:campos-do-editar
 *   php artisan produto:campos-do-editar --business=98 --json
 */
class ProdutoCamposDoEditarCommand extends Command
{
    protected $signature = 'produto:campos-do-editar
        {--business=* : Limita a estes business_id (padrão: todas as empresas)}
        {--json : Saída em JSON}';

    protected $description = 'Conta por empresa os produtos com segunda unidade, fora da loja virtual ou com estoque mínimo quebrado (só leitura).';

    public function handle(): int
    {
        $empresas = array_values(array_filter(array_map('intval', (array) $this->option('business'))));
        // SUPERADMIN: medida da plataforma, de todas as empresas; cada linha sai com a empresa do produto.
        $linhas = DB::table('products')->when($empresas !== [], fn ($q) => $q->whereIn('business_id', $empresas))
            ->groupBy('business_id')->orderBy('business_id')
            ->selectRaw('business_id as empresa, COUNT(*) as produtos, SUM(secondary_unit_id IS NOT NULL) as segunda_unidade,
                SUM(COALESCE(woocommerce_disable_sync, 0) = 1) as fora_da_loja, SUM(alert_quantity IS NOT NULL AND alert_quantity <> ROUND(alert_quantity, 2)) as minimo_quebrado')
            ->get()->map(fn ($l) => array_map('intval', (array) $l))
            ->filter(fn (array $l) => $l['segunda_unidade'] + $l['fora_da_loja'] + $l['minimo_quebrado'] > 0)->values();

        if ($this->option('json')) {
            $this->line((string) json_encode($linhas->all()));
        } elseif ($linhas->isEmpty()) {
            $this->info('Nenhum produto usa esses campos.');
        } else {
            $this->table(['Empresa', 'Produtos', 'Segunda unidade', 'Fora da loja virtual', 'Estoque mínimo quebrado'], $linhas->all());
        }

        return self::SUCCESS;
    }
}
