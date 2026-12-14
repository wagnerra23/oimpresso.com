<?php

declare(strict_types=1);

namespace Modules\Ponto\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal `ponto_com_divergencia`: dia de ponto apurado com batida faltando ou fora do horário.
 *
 * Fonte: `ponto_apuracao_dia` (ApuracaoService), dias de hoje − `dias` (padrão 1, ontem) até ontem,
 * em estado `DIVERGENCIA`, de colaborador que controla ponto e não estava desligado no dia.
 * Contam só três divergências da apuração, as que pedem ajuste de batida:
 *  - `marcacoes_impares` → batida faltando;
 *  - `falta` com falta gravada (licença aprovada zera a falta e não entra) → sem batida no dia;
 *  - `atraso_acima_tolerancia` → entrada fora do horário.
 *
 * Dado de funcionário: o fato leva só o nome e o que falta ajustar. Nunca CPF, PIS, matrícula,
 * minutos, nem o motivo de licença ou atestado. Só leitura, `business_id` em toda consulta.
 */
final class PontoComDivergenciaSinal implements SinaisDoModulo
{
    public const SINAL = 'ponto_com_divergencia';

    /** chave da divergência na apuração => o que o dono lê */
    public const AJUSTES = [
        'marcacoes_impares'       => 'batida faltando',
        'falta'                   => 'sem batida no dia',
        'atraso_acima_tolerancia' => 'entrada fora do horário',
    ];

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('ponto_apuracao_dia') || ! Schema::hasTable('ponto_colaborador_config')) {
            return [];
        }
        $dias = max(1, (int) ($parametros['dias'] ?? 1));
        $ontem = $hoje->startOfDay()->subDay()->toDateString();

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $linhas = DB::table('ponto_apuracao_dia as a')
            ->join('ponto_colaborador_config as c', fn ($j) => $j->on('c.id', '=', 'a.colaborador_config_id')->where('c.business_id', '=', $businessId))
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'c.user_id')->where('u.business_id', '=', $businessId))
            ->where('a.business_id', $businessId)
            ->where('a.estado', 'DIVERGENCIA')
            ->whereBetween('a.data', [$hoje->startOfDay()->subDays($dias)->toDateString(), $ontem])
            ->where('c.controla_ponto', true)
            ->whereNull('c.deleted_at')
            ->where(fn ($w) => $w->whereNull('c.desligamento')->orWhereColumn('c.desligamento', '>', 'a.data'))
            ->orderBy('a.id')
            ->get(['a.id', 'a.data', 'a.colaborador_config_id', 'a.falta_minutos', 'a.divergencias', 'u.first_name', 'u.last_name']);

        $saida = [];
        foreach ($linhas as $l) {
            $ajustes = self::ajustes((string) $l->divergencias, (int) $l->falta_minutos);
            if ($ajustes === []) {
                continue;
            }
            $nome = trim(((string) ($l->first_name ?? '')).' '.((string) ($l->last_name ?? '')));
            $saida['apuracao:'.str_pad((string) (int) $l->id, 12, '0', STR_PAD_LEFT)] = [
                'referencia' => 'apuracao:'.(int) $l->id,
                'dados'      => [
                    'apuracao_id'    => (int) $l->id,
                    'data'           => substr((string) $l->data, 0, 10),
                    'colaborador_id' => (int) $l->colaborador_config_id,
                    'nome'           => $nome !== '' ? $nome : 'Funcionário sem nome',
                    'ajustes'        => $ajustes,
                ],
            ];
        }
        ksort($saida, SORT_STRING);

        return array_values($saida);
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $id = str_starts_with($referencia, 'apuracao:') ? (int) substr($referencia, 9) : 0;
        if ($businessId <= 0 || $id <= 0 || ! Schema::hasTable('ponto_apuracao_dia')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $a = DB::table('ponto_apuracao_dia')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->first(['estado', 'falta_minutos', 'divergencias']);
        if ($a === null) {
            return null;
        }
        $pendentes = $a->estado === 'DIVERGENCIA' ? self::ajustes((string) $a->divergencias, (int) $a->falta_minutos) : [];

        return [
            'estado'   => (string) $a->estado,
            'ajustado' => $pendentes === [],
            'ajustes'  => $pendentes,
        ];
    }

    /**
     * O que falta ajustar no dia, na ordem de {@see self::AJUSTES}, sem repetir.
     *
     * @return list<string>
     */
    private static function ajustes(string $divergenciasJson, int $faltaMinutos): array
    {
        $chaves = [];
        foreach ((array) (json_decode($divergenciasJson, true) ?: []) as $d) {
            if (is_array($d) && isset($d['chave']) && is_string($d['chave'])) {
                $chaves[$d['chave']] = true;
            }
        }
        if (isset($chaves['licenca_abonou_dia']) || $faltaMinutos <= 0) {
            unset($chaves['falta']); // dia abonado: não é falta a ajustar
        }
        $saida = [];
        foreach (self::AJUSTES as $chave => $rotulo) {
            if (isset($chaves[$chave])) {
                $saida[] = $rotulo;
            }
        }

        return $saida;
    }
}
