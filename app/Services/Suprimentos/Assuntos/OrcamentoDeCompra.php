<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\CentroDeCustoDaCompra;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Quanto cada centro de custo pode comprar no mês. O centro sai da categoria e da filial, sem digitar nada no pedido. */
final class OrcamentoDeCompra extends Assunto
{
    public function __construct(private readonly CentroDeCustoDaCompra $centros) {}

    public function regra(): string
    {
        return 'orcamento_de_compra';
    }

    public function titulo(): string
    {
        return 'Orçamento';
    }

    public function explica(): string
    {
        return 'Quanto cada centro de custo pode comprar no mês, contando os pedidos abertos.';
    }

    public function permissaoDeVer(): string
    {
        return 'purchase_order.view_all';
    }

    public function permissaoDeMudar(): string
    {
        return 'business_settings.access';
    }

    public function botao(): string
    {
        return 'Novo orçamento';
    }

    public function campos(Contexto $c): array
    {
        $mes = fn (int $n) => now()->startOfMonth()->addMonths($n);

        return ['centro' => ['rotulo' => 'Centro de custo', 'tipo' => 'escolha', 'opcoes' => Listas::centros($c->empresa), 'ajuda' => 'Os centros são os do Financeiro.'],
            'mes' => ['rotulo' => 'Mês', 'tipo' => 'escolha', 'opcoes' => collect(range(0, 12))->mapWithKeys(fn ($n) => [$mes($n)->format('Y-m') => $mes($n)->format('m/Y')])->all(), 'inicial' => $mes(0)->format('Y-m')],
            'valor' => ['rotulo' => 'Valor do mês', 'tipo' => 'dinheiro', 'minimo' => 0.01],
            'bloqueia' => ['rotulo' => 'Recusar o pedido que estourar', 'tipo' => 'sim', 'inicial' => true]];
    }

    public function colunas(): array
    {
        return ['centro' => ['Centro de custo', 'texto'], 'mes' => ['Mês', 'texto'], 'valor' => ['Orçamento', 'dinheiro'], 'usado' => ['Comprado', 'dinheiro'],
            'sobra' => ['Sobra', 'dinheiro'], 'uso' => ['Usado', 'pct'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['mudar' => ['rotulo' => 'Mudar', 'campos' => ['valor' => ['rotulo' => 'Valor do mês', 'tipo' => 'dinheiro', 'minimo' => 0.01], 'bloqueia' => ['rotulo' => 'Recusar o pedido que estourar', 'tipo' => 'sim']]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $usado = [];

        return DB::table('compras_orcamentos as o')->join('fin_centros_custo as cc', 'cc.id', '=', 'o.centro_custo_id')->where('o.business_id', $c->empresa)
            ->orderByDesc('o.mes')->orderBy('cc.nome')->get(['o.*', 'cc.nome'])->map(function ($o) use ($c, &$usado) {
                $u = ($usado[$o->mes] ??= $this->centros->compradoNoMes($c->empresa, $o->mes))[$o->centro_custo_id] ?? 0.0;
                $uso = $u / max(0.01, (float) $o->valor) * 100;

                return ['id' => $o->id, 'centro' => $o->nome, 'mes' => substr($o->mes, 5).'/'.substr($o->mes, 0, 4), 'valor' => (float) $o->valor, 'usado' => $u, 'sobra' => round($o->valor - $u, 2), 'uso' => $uso,
                    'situacao' => $uso > 100 ? ['Estourou', 'destructive'] : ($uso >= 80 ? ['Perto do limite', 'warning'] : ['Dentro', 'success']),
                    'acoes' => ['mudar'], 'valores' => ['mudar' => ['valor' => (float) $o->valor, 'bloqueia' => (bool) $o->bloqueia]]];
            });
    }

    public function gravar(Contexto $c, array $d): string
    {
        if (DB::table('compras_orcamentos')->where('business_id', $c->empresa)->where('centro_custo_id', $d['centro'])->where('mes', $d['mes'])->exists()) {
            $this->recusar('Este centro já tem orçamento nesse mês. Use Mudar.');
        }
        DB::table('compras_orcamentos')->insert(['business_id' => $c->empresa, 'centro_custo_id' => $d['centro'], 'mes' => $d['mes'], 'valor' => $d['valor'], 'bloqueia' => $d['bloqueia'],
            'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Orçamento gravado.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        DB::table('compras_orcamentos')->where('id', $this->registro('compras_orcamentos', $c, $id)->id)->update(['valor' => $d['valor'], 'bloqueia' => $d['bloqueia'], 'updated_at' => now()]);

        return 'Orçamento mudado.';
    }

    /** Recusa o pedido (já gravado, então já somado) que passa do orçamento com bloqueio de algum centro dele. */
    public function conferirPedido(int $empresa, \stdClass $pedido): void
    {
        $mes = substr((string) $pedido->transaction_date, 0, 7);
        $orcados = DB::table('compras_orcamentos as o')->join('fin_centros_custo as cc', 'cc.id', '=', 'o.centro_custo_id')->where('o.business_id', $empresa)->where('o.mes', $mes)
            ->where('o.bloqueia', 1)->whereIn('o.centro_custo_id', array_keys($this->centros->doPedido($empresa, (int) $pedido->id)))->lockForUpdate()->get(['o.centro_custo_id', 'o.valor', 'cc.nome']);
        if ($orcados->isEmpty()) {
            return;
        }
        $usado = $this->centros->compradoNoMes($empresa, $mes);
        foreach ($orcados as $o) {
            $passou = round(($usado[$o->centro_custo_id] ?? 0) - (float) $o->valor, 2);
            if ($passou > 0) {
                $this->recusar("Este pedido passa em R\$ ".Listas::br($passou, 2)." do orçamento de {$o->nome} no mês.");
            }
        }
    }
}
