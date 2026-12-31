<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Entrada;

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeDfeItem;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use Modules\NfeBrasil\Support\CnpjDoEmitente;
use Modules\NfeBrasil\Support\LojaEmissora;

/**
 * Upload do XML de uma NF-e de compra (ADR `proposals/2026-10-06-entrada-xml-compra.md` D2, fase 2).
 *
 * Grava em `nfe_dfe_recebidos` com `origem=upload`, pelo mesmo leitor da DF-e por NSU. Só aceita
 * quando o destinatário do XML é a própria empresa (Tier 0, ADR 0093) e a chave ainda não existe
 * para ela. Não cria compra: isso é do Compras (US-COM-003).
 *
 * Desligada por padrão: liga pela flag da instalação (`nfebrasil.entrada_xml_enabled`) ou, empresa por empresa,
 * pela regra `compra_pela_nota` (US-COM-003) ou pela chave da loja `entrada_xml`.
 */
final class ImportarXmlEntradaService
{
    public function ligada(int $businessId): bool
    {
        return (bool) config('nfebrasil.entrada_xml_enabled')
            || app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada($businessId, 'compra_pela_nota')
            || app(RegrasDaLoja::class)->ligada($businessId, 'entrada_xml');
    }

    /** @throws EntradaXmlRecusadaException com a razão em linguagem de gente */
    public function importar(int $businessId, string $xml): NfeDfeRecebido
    {
        if (! $this->ligada($businessId)) {
            throw new EntradaXmlRecusadaException('A entrada por XML está desligada para esta instalação.');
        }

        try {
            $nota = LeitorNfeEntrada::ler($xml);
        } catch (\InvalidArgumentException $e) {
            throw new EntradaXmlRecusadaException($e->getMessage());
        }

        $cnpjEmpresa = CnpjDoEmitente::resolver($businessId);
        if ($cnpjEmpresa === null) {
            throw new EntradaXmlRecusadaException('A empresa não tem CNPJ cadastrado — preencha em Fiscal › Configuração.');
        }
        if (! LojaEmissora::ehNosso($businessId, $nota['cnpj_destinatario'])) {
            throw new EntradaXmlRecusadaException('Esta nota foi emitida para outro CNPJ, não para esta empresa.');
        }
        if (strlen($nota['chave_44']) !== 44) {
            throw new EntradaXmlRecusadaException('A chave de acesso da nota não tem 44 dígitos.');
        }

        return DB::transaction(function () use ($businessId, $nota, $xml) {
            // A busca na SEFAZ grava primeiro o resumo, sem itens: o XML enviado completa essa nota (UC-FDFE-22).
            $resumo = NfeDfeRecebido::where('business_id', $businessId)->where('chave_44', $nota['chave_44'])->lockForUpdate()->first();
            if ($resumo !== null && NfeDfeItem::where('business_id', $businessId)->where('dfe_recebido_id', $resumo->id)->exists()) {
                throw new EntradaXmlRecusadaException('Esta nota já foi importada.');
            }
            if ($resumo?->canceladaPeloFornecedor()) {
                throw new EntradaXmlRecusadaException(NfeDfeRecebido::AVISO_CANCELADA);
            }
            // O resumo veio da SEFAZ: arquivo com a mesma chave e outro valor não é a nota autorizada.
            if ($resumo !== null && (float) $resumo->valor_total > 0 && abs((float) $resumo->valor_total - (float) $nota['valor_total']) > 0.01) {
                $valor = fn ($v): string => number_format((float) $v, 2, ',', '.');
                throw new EntradaXmlRecusadaException("O valor deste arquivo ({$valor($nota['valor_total'])}) não é o que a SEFAZ registrou para a nota ({$valor($resumo->valor_total)}). Peça ao fornecedor o XML autorizado.");
            }
            $path = sprintf('nfe-brasil/%d/dfes-recebidos/%s.xml', $businessId, $nota['chave_44']);
            Storage::disk(config('nfebrasil.dfes_recebidos_disk', ArquivoFiscal::DISCO))->put($path, $xml);

            if ($resumo !== null) {
                $resumo->update(['xml_path' => $path, 'num_protocolo' => $resumo->num_protocolo ?: ($nota['num_protocolo'] ?: null)]);
                NfeDfeItem::gravarDaNota($businessId, $resumo->id, $nota['itens']);

                return $resumo;
            }

            $recebido = NfeDfeRecebido::create([
                'business_id'         => $businessId,
                'chave_44'            => $nota['chave_44'],
                'nsu'                 => null,
                'origem'              => NfeDfeRecebido::ORIGEM_UPLOAD,
                'cnpj_emitente'       => $nota['cnpj_emitente'],
                // Só quando a nota veio para uma loja emissora, como na busca da SEFAZ; nulo = a empresa.
                'cnpj_destinatario'   => LojaEmissora::doCnpj($businessId, $nota['cnpj_destinatario']) === null ? null : preg_replace('/\D/', '', $nota['cnpj_destinatario']),
                'nome_emitente'       => $nota['nome_emitente'],
                'valor_total'         => $nota['valor_total'],
                'num_protocolo'       => $nota['num_protocolo'] ?: null,
                'data_emissao'        => $nota['data_emissao'] ?? now(),
                'xml_path'            => $path,
                'status_manifestacao' => NfeDfeRecebido::STATUS_PENDENTE,
            ]);
            NfeDfeItem::gravarDaNota($businessId, $recebido->id, $nota['itens']);

            return $recebido;
        });
    }
}
