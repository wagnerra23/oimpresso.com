<?php

declare(strict_types=1);

namespace Modules\Ponto\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use App\Tenancy\ContextoEmpresa;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Services\FeriasService;

/**
 * Sinal `ferias_vencendo`: período de férias da CLT perto do fim do prazo para dar, ou já vencido.
 *
 * Fonte: `FeriasService::alertas` (US-PONTO-018), a mesma conta da tela de conformidade do Ponto:
 * período aquisitivo de 12 meses a partir da admissão, concessivo nos 12 meses seguintes; com saldo
 * e o concessivo acabando em até `dias` (padrão 60) ou já acabado. Depois do concessivo as férias
 * são pagas em dobro (CLT art. 137). Colaborador que controla ponto, ativo, com admissão.
 *
 * Dado de funcionário: o fato leva só o nome, os dias de saldo e o prazo. Nunca salário, CPF ou
 * matrícula. Só leitura. A conta roda dentro da empresa pedida (`ContextoEmpresa::comEmpresa`):
 * o motor roda no CLI e os models do Ponto filtram pela empresa do contexto.
 */
final class FeriasVencendoSinal implements SinaisDoModulo
{
    public const SINAL = 'ferias_vencendo';

    public function __construct(
        private readonly FeriasService $ferias,
        private readonly ContextoEmpresa $contexto,
    ) {}

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! $this->temTabelas()) {
            return [];
        }
        $dias = max(0, (int) ($parametros['dias'] ?? 60));
        /** @var array<int, array{colaborador_id: int, matricula: ?string, periodo: array<string, mixed>}> $alertas */
        $alertas = $this->contexto->comEmpresa($businessId, fn (): array => $this->ferias->alertas($businessId, Carbon::parse($hoje->toDateString()), $dias));
        if ($alertas === []) {
            return [];
        }
        $pessoas = $this->pessoas($businessId, array_map(static fn (array $a): int => (int) $a['colaborador_id'], $alertas));

        $saida = [];
        foreach ($alertas as $a) {
            $colabId = (int) $a['colaborador_id'];
            $p = $a['periodo'];
            $numero = (int) $p['numero'];
            $pessoa = $pessoas[$colabId] ?? ['nome' => 'Funcionário sem nome', 'user_id' => null];
            $chaveOrdem = sprintf('ferias:%012d:%03d', $colabId, $numero);
            $saida[$chaveOrdem] = [
                'referencia' => 'ferias:'.$colabId.':'.$numero,
                'dados'      => [
                    'colaborador_id'   => $colabId,
                    'user_id'          => $pessoa['user_id'],
                    'nome'             => $pessoa['nome'],
                    'periodo'          => $numero,
                    'saldo_dias'       => (int) $p['saldo'],
                    'prazo'            => (string) $p['concessivo_fim'],
                    'vencidas'         => $p['situacao'] === FeriasService::SITUACAO_VENCIDO,
                    'dias_para_vencer' => $p['dias_para_vencer'] !== null ? (int) $p['dias_para_vencer'] : null,
                ],
            ];
        }
        ksort($saida, SORT_STRING);

        return array_values($saida);
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        if ($businessId <= 0 || ! preg_match('/^ferias:(\d+):(\d+)$/', $referencia, $m) || ! $this->temTabelas()) {
            return null;
        }
        $colabId = (int) $m[1];
        $numero = (int) $m[2];

        return $this->contexto->comEmpresa($businessId, function () use ($businessId, $colabId, $numero, $hoje): ?array {
            $colab = Colaborador::query()->where('business_id', $businessId)->whereKey($colabId)->first();
            if ($colab === null) {
                return null;
            }
            foreach ($this->ferias->periodos($colab, Carbon::parse($hoje->toDateString())) as $p) {
                if ((int) $p['numero'] === $numero) {
                    return [
                        'situacao'   => (string) $p['situacao'],
                        'quitado'    => $p['situacao'] === FeriasService::SITUACAO_QUITADO,
                        'saldo_dias' => (int) $p['saldo'],
                        'prazo'      => (string) $p['concessivo_fim'],
                    ];
                }
            }

            return null;
        });
    }

    private function temTabelas(): bool
    {
        return Schema::hasTable('ponto_colaborador_config') && Schema::hasTable('ponto_apuracao_dia')
            && Schema::hasTable('essentials_leaves') && Schema::hasTable('essentials_leave_types');
    }

    /**
     * Nome de cada colaborador (só nome; nada de documento).
     *
     * @param  list<int>  $ids
     * @return array<int, array{nome: string, user_id: ?int}>
     */
    private function pessoas(int $businessId, array $ids): array
    {
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $saida = [];
        $linhas = DB::table('ponto_colaborador_config as c')
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'c.user_id')->where('u.business_id', '=', $businessId))
            ->where('c.business_id', $businessId)
            ->whereIn('c.id', array_values(array_unique($ids)))
            ->get(['c.id', 'u.id as user_id', 'u.first_name', 'u.last_name']);
        foreach ($linhas as $l) {
            $nome = trim(((string) ($l->first_name ?? '')).' '.((string) ($l->last_name ?? '')));
            $saida[(int) $l->id] = ['nome' => $nome !== '' ? $nome : 'Funcionário sem nome', 'user_id' => $l->user_id !== null ? (int) $l->user_id : null];
        }

        return $saida;
    }
}
