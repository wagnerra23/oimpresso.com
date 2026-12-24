<?php

namespace Modules\Producao\Services;

use App\Contracts\Producao\ProgramacaoDaOs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Producao\Entities\Programacao;

/**
 * Copia as etapas de um roteiro para uma OS como programações do PCP (ADR 0436).
 *
 * Saiu do `CriarOsDaVenda::programar` (mesma conta, sem mudança) para servir também a OS da
 * Comunicação Visual, que entra no quadro com o roteiro padrão da empresa (US-COMVIS-003,
 * decisão [W] 2026-10-26). Previsão simples, sem fila (UC-FLX-06 fica fora): cada bloco começa
 * quando o anterior termina; as trilhas de um bloco começam juntas. Etapa opcional fica de fora.
 * As programações são cópia do roteiro no instante (UC-PCROT-03): editar o roteiro depois não muda
 * a OS já criada.
 *
 * Tier 0: o roteiro tem de ser da empresa; lê e grava só no `$businessId` recebido.
 */
final class ProgramacaoDoRoteiro implements ProgramacaoDaOs
{
    public function programar(int $businessId, string $osTipo, int $osId, int $roteiroId, int $autor): int
    {
        $doNegocio = DB::table('pcp_roteiros')->where('business_id', $businessId)->where('id', $roteiroId)->exists();
        if (! $doNegocio) {
            return 0;
        }
        $etapas = DB::table('pcp_roteiro_etapas')->where('business_id', $businessId)->where('roteiro_id', $roteiroId)
            ->whereNull('opcional_por')->orderBy('bloco')->orderBy('trilha')->orderBy('ordem')->get();
        $cursor = Carbon::now();
        $paradas = app(ParadasDaMaquina::class);
        $criadas = 0;
        foreach ($etapas->groupBy('bloco') as $bloco) {
            $fimBloco = $cursor->copy();
            foreach ($bloco->groupBy('trilha') as $trilha) {
                $inicio = $cursor->copy();
                foreach ($trilha as $e) {
                    $minutos = (int) round(((float) $e->horas) * 60);
                    $inicio = $paradas->depois($businessId, $e->posto_id === null ? null : (int) $e->posto_id, $inicio, $minutos); // US-COMVIS-047
                    $fim = $inicio->copy()->addMinutes($minutos);
                    Programacao::create([
                        'business_id' => $businessId, 'os_tipo' => $osTipo, 'os_id' => $osId,
                        'posto_id' => $e->posto_id, 'roteiro_etapa_id' => $e->id, 'bloco' => $e->bloco, 'trilha' => $e->trilha,
                        'ordem' => $e->ordem, 'nome' => $e->nome, 'junta' => $e->junta,
                        'inicio_previsto' => $inicio, 'fim_previsto' => $fim, 'status' => 'pendente', 'created_by' => $autor,
                    ]);
                    $inicio = $fim;
                    $criadas++;
                }
                $fimBloco = $fimBloco->max($inicio);
            }
            $cursor = $fimBloco;
        }

        return $criadas;
    }

    public function cancelar(int $businessId, string $osTipo, int $osId): int
    {
        return DB::transaction(function () use ($businessId, $osTipo, $osId): int {
            $abertas = DB::table('pcp_programacoes')->where('business_id', $businessId)->where('os_tipo', $osTipo)
                ->where('os_id', $osId)->whereIn('status', ['pendente', 'iniciada'])->lockForUpdate()->pluck('id');
            $rodando = DB::table('pcp_apontamentos as a')->where('a.business_id', $businessId)->where('a.os_tipo', $osTipo)
                ->where('a.os_id', $osId)->where('a.tipo', 'inicio')
                ->whereNotExists(fn ($q) => $q->from('pcp_apontamentos as f')->whereColumn('f.inicio_id', 'a.id'))->exists();
            if ($rodando) {
                throw new \DomainException('Há uma etapa em andamento nesta OS: encerre o apontamento antes de cancelar.');
            }

            return $abertas->isEmpty() ? 0 : DB::table('pcp_programacoes')->where('business_id', $businessId)
                ->whereIn('id', $abertas->all())->update(['status' => 'cancelada', 'updated_at' => now()]);
        });
    }

    public function criarRoteiro(int $businessId, string $nome, string $familia, array $etapas): int
    {
        return DB::transaction(function () use ($businessId, $nome, $familia, $etapas): int {
            $existe = DB::table('pcp_roteiros')->where('business_id', $businessId)->where('ativo', true)->where('nome', $nome)->where('familia', $familia)->lockForUpdate()->value('id');
            if ($existe !== null) {
                return (int) $existe;
            }
            $id = (int) DB::table('pcp_roteiros')->insertGetId(['business_id' => $businessId, 'familia' => $familia, 'nome' => $nome, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($etapas as $k => $e) {
                DB::table('pcp_roteiro_etapas')->insert(['business_id' => $businessId, 'roteiro_id' => $id, 'bloco' => $k + 1, 'trilha' => 0, 'ordem' => 0, 'nome' => $e['nome'], 'horas' => $e['horas'], 'created_at' => now(), 'updated_at' => now()]);
            }

            return $id;
        });
    }

    public function roteiros(int $businessId): array
    {
        return DB::table('pcp_roteiros')->where('business_id', $businessId)->where('ativo', true)
            ->orderBy('nome')->get(['id', 'nome', 'familia'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'nome' => (string) $r->nome, 'familia' => (string) $r->familia])
            ->values()->all();
    }
}
