<?php

namespace Modules\Ponto\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ponto\Jobs\ReapurarDiaJob;

/**
 * Calcula o dia sem ninguém pedir. Nasce desligado: cada empresa liga em Configurações do Ponto
 * (`apuracao.automatica`).
 *
 * - A cada batida, correção de batida ou arquivo de relógio importado: os dias afetados.
 * - De madrugada (`ponto:apurar-dias`): os dois dias anteriores de todos, porque quem faltou não
 *   bate ponto e só assim a falta aparece.
 *
 * Mudança de licença ou feriado (`refazer()`) vale só na empresa com a conta nova ligada, e só nos dias
 * que já tinham conta. Na conta anterior, o dia gravado continua como está até alguém pedir a apuração.
 *
 * Mês fechado não muda: `refazer()` pula os dias dele, e o `ApuracaoService` confere de novo.
 */
class ApuracaoAutomatica
{
    public function __construct(private readonly ParametrosDaEmpresa $parametros)
    {
    }

    public function ligada(int $businessId): bool
    {
        return $this->parametros->contaNova($businessId) && $this->parametros->valor($businessId, 'apuracao.automatica', false);
    }

    /** Uma batida entrou ou foi corrigida: refaz o dia dela e a véspera (turno que passa da meia-noite). */
    public function marcacaoMudou(int $businessId, int $colaboradorId, CarbonInterface $momento): void
    {
        if (! $this->ligada($businessId)) {
            return;
        }
        $dia = CarbonImmutable::parse($momento->toDateString());
        $dias = $momento->hour < 12 ? [$dia->subDay(), $dia] : [$dia];
        DB::afterCommit(fn () => $this->despachar($businessId, $colaboradorId, $dias));
    }

    /** Arquivo de relógio importado: refaz os dias das batidas que ele trouxe. */
    public function importacaoTerminou(int $businessId, int $importacaoId): void
    {
        if (! $this->ligada($businessId)) {
            return;
        }
        DB::table('ponto_marcacoes')
            ->where('business_id', $businessId)
            ->where('dispositivo_id', 'afd:' . $importacaoId)
            ->selectRaw('DISTINCT colaborador_config_id, DATE(momento) as dia')
            ->get()
            ->each(fn ($l) => $this->despachar($businessId, (int) $l->colaborador_config_id, [CarbonImmutable::parse($l->dia)]));
    }

    /**
     * Licença ou feriado mudou no período: refaz os dias que já tinham conta. `$userId` nulo = todos
     * os colaboradores da empresa.
     */
    public function refazer(int $businessId, ?int $userId, string $inicio, string $fim): int
    {
        if (! $this->parametros->contaNova($businessId)) {
            return 0;
        }
        $dias = DB::table('ponto_apuracao_dia as a')
            ->join('ponto_colaborador_config as c', 'c.id', '=', 'a.colaborador_config_id')
            ->where('a.business_id', $businessId)
            ->where('c.business_id', $businessId)
            ->when($userId !== null, fn ($q) => $q->where('c.user_id', $userId))
            ->whereBetween('a.data', [$inicio, $fim])
            ->orderBy('a.data')
            ->get(['a.colaborador_config_id', 'a.data'])
            ->reject(fn ($d) => FechamentoService::mesFechado($businessId, CarbonImmutable::parse($d->data)));
        foreach ($dias as $d) {
            $this->despachar($businessId, (int) $d->colaborador_config_id, [CarbonImmutable::parse($d->data)]);
        }

        return $dias->count();
    }

    /** @param array<int, CarbonInterface> $dias */
    private function despachar(int $businessId, int $colaboradorId, array $dias): void
    {
        foreach ($dias as $dia) {
            // Com a fila `sync` o cálculo roda aqui: um erro nele não pode desfazer a batida, que é
            // registro legal. Fica no log e a madrugada tenta de novo.
            try {
                ReapurarDiaJob::dispatch($businessId, $colaboradorId, $dia->toDateString());
            } catch (\Throwable $e) {
                Log::error('ponto.apuracao.automatica.falhou', [
                    'business_id' => $businessId, 'colaborador_id' => $colaboradorId,
                    'data' => $dia->toDateString(), 'erro' => $e->getMessage(),
                ]);
            }
        }
    }
}
