<?php

declare(strict_types=1);

namespace App\Services\Gestao;

use App\Contracts\Financeiro\LinhasDoResultado;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Provisão de férias e décimo terceiro como despesa no resultado do mês (caso M43): o doze avos de cada pessoa que
 * trabalhou no mês, pelo salário do cadastro. Só na empresa que ligou o Resumo para o contador e marcou a provisão na
 * configuração de custo; fora disso, vazio. Mês que ainda não começou não tem provisão.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class ProvisaoNoResultado implements LinhasDoResultado
{
    public const NOME = 'Provisão de férias e 13º';

    public function __construct(private readonly CustoDaPessoa $custo, private readonly FuncoesDaGestao $funcoes)
    {
    }

    public function doPeriodo(int $businessId, array $meses): array
    {
        if (! $this->funcoes->ligada($businessId, 'folha') || ! $this->custo->config($businessId)['provisao']) {
            return [];
        }
        $custos = $this->custo->porMes($businessId);
        $pessoas = DB::table('users as u')->leftJoin('ponto_colaborador_config as c', fn ($j) => $j->on('c.user_id', '=', 'u.id')->where('c.business_id', $businessId)->whereNull('c.deleted_at'))
            ->where('u.business_id', $businessId)->whereNull('u.deleted_at')->whereIn('u.id', array_keys($custos) ?: [0])
            // Quem saiu sem data de saída anotada não tem mês certo para contar.
            ->where(fn ($q) => $q->where('u.status', 'active')->orWhereNotNull('c.desligamento'))
            ->get(['u.id', 'u.created_at', 'c.admissao', 'c.desligamento'])->unique('id');
        $atual = CarbonImmutable::now()->format('Y-m');

        $linhas = [];
        foreach (array_unique($meses) as $mes) {
            $centavos = $mes > $atual ? 0 : (int) $pessoas
                ->filter(fn ($p) => substr((string) ($p->admissao ?? $p->created_at), 0, 7) <= $mes && ($p->desligamento === null || substr((string) $p->desligamento, 0, 7) >= $mes))
                ->sum(fn ($p) => (int) round(($custos[(int) $p->id]['decimo'] + $custos[(int) $p->id]['ferias']) * 100));
            if ($centavos > 0) {
                $linhas[] = ['mes' => $mes, 'nome' => self::NOME, 'linha' => 'despesas', 'centavos' => $centavos];
            }
        }

        return $linhas;
    }
}
