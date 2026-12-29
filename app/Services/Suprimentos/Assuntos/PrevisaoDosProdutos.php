<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\PlanoDeEstoque;
use App\Services\Suprimentos\PrevisaoDeVenda;
use Illuminate\Support\Facades\DB;

/** Quanto deve sair, quanto a conta tem acertado e quanto pedir para os próximos 30 dias mais o prazo do fornecedor. */
final class PrevisaoDosProdutos extends Assunto
{
    public function __construct(private readonly PrevisaoDeVenda $previsao, private readonly PlanoDeEstoque $plano, private readonly MovimentoInterno $movimento) {}

    public function regra(): string
    {
        return 'previsao_de_venda';
    }

    public function titulo(): string
    {
        return 'Previsão';
    }

    public function explica(): string
    {
        return 'Quanto cada produto deve sair e quanto pedir para 30 dias. O acerto é medido nas últimas 8 semanas, não prometido.';
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase.create';
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'filial' => ['Filial', 'texto'], 'semana' => ['Por semana', 'qtd'], 'dias30' => ['Em 30 dias', 'qtd'], 'acerto' => ['Acerto medido', 'pct'], 'conta' => ['Conta usada', 'texto'], 'previsto' => ['Saldo previsto', 'qtd'],
            'dura' => ['Dura até', 'data'], 'pedir' => ['Pedir', 'qtd']];
    }

    public function numeros(Contexto $c): array
    {
        $p = $this->previsao->calcular($c->empresa, $c->filiais)->whereNotNull('acerto');
        $peso = $p->sum('dias30');

        return [['rotulo' => 'Acerto da previsão', 'valor' => $peso > 0 ? $p->sum(fn ($x) => $x->acerto * $x->dias30) / $peso : null, 'tipo' => 'pct', 'nota' => 'últimas 8 semanas, pelo que mais sai'], ['rotulo' => 'Produtos com previsão', 'valor' => $p->count(), 'tipo' => 'qtd', 'nota' => 'com 12 semanas ou mais de saída']];
    }

    public function acoes(Contexto $c): array
    {
        return ['pedir' => ['rotulo' => 'Requisitar', 'confirma' => 'Abre uma requisição de compra.', 'campos' => ['quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $plano = $this->plano->calcular($c->empresa, $c->filiais);
        $p = $this->previsao->calcular($c->empresa, $c->filiais)->whereNotIn('location_id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($c->empresa)); // US-ESTOQUE-020
        $nomes = Listas::nomes($c->empresa, $p->pluck('variation_id')->all());
        $locais = DB::table('business_locations')->where('business_id', $c->empresa)->pluck('name', 'id');
        $prazo = DB::table('compras_prazo_fornecedor as z')->join('variations as v', 'v.product_id', '=', 'z.product_id')->where('z.business_id', $c->empresa)->groupBy('v.id')->selectRaw('v.id, MIN(z.dias) as dias')->pluck('dias', 'id');

        return $p->filter(fn ($x) => isset($nomes[$x->variation_id]))->map(function ($x, $k) use ($plano, $nomes, $locais, $prazo) {
            $previsto = $plano[$k]->previsto ?? 0.0;
            $porDia = $x->semana / 7;
            // Insumo e produto fabricado: quem diz é o plano. Aqui é o que se compra para revender ou usar.
            $pedir = ($plano[$k]->fabricar ?? false) ? 0.0 : ceil(max(0, $porDia * (30 + (int) ($prazo[$x->variation_id] ?? 0)) - $previsto));

            return ['id' => $k, 'produto' => $nomes[$x->variation_id], 'filial' => $locais[$x->location_id] ?? '', 'semana' => round($x->semana, 1), 'dias30' => round($x->dias30, 1), 'acerto' => $x->acerto, 'conta' => $x->conta, 'previsto' => $previsto,
                'dura' => $porDia > 0 ? now()->addDays((int) min(3650, max(0, $previsto) / $porDia))->toDateString() : null, 'pedir' => $pedir, 'acoes' => $pedir > 0 ? ['pedir'] : [], 'valores' => ['pedir' => ['quantidade' => $pedir]]];
        })->sortBy([['dura', 'asc'], ['dias30', 'desc']])->values();
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        [$filial, $variacao] = array_pad(array_map('intval', explode('-', $id)), 2, 0);
        $c->podeFilial($filial) || $this->recusar('Você não cuida desta filial.');
        app(\App\Services\Suprimentos\LocalForaDaVenda::class)->recusa($c->empresa, $filial) === null || $this->recusar('Este local não vende e não é reposto.'); // US-ESTOQUE-020
        $r = $this->movimento->requisicao($c->empresa, $filial, [['variation_id' => $variacao, 'quantidade' => $d['quantidade']]], 'Da previsão de '.now()->format('d/m/Y'), (int) $c->usuario->id);

        return "Requisição {$r->ref_no} aberta.";
    }
}
