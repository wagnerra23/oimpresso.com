<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Motor;

use App\Contracts\Motor\ConversaDoMotor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Stringable;

/**
 * Tool do chat da Jana: pergunta ao motor de decisão da Forja; nunca decide nem envia (UC-MOTOR-179).
 *
 * A Jana vira o cérebro único da conversa com o dono, mas a resposta sobre o motor (cartões para
 * decidir, cobranças, resumo, "o que precisa de mim") continua sendo a do PRÓPRIO motor, montada por
 * regra e com os números conferidos ({@see ConversaDoMotor}). A Jana só repassa o texto e os links
 * dos cartões; aprovar é só no cartão do motor, onde o dono vê a mensagem exata.
 *
 * Pedido de cobrança de um cliente ou de recado monta o cartão, que espera o sim do dono (contrato:
 * `INTENCOES_QUE_MONTAM_CARTAO`); `cartoes` diz quais, e a tela os mostra na conversa. "Não cobrar"
 * volta com a frase que manda o dono para a tela do motor. Os pedidos ao gerente (contrato:
 * `INTENCOES_DO_GERENTE`): lembrete, rotina, vigia e tarefa do gerente são criados, porque só avisam
 * o próprio dono ou montam cartões que ele aprova no motor.
 * O trabalho longo (contrato: `INTENCOES_DE_TRABALHO_LONGO`, onda C) também é criado: só lê dados
 * da empresa e, se o dono pediu, monta cartões que ele aprova no motor.
 *
 * Tier 0 mecânico ([ADR 0141]): `businessId` e `userId` vêm da conversa (constructor). O schema só
 * tem `pergunta`; se o LLM mandar `business_id` ou `user_id`, a tool ignora.
 *
 * @see memory/decisions/0141-agents-tool-use-pattern-claude-code.md
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */
class MotorPerguntarChatTool implements Tool, DeclaraPermissao
{
    public function __construct(
        private readonly int $businessId,
        private readonly int $userId,
    ) {}

    public function description(): Stringable|string
    {
        return 'Pergunta ao motor de decisão da empresa e devolve a resposta dele, calculada por regra '
            .'com os números da empresa, e links para os cartões citados. Use para perguntas sobre '
            .'cobranças, títulos vencidos, cartões para decidir, o que precisa do dono, o resumo do '
            .'motor e quanto ele rendeu. Ex.: "o que preciso decidir hoje?", "quem mais deve?", '
            .'"por que a Gráfica Alfa está na lista?". Também repasse ao motor os pedidos ao gerente, '
            .'com as palavras do dono: lembrete ("me lembra sexta de ligar pro fornecedor"), rotina '
            .'("todo dia 5 me mostra quem está devendo"), vigia ("avisa se a lona baixar de 10 rolos") '
            .'e tarefa ("cobra todos os vencidos acima de 30 dias", que só monta cartões para o dono aprovar). '
            .'Repasse também pedidos de trabalho longo, que o gerente faz em segundo plano com os dados da '
            .'empresa e devolve no cartão da tarefa ("levanta os clientes que pararam de comprar há 90 dias", '
            .'"compara o que paguei de lona nos últimos 6 meses por fornecedor"). '
            .'Repasse ainda, com as palavras do dono e só quando ele pedir, a cobrança de um cliente '
            .'("cobra o João Silva") e o recado a fornecedor, funcionário ou parceiro ("avisa o João da produção '
            .'que a OS 123 atrasou"): o motor monta o cartão e o dono decide. '
            .'Repasse também, com as palavras do dono, quando ele mudar o quanto o motor faz sozinho: '
            .'"pode cobrar até 500 sem me perguntar", "aprovo as cobranças em lote", "quero aprovar cada cobrança". '
            .'Não aprova, não envia e não cria regra de não cobrar. Repasse a resposta sem mudar números.';
    }

    public function handle(Request $request): Stringable|string
    {
        $pergunta = $request['pergunta'] ?? '';
        $pergunta = is_string($pergunta) ? $pergunta : '';

        $r = app(ConversaDoMotor::class)->perguntar($this->businessId, $this->userId, $pergunta);

        return json_encode($r + [
            'lembrete' => 'Aprovar, editar ou recusar é só no cartão. A Jana não aprova nem envia nada.',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Ferramentas do chat que montam cartão do motor: esta e o orçamento pela conversa (etapa 7 da
     * tela única), que devolve `cartoes` no mesmo formato.
     */
    public const FERRAMENTAS_COM_CARTAO = [self::class, \Modules\Jana\Ai\Tools\Orcamento\OrcamentoPelaConversaTool::class];

    /**
     * Os cartões que o motor montou nesta chamada, lidos do resultado da ferramenta (nunca do texto
     * da IA), para a tela mostrar cada um na conversa.
     *
     * @return list<int>
     */
    public static function cartoesDoResultado(string $ferramenta, mixed $resultado): array
    {
        if (! in_array($ferramenta, array_map('class_basename', self::FERRAMENTAS_COM_CARTAO), true) || ! is_string($resultado)) {
            return [];
        }
        $r = json_decode($resultado, true);
        $ids = is_array($r) && is_array($r['cartoes'] ?? null) ? $r['cartoes'] : [];

        return array_values(array_filter($ids, static fn ($id): bool => is_int($id) && $id > 0));
    }

    /**
     * Permissão que o dado desta tool exige (UC-JCHAT-09).
     *
     * O motor não tem permissão Spatie própria: a tela dele é do papel `Admin#<empresa>` (dono). Ao
     * contrário das tools do brief, aqui o gate é ENFORÇADO: o agente só oferece a tool ao dono e o
     * contrato repete a conferência a cada pergunta.
     */
    public function permission(): string
    {
        return 'Admin#'.$this->businessId;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'pergunta' => $schema->string()
                ->description('A pergunta do dono para o motor, em português (até 500 caracteres).')
                ->required(),
        ];
    }
}
