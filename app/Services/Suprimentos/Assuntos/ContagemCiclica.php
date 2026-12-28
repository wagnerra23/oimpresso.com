<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Estoque\ContagemInventarioException;
use App\Services\Estoque\ContagemInventarioService;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Contar um pouco por dia: o que mais pesa no valor movimentado é contado mais vezes. Curva pelo custo do que saiu em 12
 * meses (A = 80% do valor, B = os 15% seguintes, C = o resto). O índice de acerto são os itens contados nos últimos 90 dias
 * em contagem aprovada cuja diferença ficou em até 2% do saldo.
 */
final class ContagemCiclica extends Assunto
{
    /** Curva => de quantos em quantos dias contar. */
    public const INTERVALO = ['A' => 30, 'B' => 90, 'C' => 180];

    /** A lista e os números da mesma tela. */
    private ?Collection $pronta = null;

    public function __construct(private readonly ContagemInventarioService $contagem) {}

    public function regra(): string
    {
        return 'contagem_ciclica';
    }

    public function titulo(): string
    {
        return 'Contagem cíclica';
    }

    public function explica(): string
    {
        return 'O que contar hoje: curva A todo mês, B a cada 3 meses e C a cada 6. O índice mostra se o estoque está certo.';
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase.create';
    }

    public function botao(): string
    {
        return 'Contar os de hoje';
    }

    public function campos(Contexto $c): array
    {
        return ['local' => ['rotulo' => 'Filial', 'tipo' => 'local'], 'quantos' => ['rotulo' => 'Quantos produtos', 'tipo' => 'numero', 'minimo' => 1, 'inicial' => 30]];
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'codigo' => ['Código', 'texto'], 'filial' => ['Filial', 'texto'], 'curva' => ['Curva', 'texto'], 'saldo' => ['Saldo', 'qtd'], 'ultima' => ['Contado em', 'data'], 'situacao' => ['Situação', 'selo']];
    }

    public function numeros(Contexto $c): array
    {
        $r = DB::table('estoque_contagem_itens as i')->join('estoque_contagens as k', 'k.id', '=', 'i.contagem_id')->where('i.business_id', $c->empresa)->where('k.status', 'ajustada')->where('i.contado_em', '>=', now()->subDays(90))
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('k.location_id', $c->filiais))->selectRaw('COUNT(*) as itens, SUM(ABS(i.qtd_contada - i.saldo_no_momento) <= ABS(i.saldo_no_momento) * 0.02 + 0.00005) as certos')->first();
        $atrasados = $this->daTela($c)->count();

        return [['rotulo' => 'Acerto do estoque', 'valor' => $r->itens > 0 ? $r->certos / $r->itens * 100 : null, 'tipo' => 'pct', 'nota' => $r->itens > 0 ? "{$r->certos} de {$r->itens} itens em 90 dias" : 'conte para medir'],
            ['rotulo' => 'Para contar', 'valor' => $atrasados, 'tipo' => 'qtd', 'nota' => 'venceu o prazo da curva']];
    }

    public function linhas(Contexto $c): iterable
    {
        return $this->daTela($c)->map(fn ($l) => ['id' => "{$l->location_id}-{$l->variation_id}", 'produto' => $l->produto, 'codigo' => $l->sub_sku, 'filial' => $l->filial, 'curva' => $l->curva, 'saldo' => (float) $l->saldo,
            'ultima' => $l->ultima, 'situacao' => $l->ultima === null ? ['Nunca contado', 'destructive'] : ["Venceu há {$l->atraso} dias", 'warning']]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $lista = $this->aContar($c->empresa, [$d['local']])->take((int) min(500, $d['quantos']));
        if ($lista->isEmpty()) {
            $this->recusar('Nenhum produto com contagem vencida nesta filial.');
        }
        try {
            $id = $this->contagem->abrir($c->empresa, $d['local'], (int) $c->usuario->id, 'Contagem rotativa '.now()->format('d/m/Y'), ['variacoes_alvo' => (string) json_encode($lista->pluck('variation_id')->all())]);
        } catch (ContagemInventarioException $e) {
            $this->recusar($e->getMessage());
        }

        return "Contagem {$id} aberta com {$lista->count()} produtos. Conte em Contagem de estoque.";
    }

    private function daTela(Contexto $c): Collection
    {
        return $this->pronta ??= $this->aContar($c->empresa, $c->filiais);
    }

    /** O que já passou do prazo da curva, do mais importante para o menos. @param list<int>|null $filiais */
    public function aContar(int $empresa, ?array $filiais): Collection
    {
        $curva = $this->curva($empresa);
        $ultimas = DB::table('estoque_contagem_itens as i')->join('estoque_contagens as k', 'k.id', '=', 'i.contagem_id')->where('i.business_id', $empresa)->where('k.status', 'ajustada')->groupBy('k.location_id', 'i.variation_id')
            ->selectRaw('k.location_id, i.variation_id, MAX(i.contado_em) as ultima');

        return Listas::comProduto(DB::table('variation_location_details as s'), $empresa, 's.variation_id')->join('business_locations as f', 'f.id', '=', 's.location_id')
            ->leftJoinSub($ultimas, 'u', fn ($j) => $j->on('u.location_id', '=', 's.location_id')->on('u.variation_id', '=', 's.variation_id'))
            ->where('f.business_id', $empresa)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->whereNull('v.deleted_at')->when($filiais !== null, fn ($q) => $q->whereIn('s.location_id', $filiais))
            ->where(fn ($q) => $q->where('s.qty_available', '<>', 0)->orWhereNotNull('u.ultima'))
            ->selectRaw('s.location_id, s.variation_id, s.qty_available as saldo, f.name as filial, v.sub_sku, u.ultima, '.Listas::produto().' as produto')->get()
            ->each(function ($l) use ($curva): void {
                $l->curva = $curva[$l->variation_id] ?? 'C';
                $l->atraso = $l->ultima === null ? PHP_INT_MAX : (int) Carbon::parse($l->ultima)->startOfDay()->diffInDays(Carbon::today()) - self::INTERVALO[$l->curva];
            })->filter(fn ($l) => $l->atraso >= 0)->sortBy([['curva', 'asc'], ['atraso', 'desc'], ['variation_id', 'asc']])->values();
    }

    /** @return array<int, string> variação => A, B ou C */
    public function curva(int $empresa): array
    {
        $saidas = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('variations as v', 'v.id', '=', 'l.variation_id')->where('t.business_id', $empresa)
            ->whereIn('t.type', ['sell', 'production_sell'])->where('t.status', 'final')->where('t.transaction_date', '>=', now()->subYear())->groupBy('l.variation_id')
            ->selectRaw('l.variation_id, SUM((l.quantity - l.quantity_returned) * v.default_purchase_price) as valor')->having('valor', '>', 0)->orderByDesc('valor')->pluck('valor', 'variation_id');
        $total = (float) $saidas->sum();
        $soma = 0.0;

        return $saidas->map(function ($valor) use (&$soma, $total): string {
            $antes = $soma / $total;
            $soma += (float) $valor;

            return $antes < 0.8 ? 'A' : ($antes < 0.95 ? 'B' : 'C');
        })->all();
    }
}
