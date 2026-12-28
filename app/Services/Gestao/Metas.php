<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\Domain\Devolucao\Services\AbatimentoNaComissao;
use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Metas da empresa, da loja, do setor e da pessoa.
 *
 * O realizado sai do sistema (venda líquida de devolução, clientes novos, serviços entregues,
 * atendimentos resolvidos) ou do andamento que o responsável informa (`manual`). O ritmo compara com a
 * parte do mês que já passou. Quando o mês termina, o realizado é gravado e o histórico não muda.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class Metas
{
    public const INDICADORES = ['venda' => 'Venda líquida', 'novos_clientes' => 'Clientes novos', 'os_entregues' => 'Serviços entregues', 'atendimentos' => 'Atendimentos resolvidos', 'manual' => 'Informado pelo responsável'];

    public const ESCOPOS = ['empresa' => 'Empresa', 'loja' => 'Loja', 'setor' => 'Setor', 'pessoa' => 'Pessoa'];

    public function __construct(private readonly Equipe $equipe)
    {
    }

    /** Metas do mês que o usuário pode ver, com realizado, falta, ritmo e a soma das metas abaixo. */
    public function doMes(User $user, CarbonImmutable $mes, ?CarbonImmutable $hoje = null): array
    {
        $biz = (int) $user->business_id;
        $metas = DB::table('gestao_metas')->where('business_id', $biz)->where('mes', $mes->startOfMonth()->toDateString())->orderBy('id')->get();
        $todas = $metas->map(fn ($m) => $this->comConta($m, $hoje));
        $nomes = $this->nomes($biz, $metas);

        return $todas->filter(fn ($m) => $this->podeVer($user, $m))->map(function ($m) use ($todas, $nomes) {
            $filhas = $todas->where('pai_id', $m['id']);

            return $m + [
                'de' => $nomes[$m['escopo']][$m['escopo_id']] ?? self::ESCOPOS[$m['escopo']],
                'responsavel' => $nomes['pessoa'][$m['responsavel_id']] ?? null,
                'soma_abaixo' => $filhas->isEmpty() ? null : ['quantas' => $filhas->count(), 'alvo' => round((float) $filhas->sum('alvo'), 2), 'realizado' => round((float) $filhas->sum('realizado'), 2)],
            ];
        })->values()->all();
    }

    /** Quantas metas foram batidas em cada mês já terminado. */
    public function historico(User $user, int $meses = 12, ?CarbonImmutable $hoje = null): array
    {
        $agora = ($hoje ?? CarbonImmutable::now())->startOfMonth();

        return DB::table('gestao_metas')->where('business_id', $user->business_id)->where('mes', '<', $agora->toDateString())->where('mes', '>=', $agora->subMonths($meses)->toDateString())->get()
            ->map(fn ($m) => $this->comConta($m, $hoje))->filter(fn ($m) => $this->podeVer($user, $m))->groupBy('mes')
            ->map(fn ($ms, $mes) => ['mes' => $mes, 'metas' => $ms->count(), 'batidas' => $ms->where('batida', true)->count()])->sortKeysDesc()->values()->all();
    }

    public function salvar(User $user, array $d, ?int $id = null): int
    {
        $biz = (int) $user->business_id;
        $this->exigirPoder($user, $d['escopo'], $d['escopo_id'] ?? null);
        if ($id) {
            $atual = DB::table('gestao_metas')->where('business_id', $biz)->where('id', $id)->first() ?? throw new DomainException('Meta não encontrada.');
            $this->exigirPoder($user, $atual->escopo, $atual->escopo_id);
            if ($atual->realizado_final !== null) {
                throw new DomainException('O mês desta meta já terminou.');
            }
        }
        $existe = match ($d['escopo']) {
            'empresa' => true,
            'loja' => DB::table('business_locations')->where('business_id', $biz)->where('id', $d['escopo_id'] ?? 0)->exists(),
            'setor' => DB::table('categories')->where('business_id', $biz)->where('category_type', 'hrm_department')->where('id', $d['escopo_id'] ?? 0)->exists(),
            'pessoa' => DB::table('users')->where('business_id', $biz)->where('id', $d['escopo_id'] ?? 0)->exists(),
            default => false,
        };
        if (! $existe || (! empty($d['responsavel_id']) && ! DB::table('users')->where('business_id', $biz)->where('id', $d['responsavel_id'])->exists())) {
            throw new DomainException('Escolha a loja, o setor ou a pessoa da meta.');
        }
        $pai = ! empty($d['pai_id']) ? DB::table('gestao_metas')->where('business_id', $biz)->where('id', $d['pai_id'])->first() : null;
        if (! empty($d['pai_id'])) {
            $ordem = array_flip(array_keys(self::ESCOPOS));
            if (! $pai || $pai->mes !== $d['mes'] || $pai->indicador !== $d['indicador'] || $ordem[$pai->escopo] >= $ordem[$d['escopo']]) {
                throw new DomainException('A meta de cima precisa ser do mesmo mês, do mesmo tipo e de um nível acima.');
            }
        }
        $linha = [
            'pai_id' => $pai?->id, 'titulo' => $d['titulo'], 'indicador' => $d['indicador'], 'escopo' => $d['escopo'], 'escopo_id' => $d['escopo'] === 'empresa' ? null : $d['escopo_id'],
            'mes' => $d['mes'], 'alvo' => $d['alvo'], 'prazo' => $d['prazo'] ?? null, 'responsavel_id' => $d['responsavel_id'] ?? null, 'updated_at' => now(),
        ];
        if ($id) {
            DB::table('gestao_metas')->where('id', $id)->update($linha);

            return $id;
        }

        return DB::table('gestao_metas')->insertGetId($linha + ['business_id' => $biz, 'criado_por' => $user->id, 'created_at' => now()]);
    }

    public function apagar(User $user, int $id): void
    {
        $m = DB::table('gestao_metas')->where('business_id', $user->business_id)->where('id', $id)->first() ?? throw new DomainException('Meta não encontrada.');
        $this->exigirPoder($user, $m->escopo, $m->escopo_id);
        if ($m->realizado_final !== null) {
            throw new DomainException('O mês desta meta já terminou e fica no histórico.');
        }
        DB::table('gestao_metas')->where('id', $id)->delete();
    }

    /** O responsável (ou quem manda na meta) informa em quanto está. Vale o último valor. */
    public function andar(User $user, int $id, float $valor, ?string $nota): void
    {
        $m = DB::table('gestao_metas')->where('business_id', $user->business_id)->where('id', $id)->first() ?? throw new DomainException('Meta não encontrada.');
        if ((int) $m->responsavel_id !== (int) $user->id) {
            $this->exigirPoder($user, $m->escopo, $m->escopo_id);
        }
        if ($m->indicador !== 'manual') {
            throw new DomainException('Esta meta é medida pelo sistema.');
        }
        DB::table('gestao_meta_andamentos')->insert(['business_id' => $user->business_id, 'meta_id' => $id, 'valor' => $valor, 'nota' => $nota, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Grava o realizado dos meses que terminaram. Roda no comando diário; idempotente. */
    public function fecharMeses(int $biz, ?CarbonImmutable $hoje = null): int
    {
        $agora = $hoje ?? CarbonImmutable::now();
        // Espera o dia 3: venda lançada com um ou dois dias de atraso ainda entra.
        $limite = $agora->subDays(2)->startOfMonth()->toDateString();
        $metas = DB::table('gestao_metas')->where('business_id', $biz)->where('mes', '<', $limite)->whereNull('realizado_final')->get();
        foreach ($metas as $m) {
            DB::table('gestao_metas')->where('id', $m->id)->update(['realizado_final' => $this->realizado($m)]);
        }

        return $metas->count();
    }

    // ---- conta ----------------------------------------------------------------------------------

    private function comConta(object $m, ?CarbonImmutable $hoje): array
    {
        $hoje = ($hoje ?? CarbonImmutable::now())->startOfDay();
        $de = CarbonImmutable::parse($m->mes);
        $dias = $de->daysInMonth;
        $passou = $hoje->lt($de) ? 0 : ($hoje->gt($de->endOfMonth()) ? $dias : $hoje->day);
        $alvo = (float) $m->alvo;
        $feito = $m->realizado_final !== null ? (float) $m->realizado_final : $this->realizado($m);
        $esperado = $alvo * $passou / $dias;
        // Meta manual não tem ritmo diário: a previsão seria chute.
        $previsao = $m->indicador === 'manual' ? null : ($passou > 0 ? round($feito / $passou * $dias, 2) : 0.0);

        return [
            'id' => (int) $m->id, 'pai_id' => $m->pai_id ? (int) $m->pai_id : null, 'titulo' => $m->titulo, 'indicador' => $m->indicador, 'escopo' => $m->escopo,
            'escopo_id' => $m->escopo_id ? (int) $m->escopo_id : null, 'mes' => substr($m->mes, 0, 7), 'alvo' => $alvo, 'prazo' => $m->prazo,
            'responsavel_id' => $m->responsavel_id ? (int) $m->responsavel_id : null,
            'realizado' => round($feito, 2), 'falta' => round(max(0, $alvo - $feito), 2), 'pct' => $alvo > 0 ? round($feito / $alvo * 100, 1) : 0.0,
            'batida' => $feito >= $alvo, 'previsao' => $previsao, 'no_ritmo' => $feito >= $alvo || $feito >= round($esperado, 2),
            'por_dia' => $passou < $dias && $feito < $alvo ? round(($alvo - $feito) / ($dias - $passou), 2) : 0.0,
            'encerrada' => $passou === $dias && $hoje->gt($de->endOfMonth()),
        ];
    }

    /** Realizado de uma meta para o arquivo de dados: mês fechado traz o número gravado. */
    public function realizadoDe(object $m): float
    {
        return $m->realizado_final !== null ? (float) $m->realizado_final : $this->realizado($m);
    }

    private function realizado(object $m): float
    {
        $biz = (int) $m->business_id;
        $de = CarbonImmutable::parse($m->mes);
        $periodo = [$de->toDateString() . ' 00:00:00', $de->endOfMonth()->toDateString() . ' 23:59:59'];
        $ids = match ($m->escopo) {
            'pessoa' => [(int) $m->escopo_id],
            'setor' => DB::table('users')->where('business_id', $biz)->where('essentials_department_id', $m->escopo_id)->pluck('id')->all(),
            default => null,
        };
        $filtra = fn ($q, ?string $loja, string $pessoa) => $q
            ->when($m->escopo === 'loja', fn ($w) => $loja ? $w->where($loja, $m->escopo_id) : $w->whereRaw('1 = 0'))
            ->when($ids !== null, fn ($w) => $w->whereIn(DB::raw($pessoa), $ids ?: [0]));

        return match ($m->indicador) {
            'venda' => (float) $filtra(DB::table('transactions as t')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')
                ->where('t.business_id', $biz)->where('t.type', 'sell')->where('t.status', 'final')->whereRaw(\App\Transaction::sqlSemBonificacao('t.sub_type'))->whereBetween('t.transaction_date', $periodo), 't.location_id', 'COALESCE(t.commission_agent, t.created_by)')
                ->sum(DB::raw('(l.quantity - l.quantity_returned) * l.unit_price - ' . AbatimentoNaComissao::porLinha('l', 't'))),
            'novos_clientes' => (float) $filtra(DB::table('contacts')->where('business_id', $biz)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->where('is_default', 0)->whereBetween('created_at', $periodo), null, 'created_by')->count(),
            'os_entregues' => $this->entregues($biz, $periodo, $filtra),
            'atendimentos' => $this->resolvidos($biz, $periodo, $filtra),
            default => (float) (DB::table('gestao_meta_andamentos')->where('business_id', $biz)->where('meta_id', $m->id)->orderByDesc('id')->value('valor') ?? 0),
        };
    }

    /**
     * Serviços entregues no período, da assistência e da oficina, pela data em que foram concluídos.
     * Na assistência ela é a da última troca de situação: anotar algo depois não muda o mês da entrega.
     */
    private function entregues(int $biz, array $periodo, \Closure $filtra): float
    {
        $quando = "COALESCE((SELECT MAX(a.created_at) FROM activity_log a WHERE a.subject_type = ? AND a.subject_id = j.id AND (a.description = 'status_changed' OR JSON_EXTRACT(a.properties, '$.attributes.status_id') IS NOT NULL)), j.updated_at)";
        $assistencia = $filtra(DB::table('repair_job_sheets as j')->join('repair_statuses as s', 's.id', '=', 'j.status_id')->where('j.business_id', $biz)->where('s.is_completed_status', 1)
            ->whereRaw("{$quando} BETWEEN ? AND ?", ['Modules\\Repair\\Entities\\JobSheet', ...$periodo]), 'j.location_id', 'COALESCE(j.service_staff, j.created_by)')->count();
        $oficina = ! Schema::hasTable('service_orders') ? 0 : $filtra(DB::table('service_orders as o')->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'o.transaction_id')->where('t.business_id', $biz))
            ->where('o.business_id', $biz)->whereNull('o.deleted_at')->whereIn('o.status', ['concluida', 'entregue'])->whereBetween(DB::raw('COALESCE(o.completed_at, o.delivered_at, o.updated_at)'), $periodo), 't.location_id', 'o.assigned_user_id')->count();

        return (float) ($assistencia + $oficina);
    }

    /** Atendimentos resolvidos, pela data da resolução. Conversa antiga, sem registro de atendimento, conta pela última mudança. */
    private function resolvidos(int $biz, array $periodo, \Closure $filtra): float
    {
        $temRegistro = Schema::hasTable('whatsapp_atendimentos');
        $registrados = $temRegistro ? $filtra(DB::table('whatsapp_atendimentos')->where('business_id', $biz)->whereBetween('resolvido_em', $periodo), null, 'COALESCE(resolvido_por, responsavel_id)')->count() : 0;
        $antigas = $filtra(DB::table('conversations as c')->where('c.business_id', $biz)->where('c.status', 'resolved')->whereBetween('c.updated_at', $periodo)
            ->when($temRegistro, fn ($q) => $q->whereNotExists(fn ($e) => $e->selectRaw('1')->from('whatsapp_atendimentos as a')->whereColumn('a.conversation_id', 'c.id'))), null, 'c.assigned_user_id')->count();

        return (float) ($registrados + $antigas);
    }

    /** Cada um vê a sua meta e a do setor; de outra pessoa, só quem comanda; empresa e loja mostram a venda total e pedem permissão. */
    private function podeVer(User $user, array $m): bool
    {
        if ($user->can('essentials.access_sales_target') || $m['responsavel_id'] === (int) $user->id) {
            return true;
        }

        return match ($m['escopo']) {
            'pessoa' => $m['escopo_id'] === (int) $user->id || $this->equipe->comanda($user, $m['escopo_id']),
            'setor' => $m['escopo_id'] === (int) $user->getAttribute('essentials_department_id') || in_array($m['escopo_id'], $this->equipe->setoresDe((int) $user->business_id, (int) $user->id), true),
            default => $user->can('sales_representative.view'),
        };
    }

    private function exigirPoder(User $user, string $escopo, mixed $id): void
    {
        $pode = $user->can('essentials.access_sales_target') || match ($escopo) {
            'pessoa' => $this->equipe->comanda($user, (int) $id),
            'setor' => in_array((int) $id, $this->equipe->setoresDe((int) $user->business_id, (int) $user->id), true),
            default => false,
        };
        if (! $pode) {
            throw new DomainException('Você não define esta meta.');
        }
    }

    private function nomes(int $biz, Collection $metas): array
    {
        return [
            'pessoa' => DB::table('users')->where('business_id', $biz)->whereIn('id', $metas->where('escopo', 'pessoa')->pluck('escopo_id')->merge($metas->pluck('responsavel_id'))->filter())->pluck('first_name', 'id')->all(),
            'setor' => DB::table('categories')->where('business_id', $biz)->whereIn('id', $metas->where('escopo', 'setor')->pluck('escopo_id'))->pluck('name', 'id')->all(),
            'loja' => DB::table('business_locations')->where('business_id', $biz)->whereIn('id', $metas->where('escopo', 'loja')->pluck('escopo_id'))->pluck('name', 'id')->all(),
        ];
    }
}
