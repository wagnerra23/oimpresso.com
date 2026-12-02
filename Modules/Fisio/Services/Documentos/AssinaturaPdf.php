<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Documentos;

use Illuminate\Support\Facades\Log;
use Modules\Fisio\Contracts\CertificadoDaEmpresa;
use Modules\Fisio\Contracts\CertificadoDoProfissional;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use Throwable;

/**
 * Assinatura digital dos documentos da clínica com A1 ICP-Brasil (US-FISIO-090): o e-CPF de quem
 * emitiu, se ele guardou o dele (`CertificadoDoProfissional`); senão, o A1 da empresa.
 *
 * Duas etapas, porque o PDF precisa DIZER se está assinado e o texto entra antes da assinatura:
 *  1. `titular($biz)` abre o certificado e devolve o titular (CN) — ou null sem certificado;
 *  2. `assinar($pdf, $biz)` acrescenta ao PDF pronto uma atualização incremental com o campo de
 *     assinatura (ISO 32000-1 §12.8): dicionário /Sig com /SubFilter /ETSI.CAdES.detached e
 *     /ByteRange cobrindo o arquivo inteiro menos o próprio /Contents, que recebe a assinatura CMS
 *     destacada (DER) feita pelo OpenSSL do PHP. Nenhuma biblioteca nova (dompdf não assina).
 *
 * Validade jurídica: MP 2.200-2/2001, art. 10, § 1º — documento assinado com certificado
 * ICP-Brasil presume-se verdadeiro em relação ao signatário. A CMS segue a Política AD-RB para PDF
 * da ICP-Brasil (PA_PAdES_AD_RB v1.3, `CmsAdRb`): contentType, messageDigest, signingCertificateV2 e
 * sigPolicyId assinados, sem carimbo do tempo (AD-RB é a referência básica). US-FISIO-090.
 *
 * Qualquer falha devolve o PDF original e `assinado=false` — o documento não deixa de sair por
 * causa da assinatura, e o texto já impresso diz que ela não foi aplicada. Nada do certificado vai
 * para log; a chave privada nunca vai para disco (o OpenSSL recebe o objeto em memória).
 */
class AssinaturaPdf
{
    /** Espaço reservado para a assinatura (bytes; o hex ocupa o dobro). Cabe a cadeia ICP-Brasil. */
    private const RESERVA = 24576; // cadeia ICP-Brasil real com duas AC passa de 16 KB

    public function __construct(
        private readonly CertificadoDaEmpresa $certificados,
        private readonly ?CertificadoDoProfissional $pessoais = null,
    ) {}

    /**
     * Nome do titular a partir do CN: o e-CPF da ICP-Brasil traz "NOME:CPF" — o CPF não vai para o
     * papel nem para a tela (LGPD); fica só no certificado.
     */
    public static function nomeDoTitular(string $cn): ?string
    {
        $nome = trim((string) preg_replace('/:\s*\d{11,14}\s*$/', '', $cn));

        return $nome !== '' ? $nome : null;
    }

    /** Titular do certificado que vai assinar (o do profissional ou o da empresa), ou null sem certificado utilizável. */
    public function titular(int $businessId, ?int $userId = null): ?string
    {
        $abertos = $this->abrir($businessId, $userId);
        if ($abertos === null) {
            return null;
        }
        $info = openssl_x509_parse($abertos['cert']) ?: [];
        $cn = $info['subject']['CN'] ?? null;

        return (is_string($cn) ? self::nomeDoTitular($cn) : null) ?? 'Certificado ICP-Brasil da empresa';
    }

    /**
     * @return array{pdf: string, assinado: bool}
     */
    public function assinar(string $pdf, int $businessId, string $motivo = 'Documento emitido pela clínica', ?int $userId = null): array
    {
        $abertos = $this->abrir($businessId, $userId);
        if ($abertos === null) {
            return ['pdf' => $pdf, 'assinado' => false];
        }

        try {
            $assinado = $this->incremental($pdf, $abertos, $motivo);

            return $assinado !== null ? ['pdf' => $assinado, 'assinado' => true] : ['pdf' => $pdf, 'assinado' => false];
        } catch (Throwable $e) {
            Log::warning('[fisio.documentos] assinatura não aplicada', ['business_id' => $businessId, 'motivo' => $e::class]);

            return ['pdf' => $pdf, 'assinado' => false];
        }
    }

    /** @return array{cert: OpenSSLCertificate|string, pkey: OpenSSLAsymmetricKey|string, extras: list<string>}|null */
    private function abrir(int $businessId, ?int $userId = null): ?array
    {
        // O do profissional primeiro; se não houver (ou não abrir), o da empresa.
        $pessoal = $userId !== null && $this->pessoais !== null ? $this->pessoais->carregar($businessId, $userId) : null;
        if ($pessoal !== null && ($abertos = $this->abrirPfx($pessoal)) !== null) {
            return $abertos;
        }
        $a1 = $this->certificados->carregar($businessId);

        return $a1 !== null ? $this->abrirPfx($a1) : null;
    }

    /**
     * @param  array{pfx: string, senha: string}  $a1
     * @return array{cert: OpenSSLCertificate|string, pkey: OpenSSLAsymmetricKey|string, extras: list<string>}|null
     */
    private function abrirPfx(array $a1): ?array
    {
        $certs = [];
        if (! @openssl_pkcs12_read($a1['pfx'], $certs, $a1['senha']) || empty($certs['cert']) || empty($certs['pkey'])) {
            return null;
        }
        $info = openssl_x509_parse($certs['cert']) ?: [];
        if (($info['validTo_time_t'] ?? 0) < time()) {
            return null;
        }

        return ['cert' => $certs['cert'], 'pkey' => $certs['pkey'], 'extras' => array_values($certs['extracerts'] ?? [])];
    }

    /** @param array{cert: OpenSSLCertificate|string, pkey: OpenSSLAsymmetricKey|string, extras: list<string>} $a */
    private function incremental(string $pdf, array $a, string $motivo): ?string
    {
        if (! preg_match_all('/startxref\s+(\d+)\s+%%EOF/', $pdf, $sx) || ! preg_match_all('/trailer\s*<<(.*?)>>\s*startxref/s', $pdf, $tr)) {
            return null; // PDF sem trailer clássico (ex.: só xref stream): não assina.
        }
        $prev = (int) end($sx[1]);
        $trailer = (string) end($tr[1]);
        if (! preg_match('/\/Size\s+(\d+)/', $trailer, $mSize) || ! preg_match('/\/Root\s+(\d+)\s+0\s+R/', $trailer, $mRoot)) {
            return null;
        }
        $size = (int) $mSize[1];
        $root = (int) $mRoot[1];
        $extraTrailer = '';
        foreach (['Info' => '/\/Info\s+\d+\s+0\s+R/', 'ID' => '/\/ID\s*\[[^\]]*\]/'] as $re) {
            if (preg_match($re, $trailer, $m)) {
                $extraTrailer .= ' '.$m[0];
            }
        }

        $catalogo = $this->dicionario($pdf, $root);
        if ($catalogo === null || str_contains($catalogo, '/AcroForm')) {
            return null;
        }
        $pagina = $this->primeiraPagina($pdf);

        $sig = $size;
        $campo = $size + 1;
        $form = $size + 2;
        $agora = gmdate('YmdHis');
        $nome = $this->literal((string) ((openssl_x509_parse($a['cert']) ?: [])['subject']['CN'] ?? ''));

        $placeholderRange = '/ByteRange [0 0000000000 0000000000 0000000000]';
        $objetos = [];
        $objetos[$sig] = "<< /Type /Sig /Filter /Adobe.PPKLite /SubFilter /ETSI.CAdES.detached {$placeholderRange}"
            .' /Contents <'.str_repeat('0', self::RESERVA * 2).'>'
            ." /M (D:{$agora}+00'00') /Name ({$nome}) /Reason (".$this->literal($motivo).') >>';
        $objetos[$campo] = "<< /Type /Annot /Subtype /Widget /FT /Sig /T (Assinatura) /V {$sig} 0 R /F 132 /Rect [0 0 0 0]"
            .($pagina !== null ? " /P {$pagina['num']} 0 R" : '').' >>';
        $objetos[$form] = "<< /Fields [{$campo} 0 R] /SigFlags 3 >>";
        $objetos[$root] = '<<'.$catalogo." /AcroForm {$form} 0 R >>";
        if ($pagina !== null) {
            $dict = $pagina['dict'];
            if (preg_match('/\/Annots\s*\[/', $dict)) {
                $objetos[$pagina['num']] = '<<'.preg_replace('/\/Annots\s*\[/', "/Annots [{$campo} 0 R ", $dict, 1).'>>';
            } elseif (! str_contains($dict, '/Annots')) {
                $objetos[$pagina['num']] = '<<'.$dict." /Annots [{$campo} 0 R] >>";
            }
        }
        ksort($objetos);

        $saida = $pdf;
        if (! str_ends_with($saida, "\n")) {
            $saida .= "\n";
        }
        $offsets = [];
        foreach ($objetos as $num => $corpo) {
            $offsets[$num] = strlen($saida);
            $saida .= "{$num} 0 obj\n{$corpo}\nendobj\n";
        }
        $xref = strlen($saida);
        $saida .= "xref\n";
        foreach ($offsets as $num => $off) {
            $saida .= "{$num} 1\n".sprintf('%010d 00000 n', $off)." \n";
        }
        $saida .= 'trailer'."\n<< /Size ".($size + 3)." /Root {$root} 0 R /Prev {$prev}{$extraTrailer} >>\nstartxref\n{$xref}\n%%EOF\n";

        // Faixa de bytes: tudo menos o /Contents (de '<' a '>' inclusive).
        $ini = strpos($saida, '/Contents <'.str_repeat('0', 16), $offsets[$sig]);
        if ($ini === false) {
            return null;
        }
        $ini += strlen('/Contents ');
        $fim = $ini + self::RESERVA * 2 + 2;
        $total = strlen($saida);
        $range = sprintf('/ByteRange [0 %d %d %d]', $ini, $fim, $total - $fim);
        $range = str_pad($range, strlen($placeholderRange));
        $saida = substr_replace($saida, $range, (int) strpos($saida, $placeholderRange, $offsets[$sig]), strlen($placeholderRange));

        $der = CmsAdRb::assinar(substr($saida, 0, $ini).substr($saida, $fim), $a['cert'], $a['pkey'], $a['extras']);
        if ($der === null || strlen($der) > self::RESERVA) {
            return null;
        }
        $hex = str_pad(strtoupper(bin2hex($der)), self::RESERVA * 2, '0');

        return substr_replace($saida, $hex, $ini + 1, self::RESERVA * 2);
    }

    /** Miolo do dicionário do objeto `$num` (sem os `<<` `>>` externos), da última revisão. */
    private function dicionario(string $pdf, int $num): ?string
    {
        if (! preg_match_all('/(?<![0-9])'.$num.'\s+0\s+obj\s*<<(.*?)>>\s*endobj/s', $pdf, $m)) {
            return null;
        }

        return (string) end($m[1]);
    }

    /** @return array{num: int, dict: string}|null */
    private function primeiraPagina(string $pdf): ?array
    {
        if (! preg_match_all('/(?<![0-9])(\d+)\s+0\s+obj\s*<<((?:(?!endobj).)*?\/Type\s*\/Page(?![a-zA-Z])(?:(?!endobj).)*?)>>\s*endobj/s', $pdf, $m, PREG_SET_ORDER)) {
            return null;
        }

        return ['num' => (int) $m[0][1], 'dict' => $m[0][2]];
    }

    private function literal(string $s): string
    {
        $s = preg_replace('/[^\x20-\x7E]/', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: '') ?? '';

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }
}
