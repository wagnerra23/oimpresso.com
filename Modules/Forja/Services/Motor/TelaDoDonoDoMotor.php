<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Contracts\Motor\TelaDoDono;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;
use Modules\Forja\Services\Motor\Gerente\SugestoesDoGerente;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;

/**
 * A parte do dono na tela única da Jana: entrega a mesma montagem de /forja/motor
 * ({@see MotorController::dadosDaTela}), que confere o dono de novo e recusa com 403.
 */
final class TelaDoDonoDoMotor implements TelaDoDono
{
    public function __construct(private readonly MotorController $motor) {}

    public function disponivelPara(Request $request): bool
    {
        return $this->motor->podeDecidir($request);
    }

    /** Mesma conta do número "Para decidir" da tela: proposta do grupo que pede decisão. */
    public function esperando(Request $request): int
    {
        if (! $this->disponivelPara($request)) {
            return 0;
        }

        return Tarefa::query()
            ->where('business_id', (int) $request->session()->get('user.business_id'))
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->count();
    }

    public function dados(Request $request): array
    {
        $dados = $this->motor->dadosDaTela($request);
        // Só a tela única mostra as sugestões (UC-JUNICA-52); /forja/motor não paga as leituras.
        $dados['sugestoes'] = app(SugestoesDoGerente::class)->paraODono(
            (int) $request->session()->get('user.business_id'), (int) $request->user()->id, CarbonImmutable::now(),
        );

        return array_intersect_key($dados, array_flip(self::PARTES));
    }

    public function trabalhos(Request $request): array
    {
        abort_unless($this->disponivelPara($request), 403);

        return app(TrabalhosDoGerente::class)->lista((int) $request->session()->get('user.business_id'), CarbonImmutable::now());
    }
}
