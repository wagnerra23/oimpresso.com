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
 * US-COPI-152 — ordens de serviço atrasadas ou vencendo hoje, pela mesma fonte do motor
 * (`OsAtrasadaFonte`, que lê o Quadro da Produção), com cliente, prazo, dias de atraso, valor e
 * o cartão de aviso ao cliente quando o motor já propôs. Só leitura.
 */
class ProducaoOsAtrasadasTool extends Tool
{
    use ToolDeNegocio;

    protected string $name = 'producao-os-atrasadas';

    protected string $title = 'OS atrasadas da empresa';

    protected string $description = 'Ordens de serviço ATRASADAS ou vencendo hoje na SUA empresa (o mesmo Quadro da Produção que o motor lê): número, cliente, prazo, dias de atraso, etapa, valor e o link do cartão de aviso ao cliente quando o motor já propôs. Só leitura.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'limite' => $schema->integer()
                ->min(1)
                ->max(LeitorDoMotor::LIMITE_CARTOES)
                ->default(20)
                ->description('Quantas OS listar (padrão 20, máximo 50). Os totais contam todas.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $businessId = $this->empresaDoDono($request);
        if ($businessId === null) {
            return $this->negado();
        }

        return $this->resposta(app(LeitorDoMotor::class)->osAtrasadas($businessId, $this->hoje(), $this->limite($request, 20)));
    }
}
