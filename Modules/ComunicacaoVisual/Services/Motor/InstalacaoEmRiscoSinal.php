<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Entities\Instalacao;

/**
 * Sinal `instalacao_em_risco`: instalação da comunicação visual que precisa do dono hoje.
 *
 * Fonte: `cv_instalacoes` (US-COMVIS-007, AgendaInstalacao), sem as apagadas. Dois casos:
 *  - `atrasada`: agendada, em execução ou esperando reagendamento, sem `data_realizada`, cujo dia
 *    (o fim previsto, ou o início quando não há fim) já passou;
 *  - `sem_equipe`: agendada para amanhã sem ninguém na equipe (a agenda nova exige equipe; ficam
 *    as instalações antigas e as gravadas por outro caminho).
 * Não há cadastro de material da instalação: material confirmado fica fora (não se inventa coluna).
 *
 * Valor e cliente: a OS da CV (`comvis_os.valor_total`, ou o total do orçamento, e o contato do
 * orçamento) ou, nas instalações antigas, a ordem `cv_ordens_producao` (total e contato).
 * Só leitura, `business_id` em toda consulta, inclusive nos joins.
 */
final class InstalacaoEmRiscoSinal implements SinaisDoModulo
{
    public const SINAL = 'instalacao_em_risco';

    public const ATRASADA = 'atrasada';

    public const SEM_EQUIPE = 'sem_equipe';

    /** Fechadas: o resto de `Instalacao::STATUSES` está aberto (a lista mora só na Entity). */
    private const FECHADAS = ['concluida', 'cancelada'];

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('cv_instalacoes')) {
            return [];
        }
        $inicioHoje = $hoje->startOfDay();
        $temFim = Schema::hasColumn('cv_instalacoes', 'data_fim');
        $temOs = Schema::hasColumn('cv_instalacoes', 'os_id') && Schema::hasTable('comvis_os');

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $linhas = DB::table('cv_instalacoes')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->whereIn('status', array_values(array_diff(Instalacao::STATUSES, self::FECHADAS)))
            ->whereNull('data_realizada')
            ->whereNotNull('data_agendada')
            ->where('data_agendada', '<', $inicioHoje->addDays(2)->toDateTimeString())
            ->orderBy('id')
            ->get(array_merge(['id', 'ordem_id', 'status', 'data_agendada', 'equipe_user_ids_json'], $temFim ? ['data_fim'] : [], $temOs ? ['os_id'] : []));

        $escolhidas = [];
        foreach ($linhas as $l) {
            $inicio = CarbonImmutable::parse((string) $l->data_agendada);
            $fimPrevisto = $temFim && $l->data_fim !== null ? CarbonImmutable::parse((string) $l->data_fim) : $inicio;
            $equipe = array_values(array_filter((array) (json_decode((string) $l->equipe_user_ids_json, true) ?: [])));
            if ($fimPrevisto->startOfDay()->lessThan($inicioHoje)) {
                $escolhidas[] = [$l, self::ATRASADA, (int) $fimPrevisto->startOfDay()->diffInDays($inicioHoje), $equipe];
            } elseif ($l->status === 'agendada' && $inicio->startOfDay()->equalTo($inicioHoje->addDay()) && $equipe === []) {
                $escolhidas[] = [$l, self::SEM_EQUIPE, 0, $equipe];
            }
        }
        if ($escolhidas === []) {
            return [];
        }

        $daOs = $temOs ? $this->dadosDasOs($businessId, array_map(static fn (array $e): int => (int) ($e[0]->os_id ?? 0), $escolhidas)) : [];
        $daOrdem = $this->dadosDasOrdens($businessId, array_map(static fn (array $e): int => (int) ($e[0]->ordem_id ?? 0), $escolhidas));
        $nomes = $this->nomesDeContatos($businessId, array_merge(array_column($daOs, 'cliente_id'), array_column($daOrdem, 'cliente_id')));

        $saida = [];
        foreach ($escolhidas as [$l, $motivo, $diasAtraso, $equipe]) {
            $osId = $temOs && $l->os_id !== null ? (int) $l->os_id : null;
            $dono = $osId !== null ? ($daOs[$osId] ?? null) : ($l->ordem_id !== null ? ($daOrdem[(int) $l->ordem_id] ?? null) : null);
            $clienteId = $dono['cliente_id'] ?? null;
            $saida['instalacao:'.(int) $l->id] = [
                'referencia' => 'instalacao:'.(int) $l->id,
                'dados'      => [
                    'instalacao_id' => (int) $l->id,
                    'os_id'         => $osId,
                    'numero'        => $dono['numero'] ?? null, // sem OS nem ordem da empresa: a fonte cita o nº da instalação
                    'cliente_id'    => $clienteId,
                    'cliente'       => $clienteId !== null ? ($nomes[$clienteId] ?? null) : null,
                    'valor'         => round((float) ($dono['valor'] ?? 0.0), 2),
                    'motivo'        => $motivo,
                    'status'        => (string) $l->status,
                    'data_agendada' => CarbonImmutable::parse((string) $l->data_agendada)->format('Y-m-d H:i'),
                    'dias_atraso'   => $diasAtraso,
                    'pessoas_na_equipe' => count($equipe),
                ],
            ];
        }
        ksort($saida, SORT_STRING);

        return array_values($saida);
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $id = str_starts_with($referencia, 'instalacao:') ? (int) substr($referencia, 11) : 0;
        if ($businessId <= 0 || $id <= 0 || ! Schema::hasTable('cv_instalacoes')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $l = DB::table('cv_instalacoes')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->first(['status', 'data_agendada', 'data_realizada', 'equipe_user_ids_json', 'deleted_at']);
        if ($l === null) {
            return null;
        }

        return [
            'status'            => (string) $l->status,
            'apagada'           => $l->deleted_at !== null,
            'concluida'         => $l->status === 'concluida' || $l->data_realizada !== null,
            'realizada_em'      => $l->data_realizada !== null ? substr((string) $l->data_realizada, 0, 10) : null,
            'data_agendada'     => $l->data_agendada !== null ? substr((string) $l->data_agendada, 0, 10) : null,
            'pessoas_na_equipe' => count(array_filter((array) (json_decode((string) $l->equipe_user_ids_json, true) ?: []))),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{numero: string, valor: float, cliente_id: ?int}>
     */
    private function dadosDasOs(int $businessId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('comvis_os as os')->where('os.business_id', $businessId)->whereIn('os.id', $ids);
        $temOrcamento = Schema::hasTable('comvis_orcamentos');
        if ($temOrcamento) {
            $q->leftJoin('comvis_orcamentos as orc', fn ($j) => $j->on('orc.id', '=', 'os.orcamento_id')->where('orc.business_id', '=', $businessId));
        }
        $saida = [];
        foreach ($q->get(array_merge(['os.id', 'os.numero', 'os.valor_total'], $temOrcamento ? ['orc.contato_id', 'orc.total'] : [])) as $o) {
            $valorOs = (float) ($o->valor_total ?? 0);
            $saida[(int) $o->id] = [
                'numero'     => (string) $o->numero,
                'valor'      => $valorOs > 0 ? $valorOs : (float) ($o->total ?? 0),
                'cliente_id' => isset($o->contato_id) ? (int) $o->contato_id : null,
            ];
        }

        return $saida;
    }

    /**
     * Instalações antigas, presas à ordem `cv_ordens_producao`.
     *
     * @param  list<int>  $ids
     * @return array<int, array{numero: string, valor: float, cliente_id: ?int}>
     */
    private function dadosDasOrdens(int $businessId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === [] || ! Schema::hasTable('cv_ordens_producao')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito

        return DB::table('cv_ordens_producao')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->get(['id', 'codigo', 'total', 'contato_id'])
            ->mapWithKeys(static fn ($o): array => [(int) $o->id => [
                'numero'     => (string) $o->codigo,
                'valor'      => (float) $o->total,
                'cliente_id' => $o->contato_id !== null ? (int) $o->contato_id : null,
            ]])
            ->all();
    }

    /**
     * @param  list<int|null>  $ids
     * @return array<int, string>
     */
    private function nomesDeContatos(int $businessId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito

        return DB::table('contacts')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->pluck('name', 'id')
            ->mapWithKeys(static fn ($n, $id): array => [(int) $id => (string) $n])
            ->all();
    }
}
