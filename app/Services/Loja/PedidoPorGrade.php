<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Purchase\GradeLayoutBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Pedido de atacado pela grade (M12, chave `pedido_por_grade`, UC-VLOJ-500 a 505): na Nova venda, digita as quantidades numa
 * matriz tamanho × cor, e o preço cai conforme a quantidade do MESMO modelo, somando cores e tamanhos.
 *
 *   preço = o menor entre a promoção do caixa e o da tabela − o % da maior faixa alcançada. Os dois não se somam.
 *
 * O preço entra na linha como preço, e não como desconto: a troca credita o que foi pago, e o limite de desconto da vendedora
 * continua sendo só o que ela digita. A tela declara o % em `faixa_pct`; ao gravar, o servidor refaz a conta e recusa a que
 * não confere (faixa mudada com a venda aberta, quantidade diminuída depois). Preço digitado pela pessoa não declara faixa.
 *
 * Tier 0: empresa sempre recebida.
 */
final class PedidoPorGrade
{
    public const REGRA = 'pedido_por_grade';

    public function __construct(private readonly RegrasDaLoja $regras, private readonly PromocaoNoCaixa $promocao, private readonly GradeLayoutBuilder $layout) {}

    public function ligado(int $biz): bool
    {
        return $this->regras->ligada($biz, self::REGRA);
    }

    /** Prop `pedidoPorGrade` da Nova venda; nula com a chave desligada. @return array{faixas: list<array{minimo: int, pct: float}>}|null */
    public function props(int $biz): ?array
    {
        return $this->ligado($biz) ? ['faixas' => $this->faixas($biz)] : null;
    }

    /** @return list<array{minimo: int, pct: float}> da menor para a maior */
    public function faixas(int $biz): array
    {
        return DB::table('loja_faixas_de_preco')->where('business_id', $biz)->orderBy('minimo')->get(['minimo', 'desconto_pct'])
            ->map(fn ($f) => ['minimo' => (int) $f->minimo, 'pct' => (float) $f->desconto_pct])->all();
    }

    /** Troca a lista inteira. @param list<array{minimo: int, pct: float}> $faixas */
    public function salvarFaixas(int $biz, array $faixas, int $userId): void
    {
        usort($faixas, fn ($a, $b) => $a['minimo'] <=> $b['minimo']);
        foreach ($faixas as $i => $f) {
            if ($i > 0 && $f['minimo'] === $faixas[$i - 1]['minimo']) {
                throw new LojaException("Há duas faixas a partir de {$f['minimo']} peças.");
            }
            if ($i > 0 && $f['pct'] <= $faixas[$i - 1]['pct']) {
                throw new LojaException("A partir de {$f['minimo']} peças o desconto precisa ser maior que o da faixa anterior.");
            }
        }
        DB::transaction(function () use ($biz, $faixas, $userId) {
            DB::table('loja_faixas_de_preco')->where('business_id', $biz)->delete();
            DB::table('loja_faixas_de_preco')->insert(array_map(fn ($f) => ['business_id' => $biz, 'minimo' => $f['minimo'], 'desconto_pct' => $f['pct'],
                'updated_by' => $userId, 'created_at' => now(), 'updated_at' => now()], $faixas));
        });
    }

    /**
     * A grade da peça, com o preço e o saldo de cada tamanho e cor na loja.
     *
     * @return array<string, mixed>
     */
    public function grade(int $biz, int $produto, int $loja, int $tabela, int $cliente): array
    {
        $p = DB::table('products')->where('business_id', $biz)->where('id', $produto)->whereNull('deleted_at')->first(['id', 'name', 'type', 'sku', 'enable_stock']);
        abort_if($p === null, 404);
        $variacoes = DB::table('variations')->where('product_id', $produto)->whereNull('deleted_at')->orderBy('id')->get(['id', 'name', 'sub_sku']);
        $ids = $variacoes->pluck('id')->map(fn ($v) => (int) $v)->all();
        $saldos = DB::table('variation_location_details')->where('location_id', $loja)->whereIn('variation_id', $ids)->pluck('qty_available', 'variation_id');
        $precos = $this->precos($biz, $ids, $loja, $tabela, $cliente);
        $pecas = [];
        foreach ($variacoes as $v) {
            $pecas[(int) $v->id] = ['nome' => $v->name === 'DUMMY' ? null : (string) $v->name, 'sku' => (string) $v->sub_sku, 'saldo' => (float) ($saldos[$v->id] ?? 0)] + $precos[(int) $v->id];
        }

        return ['product_id' => (int) $p->id, 'nome' => (string) $p->name, 'pecas' => $pecas,
            'controla_estoque' => (int) $p->enable_stock === 1,
            'trava_no_saldo' => (int) $p->enable_stock === 1 && ! $this->vendeSemSaldo($biz)]
            + $this->layout->build((string) $p->type, $variacoes->map(fn ($v) => ['id' => (int) $v->id, 'name' => (string) $v->name])->all());
    }

    /** UC-VLOJ-723: a empresa vende sem estoque, ou a peça pode sair de outra loja. Aí a falta aqui só avisa. */
    private function vendeSemSaldo(int $biz): bool
    {
        $pos = json_decode((string) DB::table('business')->where('id', $biz)->value('pos_settings'), true);

        return ! empty($pos['allow_overselling']) || $this->regras->ligada($biz, SeparacaoDaLoja::CHAVE_LOJA);
    }

    /**
     * Por que a venda não pode gravar, ou nulo. Só olha a linha que declarou `faixa_pct`; com a chave desligada, nada é olhado.
     *
     * @param  array<array-key, mixed>  $input
     * @param  callable(mixed): float  $numero
     */
    public function recusa(int $biz, array $input, callable $numero): ?string
    {
        $linhas = array_values(array_filter((array) ($input['products'] ?? []), fn ($l) => is_array($l) && $numero($l['faixa_pct'] ?? 0) > 0));
        if ($linhas === [] || ! $this->ligado($biz)) {
            return null;
        }
        $variacoes = array_map(fn ($l) => (int) ($l['variation_id'] ?? 0), $linhas);
        $modelo = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereIn('v.id', $variacoes)->get(['v.id', 'p.id as peca', 'p.name'])->keyBy('id');
        $quantas = [];
        foreach ($linhas as $l) {
            $m = $modelo->get((int) ($l['variation_id'] ?? 0));
            if ($m === null) {
                return 'Uma das peças da grade não é desta empresa.';
            }
            $quantas[(int) $m->peca] = ($quantas[(int) $m->peca] ?? 0.0) + $numero($l['quantity'] ?? 0);
        }
        $faixas = $this->faixas($biz);
        $precos = $this->precos($biz, $variacoes, (int) ($input['location_id'] ?? 0), (int) (($input['price_group'] ?? 0) ?: ($input['default_price_group'] ?? 0)), (int) ($input['contact_id'] ?? 0));
        foreach ($linhas as $l) {
            $m = $modelo[(int) $l['variation_id']];
            $certo = self::preco($precos[(int) $l['variation_id']], self::pct($faixas, $quantas[(int) $m->peca]));
            if ($numero($l['unit_price'] ?? 0) < $certo - 0.005) {
                return "O preço por quantidade de {$m->name} mudou: agora é R$ ".number_format($certo, 2, ',', '.').'. Abra a grade da peça e confirme de novo.';
            }
        }

        return null;
    }

    /**
     * O menor preço que a quantidade do pedido dá a cada variação. Para a trava de preço de quem não pode mudar preço.
     *
     * @param  list<array<string, mixed>>  $itens
     * @param  callable(mixed): float  $numero
     * @return array<int, float> variação => % da faixa
     */
    public function pctPorPeca(int $biz, array $itens, callable $numero): array
    {
        if (! $this->ligado($biz)) {
            return [];
        }
        $modelo = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)
            ->whereIn('v.id', array_map(fn ($i) => (int) ($i['variation_id'] ?? 0), $itens))->pluck('p.id', 'v.id');
        $quantas = [];
        foreach ($itens as $i) {
            $m = (int) ($modelo[(int) ($i['variation_id'] ?? 0)] ?? 0);
            $quantas[$m] = ($quantas[$m] ?? 0.0) + $numero($i['quantity'] ?? 0);
        }
        $faixas = $this->faixas($biz);

        return $modelo->map(fn ($m) => self::pct($faixas, $quantas[(int) $m] ?? 0.0))->all();
    }

    /** @param list<array{minimo: int, pct: float}> $faixas */
    private static function pct(array $faixas, float $quantidade): float
    {
        $pct = 0.0;
        foreach ($faixas as $f) {
            $pct = $quantidade >= $f['minimo'] ? $f['pct'] : $pct;
        }

        return $pct;
    }

    /** @param array{cheio: float, promocao: float|null} $preco */
    private static function preco(array $preco, float $pct): float
    {
        // Em centavos e centésimos de por cento, inteiros: 49,90 com 12,5% não depende de ponto flutuante.
        $daFaixa = intdiv((int) round($preco['cheio'] * 100) * (10000 - (int) round($pct * 100)) + 5000, 10000) / 100;

        return $preco['promocao'] === null ? $daFaixa : min($daFaixa, $preco['promocao']);
    }

    /**
     * O preço da tabela em uso (ou o de loja, quando a peça não está nela) e o da promoção, se houver.
     *
     * @param  list<int>  $variacoes
     * @return array<int, array{cheio: float, promocao: float|null}>
     */
    private function precos(int $biz, array $variacoes, int $loja, int $tabela, int $cliente): array
    {
        $promocoes = $this->promocao->naVenda($biz, ['products' => array_map(fn ($v) => ['variation_id' => $v], $variacoes), 'location_id' => $loja, 'price_group' => $tabela, 'contact_id' => $cliente]);
        $saida = [];
        foreach (DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('variation_group_prices as g', fn ($j) => $j->on('g.variation_id', '=', 'v.id')->where('g.price_group_id', '=', $tabela))
            ->where('p.business_id', $biz)->whereIn('v.id', $variacoes)->get(['v.id', 'v.sell_price_inc_tax', 'g.price_inc_tax', 'g.price_type']) as $v) {
            $deLoja = (float) $v->sell_price_inc_tax;
            $naTabela = $v->price_inc_tax === null ? null : ($v->price_type === 'fixed' ? (float) $v->price_inc_tax : ((float) $v->price_inc_tax * $deLoja / 100 ?: null));
            $saida[(int) $v->id] = ['cheio' => round($naTabela ?? $deLoja, 2), 'promocao' => isset($promocoes[(int) $v->id]) ? (float) $promocoes[(int) $v->id]['preco'] : null];
        }

        return $saida;
    }
}
