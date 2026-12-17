<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Gerente\PaginaDasTarefas;
use Modules\Forja\Services\Motor\Gerente\RotinasDoDono;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;

/**
 * O dono mexe nas tarefas do gerente e nos lembretes, rotinas e vigias dele (US-FORJA-014, onda B).
 *
 * - Página "Tarefas" (/forja/motor/tarefas): todas as tarefas do gerente em seções (precisa de
 *   você, trabalhando, parado, feito) com o detalhe de cada uma ({@see PaginaDasTarefas}).
 * - Tarefa do gerente: marcar como feito o passo que é do dono, parar e retomar, orientar,
 *   assumir e devolver à Jana.
 * - Lembrete, rotina, vigia: pausar, retomar, apagar e escolher o produto ou cliente certo do
 *   vigia ambíguo.
 * Criar é só pela conversa ("Pergunte ao motor" ou Jana). Só o DONO da empresa
 * ({@see DonoDaEmpresa::confere}: papel Admin#empresa, ativo, com login): superadmin vê a tela mas
 * não mexe no que é do dono. Tudo filtrado pela empresa da sessão (registro de outra empresa = 404
 * de fato: o serviço não acha).
 */
class GerenteController extends Controller
{
    /** A página "Tarefas": `?tarefa=ID` abre já no detalhe daquela tarefa (se for desta empresa). */
    public function tarefas(Request $request, PaginaDasTarefas $pagina): Response
    {
        [$businessId] = $this->dono($request);
        $dados = $pagina->montar($businessId, CarbonImmutable::now());
        $abrir = $request->integer('tarefa');

        return Inertia::render('Forja/Motor/Tarefas', $dados + ['abrir' => $abrir > 0 ? $abrir : null]);
    }

    public function trabalhoFeito(Request $request, int $trabalho, TrabalhosDoGerente $trabalhos): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);

        return self::volta($trabalhos->marcarFeito($businessId, $trabalho, $userId, CarbonImmutable::now()), 'trabalho');
    }

    public function trabalhoParar(Request $request, int $trabalho, TrabalhosDoGerente $trabalhos): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);

        return self::volta($trabalhos->parar($businessId, $trabalho, $userId, CarbonImmutable::now()), 'trabalho');
    }

    public function trabalhoRetomar(Request $request, int $trabalho, TrabalhosDoGerente $trabalhos): RedirectResponse
    {
        [$businessId] = $this->dono($request);

        return self::volta($trabalhos->retomar($businessId, $trabalho, CarbonImmutable::now()), 'trabalho');
    }

    /** A orientação do dono entra nos passos da tarefa (UC-MOTOR-470). */
    public function trabalhoOrientar(Request $request, int $trabalho, TrabalhosDoGerente $trabalhos): RedirectResponse
    {
        [$businessId] = $this->dono($request);
        $dados = $request->validate(['texto' => ['required', 'string', 'max:300']]);

        return self::volta($trabalhos->orientar($businessId, $trabalho, (string) $dados['texto'], CarbonImmutable::now()), 'trabalho');
    }

    /** O dono assume a tarefa; a Jana espera (UC-MOTOR-471). */
    public function trabalhoAssumir(Request $request, int $trabalho, TrabalhosDoGerente $trabalhos): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);

        return self::volta($trabalhos->assumir($businessId, $trabalho, $userId, CarbonImmutable::now()), 'trabalho');
    }

    public function trabalhoDevolver(Request $request, int $trabalho, TrabalhosDoGerente $trabalhos): RedirectResponse
    {
        [$businessId] = $this->dono($request);

        return self::volta($trabalhos->devolver($businessId, $trabalho, CarbonImmutable::now()), 'trabalho');
    }

    public function rotinaPausar(Request $request, int $rotina, RotinasDoDono $rotinas): RedirectResponse
    {
        [$businessId] = $this->dono($request);

        return self::volta($rotinas->pausar($businessId, $rotina), 'rotina');
    }

    public function rotinaRetomar(Request $request, int $rotina, RotinasDoDono $rotinas): RedirectResponse
    {
        [$businessId] = $this->dono($request);

        return self::volta($rotinas->retomar($businessId, $rotina, CarbonImmutable::now()), 'rotina');
    }

    public function rotinaConfirmar(Request $request, int $rotina, RotinasDoDono $rotinas): RedirectResponse
    {
        [$businessId] = $this->dono($request);
        $dados = $request->validate(['escolha' => ['required', 'integer', 'min:1']]);

        return self::volta($rotinas->confirmar($businessId, $rotina, (int) $dados['escolha'], CarbonImmutable::now()), 'rotina');
    }

    public function rotinaApagar(Request $request, int $rotina, RotinasDoDono $rotinas): RedirectResponse
    {
        [$businessId] = $this->dono($request);

        return self::volta($rotinas->apagar($businessId, $rotina), 'rotina');
    }

    /** @return array{0: int, 1: int} empresa da sessão e o dono */
    private function dono(Request $request): array
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        abort_if($businessId <= 0 || $user === null, 403);
        abort_unless(app(DonoDaEmpresa::class)->confere($businessId, (int) $user->id), 403, 'Só o dono da empresa mexe nas tarefas e rotinas do gerente.');

        return [$businessId, (int) $user->id];
    }

    /** @param  array{ok: bool, mensagem: string}  $r */
    private static function volta(array $r, string $campo): RedirectResponse
    {
        return $r['ok']
            ? back()->with('status', ['success' => 1, 'msg' => $r['mensagem']])
            : back()->withErrors([$campo => $r['mensagem']]);
    }
}
