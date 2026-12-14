<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Coletores;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal do objetivo Caixa: projeção do saldo dia a dia nos próximos N dias.
 *
 * Mesma regra do `Modules\Financeiro\Services\FluxoCaixaService` (a tela de fluxo de caixa):
 *  - saldo de hoje = soma de `fin_contas_bancarias.saldo_cached` (contas não apagadas, saldo não nulo);
 *  - entradas/saídas = `valor_aberto` dos títulos abertos/parciais por vencimento, de hoje a hoje + N.
 * Não chama o serviço porque ele usa o relógio (`today()`) e models com eager load; aqui o dia
 * vem do ciclo (determinístico, testável) e a consulta é query builder com `business_id`
 * explícito — o ciclo roda em CLI, onde o escopo global não filtra (ADR 0093/0141).
 *
 * Sem tabela/coluna de saldo bancário, ou sem nenhuma conta com saldo, a projeção usa só a
 * diferença a receber − a pagar e diz isso em `saldo_fonte`.
 */
final class FuroDeCaixaColetor
{
    /**
     * @return array{
     *   saldo_inicial: float, saldo_fonte: string, contas: list<int>,
     *   entradas: float, saidas: float, saldo_final: float,
     *   pior_dia: ?string, pior_saldo: float, primeiro_dia_negativo: ?string,
     *   maiores_pagar: array<int, float>, maiores_receber: array<int, float>
     * }|null  null = empresa sem `fin_titulos`
     */
    public function projetar(int $businessId, CarbonImmutable $hoje, int $dias = 30): ?array
    {
        if ($businessId <= 0 || ! Schema::hasTable('fin_titulos')) {
            return null;
        }
        $hoje = $hoje->startOfDay();
        $fim = $hoje->addDays($dias);

        [$saldo, $fonte, $contas] = $this->saldoBancario($businessId);

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $linhas = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->whereIn('tipo', ['receber', 'pagar'])
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')
            ->where('valor_aberto', '>', 0)
            ->whereDate('vencimento', '>=', $hoje->toDateString())
            ->whereDate('vencimento', '<=', $fim->toDateString())
            ->orderBy('vencimento')
            ->orderBy('id')
            ->get(['id', 'tipo', 'valor_aberto', 'vencimento']);

        $porDia = [];
        $entradas = 0.0;
        $saidas = 0.0;
        $receber = [];
        $pagar = [];
        foreach ($linhas as $l) {
            $dia = CarbonImmutable::parse((string) $l->vencimento)->toDateString();
            $valor = round((float) $l->valor_aberto, 2);
            if ($l->tipo === 'receber') {
                $entradas += $valor;
                $porDia[$dia] = ($porDia[$dia] ?? 0.0) + $valor;
                $receber[(int) $l->id] = $valor;
            } else {
                $saidas += $valor;
                $porDia[$dia] = ($porDia[$dia] ?? 0.0) - $valor;
                $pagar[(int) $l->id] = $valor;
            }
        }

        $acumulado = $saldo;
        $piorSaldo = $saldo;
        $piorDia = null;
        $primeiroNegativo = $saldo < 0 ? $hoje->toDateString() : null;
        for ($d = $hoje; $d->lte($fim); $d = $d->addDay()) {
            $iso = $d->toDateString();
            $acumulado = round($acumulado + ($porDia[$iso] ?? 0.0), 2);
            if ($piorDia === null || $acumulado < $piorSaldo) {
                $piorSaldo = $acumulado;
                $piorDia = $iso;
            }
            if ($primeiroNegativo === null && $acumulado < 0) {
                $primeiroNegativo = $iso;
            }
        }

        return [
            'saldo_inicial'         => round($saldo, 2),
            'saldo_fonte'           => $fonte,
            'contas'                => $contas,
            'entradas'              => round($entradas, 2),
            'saidas'                => round($saidas, 2),
            'saldo_final'           => round($acumulado, 2),
            'pior_dia'              => $piorDia,
            'pior_saldo'            => round($piorSaldo, 2),
            'primeiro_dia_negativo' => $primeiroNegativo,
            'maiores_pagar'         => self::maiores($pagar),
            'maiores_receber'       => self::maiores($receber),
        ];
    }

    /**
     * Títulos A PAGAR ainda em aberto da própria empresa, entre os ids pedidos, que vencem de `desde`
     * até `ate` (inclusive): o maior primeiro, desempate pelo id. Para a ação do furo de caixa reler,
     * na hora de preparar, os pagamentos que a projeção apontou (pago ou mudado de data = some).
     *
     * @param  list<int>  $ids
     * @return list<array{id: int, valor_aberto: float, vencimento: string, fornecedor_id: ?int}>
     */
    public function titulosAPagar(int $businessId, array $ids, CarbonImmutable $desde, CarbonImmutable $ate): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        if ($businessId <= 0 || $ids === [] || ! Schema::hasTable('fin_titulos')) {
            return [];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $linhas = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->where('tipo', 'pagar')
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')
            ->where('valor_aberto', '>', 0)
            ->whereDate('vencimento', '>=', $desde->toDateString())
            ->whereDate('vencimento', '<=', $ate->toDateString())
            ->get(['id', 'valor_aberto', 'vencimento', 'cliente_id']);

        $saida = [];
        foreach ($linhas as $l) {
            $saida[] = [
                'id'            => (int) $l->id,
                'valor_aberto'  => round((float) $l->valor_aberto, 2),
                'vencimento'    => CarbonImmutable::parse((string) $l->vencimento)->toDateString(),
                'fornecedor_id' => $l->cliente_id !== null ? (int) $l->cliente_id : null,
            ];
        }
        usort($saida, static fn (array $a, array $b): int => [$b['valor_aberto'], $a['id']] <=> [$a['valor_aberto'], $b['id']]);

        return $saida;
    }

    /** @return array{0: float, 1: string, 2: list<int>} */
    private function saldoBancario(int $businessId): array
    {
        if (! Schema::hasTable('fin_contas_bancarias') || ! Schema::hasColumn('fin_contas_bancarias', 'saldo_cached')) {
            return [0.0, 'sem_saldo_bancario', []];
        }

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo
        $q = DB::table('fin_contas_bancarias')
            ->where('business_id', $businessId)
            ->whereNotNull('saldo_cached');
        if (Schema::hasColumn('fin_contas_bancarias', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $contas = $q->orderBy('id')->get(['id', 'saldo_cached']);
        if ($contas->isEmpty()) {
            return [0.0, 'sem_saldo_bancario', []];
        }

        return [
            round((float) $contas->sum(fn ($c) => (float) $c->saldo_cached), 2),
            'contas_bancarias',
            $contas->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
        ];
    }

    /**
     * Os 5 maiores títulos, maior primeiro, desempate pelo id (prova da conta).
     *
     * @param  array<int, float>  $titulos
     * @return array<int, float>
     */
    private static function maiores(array $titulos): array
    {
        $lista = [];
        foreach ($titulos as $id => $v) {
            $lista[] = [$id, $v];
        }
        usort($lista, static fn (array $a, array $b): int => [$b[1], $a[0]] <=> [$a[1], $b[0]]);
        $saida = [];
        foreach (array_slice($lista, 0, 5) as [$id, $v]) {
            $saida[$id] = $v;
        }

        return $saida;
    }
}
