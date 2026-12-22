<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Services\BoletoDaFatura;

/**
 * `rb:emitir-boletos` — emite o boleto das mensalidades em aberto que ainda não têm cobrança, para o
 * lembrete da régua (09:00) sair com o meio de pagar. Roda às 05:00, depois do gerador das 03:00.
 *
 * Só nas empresas de `fiscal.boleto_fatura_recorrente_business_ids` (lista vazia = nenhuma) e com
 * `recurringbilling.boleto_da_fatura` ligado. As duas chaves são decisão [W]: o banco cobra tarifa por
 * boleto. Valor, vencimento e conta são os do botão "Gerar boleto" ({@see BoletoDaFatura}).
 *
 * Fatura que já teve QUALQUER cobrança fica de fora, mesmo cancelada ou com erro: quem cancelou não
 * recebe outra sozinho, e segunda via é ato de gente. Vencida também: o alvo é hoje até 10 dias.
 *
 * `--dry-run` lista o que seria emitido, sem chamar o banco, e vale com as chaves desligadas.
 */
class EmitirBoletosDaFaturaCommand extends Command
{
    /** O mesmo teto da antecedência da fatura. */
    private const JANELA_DIAS = 10;

    protected $signature = 'rb:emitir-boletos
        {--business= : só este business}
        {--dry-run : lista o que seria emitido, sem chamar o banco}';

    protected $description = 'Emite o boleto das mensalidades em aberto que ainda não têm cobrança (por empresa, desligado por padrão).';

    public function handle(BoletoDaFatura $boletos): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $ligadas = array_map('intval', (array) config('fiscal.boleto_fatura_recorrente_business_ids', []));
        $pedida = $this->option('business') !== null ? (int) $this->option('business') : null;

        if (! $dryRun && (! $boletos->habilitado() || $ligadas === [] || ($pedida !== null && ! in_array($pedida, $ligadas, true)))) {
            $this->info('Boleto automático da mensalidade desligado: nada emitido. Use --dry-run para ver o que seria.');

            return self::SUCCESS;
        }

        $falhas = 0;
        foreach ($pedida !== null ? [$pedida] : $ligadas as $biz) {
            $emitidos = 0;
            $recusas = [];
            $faturas = $this->faturas($biz);
            foreach ($dryRun ? [] : $faturas as $id) {
                $r = $boletos->emitir($biz, $id);
                if ($r['ok']) {
                    $emitidos += $r['emitido'] ? 1 : 0;
                } else {
                    $recusas[] = "fatura {$id}: {$r['mensagem']}";
                }
            }
            $this->line($dryRun
                ? sprintf('business %d: %d fatura(s) receberiam boleto', $biz, count($faturas))
                : sprintf('business %d: %d boleto(s) emitido(s), %d recusado(s)', $biz, $emitidos, count($recusas)));
            foreach ($recusas as $recusa) {
                $this->warn('  '.$recusa);
            }
            $falhas += count($recusas);
        }

        return $falhas > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<int> faturas de assinatura no boleto, em aberto, a vencer na janela e sem cobrança nenhuma */
    private function faturas(int $businessId): array
    {
        return DB::table('rb_invoices as i')
            ->join('rb_subscriptions as s', function ($j) use ($businessId) {
                $j->on('s.id', '=', 'i.subscription_id')->where('s.business_id', '=', $businessId);
            })
            ->where('i.business_id', $businessId)
            ->where('i.status', 'open')
            ->whereBetween('i.vencimento', [Carbon::today()->toDateString(), Carbon::today()->addDays(self::JANELA_DIAS)->toDateString()])
            ->where('s.status', 'active')
            ->whereNull('s.deleted_at')
            ->where('s.payment_method', 'boleto')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('cobrancas as c')
                ->whereColumn('c.origem_id', 'i.id')->where('c.origem_type', 'invoice')->where('c.business_id', $businessId))
            ->orderBy('i.id')
            ->pluck('i.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
