<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Instalacao;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * Quem mudou data, medida ou situação de uma OS, e quando (US-COMVIS-076). Junta a trilha que o sistema já grava: a OS, as
 * instalações, as mudanças com motivo e as medidas corrigidas. Só lê. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class HistoricoDaOs
{
    private const NOMES = ['status_etapa' => 'Etapa', 'data_prazo' => 'Prazo', 'data_agendada' => 'Dia da instalação', 'data_fim' => 'Fim da instalação', 'status' => 'Situação da instalação', 'veiculo' => 'Veículo', 'equipe_user_ids_json' => 'Equipe', 'data_conclusao' => 'Entrega'];

    /** @return list<array{quando: string, quem: string|null, o_que: string, antes: string|null, depois: string|null}> do mais novo para o mais velho */
    public function daOs(int $businessId, int $osId): array
    {
        DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->exists() || throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(Os::class, [$osId]);
        $inst = DB::table('cv_instalacoes')->where('business_id', $businessId)->where('os_id', $osId)->pluck('id');
        $linhas = collect();
        foreach (DB::table('activity_log')->where('event', 'updated')->where(fn ($q) => $q->where(fn ($q) => $q->where('subject_type', Os::class)->where('subject_id', $osId))->orWhere(fn ($q) => $q->where('subject_type', Instalacao::class)->whereIn('subject_id', $inst)))
            ->orderBy('id')->limit(500)->get(['properties', 'causer_id', 'created_at']) as $a) {
            $p = json_decode((string) $a->properties, true) ?: [];
            foreach ($p['attributes'] ?? [] as $campo => $depois) {
                if (isset(self::NOMES[$campo])) {
                    $linhas->push([$a->created_at, $a->causer_id, self::NOMES[$campo], $p['old'][$campo] ?? null, $depois, $campo]);
                }
            }
        }
        foreach (DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('os_id', $osId)->get(['tipo', 'motivo', 'user_id', 'created_at']) as $m) {
            $linhas->push([$m->created_at, $m->user_id, ucfirst(str_replace('_', ' ', (string) $m->tipo)), null, $m->motivo, 'motivo']);
        }
        $visitas = DB::table('comvis_visitas as v')->join('comvis_os as o', fn ($j) => $j->on('o.orcamento_id', '=', 'v.orcamento_id')->on('o.business_id', '=', 'v.business_id'))->where('v.business_id', $businessId)->where('o.id', $osId)->pluck('v.id');
        $medidas = DB::table('comvis_visita_medidas')->where('business_id', $businessId)->whereIn('visita_id', $visitas)->get()->keyBy('id');
        $medida = fn ($m) => rtrim(rtrim((string) $m->largura_m, '0'), '.').' × '.rtrim(rtrim((string) $m->altura_m, '0'), '.').' m';
        foreach ($medidas as $m) {
            if ($m->substituida_por !== null && ($nova = $medidas->get($m->substituida_por)) !== null) {
                $linhas->push([$nova->created_at, $nova->user_id, 'Medida: '.$m->descricao, $medida($m), $medida($nova), 'medida']);
            }
        }
        foreach ($medidas->whereNotNull('retirada_em') as $m) {
            $linhas->push([$m->retirada_em, $m->retirada_por, 'Medida: '.$m->descricao, $medida($m), "retirada: {$m->retirada_motivo}", 'medida']);
        }
        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $linhas->pluck(1)->filter()->unique())->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $equipe = fn (array $ids) => DB::table('users')->where('business_id', $businessId)->whereIn('id', $ids)->orderBy('first_name')->pluck('first_name')->implode(', ');
        $texto = fn ($v, string $campo) => match (true) {
            $v === null || $v === '' || $v === [] => null, $campo === 'equipe_user_ids_json' => $equipe(is_array($v) ? $v : (json_decode((string) $v, true) ?: [])),
            str_starts_with($campo, 'data_') => Carbon::parse($v)->setTimezone(config('app.timezone'))->format(in_array($campo, ['data_agendada', 'data_fim'], true) ? 'd/m/Y H:i' : 'd/m/Y'), default => str_replace('_', ' ', (string) $v),
        };

        return $linhas->sortByDesc(fn ($l) => $l[0])->values()->map(fn ($l) => ['quando' => Carbon::parse($l[0])->toIso8601String(), 'quem' => $nomes[(int) $l[1]] ?? null, 'o_que' => $l[2], 'antes' => $texto($l[3], $l[5]), 'depois' => $texto($l[4], $l[5])])->all();
    }
}
