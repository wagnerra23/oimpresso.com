<?php

namespace Modules\TerapiaOcupacional\Services\Pacing;

use Illuminate\Support\Carbon;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\TerapiaOcupacional\Entities\PacingAlerta;
use Modules\TerapiaOcupacional\Entities\PacingRegistro;
use Modules\TerapiaOcupacional\Entities\Termo;
use Modules\TerapiaOcupacional\Entities\TermoEvento;
use Modules\TerapiaOcupacional\Services\Telessaude\TermosDeTelessaude;

/**
 * Leitura do termo de telessaúde e do diário de pacing para as telas (US-TO-004/005): o prontuário da TO
 * e a tela do paciente no app. Tudo filtrado pelo business do plano.
 */
class PainelDePacing
{
    public function __construct(
        private readonly TermosDeTelessaude $termos,
        private readonly DiarioDePacing $diario,
    ) {}

    /** @return array<string, mixed>|null */
    public function termo(Plano $plano): ?array
    {
        $t = $this->termos->doPlano((int) $plano->business_id, (int) $plano->id);
        if (! $t instanceof Termo) {
            return null;
        }

        return [
            'id' => $t->id,
            'versao' => $t->versao,
            'modalidades' => array_values((array) $t->modalidades),
            'texto' => $t->texto,
            'hash' => substr($t->texto_hash, 0, 12),
            'situacao' => $t->situacao(),
            'emitido_em' => $t->created_at->toIso8601String(),
            'crefito' => "CREFITO {$t->crefito_registro}/{$t->crefito_uf}",
            'norma' => TermosDeTelessaude::REFERENCIA_NORMA,
            'eventos' => $t->eventos->sortBy('id')->map(fn (TermoEvento $e) => [
                'tipo' => $e->tipo,
                'nome' => $e->nome,
                'papel' => $e->papel,
                'em' => $e->created_at->toIso8601String(),
                'hash' => substr($e->hash, 0, 12),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function painel(Plano $plano, int $dias = 28, ?Carbon $hoje = null): array
    {
        $biz = (int) $plano->business_id;
        $hoje ??= now()->startOfDay();
        $de = $hoje->copy()->subDays($dias - 1);
        $cota = $this->diario->cotaVigente($biz, (int) $plano->id);
        $agregados = $this->diario->agregadosPorDia($biz, (int) $plano->id, $de, $hoje);
        // SUPERADMIN: app do paciente sem sessão — filtro explícito pelo business do plano (ADR 0093).
        $alertas = PacingAlerta::withoutGlobalScopes()->where('business_id', $biz)->where('plano_id', $plano->id)
            ->latest('dia_queda')->limit(20)->get();

        return [
            'periodos' => collect((array) config('terapiaocupacional.pacing.periodos'))->map(fn ($r, $k) => ['periodo' => $k, 'rotulo' => $r])->values()->all(),
            'bloco_minutos' => (int) config('terapiaocupacional.pacing.bloco_minutos', 30),
            'cota' => $cota === null ? null : [
                'blocos_dia' => $cota->blocos_dia,
                'orientacao' => $cota->orientacao,
                'desde' => $cota->created_at->toDateString(),
                'crefito' => "CREFITO {$cota->crefito_registro}/{$cota->crefito_uf}",
            ],
            'dias' => collect($agregados)->map(fn (array $a, string $dia) => ['dia' => $dia] + $a)->values()->all(),
            'alertas' => $alertas->map(fn (PacingAlerta $a) => [
                'id' => $a->id,
                'dia_pico' => $a->dia_pico->toDateString(),
                'dia_queda' => $a->dia_queda->toDateString(),
                'blocos_pico' => $a->blocos_pico,
                'cota' => $a->cota,
                'energia' => [(float) $a->energia_pico, (float) $a->energia_queda],
                'dor' => [(float) $a->dor_pico, (float) $a->dor_queda],
                'whatsapp' => $a->whatsapp,
            ])->values()->all(),
        ];
    }

    /** @return list<array{periodo: string, energia: int, dor: int, blocos: int, nota: string|null}> */
    public function lancamentosDoDia(Plano $plano, Carbon $dia): array
    {
        // SUPERADMIN: idem.
        return PacingRegistro::withoutGlobalScopes()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->whereDate('dia', $dia->toDateString())->get()
            ->map(fn (PacingRegistro $r) => ['periodo' => $r->periodo, 'energia' => $r->energia, 'dor' => $r->dor, 'blocos' => $r->blocos, 'nota' => $r->nota])
            ->values()->all();
    }
}