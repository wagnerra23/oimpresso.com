<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Jana\Entities\AcaoAprovacao;
use Modules\Jana\Entities\Meta;
use Modules\Jana\Entities\MetaFonte;
use Modules\Jana\Services\AcaoHitlService;
use Spatie\Permission\Models\Permission;

// Abrir a tela única cria a conversa do dia; sem desfazer, ela sobra para os outros testes da empresa 98.
uses(Tests\TestCase::class, DatabaseTransactions::class);

afterEach(function () {
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * Metas (ao lado da conversa, `TelaUnica.casos.md`) e ações sugeridas (`Acoes.casos.md`) da Jana.
 *
 * Era o `PainelContratoTest`. O Painel saiu em 2026-12-31, e ficaram só os casos do que continua vivo, com os
 * mesmos UC-JPAIN-*. Os que mediam a tela saíram com ela.
 *
 * Empresa: `seededTenant()`. Sem seed o teste pula com aviso: leia as assertions, não "0 failed" (LC-13).
 */
function janaMetasBootstrap(): User
{
    try {
        $business = test()->seededTenant();
    } catch (\Throwable $e) {
        test()->markTestSkipped('Tabela business indisponível: '.$e->getMessage());
    }

    $user = User::where('business_id', $business->id)->first();

    if (! $user) {
        test()->markTestSkipped("Sem user em business_id={$business->id}.");
    }

    // O grupo `/ia` pede `jana.access` (a trava é do `JanaAccessGateTest`); aqui o usuário de teste a tem.
    try {
        Permission::findOrCreate('jana.access', 'web');
        // Aprovar ganhou permissão própria (auditoria Jana 2026-12-22, P4.2); os casos de
        // aprovar daqui medem o contrato da ação, não a trava — essa é do JanaPermissoesEscritaTest.
        Permission::findOrCreate('jana.acoes.aprovar', 'web');
        $user->givePermissionTo('jana.access', 'jana.acoes.aprovar');
    } catch (\Throwable $e) {
        test()->markTestSkipped('Não foi possível garantir a permission jana.access: '.$e->getMessage());
    }

    test()->actingAs($user);
    session([
        'user.business_id' => $business->id,
        'user.id'          => $user->id,
        'business'         => ['id' => $business->id, 'name' => $business->name],
    ]);

    return $user;
}

// ── O endereço antigo ───────────────────────────────────────────────────────

it('UC-JUNICA-99 · o endereço do Painel antigo leva à tela única, e lá abre', function (string $url) {
    janaMetasBootstrap();

    $this->get($url)->assertRedirect(route('jana.unica'));
    $this->get('/ia/unica')->assertOk()->assertInertia(fn ($page) => $page->component('Jana/TelaUnica'));
})->with(['/ia', '/ia?classico=1']);

it('UC-JUNICA-99 · sem empresa na sessão a tela única responde 404, sem laço com /ia', function () {
    janaMetasBootstrap();
    $pedido = \Illuminate\Http\Request::create('/ia/unica', 'GET');
    $pedido->setLaravelSession(tap(app('session')->driver(), fn ($s) => $s->put('user.business_id', 0)));

    expect(fn () => app(\Modules\Jana\Http\Controllers\TelaUnicaController::class)->index($pedido))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
});

// ── Metas ────────────────────────────────────────────────────────────────────

/** O cartão de meta, a mesma peça que a tela única mostra ao lado da conversa. */
function janaCartaoDeMeta(): string
{
    return file_get_contents(base_path('resources/js/Pages/Jana/_components/MetaCard.tsx'));
}

it('UC-JPAIN-06: meta sem apuração declara "Aguardando apuração…" em vez de zero', function () {
    expect(janaCartaoDeMeta())->toContain('Aguardando apuração…')->toContain('data-contract="painel-meta-apurando"');
});

it('UC-JPAIN-07: série curta declara "Sem histórico" em vez de desenhar zero', function () {
    expect(janaCartaoDeMeta())->toContain('Sem histórico')->toContain('data-contract="painel-meta-sem-historico"');
});

/**
 * UC-JPAIN-11 — a meta abre NA PRÓPRIA TELA, e o drawer não projeta o futuro.
 *
 * Asserção de ARQUIVO pelo mesmo motivo dos UC-08 e UC-10: o defeito é de
 * navegação/promessa, e o Pest não monta React. O par visual é o portão F1.5.
 *
 * Duas metades, e a segunda é a que reincide. Abrir um drawer é trivial; o risco
 * é ele virar autoridade sobre número que ninguém apurou. A âncora
 * (`jana-merge.jsx` §JmMetaDrawer) projeta o fechamento NO CLIENTE — `jmMeta()`
 * faz `atual * 1.3` quando a meta acumula e extrapola a tendência quando é
 * média/taxa. Portar isso seria o §Anti-hooks do farol de novo, no eixo da
 * projeção.
 */
it('UC-JPAIN-11: a meta abre em drawer na própria tela, sem projetar o fechamento', function () {
    $painel = file_get_contents(base_path('resources/js/Pages/Jana/_components/unica/PainelAoLado.tsx'));
    $drawer = file_get_contents(base_path('resources/js/Pages/Jana/_components/JanaMetaDrawer.tsx'));

    // 1. tocar no card abre a gaveta ali mesmo; não é link que tira a pessoa da conversa.
    expect($painel)
        ->not->toContain('/ia/metas/${meta.id}')
        ->toContain('setAberta({ meta, periodo })')
        ->toContain('<JanaMetaDrawer');

    // 2. nenhuma capacidade se perdeu — o caminho pra tela própria migrou pro
    //    rodapé do drawer. Sem isto, "fechar a divergência" viraria remover
    //    acesso.
    expect($drawer)->toContain('/ia/metas/${meta.id}');

    // 3. ANTI-PROJEÇÃO — asserção ESTRUTURAL, não de prosa, e é deliberado.
    //    `not->toContain('Projeção')` FALHARIA hoje: o cabeçalho do arquivo cita
    //    a palavra ao REGISTRAR por que a projeção não entrou. Proibir a prosa
    //    proibiria registrar a decisão — o falso-positivo que o §5 2026-07-26
    //    cataloga (mesmo raciocínio do item 2+3 do UC-10 acima).
    //
    //    O que morde é a contagem de números da seção "Situação": são TRÊS, e os
    //    três saem de campos do payload. Uma projeção vira o quarto e derruba o
    //    caso, seja qual for o rótulo escolhido.
    expect(substr_count($drawer, '<Numero rotulo='))->toBe(3);
    expect($drawer)
        ->toContain('rotulo="Realizado"')
        ->toContain('rotulo="Alvo"')
        ->toContain('rotulo="% do alvo"');

    // 4. a fonte citada existe de verdade. A âncora cita `MetricasApurador::farol`
    //    — classe real, método inexistente (charter v4). O drawer se chama "de
    //    onde vem esse número"; nome errado ali é mentira com selo de autoridade.
    expect($drawer)
        ->toContain('ApuracaoService::farol')
        ->not->toContain('MetricasApurador');

    // 5. controle negativo — o drawer PRECISA seguir entregando o que é verdade.
    //    Sem isto, esvaziar o corpo passaria nos itens 3 e 4.
    expect($drawer)
        ->toContain('business_id')
        ->toContain('<Serie dados={serie}');
});

/**
 * UC-JPAIN-21 — o card de meta lê "<valor> de <alvo>" e "<pct>% do alvo" (Onda 2.1 da paridade).
 *
 * Âncora: `prototipo-ui/cowork/Wagner/jana-merge.jsx` §`JmMetaCard` — `jm-meta-v` é
 * `<b>{atual}</b><small>de {alvo}</small>` e `jm-meta-f` abre com `{pct}% do alvo`, com a
 * projeção empurrada pra direita. A produção escrevia `Alvo: <valor>` no rodapé com a porcentagem
 * solto depois: o alvo aparecia como rótulo embaixo e em lugar nenhum ao lado do número, e o
 * "% do alvo" perdia o substantivo.
 *
 * Asserção de ARQUIVO e ESTRUTURAL (mesmo motivo dos UC-08/10/11: Pest não monta React), e
 * sobre o CÓDIGO, não sobre a prosa — o comentário do `MetaCard` cita "Alvo:" e "0% do alvo"
 * ao REGISTRAR a decisão, então `not->toContain('Alvo:')` reprovaria o próprio registro
 * (§5 2026-07-26). O que morde:
 *   1. o sufixo `de {alvo}` vive DENTRO do bloco do valor (mesma linha), condicionado a `alvo`;
 *   2. o rodapé é a expressão ternária inteira: `% do alvo` SÓ quando `progresso` existe, e
 *      sem apuração cai pra `alvo X` (o `jm-meta-apurando` da âncora) — nunca "0% do alvo";
 *   3. o rótulo antigo `Alvo: {formatValue(...)}` saiu do JSX.
 * Espaços são normalizados sem regex de propósito: zero barra invertida neste bloco (LC-26).
 */
it('UC-JPAIN-21: o card de meta lê "<valor> de <alvo>" e "<pct>% do alvo", nunca "0% do alvo"', function () {
    $tsx = janaCartaoDeMeta();
    $flat = str_replace([chr(13), chr(10), chr(9)], ' ', $tsx);
    while (str_contains($flat, '  ')) {
        $flat = str_replace('  ', ' ', $flat);
    }

    // 1. valor + alvo na mesma linha (jm-meta-v): o <small> é filho do bloco do valor
    expect($flat)->toContain(
        '{formatValue(realizado, meta.unidade)} '
        .'{/* `jm-meta-v` da âncora'
    );
    expect($flat)->toContain('{alvo !== null && ( <small className="ml-1.5 text-[11px] font-normal text-muted-foreground"> de {formatValue(alvo, meta.unidade)} </small> )}');

    // 2. rodapé (jm-meta-f): a ternária inteira — "% do alvo" guardado por `progresso`, fallback "alvo X"
    expect($flat)->toContain('{progresso !== null ? `${progresso.toFixed(0)}% do alvo` : `alvo ${formatValue(alvo, meta.unidade)}`}');

    // 3. o rótulo antigo saiu do JSX (o literal de CÓDIGO, não a palavra em comentário)
    expect($tsx)->not->toContain('Alvo: {formatValue(alvo, meta.unidade)}');

    // 4. a projeção continua à direita, em mono 10.5px, e continua vindo do servidor
    expect($tsx)
        ->toContain('ml-auto shrink-0 font-mono text-[10.5px] tabular-nums')
        ->toContain('meta.projecao.projetado');
});

/**
 * UC-JPAIN-22 — o payload das metas carrega ORIGEM, ESCOPO e FONTE.
 *
 * Fonte da asserção: `Modules/Jana/Resources/views/metas/show.blade.php` (slug, tipo,
 * origem, escopo) e `fontes/show.blade.php` (a config gravada) — as duas telas que o
 * PR-3 absorve. Derivado das BLADES, não do payload: o RUNBOOK §9.4 diz que o PR-4 só
 * pode remover aquelas views depois que o drawer entregar o que elas entregavam.
 *
 * ⚠️ ERRATA DO PRÓPRIO AUTOR, e é o motivo de este caso existir. A primeira versão deste
 * UC afirmava uma "armadilha": que meta de PLATAFORMA (`business_id` nulo) entrava no
 * Painel e que a fonte dela cairia fora do escopo do parent, exigindo um
 * `withoutGlobalScope` no eager-load. **Falso, e o próprio teste provou** — ele reprovou
 * em `expect($plataforma)->not->toBeNull()`: o que sumia era a **META**, nunca a fonte.
 *
 * Medido depois (`app/Scopes/ScopeByBusiness.php`): para usuário COMUM o escopo direto
 * filtra `business_id = <sessão>` ESTRITO, então meta de plataforma nem chega ao payload;
 * para SUPERADMIN ele abre para `= X OR IS NULL`, e o `ScopeByBusinessViaParent` abre
 * exatamente igual para o parent. **Nos dois papéis os dois escopos concordam**, logo a
 * dispensa não resolvia nada — só removia uma defesa Tier 0 sem necessidade. Ela saiu.
 *
 * Corolário que fica registrado: o `orWhereNull('business_id')` da consulta do Painel é
 * **inerte** para usuário comum. Mexer nele é outro escopo, não deste PR.
 *
 * O isolamento cross-tenant das metas e das filhas já tem dono e não se duplica aqui:
 * `MultiTenantIsolationTest` e `EntitiesFilhasMultiTenantViaParentTest`.
 */
it('UC-JPAIN-22: o payload traz origem, escopo e fonte da meta', function () {
    janaMetasBootstrap();
    $businessId = (int) session('user.business_id');
    $sufixo = uniqid();

    $daCasa = Meta::withoutGlobalScopes()->create([
        'business_id'    => $businessId,
        'slug'           => 'pr3_casa_'.$sufixo,
        'nome'           => 'PR3 meta do negocio',
        'unidade'        => 'R$',
        'tipo_agregacao' => 'soma',
        'ativo'          => true,
        'origem'         => 'manual',
    ]);
    $fonteDaCasa = MetaFonte::withoutGlobalScopes()->create([
        'meta_id'     => $daCasa->id,
        'driver'      => 'sql',
        'config_json' => ['sql' => 'SELECT 1'],
        'cadencia'    => 'diaria',
    ]);

    try {
        $this->get('/ia/unica')->assertInertia(fn ($page) => $page->loadDeferredProps('metas', function ($r) use ($daCasa) {
            $metas = collect($r->toArray()['props']['metas'] ?? []);

            $casa = $metas->firstWhere('id', $daCasa->id);
            expect($casa)->not->toBeNull();
            // O farol é do servidor: a tela só lê (UC-JPAIN-04).
            expect($casa)->toHaveKey('farol');
            expect($casa['origem'])->toBe('manual');
            expect($casa['business_id'])->not->toBeNull();
            expect($casa['fonte'])->not->toBeNull();
            expect($casa['fonte']['driver'])->toBe('sql');
            expect($casa['fonte']['cadencia'])->toBe('diaria');
            expect($casa['fonte']['config_json'])->toBe(['sql' => 'SELECT 1']);

            return $r;
        }));
    } finally {
        // Limpeza em finally: no CT 100 a base PERSISTE entre execuções, e assert que
        // falha no meio deixaria as linhas lá.
        MetaFonte::withoutGlobalScopes()->whereIn('id', [$fonteDaCasa->id])->delete();
        Meta::withoutGlobalScopes()->whereIn('id', [$daCasa->id])->delete();
    }
});

/**
 * UC-JPAIN-23 — o drawer desenha as seções que as duas Blades entregavam.
 *
 * Asserção de ARQUIVO, pela mesma razão do UC-04/05/06: a copy e a estrutura vivem no
 * `.tsx`, não no payload. A copy do vazio é LITERAL da âncora
 * (`prototipo-ui/cowork/Wagner/jana-metas.jsx` §`JmApuracoesSecao` e §`JmFonteDrawer` —
 * re-localize com `grep -n "function JmApuracoesSecao" prototipo-ui/cowork/Wagner/jana-metas.jsx`).
 * Precedência de FORMA: protótipo > teste > casos > charter (ADR UI-0029).
 *
 * ⚠️ Este caso NÃO prova runtime — asserção de arquivo passa mesmo com a mudança inerte
 * (classe LC-30). Quem prova runtime é o UC-JPAIN-22, que lê o payload de verdade.
 */
it('UC-JPAIN-23: o drawer tem as seções Apurações gravadas e Fonte do número', function () {
    $drawer = file_get_contents(base_path('resources/js/Pages/Jana/_components/JanaMetaDrawer.tsx'));

    expect($drawer)
        ->toContain('titulo="Identificação"')
        ->toContain('Apurações gravadas ·')
        ->toContain('titulo="Fonte do número"');

    expect($drawer)->toContain('Nenhuma apuração ainda — a meta entra no farol depois do primeiro job.');

    expect($drawer)
        ->toContain('Só leitura, por decisão')
        ->toContain('US-COPI-040');

    expect($drawer)
        ->toContain('<caption className="sr-only">')
        ->toContain('Data ref.')
        ->toContain('Realizado');

    // Data em dd/mm/aaaa SEM `new Date()`: data sem hora vira UTC meia-noite e volta um
    // dia em fuso negativo. O helper recorta a string justamente pra não converter.
    expect($drawer)->toContain('function dataCurta(');
    expect($drawer)->not->toContain('new Date(a.data_ref');
});

// ── Configurar e ações ───────────────────────────────────────────────────────

/** UC-JPAIN-10 — a gaveta não promete o que o servidor não cumpre (brief com hora, áudio, retenção). */
it('UC-JPAIN-10: Configurar só tem a trava de aprovação e atalhos para o dono de cada coisa', function () {
    $drawer = file_get_contents(base_path('resources/js/Pages/Jana/_components/JanaConfigDrawer.tsx'));

    // Um controle só: a aprovação travada. Toggle novo derruba o caso, seja qual for a copy.
    expect(substr_count($drawer, '<Switch'))->toBe(1);
    expect($drawer)
        ->toContain('Configurar a Jana')
        ->toContain('id="jana-cfg-hitl" variant="cowork" checked disabled')
        ->toContain('/ia/alertas/config')
        ->toContain('/ia/memoria')
        ->toContain('/ia/pro');
    // As análises saíram com o Painel: a gaveta não oferece esconder card que não existe.
    expect($drawer)->not->toContain('<Secao titulo="Análises no painel">');
});

/** UC-JPAIN-12 — a prévia vem da rota, e o modal diz o alcance do "Aprovar". */
it('UC-JPAIN-12: o modal busca a prévia no servidor e diz que nada é enviado', function () {
    $modal = file_get_contents(base_path('resources/js/Pages/Jana/_components/JanaAcaoModal.tsx'));

    expect($modal)->toContain('/ia/acoes/${acao.id}/previa');
    expect($modal)->toContain('O envio entra quando o disparo for ligado.');
});

/** UC-JPAIN-12 — a prévia é gerada no servidor, e só pras chaves conhecidas. */
it('UC-JPAIN-12: a prévia vem do servidor com alcance, e ação desconhecida é 404', function () {
    janaMetasBootstrap();

    $this->get('/ia/acoes/regua-whatsapp/previa')
        ->assertStatus(200)
        ->assertJsonStructure(['previa', 'contexto', 'alcance']);

    // Fail-secure: chave fora do dicionário não vira prévia nem registro.
    $this->get('/ia/acoes/inventada/previa')->assertNotFound();
    $this->post('/ia/acoes/inventada/aprovar')->assertNotFound();

    // E o Service fecha o próprio domínio — quem o chama DIRETO (job, tinker,
    // outro teste) não passa pelo `abort_unless` da rota. Sem esta asserção o
    // `default` do `match` seria código morto e a defesa valeria só pela rota.
    expect(fn () => app(AcaoHitlService::class)->previa('inventada', 1))
        ->toThrow(InvalidArgumentException::class);
});

/**
 * UC-JPAIN-12 — o que fica gravado é o recibo do SERVIDOR.
 *
 * O vetor que este caso fecha: se `previa` viesse do request, o cliente
 * reescreveria o que "foi aprovado" — e o ledger deixaria de ser recibo.
 */
it('UC-JPAIN-12: aprovar grava a prévia do servidor e ignora o texto do cliente', function () {
    janaMetasBootstrap();

    $this->post('/ia/acoes/regua-whatsapp/aprovar', [
        'previa'   => 'TEXTO FORJADO PELO CLIENTE',
        'acao_key' => 'negociar-top',
        'status'   => 'executada',
    ])->assertRedirect();

    $registro = AcaoAprovacao::latest('id')->first();

    expect($registro)->not->toBeNull();
    expect($registro->previa)->not->toContain('TEXTO FORJADO PELO CLIENTE');
    // A chave e o status também vêm da rota/serviço, nunca do corpo do request.
    expect($registro->acao_key)->toBe('regua-whatsapp');
    expect($registro->status)->toBe('aprovada');
    // Controle negativo: sem isto, gravar string vazia passaria no `not->toContain`.
    expect($registro->previa)->toContain('cobrança');
});

/** UC-JPAIN-12 — Tier 0: o registro nasce escopado pela SESSÃO (ADR 0093). */
it('UC-JPAIN-12: a aprovação nasce com o business_id da sessão, nunca do request', function () {
    $user = janaMetasBootstrap();

    $this->post('/ia/acoes/preventivo-pendentes/aprovar', ['business_id' => 999999])
        ->assertRedirect();

    $registro = AcaoAprovacao::latest('id')->first();

    expect($registro->business_id)->toBe((int) $user->business_id);
    expect($registro->user_id)->toBe((int) $user->id);

    // E o global scope não deixa a linha ser lida de fora do tenant. Contar sob o
    // scope é o que prova o isolamento — `where` cru só provaria a coluna.
    session(['user.business_id' => 999999]);
    expect(AcaoAprovacao::where('id', $registro->id)->count())->toBe(0);
});

// ── Os números que Vendas e Ações usam ───────────────────────────────────────

/**
 * Semeia cliente + 1 venda final na data pedida, marcada por um sufixo único.
 *
 * `payment_status = 'paid'` de propósito: venda paga NÃO gera `fin_titulo`
 * (mesma razão do `TituloAutoServiceTest`), e `fin_titulos` não permite delete —
 * o cleanup do fim do caso ficaria impossível. O churn não olha pagamento, só
 * data e valor, então pagar não muda o que está sob teste.
 */
function churnSemear(int $businessId, int $userId, string $nome, float $total, string $data): array
{
    $contact = \App\Contact::create([
        'business_id' => $businessId,
        'type'        => 'customer',
        'name'        => $nome,
        'created_by'  => $userId,
    ]);

    $tx = \App\Transaction::create([
        'business_id'      => $businessId,
        'location_id'      => null,
        'type'             => 'sell',
        'status'           => 'final',
        'payment_status'   => 'paid',
        'contact_id'       => $contact->id,
        'invoice_no'       => 'CHURN-'.uniqid(),
        'transaction_date' => $data,
        'total_before_tax' => $total,
        'final_total'      => $total,
        'created_by'       => $userId,
    ]);

    return [$contact, $tx];
}

/**
 * o recorte é RELATIVO (maior LTV entre os parados), e o
 * controle negativo é o que prova: quem comprou ontem NÃO entra, mesmo valendo
 * muito mais. Sem esse caso, um bug que ignorasse a data passaria verde — o card
 * viraria "top clientes" com outro título.
 *
 * ⚠️ O CT 100 PERSISTE entre runs (§5 2026-07-28), então cada caso limpa o que
 * criou e todas as asserções são marcadas por `uniqid()` — nunca por contagem
 * absoluta, que quebraria com resíduo de outra execução.
 */
it('SellsCockpitAggregator: churn ouro pega o parado >90d e IGNORA quem comprou ontem', function () {
    $user   = janaMetasBootstrap();
    $bizId  = (int) session('user.business_id');
    $marca  = uniqid('chn');

    // (a) alto valor, parado há 200 dias → DEVE entrar.
    [$c1, $t1] = churnSemear($bizId, (int) $user->id, "Parado {$marca}", 90000.0, now()->subDays(200)->toDateString());
    // (b) valor 5× MAIOR, comprou ontem → NÃO pode entrar. Este é o controle negativo.
    [$c2, $t2] = churnSemear($bizId, (int) $user->id, "Ativo {$marca}", 450000.0, now()->subDay()->toDateString());

    try {
        $agg   = app(\App\Services\Sells\SellsCockpitAggregator::class)->buildInsightsAggregates($bizId);
        $nomes = collect($agg['churnOuro'])->pluck('name')->all();

        expect($nomes)->toContain("Parado {$marca}");
        expect($nomes)->not->toContain("Ativo {$marca}");

        $linha = collect($agg['churnOuro'])->firstWhere('name', "Parado {$marca}");

        // O número que a tela mostra é MEDIDO, não estimado.
        expect($linha['ltv'])->toBe(90000.0);
        expect($linha['diasInativo'])->toBeGreaterThan(90);
        expect($linha['ultimaCompra'])->toBe(now()->subDays(200)->toDateString());

        // Tier 0 (ADR 0093): o recorte é do tenant pedido, e de mais nenhum.
        $outro = app(\App\Services\Sells\SellsCockpitAggregator::class)->buildInsightsAggregates(999999);
        expect(collect($outro['churnOuro'])->pluck('name')->all())->not->toContain("Parado {$marca}");
    } finally {
        $t1->forceDelete();
        $t2->forceDelete();
        $c1->forceDelete();
        $c2->forceDelete();
    }
});

/** A série que Vendas mostra: 30 dias, com a venda de hoje dentro. */
it('SellsCockpitAggregator: a série tem 30 dias e CONTÉM o faturamento de hoje', function () {
    $user  = janaMetasBootstrap();
    $bizId = (int) session('user.business_id');
    $marca = uniqid('jan');

    [$c, $t] = churnSemear($bizId, (int) $user->id, "Hoje {$marca}", 1234.56, now()->toDateString());

    try {
        $agg   = app(\App\Services\Sells\SellsCockpitAggregator::class)->buildCoworkAggregates($bizId);
        $serie = $agg['sparkline'];

        expect($serie)->toHaveCount(30);

        $soma        = array_sum($serie);
        $faturadoHoje = (float) $agg['faturadoHojeTotal'];

        // A contenção: a soma da série cobre o de hoje. Com isso, `sparkSum` só
        // é 0 quando `faturadoHoje` também é — e aí o `||` devolvia o mesmo 0.
        expect($faturadoHoje)->toBeGreaterThan(0.0);
        expect($soma)->toBeGreaterThanOrEqual($faturadoHoje);

        // E o último ponto da série é HOJE (não ontem) — é isso que fecha.
        expect((float) $serie[29])->toBeGreaterThanOrEqual($faturadoHoje);
    } finally {
        $t->forceDelete();
        $c->forceDelete();
    }
});
