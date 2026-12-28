<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Exceptions;

use App\Domain\Fsm\Exceptions\InvalidActionForCurrentStageException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Regra de negócio da oficina que impede a ação. A mensagem é para quem está na tela: a execução de etapa
 * já a devolve em 422 (herda a exceção da FSM) e as demais rotas a mostram pelo `render`.
 */
final class RegraDaOficina extends InvalidActionForCurrentStageException
{
    public function render(Request $request): Response
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->getMessage()], 422)
            : back()->withInput()->withErrors(['regra' => $this->getMessage()])->with('status', ['success' => 0, 'msg' => $this->getMessage()]);
    }

    public function report(): bool
    {
        return true; // regra atendida, não é erro do sistema: não vai para o log
    }
}
