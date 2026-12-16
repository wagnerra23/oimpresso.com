<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Services\ValorDoTituloPeloDono;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;

/**
 * Conferência das cobranças: os títulos a receber em aberto que parecem errados, para o
 * financeiro arrumar antes de o motor cobrar (ADR 0496, ADR 0497 item 2). O motor não
 * cobra título suspeito; o dono pode dizer "está certo" por motivo, com nota opcional.
 *
 * Tier 0 (ADR 0093): a empresa é SEMPRE `session('user.business_id')`, e o serviço filtra
 * `business_id` em toda tabela.
 *
 * Quem entra (2026-12-14, simulação do financeiro na empresa 98):
 *  - o dono da empresa (papel `Admin#<empresa>`) ou o superadmin: vê, arruma e diz "Está certo";
 *  - quem cuida do financeiro, com a permissão que já abre os títulos a receber na Visão
 *    Unificada (`financeiro.contas_receber.view`, ou `financeiro.dashboard.view`): vê e arruma.
 * "Está certo" segue só do dono: é a decisão de cobrar um título do jeito que está. O celular
 * do cliente se grava aqui com a permissão de editar cliente (`customer.update`); valor,
 * vencimento e título repetido se arrumam na Visão Unificada, que pede
 * `financeiro.dashboard.view` para editar. Nenhum valor em dinheiro muda nesta tela.
 */
class ConferenciaController extends Controller
{
    /** Permissões do Financeiro que já abrem os títulos a receber na Visão Unificada. */
    public const PERMISSOES_DE_VER = ['financeiro.contas_receber.view', 'financeiro.dashboard.view'];

    public function index(Request $request, ConferenciaDeCobrancas $conferencia): Response
    {
        $businessId = $this->empresaDeQuemConfere($request);
        $dados = $conferencia->conferir($businessId, self::hoje());

        return Inertia::render('Forja/Motor/Conferencia', [
            'titulos'    => $dados['titulos'],
            'totais'     => $dados['totais'],
            'geral'      => $dados['geral'],
            'conferidos' => $dados['conferidos'],
            'hoje'       => self::hoje()->toDateString(),
            'pode'       => $this->pode($request, $businessId),
        ]);
    }

    /**
     * O financeiro digita o celular do cliente na linha "Cliente sem celular". Grava em
     * `contacts.mobile` do cliente desta empresa; o título sai da lista na próxima leitura.
     */
    public function celular(Request $request, int $titulo, ConferenciaDeCobrancas $conferencia): RedirectResponse
    {
        $businessId = $this->empresaDeQuemConfere($request);
        abort_unless($this->pode($request, $businessId)['editar_celular'], 403, 'Você não tem permissão para editar o cadastro do cliente.');
        $dados = $request->validate([
            'celular' => ['required', 'string', 'max:30'],
        ]);

        try {
            $gravado = $conferencia->salvarCelular($businessId, $titulo, $dados['celular'], self::hoje());
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['celular' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => 'Celular '.$gravado.' salvo no cadastro do cliente. O título volta para a cobrança.']);
    }

    /**
     * O dono confirma o valor novo que o financeiro pediu (decisão [W] 2026-12-14): o título passa
     * ao valor novo e o motor cobra esse daqui para frente. Até aqui valia o antigo.
     */
    public function confirmarValor(Request $request, int $pendencia, ValorDoTituloPeloDono $valores): RedirectResponse
    {
        $businessId = $this->empresaDaSessao($request);
        $r = $valores->confirmar($businessId, $pendencia, $request->user());
        if (! $r['ok']) {
            return back()->withErrors(['valor_pendente' => $r['motivo']]);
        }

        return back()->with('status', ['success' => 1, 'msg' => 'Valor novo confirmado. O título e a cobrança passam a usar esse valor.']);
    }

    /** O dono recusa o valor novo: o título fica com o valor de antes. */
    public function recusarValor(Request $request, int $pendencia, ValorDoTituloPeloDono $valores): RedirectResponse
    {
        $businessId = $this->empresaDaSessao($request);
        $valores->recusar($businessId, $pendencia, $request->user());

        return back()->with('status', ['success' => 1, 'msg' => 'Valor novo recusado. O título continua com o valor de antes.']);
    }

    public function marcar(Request $request, int $titulo, ConferenciaDeCobrancas $conferencia): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'motivo' => ['required', 'string', Rule::in(array_keys(ConferenciaDeCobrancas::MOTIVOS))],
            'nota'   => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $conferencia->marcar($businessId, $titulo, $dados['motivo'], (int) $request->user()->id, $dados['nota'] ?? null, self::hoje());
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['conferencia' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => 'Marcado como conferido. Este motivo não aparece mais para este título.']);
    }

    /** Hoje no fuso da empresa piloto, o mesmo do ciclo do motor. */
    private static function hoje(): CarbonImmutable
    {
        return CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
    }

    /** Empresa da sessão, e só para o dono dela (ou superadmin): "Está certo" é decisão de cobrar. */
    private function empresaDoDono(Request $request): int
    {
        $businessId = $this->empresaDaSessao($request);
        abort_unless($this->ehDono($request, $businessId), 403, 'Só o dono da empresa diz que um título está certo do jeito que está.');

        return $businessId;
    }

    /** Empresa da sessão, para o dono ou para quem vê os títulos a receber no financeiro. */
    private function empresaDeQuemConfere(Request $request): int
    {
        $businessId = $this->empresaDaSessao($request);
        abort_unless(
            $this->ehDono($request, $businessId) || self::vePermissao($request, ...self::PERMISSOES_DE_VER),
            403,
            'Para conferir as cobranças é preciso ver os títulos a receber do financeiro.',
        );

        return $businessId;
    }

    /**
     * O que a pessoa pode fazer na tela (a tela só mostra o que funciona).
     *
     * @return array{papel: string, marcar_certo: bool, editar_celular: bool, corrigir_no_financeiro: bool}
     */
    private function pode(Request $request, int $businessId): array
    {
        $dono = $this->ehDono($request, $businessId);

        return [
            'papel'                  => $dono ? 'dono' : 'financeiro',
            'marcar_certo'           => $dono,
            'editar_celular'         => $dono || self::vePermissao($request, 'customer.update'),
            'corrigir_no_financeiro' => $dono || self::vePermissao($request, 'financeiro.dashboard.view'),
        ];
    }

    private function empresaDaSessao(Request $request): int
    {
        $businessId = (int) $request->session()->get('user.business_id');
        abort_if($businessId <= 0 || $request->user() === null, 403);

        return $businessId;
    }

    private function ehDono(Request $request, int $businessId): bool
    {
        $user = $request->user();

        return $user !== null
            && ((method_exists($user, 'hasRole') && $user->hasRole('Admin#'.$businessId)) || $user->can('superadmin'));
    }

    private static function vePermissao(Request $request, string ...$permissoes): bool
    {
        $user = $request->user();
        foreach ($permissoes as $p) {
            if ($user !== null && $user->can($p)) {
                return true;
            }
        }

        return false;
    }
}
