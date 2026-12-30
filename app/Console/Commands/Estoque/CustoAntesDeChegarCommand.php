<?php

declare(strict_types=1);

namespace App\Console\Commands\Estoque;

use App\Transaction;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * UC-EST-90 · conta, por empresa, as transferências e os ajustes gravados com o preço de uma compra que ainda não tinha
 * chegado (US-ESTOQUE-014). O custo certo é o da última compra recebida (UC-EST-88).
 *
 * Conta o item quando as três coisas são verdade: a última linha de compra digitada antes dele não tinha chegado, o custo
 * gravado é o dela, e a última recebida até ali tinha outro preço (ou não havia nenhuma). Compra recebida depois é
 * reconhecida pelo registro de atividade da mudança de situação.
 *
 * Fica de fora o que não deixa rastro: compra já excluída, custo digitado à mão e o custo do cadastro que uma compra
 * pendente trocou (ordens e perdas). Só lê e não tem modo de correção. Saem a empresa e contagens: nenhum documento,
 * produto ou valor.
 *
 *   php artisan estoque:custo-antes-de-chegar
 *   php artisan estoque:custo-antes-de-chegar --business=98
 */
final class CustoAntesDeChegarCommand extends Command
{
    protected $signature = 'estoque:custo-antes-de-chegar {--business= : confere uma empresa só}';

    protected $description = 'Conta transferências e ajustes gravados com o preço de compra que ainda não tinha chegado (só leitura)';

    private const DOCUMENTOS = ['sell_transfer' => ['Transferência', 'transaction_sell_lines'], 'stock_adjustment' => ['Ajuste', 'stock_adjustment_lines']];

    /** Diferença que o arredondamento da tela já faz. */
    private const FOLGA = 0.0051;

    public function handle(): int
    {
        $empresa = $this->option('business') === null ? null : (int) $this->option('business');
        $contagem = [];
        // SUPERADMIN: medida da plataforma, de todas as empresas; cada linha sai com a empresa.
        foreach (self::DOCUMENTOS as $tipo => [$nome, $tabela]) {
            DB::table($tabela.' as i')->join('transactions as t', 't.id', '=', 'i.transaction_id')->where('t.type', $tipo)
                ->when($empresa !== null, fn ($q) => $q->where('t.business_id', $empresa))
                ->select(['i.id', 'i.variation_id', 'i.unit_price', 'i.created_at', 't.id as documento', 't.business_id'])
                ->chunkById(1000, function (Collection $itens) use (&$contagem, $nome): void {
                    $entradas = $this->entradas($itens);
                    foreach ($itens as $item) {
                        $certo = $this->custoErrado($item, $entradas->get($item->variation_id, collect()));
                        if ($certo === null) {
                            continue;
                        }
                        $linha = &$contagem[$item->business_id][$nome];
                        $linha ??= ['documentos' => [], 'itens' => 0, 'menor' => 0, 'maior' => 0, 'sem' => 0, 'primeira' => '9999', 'ultima' => ''];
                        $linha['documentos'][$item->documento] = true;
                        $linha['itens']++;
                        $linha[$certo]++;
                        $dia = substr((string) $item->created_at, 0, 10);
                        $linha['primeira'] = min($linha['primeira'], $dia);
                        $linha['ultima'] = max($linha['ultima'], $dia);
                        unset($linha);
                    }
                }, 'i.id', 'id');
        }
        if ($contagem === []) {
            $this->info('Nenhuma transferência nem ajuste com o preço de compra que não tinha chegado.');

            return self::SUCCESS;
        }
        ksort($contagem);
        $linhas = [];
        foreach ($contagem as $id => $tipos) {
            foreach ($tipos as $nome => $l) {
                $linhas[] = [$id, $nome, count($l['documentos']), $l['itens'], $l['menor'], $l['maior'], $l['sem'], $l['primeira'], $l['ultima']];
            }
        }
        $this->table(['Empresa', 'Documento', 'Documentos', 'Itens', 'Custo menor que o recebido', 'Custo maior', 'Sem compra recebida', 'Primeira', 'Última'], $linhas);
        $this->warn('Nada foi alterado.');

        return self::FAILURE;
    }

    /** As linhas de entrada dos produtos deste lote, da mais nova para a mais velha, com a hora em que cada uma chegou. */
    private function entradas(Collection $itens): Collection
    {
        $linhas = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->whereIn('l.variation_id', $itens->pluck('variation_id')->unique()->all())->where('t.type', '!=', 'purchase_return')->orderByDesc('l.id')
            ->get(['l.id', 'l.variation_id', 'l.purchase_price_inc_tax', 'l.created_at', 't.id as compra', 't.status', 't.transfer_parent_id']);
        $chegadas = [];
        foreach ($linhas->where('status', 'received')->pluck('compra')->unique()->chunk(1000) as $ids) {
            DB::table('activity_log')->where('subject_type', (new Transaction)->getMorphClass())->where('description', 'updated')->whereIn('subject_id', $ids)
                ->where('properties', 'like', '%"received"%')->orderBy('id')->get(['subject_id', 'created_at', 'properties'])
                ->each(function (object $r) use (&$chegadas): void {
                    $p = json_decode((string) $r->properties, true);
                    if (($p['attributes']['status'] ?? null) === 'received' && isset($p['old']['status']) && $p['old']['status'] !== 'received') {
                        $chegadas[$r->subject_id] ??= (string) $r->created_at;
                    }
                });
        }

        return $linhas->each(function (object $l) use ($chegadas): void {
            $l->chegou = $l->status === 'received' ? ($chegadas[$l->compra] ?? (string) $l->created_at) : null;
        })->groupBy('variation_id');
    }

    /** Nulo quando o custo não veio de compra que faltava chegar; senão, o lado para que errou. */
    private function custoErrado(object $item, Collection $entradas): ?string
    {
        $gravado = (string) $item->created_at;
        // A entrada no destino nasce junto da saída: não é ela que sugeriu o preço.
        $antes = $entradas->filter(fn (object $l): bool => (string) $l->created_at <= $gravado && (int) $l->transfer_parent_id !== (int) $item->documento);
        $ultima = $antes->first();
        $chegou = fn (object $l): bool => $l->chegou !== null && $l->chegou <= $gravado;
        $custo = (float) $item->unit_price;
        if ($ultima === null || $chegou($ultima) || abs($custo - (float) $ultima->purchase_price_inc_tax) > self::FOLGA) {
            return null;
        }
        $recebida = $antes->first($chegou);
        if ($recebida === null) {
            return 'sem';
        }
        $diferenca = $custo - (float) $recebida->purchase_price_inc_tax;

        return abs($diferenca) <= self::FOLGA ? null : ($diferenca < 0 ? 'menor' : 'maior');
    }
}
