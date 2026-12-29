<?php

declare(strict_types=1);

// @covers-us US-FISCAL-029 — tela Fiscal/Transporte (lista e rascunho de MDF-e/CT-e, atrás de flag).
// Contrato: resources/js/Pages/Fiscal/Transporte.casos.md — UC-FTX-10..15.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Models\NfeEmissao;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** MySQL-only. Tenant 98 (ADR 0358), 99 como vizinho. Tudo na transação do teste. */
beforeEach(function () {
    if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('nfe_mdfes') || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('MySQL-only: usuário com papel Spatie e tabelas de transporte.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    config(['feature-flags.forced_on' => 'useV2FiscalTransporte']);
});

function ftxComo(array $permissoes, int $biz): void
{
    test()->actingAs(test()->usuarioComPermissoes($permissoes))
        ->withSession(['business.id' => $biz, 'user.business_id' => $biz]);
}

function ftxVersao(): string
{
    $m = public_path('build-inertia/manifest.json');

    return file_exists($m) ? md5_file($m) : '1';
}

/** NF-e autorizada de venda para contato em Curitiba/PR (fora do município da fixture). */
function ftxNota(int $biz): int
{
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente FTX ' . uniqid(), 'city' => 'Curitiba', 'state' => 'PR',
        'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $tx = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'transaction_date' => now(), 'invoice_no' => 'FTX-' . uniqid(), 'contact_id' => $contato,
        'total_before_tax' => 10, 'final_total' => 10, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) NfeEmissao::withoutGlobalScopes()->create([ // teste: grava nos dois tenants
        'business_id' => $biz, 'transaction_id' => $tx, 'modelo' => '55', 'serie' => '1',
        'numero' => random_int(900000, 999999), 'status' => 'autorizada', 'valor_total' => 10, 'tp_emis' => 1, 'emitido_em' => now(),
    ])->id;
}

function ftxMdfe(array $ids): array
{
    return [
        'nfe_ids' => $ids, 'uf_carregamento' => 'SC', 'municipio_carregamento' => 'Termas do Gravatal', 'ufs_percurso' => [],
        'uf_descarregamento' => 'PR', 'placa' => 'ABC1D23', 'tara_kg' => 3100, 'condutor_nome' => 'Condutor 1', 'peso_bruto_kg' => 412.5,
    ];
}

it('UC-FTX-10 · flag desligada responde 404, na tela e no cadastro', function () {
    config(['feature-flags.forced_on' => '']);
    ftxComo(['fiscal.access', 'fiscal.nfe.acoes'], $this->biz);

    $this->get('/fiscal/transporte')->assertNotFound();
    $this->post('/fiscal/transporte/mdfe', ftxMdfe([1]))->assertNotFound();
});

it('UC-FTX-11 · sem fiscal.access não entra; sem fiscal.nfe.acoes não grava', function () {
    ftxComo(['fiscal.nfe.view'], $this->biz);
    $this->get('/fiscal/transporte')->assertForbidden();

    ftxComo(['fiscal.access'], $this->biz);
    $this->post('/fiscal/transporte/mdfe', ftxMdfe([ftxNota($this->biz)]))->assertForbidden();
    expect(DB::table('nfe_mdfes')->where('business_id', $this->biz)->where('placa', 'ABC1D23')->exists())->toBeFalse();
});

it('UC-FTX-12 · a tela lista só a empresa da sessão, com as listas adiadas', function () {
    ftxComo(['fiscal.access'], $this->biz);
    $minha = ftxNota($this->biz);
    $vizinha = ftxNota($this->viz);

    $h = ['X-Inertia' => 'true', 'X-Inertia-Version' => ftxVersao()];
    $p = json_decode($this->withHeaders($h)->get('/fiscal/transporte?business_id=' . $this->viz)->assertOk()->getContent(), true);
    expect($p['component'])->toBe('Fiscal/Transporte')->and($p['props']['podeCriar'])->toBeFalse()
        ->and($p['props'])->not->toHaveKey('semMdfe');

    $h += ['X-Inertia-Partial-Component' => 'Fiscal/Transporte', 'X-Inertia-Partial-Data' => 'mdfes,ctes,semMdfe'];
    $d = json_decode($this->flushHeaders()->withHeaders($h)->get('/fiscal/transporte')->assertOk()->getContent(), true)['props'];
    $ids = array_column($d['semMdfe'], 'id');
    expect($ids)->toContain($minha)->not->toContain($vizinha);
});

it('UC-FTX-13 · POST do MDF-e grava rascunho na empresa da sessão', function () {
    ftxComo(['fiscal.access', 'fiscal.nfe.acoes'], $this->biz);
    $nota = ftxNota($this->biz);

    $this->post('/fiscal/transporte/mdfe', ftxMdfe([$nota]) + ['business_id' => $this->viz])->assertRedirect()->assertSessionHasNoErrors();

    $m = DB::table('nfe_mdfes')->where('business_id', $this->biz)->latest('id')->first();
    expect($m->status)->toBe('rascunho')->and($m->numero)->toBeNull()->and($m->placa)->toBe('ABC1D23');
    expect(DB::table('nfe_mdfe_notas')->where('mdfe_id', $m->id)->pluck('nfe_emissao_id')->all())->toBe([$nota]);
});

it('UC-FTX-14 · nota de outra empresa, placa inválida ou peso com vírgula voltam com erro', function () {
    ftxComo(['fiscal.access', 'fiscal.nfe.acoes'], $this->biz);
    $antes = DB::table('nfe_mdfes')->count();

    $this->post('/fiscal/transporte/mdfe', ftxMdfe([ftxNota($this->viz)]))->assertSessionHasErrors('nfe_ids');
    $nota = ftxNota($this->biz);
    $this->post('/fiscal/transporte/mdfe', ['placa' => 'XX12'] + ftxMdfe([$nota]))->assertSessionHasErrors('placa');
    $this->post('/fiscal/transporte/mdfe', ['peso_bruto_kg' => '412,5'] + ftxMdfe([$nota]))->assertSessionHasErrors('peso_bruto_kg');

    expect(DB::table('nfe_mdfes')->count())->toBe($antes);
});

it('UC-FTX-15 · CT-e grava rascunho; contato de outra empresa é recusado', function () {
    ftxComo(['fiscal.access', 'fiscal.nfe.acoes'], $this->biz);
    $contato = fn (int $biz) => (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Contato FTX ' . uniqid(),
        'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $dados = [
        'tomador' => 'remetente', 'cfop' => '5353', 'municipio_inicio' => 'Guarulhos', 'municipio_fim' => 'Campinas',
        'produto_predominante' => 'material gráfico impresso', 'valor_carga' => '1500.00',
        'remetente_contact_id' => $contato($this->biz),
    ];

    $this->post('/fiscal/transporte/cte', $dados + ['destinatario_contact_id' => $contato($this->viz)])->assertSessionHasErrors('remetente_contact_id');
    $this->post('/fiscal/transporte/cte', $dados + ['destinatario_contact_id' => $contato($this->biz)])->assertSessionHasNoErrors();

    $c = DB::table('nfe_ctes')->where('business_id', $this->biz)->latest('id')->first();
    expect($c->status)->toBe('rascunho')->and($c->valor_carga)->toBe('1500.00');
});
