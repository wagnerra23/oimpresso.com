<?php

declare(strict_types=1);

namespace Modules\Jana\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Modules\Jana\Mcp\Tools\Concerns\ToolDeNegocio;
use Modules\Jana\Services\Mcp\Negocio\LeitorDoMotor;

/**
 * US-COPI-152 — um cartão do motor em detalhe: a conta da nota, o estado, o próximo passo e a
 * mensagem EXATA que sairia para o cliente (ou a que saiu), com o celular mascarado, e o link.
 *
 * Cartão de outra empresa ou do grupo de controle = "não encontrado" (nem a existência vaza).
 * Não traz o hash de aprovação: aprovar é só no cartão dentro do oimpresso. Só leitura.
 */
class MotorCartaoTool extends Tool
{
    use ToolDeNegocio;

    protected string $name = 'motor-cartao';

    protected string $title = 'Um cartão de decisão em detalhe (motor)';

    protected string $description = 'Detalhe de UM cartão de decisão do motor da SUA empresa: por que foi proposto (conta da nota), valor, chance, estado, próximo passo e o texto exato da mensagem que iria ao cliente, com o link do cartão no oimpresso. Só leitura: decidir é no cartão, pelo link.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'cartao_id' => $schema->integer()
                ->min(1)
                ->description('Número do cartão (o `id` que motor-cartoes devolve).')
                ->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $businessId = $this->empresaDoDono($request);
        if ($businessId === null) {
            return $this->negado();
        }

        $id = (int) $request->get('cartao_id', 0);
        if ($id <= 0) {
            return Response::error('Informe cartao_id (o id que motor-cartoes devolve).');
        }

        $cartao = app(LeitorDoMotor::class)->cartaoDetalhe($businessId, $id);
        if ($cartao === null) {
            return Response::error("Cartão #{$id} não encontrado na sua empresa.");
        }

        return $this->resposta($cartao);
    }
}
