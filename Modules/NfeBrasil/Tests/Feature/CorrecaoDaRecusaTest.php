<?php

declare(strict_types=1);

// @covers-us US-NFE-002 — corrigir o cliente pelo cadastro da SEFAZ e reenviar a nota recusada.
// Contrato: resources/js/Pages/Fiscal/Nfe.casos.md — UC-FNFE-124 e 125

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\SefazConsultaCadastroService;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: vendas e contatos vêm do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $user = EstoqueFixture::userId($this->biz);
    $this->cliente = DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente de Teste', 'tax_number' => '11222333000181', // pii-allowlist (documento fictício)
        'address_line_1' => 'Rua A', 'neighborhood' => 'Centro', 'city' => 'Tubarao', 'state' => 'SC', 'mobile' => '0', 'ind_ie_dest' => '9', 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
    $venda = DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => DB::table('business_locations')->where('business_id', $this->biz)->value('id'), 'contact_id' => $this->cliente,
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'transaction_date' => now(), 'final_total' => 10, 'created_by' => $user, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->nota = NfeEmissao::create(['business_id' => $this->biz, 'transaction_id' => $venda, 'modelo' => '55', 'serie' => '77', 'numero' => 5, 'status' => 'rejeitada', 'cstat' => '232', 'valor_total' => 10]);

    // A SEFAZ responde o que o teste mandar; o reenvio é contado, sem sair da máquina.
    $this->resposta = ['ie' => '251.040.852', 'situacao' => '0'];
    $cadastro = Mockery::mock(SefazConsultaCadastroService::class);
    $cadastro->shouldReceive('consultar')->andReturnUsing(fn () => $this->resposta);
    app()->instance(SefazConsultaCadastroService::class, $cadastro);
    $this->reenvios = 0;
    $nfe = Mockery::mock(app(NfeService::class))->makePartial();
    $nfe->shouldReceive('retransmitir')->andReturnUsing(function (int $biz, int $id) {
        $this->reenvios++;

        return new NfeEmissao(['status' => 'autorizada', 'numero' => 6, 'cstat' => '100', 'motivo' => 'Autorizado']);
    });
    app()->instance(NfeService::class, $nfe);
    FuncoesDoFiscal::definir($this->biz, ['corrigir_recusa']);
    $this->entrar = fn (array $p) => $this->actingAs($this->usuarioComPermissoes($p))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $this->url = "/fiscal/acoes/nfe/{$this->nota->id}/correcao";
});

it('UC-FNFE-124 · mostra o que muda no cliente pela SEFAZ e só corrige e reenvia com o sim', function () {
    ($this->entrar)(['fiscal.access', 'fiscal.nfe.acoes', 'customer.update']);

    $this->getJson($this->url)->assertOk()->assertJson(['cliente' => 'Cliente de Teste', 'ie' => '251040852', 'mudancas' => [
        ['campo' => 'Inscrição estadual', 'de' => '', 'para' => '251040852'],
        ['campo' => 'Situação no ICMS', 'de' => 'Não contribuinte', 'para' => 'Contribuinte do ICMS'],
    ]]);
    expect(DB::table('contacts')->where('id', $this->cliente)->value('ind_ie_dest'))->toEqual(9)->and($this->reenvios)->toBe(0);

    // Quem aprovou outra inscrição não corrige com esta.
    $this->postJson($this->url, ['ie' => '999'])->assertStatus(422);
    expect($this->reenvios)->toBe(0);

    $this->postJson($this->url, ['ie' => '251040852'])->assertOk()->assertJson(['ok' => true, 'numero' => 6]);
    expect((array) DB::table('contacts')->where('id', $this->cliente)->first(['inscricao_estadual', 'ind_ie_dest']))->toEqual(['inscricao_estadual' => '251040852', 'ind_ie_dest' => 1])
        ->and($this->reenvios)->toBe(1);
});

it('UC-FNFE-125 · não corrige inscrição baixada, outra recusa, outra empresa, sem permissão nem com a função desligada', function () {
    ($this->entrar)(['fiscal.access', 'fiscal.nfe.acoes', 'customer.update']);

    $this->resposta = ['ie' => '251040852', 'situacao' => '5'];
    $this->getJson($this->url)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'não está habilitada'));
    $this->resposta = null;
    $this->getJson($this->url)->assertStatus(422);
    $this->resposta = ['ie' => '251040852', 'situacao' => '0'];

    $this->nota->update(['cstat' => '778']);
    $this->getJson($this->url)->assertStatus(422);
    $this->nota->update(['cstat' => '232']);

    DB::table('nfe_emissoes')->where('id', $this->nota->id)->update(['business_id' => $this->seededSupportClientTenant()->id]);
    $this->postJson($this->url, ['ie' => '251040852'])->assertStatus(422);
    DB::table('nfe_emissoes')->where('id', $this->nota->id)->update(['business_id' => $this->biz]);

    ($this->entrar)(['fiscal.access', 'fiscal.nfe.acoes']);
    $this->postJson($this->url, ['ie' => '251040852'])->assertForbidden(); // sem poder alterar o cliente

    ($this->entrar)(['fiscal.access', 'fiscal.nfe.acoes', 'customer.update']);
    FuncoesDoFiscal::definir($this->biz, []);
    $this->postJson($this->url, ['ie' => '251040852'])->assertNotFound();

    expect($this->reenvios)->toBe(0)->and(DB::table('contacts')->where('id', $this->cliente)->value('ind_ie_dest'))->toEqual(9);
});

it('UC-FNFE-153 · corrigido o cliente, a nota que ainda não pode sair diz o motivo e o botão que resolve', function () {
    ($this->entrar)(['fiscal.access', 'fiscal.nfe.acoes', 'customer.update']);
    app()->forgetInstance(NfeService::class);
    $nfe = Mockery::mock(app(NfeService::class))->makePartial();
    $nfe->shouldReceive('retransmitir')->andThrow(new RuntimeException("Business {$this->biz} não tem certificado A1 ativo. Envie o certificado em /nfe-brasil/configuracao/certificado."));
    app()->instance(NfeService::class, $nfe);

    $r = $this->postJson($this->url, ['ie' => '251040852'])->assertStatus(422)->json();
    expect($r['message'])->toBe('Cliente corrigido. A empresa está sem certificado digital válido no sistema. Envie o certificado A1 e emita de novo.')
        ->and($r['acao']['label'])->toBe('Enviar o certificado');
    expect(DB::table('contacts')->where('id', $this->cliente)->value('ie'))->toBe('251040852');
});
