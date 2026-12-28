<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Business;
use App\Domain\Devolucao\Services\PrazoDaTroca;
use App\Exceptions\SellReturnExceedsSold;
use App\Services\Loja\TrocaDePresente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cupom de presente (imprime sem preço) e troca de presente (`/vendas/troca-de-presente`). Chave `cupom_de_presente`.
 * Ver App\Services\Loja\TrocaDePresente. O crédito é o único valor que sai destas respostas.
 */
class TrocaDePresenteController extends Controller
{
    public function __construct(private readonly TrocaDePresente $presente) {}

    /** O cupom para a sacola: peças sem preço, número da venda e código de barras. `?linhas=1,2` limita as peças; `?papel=80|a4`. */
    public function cupom(Request $request, int $venda, PrazoDaTroca $prazo): View
    {
        $user = $request->user();
        abort_unless($user !== null && $user->canAny(['sell.view', 'direct_sell.view', 'view_own_sell_only', 'sell.create', 'direct_sell.access']), 403);
        $biz = $this->empresa($request);
        $v = $this->presente->venda($biz, $venda, $user);
        $so = array_filter(array_map('intval', explode(',', (string) $request->query('linhas', ''))));
        $pecas = array_values(array_filter($this->presente->pecas($biz, $v), fn (array $p) => $so === [] || in_array($p['linha'], $so, true)));
        abort_if($pecas === [], 404);
        $dias = $prazo->dias($biz);
        $data = Carbon::parse((string) $v->getAttribute('transaction_date'));

        return view('vendas.cupom_de_presente', [
            'empresa' => (string) Business::query()->whereKey($biz)->value('name'),
            'loja' => DB::table('business_locations')->where('business_id', $biz)->where('id', $v->location_id)->first(['name', 'landmark', 'city', 'state', 'mobile']),
            'numero' => (string) $v->getAttribute('invoice_no'), 'codigo' => TrocaDePresente::codigo((int) $v->id), 'data' => $data,
            'trocaAte' => $dias === null ? null : $data->copy()->addDays($dias), 'pecas' => $pecas, 'bobina' => $request->query('papel') !== 'a4',
        ]);
    }

    public function index(Request $request): Response
    {
        $this->exigir($request);

        return Inertia::render('SellReturn/Presente', ['codigo' => mb_substr((string) $request->query('codigo', ''), 0, 60)]);
    }

    public function achar(Request $request): JsonResponse
    {
        $user = $this->exigir($request);
        $d = $request->validate(['codigo' => ['required', 'string', 'max:60']]);
        $biz = $this->empresa($request);

        return $this->responder(function () use ($biz, $d, $user) {
            $venda = $this->presente->achar($biz, $d['codigo'], $user);

            return ['venda' => ['id' => (int) $venda->id, 'numero' => (string) $venda->getAttribute('invoice_no'),
                'data' => substr((string) $venda->getAttribute('transaction_date'), 0, 10)], 'pecas' => $this->presente->pecas($biz, $venda)];
        });
    }

    public function credito(Request $request, int $venda): JsonResponse
    {
        $user = $this->exigir($request);
        $biz = $this->empresa($request);
        $v = $this->presente->venda($biz, $venda, $user);
        $pecas = $this->pecas($request);

        return $this->responder(fn () => ['credito' => $this->presente->credito($biz, $v, $pecas)]);
    }

    public function trocar(Request $request, int $venda): JsonResponse
    {
        $user = $this->exigir($request);
        $biz = $this->empresa($request);
        $v = $this->presente->venda($biz, $venda, $user);
        $pecas = $this->pecas($request);
        $contato = (int) $request->validate(['contact_id' => ['required', 'integer', 'min:1']])['contact_id'];

        return $this->responder(function () use ($biz, $v, $pecas, $contato, $user) {
            $o = $this->presente->trocar($biz, $v, $pecas, $contato, (int) $user->id);

            return ['numero' => (string) $o->numero, 'credito' => round((float) $o->total, 2),
                'cliente' => (string) DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->value('name')];
        });
    }

    /** @return array<int, float> linha => quantidade */
    private function pecas(Request $request): array
    {
        $d = $request->validate(['pecas' => ['required', 'array', 'min:1', 'max:100'], 'pecas.*.linha' => ['required', 'integer', 'min:1', 'distinct'],
            'pecas.*.quantidade' => ['required', 'numeric', 'min:0']]);

        return array_map('floatval', array_column($d['pecas'], 'quantidade', 'linha'));
    }

    /** @param callable(): array<string, mixed> $acao */
    private function responder(callable $acao): JsonResponse
    {
        try {
            return response()->json($acao(), 200, [], JSON_PRESERVE_ZERO_FRACTION);
        } catch (SellReturnExceedsSold $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function exigir(Request $request): \App\User
    {
        $user = $request->user();
        abort_unless($user !== null && $user->canAny(['access_sell_return', 'access_own_sell_return']), 403);
        abort_unless($this->presente->ligada($this->empresa($request)), 404);

        return $user;
    }

    private function empresa(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->presente->ligada($biz), 404);

        return $biz;
    }
}
