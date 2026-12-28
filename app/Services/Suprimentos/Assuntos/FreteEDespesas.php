<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\DespesaNoCusto;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Frete, imposto de importação ou taxa que veio à parte, somado no custo dos itens da compra. A conta é `DespesaNoCusto`. */
final class FreteEDespesas extends Assunto
{
    public function __construct(private readonly DespesaNoCusto $despesa) {}

    public function regra(): string
    {
        return 'despesa_no_custo_da_compra';
    }

    public function titulo(): string
    {
        return 'Frete e despesas';
    }

    public function explica(): string
    {
        return 'Frete, taxa ou imposto cobrado à parte entra no custo de cada item, mesmo quando chega depois. A conta a pagar dele é lançada em Despesas.';
    }

    public function permissaoDeVer(): string
    {
        return 'view_purchase_price';
    }

    public function botao(): string
    {
        return 'Somar despesa';
    }

    public function campos(Contexto $c): array
    {
        return ['compra' => ['rotulo' => 'Compra recebida', 'tipo' => 'escolha', 'opcoes' => Listas::documentos($c, 'purchase', ['received'])],
            'descricao' => ['rotulo' => 'Que despesa é', 'tipo' => 'texto', 'ajuda' => 'Ex.: frete, imposto de importação, desembaraço.'],
            'valor' => ['rotulo' => 'Valor em reais', 'tipo' => 'dinheiro', 'minimo' => 0.01],
            'base' => ['rotulo' => 'Como repartir', 'tipo' => 'escolha', 'opcoes' => DespesaNoCusto::BASES, 'inicial' => 'valor']];
    }

    public function colunas(): array
    {
        return ['compra' => ['Compra', 'texto'], 'quando' => ['Lançada em', 'data'], 'descricao' => ['Despesa', 'texto'], 'valor' => ['Valor', 'dinheiro'],
            'custo' => ['Compra com despesas', 'custo'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['desfazer' => ['rotulo' => 'Desfazer', 'confirma' => 'O custo de cada item volta ao que era antes desta despesa.']];
    }

    public function linhas(Contexto $c): iterable
    {
        return DB::table('compras_despesas as d')->join('transactions as t', 't.id', '=', 'd.transaction_id')->leftJoin('contacts as f', 'f.id', '=', 't.contact_id')
            ->where('d.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))->orderByDesc('d.id')->limit(1000)
            ->selectRaw("d.*, t.ref_no, COALESCE(NULLIF(f.supplier_business_name, ''), f.name) as fornecedor, (SELECT SUM(l.quantity * l.purchase_price_inc_tax) FROM purchase_lines l WHERE l.transaction_id = t.id) as custo")->get()
            ->map(fn ($d) => ['id' => $d->id, 'compra' => trim("{$d->ref_no} · {$d->fornecedor}", ' ·'), 'quando' => $d->created_at, 'descricao' => $d->descricao, 'valor' => (float) $d->valor, 'custo' => (float) $d->custo,
                'situacao' => $d->desfeita_em ? ['Desfeita', 'neutral'] : ['No custo', 'success'], 'acoes' => $d->desfeita_em ? [] : ['desfazer']]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $this->naFilial($c, (int) $d['compra']);
        $this->despesa->lancar($c->empresa, (int) $d['compra'], $d['descricao'], $d['valor'], $d['base'], (int) $c->usuario->id);

        return 'Despesa somada no custo dos itens.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $this->naFilial($c, (int) DB::table('compras_despesas')->where('business_id', $c->empresa)->where('id', (int) $id)->value('transaction_id'));
        $this->despesa->desfazer($c->empresa, (int) $id);

        return 'Despesa desfeita. O custo voltou ao que era.';
    }

    /** A pessoa só mexe na compra das filiais dela, como na lista. */
    private function naFilial(Contexto $c, int $compra): void
    {
        $filial = DB::table('transactions')->where('business_id', $c->empresa)->where('id', $compra)->value('location_id');
        if ($c->filiais !== null && ! in_array((int) $filial, $c->filiais, true)) {
            throw new \DomainException(\App\Services\Loja\LojaDoUsuario::MENSAGEM);
        }
    }
}
