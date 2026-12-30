<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Contracts\Motor\TelaDoDono;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;
use Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono;
use Modules\Forja\Services\Motor\Gerente\SugestoesDoGerente;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\IaDoTrabalhador;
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

    /**
     * Mesma conta do número da barra da Jana: proposta do grupo que pede decisão e que o motor marcou
     * para hoje (avisar agora ou no resumo). O total, com o que pode esperar, fica dentro de Tarefas.
     */
    public function esperando(Request $request): int
    {
        if (! $this->disponivelPara($request)) {
            return 0;
        }

        return Tarefa::query()
            ->where('business_id', (int) $request->session()->get('user.business_id'))
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereIn('aviso', ['imediato', 'resumo'])
            ->count();
    }

    public function dados(Request $request): array
    {
        $dados = $this->motor->dadosDaTela($request);
        // Só a tela única mostra as sugestões (UC-JUNICA-72) e os artefatos (UC-JUNICA-54); /forja/motor não paga as leituras.
        $businessId = (int) $request->session()->get('user.business_id');
        $dados['sugestoes'] = app(SugestoesDoGerente::class)->paraODono(
            $businessId, (int) $request->user()->id, CarbonImmutable::now(),
        );
        // Os artefatos, só com a chave deles ligada.
        if (ArtefatosDoDono::ligada($businessId)) {
            $artefatos = app(ArtefatosDoDono::class)->lista($businessId, CarbonImmutable::now());
            // Com Corrigir ligado, cada artefato vem na versão atual e com as anteriores (UC-JUNICA-60).
            $dados['artefatos'] = ArtefatosDoDono::corrigirLigada($businessId) ? app(ArtefatosDoDono::class)->comVersoes($businessId, $artefatos) : $artefatos;
            // Pedir uma mudança (UC-JUNICA-61): só com a chave e a IA no ar; diz o que já está sendo mudado.
            if (ArtefatosDoDono::mudancaLigada($businessId) && IaDoTrabalhador::ligada()) {
                $dados['artefatos'] = app(ArtefatosDoDono::class)->comMudancas($businessId, $dados['artefatos']);
            }
        }

        return array_intersect_key($dados, array_flip(self::PARTES));
    }

    public function doResponsavel(Request $request): ?array
    {
        return $this->motor->dadosDoResponsavel($request);
    }

    public function trabalhos(Request $request): array
    {
        abort_unless($this->disponivelPara($request), 403);

        return app(TrabalhosDoGerente::class)->lista((int) $request->session()->get('user.business_id'), CarbonImmutable::now());
    }
}
