<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\ConfirmacaoAssembleia;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Entities\PortalAssociada;
use Modules\Associacoes\Services\AparelhosDaAssociada;
use Modules\Associacoes\Services\Consentimentos;
use Modules\Associacoes\Services\PedidoDeCarteirinha;
use Modules\Associacoes\Services\PortalDoAssociado;
use Modules\Associacoes\Services\Portal\LinkAntigoParaOApp;
use Modules\Associacoes\Services\Portal\PortaDaAssociada;
use Modules\Associacoes\Services\PortalAssociadaService;

/**
 * Área PÚBLICA da associada no app — `/associacoes/m/{token}` (ADR 0451 D6 · US-ASSOC-005).
 * Mesmo padrão do portal do paciente do Fisio (`Modules\Fisio\Http\Controllers\PortalController`).
 *
 * Sem conta no sistema: quem abre é a associada, com o link que a associação gerou e o PIN que
 * recebeu junto. Etapas, nesta ordem e sem atalho:
 *   1. `pin`   — link válido; NENHUM dado sai antes do PIN (UC-AMB-01);
 *   2. `dados` — "Meus dados" (nome, associação, situação, data de entrada) e os consentimentos,
 *                com revogar (UC-AMB-05). O consentimento `associada` não se revoga aqui: é o que
 *                mantém a filiação, e só a associação o encerra.
 *
 * Toda falha de link (malformado, adulterado, expirado, revogado, substituído, associada
 * desligada, empresa sem o pacote) é o MESMO estado vazio `link_invalido` (UC-AMB-02).
 * O business nunca vem de parâmetro: vem assinado no token e cada leitura filtra por ele (ADR 0093).
 */
class PortalAssociadaController extends Controller
{
    public const PAGINA = 'Associacoes/Public/Membro';

    /** Finalidade que só a associação encerra (D5). */
    public const FINALIDADE_FILIACAO = 'associada';

    public function __construct(
        private readonly PortalAssociadaService $tokens,
        private readonly PortaDaAssociada $porta,
    ) {}

    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $linha = $this->porta->abrir($request, $token);
        if ($linha === null) {
            return Inertia::render(self::PAGINA, ['erro' => 'link_invalido', 'etapa' => null, 'token' => $token]);
        }

        // ADR 0488 D3 (US-NP-018 passo c): o link antigo da área leva ao app do paciente da mesma pessoa, com
        // o mesmo PIN. Nada aparece antes do PIN: o app pede o PIN (ou aceita o que já foi digitado aqui).
        if (! $linha->doNucleo && $linha->area !== null) {
            $destino = app(LinkAntigoParaOApp::class)->destino($request, $linha->area, $linha->associada, $linha->liberado);
            if ($destino !== null) {
                return redirect('/paciente/'.$destino);
            }
        }

        if (! $linha->liberado) {
            // ADR 0488: com o link do app do paciente, o PIN é o do app (uma porta só).
            if ($linha->doNucleo || $linha->area === null) {
                return redirect('/paciente/'.$token);
            }

            return Inertia::render(self::PAGINA, [
                'erro' => null,
                'etapa' => 'pin',
                'token' => $token,
                'tentativas_restantes' => $this->tokens->tentativasRestantes($linha->area),
                'lembrar_dias' => app(AparelhosDaAssociada::class)->dias(),
            ]);
        }

        /** @var Associada $associada */
        $associada = $linha->associada;
        $biz = $linha->businessId;

        $associacao = Associacao::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business do token.
            ->where('business_id', $biz)
            ->whereKey($associada->associacao_id)
            ->value('nome');
        $nome = DB::table('contacts')
            ->where('business_id', $biz)
            ->where('id', $associada->contact_id)
            ->value('name');

        return Inertia::render(self::PAGINA, [
            'erro' => null,
            'etapa' => 'dados',
            'token' => $token,
            // ADR 0488: entrou pelo app do paciente? A tela mostra o caminho de volta ao início dele.
            'inicio_url' => $linha->doNucleo ? '/paciente/'.$token : null,
            // C2 (US-ASSOC-027): carteirinha digital, laudo da equipe, guia de direitos e documentos.
            'area' => $this->areaDoAssociado($biz, $associada, $nome, $associacao),
            'dados' => [
                'nome' => $nome,
                'associacao' => $associacao,
                'situacao' => $associada->situacao,
                'entrou_em' => $associada->entrou_em?->toDateString(),
            ],
            'consentimentos' => $this->consentimentos($associada),
            // Pedido da carteirinha (US-ASSOC-019): só etapa, datas e recado.
            'carteirinha' => app(\Modules\Associacoes\Services\PedidoDeCarteirinha::class)->daAssociada($biz, (int) $associada->id),
            // ADR 0470 (canvas PortalAssociada): mensalidade e próxima assembleia.
            'mensalidade' => $this->mensalidade($biz, $associada),
            'assembleia' => $this->proximaAssembleia($biz, $associada),
        ]);
    }

    /**
     * "Vou participar" (canvas PortalAssociada). É intenção, não presença. Só para assembleia
     * convocada e futura da associação da associada, na empresa do token. 200 · 404.
     */
    public function confirmarAssembleia(Request $request, string $token, int $assembleia): JsonResponse
    {
        $linha = $this->porta->abrir($request, $token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $linha->liberado) {
            return response()->json(['erro' => 'pin'], 403);
        }
        /** @var Associada $associada */
        $associada = $linha->associada;
        $biz = $linha->businessId;
        $a = Assembleia::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business do token.
            ->where('business_id', $biz)->where('associacao_id', (int) $associada->associacao_id)
            ->where('situacao', 'convocada')->where('mostrar_no_portal', true)->where('data', '>=', now()->startOfDay())->find($assembleia);
        if ($a === null || $associada->situacao !== 'ativa') {
            return response()->json(['erro' => 'nao_encontrada'], 404);
        }
        ConfirmacaoAssembleia::withoutGlobalScopes() // SUPERADMIN: rota pública; business do token explícito.
            ->firstOrCreate(
                ['business_id' => $biz, 'assembleia_id' => (int) $a->id, 'contact_id' => (int) $associada->contact_id],
                ['confirmada_em' => now()]
            );

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> Situação da mensalidade e a próxima em aberto (sem link de PIX: o Financeiro não expõe um). */
    private function mensalidade(int $biz, Associada $associada): array
    {
        $servico = app(\Modules\Associacoes\Services\MensalidadesDaAssociada::class);
        $situacao = $servico->situacoes($biz, [(int) $associada->contact_id])[(int) $associada->contact_id] ?? ['situacao' => 'sem_mensalidade', 'meses' => 0];
        $aberto = $servico->titulosDeMensalidade($biz, [(int) $associada->contact_id])
            ->filter(fn ($t) => in_array($t->status, ['aberto', 'parcial'], true))->sortBy('vencimento')->first();

        return $situacao + [
            'proxima' => $aberto === null ? null : ['valor' => (float) $aberto->valor_aberto, 'vencimento' => substr((string) $aberto->vencimento, 0, 10)],
            // TODO(2ª via/PIX): o Financeiro não expõe link de pagamento do título; quando expuser, entra aqui.
            'pagar_url' => null,
        ];
    }

    /** @return array<string, mixed>|null A próxima assembleia convocada da associação da associada, das marcadas para o portal. */
    private function proximaAssembleia(int $biz, Associada $associada): ?array
    {
        $a = Assembleia::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business do token.
            ->where('business_id', $biz)->where('associacao_id', (int) $associada->associacao_id)
            // US-ASSOC-032: só a assembleia com "Mostrar no portal da associada" ligado.
            ->where('situacao', 'convocada')->where('mostrar_no_portal', true)->where('data', '>=', now()->startOfDay())->orderBy('data')->first();
        if ($a === null) {
            return null;
        }

        return [
            'id' => (int) $a->id,
            'tipo' => $a->tipo,
            'data' => $a->data->format('Y-m-d\TH:i'),
            'local' => $a->local,
            'pauta' => $a->pauta,
            'confirmada' => ConfirmacaoAssembleia::withoutGlobalScopes() // SUPERADMIN: rota pública; business explícito.
                ->where('business_id', $biz)->where('assembleia_id', (int) $a->id)->where('contact_id', (int) $associada->contact_id)->exists(),
        ];
    }

    public function pin(Request $request, string $token): JsonResponse
    {
        $linha = $this->tokens->resolver($token);
        if ($linha === null) {
            return $this->linkInvalido();
        }

        $pin = $request->input('pin');
        $r = $this->tokens->conferirPin($linha, is_scalar($pin) ? (string) $pin : '');

        if ($r['resultado'] === PortalAssociadaService::PIN_BLOQUEADO) {
            return response()->json(['erro' => 'bloqueado', 'tentativas_restantes' => 0], 423);
        }
        if ($r['resultado'] === PortalAssociadaService::PIN_INVALIDO) {
            return response()->json(['erro' => 'pin_invalido', 'tentativas_restantes' => $r['tentativas_restantes']], 422);
        }

        // Troca o ID da sessão ao entrar (anti session fixation) e guarda o acesso SÓ deste token.
        $request->session()->migrate(true);
        $request->session()->put($this->chaveSessao($linha), true);

        $resposta = response()->json(['ok' => true]);
        // "Lembrar este aparelho" (UC-AMB-20): mesmo mecanismo e prazo do app do paciente
        // (AppDoPacienteController::pin) — segredo aleatório num cookie httpOnly cifrado, só o
        // hash no banco, amarrado a ESTA linha de link e ao business do token.
        $aparelhos = app(AparelhosDaAssociada::class);
        if ($request->boolean('lembrar') && $aparelhos->disponivel()) {
            $resposta->withCookie(cookie(
                $aparelhos->nomeCookie($linha),
                $aparelhos->lembrar($linha),
                $aparelhos->dias() * 24 * 60,
                '/associacoes/m',
                null,
                null,   // secure: segue config('session.secure')
                true,   // httpOnly
                false,
                'lax',
            ));
        }

        return $resposta;
    }

    /**
     * Revoga um consentimento da própria associada. Grava `revoked_at`; a linha fica (é prova
     * LGPD, o banco recusa DELETE). 200 revogado · 404 finalidade desconhecida · 422 `associada`.
     *
     * TODO(onda 4): quando o Service de consentimentos da onda 4 (US-ASSOC-003) existir, trocar a
     * escrita direta abaixo por ele, para tela e app gravarem pelo mesmo caminho.
     */
    public function revogarConsentimento(Request $request, string $token, string $finalidade): JsonResponse
    {
        $linha = $this->porta->abrir($request, $token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $linha->liberado) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        if (! array_key_exists($finalidade, $this->versoes())) {
            return response()->json(['erro' => 'finalidade_desconhecida'], 404);
        }
        if ($finalidade === self::FINALIDADE_FILIACAO) {
            return response()->json(['erro' => 'so_pela_associacao'], 422);
        }

        /** @var Associada $associada */
        $associada = $linha->associada;

        ConsentimentoAssociada::withoutGlobalScopes() // SUPERADMIN: rota pública; só os consentimentos da PRÓPRIA associada, no business do token.
            ->where('business_id', $linha->businessId)
            ->where('associada_id', (int) $associada->id)
            ->where('finalidade', $finalidade)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        return response()->json(['consentimentos' => $this->consentimentos($associada)]);
    }

    /**
     * A associada dá uma autorização opcional pela área dela (US-ASSOC-020: "Mostrar minha saúde à
     * associação"). Grava pelo mesmo Service do cadastro, canal `app`. 200 · 404 finalidade
     * desconhecida · 422 `associada` (a filiação é da associação).
     */
    public function aceitarConsentimento(Request $request, string $token, string $finalidade): JsonResponse
    {
        $linha = $this->porta->abrir($request, $token);
        if ($linha === null) {
            return $this->linkInvalido();
        }
        if (! $linha->liberado) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        if (! array_key_exists($finalidade, $this->versoes())) {
            return response()->json(['erro' => 'finalidade_desconhecida'], 404);
        }
        if (! self::podeAceitar($finalidade, $this->versoes())) {
            return response()->json(['erro' => 'so_pela_associacao'], 422);
        }

        /** @var Associada $associada */
        $associada = $linha->associada;
        app(Consentimentos::class)->conceder($associada, $finalidade, 'app');

        return response()->json(['consentimentos' => $this->consentimentos($associada)]);
    }

    /**
     * Só autorizações opcionais da lista fechada; a filiação (`associada`) não se dá pela área.
     *
     * @param  array<string, string>  $versoes
     */
    public static function podeAceitar(string $finalidade, array $versoes): bool
    {
        return array_key_exists($finalidade, $versoes) && $finalidade !== self::FINALIDADE_FILIACAO;
    }

    /** @return list<array{finalidade: string, vigente: bool, concedido_em: ?string, revogavel: bool}> */
    private function consentimentos(Associada $associada): array
    {
        $vivos = ConsentimentoAssociada::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business da associada.
            ->where('business_id', (int) $associada->business_id)
            ->where('associada_id', (int) $associada->id)
            ->whereNull('revoked_at')
            ->orderByDesc('concedido_em')
            ->get(['finalidade', 'versao', 'concedido_em']);

        $lista = [];
        foreach ($this->versoes() as $finalidade => $versao) {
            $vivo = $vivos->first(fn ($c) => $c->finalidade === $finalidade && (string) $c->versao === (string) $versao);
            $lista[] = [
                'finalidade' => (string) $finalidade,
                'vigente' => $vivo !== null,
                'concedido_em' => $vivo?->concedido_em?->toDateString(),
                'revogavel' => $finalidade !== self::FINALIDADE_FILIACAO,
            ];
        }

        return $lista;
    }

    /** @return array<string, string> */
    private function versoes(): array
    {
        return (array) config('associacoes.consentimento_versoes', []);
    }

    private function chaveSessao(PortalAssociada $linha): string
    {
        return 'associacoes_portal.'.$linha->id;
    }

    private function linkInvalido(): JsonResponse
    {
        return response()->json(['erro' => 'link_invalido'], 404);
    }

    /**
     * Área do associado depois do PIN (C2 · US-ASSOC-027). Tudo lido na empresa do token; o laudo
     * vem só como situação e profissões que assinaram, nunca o texto (PortalDoAssociado).
     *
     * @return array<string, mixed>
     */
    private function areaDoAssociado(int $biz, Associada $associada, mixed $nome, mixed $associacao): array
    {
        $area = app(PortalDoAssociado::class);
        $contato = DB::table('contacts')->where('business_id', $biz)->where('id', $associada->contact_id)->first(['city', 'state']);
        $cidadeAssoc = Associacao::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business do token.
            ->where('business_id', $biz)->whereKey($associada->associacao_id)->first(['cidade', 'uf']);
        $cidade = (string) ($contato?->city ?: $cidadeAssoc?->getAttribute('cidade'));
        $uf = (string) ($contato?->state ?: $cidadeAssoc?->getAttribute('uf'));
        $etapa = app(PedidoDeCarteirinha::class)->etapas($biz, [(int) $associada->id])[(int) $associada->id] ?? null;

        return [
            'carteirinha_digital' => $area->carteirinhaDigital($associada, is_string($nome) ? $nome : null, is_string($associacao) ? $associacao : null),
            'laudo_equipe' => $area->laudoDaEquipe($biz, (int) $associada->contact_id),
            'direitos' => $area->direitos($biz, $cidade, $uf !== '' ? $uf : null),
            'documentos' => $area->documentos($etapa),
        ];
    }
}
