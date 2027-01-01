<?php

declare(strict_types=1);

namespace Modules\NFSe\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\NFSe\Mail\NfseAutorizadaMail;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NFSe\Services\Danfse;
use Modules\PaymentGateway\Services\BoletosDaVendaParaAnexo;
use Modules\RecurringBilling\Models\Invoice;
use Throwable;

/**
 * US-FIN-091 CU-BJ-04 — NFS-e autorizada ⇒ o tomador recebe UM e-mail com o PDF da nota, o XML e,
 * se houver boleto em aberto, o PDF de cada boleto, tudo ANEXADO (decisões [W] 2026-12-11 D1/D2/D3).
 *
 * Disparado pelo `NfseEmissaoEnvioObserver` na transição para `emitida` — vale para qualquer origem
 * da nota (venda, fatura da Recorrência, emissão manual). Desligado por `nfse.email_ao_tomador`.
 *
 * De onde vem o tomador e os boletos (nessa ordem):
 *   1. `transaction_id` preenchido ⇒ nota de VENDA: contato da venda; boletos de `daVenda()`.
 *   2. Fatura da Recorrência ⇒ a fatura que guarda `metadata.nfse_idempotency` igual à
 *      `idempotency_key` da nota (gravado por quem despachou a emissão — Chip 1 / Associações):
 *      contato da fatura; boletos de `daFatura()`. A fatura recorrente emite a nota depois de paga,
 *      então em regra não há boleto em aberto e vão só PDF + XML.
 *   3. Nenhum vínculo ⇒ emissão manual: `tomador_email` digitado na emissão, sem boleto.
 * O e-mail do contato é o **e-mail de NF-e** (`contacts.email_nfe`, CU-BJ-01); vazio ⇒ `contacts.email`.
 *
 * D5: vai sempre, mesmo para quem recusou avisos (entrega do XML é obrigação legal) — não lê opt-out.
 * Nunca vai e-mail sem a nota: sem XML autorizado, não envia e registra.
 * Falha de envio não toca a nota (status fiscal já gravado): fica no `activity_log` da emissão
 * (`log_name = nfse.envio`) e no log; a fila retenta 3×.
 *
 * Tier 0 (ADR 0093): fila sem sessão ⇒ `business_id` no construtor e em toda consulta.
 */
class EnviarNfseAoTomadorJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $backoff = 60;

    public function __construct(
        public readonly int $businessId,
        public readonly int $emissaoId,
    ) {
        $this->onQueue('nfse');
    }

    public function handle(?BoletosDaVendaParaAnexo $boletos = null): void
    {
        if (! (bool) config('nfse.email_ao_tomador', false)) {
            return;
        }

        // SUPERADMIN: fila sem sessão; a empresa é o business_id explícito.
        $emissao = NfseEmissao::withoutGlobalScopes()
            ->where('business_id', $this->businessId)
            ->find($this->emissaoId);

        if (! $emissao || ! $emissao->isEmitida()) {
            return;
        }

        $xml = trim((string) $emissao->xml_retorno);
        if ($xml === '') {
            $this->registrar($emissao, 'nao_enviada', ['motivo' => 'nota sem XML autorizado']);

            return;
        }

        [$email, $origem, $origemId] = $this->destino($emissao);
        if ($email === null) {
            $this->registrar($emissao, 'nao_enviada', ['motivo' => 'tomador sem e-mail', 'origem' => $origem]);

            return;
        }

        $resolvedor = $boletos ?? app(BoletosDaVendaParaAnexo::class);
        $anexos = match ($origem) {
            'venda'  => $resolvedor->daVenda($this->businessId, (int) $origemId),
            'fatura' => $resolvedor->daFatura($this->businessId, (int) $origemId),
            default  => [],
        };

        $pdfNota = $this->pdfDaNota($emissao);

        try {
            Mail::to($email)->send(new NfseAutorizadaMail(
                emissao: $emissao,
                pdfNota: $pdfNota,
                xml: $xml,
                razaoEmissora: $this->razaoEmissora(),
                boletos: $anexos,
            ));
        } catch (Throwable $e) {
            $this->registrar($emissao, 'falhou', ['tentativa' => $this->attempts(), 'erro' => $e->getMessage()]);
            throw $e; // a fila retenta; a nota segue emitida
        }

        $this->registrar($emissao, 'enviada', [
            'origem'          => $origem,
            'pdf_nota'        => $pdfNota !== null,
            'boletos'         => count($anexos),
            'boletos_sem_pdf' => count(array_filter($anexos, fn ($b) => $b['pdf'] === null)),
        ]);
    }

    /**
     * @return array{0: ?string, 1: string, 2: ?int}  [e-mail, origem (venda|fatura|manual), id da origem]
     */
    private function destino(NfseEmissao $emissao): array
    {
        if ($emissao->transaction_id) {
            $contato = DB::table('transactions')
                ->where('business_id', $this->businessId)
                ->where('id', $emissao->transaction_id)
                ->value('contact_id');

            return [$this->emailDoContato((int) $contato), 'venda', (int) $emissao->transaction_id];
        }

        if ($emissao->idempotency_key && Schema::hasTable('rb_invoices') && Schema::hasColumn('rb_invoices', 'metadata')) {
            // Model do dono (RecurringBilling), só leitura. SUPERADMIN: fila sem sessão; empresa explícita.
            $fatura = Invoice::withoutGlobalScopes()
                ->where('business_id', $this->businessId)
                ->where('metadata->nfse_idempotency', $emissao->idempotency_key)
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->first(['id', 'contact_id']);
            if ($fatura) {
                return [$this->emailDoContato((int) $fatura->contact_id), 'fatura', (int) $fatura->id];
            }
        }

        return [$this->valido($emissao->tomador_email), 'manual', null];
    }

    private function emailDoContato(int $contactId): ?string
    {
        if ($contactId <= 0) {
            return null;
        }

        $colunas = Schema::hasColumn('contacts', 'email_nfe') ? ['email_nfe', 'email'] : ['email'];
        $c = DB::table('contacts')
            ->where('business_id', $this->businessId) // o contato da própria empresa (98 × 99)
            ->where('id', $contactId)
            ->first($colunas);

        if (! $c) {
            return null;
        }

        return $this->valido($c->email_nfe ?? null) ?? $this->valido($c->email ?? null);
    }

    private function valido(?string $email): ?string
    {
        $email = trim((string) $email);

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /** PDF que o provedor entregou (`pdf_url` https) ou o montado do XML (Sistema Nacional); sem nenhum ⇒ null e a nota vai pelo XML. */
    private function pdfDaNota(NfseEmissao $emissao): ?string
    {
        $url = trim((string) $emissao->pdf_url);
        if (! str_starts_with($url, 'https://')) {
            return $this->pdfDoXml($emissao);
        }

        try {
            $resp = Http::timeout(15)->get($url);
            $corpo = $resp->successful() ? $resp->body() : '';

            return str_starts_with($corpo, '%PDF') ? $corpo : null;
        } catch (Throwable $e) {
            Log::warning('EnviarNfseAoTomadorJob: PDF da NFS-e não baixou — vai o XML', [
                'business_id' => $this->businessId, 'emissao_id' => $emissao->id, 'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function pdfDoXml(NfseEmissao $emissao): ?string
    {
        try {
            return Danfse::disponivel($emissao) ? app(Danfse::class)->pdf($emissao) : null;
        } catch (Throwable $e) {
            Log::warning('EnviarNfseAoTomadorJob: PDF da NFS-e não foi montado — vai o XML', [
                'business_id' => $this->businessId, 'emissao_id' => $emissao->id, 'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function razaoEmissora(): ?string
    {
        $nome = DB::table('business')->where('id', $this->businessId)->value('name');

        return $nome ? (string) $nome : null;
    }

    /** @param array<string, mixed> $props */
    private function registrar(NfseEmissao $emissao, string $evento, array $props): void
    {
        Log::info("nfse.envio.{$evento}", ['business_id' => $this->businessId, 'emissao_id' => $emissao->id] + $props);

        try {
            activity('nfse.envio')
                ->performedOn($emissao)
                ->event($evento)
                ->withProperties(['business_id' => $this->businessId] + $props)
                ->tap(function ($activity) {
                    $activity->business_id = $this->businessId;
                })
                ->log(match ($evento) {
                    'enviada'     => 'NFS-e enviada ao tomador',
                    'falhou'      => 'Falha no envio da NFS-e ao tomador',
                    default       => 'NFS-e não enviada ao tomador',
                });
        } catch (Throwable $e) {
            Log::warning('nfse.envio.registro_falhou', ['emissao_id' => $emissao->id, 'error' => $e->getMessage()]);
        }
    }

    public function failed(Throwable $e): void
    {
        Log::error('EnviarNfseAoTomadorJob: falhou após as retentativas — a nota segue emitida', [
            'business_id' => $this->businessId, 'emissao_id' => $this->emissaoId, 'error' => $e->getMessage(),
        ]);
    }
}
