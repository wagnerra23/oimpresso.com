<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Financeiro\Services\CobrancaAbertaDoTitulo;
use Modules\PaymentGateway\Models\Cobranca;
use Throwable;

/**
 * Os boletos EM ABERTO de uma venda, prontos para irem anexados no e-mail da nota
 * (US-FIN-091 CU-BJ-02/05/11/12 — decisão [W] 2026-12-11: "sempre que envia a nota e for boleto vai junto",
 * anexo, nada que expire).
 *
 * Quais cobranças: as da própria venda (`origem_type = 'sale'`) e as das parcelas da venda
 * (`origem_type = 'fin_titulo'` de um `fin_titulos` com `origem = 'venda'`) — a mesma ligação de
 * `Modules\Financeiro\Services\MeioDePagarDoTitulo`. Só `tipo = boleto` ainda pagável (`emitida`/`vencida`).
 *
 * O PDF: boleto CNAB é lido do arquivo salvo da empresa (`payload_gateway.boleto_pdf_path`, só dentro de
 * `cnab-boletos/biz-{empresa}/`); boleto de gateway é baixado da URL https do banco. Sem PDF (o banco não deu,
 * ou o download falhou), o boleto vem com `pdf = null` e a linha digitável — quem envia põe a linha no corpo.
 *
 * Tier 0 (ADR 0093): roda em fila (sem sessão); `business_id` explícito em toda consulta.
 */
class BoletosDaVendaParaAnexo
{
    private const PAGAVEL = ['emitida', 'vencida'];

    /**
     * @return list<array{cobranca_id:int, nome:string, pdf:?string, linha_digitavel:?string, vencimento:?string, valor_centavos:int}>
     */
    public function daVenda(int $businessId, int $transactionId): array
    {
        if ($businessId <= 0 || $transactionId <= 0 || ! Schema::hasTable('cobrancas')) {
            return [];
        }

        $titulos = Schema::hasTable('fin_titulos')
            ? DB::table('fin_titulos')->where('business_id', $businessId)
                ->where('origem', 'venda')->where('origem_id', $transactionId)->pluck('id')->all()
            : [];

        // SUPERADMIN: roda na fila do e-mail da nota (sem sessão); a empresa é o business_id explícito abaixo.
        $cobrancas = Cobranca::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('tipo', 'boleto')
            ->whereIn('status', self::PAGAVEL)
            ->where(function ($q) use ($transactionId, $titulos) {
                $q->where(fn ($q) => $q->where('origem_type', 'sale')->where('origem_id', $transactionId));
                if ($titulos !== []) {
                    $q->orWhere(fn ($q) => $q->where('origem_type', 'fin_titulo')->whereIn('origem_id', $titulos));
                }
            })
            ->orderBy('vencimento')->orderBy('id')
            ->get()
            // Boleto com o valor antigo não vai ao cliente (UC-FBT-20).
            ->filter(fn (Cobranca $c) => app(CobrancaAbertaDoTitulo::class)->cobraOValorDe($c, $businessId, (int) $c->getAttribute('origem_id')));

        return $this->paraAnexo($businessId, $cobrancas);
    }

    /**
     * Os boletos em aberto de uma fatura da Recorrência (`origem_type = 'invoice'`, `rb_invoices.id`) —
     * US-FIN-091 CU-BJ-04, o e-mail da NFS-e da fatura. Mesmas regras de `daVenda`.
     *
     * @return list<array{cobranca_id:int, nome:string, pdf:?string, linha_digitavel:?string, vencimento:?string, valor_centavos:int}>
     */
    public function daFatura(int $businessId, int $invoiceId): array
    {
        if ($businessId <= 0 || $invoiceId <= 0 || ! Schema::hasTable('cobrancas')) {
            return [];
        }

        // SUPERADMIN: roda na fila do e-mail da nota (sem sessão); a empresa é o business_id explícito abaixo.
        $cobrancas = Cobranca::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('tipo', 'boleto')
            ->whereIn('status', self::PAGAVEL)
            ->where('origem_type', 'invoice')->where('origem_id', $invoiceId)
            ->orderBy('vencimento')->orderBy('id')
            ->get();

        return $this->paraAnexo($businessId, $cobrancas);
    }

    /**
     * @param  iterable<Cobranca>  $cobrancas
     * @return list<array{cobranca_id:int, nome:string, pdf:?string, linha_digitavel:?string, vencimento:?string, valor_centavos:int}>
     */
    private function paraAnexo(int $businessId, iterable $cobrancas): array
    {
        $boletos = [];
        foreach ($cobrancas as $c) {
            // getAttribute: a coluna aceita nulo no banco, o cast do model não diz isso ao PHPStan.
            $vencimento = $c->getAttribute('vencimento');
            $ref = preg_replace('/[^0-9A-Za-z]/', '', (string) ($c->nosso_numero ?: $c->id));
            $boletos[] = [
                'cobranca_id'     => (int) $c->id,
                'nome'            => "boleto-{$ref}.pdf",
                'pdf'             => $this->pdf($businessId, $c),
                'linha_digitavel' => $this->texto($c->linha_digitavel),
                'vencimento'      => $vencimento ? \Illuminate\Support\Carbon::parse($vencimento)->format('d/m/Y') : null,
                'valor_centavos'  => (int) $c->valor_centavos,
            ];
        }

        return $boletos;
    }

    private function pdf(int $businessId, Cobranca $c): ?string
    {
        $path = trim((string) ($c->payload_gateway['boleto_pdf_path'] ?? ''));
        if ($path !== '') {
            if (! str_starts_with($path, "cnab-boletos/biz-{$businessId}/") || str_contains($path, '..')
                || ! Storage::disk('local')->exists($path)) {
                return null;
            }

            return Storage::disk('local')->get($path);
        }

        $url = trim((string) $c->boleto_pdf_url);
        if (! str_starts_with($url, 'https://')) {
            return null;
        }

        try {
            $resp = Http::timeout(15)->get($url);
            $corpo = $resp->successful() ? $resp->body() : '';

            return str_starts_with($corpo, '%PDF') ? $corpo : null;
        } catch (Throwable $e) {
            Log::warning('BoletosDaVendaParaAnexo: PDF do boleto não baixou — vai a linha digitável', [
                'business_id' => $businessId,
                'cobranca_id' => $c->id,
                'error'       => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function texto(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
