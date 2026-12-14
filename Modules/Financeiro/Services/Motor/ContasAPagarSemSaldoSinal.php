<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal `contas_a_pagar_sem_saldo`: conta a pagar que vence nos próximos dias sem saldo previsto
 * para cobrir (onda D do gerente, fonte `pagar_conta_vencendo` da Forja).
 *
 * Mesma regra da tela de fluxo de caixa (`FluxoCaixaService`):
 *  - saldo de hoje = soma de `fin_contas_bancarias.saldo_cached` (contas não apagadas, saldo não nulo);
 *  - a projeção anda dia a dia, de hoje até hoje + `dias`, com o `valor_aberto` dos títulos abertos
 *    ou parciais pela data de vencimento. No mesmo dia entram primeiro os recebimentos, depois os
 *    pagamentos, na ordem do id.
 * Um título a pagar é fato quando o saldo previsto antes dele não cobre o valor inteiro:
 * `descoberto` = a parte que falta. Sem conta com saldo cadastrado, não há como dizer que falta
 * dinheiro: nenhum fato (a projeção sem saldo fica com a revisão de furo de caixa).
 *
 * Só leitura, só a empresa pedida (`business_id` em toda consulta), tabela ausente = vazio.
 */
final class ContasAPagarSemSaldoSinal implements SinaisDoModulo
{
    public const SINAL = 'contas_a_pagar_sem_saldo';

    private const DIAS_PADRAO = 7;

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('fin_titulos')) {
            return [];
        }
        [$saldo, $contas] = $this->saldoBancario($businessId);
        if ($contas === []) {
            return [];
        }

        $dias = max(1, (int) ($parametros['dias'] ?? self::DIAS_PADRAO));
        $inicio = $hoje->startOfDay();
        $fim = $inicio->addDays($dias);

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $linhas = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->whereIn('tipo', ['receber', 'pagar'])
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')
            ->where('valor_aberto', '>', 0)
            ->whereDate('vencimento', '>=', $inicio->toDateString())
            ->whereDate('vencimento', '<=', $fim->toDateString())
            ->get(['id', 'numero', 'tipo', 'cliente_id', 'cliente_descricao', 'valor_aberto', 'vencimento']);

        // Ordem do dia: recebimentos antes dos pagamentos, depois o id (determinística).
        $ordenadas = $linhas->all();
        usort($ordenadas, static fn (object $a, object $b): int => [
            substr((string) $a->vencimento, 0, 10), $a->tipo === 'receber' ? 0 : 1, (int) $a->id,
        ] <=> [
            substr((string) $b->vencimento, 0, 10), $b->tipo === 'receber' ? 0 : 1, (int) $b->id,
        ]);

        $corrente = $saldo;
        $fatos = [];
        foreach ($ordenadas as $l) {
            $valor = round((float) $l->valor_aberto, 2);
            if ($l->tipo === 'receber') {
                $corrente = round($corrente + $valor, 2);

                continue;
            }
            $antes = $corrente;
            $coberto = max(0.0, min($valor, $antes));
            $descoberto = round($valor - $coberto, 2);
            $corrente = round($corrente - $valor, 2);
            if ($descoberto < 0.01) {
                continue;
            }
            $fatos[] = [
                'referencia' => 'titulo:'.(int) $l->id,
                'dados'      => [
                    'titulo_id'         => (int) $l->id,
                    'numero'            => (string) $l->numero,
                    'contato_id'        => $l->cliente_id !== null ? (int) $l->cliente_id : null,
                    'contato_descricao' => $l->cliente_descricao !== null ? (string) $l->cliente_descricao : null,
                    'valor_aberto'      => $valor,
                    'vencimento'        => substr((string) $l->vencimento, 0, 10),
                    'descoberto'        => $descoberto,
                    'saldo_antes'       => round($antes, 2),
                    'saldo_hoje'        => round($saldo, 2),
                    'contas'            => $contas,
                ],
            ];
        }

        usort($fatos, static fn (array $a, array $b): int => strnatcmp($a['referencia'], $b['referencia']));

        return $fatos;
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $id = self::idDe($referencia);
        if ($businessId <= 0 || $id <= 0 || ! Schema::hasTable('fin_titulos')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $t = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->where('tipo', 'pagar')
            ->first(['status', 'valor_aberto', 'vencimento', 'deleted_at']);
        if ($t === null) {
            return null;
        }

        return [
            'status'       => (string) $t->status,
            'valor_aberto' => round((float) $t->valor_aberto, 2),
            'vencimento'   => substr((string) $t->vencimento, 0, 10),
            'apagado'      => $t->deleted_at !== null,
        ];
    }

    /** @return array{0: float, 1: list<int>} saldo somado e as contas que entraram */
    private function saldoBancario(int $businessId): array
    {
        if (! Schema::hasTable('fin_contas_bancarias') || ! Schema::hasColumn('fin_contas_bancarias', 'saldo_cached')) {
            return [0.0, []];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('fin_contas_bancarias')->where('business_id', $businessId)->whereNotNull('saldo_cached');
        if (Schema::hasColumn('fin_contas_bancarias', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $contas = $q->orderBy('id')->get(['id', 'saldo_cached']);

        return [
            round((float) $contas->sum(static fn (object $c): float => (float) $c->saldo_cached), 2),
            array_values(array_map(static fn (object $c): int => (int) $c->id, $contas->all())),
        ];
    }

    private static function idDe(string $referencia): int
    {
        return str_starts_with($referencia, 'titulo:') ? (int) substr($referencia, 7) : 0;
    }
}
