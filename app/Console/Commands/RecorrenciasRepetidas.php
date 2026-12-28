<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Vendas e despesas recorrentes que nasceram antes da hora (US-FIN-095). Só lê.
 *
 * Até 24/12/2026 a recorrência mensal ou anual podia nascer de novo toda noite. Aqui sai, por empresa, quantas nasceram a
 * mais e quantas seguem sem pagamento, sem nome e sem valor. O que fazer com elas é decisão do dono: nada é apagado.
 */
final class RecorrenciasRepetidas extends Command
{
    protected $signature = 'financeiro:recorrencias-repetidas {--business= : só esta empresa} {--json : saída em JSON}';

    protected $description = 'Conta, por empresa, as vendas e despesas recorrentes que nasceram antes da hora (só leitura)';

    /** Menos dias que o ciclo mais curto possível: fevereiro tem 28. */
    private const DIAS = ['months' => 28, 'years' => 365];

    public function handle(): int
    {
        // SUPERADMIN: rotina de plataforma sem sessão; a contagem sai separada por empresa.
        $maes = DB::table('transactions as m')->join('transactions as f', 'f.recur_parent_id', '=', 'm.id')
            ->whereColumn('f.business_id', 'm.business_id')
            ->whereIn('m.type', ['sell', 'expense'])->whereIn('m.recur_interval_type', array_keys(self::DIAS))
            ->when($this->option('business') !== null, fn ($q) => $q->where('m.business_id', (int) $this->option('business')))
            ->orderBy('m.business_id')->orderBy('m.id')->orderBy('f.transaction_date')->orderBy('f.id')
            ->get(['m.id', 'm.business_id', 'm.type', 'm.recur_interval', 'm.recur_interval_type', 'm.subscription_repeat_on',
                'm.transaction_date as nasceu', 'f.transaction_date', 'f.payment_status'])
            ->groupBy('id');

        $empresas = [];
        foreach ($maes as $filhas) {
            $mae = $filhas->first();
            $ciclo = max(1, (int) $mae->recur_interval) * self::DIAS[$mae->recur_interval_type];
            // Com "repetir no dia", a primeira pode vir logo depois da original; daí em diante vale o ciclo.
            $anterior = empty($mae->subscription_repeat_on) ? CarbonImmutable::parse($mae->nasceu)->startOfDay() : null;
            foreach ($filhas as $f) {
                $dia = CarbonImmutable::parse($f->transaction_date)->startOfDay();
                if ($anterior !== null && $anterior->diffInDays($dia) < $ciclo) {
                    $e = &$empresas[(int) $mae->business_id][$mae->type];
                    $e ??= ['a_mais' => 0, 'sem_pagamento' => 0, 'de' => $dia->toDateString(), 'ate' => $dia->toDateString()];
                    $e['a_mais']++;
                    $e['sem_pagamento'] += $f->payment_status === 'due' ? 1 : 0;
                    $e['de'] = min($e['de'], $dia->toDateString());
                    $e['ate'] = max($e['ate'], $dia->toDateString());
                    unset($e);

                    continue; // a repetida não vira referência: a próxima certa conta da última certa
                }
                $anterior = $dia;
            }
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($empresas, JSON_FORCE_OBJECT));

            return self::SUCCESS;
        }
        $linhas = [];
        foreach ($empresas as $id => $tipos) {
            foreach ($tipos as $tipo => $e) {
                $linhas[] = [$id, $tipo === 'sell' ? 'venda' : 'despesa', ...array_values($e)];
            }
        }
        $this->info(sprintf('%d empresa(s) com recorrência repetida, de %d recorrência(s) por mês ou ano conferida(s).', count($empresas), $maes->count()));
        if ($linhas !== []) {
            $this->table(['Empresa', 'Tipo', 'A mais', 'Sem pagamento', 'De', 'Até'], $linhas);
        }

        return self::SUCCESS;
    }
}
