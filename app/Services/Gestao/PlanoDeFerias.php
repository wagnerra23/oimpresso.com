<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\Essentials\Entities\EssentialsLeaveType;
use Modules\Essentials\Services\RegrasDaLicenca;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Services\FeriasService;

/**
 * Férias do ano por setor, venda de até um terço (CLT art. 143) e férias coletivas (art. 139).
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class PlanoDeFerias
{
    public function __construct(private readonly FeriasService $ferias, private readonly RegrasDaLicenca $regras)
    {
    }

    /**
     * Férias pedidas e aprovadas no ano, com quem do mesmo setor está fora nos mesmos dias.
     *
     * @param  list<int>|null  $soPessoas
     */
    public function doAno(int $biz, int $ano, ?array $soPessoas = null): array
    {
        $ls = DB::table('essentials_leaves as l')->join('essentials_leave_types as t', 't.id', '=', 'l.essentials_leave_type_id')->join('users as u', 'u.id', '=', 'l.user_id')
            ->leftJoin('categories as s', fn ($j) => $j->on('s.id', '=', 'u.essentials_department_id')->where('s.business_id', $biz))
            ->where('l.business_id', $biz)->where('u.business_id', $biz)->where('t.ferias_clt', 1)->whereIn('l.status', ['approved', 'pending'])
            ->whereDate('l.start_date', '<=', "{$ano}-12-31")->whereDate('l.end_date', '>=', "{$ano}-01-01")->orderBy('l.start_date')
            ->get(['l.id', 'l.user_id', 'u.first_name as pessoa', 'u.essentials_department_id as setor_id', 's.name as setor', 'l.start_date as de', 'l.end_date as ate', 'l.status']);

        return $ls->when($soPessoas !== null, fn ($c) => $c->whereIn('user_id', $soPessoas))->map(fn ($l) => [
            'id' => (int) $l->id, 'user_id' => (int) $l->user_id, 'pessoa' => $l->pessoa, 'setor' => $l->setor, 'de' => substr($l->de, 0, 10), 'ate' => substr($l->ate, 0, 10), 'aprovada' => $l->status === 'approved',
            'junto_com' => $l->setor_id ? $ls->filter(fn ($o) => $o->setor_id === $l->setor_id && $o->user_id !== $l->user_id && $o->de <= $l->ate && $o->ate >= $l->de)->pluck('pessoa')->unique()->values()->all() : [],
        ])->values()->all();
    }

    /** Vende dias de um período já completo: no máximo um terço do direito, descontado do saldo. */
    public function vender(int $biz, int $userId, string $periodoInicio, int $dias, int $quem, ?CarbonImmutable $hoje = null): void
    {
        $p = collect($this->periodos($biz, $userId, $hoje))->firstWhere('inicio', $periodoInicio) ?? throw new DomainException('Período de férias não encontrado.');
        $maximo = intdiv((int) $p['dias_direito'], 3);
        if ($dias < 1 || $dias > $maximo) {
            throw new DomainException("Dá para vender de 1 a {$maximo} dias deste período (um terço, CLT art. 143).");
        }
        if ($p['situacao'] === FeriasService::SITUACAO_EM_AQUISICAO) {
            throw new DomainException('Este período ainda não está completo.');
        }
        if ($dias > $p['dias_direito'] - $p['dias_gozados']) {
            throw new DomainException('O saldo do período é menor que isso.');
        }
        DB::table('gestao_abonos')->updateOrInsert(['business_id' => $biz, 'user_id' => $userId, 'periodo_inicio' => $periodoInicio], ['dias' => $dias, 'criado_por' => $quem, 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Férias coletivas da empresa ou de um setor. Lança para todos ou para ninguém: quem já tem pedido
     * nos dias volta numa lista para acertar antes. A lei pede ao menos 10 dias corridos por período e
     * no máximo dois períodos no ano (art. 139 §1º); o aviso ao Ministério do Trabalho e ao sindicato é da empresa.
     *
     * @return array{lancadas:int, conflitos:list<string>}
     */
    public function coletivas(int $biz, ?int $setorId, CarbonImmutable $de, CarbonImmutable $ate): array
    {
        if ($de->diffInDays($ate) + 1 < 10) {
            throw new DomainException('Cada período de férias coletivas tem ao menos 10 dias corridos (CLT art. 139 §1º).');
        }
        $tipo = EssentialsLeaveType::where('business_id', $biz)->where('ferias_clt', true)->orderBy('id')->first() ?? throw new DomainException('Cadastre um tipo de licença marcado como férias.');
        $setor = $setorId ? DB::table('categories')->where('business_id', $biz)->where('category_type', 'hrm_department')->where('id', $setorId)->value('name') : null;
        if ($setorId && ! $setor) {
            throw new DomainException('Setor não encontrado.');
        }
        $marca = 'Férias coletivas' . ($setor ? ": {$setor}" : '');

        return DB::transaction(function () use ($biz, $setorId, $de, $ate, $tipo, $marca) {
            DB::table('business')->where('id', $biz)->lockForUpdate()->first(['id']);
            $periodos = DB::table('essentials_leaves')->where('business_id', $biz)->where('reason', $marca)->whereYear('start_date', $de->year)->where('status', 'approved')->distinct()->pluck('start_date');
            if ($periodos->count() >= 2) {
                throw new DomainException('Já há dois períodos de férias coletivas neste ano, o máximo da lei (CLT art. 139 §1º).');
            }
            $pessoas = DB::table('users')->where('business_id', $biz)->where('status', 'active')->whereNull('deleted_at')->where('user_type', 'user')
                ->when($setorId, fn ($q) => $q->where('essentials_department_id', $setorId))
                ->whereIn('id', DB::table('ponto_colaborador_config')->where('business_id', $biz)->whereNull('deleted_at')->whereNull('desligamento')->select('user_id'))
                ->orderBy('first_name')->get(['id', 'first_name']);
            $conflitos = $pessoas->filter(fn ($p) => $this->regras->conflito($biz, (int) $p->id, $de->toDateString(), $ate->toDateString()) !== null)->pluck('first_name')->values()->all();
            if ($conflitos !== []) {
                return ['lancadas' => 0, 'conflitos' => $conflitos];
            }
            foreach ($pessoas as $p) {
                // Pelo Model: o ponto refaz os dias quando a licença é gravada.
                \Modules\Essentials\Entities\EssentialsLeave::create(['business_id' => $biz, 'user_id' => $p->id, 'essentials_leave_type_id' => $tipo->id,
                    'start_date' => $de->toDateString(), 'end_date' => $ate->toDateString(), 'status' => 'approved', 'reason' => $marca, 'ref_no' => "COL{$de->format('Ymd')}-{$p->id}"]);
            }

            return ['lancadas' => $pessoas->count(), 'conflitos' => []];
        });
    }

    public function periodos(int $biz, int $userId, ?CarbonImmutable $hoje = null): array
    {
        $c = Colaborador::where('business_id', $biz)->where('user_id', $userId)->first();

        return $c ? $this->ferias->periodos($c, Carbon::parse(($hoje ?? CarbonImmutable::now())->toDateString())) : [];
    }
}
