<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Models\Plan;

/**
 * Corrige planos VivaFibro gravados com ciclo fora do vocabulário do RecurringBilling (PR C1 · ADR 0476 D2).
 *
 * O planoDaFaixa gravava 'mensal'/'anual' em rb_plans.ciclo (enum monthly/quarterly/semiannual/yearly/
 * custom); o MySQL não estrito guardava vazio e o gerador de faturas avançava +1 mês — o anual seria
 * cobrado todo mês. O ciclo certo vem do sufixo do slug (vivafibro-<plano>-f<faixa>-<mensal|anual>).
 * Idempotente: só mexe no que está diferente; rodar de novo não muda nada. Também marca a nota como
 * de serviço (fiscal_type=nfse), para o NfeBrasil não emitir NF-e de produto em dobro.
 *
 * Lê e grava pelo Model do dono (`Modules\RecurringBilling\Models\Plan`, ADR 0485 D5), sem escopos:
 * a mesma consulta de antes (todas as empresas, inclusive os excluídos) e o mesmo UPDATE em massa,
 * sem evento de model. Só mudou a porta; o efeito no banco é idêntico.
 */
return new class extends Migration
{
    private const CICLO = ['mensal' => 'monthly', 'anual' => 'yearly'];

    public function up(): void
    {
        if (! Schema::hasTable('rb_plans')) {
            return;
        }
        $temFiscal = Schema::hasColumn('rb_plans', 'fiscal_type');
        // SUPERADMIN: correção de dado de todas as empresas; sem escopo de empresa nem de exclusão, como antes.
        foreach (Plan::withoutGlobalScopes()->where('slug', 'like', 'vivafibro-%')->toBase()->get() as $p) {
            $sufixo = substr((string) $p->slug, (int) strrpos((string) $p->slug, '-') + 1);
            $ciclo = self::CICLO[$sufixo] ?? null;
            if ($ciclo === null) {
                continue; // slug fora do padrão: não adivinha
            }
            $mudar = [];
            if ((string) $p->ciclo !== $ciclo) {
                $mudar['ciclo'] = $ciclo;
            }
            if ($temFiscal && (string) ($p->fiscal_type ?? '') !== 'nfse') {
                $mudar['fiscal_type'] = 'nfse';
            }
            if ($mudar !== []) {
                Plan::withoutGlobalScopes()->whereKey($p->id)->toBase()->update( // SUPERADMIN: idem.
                    $mudar + ['updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Correção de dado: não há volta (o valor antigo era inválido).
    }
};
