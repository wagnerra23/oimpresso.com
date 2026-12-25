<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Services\OrdemEmRascunho;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Custo por filial e padrão, saldo da contabilidade, feito fora, sobra, inspeção, desmontagem e aproveitamento da máquina
 * pela tela /suprimentos (US-ESTOQUE-012).
 *
 * @covers-us US-ESTOQUE-012
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    Painel::ligar('andamento_da_ordem');
    $this->quem = S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.update', 'view_purchase_price', 'manufacturing.access_production', 'manufacturing.add_recipe', 'superadmin']);
    $this->local = S::local();
});

/** Ordem de `$q` prontos, cada um com 2 do insumo a 5, em rascunho. @return array{0: int, 1: EstoqueProduto, 2: EstoqueProduto} */
function cfOrdem(object $t, float $q, float $extra = 0): array
{
    $pronto = EstoqueFixture::singleProduct(S::BIZ);
    $insumo = F::custo(S::produtoComSaldo($t->local, 100, 5), 5);
    F::receita($pronto, [$insumo->variationId() => 2], 1, $extra);
    request()->setLaravelSession(app('session.store')); // o número da ordem lê a sessão

    return [(int) app(OrdemEmRascunho::class)->criar(S::BIZ, $t->local, $pronto->variationId(), $q, 'teste', $t->quem->id)->id, $pronto, $insumo];
}

function cfCusto(EstoqueProduto $p): float
{
    return round((float) DB::table('purchase_lines')->where('variation_id', $p->variationId())->orderByDesc('id')->value('purchase_price_inc_tax'), 4);
}

it('UC-SUPRI-30 · o custo por filial pesa só o que resta em cada uma', function () {
    Painel::ligar('custo_por_filial');
    $outra = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    S::lote($p, $this->local, 10, 10, ['quantity_sold' => 5]);
    S::lote($p, $this->local, 5, 20);
    S::lote($p, $outra, 10, 30);
    $l = Painel::linhas($this, 'custos/por-filial');
    // Aqui: (5×10 + 5×20) ÷ 10 = 15. Lá: 30. Empresa: 450 ÷ 20 = 22,5.
    expect($l["{$this->local}-{$p->variationId()}"])->toMatchArray(['quantidade' => 10, 'custo' => 15, 'empresa' => 22.5, 'valor' => 150])
        ->and($l["{$outra}-{$p->variationId()}"])->toMatchArray(['custo' => 30, 'valor' => 300]);
});

it('UC-SUPRI-31 · cada entrada é comparada com o custo padrão que valia no dia dela', function () {
    Painel::ligar('custo_padrao');
    $p = EstoqueFixture::singleProduct(S::BIZ);
    foreach ([[40, 10], [5, 12]] as [$dias, $custo]) {
        Painel::gravar($this, 'custos/padrao', ['produto' => $p->variationId(), 'custo' => $custo, 'desde' => now()->subDays($dias)->toDateString()])->assertOk();
    }
    S::lote($p, $this->local, 10, 11, [], 20);
    S::lote($p, $this->local, 10, 12, [], 2);
    // Vinte dias atrás o padrão era 10: 10 a mais. A de anteontem está no padrão de 12.
    expect(array_values(Painel::linhas($this, 'custos/padrao')))->toHaveCount(1)
        ->and(array_values(Painel::linhas($this, 'custos/padrao'))[0])->toMatchArray(['custo' => 12, 'real' => 11.5, 'valor' => 10]);
});

it('UC-SUPRI-32 · o estoque do fim do mês é comparado com o contador, e a diferença pede explicação', function () {
    Painel::ligar('estoque_na_contabilidade');
    $mes = now()->startOfMonth()->subMonth();
    $antes = (float) app(App\Services\Estoque\ConsultasDeEstoque::class)->naData(S::BIZ, null, $mes->copy()->endOfMonth()->toDateString())->sum('valor');
    $p = EstoqueFixture::singleProduct(S::BIZ);
    S::lote($p, $this->local, 10, 10, [], (int) $mes->copy()->addDays(3)->diffInDays(now()));
    EstoqueFixture::setStock($p, 0, $this->local, 10);
    DB::table('transactions')->where('location_id', $this->local)->update(['created_at' => now()]);
    Painel::gravar($this, 'custos/contabilidade', ['mes' => $mes->format('Y-m'), 'valor' => round($antes + 80, 2)])->assertOk();
    $l = Painel::linhas($this, 'custos/contabilidade');
    $id = array_key_first($l);
    expect($l[$id])->toMatchArray(['diferenca' => 20, 'depois' => '1 lançamentos', 'situacao' => ['Não bate', 'destructive']]);
    Painel::agir($this, 'custos/contabilidade', $id, 'explicar', ['explicacao' => 'Compra lançada depois'])->assertOk();
    expect(Painel::linhas($this, 'custos/contabilidade')[$id]['situacao'][0])->toBe('Explicada');
});

it('UC-SUPRI-33 · o serviço feito fora entra no custo, e a ordem só termina quando tudo volta', function () {
    Painel::ligar('fabricacao_em_terceiro');
    [$ordem, $pronto] = cfOrdem($this, 10, 20);
    $dados = ['ordem' => $ordem, 'terceiro' => S::fornecedor(), 'servico' => 'Laminação', 'quantidade' => 10, 'valor' => 30];
    Painel::gravar($this, 'fabricacao/terceiros', ['quantidade' => 11] + $dados)->assertStatus(422);
    Painel::gravar($this, 'fabricacao/terceiros', $dados)->assertOk();
    expect(F::terminar($this, $ordem, 10))->toMatchArray(['success' => false]);
    $id = array_key_first(Painel::linhas($this, 'fabricacao/terceiros'));
    Painel::agir($this, 'fabricacao/terceiros', $id, 'voltou', ['quantidade' => 6, 'perdida' => 0])->assertOk();
    // 4 ainda fora: dá para terminar as 6 que voltaram, e não 7.
    expect(F::terminar($this, $ordem, 7))->toMatchArray(['success' => false]);
    Painel::agir($this, 'fabricacao/terceiros', $id, 'voltou', ['quantidade' => 5, 'perdida' => 0])->assertStatus(422);
    Painel::agir($this, 'fabricacao/terceiros', $id, 'voltou', ['quantidade' => 4, 'perdida' => 0])->assertOk();
    expect(F::terminar($this, $ordem, 10))->toMatchArray(['success' => true]);
    // 10 × 2 × 5 = 100 de insumo, 20 de custo fixo e 30 do serviço: 15 por unidade.
    expect(cfCusto($pronto))->toBe(15.0)->and(S::saldo($pronto, $this->local))->toBe(10.0);
});

it('UC-SUPRI-35 · a sobra entra com valor, o principal fica mais barato no mesmo valor, e a soma não muda', function () {
    Painel::ligar('sobra_da_fabricacao', 'reabrir_ordem_finalizada');
    [$ordem, $pronto] = cfOrdem($this, 10);
    F::terminar($this, $ordem, 10);
    $antes = F::valorEmEstoque(S::BIZ, $this->local);
    $retalho = EstoqueFixture::singleProduct(S::BIZ);
    $dados = ['ordem' => $ordem, 'produto' => $retalho->variationId(), 'quantidade' => 5, 'valor' => 4];
    Painel::gravar($this, 'fabricacao/sobras', ['produto' => $pronto->variationId()] + $dados)->assertStatus(422);
    Painel::gravar($this, 'fabricacao/sobras', ['valor' => 20] + $dados)->assertStatus(422);
    Painel::gravar($this, 'fabricacao/sobras', $dados)->assertOk();
    // 100 de insumo − 20 de retalho = 80 ÷ 10 = 8.
    expect(cfCusto($pronto))->toBe(8.0)->and(S::saldo($retalho, $this->local))->toBe(5.0)->and(F::valorEmEstoque(S::BIZ, $this->local))->toBe($antes);
    // Reaberta, o custo cheio voltaria e a sobra ficaria valendo duas vezes.
    expect($this->post("/manufacturing/production/{$ordem}/reabrir", [], ['X-Requested-With' => 'XMLHttpRequest'])->json('success'))->toBeFalse();
    // Já vendeu: o custo não muda mais.
    DB::table('purchase_lines')->where('variation_id', $pronto->variationId())->update(['quantity_sold' => 1]);
    Painel::gravar($this, 'fabricacao/sobras', ['quantidade' => 1] + $dados)->assertStatus(422);
    expect(cfCusto($pronto))->toBe(8.0);
});

it('UC-SUPRI-36 · produto com ficha não entra no estoque sem inspeção aprovada, por nenhum dos caminhos', function () {
    Painel::ligar('inspecao_na_fabricacao');
    [$ordem, $pronto, $insumo] = cfOrdem($this, 10);
    Painel::gravar($this, 'fabricacao/fichas', ['produto' => $pronto->variationId(), 'perguntas' => "A cor bate?\nO corte está reto?\n"])->assertOk();
    expect(F::terminar($this, $ordem, 10))->toMatchArray(['success' => false]);
    // Ordem que nasceria finalizada pela tela de sempre.
    $ingrediente = (int) DB::table('mfg_recipe_ingredients')->where('variation_id', $insumo->variationId())->value('id');
    $this->post('/manufacturing/production', ['transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $this->local, 'final_total' => '1', 'variation_id' => $pronto->variationId(), 'quantity' => '3', 'ingredients' => [$ingrediente => ['quantity' => '6']], 'finalize' => 1]);
    expect(S::saldo($pronto, $this->local))->toBe(0.0)->and(DB::table('transactions')->where('type', 'production_purchase')->where('location_id', $this->local)->count())->toBe(1);

    $r = fn (bool $a, bool $b) => ['respostas' => [['pergunta' => 'A cor bate?', 'passou' => $a], ['pergunta' => 'O corte está reto?', 'passou' => $b]]];
    Painel::agir($this, 'fabricacao/inspecoes', $ordem, 'inspecionar', ['respostas' => [['pergunta' => 'A cor bate?', 'passou' => true]]])->assertStatus(422);
    Painel::agir($this, 'fabricacao/inspecoes', $ordem, 'inspecionar', $r(true, false))->assertOk();
    expect(Painel::linhas($this, 'fabricacao/inspecoes')[$ordem])->toMatchArray(['reprovou' => 'O corte está reto?', 'situacao' => ['Reprovada', 'destructive']])->and(F::terminar($this, $ordem, 10))->toMatchArray(['success' => false]);
    Painel::agir($this, 'fabricacao/inspecoes', $ordem, 'inspecionar', $r(true, true))->assertOk();
    // Aprovada, também dá para terminar só uma parte.
    expect(F::terminar($this, $ordem, 4))->toMatchArray(['success' => true])->and(F::terminar($this, $ordem, 6))->toMatchArray(['success' => true])->and(S::saldo($pronto, $this->local))->toBe(10.0);
});

it('UC-SUPRI-37 · desmontar tira o pronto e devolve o insumo sem criar valor', function () {
    Painel::ligar('desmontar_produto');
    [$ordem, $pronto, $insumo] = cfOrdem($this, 10, 50);
    F::terminar($this, $ordem, 10);
    $antes = F::valorEmEstoque(S::BIZ, $this->local);
    $dados = ['produto' => $pronto->variationId(), 'local' => $this->local, 'quantidade' => 4, 'aproveita' => 75];
    Painel::gravar($this, 'fabricacao/desmontar', ['quantidade' => 11] + $dados)->assertStatus(422);
    Painel::gravar($this, 'fabricacao/desmontar', $dados)->assertOk();
    // Custou 15 cada (10 de insumo e 5 de custo fixo). Voltam 4 × 2 × 75% = 6 do insumo, a 5: 30. Perda: 60 − 30.
    expect(S::saldo($pronto, $this->local))->toBe(6.0)->and(S::saldo($insumo, $this->local))->toBe(86.0)
        ->and(array_values(Painel::linhas($this, 'fabricacao/desmontar'))[0])->toMatchArray(['custou' => 60, 'voltou' => 30, 'perda' => 30])
        ->and(F::valorEmEstoque(S::BIZ, $this->local))->toBe(round($antes - 30, 2));
    // O insumo encareceu depois: o que volta nunca vale mais do que o pronto custou.
    F::custo($insumo, 50);
    Painel::gravar($this, 'fabricacao/desmontar', ['quantidade' => 2, 'aproveita' => 100] + $dados)->assertOk();
    expect(array_values(Painel::linhas($this, 'fabricacao/desmontar'))[0])->toMatchArray(['custou' => 30, 'voltou' => 30, 'perda' => 0]);
});

it('UC-SUPRI-38 · o aproveitamento da máquina sai do apontado, sem contar a hora duas vezes', function () {
    Painel::ligar('aproveitamento_da_maquina');
    $posto = (int) DB::table('pcp_postos')->insertGetId(['business_id' => S::BIZ, 'codigo' => 'P'.uniqid(), 'nome' => 'Plotter', 'tipo_custo' => 'maquina', 'capacidade_por_hora' => 10, 'horas_por_dia' => 8, 'created_at' => now(), 'updated_at' => now()]);
    $motivo = (int) DB::table('pcp_motivos')->insertGetId(['business_id' => S::BIZ, 'posto_id' => $posto, 'tipo' => 'pausa', 'nome' => 'Troca de tinta', 'created_at' => now(), 'updated_at' => now()]);
    $dia = now()->subDays(2)->startOfDay();
    $ap = fn (string $tipo, float $hora, array $x = []) => (int) DB::table('pcp_apontamentos')->insertGetId($x + ['business_id' => S::BIZ, 'chave_idempotencia' => uniqid('', true), 'tipo' => $tipo, 'posto_id' => $posto, 'tipo_custo' => 'maquina', 'custo_hora' => 0, 'iniciado_por' => $this->quem->id, 'momento' => $dia->copy()->addMinutes((int) ($hora * 60))]);
    // Roda das 8 às 10, para 1 hora, e das 11 às 13. Outra ordem na mesma máquina das 9 às 10 não soma.
    $a = $ap('inicio', 8);
    $b = $ap('inicio', 9);
    $ap('fim', 10, ['inicio_id' => $b]);
    $ap('pausa', 10, ['inicio_id' => $a, 'motivo_id' => $motivo]);
    $ap('fim', 13, ['inicio_id' => $ap('inicio', 11), 'qtd_produzida' => 27, 'qtd_perdida' => 3]);
    // Tempo 4 ÷ 8 = 50%; ritmo 30 ÷ 40 = 75%; boas 27 ÷ 30 = 90%; índice 33,75%.
    expect(Painel::linhas($this, 'fabricacao/maquinas')[$posto])->toMatchArray(['rodou' => 4, 'devia' => 8, 'tempo' => 50, 'ritmo' => 75, 'boas' => 90, 'indice' => 33.75, 'paradas' => 'Troca de tinta 1,0 h', 'situacao' => ['Baixo', 'destructive']]);
});
