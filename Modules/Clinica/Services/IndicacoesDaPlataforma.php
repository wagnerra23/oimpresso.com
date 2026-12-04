<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\NucleoPaciente\Entities\Compartilhamento;
use Modules\NucleoPaciente\Entities\ConviteProfissional;

/**
 * Painel de indicações da PLATAFORMA (PR C4 · ADR 0474 D9 · C4-13): convites, aceites e clínicas
 * ativas, só em NÚMERO. Nenhum nome de paciente, de profissional ou de clínica e nenhum dado clínico:
 * as consultas só contam linhas e só tocam colunas de data/situação. Um teste lê este arquivo para
 * provar que nenhuma coluna de nome, contato, evolução ou nota entra aqui.
 */
final class IndicacoesDaPlataforma
{
    /**
     * @return array{convites: array{enviados: int, aceitos: int, vencidos: int, abertos: int, taxa_aceite: int}, clinicas: array{total: int, ativas_30d: int, por_convite: int, pelo_site: int}, compartilhamentos: array{vigentes: int, revogados: int}, interesse: array<string, int>, semanas: list<array{semana: string, convites: int, aceites: int}>}
     */
    public function resumo(?Carbon $hoje = null): array
    {
        $hoje ??= now();
        // SUPERADMIN: agregado da plataforma — só COUNT de colunas de data/situação, de todas as empresas (ADR 0474 D9).
        // Dono é o NucleoPaciente: contado pelo Model dele (D5 · ADR 0485), sem escopo de empresa
        // porque o painel é da plataforma inteira; `toBase()` mantém só COUNT, sem carregar linha.
        $conv = ConviteProfissional::withoutGlobalScopes()->toBase(); // SUPERADMIN: agregado de todas as empresas (ADR 0474 D9).
        $enviados = (clone $conv)->count();
        $aceitos = (clone $conv)->whereNotNull('usado_em')->count();
        $vencidos = (clone $conv)->whereNull('usado_em')->whereNull('revogado_em')->where('expira_em', '<', $hoje)->count();
        $abertos = (clone $conv)->whereNull('usado_em')->whereNull('revogado_em')->where('expira_em', '>=', $hoje)->count();

        $clin = DB::table('clinica_clinicas');
        $ativas = DB::table('clinica_atendimentos')->where('atendido_em', '>=', $hoje->copy()->subDays(30)->toDateString())
            ->distinct()->count('business_id');

        $semanas = [];
        for ($i = 7; $i >= 0; $i--) {
            $ini = $hoje->copy()->startOfWeek()->subWeeks($i);
            $fim = $ini->copy()->endOfWeek();
            $semanas[] = [
                'semana' => $ini->toDateString(),
                'convites' => (clone $conv)->whereBetween('created_at', [$ini, $fim])->count(),
                'aceites' => (clone $conv)->whereBetween('usado_em', [$ini, $fim])->count(),
            ];
        }

        return [
            'convites' => ['enviados' => $enviados, 'aceitos' => $aceitos, 'vencidos' => $vencidos, 'abertos' => $abertos,
                'taxa_aceite' => $enviados > 0 ? (int) round(100 * $aceitos / $enviados) : 0],
            'clinicas' => ['total' => (clone $clin)->count(), 'ativas_30d' => $ativas,
                'por_convite' => (clone $clin)->where('origem', 'convite')->count(), 'pelo_site' => (clone $clin)->where('origem', 'site')->count()],
            // SUPERADMIN: agregado de todas as empresas (ADR 0474 D9), pelo Model do dono (D5 · ADR 0485).
            'compartilhamentos' => ['vigentes' => Compartilhamento::withoutGlobalScopes()->toBase()->whereNull('revogado_em')->count(),
                'revogados' => Compartilhamento::withoutGlobalScopes()->toBase()->whereNotNull('revogado_em')->count()],
            'interesse' => DB::table('clinica_interesses')->select('plano', DB::raw('COUNT(*) as n'))->groupBy('plano')->pluck('n', 'plano')
                ->map(fn ($n) => (int) $n)->all(),
            'semanas' => $semanas,
        ];
    }
}