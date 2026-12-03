<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Jornada;

use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use InvalidArgumentException;
use Modules\Fisio\Entities\EventoDaJornada;

/**
 * Linha do tempo da pessoa (E1-07 · ADR 0478). Quem registra é quem sabe que aconteceu (agenda,
 * escalas, laudo); a linha só guarda tipo, título fixo, referência e quando.
 *
 * Idempotente: o mesmo evento da mesma referência entra uma vez (UNIQUE no banco), então o
 * listener pode rodar de novo sem duplicar. Sem sessão (job, rota pública): a empresa é argumento.
 */
final class JornadaDoPaciente
{
    /** Registra; devolve false quando o evento já estava na linha. */
    public function registrar(int $businessId, int $patientId, string $tipo, string $referenciaTipo, int $referenciaId, CarbonInterface $quando): bool
    {
        if (! isset(EventoDaJornada::TIPOS[$tipo])) {
            throw new InvalidArgumentException("Evento de jornada desconhecido: {$tipo}.");
        }
        // SUPERADMIN: empresa explícita (chamado por listener e rota pública).
        $existe = EventoDaJornada::withoutGlobalScopes()->where('business_id', $businessId)->where('tipo', $tipo)
            ->where('referencia_tipo', $referenciaTipo)->where('referencia_id', $referenciaId)->exists();
        if ($existe) {
            return false;
        }
        try {
            // SUPERADMIN: idem.
            EventoDaJornada::withoutGlobalScopes()->create([
                'business_id' => $businessId, 'patient_id' => $patientId, 'tipo' => $tipo, 'titulo' => EventoDaJornada::TIPOS[$tipo],
                'referencia_tipo' => $referenciaTipo, 'referencia_id' => $referenciaId, 'ocorreu_em' => $quando,
            ]);
        } catch (QueryException) {
            return false; // corrida com outro processo: o UNIQUE garantiu um só
        }

        return true;
    }

    /**
     * Linha do tempo, mais recente primeiro.
     *
     * @return list<array{tipo: string, titulo: string, quando: string}>
     */
    public function linhaDoTempo(int $businessId, int $patientId, int $limite = 30): array
    {
        // SUPERADMIN: empresa explícita.
        return EventoDaJornada::withoutGlobalScopes()->where('business_id', $businessId)->where('patient_id', $patientId)
            ->orderByDesc('ocorreu_em')->orderByDesc('id')->limit($limite)->get()
            ->map(static fn (EventoDaJornada $e) => ['tipo' => $e->tipo, 'titulo' => $e->titulo, 'quando' => $e->ocorreu_em->toIso8601String()])
            ->values()->all();
    }
}
