<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Controllers;

use App\Scopes\ScopeByBusiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\PagamentoSemDestino;
use Modules\Financeiro\Services\PagamentoSemDestinoRecusado;
use Modules\Financeiro\Services\ResolverPagamentoSemDestino;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * US-FIN-089 PR 3 — ações do aviso "boletos pagos que não baixaram nenhum título" (tela de Cobrança).
 *
 * Exige a permissão de baixa do contas a receber. Tier 0: a empresa vem SEMPRE da sessão.
 */
class PagamentoSemDestinoController extends Controller
{
    public const PERMISSAO = 'financeiro.contas_receber.baixar';

    public function __construct(private readonly ResolverPagamentoSemDestino $resolver)
    {
    }

    /** GET /financeiro/cobranca/sem-destino/{id}/titulos?q= — títulos a receber abertos, o mesmo cliente primeiro. */
    public function titulos(Request $request, int $id): JsonResponse
    {
        $this->autorizar($request);
        $biz = $this->empresa($request);

        // SUPERADMIN: escopo explícito pela empresa da sessão.
        $pendencia = PagamentoSemDestino::withoutGlobalScopes()->where('business_id', $biz)->findOrFail($id);
        // Pelo Model do dono (PaymentGateway), não DB::table cru (catraca de acoplamento por tabela).
        // SUPERADMIN: só o escopo de empresa da sessão sai; o business_id da sessão filtra explicitamente.
        $contato = Cobranca::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $biz)->where('id', $pendencia->cobranca_id)->value('contact_id')
            // Boleto do sistema antigo não tem cobrança: o cliente é o do título de origem.
            ?? DB::table('fin_titulos')->where('business_id', $biz)->where('id', $pendencia->titulo_id)->value('cliente_id');

        $q = trim((string) $request->query('q', ''));
        $titulos = DB::table('fin_titulos')
            ->where('business_id', $biz)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')
            ->where('valor_aberto', '>', 0)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('numero', 'like', "%{$q}%")->orWhere('cliente_descricao', 'like', "%{$q}%")))
            ->when($contato !== null, fn ($w) => $w->orderByRaw('cliente_id = ? DESC', [$contato]))
            ->orderBy('vencimento')
            ->limit(20)
            ->get(['id', 'numero', 'cliente_id', 'cliente_descricao', 'vencimento', 'valor_aberto'])
            ->map(fn ($t) => [
                'id'            => (int) $t->id,
                'numero'        => $t->numero,
                'cliente'       => $t->cliente_descricao,
                'vencimento'    => substr((string) $t->vencimento, 0, 10),
                'valor_aberto'  => round((float) $t->valor_aberto, 2),
                'mesmo_cliente' => $contato !== null && (int) $t->cliente_id === (int) $contato,
            ])
            ->all();

        return response()->json(['titulos' => $titulos]);
    }

    /** POST /financeiro/cobranca/sem-destino/{id}/baixar-em-titulo */
    public function baixarEmTitulo(Request $request, int $id): RedirectResponse
    {
        $this->autorizar($request);
        $dados = $request->validate([
            'titulo_id'         => ['required', 'integer'],
            'conta_bancaria_id' => ['nullable', 'integer'],
        ]);

        try {
            $r = $this->resolver->baixarEmOutroTitulo(
                $this->empresa($request), $id, (int) $dados['titulo_id'],
                isset($dados['conta_bancaria_id']) ? (int) $dados['conta_bancaria_id'] : null,
                (int) $request->user()->id,
            );
        } catch (PagamentoSemDestinoRecusado $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $r['sobra'] > 0
            ? 'Título baixado. Sobrou parte do pagamento: ele continua no aviso para outra decisão.'
            : 'Título baixado com o pagamento.');
    }

    /** POST /financeiro/cobranca/sem-destino/{id}/devolver */
    public function devolver(Request $request, int $id): RedirectResponse
    {
        $this->autorizar($request);
        $dados = $request->validate(['conta_bancaria_id' => ['nullable', 'integer']]);

        try {
            $this->resolver->devolver(
                $this->empresa($request), $id,
                isset($dados['conta_bancaria_id']) ? (int) $dados['conta_bancaria_id'] : null,
                (int) $request->user()->id,
            );
        } catch (PagamentoSemDestinoRecusado $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Devolução lançada em contas a pagar. Pague ao cliente por lá.');
    }

    /** POST /financeiro/cobranca/sem-destino/{id}/devolvido-pelo-banco — US-FIN-103 */
    public function devolvidoPeloBanco(Request $request, int $id): RedirectResponse
    {
        $this->autorizar($request);
        $dados = $request->validate([
            'decisao'           => ['required', 'in:cobrar_de_novo,so_devolvido,dinheiro_ficou'],
            'conta_bancaria_id' => ['nullable', 'integer'],
        ]);
        $biz = $this->empresa($request);
        $quem = (int) $request->user()->id;

        try {
            if ($dados['decisao'] === 'dinheiro_ficou') {
                $this->resolver->dinheiroFicou($biz, $id, $quem);

                return back()->with('success', 'Aviso fechado. Nada foi lançado.');
            }
            $this->resolver->registrarDevolvidoPeloBanco($biz, $id, $dados['decisao'] === 'cobrar_de_novo',
                isset($dados['conta_bancaria_id']) ? (int) $dados['conta_bancaria_id'] : null, $quem);
        } catch (PagamentoSemDestinoRecusado $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $dados['decisao'] === 'cobrar_de_novo'
            ? 'Saída registrada e conta nova a receber criada.'
            : 'Saída registrada na conta.');
    }

    private function autorizar(Request $request): void
    {
        $u = $request->user();
        abort_unless($u && ($u->can(self::PERMISSAO) || $u->can('superadmin')), 403);
    }

    private function empresa(Request $request): int
    {
        return (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));
    }
}
