<?php

declare(strict_types=1);

namespace App\Services\Plataforma;

use App\Services\Espaco\EspacoDaEmpresa;
use App\Services\Support\SupportAccessService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Officeimpresso\Entities\Licenca_Computador;

/**
 * Quem são os clientes da plataforma e se eles USAM o sistema (desenho aprovado por [W] em 2026-12-22:
 * `prototipo-ui/cowork/Wagner/clientes-plataforma.html`).
 *
 * O cliente é do OFFICE (programa instalado, `business.is_officeimpresso`) ou do ONLINE, e o sinal de
 * uso de um não serve para o outro: no Office é o último acesso de uma máquina
 * (`licenca_computador.dt_ultimo_acesso`; `business.dt_ultimo_acesso` não tem escritor), no online é a
 * última venda. Qualquer um dos dois recente conta como "em uso".
 *
 * SUPERADMIN: leitura global intencional (ADR 0093 §exceções) — a empresa operadora não é cliente e
 * fica fora. Quem chama confere a permissão.
 */
final class ClientesDaPlataforma
{
    public const DIAS_PROGRAMA = 30;

    public const DIAS_VENDA = 90;

    public function __construct(
        private readonly SupportAccessService $suporte,
        private readonly EspacoDaEmpresa $espacos,
    ) {}

    /** Empresas-cliente com `uso_programa` e `uso_venda` (1 linha por empresa: os joins são agregados). */
    public function consulta(): Builder
    {
        return DB::table('business')
            ->leftJoinSub(
                $this->licencas()->select('business_id', DB::raw('MAX(dt_ultimo_acesso) AS ultimo'))->groupBy('business_id'),
                'up', 'up.business_id', '=', 'business.id'
            )
            ->leftJoinSub(
                DB::table('transactions')->where('type', 'sell')->select('business_id', DB::raw('MAX(transaction_date) AS ultimo'))->groupBy('business_id'),
                'uv', 'uv.business_id', '=', 'business.id'
            )
            ->where('business.id', '!=', $this->suporte->operatorBusinessId());
    }

    public function doSistema(Builder $q, ?string $sistema): Builder
    {
        return $sistema === null ? $q : $q->whereRaw('COALESCE(business.is_officeimpresso, 0) = ?', [$sistema === 'office' ? 1 : 0]);
    }

    /** `em` = em uso · `sem` = sem uso recente · `conferir` = marcada online, mas abriu o programa. */
    public function comUso(Builder $q, ?string $uso): Builder
    {
        return match ($uso) {
            'em' => $q->whereRaw($this->sqlEmUso(), $this->cortes()),
            'sem' => $q->whereRaw('NOT ('.$this->sqlEmUso().')', $this->cortes()),
            'conferir' => $this->doSistema($q, 'online')->where('up.ultimo', '>=', $this->cortes()[0]),
            default => $q,
        };
    }

    /** @return array{todos: array{total: int, em_uso: int}, office: array{total: int, em_uso: int}, online: array{total: int, em_uso: int}} */
    public function contagens(): array
    {
        $linhas = $this->consulta()
            ->selectRaw('COALESCE(business.is_officeimpresso, 0) AS office, COUNT(*) AS total, SUM(CASE WHEN '.$this->sqlEmUso().' THEN 1 ELSE 0 END) AS em_uso', $this->cortes())
            ->groupByRaw('COALESCE(business.is_officeimpresso, 0)')
            ->get()->keyBy(fn ($l) => (int) $l->office);
        $de = fn (int $k) => ['total' => (int) ($linhas[$k]->total ?? 0), 'em_uso' => (int) ($linhas[$k]->em_uso ?? 0)];
        [$online, $office] = [$de(0), $de(1)];

        return [
            'todos' => ['total' => $online['total'] + $office['total'], 'em_uso' => $online['em_uso'] + $office['em_uso']],
            'office' => $office,
            'online' => $online,
        ];
    }

    /**
     * O que a tela diz do uso de uma empresa. Recebe as datas cruas da `consulta()`.
     *
     * @return array{em_uso: bool, conferir: bool, programa: int|null, venda: int|null}  dias desde o último uso
     */
    public function uso(bool $office, ?string $programa, ?string $venda): array
    {
        $p = $this->diasDesde($programa);
        $v = $this->diasDesde($venda);
        $abriu = $p !== null && $p <= self::DIAS_PROGRAMA;

        return [
            'em_uso' => $abriu || ($v !== null && $v <= self::DIAS_VENDA),
            'conferir' => ! $office && $abriu,
            'programa' => $p,
            'venda' => $v,
        ];
    }

    /**
     * Máquinas do programa por empresa, com a versão da que abriu por último.
     *
     * @param  list<int>  $ids
     * @return array<int, array{total: int, versao: string|null}>
     */
    public function maquinas(array $ids): array
    {
        return $this->licencas()->whereIn('business_id', $ids)
            ->orderByDesc('dt_ultimo_acesso')->orderByDesc('id')
            ->get(['business_id', 'versao_exe'])
            ->groupBy('business_id')
            ->map(fn ($g) => ['total' => $g->count(), 'versao' => $g->first()->versao_exe ?: null])
            ->all();
    }

    /**
     * QUANTAS pessoas a associação ou a clínica cuida — o número, nunca quem (ADR 0469).
     *
     * @return array{tipo: string, total: int}|null  null quando a empresa não atende pessoas
     */
    public function pessoas(int $businessId): ?array
    {
        return match ($this->espacos->chave($businessId)) {
            'associacao' => ['tipo' => 'associacao', 'total' => Schema::hasTable('assoc_associadas')
                ? DB::table('assoc_associadas')->where('business_id', $businessId)->where('situacao', 'ativa')->count() : 0],
            'clinica' => ['tipo' => 'clinica', 'total' => DB::table('contacts')->where('business_id', $businessId)
                ->whereIn('type', ['customer', 'both'])->where('is_default', 0)->whereNull('deleted_at')->count()],
            default => null,
        };
    }

    /** Último acesso de qualquer máquina da empresa; `null` = nunca abriu o programa. */
    public function ultimoPrograma(int $businessId): ?string
    {
        return $this->licencas()->where('business_id', $businessId)->max('dt_ultimo_acesso');
    }

    /** Único ponto de leitura das licenças, pelo model do módulo dono (Officeimpresso). */
    private function licencas(): Builder
    {
        return Licenca_Computador::query()->toBase();
    }

    /** Data vazia ou zero do MySQL (`0000-00-00`) é "nunca". */
    private function diasDesde(?string $data): ?int
    {
        if ($data === null || $data === '' || str_starts_with($data, '0000')) {
            return null;
        }

        return max(0, (int) Carbon::parse($data)->startOfDay()->diffInDays(now()->startOfDay()));
    }

    /** NULL conta como falso nos dois lados, para o NOT não perder quem nunca usou. */
    private function sqlEmUso(): string
    {
        return "(COALESCE(up.ultimo, '1970-01-02') >= ? OR COALESCE(uv.ultimo, '1970-01-02') >= ?)";
    }

    /** @return array{0: string, 1: string} */
    private function cortes(): array
    {
        return [
            now()->startOfDay()->subDays(self::DIAS_PROGRAMA)->toDateTimeString(),
            now()->startOfDay()->subDays(self::DIAS_VENDA)->toDateTimeString(),
        ];
    }
}
