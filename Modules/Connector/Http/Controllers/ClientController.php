<?php

namespace Modules\Connector\Http\Controllers;

use App\Business;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use App\Services\Acesso\RegrasDaCredencial;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Laravel\Passport\Passport;
use Modules\Connector\Console\Commands\ConnectorHealthCommand;
use Modules\Connector\Http\Requests\StoreOauthClientRequest;
use Modules\Connector\Services\WebhookSaida\PainelWebhooks;

class ClientController extends Controller
{
    public function __construct(Util $util)
    {
        $this->util = $util;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Inertia\Response
     */
    public function index()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        $is_demo = (config('app.env') == 'demo');

        $business_id = request()->session()->get('user.business_id');
        // CONN-O2b · [W] D6: o segredo NAO sai do banco para a lista — a coluna nem e
        // selecionada. O valor guardado nao muda (sem hash, sem rotacao): o WR Comercial
        // em campo continua autenticando.
        // CONN-O3: eager de proposito (nao Inertia::defer) — a lista e o conteudo da tela,
        // tem poucas linhas por negocio, e a credencial recem-criada vem do flash, que so
        // existe nesta requisicao.
        $clients = $is_demo ? collect() : Passport::client()
                    ->join('users as u', 'oauth_clients.user_id', '=', 'u.id')
                    ->where('u.business_id', $business_id)
                    ->where('oauth_clients.password_client', 1)
                    ->select([
                        'oauth_clients.id',
                        'oauth_clients.name',
                        'oauth_clients.created_at',
                        'u.first_name as user_name',
                    ])
                    ->selectSub(function ($q) {
                        // tokens ativos e tocados nas ultimas 24 h (UC-CONN-03)
                        $q->from('oauth_access_tokens')->selectRaw('count(*)')
                            ->whereColumn('oauth_access_tokens.client_id', 'oauth_clients.id')
                            ->where('oauth_access_tokens.revoked', 0)
                            ->where(fn ($w) => $w->whereNull('oauth_access_tokens.expires_at')->orWhere('oauth_access_tokens.expires_at', '>', now()))
                            ->where('oauth_access_tokens.updated_at', '>=', now()->subDay());
                    }, 'active_tokens_24h')
                    ->orderBy('oauth_clients.id')
                    ->get();
        $uso = $this->usoPorCredencial($clients->pluck('id')->map(fn ($id) => (int) $id)->all());
        $quemUsa = $this->quemUsa($clients->pluck('id')->map(fn ($id) => (int) $id)->all(), (int) $business_id);
        $clients = $clients->map(fn ($c) => [
                        'id' => (int) $c->id,
                        'name' => (string) $c->name,
                        'user_name' => (string) $c->getAttribute('user_name'),
                        'created_at' => optional($c->created_at)->toDateString(),
                        'active_tokens_24h' => (int) $c->getAttribute('active_tokens_24h'),
                        'regras' => app(RegrasDaCredencial::class)->de((int) $c->id),
                        'uso' => $uso[(int) $c->id] ?? null,
                    ] + ($quemUsa[(int) $c->id] ?? ['tokens' => [], 'tokens_resto' => 0]))->values();

        // CONN-O3 PR-b · aba Documentacao: o catalogo e LIDO das rotas registradas (nada
        // escrito a mao), entao o KPI e o catalogo contam o mesmo conjunto (UC-CONN-19).
        $endpoints = collect(Route::getRoutes())
            ->filter(fn ($r) => str_starts_with($r->uri(), 'connector/api/'))
            ->map(function ($r) {
                [$classe, $metodo] = array_pad(explode('@', $r->getActionName(), 2), 2, null);

                return [
                    'metodos' => implode('·', array_values(array_diff($r->methods(), ['HEAD']))),
                    'rota' => substr($r->uri(), strlen('connector/api/')),
                    'acao' => class_basename($classe).($metodo ? '@'.$metodo : ''),
                ];
            })->values();

        return Inertia::render('Api/Index', [
            'clients' => $clients,
            'is_demo' => $is_demo,
            'areas' => collect(RegrasDaCredencial::AREAS)->map(fn ($a, $k) => ['chave' => $k, 'titulo' => $a['titulo']])->values(),
            'endpoints_count' => $endpoints->count(),
            'endpoints' => $endpoints,
            // Aba Modulo: so o que se mede daqui (UC-CONN-23). Instalar/atualizar/desinstalar
            // ficam nas confirmacoes do InstallController (GET sem efeito, acao no POST).
            'modulo' => [
                'instalado' => (bool) (new ModuleUtil())->isModuleInstalled('Connector'),
                'versao' => (string) config('connector.module_version', '2.0'),
                'migracoes' => count(glob(module_path('Connector', 'Database/Migrations/*.php')) ?: []),
            ],
            // Aba Saude (thread 08): historico publicado pelo connector:health, 14 dias. Numeros de
            // TODOS os negocios — a tela ja e so de superadmin (abort 403 acima). Le um arquivo
            // pequeno do storage, por isso eager.
            'saude' => ConnectorHealthCommand::historico(),
            // Unica vez que o segredo sai: o flash da criacao, lido aqui e descartado.
            'credencial' => $is_demo ? null : session('connector_credencial'),
            // Aba Webhooks (US-CONN-021): destinos e avisos da empresa da sessao. Eager como os
            // clients: poucas linhas, consultas com indice.
            'webhooks' => $is_demo ? ['destinos' => [], 'avisos' => []] : app(PainelWebhooks::class)->daEmpresa((int) $business_id, ...PainelWebhooks::pedido(request())),
            'webhook_eventos' => app(PainelWebhooks::class)->eventos(),
            'empresa' => ['id' => (int) $business_id, 'nome' => (string) Business::whereKey($business_id)->value('name')],
            // Unica vez que o segredo sai. Closure + pull: so gasta quando a tela pede a prop. Como flash, a
            // recarga parcial de outra coisa (ex.: resposta aos cookies) o consumia e a pessoa nunca o via.
            'webhook_segredo' => $is_demo ? null : fn () => session()->pull('connector_webhook_segredo'),
        ]);
    }

    /**
     * Chamadas e erros de cada credencial nos ultimos 30 dias, com o erro mais recente.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{chamadas: int, erros: int, ultimo_erro: ?string}>
     */
    private function usoPorCredencial(array $ids): array
    {
        if ($ids === [] || ! \Illuminate\Support\Facades\Schema::hasTable('licenca_log')) {
            return [];
        }
        $do = fn () => DB::table('licenca_log')->whereIn('client_id', array_map('strval', $ids))->where('created_at', '>=', now()->subDays(30))->whereNotNull('http_status');
        // Só o último erro de cada uma: trazer todos os do mês pesava a tela.
        $erros = DB::table('licenca_log')->whereIn('id', $do()->where('http_status', '>=', 400)->groupBy('client_id')->selectRaw('MAX(id)'))
            ->get(['client_id', 'endpoint', 'http_status', 'created_at'])->keyBy('client_id');

        return $do()->groupBy('client_id')->selectRaw('client_id, COUNT(*) as n, SUM(http_status >= 400) as erros')->get()
            ->mapWithKeys(fn ($l) => [(int) $l->client_id => ['chamadas' => (int) $l->n, 'erros' => (int) $l->erros,
                'ultimo_erro' => ($e = $erros[$l->client_id] ?? null) ? $e->http_status.' em '.preg_replace('~^connector/api/~', '', (string) $e->endpoint).', '.date('d/m H:i', strtotime((string) $e->created_at)) : null]])->all();
    }

    /**
     * CONN-O4: nao ha formulario proprio — criar e um Dialog do painel. A view
     * `connector::create` nunca existiu e o link antigo do menu dava 500 (UC-CONN-15).
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function create()
    {
        return redirect()->action([self::class, 'index']);
    }

    /**
     * Store a newly created resource in storage.
     *
     * D8.c Wave 17: validation + authorization superadmin extraídas
     * pra StoreOauthClientRequest (fail-secure 403 antes do controller).
     *
     * @return Response
     */
    public function store(StoreOauthClientRequest $request)
    {
        try {
            $segredo = Str::random(40);

            $client = Passport::client()->forceFill([
                'user_id' => auth()->user()->id,
                'name' => $request->input('name'),
                'secret' => $segredo,
                'redirect' => 'http://localhost',
                'personal_access_client' => 0,
                'password_client' => 1,
                'revoked' => false,
            ]);

            $client->save();

            $this->auditar($client, 'connector_client_created');

            // CONN-O2b/O3: unica vez que o segredo aparece — num flash proprio, lido uma vez
            // pela lista (bloco copiavel) e descartado pela sessao. Fora do status.msg porque
            // esse vira toast e some sozinho. Nunca no log nem na auditoria.
            session()->flash('connector_credencial', [
                'id' => $client->id,
                'name' => $client->name,
                'secret' => $segredo,
            ]);
            $output = ['success' => true, 'msg' => __('lang_v1.added_success')];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => false,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()->back()->with('status', $output);
    }

    /**
     * Nao ha tela de detalhe nem de edicao: o painel e o Inertia `Api/Index`. As views
     * `connector::show`/`connector::edit` nunca existiram e o GET dava 500; com APP_DEBUG a
     * pagina de erro chegou a despejar o log de queries com o segredo no binding (medido no
     * CI em 2026-10-01). Mesmo destino do create(): volta pro painel, sem ler o client.
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function show($id)
    {
        return redirect()->action([self::class, 'index']);
    }

    /**
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function edit($id)
    {
        return redirect()->action([self::class, 'index']);
    }

    /**
     * O que a credencial pode: só ler, áreas, redes, ritmo e validade.
     *
     * @param  Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, $id)
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $client = $this->clientDoNegocio($business_id, (int) $id);
        $this->recusarDesktop((int) $client->id);
        $regras = $request->validate([
            'so_leitura' => 'required|boolean',
            'areas' => 'present|array', 'areas.*' => ['string', Rule::in(array_keys(RegrasDaCredencial::AREAS))],
            'redes' => 'present|array|max:20', 'redes.*' => ['string', 'max:49', 'regex:#^[0-9a-fA-F:.]+(/\d{1,3})?$#'],
            'por_minuto' => 'nullable|integer|between:1,120',
            'vale_ate' => 'nullable|date_format:Y-m-d|after:today',
        ], ['redes.*.regex' => 'Informe um endereço de rede válido, como 200.10.5.7.', 'vale_ate.after' => 'A data precisa ser depois de hoje.']);
        $regras['vale_ate'] = ! empty($regras['vale_ate']) ? $regras['vale_ate'].' 23:59:59' : null;

        app(RegrasDaCredencial::class)->salvar((int) $client->id, $business_id, $regras);
        $this->auditar($client, 'connector_client_rules_changed', ['regras' => $regras]);

        return redirect()->back()->with('status', ['success' => true, 'msg' => 'Regras da credencial salvas.']);
    }

    /**
     * Troca sem parar a integração: nasce uma credencial com as mesmas regras e a antiga segue valendo
     * pelos dias pedidos. O segredo novo aparece uma vez, como na criação.
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function trocar(Request $request, $id)
    {
        $business_id = (int) $request->session()->get('user.business_id');
        $antiga = $this->clientDoNegocio($business_id, (int) $id);
        $this->recusarDesktop((int) $antiga->id);
        $dias = (int) $request->validate(['dias' => 'required|integer|between:1,30'])['dias'];

        DB::transaction(function () use ($antiga, $business_id, $dias) {
            $regras = app(RegrasDaCredencial::class);
            $segredo = Str::random(40);
            $nova = Passport::client()->forceFill([
                'user_id' => auth()->user()->id, 'name' => $antiga->name, 'secret' => $segredo, 'redirect' => 'http://localhost',
                'personal_access_client' => 0, 'password_client' => 1, 'revoked' => false,
            ]);
            $nova->save();
            if ($atuais = $regras->de((int) $antiga->id)) {
                $regras->salvar((int) $nova->id, $business_id, $atuais);
            }
            $regras->salvar((int) $antiga->id, $business_id, ['vale_ate' => now()->addDays($dias)->toDateTimeString()]);
            $this->auditar($nova, 'connector_client_rotated', ['client_antigo' => $antiga->id, 'antigo_vale_dias' => $dias]);
            session()->flash('connector_credencial', ['id' => $nova->id, 'name' => $nova->name, 'secret' => $segredo]);
        });

        return redirect()->back()->with('status', ['success' => true, 'msg' => "Credencial nova criada. A antiga vale por mais {$dias} dias."]);
    }

    /** Só superadmin, e só credencial cujo dono é do negócio da sessão. */
    private function clientDoNegocio(int $business_id, int $id): \Laravel\Passport\Client
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        return Passport::client()->newQuery()
            ->join('users as u', 'oauth_clients.user_id', '=', 'u.id')
            ->where('u.business_id', $business_id)
            ->where('oauth_clients.id', $id)
            ->select('oauth_clients.id', 'oauth_clients.name')
            ->firstOrFail();
    }

    /** O desktop instalado no cliente não pode ser alterado: a credencial dele não recebe regra nem prazo. */
    private function recusarDesktop(int $clientId): void
    {
        $central = array_map('intval', (array) config('connector.delphi_master_user_ids', []));
        $doDesktop = in_array($clientId, (array) config('connector.desktop_client_ids'), true)
            || ($central !== [] && DB::table('oauth_access_tokens')->where('client_id', $clientId)->whereIn('user_id', $central)->exists());
        abort_if($doDesktop,
            422, 'Esta é a credencial do programa instalado nos clientes. Ela não recebe regra nem prazo.');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return Response
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        // Multi-tenant: o client so e encontrado se o dono (users.business_id) for do
        // negocio da sessao. Fora disso, nada e revogado nem apagado (UC-CONN-11).
        $client = Passport::client()
                        ->join('users as u', 'oauth_clients.user_id', '=', 'u.id')
                        ->where('u.business_id', $business_id)
                        ->where('oauth_clients.id', $id)
                        ->select('oauth_clients.id', 'oauth_clients.name')
                        ->first();

        $output = ['success' => false,
            'msg' => __('messages.something_went_wrong'),
        ];

        if ($client !== null) {
            $output = $this->excluirRevogando($client);
        }

        return redirect()->back()->with('status', $output);
    }

    /**
     * @return array<string, mixed>
     */
    private function excluirRevogando($client): array
    {
        // CONN-O2 · [W] D2: excluir revoga em cadeia, na mesma transacao. Sem isso os
        // tokens ja emitidos com o client valiam ate expires_at (UC-CONN-12).
        $revogados = DB::transaction(function () use ($client) {
            $revogados = DB::table('oauth_access_tokens')
                ->where('client_id', $client->id)
                ->where('revoked', 0)
                ->update(['revoked' => 1, 'updated_at' => now()]);

            DB::table('oauth_refresh_tokens')
                ->whereIn('access_token_id', function ($q) use ($client) {
                    $q->select('id')->from('oauth_access_tokens')->where('client_id', $client->id);
                })
                ->where('revoked', 0)
                ->update(['revoked' => 1]);

            DB::table('oauth_clients')->where('id', $client->id)->delete();
            app(RegrasDaCredencial::class)->esquecer((int) $client->id);

            return $revogados;
        });

        $this->auditar($client, 'connector_client_deleted', ['revoked_tokens' => $revogados]);

        return ['success' => true,
            'msg' => __('lang_v1.deleted_success'),
            'revoked_tokens' => $revogados,
        ];
    }

    /**
     * CONN-O7 · quem tem acesso aberto com cada client: tokens nao revogados e nao vencidos,
     * do mais recente ao mais antigo, top 5 + contagem do resto (UC-CONN-21).
     * Tier 0: o usuario do token tambem tem de ser do negocio da sessao. Client de senha
     * aceita login de qualquer usuario; uso por outro negocio nunca aparece aqui.
     * `last_used_at` e o updated_at do token, o mesmo sinal da coluna "Tokens 24 h".
     *
     * @param  array<int, int>  $clientIds
     * @return array<int, array{tokens: array<int, array<string, ?string>>, tokens_resto: int}>
     */
    private function quemUsa(array $clientIds, int $business_id): array
    {
        if ($clientIds === []) {
            return [];
        }

        return DB::table('oauth_access_tokens as t')
            ->join('users as u', 't.user_id', '=', 'u.id')
            ->where('u.business_id', $business_id)
            ->whereIn('t.client_id', $clientIds)
            ->where('t.revoked', 0)
            ->where(fn ($w) => $w->whereNull('t.expires_at')->orWhere('t.expires_at', '>', now()))
            ->orderByDesc('t.updated_at')
            ->get(['t.client_id', 't.updated_at', 't.expires_at', 'u.first_name', 'u.last_name'])
            ->groupBy('client_id')
            ->mapWithKeys(fn ($linhas, $clientId) => [(int) $clientId => [
                'tokens' => $linhas->take(5)->map(fn ($t) => [
                    'user_name' => trim($t->first_name.' '.$t->last_name),
                    'last_used_at' => $t->updated_at,
                    'expires_at' => $t->expires_at,
                ])->values()->all(),
                'tokens_resto' => max(0, $linhas->count() - 5),
            ]])
            ->all();
    }

    /**
     * Auditoria de criar/excluir credencial: client_id + nome, NUNCA o segredo.
     * Falha de log nao desfaz a acao ja feita.
     */
    private function auditar($client, string $acao, array $extra = []): void
    {
        try {
            app(Util::class)->activityLog(
                $client,
                $acao,
                null,
                array_merge(['client_id' => $client->id, 'name' => $client->name], $extra),
                false,
                request()->session()->get('user.business_id')
            );
        } catch (\Throwable $e) {
            \Log::warning('Connector: auditoria do client '.$client->id.' falhou: '.$e->getMessage());
        }
    }
}
