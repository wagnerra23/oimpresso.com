<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\BloqueioPorAtraso;
use Modules\RecurringBilling\Services\ContratosParados;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * US-RB-078 — as regras da mensalidade decididas por [W] em 24/12/2026 valem para o que nascer depois delas. Este comando
 * conta, SÓ LENDO, o que já existia e mudaria se a regra fosse levada também a ele. Mostra números de registro, nunca nomes.
 *
 *   php artisan rb:regras-novas              (todas as empresas)
 *   php artisan rb:regras-novas --business=N
 */
final class RegrasNovasCommand extends Command
{
    protected $signature = 'rb:regras-novas {--business= : só uma empresa}';

    protected $description = 'Conta, só lendo, os contratos e licenças de antes que mudariam com as regras novas da mensalidade';

    public function handle(FuncoesDaMensalidade $funcoes, BloqueioPorAtraso $bloqueio): int
    {
        if (! FuncoesDaMensalidade::esquemaPronto()) {
            $this->error('Rode as migrations antes.');

            return self::FAILURE;
        }
        $so = (int) $this->option('business');
        $hoje = Carbon::today();
        $linhas = $this->licencas($so, $hoje);

        // SUPERADMIN: CLI sem sessão; cada empresa é lida só com o business_id dela.
        $empresas = $so > 0 ? [$so] : Subscription::withoutGlobalScopes()->whereNull('deleted_at')->distinct()->orderBy('business_id')->pluck('business_id')->all();
        foreach ($empresas as $biz) {
            array_push($linhas, ...$this->contratos((int) $biz, $hoje, $funcoes, $bloqueio));
        }
        $this->info('Nada foi gravado. Contrato e licença de antes seguem como estão.');
        $this->table(['Regra', 'Empresa', 'Quantos mudariam', 'Quais'], array_map(
            fn (array $l) => [$l[0], $l[1], count($l[2]), $l[2] === [] ? '' : implode(', ', array_slice($l[2], 0, 40)).(count($l[2]) > 40 ? ' e mais '.(count($l[2]) - 40) : '')],
            array_values(array_filter($linhas, fn (array $l) => $l[2] !== [] || $so > 0)),
        ));

        return self::SUCCESS;
    }

    /** @return list<array{string, string, list<int>}> */
    private function licencas(int $so, Carbon $hoje): array
    {
        if (! Schema::hasTable('subscriptions') || ! Schema::hasColumn('subscriptions', 'regras_novas')) {
            return [];
        }
        $antigas = fn () => DB::table('subscriptions')->whereNull('deleted_at')->whereNull('regras_novas')->when($so > 0, fn ($q) => $q->where('business_id', $so))->orderBy('id');
        $comLicenca = DB::table('subscriptions')->whereNull('deleted_at')->where('status', 'approved')->whereDate('start_date', '<=', $hoje)->whereDate('end_date', '>=', $hoje)->select('business_id');

        return [
            ['Teste grátis libera os módulos', 'todas', $antigas()->where('status', 'waiting')->whereNull('start_date')->whereDate('trial_end_date', '>=', $hoje)
                ->whereNotIn('business_id', $comLicenca)->pluck('business_id')->map(fn ($v) => (int) $v)->unique()->values()->all()],
            ['Pagar a mensalidade estende a licença', 'todas', $antigas()->where('status', 'approved')->whereDate('end_date', '>=', $hoje)
                ->where('paid_via', 'paymentgateway_pix_automatico')->pluck('business_id')->map(fn ($v) => (int) $v)->unique()->values()->all()],
        ];
    }

    /** @return list<array{string, string, list<int|string>}> */
    private function contratos(int $biz, Carbon $hoje, FuncoesDaMensalidade $funcoes, BloqueioPorAtraso $bloqueio): array
    {
        // SUPERADMIN: CLI sem sessão; a empresa pedida filtra a busca.
        $vivos = Subscription::withoutGlobalScopes()->where('business_id', $biz)->whereNull('deleted_at')
            ->whereIn('status', ['active', 'trialing', 'past_due', 'paused'])
            ->with(['plan' => fn ($q) => $q->withoutGlobalScopes()->where('business_id', $biz)])->orderBy('id')->get();
        $preco = $vivos->filter(function (Subscription $s) use ($funcoes): bool {
            if ($s->plan === null || $funcoes->cobraPeloContrato($s)) {
                return false;
            }
            [$valor, $ciclo] = InvoiceGeneratorService::efetivo($s);

            return abs($valor - (float) $s->plan->getAttribute('valor')) > 0.001 || $ciclo !== (string) $s->plan->getAttribute('ciclo');
        });
        $emDias = $vivos->filter(fn (Subscription $s) => CicloDaAssinatura::diasDoPlano($s) !== null && CicloDaAssinatura::dias($s) === null);
        $testes = $vivos->filter(fn (Subscription $s) => $s->status === 'trialing' && ($fim = $s->trial_ends_at ?? $s->next_due_date) !== null && $fim->lte($hoje));
        $pausas = $vivos->filter(fn (Subscription $s) => $s->status === 'paused' && $s->paused_until !== null && $s->paused_until->lte($hoje));
        $prazo = (int) $funcoes->parametro($biz, 'dias_para_bloquear');
        $ids = fn ($c) => $c->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
        $cancelados = DB::table('rb_invoices as i')->join('rb_subscriptions as s', 's.id', '=', 'i.subscription_id')->where('i.business_id', $biz)->where('s.business_id', $biz)
            ->where('s.status', 'canceled')->where('i.status', 'open')->whereDate('i.vencimento', '>=', $hoje)->whereNull('i.deleted_at')->orderBy('i.id')->pluck('i.id')->map(fn ($v) => (int) $v)->all();

        $parados = array_map(fn (array $l) => $l['id'].' ('.($l['atrasados'] === [] ? 'desde hoje' : count($l['atrasados']).' desde '.Carbon::parse($l['desde'])->format('d/m/Y')).')',
            app(ContratosParados::class)->lista($biz, $hoje));

        return [
            ['Trocaram o vencimento mais de uma vez antes da primeira fatura e ela ficou depois da data combinada', (string) $biz, $vivos->map(fn (Subscription $s) => $this->trocaDesfeita($s))->filter()->values()->all()],
            ['Contrato parado porque a fatura foi cancelada ou apagada: segue parado, e só volta pela tela Contratos', (string) $biz, $parados],
            ['Cada contrato com o próprio preço: a próxima fatura mudaria', (string) $biz, $ids($preco)],
            ['Plano "a cada tantos dias": hoje cobra por mês e passaria a cobrar em dias (ciclo_em_dias)', (string) $biz, $ids($emDias)],
            ['Teste grátis que já acabou: ligar teste_gratis passa a cobrar a partir do dia', (string) $biz, $ids($testes)],
            ['Pausa com data vencida: ligar volta_da_pausa volta a cobrar', (string) $biz, $ids($pausas)],
            ['Contrato sem índice de reajuste: falta escrever o do contrato', (string) $biz, $ids($vivos->whereNull('reajuste_indice'))],
            ["Bloqueio com {$prazo} dias, desligado: seriam bloqueados hoje", (string) $biz, array_values(array_map(fn (array $l) => $l['contato'],
                array_filter($bloqueio->lista($biz, $hoje), fn (array $l) => $l['situacao'] === 'vai_bloquear' && $l['dias'] > $prazo)))],
            ['Contrato já cancelado com fatura a vencer (número da fatura)', (string) $biz, $cancelados],
        ];
    }

    /** Até 28/12/2026, ir e voltar na troca do dia somava um mês sem cobrança. Devolve "número (de tal data para tal data)", ou null. */
    private function trocaDesfeita(Subscription $s): ?string
    {
        $meta = (array) $s->metadata;
        $dia = (int) ($meta['dia_do_vencimento'] ?? 0);
        if ($dia < 1 || empty($meta['primeira_combinada']) || $s->next_due_date === null) {
            return null;
        }
        // SUPERADMIN: CLI sem sessão; a empresa e o contrato filtram as três buscas.
        $do = fn (string $tabela) => DB::table($tabela)->where('business_id', $s->business_id)->where('subscription_id', $s->id);
        $trocas = $do('rb_subscription_events')->where('body', 'like', 'Vencimento passou para o dia %')->orderBy('id')->pluck('occurred_at');
        // Quem pagou pelos dias a mais não ganhou nada.
        if ($trocas->count() < 2 || $do('rb_lancamentos')->where('origem', 'like', 'acerto:%')->where('tipo', 'unico')->whereNull('encerrado_em')->exists()) {
            return null;
        }
        $primeira = Carbon::parse($meta['primeira_combinada'])->startOfDay();
        $piso = Carbon::parse($trocas->last())->startOfDay();
        $piso = $s->trial_ends_at !== null && $s->trial_ends_at->gt($piso) ? $s->trial_ends_at->copy()->startOfDay() : $piso;
        $certa = $primeira->copy()->day(min($dia, $primeira->daysInMonth));
        $certa = $certa->lt($piso) ? CicloDaAssinatura::avancar($certa, 1, $dia) : $certa;
        // O mês acertado sem fatura no contrato também conta como cobrado: a da matriz, ou o que o desconto cobriu.
        $daMatriz = $s->contrato_principal_id === null ? collect() : DB::table('rb_invoices')->where('business_id', $s->business_id)->where('subscription_id', $s->contrato_principal_id)
            ->orderBy('vencimento')->get(['vencimento', 'metadata'])->filter(fn ($f) => in_array((int) $s->id, array_column((array) (json_decode((string) $f->metadata, true)['linhas'] ?? []), 'contrato'), true))->pluck('vencimento');
        $cobertos = DB::table('rb_subscription_events')->where('business_id', $s->business_id)->whereIn('subscription_id', array_filter([$s->id, $s->contrato_principal_id]))
            ->where('body', 'like', 'Nada a cobrar em %')->pluck('body')->map(fn ($b) => preg_match('#(\d{2})/(\d{2})/(\d{4})#', (string) $b, $m) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null)->filter();
        $saiu = Carbon::parse($do('rb_invoices')->pluck('vencimento')->concat($daMatriz)->concat($cobertos)->map(fn ($d) => substr((string) $d, 0, 10))->min() ?? $s->next_due_date)->startOfDay();

        return $certa->gte($piso) && $saiu->gt($certa) ? $s->id.' ('.$certa->format('d/m/Y').' foi para '.$saiu->format('d/m/Y').')' : null;
    }
}
