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

    /** @param array<int, string> $permissoes */
    private function pode(array $permissoes): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->can('superadmin') || collect($permissoes)->contains(fn (string $p) => $user->can($p)));
    }

    /** @param list<string> $permissoes */
    private function exigirPermissao(array $permissoes): void
    {
        auth()->user() ?? abort(403);
        $this->pode($permissoes) || abort(403, 'Sem permissão ('.implode(' ou ', $permissoes).').');
    }

    /**
     * Quem mexe na OS entra em qualquer instalação; quem só tem `comvis.campo` entra nas da equipe dele. As outras
     * respondem 404, como se não existissem (US-COMVIS-042).
     */
    private function exigirCampo(int $instalacaoId, string $inteira = 'comvis.os.update_status'): void
    {
        $this->exigirPermissao([$inteira, 'comvis.os.update_status', 'comvis.campo']);
        $user = auth()->user();
        if (! $user->can('superadmin') && ! $user->can($inteira) && ! $user->can('comvis.os.update_status')
            && ! app(\Modules\ComunicacaoVisual\Services\EquipeDeRua::class)->daEquipe($this->biz(), $instalacaoId, (int) $user->id)) {
            abort(404, 'Instalação não encontrada.');
        }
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
