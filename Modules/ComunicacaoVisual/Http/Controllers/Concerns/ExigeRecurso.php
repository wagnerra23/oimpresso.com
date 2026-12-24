<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/**
 * Porta das funções que nascem desligadas (US-COMVIS-024): confere permissão, depois a chave da empresa. Chave
 * desligada responde 404, como se a rota não existisse. Tier 0 (ADR 0093): a empresa vem da sessão.
 */
trait ExigeRecurso
{
    /** @param list<string> $permissoes qualquer uma basta; superadmin sempre passa */
    private function entrar(string $recurso, array $permissoes): int
    {
        $this->exigirPermissao($permissoes);
        $biz = $this->biz();
        app(RecursosDaGrafica::class)->ligado($biz, $recurso) || abort(404, 'Função desligada nesta empresa.');

        return $biz;
    }

    /** @param list<string> $permissoes */
    private function exigirPermissao(array $permissoes): void
    {
        $user = auth()->user() ?? abort(403);
        if ($user->can('superadmin')) {
            return;
        }
        foreach ($permissoes as $p) {
            if ($user->can($p)) {
                return;
            }
        }
        abort(403, 'Sem permissão ('.implode(' ou ', $permissoes).').');
    }

    /** Regra de negócio vira 422 com a mensagem; registro de outra empresa vira 404. */
    private function tentar(\Closure $acao, int $status = 200): JsonResponse
    {
        try {
            return response()->json($acao(), $status);
        } catch (ModelNotFoundException) {
            abort(404, 'Não encontrado.');
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function biz(): int
    {
        return (int) (session('user.business_id') ?? session('business.id'));
    }
}
