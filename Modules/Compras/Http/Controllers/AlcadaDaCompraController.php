<?php

declare(strict_types=1);

namespace Modules\Compras\Http\Controllers;

use App\Services\Loja\RegrasDaLoja;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Compras\Services\AlcadaDoPedido;

/**
 * Alçada do pedido de compra (chave `alcada_na_compra`): os limites da empresa e a fila de quem aprova. A regra é do
 * AlcadaDoPedido, que já segura o pedido pendente ao receber. Define os limites quem configura a empresa
 * (`business_settings.access`); aprova quem tem o nível. Tier 0: empresa da sessão.
 */
class AlcadaDaCompraController extends Controller
{
    public function __construct(private readonly AlcadaDoPedido $alcada, private readonly RegrasDaLoja $regras) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $user = $request->user();
        $c = $this->alcada->config($biz);
        $niveis = $this->niveis($user);
        $lojas = $user->permitted_locations($biz);

        return Inertia::render('Loja/AlcadaDaCompra/Index', [
            'limites' => ['ativo' => $c['ativo'], 'comprador_ate' => (float) $c['comprador_ate'], 'gerente_ate' => (float) $c['gerente_ate']],
            'podeDefinir' => (bool) $user->can('business_settings.access'),
            'aprovadores' => $this->aprovadores($biz),
            'pedidos' => DB::table('compras_aprovacoes_pedido as a')->join('transactions as t', 't.id', '=', 'a.transaction_id')
                ->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->leftJoin('users as u', 'u.id', '=', 'a.pedido_por')->leftJoin('business_locations as l', 'l.id', '=', 't.location_id')
                ->where('a.business_id', $biz)->where('t.business_id', $biz)->where('a.status', 'pendente')->when($lojas !== 'all', fn ($q) => $q->whereIn('t.location_id', (array) $lojas))
                ->orderBy('a.created_at')->limit(200)->get(['a.transaction_id', 'a.valor', 'a.nivel', 'a.created_at', 't.ref_no', 'c.name', 'c.supplier_business_name', 'u.first_name', 'l.name as loja'])
                ->map(fn (object $p) => ['id' => (int) $p->transaction_id, 'ref' => (string) $p->ref_no, 'fornecedor' => (string) ($p->supplier_business_name ?: $p->name), 'loja' => (string) $p->loja,
                    'valor' => (float) $p->valor, 'nivel' => (string) $p->nivel, 'quem' => (string) $p->first_name, 'quando' => substr((string) $p->created_at, 0, 10), 'meu' => in_array($p->nivel, $niveis, true)])->all(),
        ]);
    }

    public function definir(Request $request): JsonResponse
    {
        $biz = $this->exigir($request);
        abort_unless((bool) $request->user()->can('business_settings.access'), 403);
        $valor = ['required', 'numeric', 'between:0,99999999', 'decimal:0,2'];
        $d = $request->validate(['ativo' => ['required', 'boolean'], 'comprador_ate' => $valor, 'gerente_ate' => $valor],
            ['*.required' => 'Preencha os dois limites.', '*.between' => 'Limite fora do permitido.', '*.decimal' => 'Use até 2 casas depois da vírgula.']);
        if ($d['ativo'] && $this->aprovadores($biz)['diretoria'] === []) {
            return response()->json(['message' => 'Ninguém pode aprovar acima do limite do gerente, e o pedido ficaria parado. Dê antes a permissão "aprovar pedido de compra de qualquer valor" a um papel.'], 422);
        }

        return $this->responder(fn () => $this->alcada->definir($biz, (bool) $d['ativo'], number_format((float) $d['comprador_ate'], 2, '.', ''), number_format((float) $d['gerente_ate'], 2, '.', '')));
    }

    public function decidir(Request $request, int $pedido): JsonResponse
    {
        $biz = $this->exigir($request);
        $lojas = $request->user()->permitted_locations($biz);
        abort_unless(DB::table('transactions')->where('business_id', $biz)->where('type', 'purchase_order')->where('id', $pedido)->when($lojas !== 'all', fn ($q) => $q->whereIn('location_id', (array) $lojas))->exists(), 404);
        $d = $request->validate(['aprovar' => ['required', 'boolean'], 'motivo' => ['nullable', 'string', 'max:255']]);

        return $this->responder(fn () => $this->alcada->decidir($biz, $pedido, $request->user(), (bool) $d['aprovar'], $d['motivo'] ?? null));
    }

    /** @return list<string> os níveis que a pessoa aprova */
    private function niveis(User $user): array
    {
        return $user->can(AlcadaDoPedido::PERM_DIRETORIA) ? ['gerente', 'diretoria'] : ($user->can(AlcadaDoPedido::PERM_GERENTE) ? ['gerente'] : []);
    }

    /** @return array{gerente: list<string>, diretoria: list<string>} nomes, para ninguém ligar a alçada sem quem aprove */
    private function aprovadores(int $businessId): array
    {
        $saida = ['gerente' => [], 'diretoria' => []];
        foreach (User::query()->where('business_id', $businessId)->where('status', 'active')->where('allow_login', 1)->with('roles.permissions', 'permissions')->orderBy('first_name')->limit(300)->get() as $u) {
            $niveis = $this->niveis($u);
            if ($niveis !== []) {
                $saida[in_array('diretoria', $niveis, true) ? 'diretoria' : 'gerente'][] = trim($u->first_name.' '.$u->last_name);
            }
        }

        return $saida;
    }

    private function responder(callable $acao): JsonResponse
    {
        try {
            $acao();
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    private function exigir(Request $request): int
    {
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($biz, 'alcada_na_compra'), 404);
        abort_unless((bool) $request->user()?->canAny(['business_settings.access', AlcadaDoPedido::PERM_GERENTE, AlcadaDoPedido::PERM_DIRETORIA]), 403);

        return $biz;
    }
}
