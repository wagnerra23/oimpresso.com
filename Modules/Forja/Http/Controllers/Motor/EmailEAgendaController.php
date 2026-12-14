<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\EmailEAgenda\ConexaoDoDono;
use Modules\Forja\Services\Motor\EmailEAgenda\Provedores;
use Symfony\Component\HttpFoundation\Response;

/**
 * "E-mail e agenda" do dono (onda C, US-FORJA-018): o gerente lê o Gmail e a Google Agenda ou o
 * Outlook e o calendário do dono, só leitura, para o resumo da manhã e os avisos.
 *
 * - `conectar`: manda o dono ao provedor (OAuth com state na sessão e PKCE).
 * - `retorno`: o provedor devolve o dono aqui; confere o state e guarda os tokens criptografados.
 * - `desconectar`: apaga os tokens e o que foi lido.
 * - `aviso`: liga ou desliga o aviso de compromisso que começa na próxima hora.
 *
 * Só o DONO da empresa da sessão ({@see DonoDaEmpresa::confere}); o superadmin vê a tela do motor
 * mas não conecta o e-mail de ninguém. Nenhuma rota envia e-mail ou mexe na agenda.
 */
class EmailEAgendaController extends Controller
{
    public function conectar(Request $request, string $provedor, ConexaoDoDono $conexao): Response
    {
        [$businessId, $userId] = $this->dono($request);
        $r = $conexao->iniciar($request, $businessId, $userId, $provedor);
        if (! $r['ok'] || ! isset($r['url'])) {
            return self::paraOMotor(false, $r['mensagem']);
        }

        // provedor de fora: o navegador sai do sistema (o Inertia troca a página inteira)
        return Inertia::location($r['url']);
    }

    public function retorno(Request $request, string $provedor, ConexaoDoDono $conexao): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);
        abort_unless(Provedores::existe($provedor), 404);
        $r = $conexao->concluir($request, $businessId, $userId, $provedor);

        return self::paraOMotor($r['ok'], $r['mensagem']);
    }

    public function desconectar(Request $request, string $provedor, ConexaoDoDono $conexao): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);
        $r = $conexao->desconectar($businessId, $userId, $provedor);

        return $r['ok']
            ? back()->with('status', ['success' => 1, 'msg' => $r['mensagem']])
            : back()->withErrors(['email_agenda' => $r['mensagem']]);
    }

    public function aviso(Request $request, ConexaoDoDono $conexao): RedirectResponse
    {
        [$businessId, $userId] = $this->dono($request);
        $dados = $request->validate(['ligado' => ['required', 'boolean']]);
        $r = $conexao->mudarAviso($businessId, $userId, (bool) $dados['ligado']);

        return $r['ok']
            ? back()->with('status', ['success' => 1, 'msg' => $r['mensagem']])
            : back()->withErrors(['email_agenda' => $r['mensagem']]);
    }

    /** @return array{0: int, 1: int} empresa da sessão e o dono */
    private function dono(Request $request): array
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        abort_if($businessId <= 0 || $user === null, 403);
        abort_unless(app(DonoDaEmpresa::class)->confere($businessId, (int) $user->id), 403, 'Só o dono da empresa conecta o e-mail e a agenda.');

        return [$businessId, (int) $user->id];
    }

    private static function paraOMotor(bool $ok, string $mensagem): RedirectResponse
    {
        $volta = redirect('/forja/motor#email-e-agenda');

        return $ok
            ? $volta->with('status', ['success' => 1, 'msg' => $mensagem])
            : $volta->withErrors(['email_agenda' => $mensagem]);
    }
}
