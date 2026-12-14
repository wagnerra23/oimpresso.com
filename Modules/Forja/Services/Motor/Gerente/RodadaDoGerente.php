<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Rotina;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular;
use Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte;

/**
 * Uma volta do gerente numa empresa (agendador do módulo, de 15 em 15 min):
 * 1. cartões de reposição aprovados que ainda não viraram tarefa (aprovados por regra);
 * 2. as tarefas abertas andam (passos do gerente; estado novo dos cartões);
 * 3. lembretes e rotinas cuja hora chegou disparam;
 * 4. vigias medem a condição e avisam só quando ela muda para verdadeira.
 *
 * Os avisos (3 e 4) viram tarefa "precisa de você" na tela e UMA mensagem no WhatsApp do dono,
 * pelo canal de aviso que já existe ({@see AvisoAoDonoNoCelular::avisarPedidoDoDono}: só com
 * "Avisos no meu WhatsApp" ligado na empresa). Nada vai para cliente.
 *
 * Motor desligado na empresa (política com `ligado` = false) para tudo, rotinas inclusive: é o
 * botão de emergência do dono.
 */
class RodadaDoGerente
{
    public function __construct(
        private readonly TrabalhosDoGerente $trabalhos,
        private readonly RotinasDoDono $rotinas,
        private readonly AvisoAoDonoNoCelular $celular,
    ) {}

    /**
     * Empresas com algo para o gerente: rotina ativa, tarefa aberta ou reposição aprovada recente.
     *
     * @return list<int>
     */
    public static function empresasComTrabalho(CarbonImmutable $agora): array
    {
        $dias = max(1, (int) config('projectmgmt.motor.gerente_acompanhar_dias', 14));
        $agora = Agenda::noFusoDoApp($agora);
        $ids = Rotina::query()->where('estado', Rotina::ATIVA)->distinct()->pluck('business_id')
            ->merge(Trabalho::query()->whereIn('estado', Trabalho::ABERTOS)->distinct()->pluck('business_id'))
            ->merge(Tarefa::query()->where('acao_tipo', EstoqueMinimoFonte::ACAO)->where('status', Tarefa::APROVADA)->where('decidida_em', '>=', $agora->subDays($dias))->distinct()->pluck('business_id'))
            ->map(static fn ($id): int => (int) $id)->filter(static fn (int $id): bool => $id > 0)->unique()->sort()->values()->all();

        return $ids;
    }

    /**
     * @return array{status: string, cartoes?: int, andaram?: int, avisos?: int, celular?: string}
     *   status: desligado | motor_desligado | ok
     */
    public function rodar(int $businessId, CarbonImmutable $agora): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório na rodada do gerente.');
        }
        if (! (bool) config('projectmgmt.motor.gerente_ligado', true)) {
            return ['status' => 'desligado'];
        }
        $politica = Politica::query()->where('business_id', $businessId)->first();
        if ($politica !== null && ! $politica->ligado) {
            return ['status' => 'motor_desligado'];
        }

        $cartoes = $this->trabalhos->recuperarCartoesAprovados($businessId, $agora);
        $andaram = $this->trabalhos->avancarAbertos($businessId, $agora);
        $linhas = array_merge($this->rotinas->dispararAgendadas($businessId, $agora), $this->rotinas->vigiar($businessId, $agora));

        $celular = 'nada_a_avisar';
        if ($linhas !== []) {
            $frase = "Seu gerente avisa:\n- ".implode("\n- ", $linhas);
            try {
                $celular = (string) $this->celular->avisarPedidoDoDono($businessId, $frase, $agora)['status'];
            } catch (\Throwable $e) {
                // O aviso na tela já ficou gravado; o celular é só um canal a mais.
                Log::warning('forja.motor.gerente.celular_falhou', ['business_id' => $businessId, 'erro' => $e->getMessage()]);
                $celular = 'falhou';
            }
        }

        return ['status' => 'ok', 'cartoes' => $cartoes, 'andaram' => $andaram, 'avisos' => count($linhas), 'celular' => $celular];
    }
}
