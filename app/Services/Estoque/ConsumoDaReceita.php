<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Para onde foi o insumo entre duas contagens (US-ESTOQUE-051). Só lê.
 *
 *   saiu de fato   = contado na abertura + o que entrou − contado no fechamento
 *   sem explicação = saiu de fato − vendido pela ficha − usado nas ordens − perda lançada
 *
 * Abertura e fechamento são a primeira e a última contagem fechada do produto na filial dentro do período, e só conta o
 * que se moveu entre as duas. O ajuste que a própria contagem gerou não é perda: é a diferença que se quer explicar.
 *
 * "Vendido pela ficha" é a linha de insumo que cada venda gravou: ingrediente do prato e insumo do adicional (linhas
 * `children_type = combo`) ou o próprio produto vendido. Vale a ficha do dia da venda, e nada precisa ser recalculado aqui.
 *
 * Não acusa falta quando falta dado: sem as duas contagens; com prato ou adicional vendido sem ficha na filial; ou com
 * lançamento de data trocada, que se vê quando o saldo do sistema entre as contagens não anda igual aos documentos.
 * Tier 0 (ADR 0093): a empresa é sempre explícita; a filial vem do que o usuário pode ver.
 */
final class ConsumoDaReceita
{
    private const FOLGA = 0.00005;

    public function __construct(private readonly MovimentosDoEstoque $movimentos) {}

    /**
     * @param  list<int>|null  $filiais  nulo = todas
     * @return Collection<int, array<string, mixed>> produto e filial, com `situacao`: falta, sobra, bate, sem_contagem, sem_ficha ou datas
     */
    public function insumos(int $empresa, ?array $filiais, string $de, string $ate): Collection
    {
        $contados = $this->contagens($empresa, $filiais, $de, $ate)->orderBy('i.created_at')->orderBy('i.id')
            ->get(['c.location_id', 'i.variation_id', 'i.qtd_contada', 'i.saldo_no_momento', 'i.created_at'])->groupBy(fn ($i) => "{$i->location_id}-{$i->variation_id}");
        $pedido = $this->pedidoNoPeriodo($empresa, $filiais, $de, $ate);
        $chaves = $contados->keys()->merge($pedido->keys())->unique()->values();
        $movidos = $this->entreContagens($empresa, $filiais, $de, $ate);
        $cadastro = Listas::comProduto(DB::query()->fromSub(DB::table('variations')->whereIn('id', $chaves->map(fn ($k) => (int) explode('-', $k)[1])->unique())->select('id as variation_id'), 'x'), $empresa, 'x.variation_id')
            ->selectRaw('v.id, '.Listas::produto().' as nome, un.short_name as unidade, COALESCE(v.default_purchase_price, 0) as custo')->get()->keyBy('id');
        $semFicha = $this->semFicha($empresa, $filiais, $de, $ate)->where('dispensado', false)->pluck('location_id')->unique()->all();

        /** @var Collection<int, array<string, mixed>> $linhas */
        $linhas = $chaves->map(function (string $chave) use ($contados, $pedido, $movidos, $cadastro, $semFicha): ?array {
            [$local, $variacao] = array_map('intval', explode('-', $chave));
            $p = $cadastro->get($variacao);
            if ($p === null) {
                return null;
            }
            $linha = ['location_id' => $local, 'variation_id' => $variacao, 'produto' => $p->nome, 'unidade' => $p->unidade, 'custo' => (float) $p->custo, 'abertura' => null, 'entrou' => null,
                'fechamento' => null, 'saiu' => null, 'ficha' => (float) ($pedido->get($chave)->ficha ?? 0), 'ordens' => (float) ($pedido->get($chave)->ordens ?? 0), 'perda' => null, 'sem_explicacao' => null, 'valor' => null];
            $leituras = $contados->get($chave, collect());
            if ($leituras->count() < 2) {
                return $linha + ['situacao' => 'sem_contagem'];
            }

            return self::conta($linha, $leituras->first(), $leituras->last(), $movidos->get($chave, collect())->keyBy('tipo')->all(), in_array($local, $semFicha, true));
        })->filter()->values();

        return $linhas;
    }

    /**
     * Prato, serviço ou adicional vendido sem baixar insumo nenhum. `dispensado`: a empresa disse que não leva insumo.
     *
     * @param  list<int>|null  $filiais
     * @return Collection<int, \stdClass> location_id, variation_id, produto, vendidos, dispensado
     */
    public function semFicha(int $empresa, ?array $filiais, string $de, string $ate): Collection
    {
        return $this->vendidos($empresa, $filiais, $de, $ate)->join('variations as v', 'v.id', '=', 'l.variation_id')
            ->leftJoin('estoque_sem_insumo as x', fn ($j) => $j->on('x.variation_id', '=', 'l.variation_id')->on('x.business_id', '=', 't.business_id'))
            ->where('t.type', 'sell')->where('p.enable_stock', 0)->whereRaw("COALESCE(l.children_type, '') <> 'combo'")
            ->whereNotExists(fn ($q) => $q->from('transaction_sell_lines as f')->whereColumn('f.parent_sell_line_id', 'l.id')->where('f.children_type', 'combo'))
            ->groupBy('t.location_id', 'l.variation_id')->havingRaw('SUM(l.quantity - l.quantity_returned) > 0')->orderBy('produto')
            ->selectRaw("t.location_id, l.variation_id, MAX(IF(p.type = 'modifier', CONCAT('Adicional ', v.name), ".Listas::produto().')) as produto, SUM(l.quantity - l.quantity_returned) as vendidos, MAX(x.id) as dispensa')
            ->get()->each(function (\stdClass $l): void {
                $l->dispensado = $l->dispensa !== null;
            });
    }

    /** @param  array<string, mixed>  $linha  @param  array<string, \stdClass>  $movidos  por tipo de documento  @return array<string, mixed> */
    private static function conta(array $linha, \stdClass $abre, \stdClass $fecha, array $movidos, bool $semFicha): array
    {
        $soma = fn (string ...$tipos): float => array_sum(array_map(fn (string $t) => (float) ($movidos[$t]->fisico ?? 0), $tipos));
        $linha['abertura'] = (float) $abre->qtd_contada;
        $linha['fechamento'] = (float) $fecha->qtd_contada;
        $linha['entrou'] = round($soma('purchase', 'purchase_transfer', 'production_purchase', 'opening_stock', 'purchase_return', 'sell_transfer'), 4);
        $linha['ficha'] = round(0 - $soma('sell', 'sell_return'), 4);
        $linha['ordens'] = round(0 - $soma('production_sell'), 4);
        $linha['perda'] = round(0 - $soma('stock_adjustment'), 4);
        $linha['saiu'] = round($linha['abertura'] + $linha['entrou'] - $linha['fechamento'], 4);

        $andou = (float) $fecha->saldo_no_momento - (float) $abre->saldo_no_momento;
        if (abs($andou - array_sum(array_map(fn (\stdClass $m) => (float) $m->livro, $movidos))) > self::FOLGA) {
            return $linha + ['situacao' => 'datas'];
        }
        $falta = round($linha['saiu'] - $linha['ficha'] - $linha['ordens'] - $linha['perda'], 4);
        if ($falta > self::FOLGA && $semFicha) {
            return $linha + ['situacao' => 'sem_ficha'];
        }

        return ['sem_explicacao' => $falta, 'valor' => round($falta * $linha['custo'], 2)] + $linha
            + ['situacao' => match (true) { $falta > self::FOLGA => 'falta', $falta < -self::FOLGA => 'sobra', default => 'bate' }];
    }

    /** O que se moveu entre a primeira e a última contagem de cada produto. @param list<int>|null $filiais @return Collection<string, Collection<int, \stdClass>> */
    private function entreContagens(int $empresa, ?array $filiais, string $de, string $ate): Collection
    {
        $janela = $this->contagens($empresa, $filiais, $de, $ate)->groupBy('c.location_id', 'i.variation_id')->havingRaw('COUNT(*) > 1')
            ->selectRaw('c.location_id, i.variation_id, MIN(i.created_at) as abre, MAX(i.created_at) as fecha');
        // Os dois documentos que a aprovação de uma contagem gera: mudam o saldo, não a prateleira.
        $daContagem = DB::table('estoque_contagens')->where('business_id', $empresa)->where('ajustada_em', '>=', $de.' 00:00:00')->get(['ajuste_transaction_id', 'entrada_transaction_id'])
            ->flatMap(fn ($c) => [(int) $c->ajuste_transaction_id, (int) $c->entrada_transaction_id])->push(0)->unique()->implode(',');

        return $this->movimentos->consulta($empresa, $filiais)->joinSub($janela, 'j', fn ($j) => $j->on('j.variation_id', '=', 'm.variation_id')->on('j.location_id', '=', 'm.location_id'))
            ->whereBetween('m.dia', [$de, $ate])->whereColumn('m.quando', '>', 'j.abre')->whereColumn('m.quando', '<=', 'j.fecha')
            ->groupBy('m.location_id', 'm.variation_id', 'm.tipo')
            ->selectRaw("m.location_id, m.variation_id, m.tipo, SUM(m.qtd) as livro, SUM(IF(m.documento IN ({$daContagem}), 0, m.qtd)) as fisico")
            ->get()->groupBy(fn ($m) => "{$m->location_id}-{$m->variation_id}");
    }

    /** O que fichas e ordens consumiram no período inteiro: diz quais produtos são insumo. @param list<int>|null $filiais @return Collection<string, \stdClass> */
    private function pedidoNoPeriodo(int $empresa, ?array $filiais, string $de, string $ate): Collection
    {
        return $this->vendidos($empresa, $filiais, $de, $ate)->where('p.enable_stock', 1)
            ->where(fn ($q) => $q->where('t.type', 'production_sell')->orWhere('l.children_type', 'combo'))
            ->groupBy('t.location_id', 'l.variation_id')
            ->selectRaw("t.location_id, l.variation_id, SUM(IF(t.type = 'sell', l.quantity - l.quantity_returned, 0)) as ficha, SUM(IF(t.type = 'sell', 0, l.quantity)) as ordens")
            ->get()->keyBy(fn ($l) => "{$l->location_id}-{$l->variation_id}");
    }

    /** @param list<int>|null $filiais */
    private function vendidos(int $empresa, ?array $filiais, string $de, string $ate): Builder
    {
        return DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('t.business_id', $empresa)->where('p.business_id', $empresa)->whereIn('t.type', ['sell', 'production_sell'])->where('t.status', 'final')
            ->whereBetween('t.transaction_date', [$de.' 00:00:00', $ate.' 23:59:59'])->when($filiais !== null, fn ($q) => $q->whereIn('t.location_id', $filiais));
    }

    /** @param list<int>|null $filiais */
    private function contagens(int $empresa, ?array $filiais, string $de, string $ate): Builder
    {
        return DB::table('estoque_contagem_itens as i')->join('estoque_contagens as c', 'c.id', '=', 'i.contagem_id')->where('c.business_id', $empresa)->where('i.business_id', $empresa)
            ->whereIn('c.status', ['fechada', 'ajustada'])->whereBetween('i.created_at', [$de.' 00:00:00', $ate.' 23:59:59'])->when($filiais !== null, fn ($q) => $q->whereIn('c.location_id', $filiais));
    }
}
