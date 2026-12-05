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
use Modules\NucleoPaciente\Services\Portal\AutorizacoesDasOrigens;
use Modules\NucleoPaciente\Services\Portal\ConsentimentosDoApp;
use Modules\NucleoPaciente\Services\Portal\DiarioDoApp;
use Modules\NucleoPaciente\Services\Portal\ExtensoesDoPortal;
use Modules\NucleoPaciente\Services\Portal\LembretesDoApp;
use Modules\NucleoPaciente\Services\Portal\MarcaDoApp;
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

        if (! $this->consentimentos->vigente($paciente, ConsentimentosDoApp::TELEATENDIMENTO)) {
            return Inertia::render('NucleoPaciente/Public/App', $base + [
                'etapa' => 'consentimento',
                'consentimento' => $this->termo(ConsentimentosDoApp::TELEATENDIMENTO),
                'opcionais' => array_map(fn (string $f) => $this->termo($f), array_values(array_intersect(self::OPCIONAIS, $this->consentimentos->finalidades()))),
            ]);
        }

        $cartoes = app(ExtensoesDoPortal::class)->cartoes($paciente, $token);
        $diario = app(DiarioDoApp::class);

        return Inertia::render('NucleoPaciente/Public/App', $base + [
            'etapa' => 'inicio',
            'primeiro_nome' => $this->primeiroNome($paciente),
            // Hoje (US-ASSOC-039): o diário vem primeiro; as pendências dos cartões, abaixo dele.
            'diario' => [
                'hoje' => $diario->resumo($diario->deHoje($paciente)),
                'perguntas' => $diario->perguntas(),
                'urgencia' => array_values((array) config('nucleopaciente.diario.urgencia', [])),
            ],
            'pendencias' => $this->pendencias($cartoes),
            // US-ASSOC-047: a barra vem do dono que a oferece (a associação); sem ele, não há barra. O cartão
            // marcado `conta` aparece na "Minha conta" (mensalidade, assembleia, direitos), não no Hoje.
            'barra' => $this->primeiro($cartoes, 'barra'),
            'lembretes' => app(LembretesDoApp::class)->situacao($paciente),
            'consultas' => app(AgendaDoApp::class)->proximas($paciente, $token),
            'cartoes' => $cartoes,
            'consentimentos' => array_map(
                fn (string $f) => $this->termo($f) + ['ativo' => $this->consentimentos->vigente($paciente, $f)],
                $this->consentimentos->finalidades(),
            ),
            // ADR 0488 D4 (US-NP-018 passo d): as autorizações da associação na mesma tela, cada uma separada.
            'autorizacoes_extras' => app(AutorizacoesDasOrigens::class)->lista($paciente),
        ]);
    }

    /** 200 aceito · 422 `pin_invalido` + restantes · 423 `bloqueado` · 404 `link_invalido`. */
    /**
     * Digital Asset Links: diz ao Android que o app da Play pode abrir este domínio em tela cheia (TWA).
     * Sem ele o app abre com a barra de endereço do Chrome. Só pacote e digitais públicas.
     */
    public function assetlinks(): JsonResponse
    {
        $declaracoes = [];
        foreach ((array) config('nucleopaciente.apps_android', []) as $app) {
            $declaracoes[] = [
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => (string) $app['pacote'],
                    'sha256_cert_fingerprints' => array_values((array) $app['digitais']),
                ],
            ];
        }

        return response()->json($declaracoes, 200, [], JSON_UNESCAPED_SLASHES);
    }

    /**
     * Entrada sem token: é onde o app VivaFibro da Play abre ao tocar no ícone. Não lê banco nem mostra
     * dado; a tela volta ao último link deste aparelho (guardado no navegador) ou pede para abrir o link.
     */
    public function entrada(): Response
    {
        return Inertia::render('NucleoPaciente/Public/App', ['erro' => 'sem_link', 'etapa' => null, 'token' => '']);
    }

    /**
     * Manifesto do app instalável ([W] 2026-12-05). Público e antes do PIN, como o do Fisio
     * (UC-FPP-26): não abre o token nem diz de quem é — só nome, cor e ícones da marca do endereço.
     * O escopo `/` cobre o app e a Carteira (`/associacoes/m/`), que são o mesmo app para quem usa.
     */
    public function manifest(string $token): JsonResponse
    {
        $marca = MarcaDoApp::atual();
        $inicio = '/paciente/'.rawurlencode($token);

        return response()->json([
            'id' => $inicio,
            'name' => $marca['nome'],
            'short_name' => $marca['curto'],
            'description' => $marca['descricao'],
            'start_url' => $inicio,
            'scope' => '/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'lang' => 'pt-BR',
            'theme_color' => $marca['tema'],
            'background_color' => $marca['fundo'],
            'icons' => $marca['icones'],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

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

    /**
     * @param  list<array<string, mixed>>  $cartoes
     * @return list<array{texto: string, href: string|null}>
     */
    private function pendencias(array $cartoes): array
    {
        $saida = [];
        foreach ($cartoes as $c) {
            foreach ((array) ($c['pendencias'] ?? []) as $p) {
                if (is_array($p) && is_string($p['texto'] ?? null)) {
                    $saida[] = ['texto' => $p['texto'], 'href' => is_string($p['href'] ?? null) ? $p['href'] : null];
                }
            }
        }

        return $saida;
    }

    /** @param  list<array<string, mixed>>  $cartoes */
    private function primeiro(array $cartoes, string $chave): mixed
    {
        foreach ($cartoes as $c) {
            if (isset($c[$chave]) && $c[$chave] !== []) {
                return $c[$chave];
            }
        }

        return null;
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
