<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Jobs;

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Eduardokum\LaravelBoleto\Contracts\Cnab\Retorno\Detalhe as DetalheContract;
use Eduardokum\LaravelBoleto\Cnab\Retorno\Factory as RetornoFactory;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Events\CobrancaCancelada;
use Modules\PaymentGateway\Events\CobrancaCanceladaPaga;
use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Events\CobrancaVencida;
use Modules\PaymentGateway\Events\RetornoCnabAplicado;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\CnabRetornoUpload;
use Modules\PaymentGateway\Models\GatewayWebhookEvent;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\CnabRetornoLeitura;
use Modules\PaymentGateway\Services\Cnab\Inter\InterRetorno;
use Modules\PaymentGateway\Services\Cnab\RetornoDoDia;

/**
 * Processador de arquivo de RETORNO CNAB (240/400).
 *
 * Fluxo:
 *   1. Lê arquivo via Storage::disk('local')
 *   2. Auto-detecta layout 240 vs 400 + banco (Eduardokum Factory::make)
 *   3. Itera detalhes (->processar()->getDetalhes())
 *   4. Pra cada detalhe:
 *      - Match Cobranca via nossoNumero + business_id (Tier 0)
 *      - Idempotência: skip se a Cobranca já está paga (status ou paga_em),
 *        conferido de novo com lock na transação
 *      - OCORRENCIA_LIQUIDADA → dispatch CobrancaPaga
 *      - OCORRENCIA_BAIXADA → dispatch CobrancaCancelada (baixa sem pagamento)
 *      - Vencimento ultrapassado em registradas → dispatch CobrancaVencida
 *      - ENTRADA → volta para 'emitida', exceto cobrança já paga
 *      - ALTERACAO/OUTROS → sem mudança
 *      - Inter por arquivo: a primeira ENTRADA grava nosso número, linha digitável e PDF e só aí dispara
 *        CobrancaEmitida (antes não havia o que mandar ao cliente); ERRO vira cobrança com erro e motivo
 *   5. Atualiza CnabRetornoUpload com qtd_* + erros_json + processado_em
 *   6. Grava 1 GatewayWebhookEvent com source='cnab_retorno_upload' (audit)
 *   7. Arquivo lido até o fim → RetornoCnabAplicado (libera o lembrete que esperava o retorno do dia)
 *   8. OTel span paymentgateway.cnab.retorno.processed
 *
 * Multi-tenant Tier 0: SEMPRE filtra Cobranca por business_id (worker queue
 * sem session → withoutGlobalScopes + where explícito, padrão ADR 0093).
 *
 * Idempotência: se rerun mesmo arquivo, cobranças já liquidadas são
 * skipped (paga_em != null) — não duplica eventos.
 *
 * Refs: ADR 0170-bancos-nativos-top5-drivers-separados — Onda 4f.0
 */
class CnabRetornoProcessor implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $credentialId,
        public readonly string $arquivoRetornoPath,
        public readonly ?int $uploadId = null,
        public readonly string $disk = 'local',
    ) {
    }

    public function handle(): void
    {
        $contadores = [
            'paga'        => 0,
            'cancelada'   => 0,
            'vencida'     => 0,
            'registrada'  => 0,
            'ignorada'    => 0,
            'sem_match'   => 0,
        ];
        $erros = [];

        // SUPERADMIN: queue worker sem session(); resolve a credencial pelo credentialId recebido no constructor e deriva business_id dela pra filtrar tudo a seguir.
        $cred = PaymentGatewayCredential::query()
            ->withoutGlobalScopes()
            ->find($this->credentialId);

        if (! $cred) {
            $this->finalizeUpload($contadores, ['credential_not_found:' . $this->credentialId]);
            Log::warning('cnab.retorno.processor: credential not found', [
                'credential_id' => $this->credentialId,
            ]);

            return;
        }

        if (! Storage::disk($this->disk)->exists($this->arquivoRetornoPath)) {
            $this->finalizeUpload($contadores, ['arquivo_inexistente:' . $this->arquivoRetornoPath]);
            Log::warning('cnab.retorno.processor: arquivo inexistente', [
                'business_id' => $cred->business_id,
                'credential_id' => $cred->id,
                'path'        => $this->arquivoRetornoPath,
            ]);

            return;
        }

        $absolutePath = Storage::disk($this->disk)->path($this->arquivoRetornoPath);
        $payloadResumo = ['banco' => null, 'layout' => null, 'detalhes' => 0];
        $operacoes = $this->leitura()->interPorArquivo($cred)
            ? InterRetorno::operacoes((string) Storage::disk($this->disk)->get($this->arquivoRetornoPath)) : [];
        $lidoAteOFim = false;

        try {
            $retorno = RetornoFactory::make($absolutePath);
            $payloadResumo['banco'] = $retorno->getCodigoBanco();
            $payloadResumo['layout'] = $retorno->getTipo();
            $payloadResumo['detalhes'] = $retorno->count();

            foreach ($retorno->getDetalhes() as $detalhe) {
                /** @var DetalheContract $detalhe */
                try {
                    $aviso = $this->processarDetalhe($detalhe, $cred, $contadores, $operacoes);
                    if ($aviso !== null) {
                        $erros[] = $aviso;
                    }
                } catch (\Throwable $eDet) {
                    $erros[] = sprintf(
                        // O pagamento que não entrou segura o lembrete do dia até o arquivo ser lido de novo (RetornoDoDia).
                        (int) $detalhe->getOcorrenciaTipo() === DetalheContract::OCORRENCIA_LIQUIDADA
                            ? RetornoDoDia::PAGAMENTO_NAO_APLICADO.' %s: %s' : 'detalhe %s: %s',
                        (string) ($detalhe->getNossoNumero() ?? '?'),
                        substr($eDet->getMessage(), 0, 120)
                    );
                }
            }
            $lidoAteOFim = true;
        } catch (\Throwable $eParse) {
            $erros[] = 'parse_error: ' . substr($eParse->getMessage(), 0, 200);
            Log::error('cnab.retorno.processor: parse error', [
                'business_id'   => $cred->business_id,
                'credential_id' => $cred->id,
                'error'         => $eParse->getMessage(),
            ]);
        }

        // Audit log — 1 GatewayWebhookEvent per upload (source = cnab_retorno_upload).
        try {
            GatewayWebhookEvent::query()->create([
                'business_id'                   => $cred->business_id,
                'payment_gateway_credential_id' => $cred->id,
                'gateway_key'                   => $cred->gateway_key,
                'evento'                        => 'cnab_retorno_upload',
                'gateway_event_id'              => 'cnab:' . sha1($this->arquivoRetornoPath),
                'payload'                       => array_merge($payloadResumo, [
                    'contadores' => $contadores,
                    'erros'      => $erros,
                    'upload_id'  => $this->uploadId,
                ]),
                'signature_valid' => true,
                'processed_at'    => now(),
            ]);
        } catch (\Throwable $eEvt) {
            // Não derruba o job se audit log falhar (idempotência UNIQUE pode disparar em rerun).
            Log::warning('cnab.retorno.processor: audit log failed', [
                'business_id' => $cred->business_id,
                'error'       => $eEvt->getMessage(),
            ]);
        }

        $this->finalizeUpload($contadores, $erros);
        if ($lidoAteOFim) {
            RetornoCnabAplicado::dispatch((int) $cred->business_id, (int) $cred->id);
        }

        Log::info('cnab.retorno.processor: done', [
            'business_id'   => $cred->business_id,
            'credential_id' => $cred->id,
            'gateway_key'   => $cred->gateway_key,
            'banco_codigo'  => $payloadResumo['banco'],
            'layout'        => $payloadResumo['layout'],
            'paga'          => $contadores['paga'],
            'cancelada'     => $contadores['cancelada'],
            'vencida'       => $contadores['vencida'],
            'registrada'    => $contadores['registrada'],
            'sem_match'     => $contadores['sem_match'],
            'erros'         => count($erros),
        ]);
    }

    /**
     * @param  array<string, int>  $contadores
     * @param  array<string, string>  $operacoes  Inter por arquivo: nosso número => número da operação
     * @return string|null o que alguém precisa ver (vai para os erros do upload)
     */
    private function processarDetalhe(
        DetalheContract $detalhe,
        PaymentGatewayCredential $cred,
        array &$contadores,
        array $operacoes = [],
    ): ?string {
        $porArquivo = $this->leitura()->interPorArquivo($cred);
        if (trim((string) $detalhe->getNossoNumero()) === '' && ! $porArquivo) {
            $contadores['ignorada']++;

            return null;
        }

        $tipo = (int) $detalhe->getOcorrenciaTipo();

        $cobranca = $this->leitura()->cobrancaDaLinha($detalhe, $cred);

        if (! $cobranca) {
            $contadores['sem_match']++;

            return null;
        }

        if ($porArquivo) {
            if (in_array($tipo, [DetalheContract::OCORRENCIA_ENTRADA, DetalheContract::OCORRENCIA_ERRO], true)) {
                return $this->registrarOuRecusar($cobranca, $detalhe, $tipo, $cred, $contadores, $operacoes);
            }
            (new InterRetorno())->guardarNossoNumero($cobranca, $detalhe);
        }

        switch ($tipo) {
            case DetalheContract::OCORRENCIA_LIQUIDADA:
                $outro = $porArquivo ? $this->outroPagamento($cobranca, $detalhe) : null;
                $this->aplicarLiquidacao($cobranca, $detalhe, $cred);
                $contadores['paga']++;
                if ($outro !== null) {
                    return $outro;
                }
                break;

            case DetalheContract::OCORRENCIA_BAIXADA:
                // Baixa sem pagamento = cancelamento (CNAB padrão).
                $this->aplicarBaixaSemPagamento($cobranca, $cred);
                $contadores['cancelada']++;
                break;

            case DetalheContract::OCORRENCIA_ENTRADA:
                // Auditoria PG 2.2: o arquivo pode trazer a ENTRADA depois da
                // liquidação (retorno reprocessado, ou arquivos fora de ordem).
                // Cobrança paga não volta para 'emitida' nem vira "vencida". A cancelada
                // também não: a confirmação atrasada não a põe de novo na régua (US-FIN-103).
                if ($this->jaPaga($cobranca) || $cobranca->status === 'cancelada') {
                    $contadores['ignorada']++;
                    break;
                }
                $cobranca->update(['status' => 'emitida']);
                $contadores['registrada']++;
                $this->maybeDispatchVencida($cobranca, $contadores);
                break;

            case DetalheContract::OCORRENCIA_ALTERACAO:
            case DetalheContract::OCORRENCIA_PROTESTADA:
            case DetalheContract::OCORRENCIA_OUTROS:
            case DetalheContract::OCORRENCIA_ERRO:
            default:
                $contadores['ignorada']++;
                break;
        }

        return null;
    }

    /**
     * Inter por arquivo: a primeira entrada traz o que faltava para o cliente pagar; a recusa traz o motivo.
     *
     * @param  array<string, int>  $contadores
     * @param  array<string, string>  $operacoes
     */
    private function registrarOuRecusar(Cobranca $cobranca, DetalheContract $detalhe, int $tipo, PaymentGatewayCredential $cred, array &$contadores, array $operacoes): ?string
    {
        $acao = InterRetorno::acao($cobranca, $tipo);
        if ($acao === InterRetorno::RECUSAR) {
            return (new InterRetorno())->recusar($cobranca, $detalhe);
        }
        if ($acao !== InterRetorno::REGISTRAR) {
            $contadores['ignorada']++;

            return null;
        }

        (new InterRetorno())->registrar($cobranca, $detalhe, $cred, $operacoes);
        $contadores['registrada']++;
        $vencimento = (string) $cobranca->getRawOriginal('vencimento');
        CobrancaEmitida::dispatch(
            (int) $cobranca->getKey(),
            (int) $cobranca->getAttribute('business_id'),
            'boleto',
            (int) $cobranca->getAttribute('valor_centavos'),
            new \DateTimeImmutable(substr($vencimento, 0, 10)),
            new \DateTimeImmutable(),
            $cobranca->origem_type,
            $cobranca->origem_id !== null ? (int) $cobranca->origem_id : null,
        );
        $this->maybeDispatchVencida($cobranca, $contadores);

        return null;
    }

    /**
     * Idempotência (auditoria PG 2.2): a cobrança é relida com lockForUpdate
     * dentro da transação e só é marcada se ainda não estiver paga (status
     * 'paga' OU paga_em preenchido). Assim um reprocessamento do arquivo, ou
     * webhook/polling chegando junto, não marca de novo nem redispara.
     *
     * CobrancaPaga sai DENTRO da transação, como em ReconciliarCobrancaService: se
     * a baixa no Financeiro falhar, a marcação volta junto, o upload mostra o erro
     * e importar o arquivo de novo completa (US-FIN-103). Antes a cobrança ficava
     * paga com a conta aberta, e o arquivo repetido pulava.
     *
     * Trava de instantes no banco de dados (deadlock) tenta de novo sozinha, até três vezes.
     */
    private function aplicarLiquidacao(
        Cobranca $cobranca,
        DetalheContract $detalhe,
        PaymentGatewayCredential $cred,
    ): void {
        if ($this->jaPaga($cobranca)) {
            return;
        }

        $valorCentavos = $this->leitura()->valorRecebidoCentavos($detalhe);

        $dataCredito = $detalhe->getDataCredito('Y-m-d')
            ?? $detalhe->getDataOcorrencia('Y-m-d')
            ?? now()->toDateString();

        // US-FIN-103: quem pagou no prazo não perde o desconto porque o banco creditou no dia seguinte.
        $pagouEm = min($dataCredito, $detalhe->getDataOcorrencia('Y-m-d') ?? $dataCredito);

        try {
            $pagaEm = new \DateTimeImmutable($dataCredito);
        } catch (\Throwable) {
            $pagaEm = new \DateTimeImmutable();
        }

        $financeiro = app(PagamentoDaVendaPeloFinanceiro::class);
        $venda = $financeiro->vendaDaCobranca((int) $cred->business_id, $cobranca->getAttribute('origem_type'), $cobranca->getAttribute('origem_id'));

        DB::transaction(function () use ($cobranca, $cred, $valorCentavos, $pagaEm, $pagouEm, $financeiro, $venda): void {
            // SUPERADMIN: job worker sem session(); relê a cobrança travada filtrando pelo business_id da credencial do arquivo.
            $travada = Cobranca::query()
                ->withoutGlobalScopes()
                ->where('business_id', $cred->business_id)
                ->whereKey($cobranca->getKey())
                ->lockForUpdate()
                ->first();

            if ($travada === null || $this->jaPaga($travada)) {
                return;
            }

            // US-FIN-103: a venda trava antes de qualquer leitura comum. Quem está recebendo em dinheiro termina primeiro, e o
            // "quanto falta" já conta com ele; sem isso a venda de 100 ficava com 200.
            if ($venda !== null) {
                $financeiro->travar((int) $cred->business_id, $venda);
            }

            $estavaCancelada = $travada->getAttribute('status') === 'cancelada';

            $travada->update([
                'status'              => 'paga',
                'paga_em'             => $pagaEm,
                'valor_pago_centavos' => $valorCentavos,
                'forma_pagamento'     => 'boleto',
            ] + $this->descontoComODia($travada, $pagouEm));

            // Decisão [W] 2026-12-23: boleto cancelado que recebe pagamento vira pendência, não baixa.
            // Dentro da transação: sem a pendência gravada, a marcação volta e o arquivo acusa erro.
            if ($estavaCancelada) {
                event(new CobrancaCanceladaPaga(
                    cobrancaId: (int) $travada->getKey(),
                    businessId: (int) $cred->business_id,
                    valorPagoCentavos: $valorCentavos,
                    pagaEm: $pagaEm,
                ));

                return;
            }

            CobrancaPaga::dispatch(
                (int) $travada->id,
                (int) $travada->business_id,
                $valorCentavos,
                $pagaEm,
                'boleto',
                new \DateTimeImmutable(),
                $travada->payer_cpf_cnpj,
                $travada->origem_type,
                $travada->origem_id !== null ? (int) $travada->origem_id : null,
            );
        }, 3);
    }

    /**
     * O mesmo boleto pago outra vez: a cobrança já está paga e o arquivo traz outro dia de crédito ou outro valor. Só avisa,
     * porque o arquivo repetido, com o mesmo dia e valor, é igual ao primeiro pagamento (US-FIN-103).
     */
    private function outroPagamento(Cobranca $cobranca, DetalheContract $detalhe): ?string
    {
        $pagaEm = $cobranca->getAttribute('paga_em');
        if (! $this->jaPaga($cobranca) || $pagaEm === null) {
            return null;
        }
        $dia = $detalhe->getDataCredito('Y-m-d') ?? $detalhe->getDataOcorrencia('Y-m-d');
        $igual = ($dia === null || $dia === Carbon::parse($pagaEm)->toDateString())
            && $this->leitura()->valorRecebidoCentavos($detalhe) === (int) $cobranca->getAttribute('valor_pago_centavos');

        return $igual ? null : "cobrança {$cobranca->getKey()}: o banco informou outro pagamento de um boleto que já estava pago. Confira no extrato";
    }

    /** @return array<string, mixed> a cobrança com desconto por pagar no prazo guarda o dia em que o cliente pagou */
    private function descontoComODia(Cobranca $cobranca, string $pagouEm): array
    {
        $payload = $cobranca->payload_gateway;
        if (! is_array($payload) || ! is_array($payload['desconto_pontualidade'] ?? null)) {
            return [];
        }
        $payload['desconto_pontualidade']['pago_em'] = $pagouEm;

        return ['payload_gateway' => $payload];
    }

    private function jaPaga(Cobranca $cobranca): bool
    {
        return $this->leitura()->jaPaga($cobranca);
    }

    /** Regras compartilhadas com a prévia da tela. Sem estado: não vira propriedade para não ir à fila. */
    private function leitura(): CnabRetornoLeitura
    {
        return new CnabRetornoLeitura();
    }

    private function aplicarBaixaSemPagamento(Cobranca $cobranca, PaymentGatewayCredential $cred): void
    {
        if (in_array($cobranca->status, ['paga', 'cancelada'], true)) {
            return;
        }

        $cobranca->update(['status' => 'cancelada']);

        CobrancaCancelada::dispatch(
            (int) $cobranca->id,
            (int) $cobranca->business_id,
            'cnab_retorno_baixa',
            0, // canceladoPor: system (0 = job worker)
            new \DateTimeImmutable(),
            $cobranca->origem_type,
            $cobranca->origem_id !== null ? (int) $cobranca->origem_id : null,
        );
    }

    /**
     * Se entrada confirmada mas vencimento já passou, dispatch CobrancaVencida.
     *
     * @param  array<string, int>  $contadores
     */
    private function maybeDispatchVencida(Cobranca $cobranca, array &$contadores): void
    {
        if (! $cobranca->vencimento) {
            return;
        }

        $venc = $cobranca->vencimento instanceof Carbon
            ? $cobranca->vencimento
            : Carbon::parse((string) $cobranca->vencimento);

        if (! $venc->isPast()) {
            return;
        }

        $dias = (int) $venc->diffInDays(now());
        $contadores['vencida']++;

        CobrancaVencida::dispatch(
            (int) $cobranca->id,
            (int) $cobranca->business_id,
            $dias,
            new \DateTimeImmutable($venc->toDateString()),
            new \DateTimeImmutable(),
            $cobranca->origem_type,
            $cobranca->origem_id !== null ? (int) $cobranca->origem_id : null,
        );
    }

    private function finalizeUpload(array $contadores, array $erros): void
    {
        if ($this->uploadId === null) {
            return;
        }

        try {
            // SUPERADMIN: job worker sem session(); atualiza o registro de upload CNAB pelo uploadId recebido no constructor (mesmo tenant do arquivo).
            $upload = CnabRetornoUpload::query()->withoutGlobalScopes()->find($this->uploadId);
            if (! $upload) {
                return;
            }
            $upload->update([
                'processado_em'  => now(),
                'qtd_paga'       => $contadores['paga'] ?? 0,
                'qtd_cancelada'  => $contadores['cancelada'] ?? 0,
                'qtd_vencida'    => $contadores['vencida'] ?? 0,
                'qtd_registrada' => $contadores['registrada'] ?? 0,
                'erros_json'     => empty($erros) ? null : json_encode(array_slice($erros, 0, 100), JSON_UNESCAPED_UNICODE),
            ]);
        } catch (\Throwable $e) {
            Log::warning('cnab.retorno.processor: finalize upload failed', [
                'upload_id' => $this->uploadId,
                'error'     => $e->getMessage(),
            ]);
        }
    }
}
