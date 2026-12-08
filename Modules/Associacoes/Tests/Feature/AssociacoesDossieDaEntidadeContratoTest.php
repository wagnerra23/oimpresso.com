<?php

declare(strict_types=1);
// @covers-us US-ASSOC-031
// @covers-us US-ASSOC-015
// @covers-us US-ASSOC-016
// Cobre UC-ENTDOS-00..07 (Modules/Associacoes/Resources/js/Pages/Associacoes/EntidadeDossie.casos.md).

use App\Utils\ModuleUtil;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\DossieDaEntidade;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Dossiê da entidade (US-ASSOC-031 · protótipo PlatEntidadeDossie). A 98 faz o papel da plataforma
 * (guarda o mapeamento), a 99 o de outra empresa. Nunca a business 1. Dados fictícios.
 *
 * Os casos do serviço puro (UC-ENTDOS-02..06) rodam em qualquer banco; os de rota (00, 01, 07)
 * exigem MySQL com as migrations do Modules/Associacoes (LC-13).
 */
function entdosHoje(): CarbonImmutable
{
    return CarbonImmutable::create(2026, 12, 2);
}

/** @param array<string, mixed> $campos */
function entdosMontar(array $campos = [], ?array $leis = null): array
{
    return DossieDaEntidade::montar($campos + [
        'id' => 1, 'nome' => 'Associação Fixture do Vale', 'sigla' => 'AFIXV', 'uf' => 'MG', 'cidade' => 'Cidade Fixture',
        'cnpj' => '11.222.333/0001-81', 'abertura' => '2024-01-04', 'status' => 'Ativa', 'publico' => null, 'interno' => null, // pii-allowlist (CNPJ sintético)
    ], $leis ?? ['federal' => [], 'estadual' => [], 'municipal' => []], null, entdosHoje());
}

function entdosBloco(array $d, string $chave): array
{
    return collect($d['blocos'])->firstWhere('chave', $chave);
}

function entdosPreparar($t): void
{
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_mapa')) {
        $t->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $t->b98 = (int) $t->seededTenant()->id;
    $t->b99 = (int) $t->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE);
    app()->instance(ModuleUtil::class, $fake);
    // Superadmin = quem está em administrator_usernames (Gate::before), cadastrado na plataforma.
    $t->superadmin = $t->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $t->seededTenant());
    config(['constants.administrator_usernames' => $t->superadmin->username]);
    $t->editor = $t->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $t->seededTenant());
}

function entdosLinha(int $biz, array $campos = []): int
{
    // SUPERADMIN: fixture direto no mapeamento da empresa do teste.
    return (int) DB::table('assoc_mapa')->insertGetId($campos + [
        'business_id' => $biz, 'chave' => 'fixture-'.uniqid(), 'nome' => 'Entidade Fixture '.uniqid(), 'sigla' => 'EFX',
        'uf' => 'MG', 'cidade' => 'Cidade Fixture', 'cnpj' => '11.222.333/0001-81', 'abertura' => '2024-01-04', 'status' => 'Ativa', // pii-allowlist (CNPJ sintético)
        'publico' => json_encode(['homens' => true]), 'interno' => json_encode(['lider' => 'Presidente Fixture', 'documentos' => ['estatuto', 'ata_diretoria']]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function entdosComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user' => ['business_id' => (int) $user->business_id, 'id' => $user->id]]);
}

function entdosProps($t, string $url): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'])->get($url);
    $r->assertOk();
    expect($r->json('component'))->toBe('Associacoes/EntidadeDossie');

    return (array) $r->json('props');
}

// ── rota ──────────────────────────────────────────────────────────────────

it('UC-ENTDOS-00 · só o superadmin abre o dossiê da entidade; os 6 blocos vêm na ordem do protótipo', function () {
    entdosPreparar($this);
    $id = entdosLinha($this->b98);

    entdosComo($this, $this->editor);
    $this->get("/associacoes/mapa/{$id}/dossie")->assertForbidden();
    $this->get("/associacoes/mapa/{$id}/dossie.pdf")->assertForbidden();

    entdosComo($this, $this->superadmin);
    $props = entdosProps($this, "/associacoes/mapa/{$id}/dossie");
    expect(collect($props['dossie']['blocos'])->pluck('chave')->all())->toBe(['prontidao', 'documentos', 'oportunidades', 'pesquisa', 'contatos', 'leis'])
        ->and($props['urls']['pdf'])->toBe("/associacoes/mapa/{$id}/dossie.pdf")
        ->and(route('associacoes.mapa.dossie', ['id' => $id], false))->toBe("/associacoes/mapa/{$id}/dossie");
    foreach ($props['dossie']['blocos'] as $b) {
        expect($b['origem'])->toStartWith('origem: ');
    }
});

it('UC-ENTDOS-01 · entidade do mapeamento de outra empresa responde 404 [T0]', function () {
    entdosPreparar($this);
    $da99 = entdosLinha($this->b99);
    entdosComo($this, $this->superadmin);
    $this->get("/associacoes/mapa/{$da99}/dossie")->assertNotFound();
    $this->get("/associacoes/mapa/{$da99}/dossie.pdf")->assertNotFound();
});

it('UC-ENTDOS-07 · o PDF sai em A4 com os mesmos blocos', function () {
    entdosPreparar($this);
    $id = entdosLinha($this->b98);
    entdosComo($this, $this->superadmin);
    $r = $this->get("/associacoes/mapa/{$id}/dossie.pdf");
    $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $r->getContent(), 0, 4))->toBe('%PDF');
    $fonte = (string) file_get_contents(base_path('Modules/Associacoes/Resources/views/pdf/dossie-entidade.blade.php'));
    expect($fonte)->toContain("\$d['blocos']");
});

// ── serviço puro ──────────────────────────────────────────────────────────

it('UC-ENTDOS-02 · prontidão: prazos do MROSC (1 Municípios, 2 DF, 3 Estados e União) e o que já pode pedir', function () {
    $d = entdosMontar(['interno' => json_encode(['documentos' => ['estatuto', 'ata_diretoria']])]);
    expect($d['mrosc'])->toBe([
        ['esfera' => 'Municípios', 'anos' => 1, 'a_partir_de' => '2025-01-04', 'pode' => true],
        ['esfera' => 'Distrito Federal', 'anos' => 2, 'a_partir_de' => '2026-01-04', 'pode' => true],
        ['esfera' => 'Estados e União', 'anos' => 3, 'a_partir_de' => '2027-01-04', 'pode' => false],
    ]);
    $p = collect(entdosBloco($d, 'prontidao')['linhas'])->keyBy('chave');
    expect($p['conselhos']['selo'])->toBe('pronta')
        ->and($p['acordo-cooperacao']['selo'])->toBe('pronta')
        ->and($p['fomento-municipal']['selo'])->toStartWith('falta ')
        ->and(entdosBloco($d, 'prontidao')['meta'])->toBe('2 de '.$p->count().' oportunidades prontas')
        ->and(entdosBloco($d, 'prontidao')['nota'])->toContain('Estados e União a partir de 04/01/2027');

    // Com todos os documentos, só o tempo segura a emenda estadual.
    $todos = ['estatuto', 'ata_diretoria', 'relacao_dirigentes', 'comprovante_endereco', 'certidao', 'conta_bancaria', 'relatorio_anual'];
    $p = collect(entdosBloco(entdosMontar(['interno' => ['documentos' => $todos]]), 'prontidao')['linhas'])->keyBy('chave');
    expect($p['emenda-deputado-estadual']['selo'])->toBe('a partir de 04/01/2027')
        ->and($p['fomento-municipal']['selo'])->toBe('pronta');

    // No DF o prazo de 1 ano vira 2; abertura só com mês conta do mês seguinte; sem abertura, nada é liberado.
    $df = collect(entdosBloco(entdosMontar(['uf' => 'DF', 'abertura' => '2025-06-10', 'interno' => ['documentos' => $todos]]), 'prontidao')['linhas'])->keyBy('chave');
    expect($df['fomento-municipal']['selo'])->toBe('a partir de 10/06/2027');
    expect(entdosMontar(['abertura' => '2024-01'])['mrosc'][0]['a_partir_de'])->toBe('2025-02-01');
    $sem = entdosMontar(['abertura' => null, 'interno' => ['documentos' => $todos]]);
    expect(collect($sem['mrosc'])->pluck('pode')->unique()->all())->toBe([false])
        ->and(collect(entdosBloco($sem, 'prontidao')['linhas'])->keyBy('chave')['fomento-municipal']['selo'])->toBe('sem data do CNPJ');
});

it('UC-ENTDOS-03 · JSON faltando ou quebrado não derruba o dossiê: blocos vazios com o próximo passo', function () {
    foreach ([['publico' => null, 'interno' => null], ['publico' => '{quebrado', 'interno' => 'não é json'], ['publico' => '[]', 'interno' => '{}']] as $campos) {
        $d = entdosMontar($campos);
        expect($d['blocos'])->toHaveCount(6)
            ->and(entdosBloco($d, 'oportunidades')['linhas'])->toBe([])
            ->and(entdosBloco($d, 'pesquisa')['linhas'])->toBe([])
            ->and(entdosBloco($d, 'pesquisa')['vazio'])->toContain('Pesquisa de nível')
            ->and(entdosBloco($d, 'contatos')['meta'])->toBe('nenhum contato')
            ->and(collect($d['etiquetas'])->pluck('texto')->all())->toContain('Não é cliente');
    }
    expect(entdosMontar(['nome' => '', 'sigla' => null, 'cnpj' => null])['entidade']['titulo'])->toBe('Entidade sem nome');
});

it('UC-ENTDOS-04 · oportunidades mapeadas: a contagem é a dos itens anotados', function () {
    $d = entdosMontar(['interno' => ['oportunidades' => [
        ['titulo' => 'Emenda estadual (deputado da região)', 'detalhe' => 'Possível a partir de 01/2027', 'situacao' => 'mapeada'],
        ['titulo' => 'Grupo de homens (parceria)', 'situacao' => 'em conversa'],
        'Fundo municipal de saúde',
        ['titulo' => ''],
    ]]]);
    $b = entdosBloco($d, 'oportunidades');
    expect($b['linhas'])->toHaveCount(3)->and($b['meta'])->toBe('3 anotadas por você')
        ->and($b['linhas'][1]['variante'])->toBe('success');
});

it('UC-ENTDOS-05 · pesquisa de nível: lê a pesquisa salva mais recente de interno.pesquisa', function () {
    $d = entdosMontar(['interno' => ['pesquisa' => [
        ['data' => '2026-11-01', 'nivel' => 0, 'itens' => ['estatuto' => true]],
        // Chaves estáveis da PesquisaDeNivel (ADR 0477 D3: `ata`, `cnpj_ativo`…) ou o rótulo do item.
        ['data' => '2026-12-02', 'nivel' => 1, 'itens' => ['estatuto' => true, 'ata' => true, 'cnpj_ativo' => true, 'Experiência comprovada' => true, 'conta_bancaria' => true, 'cnes' => false], 'utilidade_publica' => 'nao'],
    ]]]);
    $b = entdosBloco($d, 'pesquisa');
    expect($b['meta'])->toBe('02/12/2026 · nível 1')
        ->and($b['linhas'][0])->toMatchArray(['titulo' => 'Nível 1 · apoio (MROSC)', 'sub' => '5 de 9 itens', 'selo' => 'em andamento'])
        ->and($b['linhas'][1]['selo'])->toBe('não iniciado')
        ->and(collect($b['linhas'])->firstWhere('titulo', 'Utilidade pública')['selo'])->toBe('não');
});

it('UC-ENTDOS-06 · contatos: do mais recente para o mais antigo, com o próximo passo; aceita os campos antigos do Gerente', function () {
    $d = entdosMontar(['interno' => [
        'contatos' => [
            ['data' => '2026-11-29', 'canal' => 'WhatsApp', 'texto' => 'Primeira mensagem enviada', 'resultado' => 'enviada'],
            ['data' => '2026-11-30', 'canal' => 'WhatsApp', 'texto' => 'Respondeu por áudio', 'resultado' => 'respondeu'],
        ],
        'proxPasso' => 'Marcar a reunião por vídeo',
    ]]);
    $b = entdosBloco($d, 'contatos');
    expect($b['meta'])->toBe('último em 30/11')
        ->and($b['linhas'][0]['titulo'])->toBe('30/11/2026 · WhatsApp')
        ->and($b['linhas'][2])->toMatchArray(['titulo' => 'Próximo passo', 'selo' => 'a fazer'])
        ->and(collect($d['etiquetas'])->pluck('texto')->all())->toContain('Respondeu em 30/11');

    $antigo = entdosBloco(entdosMontar(['interno' => ['dataContato' => '2026-11-20', 'canal' => 'E-mail', 'obsContato' => 'Sem retorno', 'contato' => 'enviado']]), 'contatos');
    expect($antigo['linhas'][0]['titulo'])->toBe('20/11/2026 · E-mail');
});

it('UC-ENTDOS-06 · leis: federais e as que faltam levantar no estado e na cidade, com o MROSC sempre citado', function () {
    $d = entdosMontar([], ['federal' => [['numero' => 'Lei 15.176/2025', 'titulo' => 'Fibromialgia', 'situacao' => 'vigor']], 'estadual' => [], 'municipal' => []]);
    $b = entdosBloco($d, 'leis');
    expect(collect($b['linhas'])->pluck('titulo')->all())->toBe(['Lei 15.176/2025', 'Leis de Minas Gerais', 'Leis de Cidade Fixture', 'Lei 13.019/2014 (MROSC)'])
        ->and($b['meta'])->toBe('federal e Minas Gerais');
});
