<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Mcp\Negocio;

use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;

/**
 * Adaptador de LEITURA da tela do dono para o MCP (US-COPI-152): expõe as duas montagens que a
 * tela /forja/motor já faz, para o cartão do MCP ser o MESMO cartão da tela, sem refazer regra.
 *
 *  - `montarCartao()`  = `MotorController::cartao()` (título, conta da nota, valor, chance, estado);
 *  - `montarMensagem()` = `MotorController::mensagemDoCartao()` (a mensagem exata que sairia,
 *    PREPARADA com os dados do banco; `AcaoExecutavel::preparar()` não grava nem envia nada).
 *
 * Estende o controller como o `CelularController` já faz, porque essas montagens são `protected`
 * lá. Ninguém roteia esta classe e só o `LeitorDoMotor` a usa, chamando estes dois métodos:
 * as ações herdadas (decidir, lote, envio, regras) nunca são chamadas pelo MCP — o teste
 * `NegocioToolsMcpTest` confere no fonte das tools e do leitor que nada decide nem grava.
 */
final class MontagemDaTelaDoMotor extends MotorController
{
    /**
     * @param  array<string, mixed>|null  $mensagem
     * @param  array<string, mixed>|null  $estado
     * @return array<string, mixed>
     */
    public function montarCartao(Tarefa $t, ?array $mensagem, ?array $estado): array
    {
        return $this->cartao($t, $mensagem, $estado);
    }

    /** @return array<string, mixed>|null */
    public function montarMensagem(int $businessId, Tarefa $t): ?array
    {
        return $this->mensagemDoCartao($businessId, $t);
    }
}
