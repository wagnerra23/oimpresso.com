<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Rua;

use App\Contracts\Motor\RuaNaConversa;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Stringable;

/**
 * Tool do chat da Jana: o que tem para instalar, o que atrasou e onde está o pedido (US-COMVIS-057). Só leitura: os dados e a
 * permissão são da Comunicação Visual ({@see RuaNaConversa}). Tier 0 (ADR 0141): `businessId` e `userId` vêm da conversa.
 */
class RuaNaConversaTool implements Tool, DeclaraPermissao
{
    public function __construct(private readonly int $businessId, private readonly int $userId) {}

    public function description(): Stringable|string
    {
        return 'Responde sobre a rua da comunicação visual: instalações e visitas de um dia (assunto "dia"), o que atrasou, está ameaçado ou vai vencer (assunto "atencao") e onde está um pedido (assunto "pedido", com o número da OS ou o nome do cliente). '
            .'Use para perguntas como "o que tem para instalar amanhã?", "o que atrasou?" e "onde está o pedido da Padaria?". Só consulta. Hoje é '.Carbon::today()->format('Y-m-d').'.';
    }

    public function handle(Request $request): Stringable|string
    {
        $rua = app(RuaNaConversa::class);
        $texto = fn (string $k): string => is_string($request[$k] ?? null) ? trim($request[$k]) : '';
        $r = match ($texto('assunto')) {
            'pedido' => $rua->pedido($this->businessId, $this->userId, mb_substr($texto('busca'), 0, 120)),
            'atencao' => $rua->atencao($this->businessId, $this->userId),
            default => $rua->doDia($this->businessId, $this->userId, $texto('dia')),
        };

        return json_encode($r + ['lembrete' => 'Responda na conversa, só com o que veio aqui, sem inventar data nem motivo. Se vier texto_para_o_cliente, mostre como sugestão para a pessoa mandar: você não envia nada. Lista vazia quer dizer que não há registro.'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function permission(): string
    {
        return 'comvis.os.view';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'assunto' => $schema->string()->enum(['dia', 'atencao', 'pedido'])->description('dia, atencao ou pedido.')->required(),
            'dia' => $schema->string()->description('Para "dia": AAAA-MM-DD. Vazio é hoje.')->nullable(),
            'busca' => $schema->string()->description('Para "pedido": número da OS, do orçamento ou nome do cliente, como a pessoa falou.')->nullable(),
        ];
    }
}
