<?php

declare(strict_types=1);

namespace Modules\NFSe\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Modules\NFSe\DTO\NfseEmissaoPayload;
use Modules\NFSe\Exceptions\NfseException;
use Modules\NFSe\Models\NfseEmissao;

/**
 * Troca uma NFS-e errada por outra, com o mesmo cliente e a mesma competência (grupo `subst` da DPS). A
 * Sefin cancela a antiga ao autorizar a nova; se recusar a nova, a antiga continua valendo. Função
 * `substituir_nfse`, desligada por empresa.
 */
final class SubstituicaoNfse
{
    /** TSCodJustSubst: "Outros", com o texto de quem troca. Os outros códigos são de regime e de tomador. */
    private const OUTROS = '99';

    public function __construct(private readonly NfseEmissaoService $notas) {}

    /** O pedido da nota nova, pronto para a fila. */
    public function preparar(NfseEmissao $antiga, string $descricao, float $valor, string $motivo): NfseEmissaoPayload
    {
        if (! $antiga->isEmitida() || (string) $antiga->provider_protocolo === '') {
            throw new NfseException('Só NFS-e emitida pode ser trocada por outra.', 'NAO_SUBSTITUIVEL');
        }
        // SUPERADMIN: empresa explícita, a da nota que veio pelo escopo.
        $emAndamento = NfseEmissao::withoutGlobalScopes()->where('business_id', $antiga->business_id)
            ->where('substitui_id', $antiga->id)->whereIn('status', ['processando', 'emitida'])->exists();
        if ($emAndamento) {
            throw new NfseException('A nota que substitui esta já foi enviada. Acompanhe na lista.', 'SUBSTITUICAO_EM_ANDAMENTO');
        }
        $this->cabeNaVenda($antiga, $valor);
        if ((float) ($antiga->declarado['material_iss'] ?? 0) >= $valor) {
            throw new NfseException('O material que sai da base do ISS nesta nota chega ao valor novo. Cancele e emita outra com o material certo.', 'MATERIAL_ACIMA_DO_VALOR');
        }

        $nota = $this->notas->montarPayload($this->daAntiga($antiga) + (array) $antiga->declarado + [
            'competencia' => $antiga->competencia->format('Y-m'),
            'tomador_nome' => $antiga->tomador_nome,
            'tomador_cnpj' => $antiga->tomador_cnpj,
            'tomador_cpf' => $antiga->tomador_cpf,
            'tomador_email' => $antiga->tomador_email,
            'descricao' => $descricao,
            'lc116_codigo' => $antiga->lc116_codigo,
            'ctrib_nac' => $antiga->getAttribute('ctrib_nac'),
            'valor_servicos' => $valor,
            'aliquota_iss' => (float) $antiga->aliquota_iss,
            'iss_retido' => (bool) $antiga->iss_retido,
            'retencao_federal_sujeito' => (bool) $antiga->getAttribute('retencao_federal_sujeito'),
            'transaction_id' => $antiga->transaction_id,
        ], (int) $antiga->business_id);

        return $nota->substituindo((int) $antiga->id, (string) $antiga->provider_protocolo, self::OUTROS, $motivo);
    }

    /** A soma das notas da venda, sem a que sai, não passa do total dela. */
    private function cabeNaVenda(NfseEmissao $antiga, float $valor): void
    {
        if ($antiga->transaction_id === null) {
            return;
        }
        $total = (float) DB::table('transactions')->where('business_id', $antiga->business_id)->where('id', $antiga->transaction_id)->value('final_total');
        $outras = $this->notas->valorJaEmitido((int) $antiga->business_id, (int) $antiga->transaction_id) - (float) $antiga->valor_servicos;
        if (round($outras + $valor - $total, 2) > 0) {
            throw new NfseException('O valor passa do total da venda. Corrija a venda antes, ou diminua o valor da nota.', 'VALOR_ACIMA_DA_VENDA');
        }
    }

    /**
     * O que a linha não guarda e a nota autorizada diz: cidade do serviço e classificação do IBS e da CBS.
     *
     * @return array<string,string>
     */
    private function daAntiga(NfseEmissao $antiga): array
    {
        $dom = new DOMDocument();
        if (! $antiga->xml_retorno || ! @$dom->loadXML((string) $antiga->xml_retorno, LIBXML_NONET)) {
            return [];
        }
        $x = new DOMXPath($dom);
        $ler = fn (string $caminho): string => (string) $x->evaluate('string(//*[local-name()="infDPS"]//*[local-name()="' . str_replace('/', '"]//*[local-name()="', $caminho) . '"])');

        return array_filter([
            'municipio_prestacao' => $ler('cLocPrestacao'),
            'cnbs' => $ler('cNBS'),
            'ibscbs_cst' => $ler('IBSCBS/CST'),
            'ibscbs_cclasstrib' => $ler('IBSCBS/cClassTrib'),
            'ibscbs_cindop' => $ler('IBSCBS/cIndOp'),
        ], fn (string $v) => $v !== '');
    }
}
