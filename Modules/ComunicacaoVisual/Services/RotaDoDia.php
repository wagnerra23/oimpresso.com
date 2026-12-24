<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A rota do dia (US-COMVIS-042): instalações marcadas e entregas prometidas para a data, por horário, com o endereço.
 * Entrega = OS na etapa Entrega com prazo naquele dia ou já vencido. O endereço é o de entrega do orçamento e, sem ele,
 * o do cadastro do cliente. Só lê. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class RotaDoDia
{
    /** @return array{dia: string, paradas: list<array<string, mixed>>, sem_endereco: int} */
    public function montar(int $businessId, Carbon $dia): array
    {
        $base = fn () => DB::table('comvis_os as o')->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->where('o.business_id', $businessId)->whereNull('o.deleted_at');
        $campos = ['o.id', 'o.numero', 'q.entregar_a', 'q.entregar_endereco', 'c.name as cliente', 'c.address_line_1', 'c.numero as porta', 'c.address_line_2', 'c.neighborhood', 'c.city', 'c.state', 'c.zip_code'];

        $instalacoes = $base()->join('cv_instalacoes as i', fn ($j) => $j->on('i.os_id', '=', 'o.id')->on('i.business_id', '=', 'o.business_id'))
            ->whereNull('i.deleted_at')->whereDate('i.data_agendada', $dia->toDateString())->whereIn('i.status', ['agendada', 'em_execucao', 'concluida'])
            ->orderBy('i.data_agendada')->get([...$campos, 'i.data_agendada', 'i.veiculo', 'i.status', 'i.endereco_json'])
            ->map(fn ($l) => self::parada($l, 'instalacao', Carbon::parse($l->data_agendada)->format('H:i'), $l->veiculo));
        $entregas = $base()->where('o.status_etapa', 'entrega')->whereDate('o.data_prazo', '<=', $dia->toDateString())->orderBy('o.data_prazo')->orderBy('o.id')
            ->get([...$campos, 'o.data_prazo', 'o.prateleira'])
            ->map(fn ($l) => self::parada($l, 'entrega', null, null) + ['prateleira' => $l->prateleira, 'vencida' => Carbon::parse($l->data_prazo)->lt($dia->copy()->startOfDay())]);
        $paradas = $instalacoes->concat($entregas)->values();

        return ['dia' => $dia->toDateString(), 'paradas' => $paradas->all(), 'sem_endereco' => $paradas->whereNull('endereco')->count()];
    }

    /** @return array<string, mixed> */
    private static function parada(object $l, string $tipo, ?string $hora, ?string $veiculo): array
    {
        $instalar = isset($l->endereco_json) ? json_decode((string) $l->endereco_json, true) : null;
        $doLocal = is_array($instalar) ? implode(', ', array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', $instalar))) : '';
        $doCadastro = implode(', ', array_filter(array_map('trim', [(string) $l->address_line_1, (string) $l->porta, (string) $l->address_line_2, (string) $l->neighborhood, (string) $l->city, (string) $l->state, (string) $l->zip_code])));
        $endereco = $doLocal !== '' ? $doLocal : (trim((string) $l->entregar_endereco) !== '' ? (string) $l->entregar_endereco : $doCadastro);

        return ['tipo' => $tipo, 'os_id' => (int) $l->id, 'numero' => (string) $l->numero, 'hora' => $hora, 'veiculo' => $veiculo,
            'quem' => $l->entregar_a ?: $l->cliente, 'endereco' => $endereco !== '' ? $endereco : null];
    }
}
