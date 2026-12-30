<?php

declare(strict_types=1);

use App\Services\Acesso\Alcance;
use App\Services\Gestao\PainelDoDono;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Tools\Request as Pedido;
use Modules\Financeiro\Http\Middleware\SomaTodasAsLojas;
use Modules\Financeiro\Services\AprovacaoDePagamentoDoTitulo;
use Modules\Financeiro\Services\Recursos\AjudaNoLancamento;
use Modules\Financeiro\Services\Rotinas\AvisoDoDia;
use Modules\Jana\Ai\Agents\BriefDiarioAgent;
use Modules\Jana\Ai\Tools\BriefDiario\InadimplenciaTool;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Services\Advisor\ProximaPerguntaService;
use Modules\Jana\Services\BriefDiarioChatTrigger;
use Modules\Jana\Services\BriefDiarioService;
use Spatie\Permission\Models\Permission;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\EstoqueFixture;

require_once __DIR__.'/../Support/rotinas.php';

uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

/**
 * US-FIN-102 · conserto do filtro por loja. Duas pessoas limitadas: a da outra loja, com `por_loja` ligada, e a que tem
 * centro de custo marcado em Segurança e todas as lojas, com a função desligada. Empresas fictícias 98 e 99.
 */
beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->eu = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'business_settings.access', 'access_all_locations', 'financeiro.titulo.aprovar'], $this->seededTenant());
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $this->tudo = Permission::query()->where('guard_name', 'web')->where('name', 'not like', 'location.%')->whereNotIn('name', ['superadmin', 'access_all_locations'])->pluck('name')
        ->merge(['financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view', 'financeiro.contas_receber.baixar', 'financeiro.contas_pagar.pagar', 'financeiro.relatorios.view',
            'financeiro.titulo.aprovar', 'financeiro.lancamentos.create', 'financeiro.conciliacao.manage', 'profit_loss_report.view', 'dashboard.data', 'view_cash_register', 'close_cash_register'])->unique()->values()->all();
    $this->outraLoja = EstoqueFixture::locationId($this->biz, '-FL-'.uniqid());
    $this->limitada = function (string $limite): User {
        if ($limite === 'loja') {
            rfLigar($this, 'por_loja');
            Permission::findOrCreate("location.{$this->local}", 'web');
            $u = $this->usuarioComPermissoes($this->tudo, $this->seededTenant());
            $u->givePermissionTo("location.{$this->local}");

            return $u->fresh();
        }
        $u = $this->usuarioComPermissoes([...$this->tudo, 'access_all_locations'], $this->seededTenant());
        $centro = (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => $this->biz, 'codigo' => 'FL', 'nome' => 'Centro FL', 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
        app(Alcance::class)->salvar($u, [], [$centro]);
        $this->centro = $centro;

        return $u->fresh();
    };
    /** A conta que a pessoa vê e a que ela não vê, do tipo pedido. */
    $this->contas = function (string $limite, string $tipo = 'sell'): array {
        $daqui = (int) $this->tituloDe($this->transacao($tipo, 100))->id;
        $deLa = (int) $this->tituloDe($this->transacao($tipo, 7777.77, ['location_id' => $this->outraLoja]))->id;
        $limite === 'centro' && DB::table('fin_titulo_rateios')->insert(['business_id' => $this->biz, 'titulo_id' => $daqui, 'centro_custo_id' => $this->centro, 'valor' => 100, 'percentual' => 100, 'created_at' => now(), 'updated_at' => now()]);

        return [$daqui, $deLa];
    };
});
afterEach(fn () => $this->travelBack());

/** @return \Illuminate\Support\Collection<int, \Illuminate\Routing\Route> os endereços que passam pela porta */
function flRotas(): \Illuminate\Support\Collection
{
    return collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array(SomaTodasAsLojas::class, $r->gatherMiddleware(), true))->values();
}

/** Anota em `$semLimite` toda leitura de contas feita enquanto `$agora` tem o endereço aberto e que não traz o limite da pessoa. */
function flOuvir(string $limite, array &$semLimite, ?string &$agora): void
{
    $marca = $limite === 'loja' ? 'v.location_id IN (' : 'r.centro_custo_id IN (';
    DB::listen(function ($q) use (&$semLimite, &$agora, $marca): void {
        $livre = str_contains($q->sql, 'information_schema') || str_contains($q->sql, $marca)
            || str_contains($q->sql, 'recebido_vencia') // só a relação de quais contas mudaram de prazo; quem soma passa pelo limite
            || preg_match('/`(id|titulo_id|origem_id)` in \(|\b0 = 1\b/', $q->sql); // pelo número do que ela já vê na lista
        $agora !== null && preg_match('/^\W*select/i', $q->sql) && preg_match('/fin_titulo(s|_baixas|_anexos|_comments|_lembretes)\b/', $q->sql) && ! $livre && $semLimite[] = $agora.': '.mb_substr($q->sql, 0, 200);
    });
}

it('US-FIN-102 · conserto do filtro por loja · 1', function (string $limite) {
    $da = ($this->limitada)($limite);
    $rotas = flRotas();
    $nomes = $rotas->map(fn ($r) => substr((string) $r->getName(), strlen('financeiro.')));
    expect($rotas->count())->toBeGreaterThan(80)->and(array_diff(SomaTodasAsLojas::DA_PESSOA, $nomes->all()))->toBe([]); // a lista não cita endereço que não existe

    // Endereço que não está na lista, novo ou antigo, não abre; e quem vê tudo não é barrado pela porta.
    $abriu = [];
    foreach ($rotas->reject(fn ($r) => in_array(substr((string) $r->getName(), strlen('financeiro.')), SomaTodasAsLojas::DA_PESSOA, true)) as $r) {
        $url = '/'.preg_replace_callback('/\{([^}]+)\}/', fn ($m) => preg_match('/^[a-z_-]+(?=\||$)/', $r->wheres[$m[1]] ?? '', $v) ? $v[0] : '1', $r->uri());
        $s = $this->como($da)->call($r->methods()[0], $url)->status();
        $s === 403 || $abriu[] = "{$r->methods()[0]} {$r->uri()}: {$s}";
    }
    expect($abriu)->toBe([]);
    $this->como($this->eu)->get('/financeiro/fluxo')->assertOk();
})->with(['loja', 'centro']);

it('US-FIN-102 · conserto do filtro por loja · 2', function (string $limite) {
    $da = ($this->limitada)($limite);
    [$daqui, $deLa] = ($this->contas)($limite, 'purchase');
    DB::table('fin_titulos')->whereIn('id', [$daqui, $deLa])->update(['aprovacao_status' => 'pendente']);
    foreach ([$daqui, $deLa] as $id) {
        $anexo[$id] = (int) DB::table('fin_titulo_anexos')->insertGetId(['business_id' => $this->biz, 'titulo_id' => $id, 'nome' => 'nota.pdf', 'path' => 'x/nota.pdf', 'mime' => 'application/pdf', 'tamanho_bytes' => 1,
            'hash_sha256' => hash('sha256', (string) $id), 'uploaded_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    // Todo endereço que leva o número de uma conta, também o que for criado depois.
    $passou = [];
    $n = 0;
    foreach (flRotas()->filter(fn ($r) => preg_match('~^financeiro/unificado/\{(id|tituloId)\}~', $r->uri())) as $r) {
        $url = '/'.strtr(preg_replace('/\{(id|tituloId)\}/', (string) $deLa, $r->uri()), ['{anexoId}' => (string) $anexo[$deLa]]);
        $s = $this->como($da)->call($r->methods()[0], $url, ['motivo' => 'teste', 'body' => 'teste'])->status();
        $s === 404 || $passou[] = "{$r->methods()[0]} {$r->uri()}: {$s}";
        $n++;
    }
    expect($passou)->toBe([])->and($n)->toBeGreaterThanOrEqual(18)
        ->and(DB::table('fin_titulo_anexos')->where('id', $anexo[$deLa])->whereNull('deleted_at')->exists())->toBeTrue()
        ->and(DB::table('fin_titulos')->where('id', $deLa)->value('aprovacao_status'))->toBe('pendente');
    // E o que é enviado: em lote, com uma conta de fora no meio, e na conciliação.
    $this->como($da)->post('/financeiro/unificado/bulk', ['action' => 'exportar_csv', 'ids' => [$daqui, $deLa]])->assertNotFound();
    $this->como($da)->post('/financeiro/conciliacao/1/match', ['titulos' => [['titulo_id' => $deLa]]])->assertNotFound();

    $this->como($da)->get("/financeiro/unificado/{$daqui}/anexos")->assertOk();
    expect(app(AprovacaoDePagamentoDoTitulo::class)->aprovarComo($this->biz, $deLa, $da)['encontrado'])->toBeFalse()
        ->and(app(AprovacaoDePagamentoDoTitulo::class)->aprovarComo($this->biz, $daqui, $da)['aprovado'])->toBeTrue();
    $this->como($this->eu)->get("/financeiro/unificado/{$deLa}/anexos")->assertOk();
    $this->como($this->eu)->post("/financeiro/unificado/{$deLa}/aprovar")->assertRedirect();
    expect(DB::table('fin_titulos')->where('id', $deLa)->value('aprovacao_status'))->toBe('aprovado');
})->with(['loja', 'centro']);

it('US-FIN-102 · conserto do filtro por loja · 3', function (string $limite) {
    // As telas que ela abre não leem conta sem o limite dela. Vale para a leitura nova que alguém puser numa delas.
    $da = ($this->limitada)($limite);
    [$daqui] = ($this->contas)($limite);
    $this->baixarTitulo($daqui, ['valor_baixa' => 10, 'conta_bancaria_id' => $this->conta]);
    $semLimite = [];
    $agora = null;
    flOuvir($limite, $semLimite, $agora);
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $abertas = 0;
    foreach (flRotas()->filter(fn ($r) => in_array('GET', $r->methods(), true) && ! str_contains($r->uri(), '{') && in_array(substr((string) $r->getName(), strlen('financeiro.')), SomaTodasAsLojas::DA_PESSOA, true)) as $r) {
        foreach (['', '?data_campo=pagamento&data_inicio=2031-04-01&data_fim=2031-04-30'] as $filtro) {
            $agora = null;
            $this->como($da);
            $agora = $r->uri().$filtro;
            $resposta = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao])->get("/{$r->uri()}{$filtro}");
            expect($resposta->status())->toBeLessThan(500);
            foreach (array_merge([], ...array_values($resposta->headers->get('X-Inertia') ? (array) $resposta->json('deferredProps') : [])) as $adiada) {
                $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Inertia-Partial-Component' => (string) $resposta->json('component'), 'X-Inertia-Partial-Data' => $adiada])->get("/{$r->uri()}{$filtro}");
            }
            $this->flushHeaders();
            $abertas++;
        }
    }
    $agora = null;
    expect(array_values(array_unique($semLimite)))->toBe([])->and($abertas)->toBeGreaterThan(20);
})->with(['loja', 'centro']);

it('US-FIN-102 · conserto do filtro por loja · 4', function (string $limite) {
    $da = ($this->limitada)($limite);
    [$daqui, $deLa] = ($this->contas)($limite);
    DB::table('fin_titulos')->whereIn('id', [$daqui, $deLa])->update(['vencimento' => '2031-04-10', 'categoria_id' => null, 'cliente_descricao' => 'Cliente FL']);

    // Aviso da manhã: a parte dela; para quem vê tudo, tudo.
    expect(AvisoDoDia::enviar($this->biz, (int) $da->id, '2031-04-15'))->toContain('100,00')->not->toContain('7.')
        ->and(AvisoDoDia::enviar($this->biz, (int) $this->eu->id, '2031-04-15'))->toContain('7.');

    // Conta repetida: a de fora não é citada.
    $igual = fn (float $valor, User $quem) => app(AjudaNoLancamento::class)->repetido($this->biz, 'receber', 'Cliente FL', $valor, '2031-04-10', $quem)['id'] ?? null;
    expect([$igual(100, $da), $igual(7777.77, $da), $igual(7777.77, $this->eu)])->toBe([$daqui, null, $deLa]);
    $plano = (int) DB::table('fin_planos_conta')->where('business_id', $this->biz)->value('id');
    if ($plano > 0) {
        foreach ([1, 2] as $_) {
            $outra = (int) $this->tituloDe($this->transacao('sell', 5, ['location_id' => $this->outraLoja]))->id;
            DB::table('fin_titulos')->where('id', $outra)->update(['cliente_descricao' => 'Só de lá FL', 'plano_conta_id' => $plano]);
        }
        $sugere = fn (User $quem) => app(AjudaNoLancamento::class)->categoria($this->biz, 'receber', 'Só de lá FL', $quem)['plano_conta_id'] ?? null;
        expect([$sugere($da), $sugere($this->eu)])->toBe([null, $plano]);
    }

    // Jana: a pergunta direta, o resumo do dia pedido na conversa e o retrato que alimenta as sugestões.
    $doResumo = fn (?int $quem) => collect((new BriefDiarioAgent(businessId: $this->biz, userId: $quem))->tools())->first(fn ($t) => $t instanceof InadimplenciaTool);
    $sabe = fn (InadimplenciaTool $t) => json_decode((string) $t->handle(new Pedido([])), true)['ok'];
    expect([$sabe($doResumo((int) $da->id)), $sabe($doResumo((int) $this->eu->id)), $sabe($doResumo(null))])->toBe([false, true, true])
        ->and((new BriefDiarioService($this->biz, (int) $da->id))->snapshot()['sources']['inadimplencia']['ok'])->toBeFalse()
        ->and((new BriefDiarioService($this->biz, (int) $this->eu->id))->snapshot()['sources']['inadimplencia']['ok'])->toBeTrue();

    // Quem pediu na conversa chega ao resumo e às sugestões.
    config(['copiloto.advisor_questions.enabled' => true]);
    BriefDiarioAgent::fake([str_repeat('Resumo fictício do dia. ', 10)]);
    $visto = [];
    app()->instance(ProximaPerguntaService::class, new class($visto) extends ProximaPerguntaService
    {
        public function __construct(private array &$visto)
        {
        }

        protected function gerarBlocoInternal(int $businessId, ?string $businessName): ?string
        {
            $this->visto[] = $this->snapshot($businessId)['sources']['inadimplencia']['ok'];

            return null;
        }
    });
    app(BriefDiarioChatTrigger::class)->gerar(new Conversa(['business_id' => $this->biz, 'user_id' => $da->id, 'titulo' => 'x', 'status' => 'ativa']));
    BriefDiarioAgent::assertPrompted(fn (AgentPrompt $p) => $p->agent instanceof BriefDiarioAgent && $p->agent->userId === (int) $da->id);
    expect($visto)->toBe([false]);

    // Caixa: com loja, os turnos dela; com centro marcado, os que ela abriu.
    $turno = fn (int $loja, int $quem) => (int) DB::table('cash_registers')->insertGetId(['business_id' => $this->biz, 'location_id' => $loja, 'user_id' => $quem, 'status' => 'close', 'closed_at' => now(), 'closing_amount' => 10, 'created_at' => now(), 'updated_at' => now()]);
    [$dela, $daLoja, $deFora] = [$turno($this->local, (int) $da->id), $turno($this->local, (int) $this->eu->id), $turno($this->outraLoja, (int) $this->eu->id)];
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $ve = array_column($this->como($da)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao])->get('/financeiro/caixa?limit=200')->assertOk()->json('props.caixas'), 'id');
    $this->flushHeaders();
    expect(in_array($dela, $ve, true))->toBeTrue()->and(in_array($daLoja, $ve, true))->toBe($limite === 'loja')->and(in_array($deFora, $ve, true))->toBeFalse();
    $this->como($da)->post("/financeiro/caixa/{$deFora}/lancar")->assertNotFound();

    // Painel da gestão: os cartões que somam por loja não servem para quem tem centro marcado.
    $cartoes = app(PainelDoDono::class)->permitidos($da);
    expect(in_array('dinheiro', $cartoes, true))->toBe($limite === 'loja')->and(in_array('mudou', $cartoes, true))->toBe($limite === 'loja');
})->with(['loja', 'centro']);

it('US-FIN-102 · conserto do filtro por loja · 5', function (string $limite) {
    // O aplicativo: o que abre sem número lê com o limite, e conta de fora não abre nem muda pelo número.
    // As permissões são fixas: com a de ver vendas, que pode ou não já existir no banco, a pessoa recebe a venda que abre (o fim deste caso).
    Permission::findOrCreate('direct_sell.view', 'web');
    $this->tudo = ['financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view', 'financeiro.contas_receber.baixar', 'financeiro.contas_pagar.pagar',
        'financeiro.relatorios.view', 'financeiro.titulo.aprovar', 'financeiro.lancamentos.create', 'dashboard.data'];
    $da = ($this->limitada)($limite);
    [$daqui, $deLa] = ($this->contas)($limite);
    $this->mock(App\Utils\ModuleUtil::class, fn ($m) => $m->makePartial()->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'financeiro_module'));
    Tests\Support\TokenPassport::chaves();
    $semLimite = [];
    $agora = null;
    flOuvir($limite, $semLimite, $agora);
    Laravel\Passport\Passport::actingAs($da, [], 'api');
    foreach (['financeiro', 'financeiro?situacao=a_receber', 'financeiro?situacao=recebido', 'financeiro/hoje', 'dashboard', 'inicio'] as $url) {
        $agora = $url;
        $this->getJson("/api/app/{$url}")->assertOk();
    }
    $agora = null;
    $passou = [];
    $tentar = function () use ($deLa, &$passou): void {
        $passou = [];
        foreach (collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/app/financeiro/lancamentos/{id}')) as $r) {
            $corpo = ['valor_pago' => 1, 'pago_em' => '2031-04-15', 'observacao' => 'teste', 'arquivo' => Illuminate\Http\UploadedFile::fake()->image('a.jpg')];
            $s = $this->json($r->methods()[0], '/'.str_replace('{id}', (string) $deLa, $r->uri()), $corpo, ['Idempotency-Key' => (string) Illuminate\Support\Str::uuid()])->status();
            in_array($s, [404, 403], true) || $passou[] = "{$r->methods()[0]} {$r->uri()}: {$s}";
        }
    };
    $tentar();
    expect(array_values(array_unique($semLimite)))->toBe([])->and($passou)->toBe([]);
    $this->getJson("/api/app/financeiro/lancamentos/{$daqui}")->assertOk();
    // Com a permissão de ver vendas, só o receber passa, e só para quem alcança a loja da venda.
    $da->givePermissionTo('direct_sell.view');
    Laravel\Passport\Passport::actingAs(User::findOrFail($da->id), [], 'api');
    $tentar();
    expect(array_map(fn ($x) => explode(':', $x)[0], $passou))->toBe($limite === 'loja' ? [] : ['POST api/app/financeiro/lancamentos/{id}/baixar']);
})->with(['loja', 'centro']);

it('US-FIN-102 · conserto do filtro por loja · 6', function () {
    $agora = [];
    foreach (['app', 'Modules'] as $raiz) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($raiz), FilesystemIterator::SKIP_DOTS)) as $f) {
            $p = str_replace('\\', '/', substr((string) $f, strlen(base_path()) + 1));
            if (! str_ends_with($p, '.php') || preg_match('~/(Tests|Database|Config|Resources|node_modules)/~', $p) || ! preg_match('/fin_titulo|Titulo/', $s = (string) file_get_contents((string) $f))) {
                continue;
            }
            $codigo = implode('', array_map(fn ($t) => is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t, token_get_all($s)));
            $n = preg_match_all('/\bfin_titulo(?:s|_baixas|_anexos|_comments|_lembretes)\b(?=[\'" ])|\bTitulo(?:Baixa|Anexo|Comment)?::(?:query|where\w*|with\w*|find\w*|select|lockForUpdate|join|count|all)\b/', $codigo);
            $n > 0 && $agora[$p] = $n;
        }
    }
    $conhecidas = require __DIR__.'/../Support/leituras-de-contas.php';
    // A leitura de uma tela da empresa inteira só é conhecida enquanto toda rota dela leva a trava.
    foreach (require __DIR__.'/../Support/leituras-fechadas.php' as $arquivo => [$quantas, $trava, $controller, $semConta]) {
        $rotas = array_filter(Route::getRoutes()->getRoutes(), fn ($r) => str_starts_with($r->getActionName(), $controller.'@') && ! in_array($r->getName(), $semConta, true));
        $abertas = array_values(array_map(fn ($r) => $r->uri(), array_filter($rotas, fn ($r) => ! in_array($trava, $r->gatherMiddleware(), true))));
        expect($rotas)->not->toBeEmpty()->and([$controller, $abertas])->toBe([$controller, []]);
        $conhecidas[$arquivo] = $quantas;
    }
    $novas = array_filter($agora, fn (int $n, string $p) => $n > ($conhecidas[$p] ?? 0), ARRAY_FILTER_USE_BOTH);
    $oQueFazer = "Leitura nova de contas do Financeiro:\n".implode("\n", array_map(fn (string $p) => "  {$p}: tem {$novas[$p]}, conhecidas ".($conhecidas[$p] ?? 0), array_keys($novas))).<<<'TXT'


        Quem só vê parte das contas pode acabar vendo a mais por ela. Decida:
        1. Alguém vê o resultado (tela, arquivo, aplicativo, resposta da IA): limite a leitura com ContasDaPessoa::limitar($q, $empresa),
           ou com ContasDaLoja::limitar / restricao dentro do Financeiro, e acrescente o teste com PessoaLimitada::TIPOS.
        2. O número só faz sentido somando a empresa inteira: feche o endereço com o middleware SoComTodasAsContas (no Financeiro, SomaTodasAsLojas)
           e escreva o arquivo em Modules/Financeiro/Tests/Support/leituras-fechadas.php.
        3. É conta do sistema, sem ninguém olhando (rotina, cálculo, conferência): não precisa de limite.
        Depois de decidir, e só então, acerte o número do arquivo em Modules/Financeiro/Tests/Support/leituras-de-contas.php.
        TXT;
    expect(count($agora))->toBeGreaterThan(150)->and($novas)->toBe([], $oQueFazer);
});
