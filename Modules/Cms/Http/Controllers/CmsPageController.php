<?php

namespace Modules\Cms\Http\Controllers;

use App\Util\OtelHelper;
use App\Utils\Util;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Modules\Cms\Entities\CmsPage;
use Modules\Cms\Entities\CmsPageMeta;
use Modules\Cms\Http\Requests\StoreCmsPageRequest;
use Modules\Cms\Http\Requests\UpdateCmsPageRequest;
use App\Support\Privacy\PiiRedactor;

class CmsPageController extends Controller
{
    protected $commonUtil;

    /**
     * PiiRedactor canônico — D7.a LGPD em logs (conteúdo CMS pode incluir
     * texto livre com email/telefone do autor/editor).
     */
    protected PiiRedactor $piiRedactor;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    protected \Modules\Cms\Services\SiteContentService $siteContent;

    public function __construct(Util $commonUtil, PiiRedactor $piiRedactor, \Modules\Cms\Services\SiteContentService $siteContent)
    {
        $this->commonUtil = $commonUtil;
        $this->piiRedactor = $piiRedactor;
        $this->siteContent = $siteContent;
    }

    /**
     * Lista do conteúdo do site (Inertia `Admin/Content/Index`).
     *
     * @return \Inertia\Response
     */
    public function index(Request $request)
    {
        // Thread Cms/01 — a lista sai do Blade (cms::page.index) e vira Inertia.
        // create/edit seguem Blade nesta fase (RUNBOOK-admin-content.md §Fases).
        // Tipo fora do domínio cai em `page`: a tela nunca mostra enum cru (A1 do F1).
        $tipo = in_array($request->get('type'), self::TIPOS, true) ? $request->get('type') : 'page';

        $contagens = CmsPage::whereIn('type', self::TIPOS)
            ->selectRaw('type, COUNT(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        return Inertia::render('Admin/Content/Index', [
            'tipo' => $tipo,
            'contagens' => collect(self::TIPOS)->mapWithKeys(fn ($t) => [$t => (int) ($contagens[$t] ?? 0)]),
            'paginas' => Inertia::defer(fn () => $this->buildListaPayload($tipo)),
            // Fase 2 — o drawer de edição pede este prop por partial reload (?editar=id).
            // `optional`: nunca calculado na carga inicial, só quando a tela o solicita.
            'editando' => Inertia::optional(fn () => $this->buildEditorPayload((int) $request->get('editar'), $tipo)),
        ]);
    }

    /** O que o drawer precisa pra editar uma linha. `layout` decide rótulos e blocos (R4/R5). */
    private function buildEditorPayload(int $id, string $tipo): ?array
    {
        $p = CmsPage::where('type', $tipo)->find($id);

        return $p === null ? null : [
            'id' => $p->id,
            'titulo' => $p->title,
            'conteudo' => (string) $p->content,
            'meta_description' => (string) $p->meta_description,
            'tags' => (string) $p->tags,
            'prioridade' => $p->priority,
            'publicada' => (bool) $p->is_enabled,
            'layout' => $p->layout,
            'imagem_url' => $p->feature_image_url,
            // Fase 2b — só a home tem destaques (R4); é o que o FeatureGrid da `/` mostra.
            'destaques' => $p->layout === 'home' ? $this->buildDestaquesPayload($p->id) : null,
        ];
    }

    /** Registro `feature` da home, no formato que `CmsPageMeta::updateOrCreateMetaForPage` grava. */
    private function buildDestaquesPayload(int $pageId): array
    {
        $meta = CmsPageMeta::where('cms_page_id', $pageId)->where('meta_key', 'feature')->first();
        $j = $meta ? (json_decode((string) $meta->meta_value, true) ?: []) : [];

        return [
            'id' => $meta?->id,
            'title' => (string) ($j['title'] ?? ''),
            'description' => (string) ($j['description'] ?? ''),
            'content' => collect($j['content'] ?? [])
                ->map(fn ($c) => [
                    'icon' => (string) ($c['icon'] ?? ''),
                    'title' => (string) ($c['title'] ?? ''),
                    'description' => (string) ($c['description'] ?? ''),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * R7 — `meta_description` vazia recebe os 160 primeiros caracteres do conteúdo em texto
     * puro. Vivia no JS da Blade (e lia um campo que a Blade nem tinha); agora é do servidor.
     */
    private function derivarMeta(?string $meta, ?string $conteudo): ?string
    {
        if (trim((string) $meta) !== '') {
            return $meta;
        }

        // strip_tags tira a TAG mas deixa o corpo de <script>/<style> — isso não vai pra busca.
        $semCodigo = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) $conteudo);
        $texto = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $semCodigo), ENT_QUOTES, 'UTF-8')));

        return $texto === '' ? null : mb_substr($texto, 0, 160);
    }

    /** Domínio real de `cms_pages.type` — nav.blade.php + CmsController (pedido [CC] §3.b). */
    private const TIPOS = ['page', 'blog', 'testimonial'];

    /**
     * Linhas da lista. `priority` asc com vazio no fim (R6) — o `orderBy` cru do Blade
     * punha NULL primeiro no MySQL.
     */
    private function buildListaPayload(string $tipo): array
    {
        return CmsPage::where('type', $tipo)
            ->orderByRaw('priority IS NULL, priority ASC')
            ->get()
            ->map(fn (CmsPage $p) => [
                'id' => $p->id,
                'titulo' => $p->title,
                'prioridade' => $p->priority,
                'publicada' => (bool) $p->is_enabled,
                // R3: layout preenchido = página de sistema, sem excluir.
                'sistema' => ! empty($p->layout),
                'sem_descricao' => trim((string) $p->meta_description) === '',
                'criada_em' => optional($p->created_at)->toIso8601String(),
                'endereco' => match ($tipo) {
                    'page' => '/c/page/'.$p->slug,
                    'blog' => '/c/blog/'.$p->slug.'-'.$p->id,
                    default => null,
                },
            ])
            ->all();
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create(Request $request)
    {
        $post_type = $request->get('type', 'page');

        return view('cms::page.create')
            ->with(compact('post_type'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     * @return Response
     */
    public function store(StoreCmsPageRequest $request)
    {
        // Rules basicas (title obrigatorio, feature_image valida) em StoreCmsPageRequest::rules().
        //check if app is in demo & disable action
        $notAllowedInDemo = $this->commonUtil->notAllowedInDemo();
        if (! empty($notAllowedInDemo)) {
            return $notAllowedInDemo;
        }

        try {
            $input = $request->only(['title', 'content', 'meta_description',
                'tags', 'priority', 'type',
            ]);

            $input['meta_description'] = $this->derivarMeta($input['meta_description'] ?? null, $input['content'] ?? null);

            $input['created_by'] = $request->session()->get('user.id');

            $input['feature_image'] = $this->commonUtil->uploadFile($request, 'feature_image', 'cms', 'image');

            $input['is_enabled'] = ! empty($request->is_enabled);

            // D9.a OTel — instrumenta criação de página CMS (operação de escrita crítica).
            $page = OtelHelper::spanBiz('cms.page.create', function () use ($input) {
                return CmsPage::create($input);
            }, [
                'page_type' => $input['type'] ?? 'page',
                'is_enabled' => (bool) ($input['is_enabled'] ?? false),
            ]);

            // D9.b Log estruturado — evento de auditoria (não-crítico, sem span completo).
            Log::info('cms.page.created', [
                'biz' => session('user.business_id'),
                'page_id' => $page->id,
                'type' => $input['type'] ?? 'page',
                'created_by' => $input['created_by'] ?? null,
            ]);

            $output = ['success' => 1,
                'msg' => __('lang_v1.added_success'),
            ];
        } catch (\Exception $e) {
            // D7.a LGPD — exception pode carregar conteúdo CMS com PII em texto livre.
            \Log::emergency('[cms.page.error] '.$this->piiRedactor->redact(
                'File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage()
            ));

            $output = ['success' => 0,
                'msg' => __('lang_v1.something_went_wrong'),
            ];
        }

        return redirect()
            ->action([\Modules\Cms\Http\Controllers\CmsPageController::class, 'index'], ['type' => $input['type'] ?? 'page'])
            ->with('status', $output);
    }

    /**
     * Show the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function showPage($page_title)
    {
        $title = str_replace('-', ' ', $page_title);

        // Pre-check existência eager (404 deve vir antes de defer pra não vazar shell).
        if (! $this->paginaPublicada($title)->exists()) {
            abort(404);
        }

        // ROLLBACK Wave L/W7 PR #963: Inertia::defer quebrava Pages (initial render undefined).
        return Inertia::render('Site/Page', [
            'page' => $this->buildPagePayload($title),
        ]);
    }

    /**
     * Página que o visitante pode ler pelo título: do tipo `page` e publicada. Rascunho, post e
     * depoimento ficam de fora — `cms_pages` guarda os três tipos na mesma tabela, sem tenant.
     *
     * @return \Illuminate\Database\Eloquent\Builder<CmsPage>
     */
    private function paginaPublicada(string $title)
    {
        return CmsPage::where('type', 'page')
            ->where('is_enabled', 1)
            ->where('title', $title);
    }

    /**
     * Payload deferido da página CMS (eager-load pageMeta).
     *
     * D9.a OTel — instrumenta render público (latência sensível pra SEO + UX).
     */
    private function buildPagePayload(string $title)
    {
        return OtelHelper::spanBiz('cms.page.render', function () use ($title) {
            $page = $this->paginaPublicada($title)->with(['pageMeta'])->first();

            if ($page === null) {
                return null;
            }

            // XSS: sanitiza o HTML in-place (Site/Page usa dangerouslySetInnerHTML).
            // getAttribute: coluna `content` é magic property Eloquent (PHPStan).
            $page->setAttribute('content', $this->siteContent->sanitizeHtml($page->getAttribute('content')));

            return $page;
        }, ['page_title' => $title]);
    }

    /** Versão Blade legada de /c/page/{slug} — em /c/page/{slug}/old. */
    public function showPageLegacy($page_title)
    {
        $title = str_replace('-', ' ', $page_title);

        $page = $this->paginaPublicada($title)->first();

        if (empty($page)) {
            abort(404);
        }

        return view('cms::frontend.pages.custom_view')
        ->with(compact('page'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return Response
     */
    public function edit($id)
    {
        $post_type = request()->get('type', 'page');

        $page = CmsPage::where('type', $post_type)
                    ->findOrFail($id);

        $page_meta = CmsPageMeta::where('cms_page_id', $id)
                        ->get()
                        ->keyBy('meta_key');

        return view('cms::page.edit')
            ->with(compact('page', 'post_type', 'page_meta'));
    }

    /**
     * Update the specified resource in storage.
     *
     * D8.c Wave 17: validation extraída pra UpdateCmsPageRequest.
     *
     * @param  int  $id
     * @return Response
     */
    public function update(UpdateCmsPageRequest $request, $id)
    {
        //check if app is in demo & disable action
        $notAllowedInDemo = $this->commonUtil->notAllowedInDemo();
        if (! empty($notAllowedInDemo)) {
            return $notAllowedInDemo;
        }

        try {
            $input = $request->only(['title', 'content', 'meta_description',
                'tags', 'priority', 'type',
            ]);

            $page = CmsPage::findOrFail($id);

            // R7 — derivada do conteúdo final (o enviado, ou o gravado se não veio). Se a
            // requisição NÃO trouxe o campo (a Blade de edição não tem), vale a meta gravada:
            // `only()` omite chave ausente, e derivar por cima apagaria meta digitada antes.
            $input['meta_description'] = $this->derivarMeta(
                array_key_exists('meta_description', $input) ? $input['meta_description'] : $page->meta_description,
                $input['content'] ?? $page->content,
            );

            if ($request->hasFile('feature_image')) {
                $input['feature_image'] = $this->commonUtil->uploadFile($request, 'feature_image', 'cms', 'image');
                //delete previous feature image from storage
                if (! empty($page->feature_image_path) && file_exists($page->feature_image_path)) {
                    unlink($page->feature_image_path);
                }
            }

            $input['is_enabled'] = ! empty($request->is_enabled);

            // D9.a OTel — instrumenta update de página + sync meta (operação crítica).
            OtelHelper::spanBiz('cms.page.update', function () use ($page, $input, $request, $id) {
                $page->update($input);

                if (! empty($request->input('meta'))) {
                    CmsPageMeta::updateOrCreateMetaForPage($request->input('meta'), $id);
                }
            }, [
                'page_id' => (int) $id,
                'page_type' => $input['type'] ?? 'page',
                'has_meta' => ! empty($request->input('meta')),
            ]);

            // D9.b Log estruturado — toggle is_enabled é evento relevante (LGPD Art. 37 audit).
            Log::info('cms.page.updated', [
                'biz' => session('user.business_id'),
                'page_id' => (int) $id,
                'is_enabled' => (bool) $input['is_enabled'],
            ]);

            $output = ['success' => 1,
                'msg' => __('lang_v1.updated_success'),
            ];
        } catch (\Exception $e) {
            // D7.a LGPD — exception pode carregar conteúdo CMS com PII em texto livre.
            \Log::emergency('[cms.page.error] '.$this->piiRedactor->redact(
                'File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage()
            ));

            $output = ['success' => 0,
                'msg' => __('lang_v1.something_went_wrong'),
            ];
        }

        return redirect()
            ->back()
            ->with('status', $output);
    }

    /**
     * Remove the specified resource from storage.
     *
     * Só responde a ajax: JSON de sucesso/erro, ou 422 quando a página é de sistema (R3).
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse|array<string, mixed>|mixed
     */
    public function destroy(\Modules\Cms\Http\Requests\DeleteCmsPageRequest $request, $id)
    {
        //check if app is in demo & disable action
        $notAllowedInDemo = $this->commonUtil->notAllowedInDemo();
        if (! empty($notAllowedInDemo)) {
            return $notAllowedInDemo;
        }

        if (request()->ajax()) {
            try {
                $post_type = request()->get('type');

                $page = CmsPage::where('type', $post_type)
                        ->findOrFail($id);

                // R3 / UC-CMS-09 — página de sistema (layout home/contact) não se exclui. A tela
                // já esconde o botão; a recusa mora AQUI porque a rota aceita qualquer chamador.
                if (! empty($page->layout)) {
                    Log::warning('cms.page.delete_recusado', ['page_id' => (int) $page->id, 'layout' => $page->layout]);

                    return response()->json([
                        'success' => false,
                        'msg' => 'Página de sistema não pode ser excluída.',
                    ], 422);
                }

                // D9.a OTel — instrumenta delete (operação destrutiva crítica).
                OtelHelper::spanBiz('cms.page.delete', function () use ($page) {
                    if (! empty($page->feature_image_path) && file_exists($page->feature_image_path)) {
                        unlink($page->feature_image_path);
                    }

                    $page->delete();
                }, [
                    'page_id' => (int) $page->id,
                    'page_type' => (string) $post_type,
                ]);

                // D9.b Log estruturado — delete obrigatório (audit trail LGPD Art. 37/38).
                Log::info('cms.page.deleted', [
                    'biz' => session('user.business_id'),
                    'page_id' => (int) $id,
                    'type' => $post_type,
                ]);

                $output = ['success' => true,
                    'msg' => __('unit.deleted_success'),
                ];
            } catch (\Exception $e) {
                // D7.a LGPD — exception pode carregar conteúdo CMS com PII em texto livre.
            \Log::emergency('[cms.page.error] '.$this->piiRedactor->redact(
                'File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage()
            ));

                $output = ['success' => false,
                    // Antes era a string literal '__("messages.something_went_wrong")' — ia crua pra tela.
                    'msg' => __('messages.something_went_wrong'),
                ];
            }

            return $output;
        }
    }
}
