<?php

declare(strict_types=1);

namespace Modules\Jana\Mcp\Tools\Concerns;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Modules\Jana\Services\Mcp\Negocio\DonoDoNegocioMcp;

/**
 * Base das tools de NEGÓCIO do servidor MCP (US-COPI-152): o dono da empresa usa o próprio
 * Claude como "chefe de gabinete", lendo o motor de decisão da empresa dele.
 *
 * Três regras, iguais em toda tool que usa este trait:
 *  1. A empresa vem do USUÁRIO DO TOKEN ({@see DonoDoNegocioMcp::empresa()}), nunca de argumento.
 *     Nenhuma tool de negócio declara `business_id` no schema; se vier no pedido, é ignorado.
 *  2. Só o dono da empresa (papel `Admin#<empresa>`) ou o superadmin — a mesma permissão da tela
 *     /forja/motor. Para os outros a tool nem aparece na lista (`shouldRegister`) e, se chamada
 *     assim mesmo, devolve erro (defesa em profundidade: a checagem roda de novo no handle).
 *  3. Só lê e propõe. Nenhuma tool de negócio grava, aprova, decide ou manda mensagem: decidir
 *     é no cartão dentro do oimpresso, pelo link que cada resposta traz.
 */
trait ToolDeNegocio
{
    /**
     * Some da lista de tools para quem não é dono de uma empresa. Parâmetro opcional e anulável
     * para casar com a assinatura do laravel/mcp em qualquer versão.
     */
    public function shouldRegister(?Request $request = null): bool
    {
        return DonoDoNegocioMcp::empresa($request?->user() ?? Auth::user()) !== null;
    }

    /** Empresa do dono autenticado, ou null (negar). */
    protected function empresaDoDono(Request $request): ?int
    {
        return DonoDoNegocioMcp::empresa($request->user() ?? Auth::user());
    }

    protected function usuarioDoToken(Request $request): int
    {
        return DonoDoNegocioMcp::usuario($request->user() ?? Auth::user());
    }

    protected function negado(): Response
    {
        return Response::error('⛔ Sem permissão: esta tool é só para o dono da empresa (o mesmo acesso da tela do motor, /forja/motor). Gere o token MCP com o usuário dono da empresa.');
    }

    /** @param  array<string, mixed>  $dados */
    protected function resposta(array $dados): Response
    {
        return Response::text((string) json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** "Hoje" no fuso das empresas (o mesmo do motor). */
    protected function hoje(): CarbonImmutable
    {
        return CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
    }

    protected function limite(Request $request, int $padrao): int
    {
        return max(1, min(50, (int) $request->get('limite', $padrao)));
    }
}
