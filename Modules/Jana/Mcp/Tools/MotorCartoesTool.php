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
 * US-COPI-152 — os cartões de decisão do motor (propostas e decididas), com o motivo (a conta
 * da nota), valor em jogo, chance, o próximo passo e o link absoluto do cartão no oimpresso.
 *
 * Mesmos cartões da tela /forja/motor (mesma montagem); grupo de controle nunca aparece.
 * Filtro "só o que precisa de mim" = o mesmo `precisa_de_voce` da tela. Só leitura.
 */
class MotorCartoesTool extends Tool
{
    use ToolDeNegocio;

    protected string $name = 'motor-cartoes';

    protected string $title = 'Cartões de decisão da empresa (motor)';

    protected string $description = 'Lista os cartões de decisão do motor da SUA empresa: propostas esperando você (pela nota) e/ou decididas nos últimos 7 dias, cada uma com o porquê (a conta da nota), valor em jogo, chance, próximo passo e o link do cartão no oimpresso. Só leitura: aprovar, editar ou recusar é no cartão, pelo link.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'estado' => $schema->string()
                ->enum(LeitorDoMotor::ESTADOS)
                ->default('propostas')
                ->description('propostas (esperando você, padrão) · decididas (últimos 7 dias) · todas'),
            'so_o_que_precisa_de_mim' => $schema->boolean()
                ->default(false)
                ->description('true = só os cartões cujo próximo passo é seu (o filtro "Só o que precisa de mim" da tela).'),
            'limite' => $schema->integer()
                ->min(1)
                ->max(LeitorDoMotor::LIMITE_CARTOES)
                ->default(20)
                ->description('Máximo de cartões (padrão 20, máximo 50).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $businessId = $this->empresaDoDono($request);
        if ($businessId === null) {
            return $this->negado();
        }

        $estado = (string) $request->get('estado', 'propostas');
        if (! in_array($estado, LeitorDoMotor::ESTADOS, true)) {
            return Response::error('estado inválido: use '.implode(', ', LeitorDoMotor::ESTADOS).'.');
        }

        return $this->resposta(app(LeitorDoMotor::class)->cartoes(
            $businessId,
            $estado,
            (bool) $request->get('so_o_que_precisa_de_mim', false),
            $this->limite($request, 20),
        ));
    }
}
