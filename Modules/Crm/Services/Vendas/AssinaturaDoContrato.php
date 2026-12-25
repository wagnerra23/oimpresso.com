<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Contrato assinado com certificado digital ou pela conta gov.br (US-CRM-107).
 *
 * As partes assinam o PDF fora daqui; o sistema recebe o arquivo, confere e guarda. Só entra se for ESTE contrato
 * (o código do rodapé muda com qualquer valor ou item) e se a assinatura fechar com o conteúdo, sem nada mudado depois.
 * A cadeia do certificado não é validada aqui: a tela mostra quem emitiu e aponta o validador oficial do ITI.
 */
final class AssinaturaDoContrato
{
    /** Código que amarra o PDF ao que foi contratado. @param array<string, mixed> $c */
    public static function codigo(array $c): string
    {
        $texto = json_encode(array_intersect_key($c, array_flip(['id', 'itens', 'valor_mensal', 'valor_unico', 'aceito_por', 'aceito_em', 'prometido'])), JSON_UNESCAPED_UNICODE);

        return implode('-', str_split(strtoupper(substr(hash_hmac('sha256', (string) $texto, (string) config('app.key')), 0, 16)), 4));
    }

    /**
     * @param  array<string, mixed>  $c  FechamentoService::contrato()
     * @return list<array{nome: string, emissor: string}>
     */
    public function guardar(int $businessId, array $c, string $pdf, int $userId): array
    {
        $quem = $this->conferir($pdf);
        if (! str_contains((string) preg_replace('/\s+/', '', $this->texto($pdf)), self::codigo($c))) {
            throw new \DomainException('Este PDF não é o deste contrato, ou o contrato mudou depois. Baixe o PDF de novo e assine esse.');
        }

        return DB::transaction(function () use ($businessId, $c, $pdf, $userId, $quem) {
            $f = DB::table('crm_fechamentos')->where('business_id', $businessId)->where('id', $c['id'])->lockForUpdate()->first();
            abort_if($f === null, 404);
            $arquivo = "crm-contratos/{$businessId}/{$c['id']}-".hash('sha256', $pdf).'.pdf';
            if ($f->assinado_arquivo === $arquivo) {
                return $quem; // o mesmo arquivo outra vez
            }
            if (! Storage::disk('local')->put($arquivo, $pdf)) {
                throw new \DomainException('Não foi possível guardar o arquivo. Tente de novo.');
            }
            DB::table('crm_fechamentos')->where('id', $f->id)->update(['assinado_em' => now(), 'assinantes' => json_encode($quem, JSON_UNESCAPED_UNICODE), 'assinado_arquivo' => $arquivo, 'updated_at' => now()]);
            HistoriaDoNegocio::anotar($businessId, (int) $f->deal_id, 'contrato', 'Contrato assinado guardado: '.implode(', ', array_column($quem, 'nome')), ['contrato_id' => (int) $f->id], $userId);

            return $quem;
        });
    }

    /**
     * Quem assinou. Recusa PDF sem assinatura digital, com assinatura que não fecha ou mudado depois da última.
     *
     * @return list<array{nome: string, emissor: string}>
     */
    public function conferir(string $pdf): array
    {
        if (! str_starts_with($pdf, '%PDF-') || ! preg_match_all('/\/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/', $pdf, $m, PREG_SET_ORDER)) {
            throw new \DomainException('Este arquivo não tem assinatura digital. Assine o PDF com certificado ou no gov.br e envie o arquivo assinado.');
        }
        $quem = [];
        $ate = 0;
        foreach ($m as [, $a, $b, $c, $d]) {
            [$a, $b, $c, $d] = [(int) $a, (int) $b, (int) $c, (int) $d];
            if ($a !== 0 || $c <= $b || $c + $d > strlen($pdf)) {
                throw new \DomainException('A assinatura deste PDF está quebrada. Envie o arquivo como saiu do assinador.');
            }
            $quem[] = $this->assinante(substr($pdf, 0, $b).substr($pdf, $c, $d), (string) @hex2bin((string) preg_replace('/[^0-9A-Fa-f]/', '', substr($pdf, $b, $c - $b))));
            $ate = max($ate, $c + $d);
        }
        if (trim(substr($pdf, $ate)) !== '') {
            throw new \DomainException('O PDF foi mudado depois de assinado. Envie o arquivo como saiu do assinador.');
        }

        return $quem;
    }

    /** @return array{nome: string, emissor: string} */
    private function assinante(string $conteudo, string $cms): array
    {
        $arqs = array_map(fn () => (string) tempnam(sys_get_temp_dir(), 'ass'), range(0, 2));
        try {
            file_put_contents($arqs[0], $conteudo);
            file_put_contents($arqs[1], $this->semEnchimento($cms));
            $ok = @openssl_cms_verify($arqs[0], OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY, $arqs[2], [], null, null, null, $arqs[1], OPENSSL_ENCODING_DER);
            $cert = $ok === true ? openssl_x509_parse((string) file_get_contents($arqs[2])) : false;
        } finally {
            array_map('unlink', $arqs);
        }
        if ($cert === false) {
            throw new \DomainException('A assinatura não confere com o conteúdo do PDF. O arquivo pode ter sido mudado depois de assinado.');
        }
        $um = fn ($v) => is_array($v) ? (string) end($v) : (string) $v;

        // O certificado brasileiro traz o CPF junto do nome ("NOME:000…"): guardamos só o nome.
        return ['nome' => mb_substr(trim((string) preg_replace('/:\d+$/', '', $um($cert['subject']['CN'] ?? ''))) ?: 'Sem nome', 0, 120), 'emissor' => mb_substr($um($cert['issuer']['CN'] ?? $cert['issuer']['O'] ?? '') ?: 'Sem emissor', 0, 120)];
    }

    /** O espaço reservado no PDF é maior que a assinatura e vem completado com zeros. */
    private function semEnchimento(string $der): string
    {
        $n = strlen($der) > 2 ? ord($der[1]) : 0;
        if ($n < 0x80) {
            return $n === 0 ? $der : substr($der, 0, 2 + $n);
        }
        $bytes = $n & 0x7F;

        return $bytes >= 1 && $bytes <= 4 ? substr($der, 0, 2 + $bytes + (int) hexdec(bin2hex(substr($der, 2, $bytes)))) : $der;
    }

    private function texto(string $pdf): string
    {
        try {
            return (new \Smalot\PdfParser\Parser)->parseContent($pdf)->getText();
        } catch (\Throwable) {
            throw new \DomainException('Não foi possível ler este PDF. Baixe o contrato de novo e assine esse arquivo.');
        }
    }
}
