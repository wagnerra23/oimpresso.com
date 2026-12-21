<?php

declare(strict_types=1);

namespace Modules\Fiscal\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso ao dono da empresa de que o certificado A1 vence (ou venceu). Corpo inline, sem
 * template (como o PacoteXmlContadorMail). Sai do `fiscal:cert-health-check` uma vez por faixa
 * (30, 15, 7, 1 dia e vencido), atrás de `fiscal.cert_aviso_email`.
 */
class CertificadoVencendoMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $empresa,
        public readonly string $certUuid,
        public readonly string $validoAte,
        public readonly int $dias,
        public readonly string $linkConfig,
    ) {}

    public function envelope(): Envelope
    {
        $assunto = $this->dias < 0
            ? "Certificado digital vencido — {$this->empresa}"
            : "Certificado digital vence em {$this->dias} dia(s) — {$this->empresa}";

        return new Envelope(subject: $assunto);
    }

    public function content(): Content
    {
        $situacao = $this->dias < 0
            ? "O certificado digital A1 de {$this->empresa} venceu em {$this->validoAte}. Sem ele a SEFAZ recusa a emissão de notas fiscais."
            : "O certificado digital A1 de {$this->empresa} vence em {$this->validoAte} (daqui a {$this->dias} dia(s)). Depois dessa data a SEFAZ recusa a emissão de notas fiscais.";
        $linhas = [
            $situacao,
            'Renove o certificado e envie o arquivo novo em Fiscal › Configurações:',
        ];

        $html = '<p>' . implode('<br>', array_map(fn (string $l) => e($l), $linhas)) . '</p>'
            . '<p><a href="' . e($this->linkConfig) . '">' . e($this->linkConfig) . '</a></p>';

        return new Content(htmlString: $html);
    }
}
