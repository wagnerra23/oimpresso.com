<?php

namespace Modules\Superadmin\Http\Controllers;

use App\System;
use App\Util\OtelHelper;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Modules\Superadmin\Http\Requests\StorePackageRequest;
use Modules\Superadmin\Http\Requests\UpdatePackageRequest;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Support\RedactsPiiInLogs;

class PackagesController extends Controller
{
    use RedactsPiiInLogs;

    /**
     * All Utils instance.
     */
    protected $businessUtil;

    protected $moduleUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(BusinessUtil $businessUtil, ModuleUtil $moduleUtil)
    {
        $this->businessUtil = $businessUtil;
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Grade comercial (`GET /superadmin/packages`) — onda SA-O4c.
     *
     * Era `superadmin::packages.index` (Blade/AdminLTE, tabela) e passou a Inertia. Desde
     * 2026-12-22 é uma LISTA agrupada (pacotes e contratos de cliente) com o detalhe ao lado,
     * por decisão [W]: em cards, os 87 pacotes da produção não cabiam na leitura.
     *
     * SUPERADMIN: `packages` é catálogo GLOBAL (a tabela não tem `business_id` e nunca terá) —
     * cross-tenant intencional, ADR 0093 §exceções.
     *
     * ⚠️ Esta onda é LEITURA. `store`/`update`/`destroy` não foram tocados, e o FormDrawer do
     * F1 (UC-SA-010/011) é a SA-O4d: ele escreve `price`, e o §"CÁLCULO DE VALOR ou ESTOQUE"
     * das proibicoes exige prova por 2 caminhos + antes→depois com [W] antes de aplicar. O
     * pré-flight desta onda mediu 3 achados no backend — estão no RUNBOOK §5, não consertados.
     *
     * @see memory/requisitos/Superadmin/RUNBOOK-pacotes.md
     */
    public function index(Request $request): InertiaResponse
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        // Thread Superadmin 02-04 (03): o formulário de pacote é drawer da grade, ESTADO da tela —
        // `?pacote=novo` cria, `?pacote=<id>` edita. As opções só são montadas com o drawer aberto.
        $alvo = $request->input('pacote');
        $editando = $alvo === 'novo' ? 'novo' : ((int) $alvo > 0 ? (int) $alvo : null);

        return OtelHelper::spanBiz('superadmin.pacotes.index', function () use ($editando) {
            return Inertia::render('superadmin/Pacotes/Index', [
                'pacotes' => Inertia::defer(fn () => $this->pacotesPayload()),
                'editando' => $editando,
                'formPacote' => Inertia::defer(fn () => $editando !== null ? $this->formPacotePayload($editando) : null),
            ]);
        }, ['component' => 'superadmin.pacotes.index']);
    }

    /**
     * Catálogo inteiro, um item por pacote.
     *
     * Sem paginação de propósito: a grade comercial é curta por natureza (é o que a empresa
     * vende) e o valor da tela é comparar os pacotes LADO A LADO. Paginar um catálogo de meia
     * dúzia de itens só esconderia a comparação.
     *
     * @return array<int, array<string, mixed>>
     */
    private function pacotesPayload(): array
    {
        // Assinantes por pacote em UMA consulta, não uma por card: esta tela sempre lista o
        // catálogo inteiro, então contar por card seria N+1 garantido.
        //
        // A contagem é de assinaturas VIVAS OU HISTÓRICAS, não só vigentes: pacote com contrato
        // antigo apontando pra ele não pode ser excluído sem migrar, e é justamente a fila
        // histórica que prova isso.
        $assinantes = DB::table('subscriptions')
            ->whereNull('deleted_at')
            ->selectRaw('package_id, COUNT(*) AS total')
            ->groupBy('package_id')
            ->pluck('total', 'package_id');

        // Nome legível de cada módulo liberável, vindo dos DataControllers dos módulos
        // (`superadmin_package`). Sem isso o card mostraria a chave crua (`fiscal_module`).
        $rotulos = [];
        foreach ($this->moduleUtil->getModuleData('superadmin_package') as $grupo) {
            foreach ($grupo as $detalhe) {
                if (isset($detalhe['name'], $detalhe['label'])) {
                    $rotulos[$detalhe['name']] = $detalhe['label'];
                }
            }
        }

        return Package::orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (Package $p) use ($assinantes, $rotulos) {
                $permissoes = (array) ($p->custom_permissions ?? []);
                $ligados = collect($permissoes)->filter(fn ($v) => ! empty($v))->keys();

                return [
                    'id' => (int) $p->id,
                    'nome' => (string) $p->name,
                    'descricao' => (string) ($p->description ?? ''),
                    // Número puro: quem formata moeda é a tela. Nenhum literal em R$ no back.
                    'preco' => (float) $p->price,
                    'intervalo' => (string) $p->interval,
                    'intervalo_count' => (int) $p->interval_count,
                    'trial_dias' => (int) $p->trial_days,
                    // Os 4 limites vão CRUS. `0` = ilimitado (convenção do UltimatePOS, está no
                    // COMMENT da coluna) — quem escreve "ilimitado" é a tela, porque é ela que
                    // conhece o plural PT-BR. Traduzir aqui devolveria string onde a tela
                    // precisa de número pra decidir.
                    'locais' => (int) $p->location_count,
                    'usuarios' => (int) $p->user_count,
                    'produtos' => (int) $p->product_count,
                    'faturas' => (int) $p->invoice_count,
                    'ativo' => (bool) $p->is_active,
                    'privado' => (bool) $p->is_private,
                    'avulso' => (bool) $p->is_one_time,
                    // Só as chaves LIGADAS, já com rótulo humano. Chave sem rótulo conhecido
                    // cai no próprio nome — some da tela seria pior que aparecer feio.
                    'modulos' => $ligados->map(fn ($k) => (string) ($rotulos[$k] ?? $k))->values()->all(),
                    // A chave de cada item de `modulos`, na mesma ordem: a tela separa por área e
                    // reconhece contrato igual por ela, porque rótulo muda de texto.
                    'modulo_chaves' => $ligados->map(fn ($k) => (string) $k)->values()->all(),
                    'assinantes' => (int) ($assinantes[$p->id] ?? 0),
                ];
            })
            ->all();
    }

    /**
     * Dados do drawer de pacote: os valores do pacote (edição) e o catálogo de módulos liberáveis.
     * É o que as Blades `packages.create`/`packages.edit` montavam: o catálogo vem do
     * `getModuleData('superadmin_package')` — sem argumento ao criar, com `true` ao editar,
     * exatamente como cada Blade fazia.
     *
     * O preço vai como NÚMERO; a tela formata e devolve com ponto e 2 casas, e o servidor lê pelo
     * `num_uf` nos dois caminhos (decisão [W] 2026-10-05, RUNBOOK-pacotes §5.1).
     *
     * @param  'novo'|int  $editando
     * @return array<string, mixed>|null  null quando o id não existe
     */
    private function formPacotePayload($editando): ?array
    {
        $pacote = null;
        if ($editando !== 'novo') {
            $p = Package::find($editando);
            if ($p === null) {
                return null;
            }
            $pacote = [
                'id' => (int) $p->id,
                'name' => (string) $p->name,
                'description' => (string) ($p->description ?? ''),
                'price' => (float) $p->price,
                'interval' => (string) $p->interval,
                'interval_count' => (int) $p->interval_count,
                'trial_days' => (int) $p->trial_days,
                'location_count' => (int) $p->location_count,
                'user_count' => (int) $p->user_count,
                'product_count' => (int) $p->product_count,
                'invoice_count' => (int) $p->invoice_count,
                'sort_order' => (int) $p->sort_order,
                'is_active' => (bool) $p->is_active,
                'is_private' => (bool) $p->is_private,
                'is_one_time' => (bool) $p->is_one_time,
                'enable_custom_link' => (bool) $p->enable_custom_link,
                'custom_link' => (string) ($p->custom_link ?? ''),
                'custom_link_text' => (string) ($p->custom_link_text ?? ''),
                'custom_permissions' => (array) ($p->custom_permissions ?? []),
                'assinantes' => (int) DB::table('subscriptions')->where('package_id', $p->id)->whereNull('deleted_at')->count(),
            ];
        }

        $catalogo = $editando === 'novo'
            ? $this->moduleUtil->getModuleData('superadmin_package')
            : $this->moduleUtil->getModuleData('superadmin_package', true);

        $modulos = [];
        foreach ($catalogo as $modulo => $itens) {
            foreach ((array) $itens as $item) {
                if (empty($item['name'])) {
                    continue;
                }
                $modulos[] = [
                    'modulo' => (string) $modulo,
                    'nome' => (string) $item['name'],
                    'rotulo' => (string) ($item['label'] ?? $item['name']),
                    'padrao' => ! empty($item['default']),
                    // Sem `field_type` a Blade desenhava checkbox; com ele, campo de texto.
                    'tipo' => isset($item['field_type']) ? 'texto' : 'liga',
                ];
            }
        }

        return [
            'pacote' => $pacote,
            'modulos' => $modulos,
        ];
    }

    /**
     * Criar é o drawer da grade (`?pacote=novo`) — thread Superadmin 03.
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function create()
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        return redirect()->action([self::class, 'index'], ['pacote' => 'novo']);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  StorePackageRequest  $request
     * @return Response
     */
    public function store(StorePackageRequest $request)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $input = $request->only(['name', 'description', 'location_count', 'user_count', 'product_count', 'invoice_count', 'interval', 'interval_count', 'trial_days', 'price', 'sort_order', 'is_active', 'custom_permissions', 'is_private', 'is_one_time', 'enable_custom_link', 'custom_link',
                'custom_link_text', ]);

            $currency = System::getCurrency();

            $input['price'] = $this->businessUtil->num_uf($input['price'], $currency);
            $input['is_active'] = empty($input['is_active']) ? 0 : 1;
            $input['created_by'] = $request->session()->get('user.id');

            $input['is_private'] = empty($input['is_private']) ? 0 : 1;
            $input['is_one_time'] = empty($input['is_one_time']) ? 0 : 1;
            $input['enable_custom_link'] = empty($input['enable_custom_link']) ? 0 : 1;

            $input['custom_link'] = empty($input['enable_custom_link']) ? '' : $input['custom_link'];
            $input['custom_link_text'] = empty($input['enable_custom_link']) ? '' : $input['custom_link_text'];

            $package = new Package;
            $package->fill($input);
            $package->save();

            $output = ['success' => 1, 'msg' => __('lang_v1.success')];
        } catch (\Exception $e) {
            // LGPD D7.a — exception->getMessage() pode conter PII cross-tenant
            $this->logEmergencyRedacted($e, 'PackagesController');

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()
            ->action([\Modules\Superadmin\Http\Controllers\PackagesController::class, 'index'])
            ->with('status', $output);
    }

    /**
     * Show the specified resource.
     *
     * @return Response
     */
    public function show()
    {
        return view('superadmin::show');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function edit($id)
    {
        // A Blade não checava permissão aqui; o drawer exige `superadmin` como o resto da tela.
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        // Editar é o drawer da grade (`?pacote=<id>`) — thread Superadmin 03.
        return redirect()->action([self::class, 'index'], ['pacote' => (int) $id]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  UpdatePackageRequest  $request
     * @return Response
     */
    public function update(UpdatePackageRequest $request, $id)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        // TIER 0 / ADR 0093 — por que NAO ha filtro de `business_id` aqui.
        //
        // Este endpoint e CROSS-TENANT POR DESENHO: `Package` e a grade comercial do SaaS,
        // compartilhada por N businesses, e `Subscription` liga pacote a business — filtrar
        // por tenant aqui tornaria a tela de pacotes do superadmin incapaz de fazer o que
        // ela existe pra fazer.
        //
        // Nenhum dos dois models tem `BusinessScope` global (`Package` nao menciona
        // `business_id`; `Subscription` carrega a COLUNA `business_id`, que e o vinculo, nao
        // um escopo). Logo nao ha `withoutGlobalScope` a declarar — nao existe escopo pra
        // remover.
        //
        // A defesa e o `can('superadmin')` acima, que aborta 403 antes de qualquer query.
        //
        // ATENCAO a quem for "resolver" isto: este comentario NAO satisfaz o
        // `NoMissingTenantScopeRule`, e eu tentei. O `serializeMethodBody()` daquela regra
        // percorre a AST e coleta so literais de string, nomes de variavel, identificadores
        // e nomes de classe — COMENTARIO NAO EXISTE NA AST. O docblock da regra fala em
        // "comentario explicito", mas a implementacao nao le comentario nenhum.
        //
        // A violacao segue registrada no `phpstan-baseline.neon` (com a contagem de queries
        // deste metodo). Este texto existe para o LEITOR, nao para o linter: ele responde a
        // pergunta que a regra levanta e que ninguem conseguiria responder sozinho.
        //
        // Resolver de verdade exigiria `withoutGlobalScope(BusinessScope::class)` — que aqui
        // seria MENTIRA, porque nao ha escopo pra remover. Colocar a string so pra calar o
        // linter e pior que a divida: silencia a regra sem mudar nada.

        try {
            $packages_details = $request->only(['name', 'id', 'description', 'location_count', 'user_count', 'product_count', 'invoice_count', 'interval', 'interval_count', 'trial_days', 'price', 'sort_order', 'is_active', 'custom_permissions', 'is_private', 'is_one_time', 'enable_custom_link', 'custom_link', 'custom_link_text']);

            // Decisão [W] 2026-10-05 (RUNBOOK-pacotes §5.1): o preço passa pelo MESMO parser do
            // store(). Antes o update gravava o texto cru, e "49,90" virava 49 ou erro.
            if (array_key_exists('price', $packages_details)) {
                $packages_details['price'] = $this->businessUtil->num_uf($packages_details['price'], System::getCurrency());
            }

            $packages_details['is_active'] = empty($packages_details['is_active']) ? 0 : 1;
            $packages_details['custom_permissions'] = empty($packages_details['custom_permissions']) ? null : $packages_details['custom_permissions'];

            $packages_details['is_private'] = empty($packages_details['is_private']) ? 0 : 1;
            $packages_details['is_one_time'] = empty($packages_details['is_one_time']) ? 0 : 1;
            $packages_details['enable_custom_link'] = empty($packages_details['enable_custom_link']) ? 0 : 1;
            $packages_details['custom_link'] = empty($packages_details['enable_custom_link']) ? '' : $packages_details['custom_link'];
            $packages_details['custom_link_text'] = empty($packages_details['enable_custom_link']) ? '' : $packages_details['custom_link_text'];

            $package = Package::where('id', $id)
                            ->first();

            // ── PRESERVACAO DE CHAVE NAO-RENDERIZAVEL ────────────────────────────────
            // O formulario so consegue expressar o que `getModuleData('superadmin_package')`
            // devolve (mesma fonte do `edit()` acima). Chave fora desse catalogo NAO vira
            // checkbox, logo NAO volta no POST — e, como o `only()` acima SUBSTITUI o array
            // inteiro, ela sumia em silencio no primeiro Salvar.
            //
            // Medido em producao 2026-08-26, pacote 1: 13 chaves gravadas, 8 marcaveis na
            // tela, 5 perdidas ao salvar (`chat_`, `crm_`, `help_`, `jana_`, `project_`).
            // `crm_module` e lido em 91 pontos, incl. o login de `user_customer`.
            //
            // A regra: o catalogo define o que a UI PODE dizer. Dentro dele, o checkbox
            // manda (desmarcar continua REVOGANDO). Fora dele, preserva-se — porque a UI
            // nao tem como expressar aquela chave, nem para manter nem para tirar.
            $renderable = [];
            foreach ($this->moduleUtil->getModuleData('superadmin_package', true) as $items) {
                foreach ((array) $items as $item) {
                    if (! empty($item['name'])) {
                        $renderable[$item['name']] = true;
                    }
                }
            }

            $submitted = (array) ($packages_details['custom_permissions'] ?? []);
            $preserved = array_diff_key((array) ($package->custom_permissions ?? []), $renderable);
            $merged = $submitted + $preserved;
            $packages_details['custom_permissions'] = empty($merged) ? null : $merged;

            $package->fill($packages_details);
            $package->save();

            if (! empty($request->input('update_subscriptions'))) {
                $package_details = [
                    'location_count' => $package->location_count,
                    'user_count' => $package->user_count,
                    'product_count' => $package->product_count,
                    'invoice_count' => $package->invoice_count,
                    'name' => $package->name,
                ];
                if (! empty($package->custom_permissions)) {
                    foreach ($package->custom_permissions as $name => $value) {
                        $package_details[$name] = $value;
                    }
                }

                // Mesma regra do lado da ASSINATURA, e aqui o dano era pior: o rebuild
                // copiava so do pacote, entao chave que vivia SO na assinatura sumia. Caso
                // real medido: `nfebrasil_module` nas assinaturas 111/116 do business 164
                // (piloto LIVE) — o pacote 11 grava `nfe_brasil_module`, que ninguem le.
                //
                // Por isso o loop substitui o mass update: a preservacao e POR LINHA, cada
                // assinatura tem as suas chaves orfas. Segue usando o query builder (sem
                // `save()`) para nao mudar o comportamento de eventos/observers deste fluxo.
                $subscriptions = Subscription::where('package_id', $package->id)
                                            ->whereDate('end_date', '>=', \Carbon::now())
                                            ->get();

                foreach ($subscriptions as $subscription) {
                    $orfas = array_diff_key((array) ($subscription->package_details ?? []), $renderable);
                    unset(
                        $orfas['location_count'],
                        $orfas['user_count'],
                        $orfas['product_count'],
                        $orfas['invoice_count'],
                        $orfas['name']
                    );

                    Subscription::where('id', $subscription->id)
                                ->update(['package_details' => json_encode($package_details + $orfas)]);
                }
            }

            $output = ['success' => 1, 'msg' => __('lang_v1.success')];
        } catch (\Exception $e) {
            // LGPD D7.a — exception->getMessage() pode conter PII cross-tenant
            $this->logEmergencyRedacted($e, 'PackagesController');

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()
            ->action([\Modules\Superadmin\Http\Controllers\PackagesController::class, 'index'])
            ->with('status', $output);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return Response
     */
    public function destroy($id)
    {
        if (! auth()->user()->can('superadmin')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            Package::where('id', $id)
                ->delete();

            $output = ['success' => 1, 'msg' => __('lang_v1.success')];
        } catch (\Exception $e) {
            // LGPD D7.a — exception->getMessage() pode conter PII cross-tenant
            $this->logEmergencyRedacted($e, 'PackagesController');

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()
            ->action([\Modules\Superadmin\Http\Controllers\PackagesController::class, 'index'])
            ->with('status', $output);
    }
}
