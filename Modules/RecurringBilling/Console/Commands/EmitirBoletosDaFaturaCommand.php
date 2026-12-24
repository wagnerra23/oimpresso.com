<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\RecurringBilling\Services\BoletoDaFatura;

/**
 * `rb:emitir-boletos` — emite o boleto das mensalidades em aberto que ainda não têm cobrança, para o
 * lembrete da régua (09:00) sair com o meio de pagar. Roda às 05:00, depois do gerador das 03:00.
 *
 * Só nas empresas de `fiscal.boleto_fatura_recorrente_business_ids` (lista vazia = nenhuma) e com
 * `recurringbilling.boleto_da_fatura` ligado. As duas chaves são decisão [W]: o banco cobra tarifa por
 * boleto. Valor, vencimento e conta são os do botão "Gerar boleto" ({@see BoletoDaFatura}).
 *
 * Fatura que já teve cobrança fica de fora, mesmo cancelada: quem cancelou não recebe outra sozinho, e
 * segunda via é ato de gente. O alvo é o que vence em até 10 dias, e a vencida há até 5 que nunca teve
 * boleto (sai com vencimento hoje): a assinatura religada depois do dia não fica sem cobrança calada.
 *
 * Muda em parte a regra anterior (2026-12-22), que deixava de fora também a cobrança com erro, e a
 * mensalidade recusada ficava sem boleto e sem aviso. Agora só o boleto que NÃO saiu volta à fila:
 *  - recusado pelo banco (`erro`): tenta de novo, até {@see BoletoDaFatura::MAX_RECUSAS} recusas;
 *  - sem resposta (`pending`): o {@see BoletoDaFatura} pergunta ao banco antes. Se saiu, adota; na
 *    dúvida, não emite.
 * O que não se resolve vira cartão no motor (sinal `mensalidade_sem_boleto`).
 *
 * `--dry-run` lista o que seria emitido, sem chamar o banco, e vale com as chaves desligadas.
 */
class EmitirBoletosDaFaturaCommand extends Command
{
    /** O mesmo teto da antecedência da fatura. */
    private const JANELA_DIAS = 10;

    /**
     * Quantos dias depois do vencimento a rotina ainda emite, com vencimento hoje. É para a fatura que
     * nasceu no dia, ou já vencida, e ficou sem boleto; mais velha que isso é decisão de gente.
     */
    private const VENCIDA_HA_DIAS = 5;

    protected $signature = 'rb:emitir-boletos
        {--business= : só este business}
        {--dry-run : lista o que seria emitido, sem chamar o banco}';

    protected $description = 'Emite o boleto das mensalidades em aberto que ainda não têm boleto (por empresa, desligado por padrão).';

    public function handle(BoletoDaFatura $boletos): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $ligadas = array_map('intval', (array) config('fiscal.boleto_fatura_recorrente_business_ids', []));
        $pedida = $this->option('business') !== null ? (int) $this->option('business') : null;

        if (! $dryRun && (! $boletos->habilitado() || $ligadas === [] || ($pedida !== null && ! in_array($pedida, $ligadas, true)))) {
            $this->info('Boleto automático da mensalidade desligado: nada emitido. Use --dry-run para ver o que seria.');
            if ((bool) config('recurringbilling.boleto_da_fatura', false) && ! $boletos->habilitado()) {
                $this->warn('Falta ligar RB_MARCAR_FATURA_PAGA_POR_COBRANCA: sem ela, quem paga o boleto continua sendo cobrado.');
            }

            return self::SUCCESS;
        }

        $falhas = 0;
        foreach ($pedida !== null ? [$pedida] : $ligadas as $biz) {
            $emitidos = 0;
            $confirmados = 0;
            $recusas = [];
            $faturas = $this->faturas($biz);
            foreach ($dryRun ? [] : $faturas as $id) {
                $r = $boletos->emitir($biz, $id, automatico: true);
                if ($r['ok']) {
                    $emitidos += $r['emitido'] ? 1 : 0;
                    $confirmados += $r['emitido'] ? 0 : 1;
                } else {
                    $recusas[$id] = "fatura {$id}: {$r['mensagem']}";
                }
            }
            $this->line($dryRun
                ? sprintf('business %d: %d fatura(s) receberiam boleto', $biz, count($faturas))
                : sprintf('business %d: %d boleto(s) emitido(s), %d que o banco já tinha, %d sem boleto', $biz, $emitidos, $confirmados, count($recusas)));
            foreach ($recusas as $recusa) {
                $this->warn('  '.$recusa);
            }
            if ($recusas !== []) {
                Log::warning('[rb:emitir-boletos] mensalidades sem boleto', ['business_id' => $biz, 'fatura_ids' => array_keys($recusas)]);
            }
            $falhas += count($recusas);
        }

        return $falhas > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<int> faturas de assinatura no boleto, em aberto, a vencer na janela, sem cobrança ou só com boleto que não saiu */
    private function faturas(int $businessId): array
    {
        return DB::table('rb_invoices as i')
            ->join('rb_subscriptions as s', function ($j) use ($businessId) {
                $j->on('s.id', '=', 'i.subscription_id')->where('s.business_id', '=', $businessId);
            })
            ->where('i.business_id', $businessId)
            ->whereIn('i.status', ['open', 'overdue'])
            ->whereBetween('i.vencimento', [Carbon::today()->subDays(self::VENCIDA_HA_DIAS)->toDateString(), Carbon::today()->addDays(self::JANELA_DIAS)->toDateString()])
            ->where('s.status', 'active')
            ->whereNull('s.deleted_at')
            ->where('s.payment_method', 'boleto')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('cobrancas as c')
                ->whereColumn('c.origem_id', 'i.id')->where('c.origem_type', 'invoice')->where('c.business_id', $businessId)
                ->where(fn ($w) => $w->where('c.tipo', '!=', 'boleto')->orWhereNotIn('c.status', ['erro', 'pending'])))
            ->where(fn ($q) => $q->selectRaw('count(*)')->from('cobrancas as r')
                ->whereColumn('r.origem_id', 'i.id')->where('r.origem_type', 'invoice')->where('r.business_id', $businessId)
                ->where('r.status', 'erro'), '<', BoletoDaFatura::MAX_RECUSAS)
            ->orderBy('i.id')
            ->pluck('i.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
