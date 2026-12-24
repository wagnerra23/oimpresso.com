<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Aba Comercial da ficha do cliente (`ComercialTab.tsx`): o que a loja digita em "Limite de crédito" e
 * "Prazo padrão" tem de ficar gravado. A tela manda `limite_credito` e `prazo_padrao_dias`, um campo por vez.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    app(RegrasDaLoja::class)->definir((int) $this->loja->biz, 'limite_de_credito', true);
    $this->loja->como($this->loja->gerente);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Ficha');
    $this->ficha = fn () => DB::table('contacts')->where('id', $this->cliente)->first(['credit_limit', 'pay_term_number', 'pay_term_type']);
    $this->gravar = fn (array $campo, ?int $id = null) => $this->patchJson('/cliente/'.($id ?? $this->cliente).'/comercial', $campo);
});

it('UC-VLOJ-01 · o limite e o prazo digitados na ficha ficam gravados', function () {
    ($this->gravar)(['limite_credito' => 500])->assertOk()->assertJsonPath('contact.credit_limit', 500);
    ($this->gravar)(['prazo_padrao_dias' => 45])->assertOk()->assertJsonPath('contact.pay_term_number', 45);

    $f = ($this->ficha)();
    // O prazo só vale com o tipo: sem "days", o vencimento da venda ignora o número.
    expect([(float) $f->credit_limit, (int) $f->pay_term_number, $f->pay_term_type])->toBe([500.0, 45, 'days']);

    // Vazio limpa: volta a ser cliente sem limite e sem prazo próprio.
    ($this->gravar)(['limite_credito' => null])->assertOk();
    ($this->gravar)(['prazo_padrao_dias' => ''])->assertOk();
    $f = ($this->ficha)();
    expect([$f->credit_limit, $f->pay_term_number, $f->pay_term_type])->toBe([null, null, null]);
});

it('UC-VLOJ-02 · número em formato brasileiro, nomes antigos e valor inválido', function () {
    foreach (['1.500,50' => 1500.5, '1500,5' => 1500.5, '1500.50' => 1500.5, '1.500' => 1500.0, 'R$ 2.000,00' => 2000.0, '0' => 0.0] as $digitado => $valor) {
        ($this->gravar)(['limite_credito' => (string) $digitado])->assertOk();
        expect((float) ($this->ficha)()->credit_limit)->toBe($valor, "digitado: {$digitado}");
    }

    // Quem já mandava os nomes antigos segue igual.
    ($this->gravar)(['credit_limit' => 800, 'pay_term_number' => 28])->assertOk();
    expect([(float) ($this->ficha)()->credit_limit, (int) ($this->ficha)()->pay_term_number])->toBe([800.0, 28]);

    // Prazo em meses cadastrado na tela antiga: salvar o mesmo número não troca meses por dias.
    DB::table('contacts')->where('id', $this->cliente)->update(['pay_term_number' => 2, 'pay_term_type' => 'months']);
    ($this->gravar)(['prazo_padrao_dias' => 2])->assertOk();
    expect(($this->ficha)()->pay_term_type)->toBe('months');

    // O erro volta com o nome do campo da tela, e nada é gravado.
    ($this->gravar)(['limite_credito' => 'abc'])->assertStatus(422)->assertJsonStructure(['errors' => ['limite_credito']]);
    ($this->gravar)(['limite_credito' => '-10'])->assertStatus(422);
    ($this->gravar)(['limite_credito' => '1,500.50'])->assertStatus(422);
    ($this->gravar)(['prazo_padrao_dias' => 'trinta'])->assertStatus(422)->assertJsonStructure(['errors' => ['prazo_padrao_dias']]);
    expect((float) ($this->ficha)()->credit_limit)->toBe(800.0);
});

it('UC-VLOJ-03 · [T0] a loja vizinha não grava limite na ficha, e quem não edita cliente também não', function () {
    $intrusa = $this->usuarioComPermissoes(['customer.update'], $this->loja->vizinha);
    $daVizinha = $this->loja->cliente('Cliente da Vizinha', ['credit_limit' => 70], (int) $this->loja->vizinha->id);

    $this->loja->como($intrusa);
    ($this->gravar)(['limite_credito' => 9999])->assertNotFound();
    $this->loja->como($this->loja->gerente);
    ($this->gravar)(['limite_credito' => 9999], $daVizinha)->assertNotFound();
    $this->loja->como($this->loja->vendedora);
    ($this->gravar)(['limite_credito' => 9999])->assertForbidden();

    expect(($this->ficha)()->credit_limit)->toBeNull()
        ->and((float) DB::table('contacts')->where('id', $daVizinha)->value('credit_limit'))->toBe(70.0);
});

it('UC-VLOJ-612 · sem a chave, a ficha responde como sempre e não grava limite nem prazo', function () {
    app(RegrasDaLoja::class)->definir((int) $this->loja->biz, 'limite_de_credito', null);
    // [T0] a chave ligada na vizinha não vale aqui.
    app(RegrasDaLoja::class)->definir((int) $this->loja->vizinha->id, 'limite_de_credito', true);
    DB::table('contacts')->where('id', $this->cliente)->update(['credit_limit' => 300, 'pay_term_number' => 2, 'pay_term_type' => 'months']);

    foreach ([['limite_credito' => 500], ['limite_credito' => null], ['limite_credito' => 'abc'], ['prazo_padrao_dias' => 45], ['prazo_padrao_dias' => 'trinta']] as $campo) {
        ($this->gravar)($campo)->assertOk();
    }
    $f = ($this->ficha)();
    expect([(float) $f->credit_limit, (int) $f->pay_term_number, $f->pay_term_type])->toBe([300.0, 2, 'months']);

    // Os nomes antigos seguem gravando e recusando como antes: sem mexer no tipo do prazo nem ler número com vírgula.
    ($this->gravar)(['credit_limit' => 800, 'pay_term_number' => 28])->assertOk();
    ($this->gravar)(['credit_limit' => '1.500,50'])->assertStatus(422)->assertJsonStructure(['errors' => ['credit_limit']]);
    $f = ($this->ficha)();
    expect([(float) $f->credit_limit, (int) $f->pay_term_number, $f->pay_term_type])->toBe([800.0, 28, 'months']);
});
