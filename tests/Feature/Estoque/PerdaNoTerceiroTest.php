<?php

declare(strict_types=1);

use App\Services\Suprimentos\Assuntos\FabricacaoEmTerceiro;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Services\OrdemEmRascunho;
use Tests\Support\EstoqueFixture;
use Tests\Support\FabricacaoFixture as F;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * Mandar zincar fora (UC-SUPRI-126 a 128). 100 peças com 2.000,00 de material vão; voltam 97 boas e 3 perdidas; o serviço custa
 * 485,00. Cada boa sai a 2.485 ÷ 97 = 25,62, e não a 24,85, que seria dividir por 100.
 *
 * @covers-us US-ESTOQUE-032
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->quem = S::entrar($this, ['manufacturing.access_production', 'superadmin', 'view_purchase_price', 'purchase.view', 'purchase.update', 'financeiro.contas_receber.create']);
    Painel::ligar('andamento_da_ordem', 'fabricacao_em_terceiro');
    $this->local = S::local();
    $this->pronto = EstoqueFixture::singleProduct(S::BIZ);
    $this->aco = F::custo(S::produtoComSaldo($this->local, 1000, 10), 10);
    F::receita($this->pronto, [$this->aco->variationId() => 2]); // 2 kg a 10,00: 20,00 de material por peça
    request()->setLaravelSession(app('session.store')); // o número da ordem lê a sessão
    $this->ordem = (int) app(OrdemEmRascunho::class)->criar(S::BIZ, $this->local, $this->pronto->variationId(), 100, 'teste', $this->quem->id)->id;
});

function pntMandar(object $t, float $q = 100): int
{
    Painel::gravar($t, 'fabricacao/terceiros', ['ordem' => $t->ordem, 'terceiro' => S::fornecedor(), 'servico' => 'Zincagem', 'quantidade' => $q, 'valor' => 485])->assertOk();

    return (int) DB::table('mfg_remessas')->where('transaction_id', $t->ordem)->max('id');
}

/** [boas, perdidas, total, custo por peça] da ordem. */
function pntOrdem(object $t): array
{
    $o = DB::table('transactions')->where('id', $t->ordem)->first(['mfg_wasted_units', 'final_total']);
    $l = DB::table('purchase_lines')->where('transaction_id', $t->ordem)->first(['quantity', 'purchase_price_inc_tax']);

    return [(float) $l->quantity, (float) $o->mfg_wasted_units, round((float) $o->final_total, 2), round((float) $l->purchase_price_inc_tax, 2)];
}

it('UC-SUPRI-126 · o que está no terceiro aparece com peças e material, e a ordem espera a volta', function () {
    Painel::ligar(FabricacaoEmTerceiro::PERDA, 'material_com_terceiro');
    $r = pntMandar($this);
    expect(Painel::linhas($this, 'fabricacao/terceiros')[$r])->toMatchArray(['fora' => 100, 'material' => 2000])
        ->and(collect(Painel::pagina($this, 'fabricacao/terceiros')['numeros'])->pluck('valor')->map(fn ($v) => (float) $v)->all())->toBe([100.0, 2000.0])
        ->and(Painel::linhas($this, 'deposito/com-terceiros')["ordem-{$r}"])->toMatchArray(['resta' => 100, 'acoes' => []]);
    expect(F::terminar($this, $this->ordem, 100))->toMatchArray(['success' => false]);
    expect($this->delete("/manufacturing/production/{$this->ordem}", [], ['X-Requested-With' => 'XMLHttpRequest'])->json('success'))->toBeFalse()
        ->and(DB::table('transactions')->where('id', $this->ordem)->exists())->toBeTrue();
});

it('UC-SUPRI-127 · a peça perdida sai da ordem e o custo se divide pelas que voltaram', function () {
    Painel::ligar(FabricacaoEmTerceiro::PERDA);
    $r = pntMandar($this);
    Painel::agir($this, 'fabricacao/terceiros', $r, 'voltou', ['quantidade' => 97, 'perdida' => 3])->assertOk();
    expect(pntOrdem($this))->toBe([97.0, 3.0, 2485.0, 25.62])->and(round(2485 / 97, 2))->toBe(25.62)->and(round(2485 / 100, 2))->toBe(24.85);
    // Clicar de novo não abate outra vez, e a peça perdida não pode ir de novo.
    Painel::agir($this, 'fabricacao/terceiros', $r, 'voltou', ['quantidade' => 97, 'perdida' => 3])->assertStatus(422);
    Painel::gravar($this, 'fabricacao/terceiros', ['ordem' => $this->ordem, 'terceiro' => S::fornecedor(), 'servico' => 'Pintura', 'quantidade' => 98, 'valor' => 0])->assertStatus(422);
    expect(pntOrdem($this)[0])->toBe(97.0);

    expect(F::terminar($this, $this->ordem, 97))->toMatchArray(['success' => true]);
    // Saldo e lote: 97 prontas; o aço sai inteiro (200 kg). O valor do estoque sobe só o serviço.
    expect([S::saldo($this->pronto, $this->local), S::saldo($this->aco, $this->local)])->toBe([97.0, 800.0])
        ->and((float) DB::table('purchase_lines')->where('variation_id', $this->aco->variationId())->sum('mfg_quantity_used'))->toBe(200.0)
        ->and(abs(F::valorEmEstoque(S::BIZ, $this->local) - (10000 + 485)))->toBeLessThan(0.02);
});

it('UC-SUPRI-127 · a peça que apareceu volta para a ordem, e perder todas é recusado', function () {
    Painel::ligar(FabricacaoEmTerceiro::PERDA);
    $r = pntMandar($this);
    Painel::agir($this, 'fabricacao/terceiros', $r, 'voltou', ['quantidade' => 0, 'perdida' => 100])->assertStatus(422);
    expect(pntOrdem($this))->toBe([100.0, 0.0, 2000.0, 20.0]);
    Painel::agir($this, 'fabricacao/terceiros', $r, 'voltou', ['quantidade' => 97, 'perdida' => 3])->assertOk();
    Painel::agir($this, 'fabricacao/terceiros', $r, 'achou', ['quantidade' => 4])->assertStatus(422);
    Painel::agir($this, 'fabricacao/terceiros', $r, 'achou', ['quantidade' => 3])->assertOk();
    Painel::agir($this, 'fabricacao/terceiros', $r, 'achou', ['quantidade' => 3])->assertStatus(422);
    expect(pntOrdem($this))->toBe([100.0, 0.0, 2485.0, 24.85]);
});

it('UC-SUPRI-128 · a perda é cobrada uma vez em contas a receber, sem mexer no custo, e dá para cancelar', function () {
    Painel::ligar(FabricacaoEmTerceiro::PERDA);
    $r = pntMandar($this);
    $dados = ['valor' => 60, 'vence' => now()->addDays(30)->toDateString()];
    Painel::agir($this, 'fabricacao/terceiros', $r, 'cobrar', $dados)->assertStatus(422); // ainda está fora
    Painel::agir($this, 'fabricacao/terceiros', $r, 'voltou', ['quantidade' => 97, 'perdida' => 3])->assertOk();
    expect((float) Painel::pagina($this, 'fabricacao/terceiros')['linhas'][0]['valores']['cobrar']['valor'])->toBe(60.0); // 3 peças × 20,00 de material
    $titulos = fn () => DB::table('fin_titulos')->where('business_id', S::BIZ)->where('origem_chave', "mfg_remessa_perda:{$r}");

    Painel::agir($this, 'fabricacao/terceiros', $r, 'cobrar', $dados)->assertOk();
    Painel::agir($this, 'fabricacao/terceiros', $r, 'cobrar', $dados)->assertStatus(422);
    expect($titulos()->count())->toBe(1)->and((float) $titulos()->value('valor_total'))->toBe(60.0)->and((string) $titulos()->value('tipo'))->toBe('receber')
        ->and(pntOrdem($this))->toBe([97.0, 3.0, 2485.0, 25.62]);
    Painel::agir($this, 'fabricacao/terceiros', $r, 'achou', ['quantidade' => 3])->assertStatus(422);
    Painel::agir($this, 'fabricacao/terceiros', $r, 'descobrar')->assertOk();
    Painel::agir($this, 'fabricacao/terceiros', $r, 'descobrar')->assertStatus(422);
    expect((string) $titulos()->value('status'))->toBe('cancelado');
});

it('UC-SUPRI-128 · desligada, a perda só fica anotada; outra empresa e quem não pode são recusados', function () {
    $r = pntMandar($this);
    Painel::agir($this, 'fabricacao/terceiros', $r, 'cobrar', ['valor' => 1, 'vence' => now()->toDateString()])->assertNotFound();
    Painel::agir($this, 'fabricacao/terceiros', $r, 'voltou', ['quantidade' => 97, 'perdida' => 3])->assertOk();
    // Como sempre foi: a ordem segue com 100, e 2.485 ÷ 100 = 24,85.
    expect(pntOrdem($this))->toBe([100.0, 0.0, 2485.0, 24.85])
        ->and(array_column(Painel::pagina($this, 'fabricacao/terceiros')['colunas'], 'chave'))->not->toContain('fora');

    Painel::ligar(FabricacaoEmTerceiro::PERDA);
    $alheia = (int) DB::table('mfg_remessas')->insertGetId(['business_id' => S::VIZINHA, 'transaction_id' => $this->ordem, 'contact_id' => S::fornecedor(S::VIZINHA), 'servico' => 'Zincagem', 'enviada_em' => now()->toDateString(),
        'quantidade' => 10, 'valor' => 0, 'created_by' => EstoqueFixture::userId(S::VIZINHA), 'created_at' => now(), 'updated_at' => now()]);
    Painel::agir($this, 'fabricacao/terceiros', $alheia, 'voltou', ['quantidade' => 7, 'perdida' => 3])->assertStatus(422);

    S::entrar($this, ['manufacturing.access_production']); // fabrica, mas não lança conta a receber
    Painel::agir($this, 'fabricacao/terceiros', $r, 'cobrar', ['valor' => 60, 'vence' => now()->toDateString()])->assertNotFound();
    S::entrar($this, ['purchase.view']);
    Painel::agir($this, 'fabricacao/terceiros', $r, 'achou', ['quantidade' => 3])->assertNotFound();
    expect(pntOrdem($this)[0])->toBe(100.0);
});
