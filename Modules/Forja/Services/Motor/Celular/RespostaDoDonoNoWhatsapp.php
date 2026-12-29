<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use App\Contracts\Atendimento\RecebeMensagemDoDono;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Jobs\Motor\RespostaDaJanaAoDonoJob;
use Modules\Forja\Services\Motor\ConversaComDono;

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
 *     toda empresa desde 2026-12-17, decisão [W]) num job na fila ({@see RespostaDaJanaAoDonoJob}): a
 *     mensagem recebida não espera a IA. A resposta dela volta só para ele. A mesma mensagem recebida
 *     duas vezes vai uma vez só ({@see JANA_REPETIDA_SEG}). A Jana só responde texto: aprovar continua
 *     sendo pelo cartão (ADR 0499). Orçamento pedido por aqui vira o cartão, e a resposta é o texto dele
 *     com o código (UC-JUNICA-64, no job). Com o limite de respostas do dia já usado, nem vai à fila nem
 *     chama a Jana ({@see AvisoAoDonoNoCelular::conversaNoLimiteDoDia}); o job confere de novo antes de chamar.
 *  4. **"link"** (ou "manda o link") e o texto vazio: um link novo, como sempre.
 *
 * Toda resposta volta só para o dono, pelo canal dos avisos ao dono. Com "Avisos no meu WhatsApp"
 * desligado na empresa, nada acontece (nem decisão). Roda com a empresa da mensagem no contexto (ADR 0453).
 */
final class RespostaDoDonoNoWhatsapp implements RecebeMensagemDoDono
{

    /** "link", "manda o link", "me envia o link"... (texto normalizado, sem acento). */
    private const LINK = '/^(?:(?:me\s+)?(?:manda|mande|envia|envie|passa|passe)\s+)?(?:o\s+)?link(?:\s+(?:por\s+favor|pfv|pf))?$/';

    public const FALHA = 'Não consegui responder agora. Abra os cartões pelo link ou tente de novo daqui a pouco.';

    /** "resumo", "resumo do dia", "manda o resumo"... (texto normalizado, sem acento). */
    private const RESUMO = '/^(?:(?:me\s+)?(?:manda|mande|envia|envie|mostra|mostre)\s+)?(?:o\s+)?resumo(?:\s+(?:do\s+dia|de\s+hoje|da\s+manha|do\s+motor))?(?:\s+(?:por\s+favor|pfv|pf))?$/';

    /** Por quanto tempo a mesma mensagem (pelo id dela; sem id, pelo texto) não vai de novo à Jana. */
    public const JANA_REPETIDA_SEG = 86400;

    /** Sem o id da mensagem, o mesmo texto em menos que isto é tratado como a mesma mensagem. */
    public const JANA_REPETIDA_SEM_ID_SEG = 60;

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

    public function mensagemDoDono(int $businessId, int $userId, string $texto = '', ?string $mensagemId = null): void
    {
        if ($businessId <= 0 || $userId <= 0) {
            return;
        }
        $r = $this->contexto->comEmpresa($businessId, fn () => $this->atender($businessId, $userId, $texto, $mensagemId));
        Log::info('forja.motor.aviso_celular.resposta', ['business_id' => $businessId, 'user_id' => $userId, 'tipo' => $r['tipo'], 'status' => $r['status']]);
    }

    /** @return array{tipo: string, status: string} */
    private function atender(int $businessId, int $userId, string $texto, ?string $mensagemId): array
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
            // Limite do dia já usado: a resposta não sairia, então nada vai à fila nem à Jana (mesma conta e
            // mesmo status de responderTextoAoDono).
            if ($this->aviso->conversaNoLimiteDoDia($businessId, $userId)) {
                return ['tipo' => 'jana', 'status' => 'limite_do_dia'];
            }

            return ['tipo' => 'jana', 'status' => $this->despacharJana($businessId, $userId, $texto, $mensagemId)];
        }

        return ['tipo' => 'link', 'status' => $this->aviso->responderAoDono($businessId, $userId)['status']];
    }

    /**
     * Põe a pergunta na fila da Jana uma vez por mensagem: a chave é da empresa e do dono, com o id da
     * mensagem (sem id, o texto, por {@see JANA_REPETIDA_SEM_ID_SEG}). A repetida não vai à fila.
     */
    private function despacharJana(int $businessId, int $userId, string $texto, ?string $mensagemId): string
    {
        $id = $mensagemId !== null && trim($mensagemId) !== '' ? 'id:'.trim($mensagemId) : 'texto:'.$texto;
        $chave = 'forja:motor:jana_dono:'.$businessId.':'.$userId.':'.sha1($id);
        $ttl = str_starts_with($id, 'id:') ? self::JANA_REPETIDA_SEG : self::JANA_REPETIDA_SEM_ID_SEG;
        if (! Cache::add($chave, 1, $ttl)) {
            return 'repetida';
        }
        RespostaDaJanaAoDonoJob::dispatch($businessId, $userId, $texto)
            ->onQueue((string) config('projectmgmt.motor.trabalho_longo_fila', 'forja-motor'));

        return 'na_fila';
    }
}
