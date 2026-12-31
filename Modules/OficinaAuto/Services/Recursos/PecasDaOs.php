<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\UmaPorVez;

/** Função `pecas`: origem, custo e prazo de cada peça ou serviço de terceiro, e o lucro da OS. */
final class PecasDaOs
{
    public const ORIGENS = ['estoque', 'encomenda', 'cliente'];

    public const CONDICOES = ['original', 'paralela', 'recondicionada', 'usada'];

    public const DESTINOS = ['entregue', 'dispensada', 'casco', 'descarte'];

    public function __construct(
        private readonly RecursosDaOficina $recursos,
        private readonly FichaDaOs $ficha,
        private readonly EstoqueDaOs $estoque,
    ) {}

    /** Peça que o cliente trouxe: fica na OS, sem preço e sem sair do estoque. */
    public function marcarDoCliente(ServiceOrderItem $item): void
    {
        DB::transaction(function () use ($item): void {
            UmaPorVez::aberta((int) $item->business_id, (int) $item->service_order_id);
            if ($item->tipo !== ServiceOrderItem::TIPO_PECA) {
                throw new RegraDaOficina('Só peça pode ser do cliente.');
            }
            $this->estoque->soltarItem($item);
            $item->forceFill(['valor_unitario' => 0, 'valor_total' => 0])->save();
            $this->ficha->salvarItem($item, ['origem' => 'cliente', 'garantia_dias' => 0]);
        });
    }

    /** Peça ou serviço chegou: a peça já fica separada para a OS aprovada, antes que o balcão a venda. @return ?string aviso quando custou mais do que o previsto */
    public function receber(ServiceOrderItem $item, ?float $custo): ?string
    {
        $ficha = DB::transaction(function () use ($item, $custo): object {
            UmaPorVez::aberta((int) $item->business_id, (int) $item->service_order_id);
            $ficha = $this->ficha->item($item);
            $this->ficha->salvarItem($item, ['recebido_em' => now()] + ($custo !== null ? ['custo' => $custo] : []));
            $this->estoque->separarChegada($item);

            return $ficha;
        });
        $previsto = $ficha->custo_previsto !== null ? (float) $ficha->custo_previsto : null;

        return $custo !== null && $previsto !== null && $custo > $previsto
            ? (! app(ValoresDaOs::class)->veCusto() ? 'Custou acima do orçado. Confira o preço com o cliente antes de seguir.' : 'Custou '.$this->reais($custo).' por unidade, '.$this->reais($custo - $previsto).' acima do orçado. Confira o preço com o cliente antes de seguir.') : null;
    }

    /** Liga a compra que trouxe a peça: o custo passa a ser o da nota de compra. */
    public function ligarCompra(ServiceOrderItem $item, int $compraId): ?string
    {
        $linha = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $item->business_id)->where('t.type', 'purchase')->where('t.id', $compraId)->where('l.product_id', $item->product_id)
            ->orderByDesc('l.id')->first(['l.purchase_price_inc_tax', 't.contact_id', 't.status']);
        if ($linha === null) {
            throw new RegraDaOficina('Esta compra não tem a peça desta OS.');
        }
        $this->ficha->salvarItem($item, ['compra_id' => $compraId, 'fornecedor_id' => $linha->contact_id, 'custo' => $linha->purchase_price_inc_tax]);

        return $linha->status === 'received' ? $this->receber($item, (float) $linha->purchase_price_inc_tax) : null;
    }

    /** A compra já ligada a uma OS aberta deu entrada no estoque: é a mesma chegada, sem ninguém precisar clicar. */
    public function compraChegou(int $businessId, int $compraId): void
    {
        $itens = DB::table('oficina_os_item_fichas as f')->join('service_orders as o', 'o.id', '=', 'f.service_order_id')
            ->where('f.business_id', $businessId)->where('o.business_id', $businessId)->where('f.compra_id', $compraId)
            ->whereNull('o.deleted_at')->whereNull('o.transaction_id')->whereNotIn('o.status', ['concluida', 'entregue', 'cancelada'])
            ->orderBy('f.item_id')->pluck('f.recebido_em', 'f.item_id');
        foreach ($itens as $id => $recebido) {
            $item = ServiceOrderItem::withoutGlobalScope('business_id') // SUPERADMIN: empresa da compra, explícita
                ->where('business_id', $businessId)->find($id);
            if ($item === null) {
                continue;
            }
            try {
                // Quem já tinha marcado "Peça chegou" antes da entrada no estoque só precisa da separação.
                $recebido === null ? $this->ligarCompra($item, $compraId) : $this->estoque->separarChegada($item);
            } catch (\Throwable $e) { // um item com problema não tira a vez dos outros
                Log::warning('OficinaAuto: a peça da compra não foi separada', ['business_id' => $businessId, 'item' => (int) $id, 'compra' => $compraId, 'erro' => $e->getMessage()]);
            }
        }
    }

    /** Pede preço a vários fornecedores pela cotação de Compras. @param list<int> $itens @param list<int> $fornecedores */
    public function cotar(ServiceOrder $os, array $itens, array $fornecedores, int $userId): int
    {
        $pecas = $this->ficha->itens($os)->filter(fn ($p) => in_array((int) $p->item->id, $itens, true) && $p->item->product_id !== null)->values();
        if ($pecas->isEmpty()) {
            throw new RegraDaOficina('Escolha ao menos uma peça com cadastro.');
        }
        $variacoes = DB::table('variations')->whereIn('product_id', $pecas->pluck('item.product_id'))->whereNull('deleted_at')->orderByDesc('id')->pluck('id', 'product_id');

        return app(\Modules\Compras\Services\CotacaoDeCompra::class)->criar((int) $os->business_id, (int) $this->estoque->localDaOs($os),
            $pecas->map(fn ($p) => ['variation_id' => (int) $variacoes[$p->item->product_id],
                'quantidade' => (string) $p->item->quantidade])->all(), $fornecedores, $userId, 'oficina_os', (int) $os->id);
    }

    /** Peças e serviços de terceiro pedidos e ainda não recebidos. @return Collection<int,object> */
    public function encomendas(int $businessId, bool $soAtrasadas = false): Collection
    {
        return DB::table('oficina_os_item_fichas as f')->join('oficina_service_order_items as i', 'i.id', '=', 'f.item_id')
            ->join('service_orders as o', 'o.id', '=', 'f.service_order_id')->leftJoin('contacts as c', 'c.id', '=', 'f.fornecedor_id')
            ->leftJoin('vehicles as v', 'v.id', '=', 'o.vehicle_id')
            ->where('f.business_id', $businessId)->whereNull('i.deleted_at')->whereNull('o.deleted_at')->whereNull('f.recebido_em')
            ->whereNotIn('o.status', ['concluida', 'entregue', 'cancelada'])
            ->where(fn ($q) => $q->where('f.origem', 'encomenda')->orWhere('i.tipo', ServiceOrderItem::TIPO_SERVICO_TERCEIRO))
            ->when($soAtrasadas, fn ($q) => $q->where('f.previsto_para', '<', now()->toDateString()))
            ->orderByRaw('f.previsto_para IS NULL, f.previsto_para')
            ->get(['f.item_id', 'f.service_order_id as os', 'i.tipo', 'i.descricao', 'i.quantidade', 'f.previsto_para', 'c.name as fornecedor', 'v.plate as placa'])
            ->map(function (object $l) {
                $l->atrasada = $l->previsto_para !== null && $l->previsto_para < now()->toDateString();

                return $l;
            });
    }

    /** Cascos que ainda têm de voltar para o fornecedor; com `casco_fornecedor`, também os que ele ainda deve. @return Collection<int,\stdClass> */
    public function cascos(int $businessId): Collection
    {
        $casco = app(CascoDoFornecedor::class);
        if ($casco->ligado($businessId)) {
            return $casco->pendentes($businessId);
        }

        return DB::table('oficina_os_item_fichas as f')->join('oficina_service_order_items as i', 'i.id', '=', 'f.item_id')
            ->leftJoin('contacts as c', 'c.id', '=', 'f.fornecedor_id')
            ->where('f.business_id', $businessId)->whereNull('i.deleted_at')->where('f.casco_valor', '>', 0)->whereNull('f.casco_devolvido_em')
            ->orderBy('f.id')->get(['f.item_id', 'f.service_order_id as os', 'i.descricao', 'f.casco_valor', 'c.name as fornecedor']);
    }

    public function retirar(ServiceOrderItem $item, int $userId): void
    {
        if (DB::table('users')->where('business_id', $item->business_id)->where('id', $userId)->doesntExist()) {
            throw new RegraDaOficina('Usuário não encontrado.');
        }
        $this->ficha->salvarItem($item, ['retirada_por' => $userId, 'retirada_em' => now()]);
    }

    /** Peça com defeito: marca e registra quanto o fornecedor devolveu (o lucro da OS passa a contar com isso). */
    public function defeito(ServiceOrderItem $item, float $recuperado, string $motivo): void
    {
        $this->ficha->salvarItem($item, ['defeito_em' => $this->ficha->item($item)->defeito_em ?? now(), 'defeito_recuperado' => $recuperado]);
        $this->ficha->evento((int) $item->business_id, 'peca_com_defeito', ['item' => (int) $item->id, 'motivo' => $motivo, 'recuperado' => $recuperado], (int) $item->service_order_id);
    }

    /** Preço sugerido pela faixa de custo: peça barata leva margem maior. */
    public function precoPelaFaixa(int $businessId, float $custo): float
    {
        $faixas = collect((array) $this->recursos->ajuste($businessId, 'margens'));
        $faixa = $faixas->first(fn ($f) => $f['ate'] === null || $custo <= (float) $f['ate']) ?? ['pct' => 0];

        return round($custo * (1 + (float) $faixa['pct'] / 100), 2);
    }

    /**
     * Lucro da OS, antes ou depois de fechar. Custo da peça: o informado na OS ou, sem ele, o custo do cadastro.
     *
     * @return array{receita:float,pecas:float,terceiros:float,mao_de_obra:float,cartao:float,comissao:float,recuperado:float,lucro:float,margem_pct:?float,sem_custo:list<string>,falta_na_mao_de_obra:?string} `falta_na_mao_de_obra`: por que o gasto com a mão de obra cobrada não entrou na conta ('equipe' desligada, 'custo' da hora ou 'tempo')
     */
    public function lucro(ServiceOrder $os): array
    {
        $biz = (int) $os->business_id;
        $ajustes = $this->recursos->ajustes($biz);
        $itens = $this->ficha->itens($os);
        $cadastro = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)
            ->whereIn('p.id', $itens->pluck('item.product_id')->filter()->all())->orderByDesc('v.id')->pluck('v.dpp_inc_tax', 'p.id');
        $r = ['receita' => 0.0, 'pecas' => 0.0, 'terceiros' => 0.0, 'recuperado' => 0.0];
        $semCusto = [];
        foreach ($itens as $p) {
            $r['receita'] += (float) $p->item->valor_total;
            $r['recuperado'] += (float) $p->ficha->defeito_recuperado;
            if ($p->item->tipo === ServiceOrderItem::TIPO_MAO_OBRA || $p->ficha->origem === 'cliente') {
                continue;
            }
            $custo = $p->ficha->custo ?? $p->ficha->custo_previsto ?? $cadastro[$p->item->product_id] ?? null;
            if ((float) $custo <= 0) {
                $semCusto[] = (string) $p->item->descricao;
            }
            $r[$p->item->tipo === ServiceOrderItem::TIPO_PECA ? 'pecas' : 'terceiros'] += (float) $custo * (float) $p->item->quantidade;
        }
        $casco = app(CascoDoFornecedor::class);
        $cascoRecusado = $casco->ligado($biz) ? $casco->recusadoNaOs($biz, (int) $os->id) : 0.0;
        $r['pecas'] += $cascoRecusado;
        $minutos = app(TemposDaOs::class)->minutos($biz, (int) $os->id);
        $ficha = $this->ficha->os($os);
        $r['mao_de_obra'] = $minutos / 60 * (float) $ajustes['custo_hora'];
        $r['cartao'] = $r['receita'] * (float) ($ficha->taxa_cartao_pct ?? $ajustes['taxa_cartao_pct']) / 100;
        $r['comissao'] = (float) DB::table('oficina_comissoes')->where('business_id', $biz)->where('service_order_id', $os->id)->whereNull('estornada_em')->sum('valor');
        $r = array_map(fn ($v) => round($v, 2), $r);
        $r['lucro'] = round($r['receita'] - $r['pecas'] - $r['terceiros'] - $r['mao_de_obra'] - $r['cartao'] - $r['comissao'] + $r['recuperado'], 2);

        $cobrouMaoDeObra = $itens->contains(fn ($p) => $p->item->tipo === ServiceOrderItem::TIPO_MAO_OBRA && (float) $p->item->valor_total > 0);
        $falta = ! $cobrouMaoDeObra || $r['mao_de_obra'] > 0 || $r['comissao'] > 0 ? null
            : (! $this->recursos->ligado($biz, 'equipe') ? 'equipe' : ((float) $ajustes['custo_hora'] > 0 ? 'tempo' : 'custo'));

        return $r + ['margem_pct' => $r['receita'] > 0 ? round($r['lucro'] * 100 / $r['receita'], 1) : null, 'sem_custo' => $semCusto, 'falta_na_mao_de_obra' => $falta]
            + ($cascoRecusado > 0 ? ['casco_recusado' => $cascoRecusado] : []);
    }

    private function reais(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }
}
