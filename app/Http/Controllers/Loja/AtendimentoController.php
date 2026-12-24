<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\SugestaoNoAtendimento;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Ajuda no atendimento (`/loja/atendimento`): o que combina com a peça e o tamanho da cliente, cada um com a sua chave. Só lê. */
class AtendimentoController extends Controller
{
    use BuscaDePecas, CampoDeTexto;

    public function __construct(private readonly RegrasDaLoja $regras, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);

        return Inertia::render('Loja/Atendimento/Index', ['lojas' => (object) $this->lojas->lojas($biz), 'combina' => $this->regras->ligada($biz, 'combina_com'), 'tamanho' => $this->regras->ligada($biz, 'tamanho_da_cliente') && $this->veCliente($request)]);
    }

    public function pecas(Request $request): JsonResponse
    {
        return response()->json($this->achadas($this->exigir($request), $this->texto($request, 'term')));
    }

    public function clientes(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        abort_unless($this->veCliente($request), 403);
        $q = '%'.addcslashes(mb_substr($this->texto($request, 'q'), 0, 60), '%_\\').'%';

        return response()->json(['revendedores' => $this->contatos($request, $biz)->where(fn ($w) => $w->where('name', 'like', $q)->orWhere('contact_id', 'like', $q)->orWhere('mobile', 'like', $q))
            ->orderBy('name')->limit(20)->get(['id', 'name'])->map(fn (object $c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])]);
    }

    public function sugestao(Request $request, SugestaoNoAtendimento $sugestao): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['product_id' => ['required', 'integer'], 'contact_id' => ['nullable', 'integer'], 'loja' => ['nullable', 'integer']]);
        abort_unless(DB::table('products')->where('business_id', $biz)->where('id', $d['product_id'])->exists(), 404);
        $lojas = $this->lojas->lojas($biz);
        $ids = isset($d['loja'], $lojas[(int) $d['loja']]) ? [(int) $d['loja']] : array_keys($lojas);
        $cliente = isset($d['contact_id']) && $this->regras->ligada($biz, 'tamanho_da_cliente') ? (int) $d['contact_id'] : null;
        abort_if($cliente !== null && ! ($this->veCliente($request) && $this->contatos($request, $biz)->where('id', $cliente)->exists()), 404);

        return response()->json([
            'combina' => $this->regras->ligada($biz, 'combina_com') ? $sugestao->combina($biz, (int) $d['product_id'], $ids) : null,
            'tamanho' => $cliente === null ? null : $sugestao->tamanho($biz, $cliente, (int) $d['product_id']),
        ]);
    }

    private function exigir(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($biz, 'combina_com') || $this->regras->ligada($biz, 'tamanho_da_cliente'), 404);
        abort_unless((bool) $request->user()?->can('sell.create'), 403);

        return $biz;
    }

    private function veCliente(Request $request): bool
    {
        return (bool) $request->user()?->canAny(['customer.view', 'customer.view_own']);
    }

    /** Quem só vê os clientes que cadastrou continua vendo só esses. */
    private function contatos(Request $request, int $biz): Builder
    {
        return DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->where('is_default', 0)->whereNull('deleted_at')
            ->when(! $request->user()?->can('customer.view'), fn ($q) => $q->where('created_by', $request->user()?->id));
    }
}
