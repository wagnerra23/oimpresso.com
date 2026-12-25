<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Modules\Financeiro\Models\Titulo;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * UC-FBT-16 — o boleto de cada título da Visão Unificada diz se tem PDF para baixar/reimprimir.
 *
 * O título guarda em `metadata.boleto.cobranca_id` a cobrança que o botão "Gerar boleto" emitiu.
 * Aqui se descobre, numa consulta só para a página inteira, quais dessas cobranças têm PDF (URL do
 * banco ou arquivo CNAB). O drawer então mostra "PDF / 2ª via", que abre a rota da Cobrança
 * (`GET /financeiro/cobranca/{id}/boleto`, UC-COB-12) — ela é a dona da segurança do download.
 *
 * Multi-tenant Tier 0 (ADR 0093): só cobranças da empresa da sessão. Um `cobranca_id` de outra
 * empresa no metadata não liga o botão. A URL e o caminho do arquivo não saem daqui — só o id.
 * Só leitura.
 */
class BoletoPdfDosTitulos
{
    /** `cobrancas.status` (vocabulário do PaymentGateway) do boleto que o banco não aceita mais. */
    private const CANCELADA = ['cancelada'];

    /**
     * @param  iterable<Titulo>  $titulos
     * @return array<int, true> ids de cobrança com PDF
     */
    public function comPdf(int $businessId, iterable $titulos): array
    {
        $ids = [];
        foreach ($titulos as $t) {
            $id = (int) (($t->metadata ?? [])['boleto']['cobranca_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if ($businessId <= 0 || $ids === []) {
            return [];
        }

        $comPdf = [];
        $cobrancas = Cobranca::query()
            ->where('business_id', $businessId)
            ->whereIn('id', array_values($ids))
            ->where('tipo', 'boleto')
            ->get(['id', 'boleto_pdf_url', 'payload_gateway']);

        foreach ($cobrancas as $c) {
            $temUrl = trim((string) $c->boleto_pdf_url) !== '';
            $temArquivo = trim((string) ($c->payload_gateway['boleto_pdf_path'] ?? '')) !== '';
            if ($temUrl || $temArquivo) {
                $comPdf[(int) $c->id] = true;
            }
        }

        return $comPdf;
    }

    /**
     * Títulos cujo boleto guardado não serve mais para o cliente: foi cancelado, ou cobra outro valor porque o título
     * mudou ou já foi recebido em parte. A tela volta a oferecer "Gerar boleto" no lugar de "Copiar".
     *
     * @param  iterable<Titulo>  $titulos
     * @return array<int, true> ids de título
     */
    public function foraDeUso(int $businessId, iterable $titulos): array
    {
        $doTitulo = [];
        foreach ($titulos as $t) {
            $id = (int) (($t->metadata ?? [])['boleto']['cobranca_id'] ?? 0);
            if ($id > 0 && in_array($t->status, ['aberto', 'parcial'], true)) {
                $doTitulo[(int) $t->id] = [$id, (int) round(((float) $t->valor_aberto) * 100)];
            }
        }
        if ($businessId <= 0 || $doTitulo === []) {
            return [];
        }
        $cobrancas = Cobranca::query()->where('business_id', $businessId)->whereIn('id', array_column($doTitulo, 0))
            ->get(['id', 'status', 'valor_centavos', 'acrescimo_centavos'])->keyBy('id');

        return array_map(fn () => true, array_filter($doTitulo, function (array $d) use ($cobrancas): bool {
            $c = $cobrancas->get($d[0]);

            return $c !== null && (in_array($c->getAttribute('status'), self::CANCELADA, true) || $c->principalCentavos() !== $d[1]);
        }));
    }

    /**
     * O `boleto` do título para o drawer, com `tem_pdf`. Null quando o título não tem boleto.
     *
     * @param  array<string, mixed>  $metadata
     * @param  array<int, true>  $comPdf
     * @return array<string, mixed>|null
     */
    public static function boletoDoTitulo(array $metadata, array $comPdf): ?array
    {
        $boleto = $metadata['boleto'] ?? null;
        if (! is_array($boleto)) {
            return null;
        }
        $cobrancaId = (int) ($boleto['cobranca_id'] ?? 0);
        $boleto['tem_pdf'] = $cobrancaId > 0 && isset($comPdf[$cobrancaId]);

        return $boleto;
    }
}
