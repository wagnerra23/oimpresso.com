<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Category;
use App\Http\Controllers\Controller;
use App\Services\Loja\CampanhasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Lista do dia, segmentos e campanhas (`/loja/campanhas`, chave `campanhas_da_loja`). Nada é enviado: ver CampanhasDaLoja. */
class CampanhasController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly CampanhasDaLoja $campanhas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $semResposta = $request->boolean('sem_resposta');

        return Inertia::render('Loja/Campanhas/Index', [
            'semResposta' => $semResposta,
            'hoje' => $this->campanhas->doDia($biz, $request->user(), $semResposta),
            'campanhas' => $this->campanhas->todas($biz),
            'opcoes' => ['lojas' => $this->nomesDasLojas($biz), 'categorias' => Category::where('business_id', $biz)->where('category_type', 'product')->orderBy('name')->pluck('name', 'id'),
                'colecoes' => DB::table('products')->where('business_id', $biz)->whereNull('deleted_at')->where('colecao', '>', '')->distinct()->orderBy('colecao')->limit(100)->pluck('colecao')],
            'podeCriar' => (bool) $request->user()?->can('customer.update'),
        ]);
    }

    /** Quantas entram, antes de gravar. */
    public function previa(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);

        return response()->json($this->campanhas->contar($biz, $request->user(), $this->filtro($request, $biz)));
    }

    public function salvar(Request $request): JsonResponse
    {
        $biz = $this->exigir($request, 'customer.update');
        $d = $request->validate(['nome' => ['required', 'string', 'max:80'], 'texto' => ['required', 'string', 'max:1000']], ['nome.*' => 'Dê um nome à campanha.', 'texto.*' => 'Escreva a mensagem, com até 1.000 letras.']);

        return response()->json(['id' => $this->campanhas->salvar($biz, trim($d['nome']), $this->filtro($request, $biz), trim($d['texto']), (int) $request->user()?->id)]);
    }

    public function lista(Request $request, int $id): JsonResponse
    {
        return response()->json($this->campanhas->lista($this->exigir($request), $request->user(), $id));
    }

    public function excluir(Request $request, int $id): JsonResponse
    {
        $this->campanhas->excluir($this->exigir($request, 'customer.update'), $id);

        return response()->json(['ok' => true]);
    }

    public function chamei(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['cliente' => ['required', 'integer'], 'campanha' => ['nullable', 'integer'], 'motivo' => ['nullable', Rule::in(['aniversario', 'novidade', 'credito', 'sumiu'])]]);
        $this->campanhas->chamei($biz, $request->user(), (int) $d['cliente'], isset($d['campanha']) ? (int) $d['campanha'] : null, $d['motivo'] ?? null);

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> só o que foi preenchido */
    private function filtro(Request $request, int $biz): array
    {
        $dias = ['nullable', 'integer', 'min:1', 'max:3650'];
        $d = $request->validate(['filtro' => ['present', 'array'], 'filtro.comprou_dias' => $dias, 'filtro.sem_comprar_dias' => $dias, 'filtro.gastou' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'filtro.tamanho' => ['nullable', 'string', 'max:20'], 'filtro.colecao' => ['nullable', 'string', 'max:60'], 'filtro.sem_resposta' => ['nullable', 'boolean'],
            'filtro.categoria' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('business_id', $biz)], 'filtro.loja' => ['nullable', Rule::in($this->minhasLojas($biz))]]);

        return array_filter($d['filtro'] ?? [], fn ($v) => $v !== null && $v !== '' && $v !== false && $v !== 0);
    }

    /** @return array<int, string> */
    private function nomesDasLojas(int $biz): array
    {
        return app(\App\Services\Loja\LojaDoUsuario::class)->lojas($biz);
    }

    private function exigir(Request $request, ?string $mais = null): int
    {
        $biz = $this->empresaCom($request, CampanhasDaLoja::REGRA, ['customer.view', 'customer.view_own']);
        abort_unless($mais === null || (bool) $request->user()?->can($mais), 403);

        return $biz;
    }
}
