<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * A sacola que o cliente monta no terminal (caso G12, chave `autoatendimento`, UC-VLOJ-681 a 683). O que vira pedido e o que
 * é pago está em `PedidoDoTerminal`.
 *
 *   preço da peça = o do caixa desta loja: tabela da loja, com a promoção do dia e o leve e pague que estiverem ligados.
 *
 * O aparelho não manda preço nem decide nada: manda um código de peça. Tirar peça já lida é pedido, e só a atendente libera,
 * da tela dela. O que volta ao aparelho nunca leva nome, CPF ou qualquer dado de cliente. Tier 0: empresa e loja do terminal.
 */
final class Autoatendimento
{
    private const PECAS = 50;

    public function __construct(private readonly PromocaoNoCaixa $promocao, private readonly LevePague $levePague) {}

    /** O que a tela do terminal mostra. @return array<string, mixed> */
    public function estado(object $t): array
    {
        $p = $this->pedidoDaTela($t);
        $sacola = $this->sacolaDaLoja($t);
        $base = ['chamou' => DB::table('loja_terminais')->where('id', $t->id)->whereNotNull('chamou_em')->exists(), 'sacola' => $sacola];
        if ($p === null) {
            return $base + ['situacao' => 'vazio', 'itens' => [], 'total' => 0.0, 'pecas' => 0];
        }
        $conta = $this->conta($t, (int) $p->id);

        return $base + ['situacao' => (string) $p->situacao, 'itens' => $conta['itens'], 'pecas' => $conta['pecas'], 'total' => $p->situacao === 'montando' ? $conta['total'] : (float) $p->total,
            'codigo' => $p->codigo, 'conferir' => (bool) $p->conferir && $p->conferido_em === null, 'motivo' => $p->situacao === 'cancelado' ? 'A atendente vai ajudar você.' : null];
    }

    public function ler(object $t, string $codigo): void
    {
        $peca = $this->achar($t, $codigo) ?? throw new LojaException('Não achei esta peça. Chame a atendente.');
        $this->montando($t, function (object $p) use ($t, $peca) {
            $ja = (int) DB::table('loja_auto_itens')->where('pedido_id', $p->id)->where('variation_id', $peca->id)->value('quantidade');
            if ((int) DB::table('loja_auto_itens')->where('pedido_id', $p->id)->sum('quantidade') >= self::PECAS) {
                throw new LojaException('São até '.self::PECAS.' peças por vez. Termine estas, ou vá ao caixa.');
            }
            if ((int) $peca->enable_stock === 1) {
                $saldo = (float) DB::table('variation_location_details')->where('location_id', $t->location_id)->where('variation_id', $peca->id)->sum('qty_available');
                // A peça está na mão do cliente e o saldo diz que não: quem resolve é gente.
                if ($saldo + 0.0001 < $ja + 1) {
                    throw new LojaException('Preciso da atendente para esta peça. Aperte "Chamar a atendente".');
                }
            }
            if ((float) $peca->preco <= 0) {
                throw new LojaException('Esta peça está sem preço. Chame a atendente.');
            }
            DB::table('loja_auto_itens')->upsert([['business_id' => $t->business_id, 'pedido_id' => $p->id, 'variation_id' => $peca->id, 'quantidade' => 1, 'tirar' => 0, 'created_at' => now(), 'updated_at' => now()]],
                ['pedido_id', 'variation_id'], ['quantidade' => DB::raw('quantidade + 1'), 'updated_at']);
        });
    }

    /** O cliente pede para tirar uma unidade. Nada sai da sacola até a atendente liberar. */
    public function pedirParaTirar(object $t, int $variacao): void
    {
        $this->montando($t, function (object $p) use ($variacao) {
            if (DB::table('loja_auto_itens')->where('pedido_id', $p->id)->where('variation_id', $variacao)->update(['tirar' => 1, 'updated_at' => now()]) === 0) {
                throw new LojaException('Esta peça não está mais na sacola.');
            }
        }, false);
    }

    public function manterPeca(object $t, int $variacao): void
    {
        $this->montando($t, fn (object $p) => DB::table('loja_auto_itens')->where('pedido_id', $p->id)->where('variation_id', $variacao)->update(['tirar' => 0, 'updated_at' => now()]), false);
    }

    /** A atendente respondeu, da tela dela. Fica escrito quem deixou tirar o quê. */
    public function responderRetirada(int $biz, int $itemId, bool $libera, int $userId, string $nome): void
    {
        DB::transaction(function () use ($biz, $itemId, $libera, $userId, $nome) {
            $pedido = DB::table('loja_auto_itens')->where('business_id', $biz)->where('id', $itemId)->value('pedido_id');
            $p = DB::table('loja_auto_pedidos')->where('business_id', $biz)->where('id', $pedido)->lockForUpdate()->first();
            $i = DB::table('loja_auto_itens')->where('id', $itemId)->where('tirar', 1)->lockForUpdate()->first();
            if ($p === null || $i === null || $p->situacao !== 'montando') {
                throw new LojaException('Este pedido já foi respondido, ou o cliente desistiu dele.');
            }
            if (! $libera) {
                DB::table('loja_auto_itens')->where('id', $itemId)->update(['tirar' => 0, 'updated_at' => now()]);

                return;
            }
            $peca = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->where('v.id', $i->variation_id)->first(['p.name', 'v.name as grade']);
            $feitas = (array) json_decode((string) $p->retiradas, true);
            $feitas[] = ['nome' => $peca === null ? '' : self::nome($peca), 'user_id' => $userId, 'por' => $nome, 'quando' => now()->toDateTimeString()];
            $i->quantidade > 1 ? DB::table('loja_auto_itens')->where('id', $itemId)->update(['quantidade' => $i->quantidade - 1, 'tirar' => 0, 'updated_at' => now()])
                : DB::table('loja_auto_itens')->where('id', $itemId)->delete();
            DB::table('loja_auto_pedidos')->where('id', $p->id)->update(['retiradas' => json_encode($feitas, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        });
    }

    public function chamar(object $t, bool $chamar): void
    {
        DB::table('loja_terminais')->where('id', $t->id)->update(['chamou_em' => $chamar ? now() : null]);
    }

    /** Limpa a tela para o próximo cliente. O pedido fechado continua valendo no caixa; a sacola aberta é abandonada. */
    public function recomecar(object $t): void
    {
        DB::transaction(function () use ($t) {
            $atual = DB::table('loja_terminais')->where('id', $t->id)->lockForUpdate()->value('pedido_id');
            DB::table('loja_auto_pedidos')->where('id', $atual)->where('situacao', 'montando')->update(['situacao' => 'abandonado', 'updated_at' => now()]);
            DB::table('loja_terminais')->where('id', $t->id)->update(['pedido_id' => null, 'chamou_em' => null]);
        });
    }

    /**
     * As peças da sacola com o preço de agora. O total é a soma do que vai para a venda (quantidade × preço com 4 casas), para
     * o terminal, o pedido e a venda dizerem o mesmo número.
     *
     * @return array{itens: list<array{id: int, variation_id: int, nome: string, quantidade: int, preco: float, cheio: float, total: float, tirar: bool}>, linhas: list<array{variation_id: int, quantidade: float, preco_unitario: float}>, pecas: int, total: float}
     */
    public function conta(object $t, int $pedidoId, ?object $sacola = null, int $sacolas = 0): array
    {
        $itens = DB::table('loja_auto_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('i.business_id', $t->business_id)->where('p.business_id', $t->business_id)->where('i.pedido_id', $pedidoId)->orderBy('i.id')
            ->get(['i.id', 'i.variation_id', 'i.quantidade', 'i.tirar', 'p.name', 'v.name as grade'])->all();
        if ($sacola !== null && $sacolas > 0) {
            $itens[] = (object) ['id' => 0, 'variation_id' => $sacola->variation_id, 'quantidade' => $sacolas, 'tirar' => 0, 'name' => $sacola->nome, 'grade' => 'DUMMY'];
        }
        $precos = $this->precos($t, array_map(fn (object $i) => (int) $i->variation_id, $itens));
        $linhas = $saida = [];
        foreach ($itens as $n => $i) {
            [$cheio, $preco] = $precos[(int) $i->variation_id];
            $linhas[$n] = ['variacao' => (int) $i->variation_id, 'qtd' => (int) $i->quantidade, 'pago' => (int) round($preco * 100) * (int) $i->quantidade, 'cheio' => (int) round($cheio * 100) * (int) $i->quantidade];
        }
        $novos = $this->levePague->ligada((int) $t->business_id) ? $this->levePague->calcular((int) $t->business_id, (int) $t->location_id, $linhas)['linhas'] : [];
        $soma = 0.0;
        $vender = [];
        foreach ($itens as $n => $i) {
            $q = (int) $i->quantidade;
            $unitario = round(($novos[$n] ?? $linhas[$n]['pago']) / 100 / $q, 4);
            $soma += $q * $unitario;
            $saida[] = ['id' => (int) $i->id, 'variation_id' => (int) $i->variation_id, 'nome' => self::nome($i), 'quantidade' => $q, 'preco' => round($unitario, 2), 'cheio' => $precos[(int) $i->variation_id][0],
                'total' => round($q * $unitario, 2), 'tirar' => (bool) $i->tirar];
            $vender[(int) $i->variation_id] = ['variation_id' => (int) $i->variation_id, 'quantidade' => (float) $q + ($vender[(int) $i->variation_id]['quantidade'] ?? 0), 'preco_unitario' => $unitario];
        }

        return ['itens' => $saida, 'linhas' => array_values($vender), 'pecas' => array_sum(array_column($saida, 'quantidade')), 'total' => round($soma, 2)];
    }

    /** A sacola da loja, se a gerente escolheu uma, com o preço de hoje. */
    public function sacolaDaLoja(object $t): ?object
    {
        if ($t->sacola_variation_id === null) {
            return null;
        }
        $nome = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $t->business_id)->where('v.id', $t->sacola_variation_id)->whereNull('v.deleted_at')->whereNull('p.deleted_at')->value('p.name');

        return $nome === null ? null : (object) ['variation_id' => (int) $t->sacola_variation_id, 'nome' => (string) $nome, 'preco' => $this->precos($t, [(int) $t->sacola_variation_id])[(int) $t->sacola_variation_id][1]];
    }

    public function pedidoDaTela(object $t): ?object
    {
        $id = DB::table('loja_terminais')->where('id', $t->id)->value('pedido_id');

        return $id === null ? null : DB::table('loja_auto_pedidos')->where('business_id', $t->business_id)->where('id', $id)->first();
    }

    /** Uma sacola por terminal: trava o terminal, abre a sacola se preciso e recusa mexer no que já virou pedido. @param callable(object): mixed $fazer */
    private function montando(object $t, callable $fazer, bool $abre = true): void
    {
        DB::transaction(function () use ($t, $fazer, $abre) {
            $atual = DB::table('loja_terminais')->where('id', $t->id)->lockForUpdate()->value('pedido_id');
            $p = $atual === null ? null : DB::table('loja_auto_pedidos')->where('id', $atual)->lockForUpdate()->first();
            if ($p === null && $abre) {
                $id = (int) DB::table('loja_auto_pedidos')->insertGetId(['business_id' => $t->business_id, 'location_id' => $t->location_id, 'terminal_id' => $t->id, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('loja_terminais')->where('id', $t->id)->update(['pedido_id' => $id]);
                $p = DB::table('loja_auto_pedidos')->where('id', $id)->first();
            }
            if ($p === null || $p->situacao !== 'montando') {
                throw new LojaException('Esta compra já foi fechada. Comece outra.');
            }
            $fazer($p);
            DB::table('loja_auto_pedidos')->where('id', $p->id)->update(['updated_at' => now()]);
        });
    }

    private function achar(object $t, string $codigo): ?object
    {
        $codigo = trim($codigo);
        if ($codigo === '' || mb_strlen($codigo) > 60) {
            return null;
        }
        $base = fn () => DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->join('product_locations as pl', fn ($j) => $j->on('pl.product_id', '=', 'p.id')->where('pl.location_id', $t->location_id))
            ->where('p.business_id', $t->business_id)->where('p.is_inactive', 0)->where('p.not_for_selling', 0)->whereNull('p.deleted_at')->whereNull('v.deleted_at')->whereIn('p.type', ['single', 'variable'])
            ->limit(2)->select(['v.id', 'p.enable_stock', 'v.sell_price_inc_tax as preco']);
        // O código da etiqueta é o do tamanho; o do modelo só serve quando a peça tem um tamanho só.
        foreach (['v.sub_sku', 'p.sku'] as $campo) {
            $achadas = $base()->where($campo, $codigo)->get();
            if ($achadas->count() === 1) {
                return $achadas[0];
            }
        }

        return null;
    }

    /** @param list<int> $variacoes @return array<int, array{0: float, 1: float}> [sem promoção, com promoção] */
    private function precos(object $t, array $variacoes): array
    {
        $tabela = (int) DB::table('business_locations')->where('business_id', $t->business_id)->where('id', $t->location_id)->value('selling_price_group_id');
        $promocoes = $this->promocao->naVenda((int) $t->business_id, ['products' => array_map(fn (int $v) => ['variation_id' => $v], $variacoes), 'location_id' => (int) $t->location_id, 'price_group' => $tabela]);
        $saida = [];
        foreach (DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('variation_group_prices as g', fn ($j) => $j->on('g.variation_id', '=', 'v.id')->where('g.price_group_id', '=', $tabela))
            ->where('p.business_id', $t->business_id)->whereIn('v.id', $variacoes)->get(['v.id', 'v.sell_price_inc_tax', 'g.price_inc_tax', 'g.price_type']) as $v) {
            $deLoja = (float) $v->sell_price_inc_tax;
            $cheio = round($v->price_inc_tax === null ? $deLoja : ($v->price_type === 'fixed' ? (float) $v->price_inc_tax : ((float) $v->price_inc_tax * $deLoja / 100 ?: $deLoja)), 2);
            $saida[(int) $v->id] = [$cheio, round((float) ($promocoes[(int) $v->id]['preco'] ?? $cheio), 2)];
        }

        return $saida;
    }

    public static function nome(object $peca): string
    {
        return $peca->name.($peca->grade === 'DUMMY' ? '' : ' '.$peca->grade);
    }
}
