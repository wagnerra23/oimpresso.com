<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\InterDriver;
use Modules\PaymentGateway\Services\ReconciliarCobrancaService;

/**
 * `paymentgateway:inter-conferir-boletos` — pergunta ao Inter por cada boleto ainda em aberto.
 *
 * Por que existe: a API Cobrança v3 é assíncrona (o POST devolve só `codigoSolicitacao`) e o aviso de
 * pagamento do Inter não chega aqui (US-PG-006). Sem esta conferência, o lembrete pode sair sem linha
 * digitável nem Pix, e o boleto pago segue em aberto, com a régua cobrando quem já pagou.
 *
 * Para cada boleto `emitida`/`vencida` da credencial Inter:
 *  1. completa linha digitável, código de barras, Pix e nosso número que faltam (nunca troca os que há);
 *  2. pago no banco → `ReconciliarCobrancaService::marcarPaga`, com valor e data DO BANCO (o mesmo
 *     caminho do webhook e do Pix; uma vez por cobrança);
 *  3. cancelado ou expirado no banco → `cancelada`, para a mensagem não levar um meio de pagar morto;
 *  4. aceito e depois não emitido pelo banco (FALHA_EMISSAO) → `erro`, para `rb:emitir-boletos` tentar outro.
 *
 * Sem `--business`, só as empresas com boleto automático da mensalidade
 * (`fiscal.boleto_fatura_recorrente_business_ids`, vazia por padrão). Com
 * `paymentgateway.inter_conferir_todas` (desligada por padrão, decisão [W]), toda empresa que tem
 * credencial Inter ativa e boleto em aberto. Não emite nem cancela no banco.
 *
 * Tier 0 (ADR 0093): CLI sem sessão; toda consulta filtra a empresa e a credencial explicitamente.
 */
class InterConferirBoletosCommand extends Command
{
    /** Pausa entre consultas, para não esbarrar no limite de chamadas do banco. */
    private const PAUSA_MS = 600;

    protected $signature = 'paymentgateway:inter-conferir-boletos
                            {--business= : Só esta empresa (default: as com boleto automático da mensalidade)}
                            {--days=120 : Janela de emissão (dias atrás)}
                            {--limit=500 : Máximo de boletos consultados por credencial}
                            {--dry-run : Consulta o banco e só lista o que mudaria}';

    protected $description = 'Confere no Inter os boletos em aberto: completa linha e Pix e marca os pagos';

    /** @return list<int> as empresas que a rotina confere; vazia = não roda */
    public static function empresas(): array
    {
        $lista = array_map('intval', (array) config('fiscal.boleto_fatura_recorrente_business_ids', []));
        if (! (bool) config('paymentgateway.inter_conferir_todas', false)) {
            return array_values(array_unique($lista));
        }

        // SUPERADMIN: CLI sem sessão; só a lista de empresas, e cada consulta abaixo filtra a sua.
        $comBoleto = PaymentGatewayCredential::query()->withoutGlobalScopes()
            ->where('gateway_key', 'inter')->where('ativo', true)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('cobrancas as c')
                ->whereColumn('c.payment_gateway_credential_id', 'payment_gateway_credentials.id')
                ->where('c.tipo', 'boleto')->whereIn('c.status', ['emitida', 'vencida']))
            ->distinct()->pluck('business_id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique([...$lista, ...$comBoleto]));
    }

    public function handle(InterDriver $driver, ReconciliarCobrancaService $reconciliador): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $empresas = $this->option('business') !== null
            ? [(int) $this->option('business')]
            : self::empresas();

        if ($empresas === []) {
            $this->info('Nenhuma empresa com boleto automático da mensalidade: nada a conferir.');

            return self::SUCCESS;
        }

        // SUPERADMIN: CLI sem sessão; só as credenciais das empresas pedidas acima.
        $credenciais = PaymentGatewayCredential::query()->withoutGlobalScopes()
            ->whereIn('business_id', $empresas)
            ->where('gateway_key', 'inter')
            ->where('ativo', true)
            ->orderBy('id')
            ->get();

        $total = ['consultados' => 0, 'completados' => 0, 'pagos' => 0, 'cancelados' => 0, 'recusados' => 0, 'erros' => 0];

        foreach ($credenciais as $cred) {
            // SUPERADMIN: idem; empresa e credencial explícitas.
            $boletos = Cobranca::query()->withoutGlobalScopes()
                ->where('business_id', $cred->business_id)
                ->where('payment_gateway_credential_id', $cred->id)
                ->where('tipo', 'boleto')
                ->whereIn('status', ['emitida', 'vencida'])
                ->whereNotNull('gateway_external_id')
                ->where('created_at', '>=', now()->subDays(max(1, (int) $this->option('days'))))
                ->orderBy('id')
                ->limit(max(1, (int) $this->option('limit')))
                ->get();

            foreach ($boletos as $boleto) {
                if ($total['consultados']++ > 0) {
                    Sleep::for(self::PAUSA_MS)->milliseconds();
                }
                try {
                    foreach ($this->conferir($driver, $reconciliador, $boleto, $cred, $dryRun) as $feito) {
                        $total[$feito]++;
                        $this->line(sprintf('  boleto #%d empresa %d: %s%s', $boleto->id, $cred->business_id, $dryRun ? '[dry-run] ' : '', $feito));
                    }
                } catch (\Throwable $e) {
                    $total['erros']++;
                    $this->warn(sprintf('  boleto #%d: %s', $boleto->id, substr($e->getMessage(), 0, 200)));
                    Log::warning('paymentgateway.inter.conferir_boletos.falha', [
                        'cobranca_id' => $boleto->id, 'business_id' => $cred->business_id, 'erro' => substr($e->getMessage(), 0, 200),
                    ]);
                }
            }
        }

        $this->info(sprintf(
            '%d boleto(s) consultado(s), %d completado(s), %d pago(s), %d cancelado(s), %d não emitido(s) pelo banco, %d erro(s).',
            $total['consultados'], $total['completados'], $total['pagos'], $total['cancelados'], $total['recusados'], $total['erros'],
        ));

        return $total['erros'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<'completados'|'pagos'|'cancelados'|'recusados'> o que mudou (ou mudaria, no dry-run) */
    private function conferir(
        InterDriver $driver,
        ReconciliarCobrancaService $reconciliador,
        Cobranca $boleto,
        PaymentGatewayCredential $cred,
        bool $dryRun,
    ): array {
        $noBanco = $driver->consultar($boleto, $cred);
        $feitos = [];

        $faltava = $this->oQueFaltava($boleto, InterDriver::dadosDoBoleto($noBanco->payloadGateway));
        if ($faltava !== []) {
            if (! $dryRun) {
                $boleto->update($faltava);
            }
            $feitos[] = 'completados';
        }

        if ($noBanco->status === 'paga') {
            $marcou = $dryRun || $reconciliador->marcarPaga(
                cobranca: $boleto,
                businessId: (int) $cred->business_id,
                valorPagoCentavos: $noBanco->valorPagoCentavos ?? (int) $boleto->getAttribute('valor_centavos'),
                pagaEm: $noBanco->pagaEm ?? new \DateTimeImmutable(),
                formaPagamento: 'boleto',
            );
            if ($marcou) {
                $feitos[] = 'pagos';
            }
        } elseif (in_array($noBanco->status, ['cancelada', 'erro'], true)) {
            // Condicional ao status lido: se o pagamento entrou por outro caminho no meio, não desfaz.
            // SUPERADMIN: CLI sem sessão; empresa explícita.
            $mudou = $dryRun || Cobranca::query()->withoutGlobalScopes()
                ->where('business_id', $cred->business_id)
                ->whereKey($boleto->getKey())
                ->whereIn('status', ['emitida', 'vencida'])
                ->update(['status' => $noBanco->status]) > 0;
            if ($mudou) {
                $feitos[] = $noBanco->status === 'erro' ? 'recusados' : 'cancelados';
            }
        }

        return $feitos;
    }

    /**
     * Campos vazios na cobrança que o banco já tem.
     *
     * @param  array{linha_digitavel: ?string, codigo_barras: ?string, nosso_numero: ?string, pix_emv: ?string}  $doBanco
     * @return array<string, string>
     */
    private function oQueFaltava(Cobranca $boleto, array $doBanco): array
    {
        $faltava = [];
        foreach ($doBanco as $campo => $valor) {
            if ($valor !== null && trim((string) $boleto->getAttribute($campo)) === '') {
                $faltava[$campo] = $valor;
            }
        }

        return $faltava;
    }
}
