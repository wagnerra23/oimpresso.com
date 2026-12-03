<?php

declare(strict_types=1);
// @covers-us US-FISIO-090
// Cobre, na regra pura, UC-FDC-11 (memory/requisitos/Fisio/_telas/documentos-da-clinica.casos.md).

use Modules\Fisio\Contracts\CertificadoDaEmpresa;
use Modules\Fisio\Services\Documentos\AssinaturaPdf;
use Modules\Fisio\Services\Documentos\CmsAdRb;
use Modules\Fisio\Tests\Support\CertificadoFalso;

/**
 * Assinatura digital do PDF (ISO 32000-1 §12.8, /ETSI.CAdES.detached, Política AD-RB da ICP-Brasil) sem banco e sem dompdf: um
 * PDF mínimo escrito à mão, com xref clássico, e o A1 de teste (CertificadoFalso). Prova a mecânica
 * que a rota usa: atualização incremental, /ByteRange cobrindo o arquivo menos o /Contents, CMS que
 * confere com o certificado, e "sem certificado → PDF intacto e assinado=false".
 */
function apdfMinimo(): string
{
    $objs = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>'];
    $s = 'BT /F1 18 Tf 50 750 Td (Documento) Tj ET';
    $objs[] = '<< /Length '.strlen($s)." >>\nstream\n{$s}\nendstream";
    $objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
    $out = "%PDF-1.7\n";
    $off = [];
    foreach ($objs as $i => $o) {
        $off[] = strlen($out);
        $out .= ($i + 1)." 0 obj\n{$o}\nendobj\n";
    }
    $x = strlen($out);
    $out .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
    foreach ($off as $o) {
        $out .= sprintf('%010d 00000 n ', $o)."\n";
    }

    return $out.'trailer'."\n<< /Size ".(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n{$x}\n%%EOF\n";
}

/** @return array{0: string, 1: string} [conteúdo assinado, CMS em DER] */
function apdfPartes(string $bin): array
{
    preg_match('/\/ByteRange \[0 (\d+) (\d+) (\d+)\]/', $bin, $m);
    [$ini, $fim] = [(int) $m[1], (int) $m[2]];
    $raw = (string) hex2bin(substr($bin, $ini + 1, $fim - $ini - 2));
    $l = ord($raw[1]);
    $der = substr($raw, 0, $l & 0x80 ? 2 + ($l & 0x7F) + (int) hexdec(bin2hex(substr($raw, 2, $l & 0x7F))) : 2 + $l);

    return [substr($bin, 0, $ini).substr($bin, $fim), $der];
}

function apdfConfere(string $dados, string $der): bool
{
    $dir = sys_get_temp_dir();
    [$a, $b] = [tempnam($dir, 'apd'), tempnam($dir, 'apd')];
    file_put_contents($a, $dados);
    file_put_contents($b, $der);
    $ok = openssl_cms_verify($a, OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY | OPENSSL_CMS_DETACHED, null, [], null, null, null, $b, OPENSSL_ENCODING_DER);
    unlink($a);
    unlink($b);

    return $ok === true;
}

it('UC-FDC-11 · com certificado, o PDF ganha o campo de assinatura e a CMS confere com o conteúdo', function () {
    $cert = new CertificadoFalso(98);
    $assina = new AssinaturaPdf($cert);
    $original = apdfMinimo();

    expect($assina->titular(98))->toBe(CertificadoFalso::TITULAR);
    $r = $assina->assinar($original, 98, 'Atestado fisioterapêutico');

    expect($r['assinado'])->toBeTrue()
        ->and(str_starts_with($r['pdf'], $original))->toBeTrue() // atualização incremental: a 1ª revisão fica intacta
        ->and($r['pdf'])->toContain('/FT /Sig')->toContain('/AcroForm')->toContain('/Prev ');
    preg_match('/\/ByteRange \[0 (\d+) (\d+) (\d+)\]/', $r['pdf'], $m);
    expect((int) $m[2] + (int) $m[3])->toBe(strlen($r['pdf']));

    [$dados, $der] = apdfPartes($r['pdf']);
    expect(apdfConfere($dados, $der))->toBeTrue();
    $dados[50] = $dados[50] === 'X' ? 'Y' : 'X';
    expect(apdfConfere($dados, $der))->toBeFalse();
});

it('UC-FDC-11 · sem certificado (ou de outra empresa), o PDF sai igual e assinado=false', function () {
    $assina = new AssinaturaPdf(new CertificadoFalso(98));
    $original = apdfMinimo();

    expect($assina->titular(99))->toBeNull();
    expect($assina->assinar($original, 99))->toBe(['pdf' => $original, 'assinado' => false]);

    $semNada = new AssinaturaPdf(new class implements CertificadoDaEmpresa
    {
        public function carregar(int $businessId): ?array
        {
            return ['pfx' => 'isto-nao-e-pfx', 'senha' => 'x'];
        }
    });
    expect($semNada->titular(98))->toBeNull()
        ->and($semNada->assinar($original, 98)['assinado'])->toBeFalse();
});

it('UC-FDC-11 · a CMS segue a Política AD-RB da ICP-Brasil: política e hash assinados, certificado v2, sem signing-time', function () {
    $r = (new AssinaturaPdf(new CertificadoFalso(98)))->assinar(apdfMinimo(), 98);
    [, $der] = apdfPartes($r['pdf']);

    // OID 2.16.76.1.7.1.11.1.3 em DER (06 08 60 4C 01 07 01 0B 01 03) e o signPolicyHash da PA v1.3.
    expect(str_contains($der, hex2bin('0608604c0107010b0103')))->toBeTrue()
        ->and(str_contains($der, (string) hex2bin(CmsAdRb::POLITICA_HASH)))->toBeTrue()
        ->and(str_contains($der, CmsAdRb::POLITICA_URL))->toBeTrue()
        // id-aa-signingCertificateV2 (1.2.840.113549.1.9.16.2.47) presente; signing-time (1.2.840.113549.1.9.5) ausente.
        ->and(str_contains($der, hex2bin('060b2a864886f70d010910022f')))->toBeTrue()
        ->and(str_contains($der, hex2bin('06092a864886f70d010905')))->toBeFalse()
        ->and($r['pdf'])->toContain('/SubFilter /ETSI.CAdES.detached');
});
