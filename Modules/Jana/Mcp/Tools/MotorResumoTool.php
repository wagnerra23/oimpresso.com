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
 * US-COPI-152 — o resumo do dia do dono, como o motor de decisão calculou (só leitura).
 *
 * O texto e os números (com a comparação com a mesma época do ano passado e dos 3 meses
 * anteriores) são os que o `ResumoDaManha` gravou de manhã; aqui só se LÊ — o resumo não é
 * remontado nem marcado como lido. Junta as propostas esperando por objetivo e o caixa.
 * Empresa = a do usuário do token; só para o dono da empresa.
 */
class MotorResumoTool extends Tool
{
    use ToolDeNegocio;

    protected string $name = 'motor-resumo';

    protected string $title = 'Resumo do dia da empresa (motor)';

    protected string $description = 'Resumo do dia da SUA empresa, calculado pelo motor de decisão: texto do resumo da manhã, números do caixa e de vendas com a comparação com a mesma época, quantas decisões esperam por você e quanto está em jogo por objetivo. Só leitura. Para decidir, abra o link no oimpresso.';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Response
    {
        $businessId = $this->empresaDoDono($request);
        if ($businessId === null) {
            return $this->negado();
        }

        return $this->resposta(app(LeitorDoMotor::class)->resumo($businessId, $this->hoje()));
    }
}
