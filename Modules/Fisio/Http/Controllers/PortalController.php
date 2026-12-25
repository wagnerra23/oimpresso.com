<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Entities\DocumentoPaciente;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Entities\PortalToken;
use Modules\Fisio\Entities\Program;
use Modules\Fisio\Entities\ProgramItem;
use Modules\Fisio\Entities\Study;
use Modules\Fisio\Services\AparelhosDoPortal;
use Modules\Fisio\Services\CheckinDoPortal;
use Modules\Fisio\Services\Consentimentos;
use Modules\Fisio\Services\DiaLocal;
use Modules\Fisio\Services\DocumentosDoPaciente;
use Modules\Fisio\Services\ExtensoesDoPortal;
use Modules\Fisio\Services\JogoService;
use Modules\Fisio\Services\Laudo\LaudoBiopsicossocialDocumento;
use Modules\Fisio\Services\Pesquisa\EstudoService;
use Modules\Fisio\Services\PortalTokenService;
use Modules\Fisio\Services\PreAnamneseDoPortal;
use Modules\Fisio\Services\Questionarios\PedidosDeQuestionario;
use Modules\Fisio\Services\SessaoDoPortal;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;

/**
 * Portal público do paciente — `/fisio/p/{token}` (US-FISIO-007a/007b; ADR 0437 §4 a §7).
 *
 * Sem conta no sistema e sem middleware de admin: quem abre é o paciente, com o link que a
 * clínica gerou e o PIN que a fisioterapeuta passou. Etapas, nesta ordem e sem atalho:
 *   1. `pin`           — link válido; nenhum dado clínico sai antes do PIN (UC-FPP-01). Aparelho
 *                        lembrado por 30 dias pula o PIN (UC-FPP-22/23);
 *   2. `consentimento` — PIN certo, mas sem o consentimento de teleatendimento na versão
 *                        vigente: nada do programa sai (UC-FPP-05);
 *   3. `hoje`          — o programa ativo do PRÓPRIO paciente, da PRÓPRIA clínica, o estado do
 *                        jogo e o "Como foi hoje". Com dor ≥ limiar ou sinal de alerta no dia,
 *                        `modo=pausa`: só a instrução escrita pelo profissional (UC-FPP-19).
 *
 * Uma página Inertia só (`Fisio/Public/Portal`): as telas Entrada, Hoje e Check-in são
 * componentes dela, escolhidos pela `etapa` que o SERVIDOR decide.
 *
 * Toda falha de link (malformado, adulterado, expirado, revogado, substituído, paciente
 * bloqueado, clínica sem o pacote) é o MESMO estado vazio `link_invalido` (UC-FPP-02/07).
 *
 * Sessão do paciente: o PIN aceito fica na sessão amarrado ao ID da linha do token
 * (`fisio_portal.<id>`). Link novo ou revogado = linha nova ou morta, então a sessão antiga
 * não vale para ele. O business nunca vem de parâmetro: vem assinado no token e cada leitura
 * filtra por ele (ADR 0093).
 */
class PortalController extends Controller
{
    public const CANAL = 'portal';

    public function __construct(
        private readonly PortalTokenService $tokens,
        private readonly Consentimentos $consentimentos,
        private readonly AparelhosDoPortal $aparelhos,
        private readonly CheckinDoPortal $checkins,
        private readonly JogoService $jogo,
        private readonly PreAnamneseDoPortal $preAnamnese,
    ) {
    }

    public function show(Request $request, string $token): Response|SymfonyResponse
    {
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            // ADR 0485 D4 (etapa 2): link válido de paciente sem ficha no Fisio é do app do núcleo.
            if (app(\Modules\NucleoPaciente\Services\Portal\AcessoDoPortal::class)->paciente($token) !== null) {
                return redirect('/paciente/'.$token);
            }

            return Inertia::render('Fisio/Public/Portal', ['erro' => 'link_invalido', 'etapa' => null, 'token' => $token]);
        }

        if (! $this->pinAceito($request, $linha)) {
            return Inertia::render('Fisio/Public/Portal', [
                'erro' => null,
                'etapa' => 'pin',
                'token' => $token,
                'tentativas_restantes' => $this->tokens->tentativasRestantes($linha),
                'lembrar_dias' => $this->aparelhos->dias(),
            ]);
        }

        $paciente = $this->pacienteDe($linha);
        $base = ['erro' => null, 'token' => $token, 'clinica' => $this->nomeClinica($paciente)];

        if (! $this->consentimentos->vigente($paciente, Consentimentos::TELEATENDIMENTO)) {
            return Inertia::render('Fisio/Public/Portal', $base + [
                'etapa' => 'consentimento',
                'consentimento' => [
                    'purpose' => Consentimentos::TELEATENDIMENTO,
                    'version' => $this->consentimentos->versaoVigente(Consentimentos::TELEATENDIMENTO),
                ],
                'opcionais' => $this->opcionais(),
                'telefone' => \App\Support\TelefoneDaEmpresa::de((int) $paciente->business_id),
            ]);
        }

        $deHoje = $this->checkins->checkinDeHoje($paciente);
        $modo = $this->checkins->modo($paciente, $deHoje);
        $comum = $base + [
            'etapa' => 'hoje',
            'modo' => $modo,
            'jogo' => $this->jogo->estado($paciente),
            'consentimentos' => $this->consentimentos->situacao($paciente),
            // Etapa 07 P-02: estudos que o paciente aceitou; em Configurações ele sai de cada um.
            'estudos_pesquisa' => $this->consentimentos->estudos($paciente),
            // Etapa 07 P-05: avaliação do estudo em aberto (a clínica aplica na sessão).
            'avaliacoes_estudo' => app(EstudoService::class)->avaliacoesAbertas($paciente, now()),
            // Pré-anamnese (Lote 5): as opções só enquanto o paciente não respondeu.
            'pre_anamnese' => $this->preAnamnese->respondida($paciente) ? null : [
                'regioes' => PreAnamneseDoPortal::REGIOES,
                'desde' => PreAnamneseDoPortal::DESDE,
                'sinais' => $this->preAnamnese->sinais(),
            ],
            'registrado_hoje' => $deHoje !== null,
            // Envio de exame ou receita (US-FISIO-063 parte 4): consentimento próprio e os últimos envios,
            // só tipo, data e situação (sem arquivo, transcrição nem motivo de recusa).
            'envio_documentos' => [
                'consentido' => $this->consentimentos->vigente($paciente, Consentimentos::DOCUMENTOS),
                'version' => $this->consentimentos->versaoVigente(Consentimentos::DOCUMENTOS),
                'tipos' => DocumentoPaciente::TIPOS,
                'enviados' => app(DocumentosDoPaciente::class)->enviadosPeloPortal($paciente),
            ],
            // Laudo biopsicossocial (US-FISIO-060, UC-FBP-16): só os finalizados e vigentes, para o paciente baixar.
            'laudos_bps' => app(LaudoBiopsicossocialDocumento::class)->finalizadosDoPortal($paciente),
            // Documentos que a clínica emitiu para ele (US-FISIO-090): só tipo e data na lista; o PDF passa pelos mesmos portões.
            'documentos_clinica' => array_map(fn (array $d) => ['id' => $d['id'], 'titulo' => $d['titulo'], 'emitido_em' => $d['emitido_em']],
                app(\Modules\Fisio\Services\Documentos\DocumentosDaClinica::class)->doPaciente($paciente)),
            // "Baixar meu histórico" (ADR 0459 D7, US-NP-003, UC-FPP-63): só com o pacote do núcleo ligado,
            // o mesmo portão da rota fisio.portal.historico.json (que segue dando 404 sem ele).
            'baixar_historico' => (bool) app(ModuleUtil::class)->hasThePermissionInSubscription((int) $paciente->business_id, Nucleo::PACOTE, 'superadmin_package'),
            // O portal só guarda check-in na fila offline quando o aparelho é lembrado (UC-FPP-31).
            'guardar_offline' => $this->lembrado($request, $linha),
            // Cartões de outros módulos da linha de cuidado (US-TO-004): também no dia de pausa.
            'extensoes' => app(ExtensoesDoPortal::class)->cartoes($paciente, $token),
        ];

        if ($modo === CheckinDoPortal::MODO_PAUSA) {
            // Dia de pausa: nada de "faça mais" — só a palavra do profissional (Anvisa, UC-FPP-19).
            return $this->offline($request, $linha, Inertia::render('Fisio/Public/Portal', $comum + ['instrucao' => $this->checkins->instrucao($paciente)]));
        }

        $programa = $this->checkins->programaAtivo($paciente);

        return $this->offline($request, $linha, Inertia::render('Fisio/Public/Portal', $comum + [
            'hoje' => ['itens' => $this->itensDeHoje($programa)],
            'crise' => ['itens' => $this->checkins->versaoDeCrise($programa)],
            'relato' => $deHoje !== null ? $this->relatoDeHoje($deHoje) : null,
            'red_flags' => array_values(array_map('strval', (array) config('fisio.red_flags', []))),
            // Missões, desafio e medalhas (T-08c): só fora da pausa — no dia ruim o jogo sai da tela.
            'constancia' => $this->jogo->constancia($paciente),
            // Ritmo da semana e das últimas 7 semanas (US-FISIO-074): só dias cumpridos, nunca dor.
            'ritmo' => $this->jogo->ritmo($paciente),
            // Questionário pedido pela clínica (US-FISIO-011): só com o texto da versão BR conferido; sem pontuação.
            // Fora da pausa, como o jogo: no dia ruim o portal só mostra a palavra do profissional.
            'questionarios' => app(PedidosDeQuestionario::class)->paraOPortal($paciente),
        ]));
    }

    /**
     * Desafio semanal (T-08c · UC-FPP-34): aceitar com meta n−1 ou n, ou recusar. Mesmos portões
     * do check-in. 200 decidido · 409 sem oferta hoje ou semana já decidida · 422 meta inválida.
     * Recusar não tira XP: só grava a recusa.
     */
    public function desafio(Request $request, string $token): JsonResponse
    {
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $this->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $paciente = $this->pacienteDe($linha);
        if (! $this->consentimentos->vigente($paciente, Consentimentos::TELEATENDIMENTO)) {
            return response()->json(['erro' => 'consentimento_pendente'], 403);
        }

        $dados = $request->validate([
            'aceitar' => ['required', 'boolean'],
            'meta' => ['nullable', 'integer', 'between:1,7'],
        ]);
        $aceitar = (bool) $dados['aceitar'];
        $meta = isset($dados['meta']) ? (int) $dados['meta'] : null;
        if ($aceitar && ! in_array($meta, JogoService::opcoesDeMeta((int) $paciente->sessions_per_week), true)) {
            return response()->json(['erro' => 'meta_invalida'], 422);
        }
        if (! $this->jogo->decidirDesafio($paciente, $aceitar, $meta)) {
            return response()->json(['erro' => 'sem_oferta'], 409);
        }

        return response()->json(['constancia' => $this->jogo->constancia($paciente)]);
    }

    /**
     * Manifesto do app instalável (etapa 02 §3.6 · UC-FPP-26). Um por link: o app instalado abre
     * direto no programa do paciente. Não consulta o banco e não diz o nome da clínica — o
     * manifesto é público e vem antes do PIN; o nome aparece dentro do app depois da entrada.
     */
    /**
     * Entrada do app instalado pela Google Play (UC-FPP-29). Sem token não há paciente: a tela só
     * orienta a abrir o link da clínica. Não consulta o banco.
     */
    public function app(): Response
    {
        return Inertia::render('Fisio/Public/Portal', ['erro' => 'sem_link', 'etapa' => null, 'token' => '']);
    }

    public function manifest(string $token): JsonResponse
    {
        $inicio = '/fisio/p/'.$token;

        return response()->json([
            'id' => $inicio,
            'name' => 'Meu programa de exercícios',
            'short_name' => 'Exercícios',
            'description' => 'Seus exercícios do dia e o registro de como foi, enviados pela sua fisioterapeuta.',
            'start_url' => $inicio,
            'scope' => '/fisio/p/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'lang' => 'pt-BR',
            // Roxo 295 do DS (tokens primary oklch(0.55 0.15 295)) e fundo background oklch(1 0 0).
            'theme_color' => '#795bbf',
            'background_color' => '#ffffff',
            'icons' => [
                ['src' => '/img/fisio-portal-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/img/fisio-portal-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/img/fisio-portal-512-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    /**
     * Autoriza o service worker a guardar esta tela para abrir sem rede (UC-FPP-27) — só em
     * aparelho LEMBRADO. Com o PIN só na sessão, o programa não fica no aparelho: senão a cópia
     * guardada abriria sem PIN depois que a sessão acabasse. Sem este cabeçalho o SW apaga a cópia.
     */
    private function offline(Request $request, PortalToken $linha, Response $tela): SymfonyResponse
    {
        $resposta = $tela->toResponse($request);
        $resposta->headers->set('X-Fisio-Offline', $this->lembrado($request, $linha) ? 'guardar' : 'nao-guardar');

        return $resposta;
    }

    /** Aparelho lembrado deste token (cookie) — só nele o programa e a fila ficam no aparelho. */
    private function lembrado(Request $request, PortalToken $linha): bool
    {
        return $this->aparelhos->reconhece($linha, $request->cookie($this->aparelhos->nomeCookie($linha)));
    }

    /**
     * 200 aceito · 422 `pin_invalido` + restantes · 423 `bloqueado` · 404 `link_invalido`.
     * Com `lembrar=true`, o aparelho fica lembrado por 30 dias (cookie httpOnly cifrado).
     */
    public function pin(Request $request, string $token): JsonResponse
    {
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }

        $pin = $request->input('pin');
        $r = $this->tokens->conferirPin($linha, is_scalar($pin) ? (string) $pin : '');

        if ($r['resultado'] === PortalTokenService::PIN_BLOQUEADO) {
            return response()->json(['erro' => 'bloqueado', 'tentativas_restantes' => 0], 423);
        }
        if ($r['resultado'] === PortalTokenService::PIN_INVALIDO) {
            return response()->json(['erro' => 'pin_invalido', 'tentativas_restantes' => $r['tentativas_restantes']], 422);
        }

        // Troca o ID da sessão ao entrar (anti session fixation) sem trocar o token CSRF da página,
        // e guarda o acesso SÓ deste token.
        $request->session()->migrate(true);
        $request->session()->put($this->chaveSessao($linha), true);

        $resposta = response()->json(['ok' => true]);
        if ($request->boolean('lembrar')) {
            $resposta->withCookie(cookie(
                $this->aparelhos->nomeCookie($linha),
                $this->aparelhos->lembrar($linha),
                $this->aparelhos->dias() * 24 * 60,
                '/fisio/p',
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
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $this->pinAceito($request, $linha)) {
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

    /** Revogação pelo próprio paciente. A linha fica, com `revoked_at` (ADR 0437 §7). */
    public function revogar(Request $request, string $token, string $purpose): JsonResponse
    {
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $this->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        if (! in_array($purpose, $this->consentimentos->finalidades(), true)) {
            return response()->json(['erro' => 'finalidade_invalida'], 422);
        }

        return response()->json(['revogados' => $this->consentimentos->revogar($this->pacienteDe($linha), $purpose)]);
    }

    /**
     * Revogação da pesquisa de UM estudo pelo próprio paciente (etapa 07 P-02). O estudo é
     * procurado só na empresa do token: estudo de outra clínica responde 404, como inexistente.
     * O que já foi coletado segue a regra escrita no TCLE.
     */
    public function revogarPesquisa(Request $request, string $token, int $study): JsonResponse
    {
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $this->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $paciente = $this->pacienteDe($linha);
        $estudo = Study::withoutGlobalScopes() // SUPERADMIN: portal público sem sessão; filtra pelo business do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->whereKey($study)
            ->first();
        if ($estudo === null) {
            return response()->json(['erro' => 'estudo_inexistente'], 404);
        }

        $revogados = $this->consentimentos->revogarPesquisa($paciente, $estudo);
        // Revogar tira o participante do estudo a partir de hoje (etapa 07 P-04).
        app(EstudoService::class)->sairPorRevogacao($paciente, $estudo);

        return response()->json(['revogados' => $revogados]);
    }

    /**
     * Pré-anamnese (Lote 5). Mesmos portões do check-in. 201 gravou · 409 já respondida · 422 inválida.
     */
    public function preAnamnese(Request $request, string $token): JsonResponse
    {
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $this->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $paciente = $this->pacienteDe($linha);
        if (! $this->consentimentos->vigente($paciente, Consentimentos::TELEATENDIMENTO)) {
            return response()->json(['erro' => 'consentimento_pendente'], 403);
        }

        $dados = $request->validate([
            'regioes' => ['required', 'array', 'min:1', 'max:10'],
            'regioes.*' => ['string', Rule::in(PreAnamneseDoPortal::REGIOES)],
            'desde' => ['required', 'string', Rule::in(PreAnamneseDoPortal::DESDE)],
            'dor' => ['required', 'integer', 'between:0,10'],
            'piora_melhora' => ['nullable', 'string', 'max:280'],
            'sinais' => ['present', 'array', 'max:10'],
            'sinais.*' => ['string', Rule::in($this->preAnamnese->sinais())],
        ]);

        return $this->preAnamnese->registrar($paciente, $dados)
            ? response()->json(['ok' => true], 201)
            : response()->json(['erro' => 'ja_respondida'], 409);
    }

    /**
     * "Como foi hoje" (US-FISIO-007b). Portões: link, PIN (ou aparelho lembrado) e
     * consentimento de teleatendimento. 201 criou o dia · 200 atualizou (reenvio) · 422 inválido.
     * Em dia de pausa a resposta é SÓ {modo, instrucao, checkin_id} (UC-FPP-19).
     */
    public function checkin(Request $request, string $token): JsonResponse
    {
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $this->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $paciente = $this->pacienteDe($linha);
        if (! $this->consentimentos->vigente($paciente, Consentimentos::TELEATENDIMENTO)) {
            return response()->json(['erro' => 'consentimento_pendente'], 403);
        }

        $dados = $request->validate([
            'done_item_ids' => ['present', 'array', 'max:100'],
            'done_item_ids.*' => ['integer'],
            'vezes' => ['nullable', 'array', 'max:100'],
            'vezes.*' => ['integer', 'min:0', 'max:50'],
            'pain' => ['nullable', 'integer', 'between:0,10'],
            'effort' => ['required', 'string', Rule::in(CheckinDoPortal::ESFORCOS)],
            'note' => ['nullable', 'string', 'max:'.CheckinDoPortal::NOTA_MAX],
            'red_flags' => ['nullable', 'array', 'max:20'],
            'red_flags.*' => ['string', Rule::in((array) config('fisio.red_flags', []))],
            'crisis' => ['nullable', 'boolean'],
            'chave' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{8,64}$/'],
            'dia' => ['nullable', 'date_format:Y-m-d'],
            'offline' => ['nullable', 'boolean'],
        ]);

        // Fila offline (UC-FPP-30..32): o check-in guardado no aparelho só vale no dia em que o
        // paciente o fez, e só existe em aparelho lembrado. Nos dois casos nada é gravado.
        if (isset($dados['dia']) && $dados['dia'] !== DiaLocal::de(now())) {
            return response()->json(['erro' => 'dia_passou'], 422);
        }
        if (($dados['offline'] ?? false) && ! $this->lembrado($request, $linha)) {
            return response()->json(['erro' => 'fila_so_aparelho_lembrado'], 403);
        }

        $r = $this->checkins->registrar($paciente, $dados);
        $status = $r['criado'] ? 201 : 200;
        $checkin = $r['checkin'];

        if ($this->checkins->modo($paciente, $checkin) === CheckinDoPortal::MODO_PAUSA) {
            return response()->json([
                'modo' => CheckinDoPortal::MODO_PAUSA,
                'instrucao' => $this->checkins->instrucao($paciente),
                'checkin_id' => (int) $checkin->id,
            ], $status);
        }

        return response()->json([
            'modo' => CheckinDoPortal::MODO_NORMAL,
            'checkin_id' => (int) $checkin->id,
            'xp_ganho' => $r['xp_ganho'],
            'jogo' => $this->jogo->estado($paciente),
            'constancia' => $this->jogo->constancia($paciente),
        ], $status);
    }

    /** Paciente que o PortalTokenService já resolveu (business do token, não bloqueado). */
    private function pacienteDe(PortalToken $linha): Patient
    {
        $p = $linha->getRelation('patient');
        abort_unless($p instanceof Patient, 404);

        return $p;
    }

    /** PIN aceito nesta sessão, ou aparelho lembrado deste mesmo token (SessaoDoPortal). */
    private function pinAceito(Request $request, PortalToken $linha): bool
    {
        return app(SessaoDoPortal::class)->pinAceito($request, $linha);
    }

    private function chaveSessao(PortalToken $linha): string
    {
        return app(SessaoDoPortal::class)->chave($linha);
    }

    private function linkInvalido(): JsonResponse
    {
        return response()->json(['erro' => 'link_invalido'], 404);
    }

    /** Nome da clínica para o texto do consentimento (ADR 0437 §7: o termo nomeia quem trata). */
    private function nomeClinica(Patient $paciente): ?string
    {
        $nome = \App\Business::query()->whereKey($paciente->business_id)->value('name');

        return is_string($nome) ? $nome : null;
    }

    /** @return list<array{purpose: string, version: string|null}> finalidades opcionais oferecidas junto */
    private function opcionais(): array
    {
        return array_map(
            fn (string $f) => ['purpose' => $f, 'version' => $this->consentimentos->versaoVigente($f)],
            array_values(array_intersect(['whatsapp', 'camera'], $this->consentimentos->finalidades())),
        );
    }

    /**
     * O relato de HOJE (para o paciente corrigir). Só o dia corrente: nenhuma série de dor
     * sai para o portal (UC-FPP-20) — a chave da dor é `dor`, nunca o nome da coluna.
     *
     * @return array<string, mixed>
     */
    private function relatoDeHoje(Checkin $c): array
    {
        return [
            'feitos' => array_values(array_map('intval', (array) ($c->done_item_ids ?? []))),
            'dor' => $c->pain !== null ? (int) $c->pain : null,
            'esforco' => $c->effort,
            'observacao' => $c->note,
            'crise' => (bool) $c->crisis,
        ];
    }

    /**
     * Itens do programa ativo — só o que o paciente precisa para fazer o exercício: nome, passos,
     * dose e os cuidados da biblioteca. Nada de queixa, marcador de condição, aviso de
     * contraindicação nem série de dor (ADR 0437 §5).
     *
     * @return list<array<string, mixed>>
     */
    private function itensDeHoje(?Program $programa): array
    {
        if ($programa === null) {
            return [];
        }

        return ProgramItem::withoutGlobalScopes() // SUPERADMIN: portal público sem sessão; filtra pelo business do token.
            ->where('business_id', (int) $programa->business_id)
            ->where('program_id', $programa->id)
            ->with(['exercise' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'name', 'steps', 'safety_notes'])]) // SUPERADMIN: exercício do item já filtrado pelo business acima.
            ->orderBy('position')
            ->get()
            ->map(fn (ProgramItem $i) => [
                'id' => (int) $i->id,
                'nome' => $i->exercise?->name,
                'passos' => $i->exercise?->steps ?? [],
                'cuidados' => $i->exercise?->safety_notes ?? [],
                'sets' => $i->sets !== null ? (int) $i->sets : null,
                'reps' => $i->reps !== null ? (int) $i->reps : null,
                'hold_s' => $i->hold_s !== null ? (int) $i->hold_s : null,
                'times_per_day' => max(1, (int) $i->times_per_day),
                'notes' => $i->notes,
            ])
            ->all();
    }
}
