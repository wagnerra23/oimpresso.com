<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use App\Contracts\Atendimento\RecebeMensagemDoDono;
use App\Contracts\Chat\ChatAssistente;
use App\Tenancy\ContextoEmpresa;
use App\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\OrcamentoPelaConversaAcao;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Jana\Entities\Conversa;

/**
 * O dono escreveu do celular dele para o número da empresa (US-FORJA-014). O Whatsapp só chama aqui
 * com mensagem do número reservado para o dono nesta empresa. Pela ordem:
 *
 *  1. **Código do cartão** ("ABC4", "aprova ABC4", "desfaz ABC4"): {@see CodigoDoCartao::usar}, que
 *     aprova ou desfaz aquele cartão pela mesma `DecisaoDoDono` da tela, com o hash do texto visto.
 *     Cartão de cobrança ou pagamento não se aprova assim: a resposta diz que é só pelo link e manda o
 *     link assinado de sempre ({@see AvisoAoDonoNoCelular::responderAoDono}).
 *  2. **"resumo"**: o resumo do dia, o mesmo corpo do resumo da manhã ({@see AvisoAoDonoNoCelular::resumoDoDia}).
 *  3. **O resto**: todo texto que não é código, "resumo" nem "link" vai para a Jana ({@see janaLigada},
 *     toda empresa desde 2026-12-17, decisão [W]), na conversa aberta da tela única do dono
 *     ({@see ChatAssistente::enviar}), e a resposta dela volta só para ele. A Jana só responde texto:
 *     aprovar continua sendo pelo cartão (ADR 0499). Orçamento pedido por aqui vira o cartão, e a
 *     resposta é o texto dele com o código (UC-JUNICA-64).
 *  4. **"link"** (ou "manda o link") e o texto vazio: um link novo, como sempre.
 *
 * Toda resposta volta só para o dono, pelo canal dos avisos ao dono. Com "Avisos no meu WhatsApp"
 * desligado na empresa, nada acontece (nem decisão). Roda com a empresa da mensagem no contexto (ADR 0453).
 */
final class RespostaDoDonoNoWhatsapp implements RecebeMensagemDoDono
{

    /** "link", "manda o link", "me envia o link"... (texto normalizado, sem acento). */
    private const LINK = '/^(?:(?:me\s+)?(?:manda|mande|envia|envie|passa|passe)\s+)?(?:o\s+)?link(?:\s+(?:por\s+favor|pfv|pf))?$/';

    private const FALHA = 'Não consegui responder agora. Abra os cartões pelo link ou tente de novo daqui a pouco.';

    /** "resumo", "resumo do dia", "manda o resumo"... (texto normalizado, sem acento). */
    private const RESUMO = '/^(?:(?:me\s+)?(?:manda|mande|envia|envie|mostra|mostre)\s+)?(?:o\s+)?resumo(?:\s+(?:do\s+dia|de\s+hoje|da\s+manha|do\s+motor))?(?:\s+(?:por\s+favor|pfv|pf))?$/';

    public function __construct(
        private readonly AvisoAoDonoNoCelular $aviso,
        private readonly ContextoEmpresa $contexto,
        private readonly DonoDaEmpresa $dono,
    ) {}

    /** A Jana responde no WhatsApp do dono de toda empresa válida. Sem chave por empresa desde 2026-12-17 (decisão [W]: "retire a chave e ligue para todos"). */
    public static function janaLigada(int $businessId): bool
    {
        return $businessId > 0;
    }

    public function mensagemDoDono(int $businessId, int $userId, string $texto = ''): void
    {
        if ($businessId <= 0 || $userId <= 0) {
            return;
        }
        $r = $this->contexto->comEmpresa($businessId, fn () => $this->atender($businessId, $userId, $texto));
        Log::info('forja.motor.aviso_celular.resposta', ['business_id' => $businessId, 'user_id' => $userId, 'tipo' => $r['tipo'], 'status' => $r['status']]);
    }

    /** @return array{tipo: string, status: string} */
    private function atender(int $businessId, int $userId, string $texto): array
    {
        // Avisos desligados na empresa (ou o motor): nada acontece, nem decisão por código.
        if (! AvisoAoDonoNoCelular::ligadoNaEmpresa($businessId)) {
            return ['tipo' => 'nada', 'status' => 'desligado'];
        }
        // Só o dono de agora: quem deixou de ser dono não decide, não pergunta e não recebe nada.
        if ($this->dono->doNegocio($businessId) !== $userId) {
            return ['tipo' => 'nada', 'status' => 'nao_e_o_dono'];
        }
        $texto = trim($texto);

        $pedido = CodigoDoCartao::lerPedido($texto);
        if ($pedido !== null && CodigoDoCartao::ligado()) {
            $r = app(CodigoDoCartao::class)->usar($businessId, $userId, $pedido['acao'], $pedido['codigo']);
            if ($r['resultado'] === 'nao_e_o_dono') {
                return ['tipo' => 'codigo', 'status' => 'nao_e_o_dono'];
            }
            if (($r['so_link'] ?? false) === true) {
                $link = $this->aviso->responderAoDono($businessId, $userId, null, $r['frase']);
                if ($link['status'] === 'muito_cedo') {
                    // O link acabou de ir: só avisa que este cartão é pelo link.
                    $link = $this->aviso->responderTextoAoDono($businessId, $userId, $r['frase'].' Use o link que mandei há pouco.');
                }

                return ['tipo' => 'codigo:'.$r['resultado'], 'status' => $link['status']];
            }

            return ['tipo' => 'codigo:'.$r['resultado'], 'status' => $this->aviso->responderTextoAoDono($businessId, $userId, $r['frase'])['status']];
        }

        $normal = ConversaComDono::normalizar($texto);
        if ($normal !== '' && preg_match(self::RESUMO, $normal) === 1) {
            return ['tipo' => 'resumo', 'status' => $this->aviso->responderTextoAoDono($businessId, $userId, $this->aviso->resumoDoDia($businessId))['status']];
        }

        if (self::janaLigada($businessId) && $normal !== '' && preg_match(self::LINK, $normal) !== 1) {
            return ['tipo' => 'jana', 'status' => $this->aviso->responderTextoAoDono($businessId, $userId, $this->perguntarAJana($businessId, $userId, $texto))['status']];
        }

        return ['tipo' => 'link', 'status' => $this->aviso->responderAoDono($businessId, $userId)['status']];
    }

    /**
     * Um turno da Jana na conversa aberta da tela única do dono (a mesma que a tela abre), para a troca
     * aparecer lá também. Sem conversa aberta, abre uma, como a tela faz. Só devolve texto: nada aqui
     * aprova, decide ou manda mensagem a cliente.
     */
    private function perguntarAJana(int $businessId, int $userId, string $texto): string
    {
        try {
            $user = User::find($userId);
            if (! $user instanceof User) {
                throw new \RuntimeException('dono sem usuário');
            }
            $conversa = Conversa::abertaDe($businessId, $userId) ?? Conversa::create([
                'business_id' => $businessId,
                'user_id'     => $userId,
                'titulo'      => 'Nova conversa',
                'status'      => 'ativa',
                'iniciada_em' => now(),
            ]);
            $turno = PedidoPeloWhatsapp::durante(fn () => app(ChatAssistente::class)->enviar($user, $businessId, $texto, (string) $conversa->id));
            // Orçamento montado neste turno: a resposta é o texto exato do cartão e o código, não a frase da IA.
            $cartoes = $this->cartoesDeOrcamento($businessId, $turno['cartoes']);
            if ($cartoes !== '') {
                return $cartoes;
            }
            $r = $turno['valor'];
            if ($r === null || trim($r['texto']) === '') {
                throw new \RuntimeException('a Jana não respondeu');
            }

            return $r['texto'];
        } catch (\Throwable $e) {
            Log::warning('forja.motor.aviso_celular.jana_falhou', ['business_id' => $businessId, 'user_id' => $userId, 'erro' => $e->getMessage()]);

            return self::FALHA;
        }
    }

    /**
     * O orçamento pedido pelo WhatsApp (UC-JUNICA-64): o texto do cartão, o mesmo que a tela mostra (valor do
     * cálculo da Comunicação Visual, nunca da IA), e o código que o aprova. Responder o código grava o orçamento
     * em rascunho ({@see CodigoDoCartao::usar}); nada vai ao cliente. Sem código (desligado), o link.
     *
     * @param  list<int>  $ids
     */
    private function cartoesDeOrcamento(int $businessId, array $ids): string
    {
        $partes = [];
        foreach ($ids as $id) {
            $t = Tarefa::query()->where('business_id', $businessId)->whereKey($id)
                ->where('acao_tipo', OrcamentoPelaConversaAcao::ACAO)->where('status', Tarefa::PROPOSTA)->first();
            if ($t === null) {
                continue;
            }
            $cartao = app(ExecutorDeAcoes::class)->acao(OrcamentoPelaConversaAcao::ACAO)?->preparar($businessId, $t);
            if (($cartao['status'] ?? null) !== 'pronto') {
                continue;
            }
            $codigo = app(CodigoDoCartao::class)->paraCartaoAgora($businessId, $t);
            $partes[] = trim((string) $cartao['mensagem'])."\n".($codigo === null
                ? 'Para gravar em rascunho, responda "link" e aprove no cartão.'
                : sprintf('Para gravar em rascunho, responda %s (vale até %s).', $codigo['codigo'],
                    Carbon::parse($codigo['expira_em'])->setTimezone(AvisoAoDonoNoCelular::fusoDaEmpresa($businessId))->format('H:i')));
        }

        return $partes === [] ? '' : "Montei o orçamento. Só gravo depois do seu sim:\n\n".implode("\n\n", $partes);
    }
}
