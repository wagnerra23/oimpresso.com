<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * A empresa chegou no limite de IA do mês, ou não tem limite definido. Só a IA para: a mensagem diz isso, e sem captura
 * ela já vira resposta (429 com `message` para quem pede JSON; volta com aviso para a tela).
 */
class LimiteDeIaAtingido extends Exception
{
    /** @param  array{respostas: int, franquia: int|null, parada: bool, conversa_parada: bool, volta_em: string}  $estado */
    public function __construct(public readonly array $estado)
    {
        parent::__construct(self::mensagem($estado));
    }

    /** @param  array{franquia: int|null, volta_em: string}  $estado */
    public static function mensagem(array $estado): string
    {
        return $estado['franquia'] === null
            ? 'Esta função usa IA e a sua empresa ainda não tem limite de IA definido. O resto do sistema funciona normalmente.'
            : 'A sua empresa chegou no limite de IA deste mês. A IA volta em '.Carbon::parse($estado['volta_em'])->format('d/m')
                .'; o resto do sistema funciona normalmente.';
    }

    /** Limite atingido é uso normal, não erro do sistema: não vai para o log. */
    public function report(): bool
    {
        return true;
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $this->getMessage(), 'limite_ia' => $this->estado], 429);
        }

        return back()->with('status', ['success' => 0, 'msg' => $this->getMessage()]);
    }
}
