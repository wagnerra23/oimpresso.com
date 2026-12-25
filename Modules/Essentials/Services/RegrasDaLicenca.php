<?php

declare(strict_types=1);

namespace Modules\Essentials\Services;

use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Essentials\Entities\EssentialsLeave;
use Modules\Essentials\Entities\EssentialsLeaveType;

/**
 * O que um pedido de licença ou férias precisa respeitar além do limite do tipo
 * (`LeaveBalanceService`).
 *
 * Todas nascem desligadas, por empresa (Configurações de Pessoas):
 * - `licenca_sem_sobrepor`: a pessoa não tem dois pedidos no mesmo dia. Desligada, a tela só avisa.
 * - `licenca_por_outra_pessoa`: ninguém aprova o próprio pedido quando há outra pessoa que pode aprovar.
 * - `folha_uma_por_mes`: uma folha por pessoa e mês (conferida no `PayrollController`).
 * - `folha_sem_quem_saiu`: a folha nova não lista quem saiu antes do mês passado. Desligada, lista todos.
 * - `folha_licenca_aprovada`: a folha conta só licença aprovada e só os dias do mês. Desligada, conta todo
 *   pedido que cabe inteiro no período.
 * - `ferias_regras_clt`: férias em até três partes, uma de 14 dias ou mais e as outras de 5 ou mais
 *   (CLT art. 134 §1º), sem começar nos dois dias antes de feriado ou do descanso semanal (§3º).
 *   Desligada, a tela só avisa.
 * - `limite_ausentes_setor`: quantas pessoas do mesmo setor podem estar fora ao mesmo tempo.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
class RegrasDaLicenca
{
    public const MAX_PARTES = 3;
    public const PARTE_MAIOR = 14;
    public const PARTE_MENOR = 5;

    /** Escolhas de ligar e desligar, na ordem da tela. */
    public const CHAVES = ['licenca_sem_sobrepor', 'licenca_por_outra_pessoa', 'folha_uma_por_mes', 'folha_sem_quem_saiu', 'folha_licenca_aprovada', 'ferias_regras_clt'];

    /** @return array{licenca_sem_sobrepor:bool, licenca_por_outra_pessoa:bool, folha_uma_por_mes:bool, folha_sem_quem_saiu:bool, folha_licenca_aprovada:bool, ferias_regras_clt:bool, limite_ausentes_setor:int} */
    public function config(int $businessId): array
    {
        $s = json_decode((string) DB::table('business')->where('id', $businessId)->value('essentials_settings'), true) ?: [];

        return [
            'licenca_sem_sobrepor' => ! empty($s['licenca_sem_sobrepor']),
            'licenca_por_outra_pessoa' => ! empty($s['licenca_por_outra_pessoa']),
            'folha_uma_por_mes' => ! empty($s['folha_uma_por_mes']),
            'folha_sem_quem_saiu' => ! empty($s['folha_sem_quem_saiu']),
            'folha_licenca_aprovada' => ! empty($s['folha_licenca_aprovada']),
            'ferias_regras_clt' => ! empty($s['ferias_regras_clt']),
            'limite_ausentes_setor' => max(0, (int) ($s['limite_ausentes_setor'] ?? 0)),
        ];
    }

    /**
     * Confere um pedido. `recusa` impede; `avisos` só informa.
     *
     * @return array{recusa:?string, avisos:list<string>}
     */
    public function conferir(int $businessId, int $userId, EssentialsLeaveType $tipo, string $inicio, string $fim, ?int $ignorarId = null): array
    {
        $config = $this->config($businessId);
        $avisos = [];
        $outro = $this->conflito($businessId, $userId, $inicio, $fim, $ignorarId);
        if ($outro !== null) {
            $avisos[] = sprintf(
                'Já existe um pedido %s de %s a %s para esta pessoa.',
                $outro->status === 'approved' ? 'aprovado' : 'em análise',
                $this->br((string) $outro->start_date), $this->br((string) $outro->end_date)
            );
            if ($config['licenca_sem_sobrepor']) {
                return ['recusa' => $avisos[0], 'avisos' => []];
            }
        }

        $setor = $config['limite_ausentes_setor'] > 0
            ? $this->setorCheio($businessId, $userId, $inicio, $fim, $config['limite_ausentes_setor'], $ignorarId) : null;
        if ($setor !== null) {
            return ['recusa' => $setor, 'avisos' => []];
        }

        $ferias = $tipo->getAttribute('ferias_clt') ? $this->problemasDasFerias($businessId, $userId, $inicio, $fim, $ignorarId) : [];
        if ($ferias !== [] && $config['ferias_regras_clt']) {
            return ['recusa' => implode(' ', $ferias), 'avisos' => []];
        }

        return ['recusa' => null, 'avisos' => array_merge($avisos, $ferias)];
    }

    /** Pedido aprovado ou em análise da mesma pessoa que cruza o período. */
    public function conflito(int $businessId, int $userId, string $inicio, string $fim, ?int $ignorarId = null): ?EssentialsLeave
    {
        return EssentialsLeave::where('business_id', $businessId)
            ->where('user_id', $userId)
            ->whereIn('status', LeaveBalanceService::STATUS_QUE_CONSOMEM)
            ->whereDate('start_date', '<=', $fim)
            ->whereDate('end_date', '>=', $inicio)
            ->when($ignorarId !== null, fn ($q) => $q->where('id', '!=', $ignorarId))
            ->orderBy('start_date')
            ->first();
    }

    /**
     * A pessoa pode decidir este pedido? Com `licenca_por_outra_pessoa`, o próprio pedido, só quando não há mais ninguém na empresa
     * que possa aprovar (o dono que trabalha sozinho).
     */
    public function podeDecidir(User $quem, EssentialsLeave $licenca): bool
    {
        return (int) $licenca->user_id !== (int) $quem->id
            || ! $this->config((int) $licenca->business_id)['licenca_por_outra_pessoa']
            || ! $this->haOutroAprovador((int) $licenca->business_id, (int) $quem->id);
    }

    private function haOutroAprovador(int $businessId, int $userId): bool
    {
        $porPapel = DB::table('model_has_roles as mr')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->leftJoin('role_has_permissions as rp', 'rp.role_id', '=', 'r.id')
            ->leftJoin('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('mr.model_type', User::class)
            ->where(fn ($q) => $q->where('p.name', 'essentials.approve_leave')->orWhere('r.name', "Admin#{$businessId}"))
            ->select('mr.model_id');
        $direto = DB::table('model_has_permissions as mp')
            ->join('permissions as p', 'p.id', '=', 'mp.permission_id')
            ->where('mp.model_type', User::class)->where('p.name', 'essentials.approve_leave')
            ->select('mp.model_id');

        return DB::table('users')->where('business_id', $businessId)->where('id', '!=', $userId)
            ->whereNull('deleted_at')->where('status', 'active')->where('allow_login', 1)
            ->where(fn ($q) => $q->whereIn('id', $porPapel)->orWhereIn('id', $direto))
            ->exists();
    }

    /** @return list<string> o que o pedido de férias descumpre da CLT */
    public function problemasDasFerias(int $businessId, int $userId, string $inicio, string $fim, ?int $ignorarId = null): array
    {
        $ini = CarbonImmutable::parse($inicio);
        $dias = (int) $ini->diffInDays(CarbonImmutable::parse($fim)) + 1;
        $problemas = [];

        if ($dias < self::PARTE_MENOR) {
            $problemas[] = "Cada parte das férias tem no mínimo 5 dias; este pedido tem {$dias} (CLT art. 134 §1º).";
        }

        [$de, $ate] = $this->anoDasFerias($businessId, $userId, $ini);
        $partes = EssentialsLeave::where('essentials_leaves.business_id', $businessId)
            ->join('essentials_leave_types as t', 't.id', '=', 'essentials_leaves.essentials_leave_type_id')
            ->where('t.business_id', $businessId)->where('t.ferias_clt', true)
            ->where('essentials_leaves.user_id', $userId)
            ->whereIn('essentials_leaves.status', LeaveBalanceService::STATUS_QUE_CONSOMEM)
            ->whereDate('essentials_leaves.start_date', '>=', $de)->whereDate('essentials_leaves.start_date', '<=', $ate)
            ->when($ignorarId !== null, fn ($q) => $q->where('essentials_leaves.id', '!=', $ignorarId))
            ->get(['essentials_leaves.start_date', 'essentials_leaves.end_date'])
            ->map(fn ($l) => (int) CarbonImmutable::parse($l->start_date)->diffInDays(CarbonImmutable::parse($l->end_date)) + 1)
            ->push($dias);

        if ($partes->count() > self::MAX_PARTES) {
            $problemas[] = 'As férias do ano já estão divididas em três partes, o máximo da lei (CLT art. 134 §1º).';
        } elseif ($partes->max() < self::PARTE_MAIOR && ($partes->count() === self::MAX_PARTES || 30 - $partes->sum() < self::PARTE_MAIOR)) {
            $problemas[] = 'Uma das partes das férias precisa ter 14 dias ou mais, e com este pedido não sobra espaço para ela (CLT art. 134 §1º).';
        }

        foreach ([1, 2] as $n) {
            $d = $ini->addDays($n);
            if ($d->isSunday() || $this->feriado($businessId, $userId, $d)) {
                $problemas[] = 'As férias não começam nos dois dias antes de ' . ($d->isSunday() ? 'domingo' : "feriado ({$d->format('d/m')})") . ' (CLT art. 134 §3º).';
                break;
            }
        }

        return $problemas;
    }

    /** O ano de férias que contém a data: conta da admissão no ponto; sem ela, o ano civil. */
    private function anoDasFerias(int $businessId, int $userId, CarbonImmutable $data): array
    {
        $admissao = Schema::hasTable('ponto_colaborador_config')
            ? DB::table('ponto_colaborador_config')->where('business_id', $businessId)->where('user_id', $userId)->value('admissao') : null;
        if (! $admissao) {
            return [$data->startOfYear()->toDateString(), $data->endOfYear()->toDateString()];
        }
        $adm = CarbonImmutable::parse($admissao);
        $inicio = $adm->addYears(max(0, (int) $adm->diffInYears($data, false)));

        return [$inicio->toDateString(), $inicio->addYear()->subDay()->toDateString()];
    }

    private function feriado(int $businessId, int $userId, CarbonImmutable $dia): bool
    {
        $local = DB::table('users')->where('business_id', $businessId)->where('id', $userId)->value('location_id');

        return DB::table('essentials_holidays')->where('business_id', $businessId)
            ->whereDate('start_date', '<=', $dia->toDateString())->whereDate('end_date', '>=', $dia->toDateString())
            ->where(fn ($q) => $q->whereNull('location_id')->when($local, fn ($w) => $w->orWhere('location_id', $local)))
            ->exists();
    }

    /** Mensagem quando o setor da pessoa já tem o máximo de gente fora em algum dia do período. */
    private function setorCheio(int $businessId, int $userId, string $inicio, string $fim, int $limite, ?int $ignorarId): ?string
    {
        $setor = DB::table('users')->where('business_id', $businessId)->where('id', $userId)->value('essentials_department_id');
        if (! $setor) {
            return null;
        }
        $fora = DB::table('essentials_leaves as l')
            ->join('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.business_id', $businessId)->where('u.business_id', $businessId)
            ->where('u.essentials_department_id', $setor)->where('l.user_id', '!=', $userId)
            ->whereIn('l.status', LeaveBalanceService::STATUS_QUE_CONSOMEM)
            ->whereDate('l.start_date', '<=', $fim)->whereDate('l.end_date', '>=', $inicio)
            ->when($ignorarId !== null, fn ($q) => $q->where('l.id', '!=', $ignorarId))
            ->get(['l.user_id', 'l.start_date', 'l.end_date', 'u.first_name']);

        for ($d = CarbonImmutable::parse($inicio), $ate = CarbonImmutable::parse($fim); $d->lte($ate); $d = $d->addDay()) {
            $noDia = $fora->filter(fn ($l) => substr((string) $l->start_date, 0, 10) <= $d->toDateString() && substr((string) $l->end_date, 0, 10) >= $d->toDateString())
                ->unique('user_id');
            if ($noDia->count() >= $limite) {
                return "Em {$d->format('d/m')} o setor já tem {$noDia->count()} pessoa(s) fora ({$noDia->pluck('first_name')->implode(', ')}), e o limite é {$limite}.";
            }
        }

        return null;
    }

    private function br(string $data): string
    {
        return CarbonImmutable::parse($data)->format('d/m/Y');
    }
}
