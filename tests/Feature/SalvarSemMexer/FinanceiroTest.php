<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\RegistroCheio;
use Tests\Support\SalvaSemMexer;

uses(DatabaseTransactions::class, RegistroCheio::class, SalvaSemMexer::class);

beforeEach(fn () => $this->prepararEmpresa());

/** Lançamento com todas as colunas que a pessoa ou outro módulo pode ter gravado. O que vem de venda, compra ou despesa nasce do sistema. */
function ssmTitulo(object $t, string $origem): int
{
    if ($origem === 'manual') {
        $id = $t->nova('fin_titulos', ['numero' => 'P998877', 'tipo' => 'pagar', 'status' => 'aberto', 'valor_total' => 100.55, 'valor_aberto' => 100.55, 'emissao' => today(), 'vencimento' => today(),
            'competencia_mes' => today()->format('Y-m'), 'origem' => 'manual', 'cliente_descricao' => 'Aluguel da sala', 'created_by' => $t->eu->id]);
    } else {
        $tipo = ['venda' => 'sell', 'compra' => 'purchase', 'despesa' => 'expense'][$origem];
        $tx = $t->nova('transactions', ['location_id' => $t->local, 'type' => $tipo, 'status' => $tipo === 'purchase' ? 'received' : 'final', 'payment_status' => 'due', 'contact_id' => $t->contato(), 'invoice_no' => 'SSM-1001',
            'ref_no' => 'SSM-C1', 'transaction_date' => now(), 'total_before_tax' => 100.55, 'final_total' => 100.55, 'essentials_duration' => 0, 'created_by' => $t->eu->id]);
        $id = (int) DB::table('fin_titulos')->where('origem', $origem)->where('origem_id', $tx)->value('id');
        expect((string) DB::table('fin_titulos')->where('id', $id)->value('cliente_descricao'))->toMatch('/#(V|PC|E)-\d+/', 'o título precisa nascer com a marca da origem, ou o teste não prova nada');
    }
    $conta = $t->conta();
    $t->encher('fin_titulos', $id, [
        'legacy_id' => 'L-1', 'aprovacao_status' => 'aprovado', 'aprovado_by' => $t->eu->id, 'aprovado_at' => now()->subDay(), 'aprovacao_motivo' => 'Conferido', 'forma_pagamento' => 'boleto',
        'conta_bancaria_id' => $t->nova('fin_contas_bancarias', ['account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '00000000000191', 'beneficiario_razao_social' => 'Teste SSM']),
        'plano_conta_id' => $t->nova('fin_planos_conta', ['codigo' => '9.9.99.'.($origem === 'venda' ? '1' : '2'), 'nome' => 'SSM Plano', 'tipo' => $origem === 'venda' ? 'receita' : 'despesa', 'nivel' => 4, 'natureza' => $origem === 'venda' ? 'credito' : 'debito', 'aceita_lancamento' => 1]),
        'categoria_id' => $t->nova('fin_categorias', ['nome' => 'SSM Categoria', 'tipo' => 'ambos']), 'observacoes' => "Primeira linha\nSegunda linha", 'updated_by' => $t->eu->id, 'conferido_by' => $t->eu->id, 'conferido_at' => now()->subHour(),
    ]);

    return $id;
}

it('Financeiro, editar o lançamento: salvar sem mexer não muda nada', function (string $origem) {
    $id = ssmTitulo($this, $origem);
    $this->provar("lançamento de {$origem}", ['rota' => 'financeiro/unificado/{id}', 'url' => "/financeiro/unificado/{$id}", 'tela' => '/financeiro/unificado', 'roteiro' => 'financeiro: editar campos do lançamento',
        'dados' => ['linha' => '100,55'], 'podeMudar' => ['fin_titulos.updated_by']]);
})->with(['venda', 'compra', 'despesa', 'manual']);
