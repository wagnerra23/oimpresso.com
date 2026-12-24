<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\Ia\FuncoesDeIa;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ajuda da IA na loja (`/loja/ia`) e o "Preencher pela foto" do cadastro de peça. Cada função tem a sua chave e a
 * permissão do trabalho que ela adianta. O limite de IA da empresa é conferido em App\Services\Loja\Ia\IaDaLoja.
 */
class IaController extends Controller
{
    use BuscaDePecas, TelaDaLoja;

    /** aba => [chave, permissões (basta uma)] */
    private const ABAS = [
        'texto' => ['texto_da_peca_com_ia', ['product.create', 'product.update']],
        'compra' => ['compra_pela_foto', ['purchase.create']],
        'resposta' => ['resposta_sugerida', ['sell.create']],
    ];

    private const FOTO = ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'];

    public function __construct(private readonly FuncoesDeIa $funcoes) {}

    public function index(Request $request, RegrasDaLoja $regras, LojaDoUsuario $lojas): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $ligadas = array_filter(self::ABAS, fn ($a) => $regras->ligada($biz, $a[0]));
        abort_if($ligadas === [], 404);
        $abas = array_keys(array_filter($ligadas, fn ($a) => (bool) $request->user()?->canAny($a[1])));
        abort_if($abas === [], 403);
        $compra = in_array('compra', $abas, true);

        return Inertia::render('Loja/Ia/Index', [
            'abas' => $abas,
            'podeSalvarDescricao' => (bool) $request->user()?->can('product.update'),
            'lojas' => $compra ? $lojas->lojas($biz) : [],
            'fornecedores' => $compra ? DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')->where('contact_status', 'active')
                ->orderBy('name')->get(['id', 'name', 'supplier_business_name'])->map(fn ($c) => ['id' => (int) $c->id, 'nome' => trim((string) ($c->supplier_business_name ?: $c->name))])->all() : [],
        ]);
    }

    /** Busca de peça, com os tamanhos. */
    public function pecas(Request $request, RegrasDaLoja $regras): JsonResponse
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless(array_filter(self::ABAS, fn ($a) => $regras->ligada($biz, $a[0]) && (bool) $request->user()?->canAny($a[1])) !== [], 404);

        $this->semLista($request, ['term']);

        return response()->json($this->achadas($biz, (string) $request->query('term')));
    }

    public function texto(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, ...self::ABAS['texto']);
        $d = $request->validate(['product_id' => ['required', 'integer']]);

        return $this->responder(fn () => $this->funcoes->textoDaPeca($biz, (int) $request->user()->id, (int) $d['product_id']));
    }

    public function salvarDescricao(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, 'texto_da_peca_com_ia', ['product.update']);
        $d = $request->validate(['product_id' => ['required', 'integer'], 'descricao' => ['required', 'string', 'max:3000']]);
        $this->funcoes->salvarDescricao($biz, (int) $d['product_id'], $d['descricao']);

        return response()->json(['ok' => true]);
    }

    public function peca(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, 'peca_pela_foto', ['product.create']);
        $d = $request->validate(['foto' => self::FOTO], ['foto.*' => 'Mande uma foto JPG, PNG ou WebP de até 5 MB.']);

        return $this->responder(fn () => $this->funcoes->pecaPelaFoto($biz, (int) $request->user()->id, $d['foto']));
    }

    public function lerCompra(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, ...self::ABAS['compra']);
        $d = $request->validate(['foto' => self::FOTO], ['foto.*' => 'Mande uma foto JPG, PNG ou WebP de até 5 MB.']);

        return $this->responder(fn () => $this->funcoes->lerCompra($biz, (int) $request->user()->id, $d['foto']));
    }

    public function gravarCompra(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, ...self::ABAS['compra']);
        $d = $request->validate([
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('business_id', $biz)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')],
            'location_id' => ['required', Rule::in($this->minhasLojas($biz))],
            'numero' => ['nullable', 'string', 'max:60'],
            'chave' => ['nullable', 'string', 'max:64'],
            'confirmar_repetida' => ['nullable', 'boolean'],
            'itens' => ['required', 'array', 'min:1', 'max:200'],
            'itens.*.variation_id' => ['required', 'integer'],
            'itens.*.quantidade' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'itens.*.custo' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ], ['contact_id.*' => 'Escolha o fornecedor.', 'location_id.*' => 'Escolha a loja.', 'itens.*.variation_id.required' => 'Há linha sem peça escolhida.',
            'itens.*.quantidade.*' => 'Há linha sem quantidade.', 'itens.*.custo.*' => 'Há linha sem custo.']);

        return $this->responder(function () use ($request, $biz, $d) {
            $c = $this->funcoes->gravarCompra($biz, (int) $request->user()->id, (int) $d['contact_id'], (int) $d['location_id'], $d['numero'] ?? null, array_values($d['itens']),
                $d['chave'] ?? null, (bool) ($d['confirmar_repetida'] ?? false));

            return ['id' => (int) $c->id, 'numero' => (string) $c->ref_no, 'total' => (float) $c->final_total];
        });
    }

    public function resposta(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, ...self::ABAS['resposta']);
        $d = $request->validate(['pergunta' => ['required', 'string', 'max:1000'], 'product_id' => ['required', 'integer']]);

        return $this->responder(fn () => ['resposta' => $this->funcoes->respostaParaCliente($biz, (int) $request->user()->id, $d['pergunta'], (int) $d['product_id'], $this->minhasLojas($biz))]);
    }
}
