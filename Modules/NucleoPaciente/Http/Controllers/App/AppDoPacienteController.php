<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Http\Controllers\App;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Entities\PortalToken;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\AgendaDoApp;
use Modules\NucleoPaciente\Services\Portal\AparelhosDoPortal;
use Modules\NucleoPaciente\Services\Portal\ConsentimentosDoApp;
use Modules\NucleoPaciente\Services\Portal\ExtensoesDoPortal;
use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal;

/**
 * App do paciente no núcleo (ADR 0485 D4, etapa 2 · US-NP-015): `/paciente/{token}`.
 *
 * Público, sem login: o paciente não é usuário do sistema e o business viaja ASSINADO no token
 * (AcessoDoPortal). Nada aparece antes do PIN e do consentimento de teleatendimento — isso é
 * decidido aqui, no servidor. Depois deles, o início mostra a clínica, as próximas consultas de todas
 * as agendas e os cartões de cada módulo (Fisioterapia, TO…), que levam às telas do dono.
 *
 * O PIN aceito aqui vale também no Fisio e vice-versa: a sessão é a mesma (`fisio_portal.<id>`).
 */
class AppDoPacienteController extends Controller
{
    public const CANAL = 'app';

    /** Finalidades opcionais oferecidas junto com o teleatendimento na entrada. */
    private const OPCIONAIS = ['whatsapp'];

    public function __construct(
        private readonly AcessoDoPortal $acesso,
        private readonly SessaoDoPortal $sessao,
        private readonly AparelhosDoPortal $aparelhos,
        private readonly ConsentimentosDoApp $consentimentos,
    ) {}

    public function show(Request $request, string $token): Response
    {
        $linha = $this->acesso->resolver($token);
        if ($linha === null) {
            return Inertia::render('NucleoPaciente/Public/App', ['erro' => 'link_invalido', 'etapa' => null, 'token' => $token]);
        }

        if (! $this->sessao->pinAceito($request, $linha)) {
            return Inertia::render('NucleoPaciente/Public/App', [
                'erro' => null,
                'etapa' => 'pin',
                'token' => $token,
                'tentativas_restantes' => $this->acesso->tentativasRestantes($linha),
                'lembrar_dias' => $this->aparelhos->dias(),
            ]);
        }

        $paciente = $this->pacienteDe($linha);
        $base = ['erro' => null, 'token' => $token, 'clinica' => $this->nomeClinica($paciente)];

        $clinico = $this->acesso->exigeTeleatendimento((int) $paciente->business_id);
        if ($clinico && ! $this->consentimentos->vigente($paciente, ConsentimentosDoApp::TELEATENDIMENTO)) {
            return Inertia::render('NucleoPaciente/Public/App', $base + [
                'etapa' => 'consentimento',
                'consentimento' => $this->termo(ConsentimentosDoApp::TELEATENDIMENTO),
                'opcionais' => array_map(fn (string $f) => $this->termo($f), array_values(array_intersect(self::OPCIONAIS, $this->consentimentos->finalidades()))),
            ]);
        }

        return Inertia::render('NucleoPaciente/Public/App', $base + [
            'etapa' => 'inicio',
            'primeiro_nome' => $this->primeiroNome($paciente),
            'consultas' => app(AgendaDoApp::class)->proximas($paciente, $token),
            'cartoes' => app(ExtensoesDoPortal::class)->cartoes($paciente, $token),
            // Sem pacote clínico, os termos do app (teleatendimento e cia.) não se aplicam: a pessoa
            // cuida das autorizações dela na área de cada módulo (ex.: a da associação).
            'consentimentos' => $clinico ? array_map(
                fn (string $f) => $this->termo($f) + ['ativo' => $this->consentimentos->vigente($paciente, $f)],
                $this->consentimentos->finalidades(),
            ) : [],
        ]);
    }

    /** 200 aceito · 422 `pin_invalido` + restantes · 423 `bloqueado` · 404 `link_invalido`. */
    public function pin(Request $request, string $token): JsonResponse
    {
        $linha = $this->acesso->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }

        $pin = $request->input('pin');
        $r = $this->acesso->conferirPin($linha, is_scalar($pin) ? (string) $pin : '');
        if ($r['resultado'] === AcessoDoPortal::PIN_BLOQUEADO) {
            return response()->json(['erro' => 'bloqueado', 'tentativas_restantes' => 0], 423);
        }
        if ($r['resultado'] === AcessoDoPortal::PIN_INVALIDO) {
            return response()->json(['erro' => 'pin_invalido', 'tentativas_restantes' => $r['tentativas_restantes']], 422);
        }

        // Troca o ID da sessão ao entrar (anti session fixation) e guarda o acesso SÓ deste token.
        $request->session()->migrate(true);
        $request->session()->put($this->sessao->chave($linha), true);

        $resposta = response()->json(['ok' => true]);
        if ($request->boolean('lembrar')) {
            $resposta->withCookie(cookie(
                $this->aparelhos->nomeCookie($linha),
                $this->aparelhos->lembrar($linha),
                $this->aparelhos->dias() * 24 * 60,
                '/paciente',
                null,
                null,   // secure: segue config('session.secure')
                true,   // httpOnly
                false,
                'lax',
            ));
        }

        return $resposta;
    }

    /** Aceite de uma finalidade (versão SEMPRE da config). 201 criou · 200 já aceito. */
    public function consentir(Request $request, string $token): JsonResponse
    {
        $linha = $this->acesso->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $this->sessao->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }

        $dados = $request->validate([
            'purpose' => ['required', 'string', 'in:'.implode(',', $this->consentimentos->finalidades())],
            'aceito' => ['accepted'],
        ]);
        $r = $this->consentimentos->conceder($this->pacienteDe($linha), (string) $dados['purpose'], $request->ip(), self::CANAL);

        return response()->json([
            'purpose' => $r['consentimento']->purpose,
            'version' => $r['consentimento']->version,
            'granted_at' => $r['consentimento']->granted_at->toIso8601String(),
        ], $r['criado'] ? 201 : 200);
    }

    /** Revogação pelo próprio paciente. A linha fica, com `revoked_at`. */
    public function revogar(Request $request, string $token, string $purpose): JsonResponse
    {
        $linha = $this->acesso->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $this->sessao->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        if (! in_array($purpose, $this->consentimentos->finalidades(), true)) {
            return response()->json(['erro' => 'finalidade_invalida'], 422);
        }

        return response()->json(['revogados' => $this->consentimentos->revogar($this->pacienteDe($linha), $purpose)]);
    }

    private function pacienteDe(PortalToken $linha): Paciente
    {
        $p = $linha->getRelation('paciente');
        abort_unless($p instanceof Paciente, 404);

        return $p;
    }

    /** @return array{purpose: string, version: ?string} */
    private function termo(string $finalidade): array
    {
        return ['purpose' => $finalidade, 'version' => $this->consentimentos->versaoVigente($finalidade)];
    }

    private function nomeClinica(Paciente $paciente): ?string
    {
        $nome = \App\Business::query()->whereKey($paciente->business_id)->value('name');

        return is_string($nome) ? $nome : null;
    }

    /** Só o primeiro nome, para a saudação (nada além disso do cadastro vai para a tela). */
    private function primeiroNome(Paciente $paciente): ?string
    {
        $nome = trim((string) ($paciente->contact?->first_name ?: $paciente->contact?->name ?? ''));

        return $nome === '' ? null : explode(' ', $nome)[0];
    }

    private function linkInvalido(): JsonResponse
    {
        return response()->json(['erro' => 'link_invalido'], 404);
    }
}
