<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Instalacao;

/**
 * A obra é a OS com mais de uma equipe (US-COMVIS-076): cada ida com a sua equipe e a sua filial, e um responsável só, que
 * vale para todas. Tier 0 (ADR 0093): pessoa e filial têm de ser do `$businessId`.
 */
final class ObraComVariasEquipes
{
    /** @return array{responsavel: array{id: int, nome: string}|null, equipes: list<array<string, mixed>>, avanco: ?int, filiais: list<array{id: int, nome: string}>} */
    public function daOs(int $businessId, int $osId): array
    {
        $idas = DB::table('cv_instalacoes as i')->leftJoin('business_locations as f', fn ($j) => $j->on('f.id', '=', 'i.filial_id')->on('f.business_id', '=', 'i.business_id'))->leftJoin('comvis_parceiros as p', fn ($j) => $j->on('p.id', '=', 'i.parceiro_id')->on('p.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->where('i.os_id', $osId)->whereNull('i.deleted_at')->where('i.status', '!=', 'cancelada')->orderBy('i.data_agendada')->get(['i.id', 'i.data_agendada', 'i.data_fim', 'i.status', 'i.equipe_user_ids_json', 'i.responsavel_id', 'i.filial_id', 'f.name as filial', 'p.nome as parceiro']);
        $pessoas = $idas->flatMap(fn ($i) => [...array_map('intval', json_decode((string) $i->equipe_user_ids_json, true) ?: []), (int) $i->responsavel_id])->unique()->all();
        $nomes = DB::table('users')->where('business_id', $businessId)->whereIn('id', $pessoas)->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)]);
        $avanco = DB::table('comvis_ocorrencias')->where('business_id', $businessId)->where('os_id', $osId)->where('tipo', 'diario')->orderByDesc('id')->get(['dados_json'])->map(fn ($o) => json_decode((string) $o->dados_json, true)['avanco_pct'] ?? null)->first(fn ($p) => $p !== null);
        $chefe = (int) ($idas->firstWhere('responsavel_id', '!=', null)->responsavel_id ?? 0);

        return ['responsavel' => isset($nomes[$chefe]) ? ['id' => $chefe, 'nome' => $nomes[$chefe]] : null, 'avanco' => $avanco === null ? null : (int) $avanco,
            'equipes' => $idas->map(fn ($i) => ['id' => (int) $i->id, 'inicio' => Carbon::parse($i->data_agendada)->toIso8601String(), 'fim' => $i->data_fim ? Carbon::parse($i->data_fim)->toIso8601String() : null, 'status' => $i->status, 'filial_id' => $i->filial_id !== null ? (int) $i->filial_id : null,
                'filial' => $i->filial, 'terceirizado' => $i->parceiro, 'pessoas' => array_values(array_filter(array_map(fn ($p) => $nomes[(int) $p] ?? null, json_decode((string) $i->equipe_user_ids_json, true) ?: [])))])->all(),
            'filiais' => DB::table('business_locations')->where('business_id', $businessId)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name'])->map(fn ($f) => ['id' => (int) $f->id, 'nome' => (string) $f->name])->all()];
    }

    /** Um responsável para todas as idas em aberto da OS. */
    public function responsavel(int $businessId, int $osId, int $pessoaId): int
    {
        DB::table('users')->where('business_id', $businessId)->where('id', $pessoaId)->whereNull('deleted_at')->exists() || throw new \DomainException('O responsável tem que ser desta empresa.');
        $idas = Instalacao::query()->where('cv_instalacoes.business_id', $businessId)->where('os_id', $osId)->whereNotIn('status', ['cancelada', 'concluida'])->get();
        if ($idas->isEmpty()) {
            throw new \DomainException('Marque a instalação antes de escolher o responsável.');
        }
        $idas->each(fn (Instalacao $i) => $i->forceFill(['responsavel_id' => $pessoaId])->save()); // um a um: a mudança fica no histórico

        return $idas->count();
    }

    public function filial(int $businessId, int $instalacaoId, ?int $filialId): void
    {
        $i = app(EquipeDeRua::class)->achar($businessId, $instalacaoId);
        if ($filialId !== null && ! DB::table('business_locations')->where('business_id', $businessId)->where('id', $filialId)->whereNull('deleted_at')->exists()) {
            throw new \DomainException('A filial tem que ser desta empresa.');
        }
        if (in_array($i->status, ['cancelada', 'concluida'], true)) {
            throw new \DomainException('Esta instalação já terminou.');
        }
        $i->forceFill(['filial_id' => $filialId])->save();
    }
}
