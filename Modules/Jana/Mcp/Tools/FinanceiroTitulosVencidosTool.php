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
 * US-COPI-152 — títulos a receber vencidos da empresa, por cliente (maiores primeiro), lidos pelo
 * mesmo coletor do motor (`TitulosVencidosColetor`), com a situação de cada cliente no motor
 * (cobrança proposta, regra de não cobrar, título na conferência) e o link do cartão. Só leitura.
 */
class FinanceiroTitulosVencidosTool extends Tool
{
    use ToolDeNegocio;

    protected string $name = 'financeiro-titulos-vencidos';

    protected string $title = 'Títulos a receber vencidos da empresa';

    protected string $description = 'Títulos a receber VENCIDOS da SUA empresa, somados por cliente (maiores primeiro): total vencido, quantos títulos, maior atraso em dias e o que o motor já propôs para cada cliente (com o link do cartão no oimpresso). Só leitura: cobrar é pelo cartão, com a sua aprovação.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'limite' => $schema->integer()
                ->min(1)
                ->max(LeitorDoMotor::LIMITE_CARTOES)
                ->default(10)
                ->description('Quantos clientes listar (padrão 10, máximo 50). Os totais contam todos.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $businessId = $this->empresaDoDono($request);
        if ($businessId === null) {
            return $this->negado();
        }

        return $this->resposta(app(LeitorDoMotor::class)->titulosVencidos($businessId, $this->hoje(), $this->limite($request, 10)));
    }
}
