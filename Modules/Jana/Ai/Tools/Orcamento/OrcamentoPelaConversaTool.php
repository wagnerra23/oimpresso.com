<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Orcamento;

use App\Contracts\Motor\OrcamentoNaConversa;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Stringable;

/**
 * Tool do chat da Jana: orçamento de gráfica pedido na conversa (RUNBOOK-tela-unica, etapa 7).
 *
 * A Jana só passa o que o dono FALOU: o nome do cliente e, por item, o nome do material, as medidas
 * (ou a área em m²), a quantidade e os acabamentos. Preço, área cobrada e total saem do cálculo da
 * Comunicação Visual ({@see OrcamentoNaConversa}), nunca da IA (regra mestre de valor). O pedido
 * monta um CARTÃO que espera o sim do dono; `cartoes` diz qual, e a tela o mostra na conversa
 * ({@see \Modules\Jana\Ai\Tools\Motor\MotorPerguntarChatTool::cartoesDoResultado}). Nada é gravado
 * nem enviado ao cliente por aqui.
 *
 * Tier 0 mecânico ([ADR 0141]): `businessId` e `userId` vêm da conversa (constructor). O schema não
 * tem campo de empresa nem de usuário; se o LLM mandar, a tool ignora. Nenhum campo de preço é lido.
 */
class OrcamentoPelaConversaTool implements Tool, DeclaraPermissao
{
    /** A chave por empresa, a mesma do contrato (fonte única). */
    public const CHAVE = OrcamentoNaConversa::CHAVE;

    public function __construct(
        private readonly int $businessId,
        private readonly int $userId,
    ) {}

    public function description(): Stringable|string
    {
        return 'Monta um orçamento de gráfica (comunicação visual: banner, lona, adesivo, placa...) a partir do '
            .'que o dono disse, e devolve o cartão para ele conferir e dar o sim. Use quando o dono pedir '
            .'orçamento ou perguntar quanto fica um serviço para um cliente. Ex.: "orçamento pro João Silva: 2 '
            .'banners de lona 3x1,5m com ilhós", "quanto fica 10m² de adesivo vinil pra Gráfica Alfa?". '
            .'Passe só o que ele falou: o cliente, e por item o material, a largura e a altura em metros (ou a '
            .'área em m²), a quantidade e os acabamentos. NUNCA passe nem invente preço: o valor é calculado '
            .'pelo sistema. Se faltar algo, a ferramenta devolve a pergunta: repasse ao dono. O orçamento só '
            .'é gravado depois do sim no cartão (ou do Salvar na calculadora, quando ela abre ao lado) e nada é '
            .'enviado ao cliente.';
    }

    public function handle(Request $request): Stringable|string
    {
        $itens = [];
        foreach ((array) ($request['itens'] ?? []) as $i) {
            if (! is_array($i)) {
                continue;
            }
            // Só os campos falados; qualquer preço ou empresa que o LLM mande fica de fora.
            $itens[] = array_intersect_key($i, array_flip(['material', 'descricao', 'largura_m', 'altura_m', 'area_m2', 'quantidade', 'acabamentos']));
        }
        $cliente = $request['cliente'] ?? '';

        $r = app(OrcamentoNaConversa::class)->montar($this->businessId, $this->userId, [
            'cliente' => is_string($cliente) ? mb_substr($cliente, 0, 150) : '',
            'itens'   => $itens,
        ]);

        // UC-JUNICA-39: com a calculadora ao lado, `abrir` leva o rascunho e a conversa abre a calculadora sozinha
        // ({@see \Modules\Jana\Services\Ai\RegistrosCitados::doResultado}).
        $lembrete = isset($r['abrir'])
            ? 'Nada foi gravado. Diga que preencheu a calculadora ao lado e que o dono confere o valor nela e toca em Salvar orçamento. Não diga valor: ele é o da calculadora. Nada é enviado ao cliente.'
            : 'O valor é o do cálculo do sistema: repasse sem mudar números. Só diga que o orçamento foi gravado depois do sim do dono no cartão. Nada é enviado ao cliente.';

        return json_encode($r + ['lembrete' => $lembrete], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** Só o dono (papel `Admin#<empresa>`): o agente só oferece a tool a ele e o contrato confere de novo. */
    public function permission(): string
    {
        return 'Admin#'.$this->businessId;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'cliente' => $schema->string()
                ->description('Nome do cliente como o dono falou (ex.: "João Silva", "Gráfica Alfa").')
                ->required(),
            'itens' => $schema->array()->items(
                $schema->object([
                    'material' => $schema->string()
                        ->description('Nome do material como o dono falou (ex.: "lona", "adesivo vinil", "ACM").')
                        ->required(),
                    'descricao' => $schema->string()
                        ->description('O que é a peça, se o dono disse (ex.: "banner", "fachada").')
                        ->nullable(),
                    'largura_m' => $schema->number()
                        ->description('Largura de UMA peça em metros (3x1,5m → 3). Vazio se ele só falou a área.')
                        ->nullable(),
                    'altura_m' => $schema->number()
                        ->description('Altura de UMA peça em metros (3x1,5m → 1.5). Vazio se ele só falou a área.')
                        ->nullable(),
                    'area_m2' => $schema->number()
                        ->description('Área total em m², só quando ele falou a área em vez das medidas (10m² → 10).')
                        ->nullable(),
                    'quantidade' => $schema->integer()
                        ->description('Quantas peças (2 banners → 2). Vazio = 1.')
                        ->nullable(),
                    'acabamentos' => $schema->array()->items($schema->string())
                        ->description('Acabamentos falados (ex.: ["ilhós"], ["bainha", "ilhós"]).')
                        ->nullable(),
                ])
            )->required(),
        ];
    }
}
