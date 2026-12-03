<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fiscal\Services\NotasUnifiedService;
use Modules\NfeBrasil\Models\NfeEmissao;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class);

/**
 * UC-FCKP-27 — as ações da linha do Painel fiscal vêm decididas do servidor.
 *
 * ÂNCORA DE CONTRATO: `Cockpit.casos.md` UC-FCKP-26/27, que deriva da regra já decidida na tela
 * NFS-e (UC-FNFSE-16: "link só quando o arquivo existe e a pessoa pode abrir") e do gate das rotas
 * de arquivo da NF-e (`PermissaoNfe::CONSULTA`; a DANFE e o lote recusam nota não autorizada).
 *
 * POR QUE EXISTE: até 2026-12-03 a linha mostrava XML, PDF e ↻ em toda nota, sem ação nenhuma.
 *
 * Roda só na lane `PHP / Pest (NfeBrasil · MySQL)`: em SQLite pula, porque o schema das notas é MySQL.
 * Tenant 98, vizinho 99 (ADR 0358). Marcador: chave com ACOES_TAG e NFS-e com número 97728xx.
 */
const ACOES_BIZ = 98;
const ACOES_VIZINHO = 99;
const ACOES_TAG = 'FCKP27-ACOES';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: NfeBrasil requer schema MySQL (ADR 0101)');
    }
    if (! Schema::hasTable('nfe_emissoes') || ! Schema::hasTable('nfse_emissoes')) {
        $this->markTestSkipped('nfe_emissoes/nfse_emissoes ausentes — rode as migrations do NfeBrasil e da NFSe');
    }
});

afterEach(function () {
    if (! Schema::hasTable('nfe_emissoes') || ! Schema::hasTable('nfse_emissoes')) {
        return;
    }
    // SUPERADMIN: limpeza de teste, só as linhas com o marcador deste arquivo.
    NfeEmissao::withoutGlobalScopes()->where('chave_44', 'like', '%' . ACOES_TAG . '%')->forceDelete();
    DB::table('nfse_emissoes')->where('numero', 'like', '97728%')->delete();
});

/** Semeia 2 NF-e da empresa (autorizada e rejeitada), 1 da vizinha e 2 NFS-e; entra como usuário da 98. */
function acoesSemear(array $permissoes): array
{
    $base = ['modelo' => '55', 'serie' => '1', 'valor_total' => 10.00, 'emitido_em' => now()];
    $ids = [];
    foreach ([
        ['n' => 7721, 'biz' => ACOES_BIZ, 'status' => 'autorizada', 'cstat' => 100],
        ['n' => 7722, 'biz' => ACOES_BIZ, 'status' => 'rejeitada', 'cstat' => 539],
        ['n' => 7723, 'biz' => ACOES_VIZINHO, 'status' => 'autorizada', 'cstat' => 100],
    ] as $nota) {
        // SUPERADMIN: semear em duas empresas exige escrever fora do escopo da sessão.
        $ids[$nota['n']] = NfeEmissao::withoutGlobalScopes()->create($base + [
            'business_id' => $nota['biz'],
            'numero'      => $nota['n'],
            'status'      => $nota['status'],
            'cstat'       => $nota['cstat'],
            'chave_44'    => str_pad($nota['n'] . ACOES_TAG, 44, '0', STR_PAD_RIGHT),
        ])->id;
    }

    $agora = now()->format('Y-m-d H:i:s');
    foreach ([
        ['numero' => '9772801', 'xml_retorno' => '<NFSe><infNFSe><nNFSe>9772801</nNFSe></infNFSe></NFSe>', 'pdf_url' => 'https://provedor.exemplo/9772801.pdf'],
        ['numero' => '9772802', 'xml_retorno' => '{"erro":"sem nota no retorno"}', 'pdf_url' => null],
    ] as $nfse) {
        DB::table('nfse_emissoes')->insert($nfse + [
            'business_id' => ACOES_BIZ, 'competencia' => now()->format('Y-m-01'),
            'tomador_nome' => 'Tomador ' . $nfse['numero'], 'descricao' => 'Serviço de teste',
            'valor_servicos' => 10.00, 'idempotency_key' => 'fckp27-' . $nfse['numero'],
            'status' => 'emitida', 'created_at' => $agora, 'updated_at' => $agora,
        ]);
        $ids[$nfse['numero']] = (int) DB::table('nfse_emissoes')->where('numero', $nfse['numero'])->value('id');
    }

    $user = \App\User::factory()->create(['business_id' => ACOES_BIZ]);
    foreach ($permissoes as $p) {
        $user->givePermissionTo(Permission::findOrCreate($p, 'web'));
    }
    test()->actingAs($user);
    session(['business.id' => ACOES_BIZ, 'user.business_id' => ACOES_BIZ]);

    return $ids;
}

/** Linhas da lista do Painel indexadas pelo número. */
function acoesLinhas(): array
{
    return collect((new NotasUnifiedService())->listar())->keyBy(fn ($n) => (string) $n['num'])->all();
}

it('UC-FCKP-27 · NF-e: XML e DANFE só na nota autorizada da empresa, para quem vê nota fiscal', function () {
    $ids = acoesSemear(['nfebrasil.consult.view', 'nfse.view']);
    $l = acoesLinhas();

    expect($l['7721']['xmlLote'])->toBeTrue();
    expect($l['7721']['pdfUrl'])->toBe('/nfe-brasil/emissoes/' . $ids[7721] . '/danfe-pdf');
    // A rejeitada não tem arquivo: as duas rotas a recusariam, então não há botão.
    expect($l['7722']['xmlLote'])->toBeFalse();
    expect($l['7722']['pdfUrl'])->toBeNull();
    // A nota da vizinha nem entra na lista.
    expect($l)->not->toHaveKey('7723');
});

it('UC-FCKP-27 · NFS-e: XML só quando é o XML da nota; PDF só quando o provedor o devolveu', function () {
    $ids = acoesSemear(['nfebrasil.consult.view', 'nfse.view']);
    $l = acoesLinhas();

    expect($l['9772801']['xmlUrl'])->toBe(route('nfse.xml', $ids['9772801']));
    expect($l['9772801']['pdfUrl'])->toBe(route('nfse.pdf', $ids['9772801']));
    expect($l['9772801']['xmlLote'])->toBeFalse();
    expect($l['9772802']['xmlUrl'])->toBeNull();   // corpo JSON da resposta não é o XML da nota
    expect($l['9772802']['pdfUrl'])->toBeNull();
});

it('UC-FCKP-27 · sem permissão de ver a nota, nenhuma linha oferece arquivo', function () {
    acoesSemear([]);
    $l = acoesLinhas();

    // Âncora positiva: as linhas da empresa estão na lista (o "nada" abaixo não vem de lista vazia).
    expect($l)->toHaveKeys(['7721', '9772801']);
    expect($l['7721']['xmlLote'])->toBeFalse();
    expect($l['7721']['pdfUrl'])->toBeNull();
    expect($l['9772801']['xmlUrl'])->toBeNull();
    expect($l['9772801']['pdfUrl'])->toBeNull();
});

it('UC-FCKP-27 · a DANFE oferecida abre para a nota da empresa e recusa a da vizinha', function () {
    $ids = acoesSemear(['nfebrasil.consult.view', 'nfse.view']);

    // Vizinha: a rota acha só pela empresa da sessão → 404, antes de qualquer geração de PDF.
    $this->get('/nfe-brasil/emissoes/' . $ids[7723] . '/danfe-pdf')->assertStatus(404);
    // Rejeitada da própria empresa: recusada (é por isso que a linha não mostra o botão).
    $this->get('/nfe-brasil/emissoes/' . $ids[7722] . '/danfe-pdf')->assertStatus(422);
});
