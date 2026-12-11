<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Listeners;

use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Modules\NfeBrasil\Events\NFeAutorizada;
use Modules\NfeBrasil\Mail\DanfeNotaFiscalMail;
use Modules\NfeBrasil\Services\DanfeService;
use Modules\RecurringBilling\Models\Invoice;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use Modules\PaymentGateway\Services\BoletosDaVendaParaAnexo;
use Throwable;

/**
 * US-NFE-044 fase 2 · Envia DANFE PDF + XML autorizado por e-mail ao
 * destinatário quando NFe é autorizada.
 *
 * Resolve destinatário (email) via Invoice→Contact:
 *   - Vai em rb_invoices buscar pelo `transaction_id` da emissão
 *   - Carrega `contact()->email`
 *   - Sem email → log warning + skip (não retenta)
 *
 * DANFE bytes via `DanfeService::lerOuGerar()` (lazy: gera se ainda não foi).
 *
 * Flag: `nfebrasil.email_danfe_on_autorizada` (default `true` quando há flow
 * automático de cobrança recorrente; pode desligar pra emissão manual via UI).
 *
 * Fila: 'nfe' (mesma do listener Invoice→NFe — operação de email é leve mas
 * benefits from queue async porque envolve Mail driver remoto).
 *
 * Falha de email NÃO afeta NFe autorizada (já está fiscalmente correta).
 * Throwable é re-throwado pra retry da queue (3 tries, backoff 60s).
 *
 * Pra emissões NÃO vindas de Invoice (ex: emissão manual via UI futura),
 * Listener faz no-op silencioso (sem transaction_id em rb_invoices).
 *
 * US-FIN-091 (2026-12-11): `transaction_id` é rb_invoices.id na fatura recorrente e transactions.id na
 * venda — a `metadata.origem` gravada na emissão diz qual. Nota de VENDA: o cliente vem da venda e o
 * e-mail leva, anexados, os boletos em aberto dela (decisão [W]: "sempre que envia a nota e for boleto
 * vai junto"; anexo, nada que expire). Emissão sem a marca (anterior) segue o caminho da fatura.
 * O e-mail da nota vai sempre, mesmo para quem recusou avisos (D5 — entrega do XML é obrigação legal).
 */
class EnviarDanfePorEmail implements ShouldQueue
{
    public string $queue = 'nfe';
    public int $tries = 3;
    public int $backoff = 60;

    public function __construct(
        private readonly ?DanfeService $danfe = null,
        private readonly ?BoletosDaVendaParaAnexo $boletos = null,
    ) {}

    public function handle(NFeAutorizada $event): void
    {
        // Escolha da empresa em /fiscal/config; sem escolha, a chave do servidor.
        if (! NfeBusinessConfig::envioDanfeAtivo((int) $event->emissao->business_id, '55')) {
            Log::info('EnviarDanfePorEmail: flag desabilitada — no-op', [
                'emissao_id' => $event->emissao->id,
            ]);
            return;
        }

        $emissao = $event->emissao;

        if (! $emissao->isAutorizada() || ! $emissao->chave_44) {
            Log::warning('EnviarDanfePorEmail: emissão não está autorizada — skip', [
                'emissao_id' => $emissao->id,
                'status'     => $emissao->status,
            ]);
            return;
        }

        // Resolve destinatário via Invoice→Contact
        $email = $this->resolverEmail($emissao);
        if (! $email) {
            Log::info('EnviarDanfePorEmail: sem email do destinatário — skip', [
                'emissao_id'     => $emissao->id,
                'transaction_id' => $emissao->transaction_id,
            ]);
            return;
        }

        // PDF + XML
        $danfeService = $this->danfe ?? app(DanfeService::class);

        try {
            $pdfBytes = $danfeService->lerOuGerar($emissao);
        } catch (Throwable $e) {
            Log::error('EnviarDanfePorEmail: falha ao obter DANFE PDF', [
                'emissao_id' => $emissao->id,
                'error'      => $e->getMessage(),
            ]);
            throw $e; // queue retenta
        }

        if ($pdfBytes === null) {
            Log::warning('EnviarDanfePorEmail: DANFE não disponível — skip envio', [
                'emissao_id' => $emissao->id,
            ]);
            return;
        }

        $xmlString = ArquivoFiscal::ler($emissao->xml_path) ?? '';

        $boletos = $this->daVenda($emissao)
            ? ($this->boletos ?? app(BoletosDaVendaParaAnexo::class))
                ->daVenda((int) $emissao->business_id, (int) $emissao->transaction_id)
            : [];

        try {
            Mail::to($email)->send(new DanfeNotaFiscalMail(
                emissao:        $emissao,
                danfePdfBytes:  $pdfBytes,
                xmlString:      $xmlString,
                boletos:        $boletos,
            ));
        } catch (Throwable $e) {
            Log::error('EnviarDanfePorEmail: falha no envio', [
                'emissao_id' => $emissao->id,
                'email'      => $email,
                'error'      => $e->getMessage(),
            ]);
            throw $e;
        }

        Log::info('EnviarDanfePorEmail: DANFE enviado', [
            'emissao_id'        => $emissao->id,
            'chave_44'          => $emissao->chave_44,
            'email'             => $email,
            'boletos'           => count($boletos),
            'boletos_sem_pdf'   => count(array_filter($boletos, fn ($b) => $b['pdf'] === null)),
        ]);
    }

    /**
     * Resolve email do destinatário via Invoice→Contact (caso recorrência).
     * Retorna null se não há `transaction_id` ou Invoice/Contact sem email.
     */
    private function resolverEmail(\Modules\NfeBrasil\Models\NfeEmissao $emissao): ?string
    {
        if (! $emissao->transaction_id) {
            return null;
        }

        if ($this->daVenda($emissao)) {
            $email = \DB::table('transactions as t')
                ->join('contacts as c', function ($j) {
                    $j->on('c.id', '=', 't.contact_id')->on('c.business_id', '=', 't.business_id');
                })
                ->where('t.business_id', $emissao->business_id)
                ->where('t.id', $emissao->transaction_id)
                ->value('c.email');

            return $email && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
        }

        $invoice = Invoice::with('contact')
            ->where('business_id', $emissao->business_id)
            ->where('id', $emissao->transaction_id)
            ->first();

        $email = $invoice?->contact?->email;
        return $email && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** A emissão é de uma venda (transactions), não de uma fatura recorrente (rb_invoices). */
    private function daVenda(\Modules\NfeBrasil\Models\NfeEmissao $emissao): bool
    {
        return ($emissao->metadata['origem'] ?? null) === 'venda';
    }

    public function failed(NFeAutorizada $event, Throwable $e): void
    {
        Log::error('EnviarDanfePorEmail: failed após retries', [
            'emissao_id' => $event->emissao->id,
            'chave_44'   => $event->emissao->chave_44,
            'error'      => $e->getMessage(),
        ]);
    }
}
