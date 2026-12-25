<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Cache;

use App\Contracts\Motor\ConversaDoMotor;
use Modules\Jana\Ai\Tools\Loja\PecasDaLojaTool;
use Modules\Jana\Ai\Tools\Motor\MotorPerguntarChatTool;
use Throwable;

/**
 * Quando a conversa da Jana pode reaproveitar uma resposta guardada (UC-JCHAT-18).
 *
 * A resposta guardada ({@see SemanticCacheService}) vale por até 1 h e é devolvida ANTES de o motor
 * ser consultado. Para pedido ("me lembra sexta...") isso dizia "feito" sem fazer nada, e para
 * pergunta de decisão ("o que preciso decidir?") mostrava cartões que o dono já tinha resolvido.
 *
 * Não reaproveita nem guarda:
 *  - o que o motor reconhece como pedido ou pergunta de decisão
 *    ({@see ConversaDoMotor::precisaDeRespostaDeAgora});
 *  - resposta curta que só faz sentido na conversa ("sim", "pode", "aprova");
 *  - resposta que a Jana montou perguntando ao motor, qualquer que tenha sido a frase.
 * Falha ao perguntar ao motor = não reaproveita (a Jana responde de novo, nunca com resposta velha).
 */
class RegraDaRespostaGuardada
{
    /** Continuação da conversa: a mesma palavra quer dizer outra coisa em cada troca. */
    private const CONTINUACAO = '/^\W*(sim|n[aã]o|ok|okay|pode|isso|confirm\w*|aprov\w*|recus\w*|cancel\w*|desfa\w*|mand[ae]\w*|fa[zç]\w*)\b/iu';

    /**
     * Pedido de orçamento (etapa 7 da tela única): monta um cartão com o preço de AGORA. Resposta
     * guardada mostraria um cartão que talvez já foi decidido, ou um preço velho.
     */
    private const ORCAMENTO = '/\b(or[çc]amento\w*|or[çc]ar|quanto\s+(fica|custa|sai|daria|da)\b)/iu';

    public function podeUsar(string $mensagem): bool
    {
        if (preg_match(self::CONTINUACAO, $mensagem) === 1 || preg_match(self::ORCAMENTO, $mensagem) === 1) {
            return false;
        }

        try {
            return ! app(ConversaDoMotor::class)->precisaDeRespostaDeAgora($mensagem);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** @param  iterable<object>  $ferramentas  chamadas de ferramenta do turno (`name`) */
    public function podeGuardar(string $mensagem, iterable $ferramentas): bool
    {
        foreach ($ferramentas as $f) {
            // Ferramenta que monta cartão (motor, orçamento pela conversa) ou diz o estoque: a resposta é da hora, nunca guardada.
            if (in_array($f->name ?? null, [...array_map('class_basename', MotorPerguntarChatTool::FERRAMENTAS_COM_CARTAO), class_basename(PecasDaLojaTool::class)], true)) {
                return false;
            }
        }

        return $this->podeUsar($mensagem);
    }
}
