<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fiscal\Services\NotasUnifiedService;
use Modules\NfeBrasil\Models\NfeEmissao;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class);

/**
 * UC-FCKP-26 — XML, PDF e ↻ da linha em "Notas fiscais" (/fiscal) só aparecem quando a
 * nota tem o arquivo e a pessoa passa no gate da rota que a ação chama.
 *
 * ÂNCORA DE CONTRATO: resources/js/Pages/Fiscal/Cockpit.casos.md · UC-FCKP-26.
 * Antes de 2026-12-02 os três botões apareciam em toda linha com onClick vazio: clicar não
 * fazia nada. As rotas que as ações chamam são as do NfeBrasil (lote/xml, danfe-pdf), do
 * Fiscal (acoes/nfe/{id}/retransmitir) e da NFSe (/nfse/{id}/xml e /pdf).
 *
 * Tenant fictício 98 × vizinho 99 (ADR 0358). Números 9_772_xxx reservados para este arquivo.
 */
const ACOES_LINHA_TAG = 'UCFCKP26';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: NfeBrasil requer schema MySQL (ADR 0101)');
    }
    if (! Schema::hasTable('nfe_emissoes') || ! Schema::hasTable('nfse_emissoes')) {
        $this->markTestSkipped('nfe_emissoes/nfse_emissoes ausentes — rode as migrations do NfeBrasil e da NFSe');
    }
});

afterEach(function () {
    if (! Schema::hasTable('nfe_emissoes')) {
        return;
    }
    NfeEmissao::withoutGlobalScopes()->where('chave_44', 'like', '%' . ACOES_LINHA_TAG . '%')->forceDelete();
    if (Schema::hasTable('nfse_emissoes')) {
        DB::table('nfse_emissoes')->where('numero', 'like', '9772%')->delete();
    }
});

function acoesLinhaNfe(int $biz, int $numero, string $status, int $cstat, ?string $xmlPath): int
{
    return (int) NfeEmissao::withoutGlobalScopes()->create([
        'business_id' => $biz,
        'modelo'      => '55',
        'serie'       => '1',
        'numero'      => $numero,
        'status'      => $status,
        'cstat'       => $cstat,
        'valor_total' => 100.00,
        'emitido_em'  => now(),
        'xml_path'    => $xmlPath,
        'chave_44'    => str_pad($numero . ACOES_LINHA_TAG, 44, '0', STR_PAD_RIGHT),
    ])->id;
}

function acoesLinhaNfse(int $biz, string $numero, array $extra): int
{
    DB::table('nfse_emissoes')->insert($extra + [
        'business_id' => $biz, 'competencia' => now()->format('Y-m') . '-01', 'numero' => $numero,
        'tomador_nome' => 'Tomador ' . $numero, 'descricao' => 'Serviço de teste', 'valor_servicos' => 100.00,
        'idempotency_key' => 'uc-fckp26-' . $numero, 'status' => 'emitida',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('nfse_emissoes')->where('numero', $numero)->value('id');
}

/** @param list<string> $permissoes */
function acoesLinhaLogar(array $permissoes): void
{
    $user = \App\User::factory()->create(['business_id' => 98]);
    foreach ($permissoes as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }
    test()->actingAs($user);
    session(['business.id' => 98, 'user.business_id' => 98]);
}

/** @return array<string, array<string, mixed>> linhas por id ('nfe-N' / 'nfse-N') */
function acoesLinhaPorId(): array
{
    return collect((new NotasUnifiedService())->listar())->keyBy('id')->all();
}

it('UC-FCKP-26 · NF-e autorizada com XML oferece XML e DANFE nas rotas do NfeBrasil; sem XML, nenhum dos dois', function () {
    acoesLinhaLogar(['fiscal.nfe.view']);
    $comXml = acoesLinhaNfe(98, 9772001, 'autorizada', 100, 'nfe/9772001.xml');
    $semXml = acoesLinhaNfe(98, 9772002, 'autorizada', 100, null);

    $linhas = acoesLinhaPorId();

    expect($linhas['nfe-' . $comXml]['acoes']['xmlLoteId'])->toBe($comXml);
    expect($linhas['nfe-' . $comXml]['acoes']['pdfUrl'])->toBe(route('nfe-brasil.emissoes.danfe-pdf', $comXml));
    expect($linhas['nfe-' . $semXml]['acoes']['xmlLoteId'])->toBeNull();
    expect($linhas['nfe-' . $semXml]['acoes']['pdfUrl'])->toBeNull();
});

it('UC-FCKP-26 · sem permissão de consulta a linha não oferece XML nem DANFE', function () {
    acoesLinhaLogar([]);
    $id = acoesLinhaNfe(98, 9772003, 'autorizada', 100, 'nfe/9772003.xml');

    $acoes = acoesLinhaPorId()['nfe-' . $id]['acoes'];

    expect($acoes['xmlLoteId'])->toBeNull();
    expect($acoes['pdfUrl'])->toBeNull();
});

it('UC-FCKP-26 · ↻ só em rejeitada/denegada/erro_envio, nunca no cStat 204, e só com fiscal.nfe.acoes', function () {
    acoesLinhaLogar(['fiscal.nfe.acoes']);
    $rejeitada = acoesLinhaNfe(98, 9772004, 'rejeitada', 539, null);
    $duplicidade = acoesLinhaNfe(98, 9772005, 'rejeitada', 204, null);
    $autorizada = acoesLinhaNfe(98, 9772006, 'autorizada', 100, null);

    $linhas = acoesLinhaPorId();

    expect($linhas['nfe-' . $rejeitada]['acoes']['retransmitirUrl'])->toBe(route('fiscal.acoes.nfe.retransmitir', $rejeitada));
    expect($linhas['nfe-' . $duplicidade]['acoes']['retransmitirUrl'])->toBeNull(); // a chave já está na SEFAZ
    expect($linhas['nfe-' . $autorizada]['acoes']['retransmitirUrl'])->toBeNull();
});

it('UC-FCKP-26 · sem fiscal.nfe.acoes a nota rejeitada não oferece ↻', function () {
    acoesLinhaLogar(['fiscal.nfe.view']);
    $id = acoesLinhaNfe(98, 9772007, 'rejeitada', 539, null);

    expect(acoesLinhaPorId()['nfe-' . $id]['acoes']['retransmitirUrl'])->toBeNull();
});

it('UC-FCKP-26 · NFS-e oferece /nfse/{id}/xml e /pdf só quando a nota tem o XML e o PDF', function () {
    acoesLinhaLogar(['nfse.view']);
    $completa = acoesLinhaNfse(98, '9772101', ['xml_retorno' => '<NFSe><x/></NFSe>', 'pdf_url' => 'https://provedor.exemplo/9772101.pdf']);
    $semNada = acoesLinhaNfse(98, '9772102', ['xml_retorno' => '{"erro":"sem nota no retorno"}']);

    $linhas = acoesLinhaPorId();

    expect($linhas['nfse-' . $completa]['acoes']['xmlUrl'])->toBe(route('nfse.xml', $completa));
    expect($linhas['nfse-' . $completa]['acoes']['pdfUrl'])->toBe(route('nfse.pdf', $completa));
    expect($linhas['nfse-' . $semNada]['acoes']['xmlUrl'])->toBeNull();
    expect($linhas['nfse-' . $semNada]['acoes']['pdfUrl'])->toBeNull();
});

it('UC-FCKP-26 · a nota da empresa vizinha não aparece, logo não ganha ação nenhuma', function () {
    acoesLinhaLogar(['fiscal.nfe.view', 'nfse.view']);
    $vizinha = acoesLinhaNfe(99, 9772008, 'autorizada', 100, 'nfe/9772008.xml');
    $vizinhaNfse = acoesLinhaNfse(99, '9772103', ['xml_retorno' => '<NFSe/>']);

    $linhas = acoesLinhaPorId();

    expect($linhas)->not->toHaveKey('nfe-' . $vizinha);
    expect($linhas)->not->toHaveKey('nfse-' . $vizinhaNfse);
});
