<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\BoletoNoBanco;

/**
 * `paymentgateway:c6-conferir-boletos` — pergunta ao C6 por cada boleto ainda em aberto (UC-COB-35).
 *
 * Por que existe: o aviso do C6 pode não chegar, e o boleto pago seguiria em aberto, com a régua cobrando
 * quem já pagou. Mesmo papel do `inter-conferir-boletos`.
 *
 * Dá baixa só com valor e data DO BANCO. Pago sem valor informado não é baixado: sai no resumo e no log, para
 * alguém conferir no extrato. Não emite nem cancela no banco.
 *
 * Sem `--business`, as credenciais de produção de todas as empresas. No Kernel fica desligada
 * (`paymentgateway.c6_conferir_boletos`) até a decisão [W], porque dá baixa sozinha.
 *
 * Tier 0 (ADR 0093): CLI sem sessão; toda consulta filtra a empresa e a credencial explicitamente.
 */
class C6ConferirBoletosCommand extends Command
{
    /** Pausa entre consultas, para não esbarrar no limite de chamadas do banco. */
    private const PAUSA_MS = 600;

    protected $signature = 'paymentgateway:c6-conferir-boletos
                            {--business= : Só esta empresa, inclusive a credencial de sandbox}
                            {--days=120 : Janela de emissão (dias atrás)}
                            {--limit=200 : Máximo de boletos consultados por credencial}
                            {--dry-run : Consulta o banco e só lista o que mudaria}';

    protected $description = 'Confere no C6 os boletos em aberto e marca os pagos e os cancelados';

    public function handle(BoletoNoBanco $banco): int
    {
        $simular = (bool) $this->option('dry-run');
        $empresa = $this->option('business');

        // SUPERADMIN: CLI sem sessão; cada consulta abaixo filtra a empresa da credencial.
        $credenciais = PaymentGatewayCredential::query()->withoutGlobalScopes()
            ->where('gateway_key', 'c6')
            ->where('ativo', true)
            ->when($empresa !== null, fn ($q) => $q->where('business_id', (int) $empresa))
            ->when($empresa === null, fn ($q) => $q->where('ambiente', 'production'))
            ->orderBy('id')
            ->get();

        $total = ['consultados' => 0, 'paga' => 0, 'cancelada' => 0, 'sem_valor' => 0, 'erros' => 0];

        foreach ($credenciais as $cred) {
            // SUPERADMIN: idem; empresa e credencial explícitas.
            $boletos = Cobranca::query()->withoutGlobalScopes()
                ->where('business_id', $cred->business_id)
                ->where('payment_gateway_credential_id', $cred->id)
                ->where('tipo', 'boleto')
                ->whereIn('status', BoletoNoBanco::EM_ABERTO)
                ->whereNotNull('gateway_external_id')
                ->where('created_at', '>=', now()->subDays(max(1, (int) $this->option('days'))))
                ->orderBy('id')
                ->limit(max(1, (int) $this->option('limit')))
                ->get();

            foreach ($boletos as $boleto) {
                if ($total['consultados']++ > 0) {
                    Sleep::for(self::PAUSA_MS)->milliseconds();
                }
                $boleto->setRelation('credential', $cred);
                try {
                    $feito = $banco->conferir($boleto, $simular);
                } catch (\Throwable $e) {
                    $total['erros']++;
                    $this->warn(sprintf('  boleto #%d: %s', $boleto->id, substr($e->getMessage(), 0, 200)));
                    Log::warning('paymentgateway.c6.conferir_boletos.falha', [
                        'cobranca_id' => $boleto->id, 'business_id' => $cred->business_id, 'erro' => substr($e->getMessage(), 0, 200),
                    ]);

                    continue;
                }
                if (! isset($total[$feito])) {
                    continue; // em aberto no banco, ou já resolvido por outro caminho
                }
                $total[$feito]++;
                $this->line(sprintf('  boleto #%d empresa %d: %s%s', $boleto->id, $cred->business_id, $simular ? '[dry-run] ' : '', $feito));
                if ($feito === 'sem_valor') {
                    Log::warning('paymentgateway.c6.pago_sem_valor', ['cobranca_id' => $boleto->id, 'business_id' => $cred->business_id]);
                }
            }
        }

        $this->info(sprintf(
            '%d boleto(s) consultado(s), %d pago(s), %d cancelado(s), %d pago(s) sem valor informado, %d erro(s).',
            $total['consultados'], $total['paga'], $total['cancelada'], $total['sem_valor'], $total['erros'],
        ));

        return $total['erros'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
