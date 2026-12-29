<?php

declare(strict_types=1);

// @covers-us US-FISCAL-029 — MDF-e e CT-e em rascunho (fatia 1, ADR 0444). Nada transmite.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeMdfe;
use Modules\NfeBrasil\Services\Transporte\TransporteRascunhoService;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tenant 98 (ADR 0358), 99 como vizinho. Tudo dentro da transação do teste.
 * A location da fixture fica em Termas do Gravatal/SC.
 */
beforeEach(function () {
    if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('nfe_mdfes') || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('precisa do schema MySQL do NfeBrasil com as tabelas de transporte');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    $this->svc = new TransporteRascunhoService();
});

function txContato(int $biz, string $cidade, string $uf): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente TX ' . uniqid(),
        'city' => $cidade, 'state' => $uf, 'created_by' => EstoqueFixture::userId($biz),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** NF-e 55 autorizada de uma venda para um contato na cidade/UF dada. */
function txNota(int $biz, string $cidade, string $uf, string $status = 'autorizada', ?\DateTimeInterface $quando = null): int
{
    $tx = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell',
        'status' => 'final', 'payment_status' => 'due', 'transaction_date' => now(), 'invoice_no' => 'TX-' . uniqid(),
        'contact_id' => txContato($biz, $cidade, $uf), 'total_before_tax' => 10, 'final_total' => 10,
        'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) NfeEmissao::withoutGlobalScopes()->create([ // teste: grava nos dois tenants
        'business_id' => $biz, 'transaction_id' => $tx, 'modelo' => '55', 'serie' => '1',
        'numero' => random_int(900000, 999999), 'status' => $status, 'valor_total' => 10, 'tp_emis' => 1,
        'emitido_em' => $quando ?? now(),
    ])->id;
}

function txDadosMdfe(): array
{
    return [
        'uf_carregamento' => 'sc', 'municipio_carregamento' => 'Termas do Gravatal', 'ufs_percurso' => [],
        'uf_descarregamento' => 'pr', 'placa' => 'abc-1d23', 'tara_kg' => 3100,
        'condutor_nome' => 'Condutor 1', 'peso_bruto_kg' => 412.5,
    ];
}

it('UC-FTX-01 · só entram NF-e autorizadas, da empresa, fora do município, na janela e sem MDF-e aberto', function () {
    $fora = txNota($this->biz, 'Curitiba', 'PR');
    $mesmaCidade = txNota($this->biz, 'termas do gravatal', 'SC');
    $rejeitada = txNota($this->biz, 'Curitiba', 'PR', 'rejeitada');
    $velha = txNota($this->biz, 'Curitiba', 'PR', 'autorizada', now()->subDays(45));
    $vizinha = txNota($this->viz, 'Curitiba', 'PR');

    $ids = $this->svc->notasSemMdfe($this->biz)->pluck('id')->all();

    expect($ids)->toContain($fora)
        ->not->toContain($mesmaCidade)
        ->not->toContain($rejeitada)
        ->not->toContain($velha)
        ->not->toContain($vizinha);
});

it('UC-FTX-02 · o MDF-e nasce em rascunho, sem número, e prende as notas', function () {
    $nota = txNota($this->biz, 'Curitiba', 'PR');

    $mdfe = $this->svc->criarMdfe($this->biz, txDadosMdfe(), [$nota]);

    expect($mdfe->status)->toBe('rascunho')
        ->and($mdfe->numero)->toBeNull()
        ->and($mdfe->business_id)->toBe($this->biz)
        ->and($mdfe->placa)->toBe('ABC1D23')
        ->and($mdfe->uf_descarregamento)->toBe('PR');
    expect(DB::table('nfe_mdfe_notas')->where('mdfe_id', $mdfe->id)->pluck('nfe_emissao_id')->all())->toBe([$nota]);
    expect($this->svc->notasSemMdfe($this->biz)->pluck('id')->all())->not->toContain($nota);

    // Cancelado solta a nota para outro MDF-e.
    NfeMdfe::withoutGlobalScopes()->whereKey($mdfe->id)->update(['status' => 'cancelado']); // teste: sem sessão
    expect($this->svc->notasSemMdfe($this->biz)->pluck('id')->all())->toContain($nota);
});

it('UC-FTX-03 · nota de outra empresa, ou já presa, não entra no MDF-e', function () {
    $vizinha = txNota($this->viz, 'Curitiba', 'PR');
    expect(fn () => $this->svc->criarMdfe($this->biz, txDadosMdfe(), [$vizinha]))->toThrow(ValidationException::class);
    expect(fn () => $this->svc->criarMdfe($this->biz, txDadosMdfe(), []))->toThrow(ValidationException::class);

    $nota = txNota($this->biz, 'Curitiba', 'PR');
    $this->svc->criarMdfe($this->biz, txDadosMdfe(), [$nota]);
    expect(fn () => $this->svc->criarMdfe($this->biz, txDadosMdfe(), [$nota]))->toThrow(ValidationException::class);
    expect(DB::table('nfe_mdfes')->where('business_id', $this->viz)->where('placa', 'ABC1D23')->exists())->toBeFalse();
});

it('UC-FTX-04 · CT-e em rascunho só com remetente e destinatário da empresa', function () {
    $dados = [
        'tomador' => 'remetente', 'cfop' => '5353', 'municipio_inicio' => 'Guarulhos', 'municipio_fim' => 'Campinas',
        'produto_predominante' => 'material gráfico impresso', 'valor_carga' => '1500.00',
    ];
    $rem = txContato($this->biz, 'Guarulhos', 'SP');
    $dest = txContato($this->biz, 'Campinas', 'SP');

    $cte = $this->svc->criarCte($this->biz, $dados + ['remetente_contact_id' => $rem, 'destinatario_contact_id' => $dest]);
    expect($cte->status)->toBe('rascunho')->and($cte->numero)->toBeNull()->and((string) $cte->valor_carga)->toBe('1500.00');

    $deFora = txContato($this->viz, 'Campinas', 'SP');
    expect(fn () => $this->svc->criarCte($this->biz, $dados + ['remetente_contact_id' => $rem, 'destinatario_contact_id' => $deFora]))
        ->toThrow(ValidationException::class);
});

it('cidade vazia não é "mesmo município": a nota aparece e quem monta a carga decide', function () {
    expect($this->svc->foraDoMunicipio('Gravatal', 'SC', null, null))->toBeTrue()
        ->and($this->svc->foraDoMunicipio('São José', 'SC', 'Sao Jose', 'sc'))->toBeFalse()
        ->and($this->svc->foraDoMunicipio('São José', 'SC', 'São José', 'PR'))->toBeTrue();
});
