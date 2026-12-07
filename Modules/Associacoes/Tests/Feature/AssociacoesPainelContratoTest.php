<?php

declare(strict_types=1);
// @covers-us US-ASSOC-004

use App\User;
use App\Utils\ModuleUtil;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\DocumentoAssociacao;
use Modules\Associacoes\Entities\Representante;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\PendenciasDaRede;
use Modules\Associacoes\Services\ProntidaoDaRede;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Painel da associação e da plataforma (ADR 0451 onda 5 · US-ASSOC-004 · ADR 0469) — contrato em
 * resources/js/Pages/Associacoes/Painel.casos.md.
 *
 * Tenant 98 contra 99 (ADR 0358). A base do CT 100 persiste entre runs, então os asserts da
 * diretoria são por pertença (contém / não contém), e os do representante são exatos — o
 * alcance dele é só a associação criada aqui.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_associacoes')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    // Pacote ligado para as duas empresas: o isolamento tem de vir da consulta, não do pacote.
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE);
    app()->instance(ModuleUtil::class, $fake);
});

function assocPainelAssociacao(int $biz, string $nome, string $cidade, array $extra = []): Associacao
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    return Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => $nome.' '.uniqid(), 'cidade' => $cidade] + $extra);
}

function assocPainelAssociadas(Associacao $a, int $userId, int $quantas, string $situacao = 'ativa'): void
{
    for ($i = 0; $i < $quantas; $i++) {
        // contacts.created_by é FK NOT NULL -> users.id. Nome fictício: nenhum dado real em teste.
        $contato = (int) DB::table('contacts')->insertGetId([
            'business_id' => $a->business_id, 'type' => 'customer', 'name' => 'Associada Painel '.uniqid(),
            'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // SUPERADMIN: fixture.
        Associada::withoutGlobalScopes()->create([
            'business_id' => $a->business_id, 'associacao_id' => $a->id, 'contact_id' => $contato,
            'entrou_em' => now()->toDateString(), 'situacao' => $situacao,
        ]);
    }
}

function assocPainelDocumento(Associacao $a, string $tipo, array $extra = []): void
{
    // SUPERADMIN: fixture.
    DocumentoAssociacao::withoutGlobalScopes()->create([
        'business_id' => $a->business_id, 'associacao_id' => $a->id, 'tipo' => $tipo, 'enviado_em' => now(),
    ] + $extra);
}

/** Lê as props DEFERIDAS do painel pelo partial reload que o browser faz (o Inertia manda os dois headers). */
function assocPainelLer(User $user): array
{
    $biz = (int) $user->business_id;
    $sessao = ['user.business_id' => $biz, 'user' => ['business_id' => $biz, 'id' => $user->id], 'business.date_format' => 'd/m/Y'];

    test()->flushHeaders();
    $inicial = test()->actingAs($user)->withSession($sessao)->get('/associacoes');
    expect($inicial->status())->toBe(200);
    $page = $inicial->viewData('page');
    expect(data_get($page, 'component'))->toBe('Associacoes/Painel');

    $r = test()->actingAs($user)->withSession($sessao)->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) data_get($page, 'version'),
        'X-Inertia-Partial-Component' => 'Associacoes/Painel',
        'X-Inertia-Partial-Data' => 'kpis,associadasPorAssociacao,pendencias',
    ])->get('/associacoes');
    expect($r->status())->toBe(200);

    return (array) data_get($r->json(), 'props');
}

it('UC-PAINEL-01 · a equipe da associação vê os números da empresa dela e nada da outra empresa', function () {
    $diretoria = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $a = assocPainelAssociacao($this->b98, 'Associação Painel A', 'Cidade Painel A');
    assocPainelAssociadas($a, $diretoria->id, 2);
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $x = assocPainelAssociacao($this->b99, 'Associação Painel Outra Empresa', 'Cidade Outra Empresa');
    assocPainelAssociadas($x, $u99->id, 3);

    $props = assocPainelLer($diretoria);

    $linhas = collect($props['associadasPorAssociacao'] ?? [])->keyBy('id');
    // Controle: a associação da própria empresa aparece, com o total certo — sem isso o
    // `not->toHaveKey` abaixo passaria com a lista vazia.
    expect($linhas->has($a->id))->toBeTrue();
    expect((int) $linhas[$a->id]['ativas'])->toBe(2);
    expect($linhas->has($x->id))->toBeFalse();
    expect(collect($props['pendencias'] ?? [])->pluck('associacao_id')->all())->not->toContain($x->id);
    expect((int) data_get($props, 'kpis.associadasAtivas'))->toBeGreaterThanOrEqual(2);
    // Nenhum dado pessoal: as linhas só carregam id, nome, cidade, plano, vínculo, totais e módulos (ADR 0469).
    expect(array_keys($linhas[$a->id]))->toBe(['id', 'nome', 'cidade', 'plano', 'vinculada', 'ativas', 'planosAtivos', 'modulos', 'pendencias']);
    expect($props)->not->toHaveKey('associadasVisiveis');
});

it('UC-PAINEL-02 · o representante vê só os números da associação dele', function () {
    $rep = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $dele = assocPainelAssociacao($this->b98, 'Associação Painel Dele', 'Cidade Painel Dele');
    $outra = assocPainelAssociacao($this->b98, 'Associação Painel Vizinha', 'Cidade Painel Vizinha');
    assocPainelAssociadas($dele, $rep->id, 2);
    assocPainelAssociadas($dele, $rep->id, 1, 'desligada');
    assocPainelAssociadas($outra, $rep->id, 4);
    // SUPERADMIN: fixture do vínculo.
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $dele->id, 'user_id' => $rep->id]);

    $props = assocPainelLer($rep);

    expect((int) data_get($props, 'kpis.associacoes'))->toBe(1)
        ->and((int) data_get($props, 'kpis.cidades'))->toBe(1)
        ->and((int) data_get($props, 'kpis.associadasAtivas'))->toBe(2);
    expect(collect($props['associadasPorAssociacao'])->pluck('id')->all())->toBe([(int) $dele->id]);
    // A associação dele não tem estatuto nem ata: as pendências existem e são todas dela.
    $pend = collect($props['pendencias']);
    expect($pend)->not->toBeEmpty();
    expect($pend->pluck('associacao_id')->unique()->values()->all())->toBe([(int) $dele->id]);
});

it('UC-PAINEL-03 · diretoria que mudou sem ata nova fica no prazo e, depois de 30 dias, atrasada', function () {
    $hoje = CarbonImmutable::parse('2026-11-13');
    $prazo = (int) config('associacoes.prazo_ata_diretoria_dias');
    expect($prazo)->toBe(30);

    $noPrazo = assocPainelAssociacao($this->b98, 'Associação Painel No Prazo', 'Cidade P1', ['diretoria_mudou_em' => $hoje->subDays(10)->toDateString()]);
    $atrasada = assocPainelAssociacao($this->b98, 'Associação Painel Atrasada', 'Cidade P2', ['diretoria_mudou_em' => $hoje->subDays(31)->toDateString()]);
    $resolvida = assocPainelAssociacao($this->b98, 'Associação Painel Resolvida', 'Cidade P3', ['diretoria_mudou_em' => $hoje->subDays(40)->toDateString()]);
    assocPainelDocumento($resolvida, 'ata_diretoria', ['enviado_em' => $hoje->subDays(5)]);
    $limite = assocPainelAssociacao($this->b98, 'Associação Painel Limite', 'Cidade P4', ['diretoria_mudou_em' => $hoje->subDays(30)->toDateString()]);

    $ids = [$noPrazo->id, $atrasada->id, $resolvida->id, $limite->id];
    $mudou = collect(app(PendenciasDaRede::class)->calcular($this->b98, $ids, $hoje))
        ->where('tipo', PendenciasDaRede::DIRETORIA_MUDOU)
        ->keyBy('associacao_id');

    expect($mudou[$noPrazo->id]['situacao'])->toBe('no_prazo')
        ->and($mudou[$noPrazo->id]['dias'])->toBe(10)
        ->and($mudou[$limite->id]['situacao'])->toBe('no_prazo')
        ->and($mudou[$atrasada->id]['situacao'])->toBe('atrasada')
        ->and($mudou[$atrasada->id]['dias'])->toBe(31)
        ->and($mudou->has($resolvida->id))->toBeFalse();
});

it('UC-PAINEL-04 · pendências de documento: estatuto, ata e certidão vencida; removido não conta', function () {
    $hoje = CarbonImmutable::parse('2026-11-13');
    $completa = assocPainelAssociacao($this->b98, 'Associação Painel Completa', 'Cidade D1');
    assocPainelDocumento($completa, 'estatuto');
    assocPainelDocumento($completa, 'ata_diretoria');
    assocPainelDocumento($completa, 'certidao', ['validade' => $hoje->addDays(10)->toDateString()]);

    $furada = assocPainelAssociacao($this->b98, 'Associação Painel Furada', 'Cidade D2');
    assocPainelDocumento($furada, 'estatuto', ['removido_em' => now(), 'removido_motivo' => 'enviado errado']);
    assocPainelDocumento($furada, 'certidao', ['validade' => $hoje->subDay()->toDateString()]);

    $desligada = assocPainelAssociacao($this->b98, 'Associação Painel Desligada', 'Cidade D3', ['situacao' => 'desligada']);

    $pend = collect(app(PendenciasDaRede::class)->calcular($this->b98, [$completa->id, $furada->id, $desligada->id], $hoje));

    expect($pend->where('associacao_id', $completa->id))->toBeEmpty();
    expect($pend->where('associacao_id', $furada->id)->pluck('tipo')->sort()->values()->all())
        ->toBe([PendenciasDaRede::CERTIDAO_VENCIDA, PendenciasDaRede::SEM_ATA_DIRETORIA, PendenciasDaRede::SEM_ESTATUTO]);
    expect($pend->where('associacao_id', $desligada->id))->toBeEmpty();
    // Alcance vazio = nenhuma pendência (representante sem vínculo).
    expect(app(PendenciasDaRede::class)->calcular($this->b98, [], $hoje))->toBe([]);
    // Empresa errada: as associações da 98 não aparecem pedindo pela 99.
    expect(app(PendenciasDaRede::class)->calcular($this->b99, [$furada->id], $hoje))->toBe([]);
});

it('UC-PAINEL-05 · prontidão: o que a associação já pode pedir, o que falta e quando cumpre o tempo de CNPJ', function () {
    $hoje = CarbonImmutable::parse('2026-12-01');
    $op = fn (array $p, string $chave) => collect($p['oportunidades'])->firstWhere('chave', $chave);

    // Nova: só CNPJ e estatuto, fundada há 6 meses.
    $nova = assocPainelAssociacao($this->b98, 'Associação Prontidão Nova', 'Cidade P1', [
        'cnpj' => 'cnpj-ficticio-98', 'fundada_em' => $hoje->subMonths(6)->toDateString(),
    ]);
    assocPainelDocumento($nova, 'estatuto');

    // Madura: tudo da Lei 13.019 art. 34, fundada há 4 anos; a certidão vale até amanhã.
    $madura = assocPainelAssociacao($this->b98, 'Associação Prontidão Madura', 'Cidade P2', [
        'cnpj' => 'cnpj-ficticio-98', 'fundada_em' => $hoje->subYears(4)->toDateString(),
    ]);
    foreach (['estatuto', 'ata_diretoria', 'relacao_dirigentes', 'comprovante_endereco', 'conta_bancaria', 'relatorio_anual'] as $tipo) {
        assocPainelDocumento($madura, $tipo);
    }
    assocPainelDocumento($madura, 'certidao', ['validade' => $hoje->addDay()->toDateString()]);

    // Sem data de fundação, com a certidão vencida e o relatório removido (D3).
    $semData = assocPainelAssociacao($this->b98, 'Associação Prontidão Sem Data', 'Cidade P3', ['cnpj' => 'cnpj-ficticio-98']);
    assocPainelDocumento($semData, 'certidao', ['validade' => $hoje->subDay()->toDateString()]);
    assocPainelDocumento($semData, 'relatorio_anual', ['removido_em' => now(), 'removido_motivo' => 'errado']);

    $r = collect(app(ProntidaoDaRede::class)->calcular($this->b98, [$nova->id, $madura->id, $semData->id], $hoje))->keyBy('associacao_id');

    // Acordo de cooperação: só CNPJ e estatuto (art. 33, § 1º).
    expect($op($r[$nova->id], 'acordo-cooperacao')['pode'])->toBeTrue();
    // Parceria municipal: 1 ano; a nova tem os documentos faltando E o tempo para 2027-06-01.
    $mun = $op($r[$nova->id], 'fomento-municipal');
    expect($mun['pode'])->toBeFalse()
        ->and($mun['falta'])->toContain('ata_diretoria')
        ->and($mun['falta'])->toContain('certidao')
        ->and($mun['a_partir_de'])->toBe('2027-06-01');

    // A madura pode tudo o que não pede título de utilidade pública.
    foreach (['acordo-cooperacao', 'fomento-municipal', 'emenda-vereador', 'emenda-deputado-estadual', 'emenda-deputado-federal', 'editais-privados', 'conselhos', 'utilidade-publica'] as $chave) {
        expect($op($r[$madura->id], $chave)['pode'])->toBeTrue();
    }

    // Sem data: o tempo vira falta; certidão vencida e documento removido não contam.
    $est = $op($r[$semData->id], 'emenda-deputado-estadual');
    expect($est['falta'])->toContain('fundada_em')
        ->and($est['falta'])->toContain('certidao')
        ->and($est['falta'])->toContain('relatorio_anual')
        ->and($est['a_partir_de'])->toBeNull();
    expect($r[$semData->id]['tem'])->toBe(['cnpj']);

    // Alcance vazio e empresa errada não devolvem nada (ADR 0093).
    expect(app(ProntidaoDaRede::class)->calcular($this->b98, [], $hoje))->toBe([]);
    expect(app(ProntidaoDaRede::class)->calcular($this->b99, [$madura->id], $hoje))->toBe([]);
});

it('UC-PAINEL-00 · a tela tem entrada no menu "Associações", com a mesma regra do middleware', function () {
    // ⚠️ LIMITE: lê o CÓDIGO do DataController, não o menu renderizado (idioma do
    // ArquivosAdminControllerTest UC-ARQIDX-01). Prova que o item continua no caminho e sob a
    // regra única de acesso; a prova de que ele aparece é o smoke com olho humano.
    $codigo = (string) file_get_contents(base_path('Modules/Associacoes/Http/Controllers/DataController.php'));
    $metodo = substr($codigo, (int) strpos($codigo, 'function modifyAdminMenu'));

    expect($metodo)->toContain('Menu::modify')
        // ADR 0470 D6: um link "Associação" com as abas em `ghosts`; o Painel é a aba /associacoes.
        ->and($metodo)->toContain("'Associação'")
        ->and($metodo)->toContain("'href' => '/associacoes',")
        ->and($metodo)->toContain("'href' => '/associacoes/plataforma',")
        ->and($metodo)->toContain('AssociacoesAcesso::class)->liberado(');
    expect(route('associacoes.painel', [], false))->toBe('/associacoes')
        ->and(route('associacoes.plataforma', [], false))->toBe('/associacoes/plataforma');
});

/** Abre o painel como o browser: 1ª visita (props deferidas fora) + partial reload das pedidas. */
function assocPainelVisita(User $user, string $parciais): array
{
    $biz = (int) $user->business_id;
    $sessao = ['user.business_id' => $biz, 'user' => ['business_id' => $biz, 'id' => $user->id], 'business.date_format' => 'd/m/Y'];

    test()->flushHeaders();
    $inicial = test()->actingAs($user)->withSession($sessao)->get('/associacoes');
    expect($inicial->status())->toBe(200);
    $page = (array) $inicial->viewData('page');

    $r = test()->actingAs($user)->withSession($sessao)->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) data_get($page, 'version'),
        'X-Inertia-Partial-Component' => 'Associacoes/Painel',
        'X-Inertia-Partial-Data' => $parciais,
    ])->get('/associacoes');
    expect($r->status())->toBe(200);

    return ['inicial' => $page, 'props' => (array) data_get($r->json(), 'props')];
}

it('UC-PAINEL-10 · o bloco da ficha no Painel traz só a associação, as contas e as assembleias da própria empresa', function () {
    // Duas empresas, cada uma com a sua ficha, conta e assembleia: o isolamento vem da consulta.
    $u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $a98 = assocPainelAssociacao($this->b98, 'Associação Ficha 98', 'Cidade Ficha 98');
    $a99 = assocPainelAssociacao($this->b99, 'Associação Ficha 99', 'Cidade Ficha 99');
    // `diretoria` não é fillable (ADR 0470: confirmada pela ata) — a fixture grava direto. Nomes fictícios.
    foreach ([[$a98, '98'], [$a99, '99']] as [$a, $n]) {
        DB::table('assoc_associacoes')->where('id', $a->id)->update(['diretoria' => json_encode([['cargo' => 'Presidente', 'nome' => 'Diretora Ficticia '.$n]])]);
    }
    // Representante da própria ficha: na empresa da plataforma o alcance é exatamente ela (D4).
    // SUPERADMIN: fixture do vínculo.
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $a98->id, 'user_id' => $u98->id]);
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b99, 'associacao_id' => $a99->id, 'user_id' => $u99->id]);
    $asm99 = null;
    if (Schema::hasTable('assoc_assembleias')) {
        // SUPERADMIN: fixture da assembleia na empresa 99.
        $asm99 = \Modules\Associacoes\Entities\Assembleia::withoutGlobalScopes()->create([
            'business_id' => $this->b99, 'associacao_id' => $a99->id, 'tipo' => 'ordinaria', 'data' => now()->addDays(5),
            'local' => 'Sede Fixture 99', 'pauta' => '1. Contas', 'situacao' => 'convocada',
        ]);
    }

    foreach ([[$u98, $this->b98, $a99, $asm99], [$u99, $this->b99, $a98, null]] as [$user, $biz, $alheia, $asmAlheia]) {
        $ficha = assocPainelVisita($user, 'ficha')['props']['ficha'] ?? null;

        // Controle: a ficha vem preenchida — sem isso os `not` abaixo passariam com ela nula.
        expect($ficha)->toBeArray()->and($ficha['id'] ?? null)->toBeInt();
        expect((int) DB::table('assoc_associacoes')->where('id', $ficha['id'])->value('business_id'))->toBe($biz);
        expect($ficha['id'])->not->toBe((int) $alheia->id);
        expect($ficha['nome'])->not->toBe($alheia->nome);
        expect(json_encode($ficha['diretoria'] ?? []))->not->toContain('Diretora Ficticia '.($biz === $this->b98 ? '99' : '98'));

        // Contas do Financeiro: todas da empresa da sessão.
        $contas = collect($ficha['contas'] ?? [])->pluck('id')->map('intval')->all();
        if ($contas !== []) {
            expect(DB::table('fin_contas_bancarias')->whereIn('id', $contas)->where('business_id', '!=', $biz)->count())->toBe(0);
        }
        // Atalhos: nenhuma assembleia da outra empresa.
        $hrefs = collect($ficha['atalhos']['assembleias'] ?? [])->pluck('href')->all();
        if ($asmAlheia !== null) {
            expect($hrefs)->not->toContain('/associacoes/assembleias?ver='.$asmAlheia->id);
        }
    }

});

it('UC-PAINEL-11 · tudo que consulta chega deferido: a 1ª resposta do Painel não carrega os números', function () {
    $user = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $a = assocPainelAssociacao($this->b98, 'Associação Painel Defer', 'Cidade Painel Defer');
    // SUPERADMIN: fixture do vínculo.
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $a->id, 'user_id' => $user->id]);

    $consultas = ['kpis', 'associadasPorAssociacao', 'pendencias', 'prontidao', 'ficha'];
    $visita = assocPainelVisita($user, implode(',', $consultas));
    $inicial = (array) data_get($visita['inicial'], 'props');
    $diferidas = collect((array) data_get($visita['inicial'], 'deferredProps'))->flatten()->all();

    // Controle positivo: a 1ª resposta é o Painel e traz as props baratas.
    expect(data_get($visita['inicial'], 'component'))->toBe('Associacoes/Painel')
        ->and($inicial)->toHaveKey('alcance')->and($inicial['alcance'])->toBe('associacao');
    foreach ($consultas as $prop) {
        expect(array_key_exists($prop, $inicial))->toBeFalse("'{$prop}' veio na 1ª resposta — devia ser Inertia::defer");
        expect(in_array($prop, $diferidas, true))->toBeTrue("'{$prop}' não está em deferredProps");
        expect(array_key_exists($prop, $visita['props']))->toBeTrue("'{$prop}' não chegou no partial reload");
    }
});
