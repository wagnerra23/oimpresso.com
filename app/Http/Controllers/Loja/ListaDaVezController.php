<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\ListaDaVez;
use App\Services\Loja\ListaDaVezException;
use App\Services\Loja\LojaDoUsuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lista da vez (`/loja/lista-da-vez`, chave `lista_da_vez`). Ver App\Services\Loja\ListaDaVez.
 *
 * Quem vende (`sell.create`) mexe na fila das lojas dela. O resultado do período (conversão por vendedora, motivos, tamanho
 * que faltou) é de quem administra: `essentials.access_sales_target` ou administradora, como nas metas.
 */
class ListaDaVezController extends Controller
{
    use CampoDeTexto;

    public function __construct(private readonly ListaDaVez $vez, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $lojas = $this->lojas->lojas($biz);
        $f = $request->validate(['loja' => ['nullable', 'integer'], 'de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d']]);
        $loja = isset($lojas[(int) ($f['loja'] ?? 0)]) ? (int) $f['loja'] : (int) (array_key_first($lojas) ?? 0);
        $de = Carbon::parse($f['de'] ?? Carbon::today()->startOfMonth());
        $ate = Carbon::parse($f['ate'] ?? Carbon::today());
        $user = $request->user();
        $gere = $user !== null && ($user->can('essentials.access_sales_target') || $user->hasRole('Admin#'.$biz));

        return Inertia::render('Loja/ListaDaVez/Index', [
            'loja' => $loja, 'lojas' => $lojas, 'eu' => (int) $user?->id,
            'fila' => $loja > 0 ? $this->vez->hoje($biz, $loja) : [],
            'vendas' => $loja > 0 ? $this->vez->vendasSemAtendimento($biz, $loja) : [],
            'vendedoras' => fn () => $this->vendedoras($biz),
            'motivos' => ListaDaVez::MOTIVOS,
            'periodo' => ['de' => $de->toDateString(), 'ate' => $ate->toDateString()],
            'resultado' => $gere && $loja > 0 ? $this->vez->periodo($biz, [$loja], $de, $ate) : null,
        ]);
    }

    /** Tudo o que a fila aceita: entrar, pausar, sair, atender, terminar. */
    public function mover(Request $request, string $acao): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate([
            'loja' => ['required', Rule::in(array_keys($this->lojas->lojas($biz)))],
            'user_id' => ['required', 'integer', Rule::in(array_column($this->vendedoras($biz), 'id'))],
            'preferencia' => ['nullable', 'boolean'],
            'vendeu' => [Rule::requiredIf($acao === 'terminar'), 'boolean'],
            'transaction_id' => ['nullable', 'integer'],
            'motivo' => ['nullable', Rule::in(array_keys(ListaDaVez::MOTIVOS))],
            'observacao' => ['nullable', 'string', 'max:160'],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('business_id', $biz)],
            'tamanho' => ['nullable', 'string', 'max:40'],
        ]);
        $loja = (int) $d['loja'];
        $quem = (int) $d['user_id'];
        try {
            match ($acao) {
                'entrar' => $this->vez->entrar($biz, $loja, $quem),
                'pausar' => $this->vez->pausar($biz, $loja, $quem),
                'sair' => $this->vez->sair($biz, $loja, $quem),
                'atender' => $this->vez->atender($biz, $loja, $quem, (bool) ($d['preferencia'] ?? false), (int) $request->user()?->id),
                default => $this->vez->terminar($biz, $loja, $quem, ['vendeu' => (bool) $d['vendeu']] + $d),
            };
        } catch (ListaDaVezException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['fila' => $this->vez->hoje($biz, $loja)]);
    }

    /** Busca da peça que faltou, com os tamanhos dela. */
    public function pecas(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $termo = $this->texto($request, 'term');
        if (mb_strlen($termo) < 2) {
            return response()->json([]);
        }
        $pecas = DB::table('products')->where('business_id', $biz)->where('type', '!=', 'modifier')
            ->where(fn ($q) => $q->where('name', 'like', "%{$termo}%")->orWhere('sku', 'like', "%{$termo}%"))->orderBy('name')->limit(10)->get(['id', 'name', 'type']);
        $tamanhos = DB::table('variations')->whereIn('product_id', $pecas->where('type', 'variable')->pluck('id'))->whereNull('deleted_at')->orderBy('id')->get(['product_id', 'name'])->groupBy('product_id');

        return response()->json($pecas->map(fn (object $p) => ['id' => (int) $p->id, 'nome' => (string) $p->name,
            'tamanhos' => $tamanhos->get($p->id, collect())->pluck('name')->unique()->values()->all()])->values());
    }

    /** @return list<array{id: int, nome: string}> */
    private function vendedoras(int $biz): array
    {
        return DB::table('users')->where('business_id', $biz)->where('status', 'active')->whereNull('deleted_at')->where('user_type', '!=', 'user_customer')
            ->selectRaw("id, TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) as nome")->orderBy('nome')->get()
            ->map(fn (object $u) => ['id' => (int) $u->id, 'nome' => (string) $u->nome])->all();
    }

    private function exigir(Request $request): int
    {
        abort_unless((bool) $request->user()?->can('sell.create'), 403);
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->vez->ligada($biz), 404);

        return $biz;
    }
}
