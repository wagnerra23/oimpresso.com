<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Clinica\Entities\Consulta;

/**
 * Sessões repetidas: "toda terça às 9h por 10 semanas" numa marcação só. O dia que cai em feriado,
 * férias ou horário ocupado é pulado e a série segue até completar a quantidade pedida.
 */
final class SeriesDaClinica
{
    public function __construct(private readonly AgendaDaClinica $agenda, private readonly FuncoesDaEmpresa $funcoes) {}

    /**
     * @param  array<string, mixed>  $d  os dados da 1ª consulta (os de {@see AgendaDaClinica::marcar()})
     * @return array{serie: string, marcadas: list<Consulta>, puladas: list<array{dia: string, motivo: string}>}
     */
    public function marcar(User $quem, int $businessId, array $d, int $sessoes, int $semanas = 1): array
    {
        $this->funcoes->exigir($businessId, 'clinica', 'series');
        if ($sessoes < 2 || $sessoes > 60 || $semanas < 1 || $semanas > 8) {
            throw new DomainException('Marque de 2 a 60 sessões, com intervalo de 1 a 8 semanas.');
        }

        return $this->agenda->umaPorVez($businessId, fn () => DB::transaction(function () use ($quem, $businessId, $d, $sessoes, $semanas) {
            $serie = (string) Str::uuid();
            $dia = Carbon::parse($d['dia']);
            $marcadas = [];
            $puladas = [];
            // Até o dobro das semanas pedidas: um bloqueio longo não vira repetição sem fim.
            // Série pula feriado nacional mesmo sem a função de horários; com ela, vale o que a clínica escolheu.
            $pulaFeriado = ! $this->funcoes->ligada($businessId, 'clinica', 'horarios');
            for ($i = 0; count($marcadas) < $sessoes && $i < $sessoes * 2 + 8; $i++) {
                if ($pulaFeriado && HorariosDaClinica::feriadoNacional($dia)) {
                    $puladas[] = ['dia' => $dia->toDateString(), 'motivo' => 'Neste dia é feriado nacional.'];
                    $dia->addWeeks($semanas);

                    continue;
                }
                if ($marcadas === [] && ($ja = $this->jaMarcada($businessId, $d, $dia, $sessoes, $semanas)) !== null) {
                    throw new DomainException('Esta série já está marcada: '.$ja['quantas'].($ja['quantas'] === 1 ? ' sessão' : ' sessões').' a partir de '.$ja['primeira']->format('d/m').'. Para mais sessões, comece depois da última, em '.$ja['ultima']->format('d/m').'.');
                }
                try {
                    $c = $this->agenda->marcar($quem, $businessId, ['dia' => $dia->toDateString(), 'serie' => $serie] + $d);
                    $d = ['paciente_id' => (int) $c->contact_id] + array_diff_key($d, ['paciente_nome' => 1, 'paciente_celular' => 1]);
                    $marcadas[] = $c;
                } catch (ValidationException $e) {
                    $erros = $e->errors();
                    if (! isset($erros['hora']) && ! isset($erros['sala_id'])) {
                        throw $e;
                    }
                    $puladas[] = ['dia' => $dia->toDateString(), 'motivo' => (string) (($erros['hora'] ?? $erros['sala_id'])[0])];
                }
                $dia->addWeeks($semanas);
            }
            if ($marcadas === []) {
                throw new DomainException('Nenhuma sessão coube neste dia e horário. '.$puladas[0]['motivo']);
            }

            return compact('serie', 'marcadas', 'puladas');
        }));
    }

    /**
     * O mesmo paciente já tem série nestas datas, hora e profissional? É o mesmo pedido enviado de novo:
     * sem isto, cada data ocupada seria pulada e a série se repetiria mais adiante. Olha todas as datas
     * pedidas, porque a primeira sessão pode ter sido cancelada ou remarcada.
     *
     * @param  array<string, mixed>  $d
     * @return array{quantas: int, primeira: Carbon, ultima: Carbon}|null
     */
    private function jaMarcada(int $businessId, array $d, Carbon $dia, int $sessoes, int $semanas): ?array
    {
        $prof = isset($d['profissional_user_id']) ? (int) $d['profissional_user_id'] : null;
        $nome = mb_strtolower(trim((string) ($d['paciente_nome'] ?? '')));
        $c = Consulta::query()->from('clinica_consultas')->join('contacts as p', 'p.id', '=', 'clinica_consultas.contact_id')
            ->where('clinica_consultas.business_id', $businessId)->whereIn('clinica_consultas.inicio', array_map(fn (int $k) => $dia->copy()->addWeeks($k * $semanas)->toDateString().' '.$d['hora'].':00', range(0, $sessoes - 1)))
            ->where('clinica_consultas.situacao', Consulta::MARCADA)->whereNotNull('clinica_consultas.serie')
            ->when($prof !== null, fn ($q) => $q->where('clinica_consultas.profissional_user_id', $prof), fn ($q) => $q->whereNull('clinica_consultas.profissional_user_id'))
            ->when(isset($d['paciente_id']), fn ($q) => $q->where('clinica_consultas.contact_id', (int) $d['paciente_id']), fn ($q) => $q->whereRaw('LOWER(p.name) = ?', [$nome]))
            ->orderBy('clinica_consultas.inicio')->first(['clinica_consultas.serie']);
        if ($c === null) {
            return null;
        }
        $dias = Consulta::query()->where('business_id', $businessId)->where('serie', $c->serie)->where('situacao', Consulta::MARCADA)->orderBy('inicio')->pluck('inicio');

        return ['quantas' => $dias->count(), 'primeira' => Carbon::parse($dias->first()), 'ultima' => Carbon::parse($dias->last())];
    }

    /** Cancela o que ainda falta da série, desta consulta em diante. */
    public function cancelarRestante(User $quem, int $businessId, int $consultaId, ?string $motivo): int
    {
        $c = Consulta::query()->where('business_id', $businessId)->findOrFail($consultaId);
        if ($c->serie === null) {
            throw new DomainException('Esta consulta não faz parte de uma série.');
        }
        $ids = Consulta::query()->where('business_id', $businessId)->where('serie', $c->serie)->where('situacao', Consulta::MARCADA)
            ->where('inicio', '>=', $c->inicio)->pluck('id');
        foreach ($ids as $id) {
            $this->agenda->cancelar($businessId, (int) $id, $quem, $motivo ?? 'série cancelada');
        }

        return $ids->count();
    }
}
