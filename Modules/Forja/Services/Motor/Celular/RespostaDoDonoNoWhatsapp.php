<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Celular;

use App\Contracts\Atendimento\RecebeMensagemDoDono;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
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
 *  3. **Pergunta** (a conversa reconhece o assunto, ou o texto termina com "?"): a resposta da
 *     {@see ConversaComDono::responder}, montada por regra com os números da empresa. Daqui a conversa
 *     não cria lembrete, rotina nem tarefa do gerente (é como a leitura do MCP).
 *  4. **O resto** (texto vazio, "oi", "link"): um link novo, como sempre.
 *
 * Toda resposta volta só para o dono, pelo canal dos avisos ao dono. Com "Avisos no meu WhatsApp"
 * desligado na empresa, nada acontece (nem decisão). Roda com a empresa da mensagem no contexto (ADR 0453).
 */
final class RespostaDoDonoNoWhatsapp implements RecebeMensagemDoDono
{
    /** "resumo", "resumo do dia", "manda o resumo"... (texto normalizado, sem acento). */
    private const RESUMO = '/^(?:(?:me\s+)?(?:manda|mande|envia|envie|mostra|mostre)\s+)?(?:o\s+)?resumo(?:\s+(?:do\s+dia|de\s+hoje|da\s+manha|do\s+motor))?(?:\s+(?:por\s+favor|pfv|pf))?$/';

    public function __construct(
        private readonly AvisoAoDonoNoCelular $aviso,
        private readonly ContextoEmpresa $contexto,
        private readonly DonoDaEmpresa $dono,
    ) {}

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

        if ($normal !== '') {
            $conversa = app(ConversaComDono::class);
            $pergunta = mb_substr($texto, 0, ConversaComDono::LIMITE_CARACTERES);
            if ($conversa->intencao($pergunta) !== 'ajuda' || Str::endsWith($texto, '?')) {
                try {
                    $resposta = $conversa->responder($businessId, $pergunta, null, $userId)['resposta'];
                } catch (\Throwable $e) {
                    Log::warning('forja.motor.aviso_celular.conversa_falhou', ['business_id' => $businessId, 'user_id' => $userId, 'erro' => $e->getMessage()]);
                    $resposta = 'Não consegui responder agora. Abra os cartões pelo link ou tente de novo daqui a pouco.';
                }

                return ['tipo' => 'pergunta', 'status' => $this->aviso->responderTextoAoDono($businessId, $userId, $resposta)['status']];
            }
        }

        return ['tipo' => 'link', 'status' => $this->aviso->responderAoDono($businessId, $userId)['status']];
    }
}
