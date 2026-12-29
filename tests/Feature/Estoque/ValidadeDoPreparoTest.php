<?php

declare(strict_types=1);

use App\Services\Estoque\ValidadeDoPreparo;
use App\Services\Suprimentos\AntesDeLigarRegra;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\EstoqueFixture;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Preparar o molho e guardar com validade (UC-SUPRI-160 a 162): a data sai do prazo do produto e da hora do preparo, e a
 * etiqueta leva nome, lote, preparo, validade e quem fez.
 *
 * Contrato: resources/js/Pages/Suprimentos/Painel.casos.md.
 *
 * @covers-us US-ESTOQUE-050
 */
uses(DatabaseTransactions::class);

const PREPARO_AJAX = ['X-Requested-With' => 'XMLHttpRequest'];
const PREPARO_PERMISSOES = ['manufacturing.access_production', 'manufacturing.access_recipe', 'superadmin', 'print_labels.access', 'view_purchase_price'];
const PREPARO_EMPRESA = ['enable_product_expiry' => 1, 'enable_lot_number' => 1];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    DB::table('business')->where('id', S::BIZ)->update(PREPARO_EMPRESA);
    $this->quem = S::entrar($this, PREPARO_PERMISSOES, null, PREPARO_EMPRESA);
    $this->local = S::local();
    // O caso: 10 kg de tomate a 6 (60) e tempero de 40 dão 8 kg de molho.
    $this->molho = EstoqueFixture::singleProduct(S::BIZ);
    $this->tomate = F::custo(S::produtoComSaldo($this->local, 100, 6), 6);
    $this->tempero = F::custo(S::produtoComSaldo($this->local, 10, 40), 40);
    $receita = F::receita($this->molho, [$this->tomate->variationId() => 1.25, $this->tempero->variationId() => 0.125]);
    $this->ingredientes = DB::table('mfg_recipe_ingredients')->where('mfg_recipe_id', $receita)->pluck('id', 'variation_id');
    preparoPrazo($this->molho->productId, 5, 'days');
    $this->hora = now()->subDay()->setTime(14, 30);
});

function preparoPrazo(int $produto, ?float $prazo, ?string $tipo): void
{
    DB::table('products')->where('id', $produto)->update(['expiry_period' => $prazo, 'expiry_period_type' => $tipo]);
}

function preparoOrdem(object $t, array $extra = ['finalize' => 1]): int
{
    $antes = (int) DB::table('transactions')->max('id');
    // O número muda a cada ordem: duas iguais em seguida são clique duplo, e a segunda não grava.
    $t->post('/manufacturing/production', array_merge([
        'transaction_date' => $t->hora->format('d/m/Y H:i'), 'ref_no' => 'PREP-'.uniqid(), 'location_id' => $t->local, 'final_total' => '100', 'variation_id' => $t->molho->variationId(), 'quantity' => '8',
        'ingredients' => [$t->ingredientes[$t->tomate->variationId()] => ['quantity' => '10'], $t->ingredientes[$t->tempero->variationId()] => ['quantity' => '1']],
    ], $extra));

    $ordem = (int) DB::table('transactions')->where('type', 'production_purchase')->where('id', '>', $antes)->value('id');
    expect($ordem)->toBeGreaterThan(0, 'a ordem não foi gravada: '.json_encode(session('status')));

    return $ordem;
}

/** [validade, lote] gravados na linha do produto pronto. */
function preparoLote(int $ordem): array
{
    $l = DB::table('purchase_lines')->where('transaction_id', $ordem)->first();

    return [$l->exp_date === null ? null : substr((string) $l->exp_date, 0, 10), $l->lot_number];
}

function preparoEtiqueta(int $ordem, int $empresa = S::BIZ, ?array $filiais = null): ?array
{
    return app(ValidadeDoPreparo::class)->daOrdem($empresa, $filiais, $ordem);
}

it('UC-SUPRI-160 · a ordem finalizada ganha a validade do prazo do produto, contada da hora do preparo, e o custo por quilo continua o mesmo', function () {
    Painel::ligar(ValidadeDoPreparo::REGRA);
    $ordem = preparoOrdem($this);
    $ref = DB::table('transactions')->where('id', $ordem)->value('ref_no');

    // Preparo às 14:30 mais 5 dias. Dois caminhos: o que a etiqueta diz e a conta feita pelo banco.
    $pelaConta = DB::selectOne('SELECT DATE_ADD(transaction_date, INTERVAL 5 DAY) as v FROM transactions WHERE id = ?', [$ordem])->v;
    expect(preparoLote($ordem))->toBe([$this->hora->copy()->addDays(5)->toDateString(), $ref])
        ->and((string) DB::table('mfg_preparos')->where('transaction_id', $ordem)->value('validade_em'))->toBe((string) $pelaConta)
        ->and(preparoEtiqueta($ordem))->toMatchArray(['ordem_id' => $ordem, 'variation_id' => $this->molho->variationId(), 'lote' => $ref,
            'preparo' => $this->hora->format('d/m/Y H:i'), 'validade' => $this->hora->copy()->addDays(5)->format('d/m/Y H:i')])
        ->and(preparoEtiqueta($ordem)['por'])->toBe(trim($this->quem->first_name.' '.$this->quem->last_name));
    // 100 ÷ 8 = 12,50 por quilo; 0,2 kg no prato = 2,50.
    $custo = (float) DB::table('purchase_lines')->where('transaction_id', $ordem)->value('purchase_price_inc_tax');
    expect(round($custo, 2))->toBe(12.5)->and(round($custo * 0.2, 2))->toBe(2.5)->and(S::saldo($this->molho, $this->local))->toBe(8.0);
});

it('UC-SUPRI-160 · prazo em horas, em meses e vazio', function () {
    $v = fn (float $prazo, ?string $tipo) => ValidadeDoPreparo::vence('2026-01-31 20:00:00', $prazo, $tipo)?->format('Y-m-d H:i');
    expect([$v(0.5, 'days'), $v(5, 'days'), $v(1, 'months'), $v(0, 'days'), $v(5, null)])
        ->toBe(['2026-02-01 08:00', '2026-02-05 20:00', '2026-02-28 20:00', null, null]);
});

it('UC-SUPRI-160 · desligada nada muda; a data e o lote digitados valem sobre os calculados; sem prazo não inventa data', function () {
    $antiga = preparoOrdem($this);
    expect(preparoLote($antiga))->toBe([null, null])->and(DB::table('mfg_preparos')->where('transaction_id', $antiga)->exists())->toBeFalse()
        ->and(preparoEtiqueta($antiga))->toBeNull();

    Painel::ligar(ValidadeDoPreparo::REGRA);
    // A ordem de antes da regra abre a etiqueta, mas sem data.
    expect(preparoEtiqueta($antiga)['validade'])->toBeNull();
    $digitada = now()->addDays(2);
    $ordem = preparoOrdem($this, ['finalize' => 1, 'exp_date' => $digitada->format('d/m/Y'), 'lot_number' => 'MOLHO-7']);
    expect(preparoLote($ordem))->toBe([$digitada->toDateString(), 'MOLHO-7'])
        ->and(preparoEtiqueta($ordem))->toMatchArray(['lote' => 'MOLHO-7', 'validade' => $digitada->format('d/m/Y')]);

    preparoPrazo($this->molho->productId, null, null);
    expect(preparoLote(preparoOrdem($this))[0])->toBeNull();
    // Rascunho ainda não foi preparado.
    $rascunho = preparoOrdem($this, []);
    expect(preparoLote($rascunho))->toBe([null, null])->and(preparoEtiqueta($rascunho))->toBeNull();
    // Com o controle de validade da empresa desligado, a data não entra, e quem liga a regra é avisado.
    preparoPrazo($this->molho->productId, 5, 'days');
    DB::table('business')->where('id', S::BIZ)->update(['enable_product_expiry' => 0]);
    expect(preparoLote(preparoOrdem($this))[0])->toBeNull()
        ->and(array_column(app(AntesDeLigarRegra::class)->empresa(S::BIZ)['regras'], 'aviso', 'chave')[ValidadeDoPreparo::REGRA])->toContain('controle de validade');
});

it('UC-SUPRI-161 · reabrir tira a data calculada uma vez só, e finalizar de novo usa o prazo novo; a data digitada fica', function () {
    Painel::ligar(ValidadeDoPreparo::REGRA, 'reabrir_ordem_finalizada', 'andamento_da_ordem');
    $ordem = preparoOrdem($this);
    $this->post("/manufacturing/production/{$ordem}/reabrir", [], PREPARO_AJAX)->assertJson(['success' => true]);
    $this->post("/manufacturing/production/{$ordem}/reabrir", [], PREPARO_AJAX);
    expect(preparoLote($ordem))->toBe([null, null])->and(DB::table('mfg_preparos')->where('transaction_id', $ordem)->count())->toBe(0)->and(S::saldo($this->molho, $this->local))->toBe(0.0);

    preparoPrazo($this->molho->productId, 3, 'days');
    F::terminar($this, $ordem, 8);
    $fim = DB::table('transactions')->where('id', $ordem)->first();
    expect((int) $fim->mfg_is_final)->toBe(1)
        ->and(preparoLote($ordem)[0])->toBe(now()->parse($fim->transaction_date)->addDays(3)->toDateString())
        ->and(DB::table('mfg_preparos')->where('transaction_id', $ordem)->count())->toBe(1);

    $digitada = now()->addDays(2);
    $outra = preparoOrdem($this, ['finalize' => 1, 'exp_date' => $digitada->format('d/m/Y')]);
    $this->post("/manufacturing/production/{$outra}/reabrir", [], PREPARO_AJAX)->assertJson(['success' => true]);
    expect(preparoLote($outra)[0])->toBe($digitada->toDateString());
});

it('UC-SUPRI-162 · a tela de etiquetas abre com o preparo da ordem; desligada, de outra empresa ou de outra filial, não', function () {
    $ordem = preparoOrdem($this);
    $this->get("/labels/show?ordem_id={$ordem}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Produto/Etiquetas/Index', false)->where('linhas', []));

    Painel::ligar(ValidadeDoPreparo::REGRA);
    $ordem = preparoOrdem($this);
    $this->get("/labels/show?ordem_id={$ordem}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('linhas', 1)->where('linhas.0.qtd', 1)->where('linhas.0.preparo.ordem_id', $ordem)->where('linhas.0.preparo.preparo', $this->hora->format('d/m/Y H:i')));

    app(RegrasDeSuprimentos::class)->definir(S::VIZINHA, ValidadeDoPreparo::REGRA, true);
    expect(preparoEtiqueta($ordem, S::VIZINHA))->toBeNull()->and(preparoEtiqueta($ordem, S::BIZ, [S::local()]))->toBeNull()->and(preparoEtiqueta($ordem, S::BIZ, [$this->local]))->not->toBeNull();
});

it('UC-SUPRI-162 · a impressão recusa ordem trocada, sem validade ou sem permissão, e o texto vem do servidor', function () {
    Painel::ligar(ValidadeDoPreparo::REGRA);
    $ordem = preparoOrdem($this);
    $modelo = (int) DB::table('barcodes')->insertGetId(['name' => 'Preparo', 'width' => 6, 'height' => 4, 'stickers_in_one_row' => 1, 'stickers_in_one_sheet' => 1, 'is_continuous' => 0, 'is_default' => 0,
        'business_id' => S::BIZ, 'created_at' => now(), 'updated_at' => now()]);
    $imprimir = fn (int $o, int $variacao) => $this->get('/labels/preview?'.http_build_query(['barcode_setting' => $modelo, 'products' => [['variation_id' => $variacao, 'quantity' => 1, 'ordem_id' => $o]]]));
    $imprimir($ordem, $this->tomate->variationId())->assertNotFound();
    $imprimir(999999999, $this->molho->variationId())->assertNotFound();
    $imprimir(0, $this->molho->variationId())->assertNotFound();
    preparoPrazo($this->molho->productId, null, null);
    $imprimir(preparoOrdem($this), $this->molho->variationId())->assertStatus(422);

    // `preview()` termina com `exit`: o desenho da etiqueta é conferido direto na folha que ele usa.
    $produto = (object) ['product_name' => 'Molho de tomate da casa com manjericão fresco e alho', 'preparo' => preparoEtiqueta($ordem)];
    $html = view('labels.partials.preparo', ['preparo' => $produto->preparo, 'nome' => $produto->product_name, 'barcode_details' => (object) ['width' => 6, 'height' => 4]])->render();
    expect($html)->toContain($produto->product_name, 'Lote: '.$produto->preparo['lote'], 'Preparo: '.$this->hora->format('d/m/Y H:i'),
        'Validade: '.$this->hora->copy()->addDays(5)->format('d/m/Y H:i'), 'Feito por: '.e($produto->preparo['por']));

    S::entrar($this, ['manufacturing.access_production'], null, PREPARO_EMPRESA);
    $this->get("/labels/show?ordem_id={$ordem}")->assertForbidden();
    $imprimir($ordem, $this->molho->variationId())->assertForbidden();
});
