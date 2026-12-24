<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Services\AndamentoDaOrdem;
use Modules\Manufacturing\Services\CustoPeloLoteConsumido;

/** Parte da ordem feita fora: o que foi, o que voltou, o que se perdeu, e o serviço somado no custo da ordem. */
final class FabricacaoEmTerceiro extends Assunto
{
    public function regra(): string
    {
        return 'fabricacao_em_terceiro';
    }

    public function titulo(): string
    {
        return 'Feito fora';
    }

    public function explica(): string
    {
        return 'O que foi para o terceiro acabar, quando volta e quanto custa. A ordem só finaliza depois que tudo voltou.';
    }

    public function permissaoDeVer(): string
    {
        return 'manufacturing.access_production';
    }

    public function permissaoDeMudar(): string
    {
        return 'manufacturing.access_production';
    }

    public function botao(): string
    {
        return 'Mandar para fora';
    }

    public function campos(Contexto $c): array
    {
        return ['ordem' => ['rotulo' => 'Ordem em rascunho', 'tipo' => 'escolha', 'opcoes' => Listas::documentos($c, 'production_purchase', ['pending'])], 'terceiro' => ['rotulo' => 'Quem faz', 'tipo' => 'fornecedor'], 'servico' => ['rotulo' => 'Serviço', 'tipo' => 'texto', 'ajuda' => 'Ex.: laminação, costura, corte especial.'],
            'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001], 'valor' => ['rotulo' => 'Valor do serviço', 'tipo' => 'dinheiro', 'ajuda' => 'Entra no custo da ordem quando tudo voltar. A conta a pagar é lançada em Despesas.'], 'volta_ate' => ['rotulo' => 'Volta até', 'tipo' => 'data', 'livre' => true]];
    }

    public function colunas(): array
    {
        return ['ordem' => ['Ordem', 'texto'], 'terceiro' => ['Quem faz', 'texto'], 'servico' => ['Serviço', 'texto'], 'enviada' => ['Foi em', 'data'], 'volta_ate' => ['Volta até', 'data'], 'quantidade' => ['Foi', 'qtd'], 'voltou' => ['Voltou', 'qtd'], 'perdida' => ['Perdeu', 'qtd'],
            'valor' => ['Serviço', 'dinheiro'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['voltou' => ['rotulo' => 'Voltou', 'campos' => ['quantidade' => ['rotulo' => 'Voltou boa', 'tipo' => 'numero'], 'perdida' => ['rotulo' => 'Voltou perdida', 'tipo' => 'numero']]]];
    }

    public function linhas(Contexto $c): iterable
    {
        return DB::table('mfg_remessas as r')->join('transactions as t', 't.id', '=', 'r.transaction_id')->join('contacts as k', 'k.id', '=', 'r.contact_id')->where('r.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))
            ->orderByRaw('(r.quantidade - r.voltou - r.perdida <= 0), r.volta_ate is null, r.volta_ate, r.id desc')->limit(1000)->selectRaw("r.*, t.ref_no, COALESCE(NULLIF(k.supplier_business_name, ''), k.name) as terceiro")->get()->map(function ($r) {
                $fora = round($r->quantidade - $r->voltou - $r->perdida, 4);

                return ['id' => $r->id, 'ordem' => $r->ref_no, 'terceiro' => $r->terceiro, 'servico' => $r->servico, 'enviada' => $r->enviada_em, 'volta_ate' => $r->volta_ate, 'quantidade' => (float) $r->quantidade, 'voltou' => (float) $r->voltou, 'perdida' => (float) $r->perdida, 'valor' => (float) $r->valor,
                    'situacao' => $fora <= 0 ? ['Voltou tudo', 'success'] : ($r->volta_ate !== null && $r->volta_ate < now()->toDateString() ? ['Atrasado', 'destructive'] : ['Está fora', 'warning']), 'acoes' => $fora > 0 ? ['voltou'] : [], 'valores' => ['voltou' => ['quantidade' => $fora]]];
            });
    }

    public function gravar(Contexto $c, array $d): string
    {
        $ordem = $this->ordem($c, (int) $d['ordem']);
        $total = (float) DB::table('purchase_lines')->where('transaction_id', $ordem->id)->sum('quantity') + (float) $ordem->getAttribute('mfg_wasted_units');
        $fora = (float) DB::table('mfg_remessas')->where('business_id', $c->empresa)->where('transaction_id', $ordem->id)->sum(DB::raw('quantidade - voltou - perdida'));
        if ($fora + $d['quantidade'] > $total + 0.00005) {
            $this->recusar('Esta ordem é de '.Listas::br($total).($fora > 0 ? ' e já tem '.Listas::br($fora).' fora.' : '.'));
        }
        DB::table('mfg_remessas')->insert(['business_id' => $c->empresa, 'transaction_id' => $ordem->id, 'contact_id' => $d['terceiro'], 'servico' => $d['servico'], 'enviada_em' => now()->toDateString(), 'volta_ate' => $d['volta_ate'], 'quantidade' => $d['quantidade'], 'valor' => $d['valor'],
            'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Remessa registrada.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $r = $this->registro('mfg_remessas', $c, $id);
        $fora = round($r->quantidade - $r->voltou - $r->perdida, 4);
        $soma = round($d['quantidade'] + $d['perdida'], 4);
        if ($soma <= 0 || $soma > $fora) {
            $this->recusar('Estão fora '.Listas::br($fora).'.');
        }
        $ordem = $this->ordem($c, (int) $r->transaction_id);
        $acabou = $soma >= $fora;
        DB::table('mfg_remessas')->where('id', $r->id)->update(['voltou' => $r->voltou + $d['quantidade'], 'perdida' => $r->perdida + $d['perdida'], 'no_custo' => $acabou && $r->valor > 0, 'updated_at' => now()]);
        if ($acabou && $r->valor > 0) {
            $this->somarNoCusto($c->empresa, $ordem, (float) $r->valor);
        }

        return $acabou ? 'Voltou tudo.'.($r->valor > 0 ? ' O serviço entrou no custo da ordem.' : '') : 'Volta registrada.';
    }

    /** O custo extra da ordem passa a valor fixo: o que ela já tinha mais o serviço. */
    private function somarNoCusto(int $empresa, Transaction $ordem, float $valor): void
    {
        $consumo = Transaction::where('business_id', $empresa)->where('type', 'production_sell')->where('mfg_parent_production_purchase_id', $ordem->id)->firstOrFail();
        $insumos = (float) DB::table('transaction_sell_lines')->where('transaction_id', $consumo->id)->sum(DB::raw('quantity * unit_price_inc_tax'));
        $boas = (float) DB::table('purchase_lines')->where('transaction_id', $ordem->id)->sum('quantity');
        $ordem->forceFill(['mfg_production_cost' => round(CustoPeloLoteConsumido::extra($ordem, $insumos, $boas) + $valor, 4), 'mfg_production_cost_type' => 'fixed'])->save();
        app(AndamentoDaOrdem::class)->recalcular($ordem, $consumo);
    }

    private function ordem(Contexto $c, int $id): Transaction
    {
        $o = Transaction::where('business_id', $c->empresa)->where('type', 'production_purchase')->where('status', 'pending')->lockForUpdate()->find($id);
        if ($o === null || ! $c->podeFilial((int) $o->location_id)) {
            $this->recusar('Escolha uma ordem em rascunho.');
        }

        return $o;
    }
}
