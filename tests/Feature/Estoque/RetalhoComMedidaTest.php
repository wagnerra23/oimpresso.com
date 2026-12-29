<?php

declare(strict_types=1);

use App\Services\Suprimentos\RetalhosComMedida;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Services\OrdemEmRascunho;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Retalho com medida e corrida do aço (UC-SUPRI-124 e 125). Chapa de 3,00 × 1,20 m, 3 mm = 84,78 kg a 8,00: a peça leva 56,52, o
 * retalho de 1 × 1 m volta com 23,55 e 4,71 viram sucata. 678,24 − 188,40 = 489,84 ficam na ordem.
 *
 * @covers-us US-ESTOQUE-031
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->quem = S::entrar($this, ['manufacturing.access_production', 'superadmin', 'view_purchase_price']);
    Painel::ligar('andamento_da_ordem', 'sobra_da_fabricacao');
    $this->local = S::local();
    $this->pronto = EstoqueFixture::singleProduct(S::BIZ);
    $this->retalho = EstoqueFixture::singleProduct(S::BIZ);
});

/** Chapa com um lote por corrida. @param array<string, float> $corridas corrida => kg; vazia = lote sem corrida */
function rcmChapa(object $t, array $corridas): EstoqueProduto
{
    $p = F::custo(EstoqueFixture::singleProduct(S::BIZ), 8);
    $dias = 30;
    foreach ($corridas as $corrida => $kg) {
        S::lote($p, $t->local, $kg, 8, ['lot_number' => $corrida === '' ? null : $corrida], $dias--);
    }
    EstoqueFixture::setStock($p, 0, $t->local, array_sum($corridas));

    return $p;
}

function rcmOrdem(object $t, float $pecas = 1): int
{
    request()->setLaravelSession(app('session.store')); // o número da ordem lê a sessão

    return (int) app(OrdemEmRascunho::class)->criar(S::BIZ, $t->local, $t->pronto->variationId(), $pecas, 'teste', $t->quem->id)->id;
}

function rcmDados(object $t, int $ordem, array $extra = []): array
{
    return array_merge(['ordem' => $ordem, 'produto' => $t->retalho->variationId(), 'quantidade' => 23.55, 'valor' => 8, 'comprimento' => 1, 'largura' => 1, 'espessura' => 3], $extra);
}

it('UC-SUPRI-124 · o retalho entra com medida e com a corrida da chapa, e o valor dele sai da ordem', function () {
    Painel::ligar(RetalhosComMedida::REGRA);
    F::receita($this->pronto, [rcmChapa($this, ['C-4471' => 84.78])->variationId() => 84.78]);
    $ordem = rcmOrdem($this);
    F::terminar($this, $ordem, 1);
    $antes = F::valorEmEstoque(S::BIZ, $this->local);
    expect($antes)->toBe(678.24); // 84,78 × 8

    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem, ['largura' => null]))->assertStatus(422);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem, ['corrida' => 'C-9999']))->assertStatus(422);
    expect(DB::table('mfg_sobras')->where('transaction_id', $ordem)->count())->toBe(0);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem))->assertOk();

    $lote = DB::table('purchase_lines')->where('variation_id', $this->retalho->variationId())->first();
    expect((string) $lote->lot_number)->toBe('C-4471')->and((float) $lote->quantity)->toBe(23.55)->and(S::saldo($this->retalho, $this->local))->toBe(23.55);
    // À mão: 678,24 − 23,55 × 8 = 489,84. No sistema: o custo da ordem, o do lote pronto e a soma do estoque, que não muda.
    expect(round((float) DB::table('transactions')->where('id', $ordem)->value('final_total'), 2))->toBe(489.84)
        ->and(round((float) DB::table('purchase_lines')->where('transaction_id', $ordem)->value('purchase_price_inc_tax'), 2))->toBe(489.84)
        ->and(F::valorEmEstoque(S::BIZ, $this->local))->toBe($antes)
        ->and(round(56.52 + 23.55 + 4.71, 2))->toBe(84.78);
    expect(array_values(Painel::linhas($this, 'fabricacao/sobras'))[0])->toMatchArray(['medida' => '1 × 1 m, 3 mm', 'corrida' => 'C-4471', 'resta' => 23.55, 'serve' => '', 'certificado' => ['Com corrida', 'success']]);
});

it('UC-SUPRI-124 · a próxima ordem do mesmo material recebe a sugestão, até o retalho acabar', function () {
    Painel::ligar(RetalhosComMedida::REGRA);
    F::receita($this->pronto, [rcmChapa($this, ['C-4471' => 200])->variationId() => 84.78]);
    $ordem = rcmOrdem($this);
    F::terminar($this, $ordem, 1);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem))->assertOk();
    $nova = rcmOrdem($this);
    $ref = (string) DB::table('transactions')->where('id', $nova)->value('ref_no');

    expect(array_values(Painel::linhas($this, 'fabricacao/sobras'))[0]['serve'])->toBe($ref)
        ->and(app(RetalhosComMedida::class)->aviso(S::BIZ, $nova))->toContain('1 × 1 m, 3 mm')->toContain('C-4471')
        ->and(app(RetalhosComMedida::class)->aviso(S::VIZINHA, $nova))->toBe('');
    DB::table('purchase_lines')->where('variation_id', $this->retalho->variationId())->update(['mfg_quantity_used' => 23.55]);
    expect(app(RetalhosComMedida::class)->aviso(S::BIZ, $nova))->toBe('')
        ->and(array_values(Painel::linhas($this, 'fabricacao/sobras'))[0]['serve'])->toBe('');
});

it('UC-SUPRI-125 · com duas corridas é preciso dizer qual, e sem corrida o retalho não serve para certificado', function () {
    Painel::ligar(RetalhosComMedida::REGRA);
    F::receita($this->pronto, [rcmChapa($this, ['C-1' => 50, 'C-2' => 50])->variationId() => 84.78]);
    $ordem = rcmOrdem($this);
    F::terminar($this, $ordem, 1);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem))->assertStatus(422);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem, ['corrida' => 'c-2']))->assertOk();
    expect((string) DB::table('mfg_sobras')->where('transaction_id', $ordem)->value('corrida'))->toBe('C-2');

    $this->pronto = EstoqueFixture::singleProduct(S::BIZ);
    F::receita($this->pronto, [rcmChapa($this, ['' => 100])->variationId() => 84.78]);
    $outra = rcmOrdem($this);
    F::terminar($this, $outra, 1);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $outra))->assertOk();
    expect(DB::table('mfg_sobras')->where('transaction_id', $outra)->value('corrida'))->toBeNull()
        ->and(array_values(Painel::linhas($this, 'fabricacao/sobras'))[0]['certificado'][1])->toBe('warning');
});

it('UC-SUPRI-125 · o lote da tinta não vira corrida do aço', function () {
    Painel::ligar(RetalhosComMedida::REGRA);
    [$chapa, $tinta] = [rcmChapa($this, ['' => 100]), rcmChapa($this, ['TINTA-7' => 100])];
    F::receita($this->pronto, [$chapa->variationId() => 84.78, $tinta->variationId() => 1]);
    $ordem = rcmOrdem($this);
    F::terminar($this, $ordem, 1);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem))->assertStatus(422);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem, ['material' => $this->retalho->variationId()]))->assertStatus(422);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem, ['material' => $chapa->variationId()]))->assertOk();
    expect(DB::table('mfg_sobras')->where('transaction_id', $ordem)->value('corrida'))->toBeNull();
});

it('UC-SUPRI-125 · desligada, a sobra guarda só o que guardava, e quem não pode é recusado', function () {
    F::receita($this->pronto, [rcmChapa($this, ['C-4471' => 84.78])->variationId() => 84.78]);
    $ordem = rcmOrdem($this);
    F::terminar($this, $ordem, 1);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem))->assertOk();
    $x = DB::table('mfg_sobras')->where('transaction_id', $ordem)->first();
    expect([$x->comprimento_m, $x->corrida, $x->origem_variation_id])->toBe([null, null, null])
        ->and(DB::table('purchase_lines')->where('variation_id', $this->retalho->variationId())->value('lot_number'))->toBeNull()
        ->and(array_column(Painel::pagina($this, 'fabricacao/sobras')['colunas'], 'chave'))->not->toContain('corrida')
        ->and(app(RetalhosComMedida::class)->aviso(S::BIZ, rcmOrdem($this)))->toBe('');

    Painel::ligar(RetalhosComMedida::REGRA);
    // Registro antigo, sem medida, continua abrindo.
    expect(array_values(Painel::linhas($this, 'fabricacao/sobras'))[0])->toMatchArray(['medida' => '', 'corrida' => '']);
    $alheio = EstoqueFixture::singleProduct(S::VIZINHA);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem, ['produto' => $alheio->variationId()]))->assertStatus(422);
    S::entrar($this, ['purchase.view']);
    Painel::gravar($this, 'fabricacao/sobras', rcmDados($this, $ordem))->assertNotFound();
    expect(DB::table('mfg_sobras')->where('transaction_id', $ordem)->count())->toBe(1);
});
