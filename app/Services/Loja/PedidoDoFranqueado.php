<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contracts\Financeiro\ContaAReceberDaOrigem;
use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Domain\Devolucao\Services\VendaDoAcerto;
use App\Services\Purchase\GradeLayoutBuilder;
use Illuminate\Support\Facades\DB;

/**
 * A mercadoria que o franqueado pede à rede (caso G13, chave `franquia`, UC-VLOJ-695 a 697).
 *
 *   enviado → aprovado → separado → concluído        (recusado ou cancelado enquanto não concluiu)
 *
 * Concluir usa o que já existe, uma vez: a loja dele está neste sistema = transferência (e, se a rede cobra a mercadoria, uma
 * conta a receber pelo preço do pedido); a loja dele é de fora = venda a prazo para ele. O preço é o da tabela do contrato e
 * fica gravado no pedido. O custo da rede nunca vai para a tela do franqueado. Tier 0: empresa sempre explícita.
 */
final class PedidoDoFranqueado
{
    public const ORIGEM = 'franquia_mercadoria';

    public const SITUACOES = ['enviado' => 'Esperando aprovação', 'aprovado' => 'Aprovado', 'separado' => 'Separado', 'concluido' => 'Entregue', 'recusado' => 'Recusado', 'cancelado' => 'Cancelado'];

    private const EPS = 0.00001;

    public function __construct(
        private readonly FranqueadosDaRede $franqueados,
        private readonly MovimentoEntreLojas $movimento,
        private readonly VendaDoAcerto $venda,
        private readonly ContaAReceberDaOrigem $contas,
        private readonly GradeLayoutBuilder $layout,
    ) {}

    /** A grade da peça com o preço deste franqueado. @return array<string, mixed> */
    public function grade(int $biz, int $franqueado, int $produto): array
    {
        $f = $this->franqueados->um($biz, $franqueado);
        $p = DB::table('products')->where('business_id', $biz)->where('id', $produto)->whereNull('deleted_at')->where('enable_stock', 1)->whereIn('type', ['single', 'variable'])->first(['id', 'name', 'type']);
        abort_if($p === null, 404);
        $v = DB::table('variations')->where('product_id', $produto)->whereNull('deleted_at')->orderBy('id')->get(['id', 'name']);

        return ['product_id' => (int) $p->id, 'nome' => (string) $p->name, 'precos' => (object) $this->precos($biz, $f, $v->pluck('id')->map(fn ($i) => (int) $i)->all())]
            + $this->layout->build((string) $p->type, $v->map(fn ($x) => ['id' => (int) $x->id, 'name' => (string) $x->name])->all());
    }

    /** @param list<array{variation_id: int, quantidade: float}> $itens */
    public function criar(int $biz, int $franqueado, ?int $destino, array $itens, ?string $observacao, string $chave, int $userId): int
    {
        $f = $this->franqueados->um($biz, $franqueado);
        $lojas = array_column($this->franqueados->lojas($biz)[$franqueado] ?? [], 'id');
        if ($destino === null ? ! $f->de_fora : ! in_array($destino, $lojas, true)) {
            throw new LojaException('Escolha para qual loja do franqueado é o pedido.');
        }
        if ($f->fim !== null && $f->fim < now()->toDateString()) {
            throw new LojaException('O contrato deste franqueado acabou.');
        }
        $precos = $this->precos($biz, $f, array_column($itens, 'variation_id'));

        return DB::transaction(function () use ($biz, $franqueado, $destino, $itens, $observacao, $chave, $userId, $precos) {
            DB::table('loja_franqueados')->where('id', $franqueado)->lockForUpdate()->first(['id']);
            $ja = DB::table('loja_franquia_pedidos')->where('business_id', $biz)->where('chave', $chave)->value('id');
            if ($ja !== null) {
                return (int) $ja; // clique duplo
            }
            $linhas = [];
            $total = 0.0;
            foreach ($itens as $i) {
                if (! isset($precos[$i['variation_id']])) {
                    throw new LojaException('Uma das peças não existe mais no cadastro, ou não controla estoque.');
                }
                $linhas[] = ['business_id' => $biz, 'variation_id' => $i['variation_id'], 'pedida' => $i['quantidade'], 'preco' => $precos[$i['variation_id']]];
                $total += $i['quantidade'] * $precos[$i['variation_id']];
            }
            $id = (int) DB::table('loja_franquia_pedidos')->insertGetId(['business_id' => $biz, 'franqueado_id' => $franqueado, 'destino_id' => $destino, 'total' => round($total, 2), 'observacao' => $observacao, 'chave' => $chave, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('loja_franquia_pedido_itens')->insert(array_map(fn (array $l) => $l + ['pedido_id' => $id], $linhas));

            return $id;
        });
    }

    /** A rede pode aprovar menos do que foi pedido, nunca mais. @param array<int, float> $quantidades item => quantidade */
    public function aprovar(int $biz, int $id, array $quantidades, int $userId): void
    {
        $this->mudar($biz, $id, ['enviado'], function () use ($id, $quantidades, $userId) {
            $total = $this->gravarQuantidades($id, 'pedida', 'aprovada', $quantidades, 'Aprovar mais do que foi pedido não dá: peça um pedido novo.');

            return ['situacao' => 'aprovado', 'total' => $total, 'aprovado_por' => $userId];
        });
    }

    /** O que saiu da prateleira para a caixa. Faltou peça = separa menos. @param array<int, float> $quantidades */
    public function separar(int $biz, int $id, int $origem, array $quantidades, int $userId): void
    {
        $this->mudar($biz, $id, ['aprovado'], function (object $p) use ($biz, $id, $origem, $quantidades, $userId) {
            if (in_array($origem, array_column($this->franqueados->lojas($biz)[(int) $p->franqueado_id] ?? [], 'id'), true)) {
                throw new LojaException('A mercadoria sai de uma loja da rede, e não da loja do próprio franqueado.');
            }
            $total = $this->gravarQuantidades($id, 'aprovada', 'separada', $quantidades, 'Separou mais do que foi aprovado. Confira as quantidades.');
            $this->conferirSaldo($id, $origem);

            return ['situacao' => 'separado', 'total' => $total, 'origem_id' => $origem, 'separado_por' => $userId];
        });
    }

    /** Vira transferência ou venda. Com vencimento, a mercadoria transferida é cobrada. @return array{transferencia_id: ?int, venda_id: ?int} */
    public function concluir(int $biz, int $id, ?string $vencimento, int $userId): array
    {
        return DB::transaction(function () use ($biz, $id, $vencimento, $userId) {
            $p = $this->pedido($biz, $id, true);
            if ($p->situacao === 'concluido') {
                return ['transferencia_id' => $p->transferencia_id === null ? null : (int) $p->transferencia_id, 'venda_id' => $p->venda_id === null ? null : (int) $p->venda_id];
            }
            if ($p->situacao !== 'separado') {
                throw new LojaException('Separe as peças antes de mandar.');
            }
            $f = $this->franqueados->um($biz, (int) $p->franqueado_id);
            $itens = DB::table('loja_franquia_pedido_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->where('i.pedido_id', $id)->where('i.separada', '>', 0)->orderBy('i.id')->get(['i.variation_id', 'i.separada', 'i.preco', 'v.product_id']);
            $this->conferirSaldo($id, (int) $p->origem_id);
            $nota = 'Pedido de franqueado nº '.$id;
            $feito = ['transferencia_id' => null, 'venda_id' => null];
            if ($p->destino_id !== null) {
                $feito['transferencia_id'] = (int) $this->movimento->levar($biz, (int) $p->origem_id, (int) $p->destino_id, $itens->map(fn ($i) => ['variation_id' => (int) $i->variation_id, 'quantidade' => (float) $i->separada])->all(), $nota, $userId)->id;
                if ($vencimento !== null && (float) $p->total > 0
                    && ! $this->contas->lancar($biz, self::ORIGEM, $id, (int) $f->contact_id, (float) $p->total, $vencimento, now()->format('Y-m'), 'Mercadoria do '.mb_strtolower($nota), $userId)) {
                    throw new LojaException('O Financeiro não está ligado, então não há onde lançar a cobrança.');
                }
            } else {
                if ($vencimento === null) {
                    throw new LojaException('Informe quando o franqueado paga esta mercadoria.');
                }
                try {
                    $feito['venda_id'] = (int) $this->venda->criar($biz, (int) $p->origem_id, (int) $f->contact_id, $itens->map(fn ($i) => ['product_id' => (int) $i->product_id, 'variation_id' => (int) $i->variation_id, 'quantidade' => (float) $i->separada, 'preco' => (float) $i->preco])->all(),
                        'prazo', $vencimento, $nota, $userId, 'franqueado', null, ['sem_caixa' => true])['venda']->id;
                } catch (ConsignacaoRecusada $e) {
                    throw new LojaException($e->getMessage());
                }
            }
            DB::table('loja_franquia_pedidos')->where('id', $id)->update($feito + ['situacao' => 'concluido', 'concluido_por' => $userId, 'updated_at' => now()]);

            return $feito;
        });
    }

    /** O franqueado desiste enquanto ninguém aprovou; a rede recusa até mandar. */
    public function encerrar(int $biz, int $id, bool $daRede, ?string $motivo): void
    {
        $this->mudar($biz, $id, $daRede ? ['enviado', 'aprovado', 'separado'] : ['enviado'], fn () => ['situacao' => $daRede ? 'recusado' : 'cancelado', 'motivo' => $motivo === null ? null : mb_substr($motivo, 0, 200)]);
    }

    /** @param list<int> $franqueados @return list<array<string, mixed>> os abertos primeiro */
    public function lista(int $biz, array $franqueados): array
    {
        return DB::table('loja_franquia_pedidos as p')->join('loja_franqueados as f', 'f.id', '=', 'p.franqueado_id')->join('contacts as c', 'c.id', '=', 'f.contact_id')->leftJoin('business_locations as l', 'l.id', '=', 'p.destino_id')
            ->where('p.business_id', $biz)->whereIn('p.franqueado_id', $franqueados)->orderByRaw("FIELD(p.situacao, 'enviado', 'aprovado', 'separado') = 0")->orderByDesc('p.id')->limit(100)
            ->get(['p.id', 'p.situacao', 'p.total', 'p.created_at', 'c.name', 'l.name as loja'])
            ->map(fn (object $p) => ['id' => (int) $p->id, 'situacao' => (string) $p->situacao, 'nome' => (string) $p->name, 'loja' => $p->loja, 'total' => (float) $p->total, 'quando' => (string) $p->created_at])->all();
    }

    /** @return array<string, mixed> */
    public function detalhe(int $biz, int $id, bool $daRede): array
    {
        $p = $this->pedido($biz, $id);
        $itens = DB::table('loja_franquia_pedido_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as d', 'd.id', '=', 'v.product_id')->where('i.pedido_id', $id)->orderBy('d.name')->orderBy('i.id')
            ->get(['i.id', 'i.variation_id', 'd.name', 'v.name as grade', 'v.sub_sku', 'i.pedida', 'i.aprovada', 'i.separada', 'i.preco']);
        // Saldo da rede é assunto da rede.
        $saldos = $daRede ? DB::table('variation_location_details as s')->join('business_locations as l', 'l.id', '=', 's.location_id')->where('l.business_id', $biz)->whereIn('s.variation_id', $itens->pluck('variation_id'))->get(['s.variation_id', 's.location_id', 's.qty_available'])->groupBy('variation_id') : collect();
        $conta = $p->destino_id === null ? null : ($this->contas->situacoes($biz, self::ORIGEM, [$id])[$id] ?? null);

        return ['id' => $id, 'franqueado_id' => (int) $p->franqueado_id, 'situacao' => (string) $p->situacao, 'total' => (float) $p->total, 'observacao' => $p->observacao, 'motivo' => $p->motivo, 'de_fora' => $p->destino_id === null,
            'origem_id' => $p->origem_id === null ? null : (int) $p->origem_id, 'venda_id' => $daRede && $p->venda_id !== null ? (int) $p->venda_id : null, 'transferencia_id' => $daRede && $p->transferencia_id !== null ? (int) $p->transferencia_id : null, 'conta' => $conta,
            'itens' => $itens->map(fn (object $i) => ['id' => (int) $i->id, 'nome' => $i->name.($i->grade === 'DUMMY' ? '' : ' '.$i->grade), 'sku' => (string) $i->sub_sku, 'pedida' => (float) $i->pedida, 'aprovada' => $i->aprovada === null ? null : (float) $i->aprovada,
                'separada' => $i->separada === null ? null : (float) $i->separada, 'preco' => (float) $i->preco, 'saldos' => (object) ($saldos->get($i->variation_id)?->pluck('qty_available', 'location_id')->map(fn ($q) => (float) $q)->all() ?? [])])->all()];
    }

    public function pedido(int $biz, int $id, bool $travar = false): object
    {
        $p = DB::table('loja_franquia_pedidos')->where('business_id', $biz)->where('id', $id)->when($travar, fn ($q) => $q->lockForUpdate())->first();
        abort_if($p === null, 404);

        return $p;
    }

    /** @param list<string> $de @param callable(object): array<string, mixed> $campos */
    private function mudar(int $biz, int $id, array $de, callable $campos): void
    {
        DB::transaction(function () use ($biz, $id, $de, $campos) {
            $p = $this->pedido($biz, $id, true);
            if (! in_array($p->situacao, $de, true)) {
                throw new LojaException('Este pedido já está '.mb_strtolower(self::SITUACOES[$p->situacao] ?? $p->situacao).'. Recarregue a tela.');
            }
            DB::table('loja_franquia_pedidos')->where('id', $id)->update($campos($p) + ['updated_at' => now()]);
        });
    }

    /** @param array<int, float> $quantidades */
    private function gravarQuantidades(int $id, string $teto, string $campo, array $quantidades, string $recusa): float
    {
        $total = $pecas = 0.0;
        foreach (DB::table('loja_franquia_pedido_itens')->where('pedido_id', $id)->lockForUpdate()->get() as $i) {
            $q = round((float) ($quantidades[(int) $i->id] ?? 0), 4);
            if ($q > (float) $i->{$teto} + self::EPS) {
                throw new LojaException($recusa);
            }
            DB::table('loja_franquia_pedido_itens')->where('id', $i->id)->update([$campo => $q]);
            $pecas += $q;
            $total += $q * (float) $i->preco;
        }
        if ($pecas <= self::EPS) {
            throw new LojaException('Nenhuma peça ficou no pedido. Se não vai atender, recuse o pedido.');
        }

        return round($total, 2);
    }

    private function conferirSaldo(int $id, int $origem): void
    {
        $falta = DB::table('loja_franquia_pedido_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as s', fn ($j) => $j->on('s.variation_id', '=', 'i.variation_id')->where('s.location_id', $origem))
            ->where('i.pedido_id', $id)->where('i.separada', '>', 0)->groupBy('i.id', 'i.separada', 'p.name', 'v.name')->havingRaw('COALESCE(SUM(s.qty_available), 0) + 0.00001 < i.separada')->first(['p.name', 'v.name as grade', 'i.separada', DB::raw('COALESCE(SUM(s.qty_available), 0) as tem')]);
        if ($falta !== null) {
            throw new LojaException($falta->name.($falta->grade === 'DUMMY' ? '' : ' '.$falta->grade).': a loja tem '.MovimentoEntreLojas::qtd((float) $falta->tem).' e o pedido leva '.MovimentoEntreLojas::qtd((float) $falta->separada).'.');
        }
    }

    /** O preço da tabela do contrato; peça fora dela, ou contrato sem tabela, o de loja. @param list<int> $variacoes @return array<int, float> */
    private function precos(int $biz, object $f, array $variacoes): array
    {
        $saida = [];
        foreach (DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('variation_group_prices as g', fn ($j) => $j->on('g.variation_id', '=', 'v.id')->where('g.price_group_id', '=', (int) $f->selling_price_group_id))
            ->where('p.business_id', $biz)->where('p.enable_stock', 1)->whereNull('p.deleted_at')->whereNull('v.deleted_at')->whereIn('p.type', ['single', 'variable'])->whereIn('v.id', $variacoes)->get(['v.id', 'v.sell_price_inc_tax', 'g.price_inc_tax', 'g.price_type']) as $v) {
            $deLoja = (float) $v->sell_price_inc_tax;
            $saida[(int) $v->id] = round($v->price_inc_tax === null ? $deLoja : ($v->price_type === 'fixed' ? (float) $v->price_inc_tax : (float) $v->price_inc_tax * $deLoja / 100), 2);
        }

        return $saida;
    }
}
