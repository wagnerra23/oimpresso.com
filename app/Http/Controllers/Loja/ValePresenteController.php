<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Account;
use App\Business;
use App\Http\Controllers\Controller;
use App\Services\Loja\EnvioUnico;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\ValePresente;
use App\Services\Loja\ValePresenteException;
use App\Utils\ModuleUtil;
use App\Utils\TransactionUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Vale-presente: vender, consultar, imprimir, extrato e cancelar (chave `vale_presente`). Ver App\Services\Loja\ValePresente.
 *
 * `sell.create` vende e consulta; `sell.delete` cancela, porque devolve dinheiro. O código inteiro só aparece para quem acabou
 * de vender e no papel: na lista, só o final. Tier 0: empresa da sessão.
 */
class ValePresenteController extends Controller
{
    public function __construct(private readonly ValePresente $vales, private readonly TransactionUtil $util) {}

    public function index(Request $request, LojaDoUsuario $lojas, ModuleUtil $modulos): Response
    {
        $biz = $this->exigir($request);
        $f = $request->validate(['q' => ['nullable', 'string', 'max:60']]);
        $q = trim((string) ($f['q'] ?? ''));
        $hoje = Carbon::today()->toDateString();
        $codigo = ValePresente::normalizar($q);
        $lista = DB::table('vales_presente as v')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'v.contact_id')->where('c.business_id', $biz))
            ->where('v.business_id', $biz)
            ->when($q !== '', fn ($s) => $s->where(fn ($w) => $w->where('v.para', 'like', "%{$q}%")->orWhere('c.name', 'like', "%{$q}%")
                ->orWhere('v.codigo', 'like', '%'.mb_strtoupper($q))->when($codigo !== '', fn ($x) => $x->orWhere('v.codigo', $codigo))))
            ->orderByDesc('v.id')->limit(100)->get(['v.*', 'c.name as comprador']);
        $aberto = DB::table('vales_presente')->where('business_id', $biz)->whereNull('cancelado_em')
            ->selectRaw('COALESCE(SUM(CASE WHEN validade IS NULL OR validade >= ? THEN saldo ELSE 0 END), 0) as valendo, COALESCE(SUM(CASE WHEN validade < ? THEN saldo ELSE 0 END), 0) as vencido', [$hoje, $hoje])->first();

        return Inertia::render('Loja/ValePresente/Index', [
            'vales' => $lista->map(fn (object $v) => $this->linha($v, $hoje))->all(),
            'busca' => $q,
            'totais' => ['valendo' => round((float) $aberto->valendo, 2), 'vencido' => round((float) $aberto->vencido, 2)],
            'recebidoHoje' => $this->recebidoHoje($biz),
            // Vendido sem turno aberto: não está no fechamento, e quem conta a gaveta soma à parte (UC-VLOJ-600).
            'foraDoTurno' => $this->recebidoHoje($biz, true),
            'formas' => app(\App\Services\Sells\FormaDePagamento::class)->semVagaTresSemNome($this->formas($biz), $biz), // UC-S19
            'lojas' => $lojas->lojas($biz),
            'contas' => $modulos->isModuleEnabled('account') ? Account::forDropdown($biz, false, false, true) : null,
            'podeCancelar' => (bool) $request->user()?->can('sell.delete'),
        ]);
    }

    public function vender(Request $request, LojaDoUsuario $lojas): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate([
            'valor' => ['required', 'numeric', 'min:1', 'max:99999'],
            'metodo' => ['required', Rule::in(array_keys($this->formas($biz)))],
            'location_id' => ['required', Rule::in(array_keys($lojas->lojas($biz)))],
            'validade' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'para' => ['nullable', 'string', 'max:120'],
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('business_id', $biz)],
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where('business_id', $biz)],
        ], ['validade.after' => 'A validade tem de ser depois de hoje.', 'valor.min' => 'O vale tem de valer pelo menos R$ 1,00.']);

        return app(EnvioUnico::class)->rodar($request, 'vale.vender', fn () => $this->responder(function () use ($biz, $d, $request) {
            $v = $this->vales->vender($biz, ['valor' => (float) $d['valor'], 'location_id' => (int) $d['location_id']] + $d, (int) $request->user()?->id);

            return ['id' => (int) $v->id, 'codigo' => (string) $v->codigo, 'valor' => round((float) $v->valor, 2), 'validade' => $v->validade];
        }));
    }

    /** Quanto tem no vale. A tela da venda usa a mesma rota. */
    public function saldo(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        $codigo = (string) $request->validate(['codigo' => ['required', 'string', 'max:40']])['codigo'];

        return $this->responder(function () use ($biz, $codigo) {
            $v = $this->vales->consultar($biz, $codigo);

            return ['codigo' => (string) $v->codigo, 'saldo' => round((float) $v->saldo, 2), 'validade' => $v->validade];
        });
    }

    public function extrato(Request $request, int $id): JsonResponse
    {
        $biz = $this->exigir($request);
        $this->vales->porId($biz, $id);

        return response()->json(['movimentos' => DB::table('vale_presente_movimentos as m')
            ->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'm.transaction_id')->where('t.business_id', $biz))
            ->leftJoin('users as u', 'u.id', '=', 'm.created_by')->where('m.business_id', $biz)->where('m.vale_id', $id)->orderBy('m.id')
            ->get(['m.tipo', 'm.valor', 'm.created_at', 't.invoice_no', 'u.first_name'])
            ->map(fn (object $m) => ['tipo' => (string) $m->tipo, 'valor' => round((float) $m->valor, 2), 'quando' => (string) $m->created_at,
                'venda' => $m->invoice_no, 'quem' => $m->first_name])]);
    }

    public function cancelar(Request $request, int $id): JsonResponse
    {
        $biz = $this->exigir($request);
        abort_unless((bool) $request->user()?->can('sell.delete'), 403);
        $this->vales->porId($biz, $id);
        $d = $request->validate(['metodo' => ['required', Rule::in(array_keys($this->formas($biz)))],
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where('business_id', $biz)]]);

        return $this->responder(fn () => ['devolver' => $this->vales->cancelar($biz, $id, $d['metodo'], isset($d['account_id']) ? (int) $d['account_id'] : null, (int) $request->user()?->id)]);
    }

    /** O papel que vai com o presente: código, valor e validade. */
    public function papel(Request $request, int $id): View
    {
        $biz = $this->exigir($request);
        $v = $this->vales->porId($biz, $id);
        abort_if($v->cancelado_em !== null, 404);

        return view('vendas.vale_presente', ['vale' => $v, 'empresa' => (string) Business::query()->whereKey($biz)->value('name'),
            'loja' => DB::table('business_locations')->where('business_id', $biz)->where('id', $v->location_id)->first(['name', 'landmark', 'city', 'state', 'mobile']),
            'bobina' => $request->query('papel') !== 'a4']);
    }

    /** @return array<string, mixed> */
    private function linha(object $v, string $hoje): array
    {
        $situacao = match (true) {
            $v->cancelado_em !== null => 'cancelado',
            (float) $v->saldo <= 0 => 'usado',
            $v->validade !== null && $v->validade < $hoje => 'vencido',
            default => 'valendo',
        };

        return ['id' => (int) $v->id, 'final' => substr((string) $v->codigo, -4), 'valor' => round((float) $v->valor, 2), 'saldo' => round((float) $v->saldo, 2),
            'validade' => $v->validade, 'para' => $v->para, 'comprador' => $v->comprador, 'vendido_em' => substr((string) $v->created_at, 0, 10), 'situacao' => $situacao];
    }

    /** @return array<string, string> sem Adiantamento: vale não se compra com crédito da própria loja */
    private function formas(int $biz): array
    {
        return array_filter($this->util->payment_types(null, false, $biz));
    }

    /** @return list<array{forma: string, valor: float}> */
    private function recebidoHoje(int $biz, bool $semTurno = false): array
    {
        $formas = $this->formas($biz);

        return DB::table('vale_presente_movimentos as m')->join('transaction_payments as p', 'p.id', '=', 'm.transaction_payment_id')
            ->where('m.business_id', $biz)->whereIn('m.tipo', ['emissao', 'cancelamento'])->where('m.created_at', '>=', Carbon::today())->when($semTurno, fn ($q) => $q->whereNull('p.turno_linha_id'))
            ->groupBy('p.method')->selectRaw('p.method as metodo, SUM(m.valor) as valor')->get()
            ->map(fn (object $r) => ['forma' => $formas[$r->metodo] ?? (string) $r->metodo, 'valor' => round((float) $r->valor, 2)])->values()->all();
    }

    /** @param callable(): array<string, mixed> $acao */
    private function responder(callable $acao): JsonResponse
    {
        try {
            return response()->json($acao(), 200, [], JSON_PRESERVE_ZERO_FRACTION);
        } catch (ValePresenteException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function exigir(Request $request): int
    {
        abort_unless((bool) $request->user()?->canAny(['sell.create', 'direct_sell.access']), 403);
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->vales->ligada($biz), 404);

        return $biz;
    }
}
