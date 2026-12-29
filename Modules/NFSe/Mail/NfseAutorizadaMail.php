<?php

declare(strict_types=1);

namespace Modules\NFSe\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\NFSe\Models\NfseEmissao;

/**
 * US-FIN-091 CU-BJ-04 — o e-mail que o tomador recebe quando a NFS-e é autorizada.
 *
 * Anexos (decisões [W] 2026-12-11: D2 anexo, D3 nada que expire):
 *   - PDF da NFS-e (`nfse-{numero}.pdf`), quando o provedor o entregou;
 *   - XML autorizado (`nfse-{numero}.xml`) — obrigação de entrega, vai sempre;
 *   - PDF de cada boleto em aberto (`boleto-{nosso_numero}.pdf`); boleto sem PDF vai pela linha digitável no corpo.
 *
 * Irmão do `Modules\NfeBrasil\Mail\DanfeNotaFiscalMail` (CU-BJ-02): mesmo formato de boleto,
 * que vem do mesmo resolvedor (`BoletosDaVendaParaAnexo`). Não é o mesmo mailable porque aquele
 * é tipado na `NfeEmissao` (chave de 44, série, DANFE) e a NFS-e não tem nada disso.
 */
class NfseAutorizadaMail extends Mailable
{
    use Queueable;

    /**
     * @param  list<array{nome:string, pdf:?string, linha_digitavel:?string, vencimento:?string, valor_centavos:int}>  $boletos
     */
    public function __construct(
        public readonly NfseEmissao $emissao,
        public readonly ?string $pdfNota,
        public readonly string $xml,
        public readonly ?string $razaoEmissora = null,
        public readonly array $boletos = [],
    ) {}

    public function envelope(): Envelope
    {
        $razao = $this->razaoEmissora ?: 'oimpresso';

        return new Envelope(subject: "NFS-e {$this->emissao->numero} autorizada — {$razao}");
    }

    /** @return list<string> */
    public function linhas(): array
    {
        $e = $this->emissao;
        $linhas = [
            'Olá,',
            '',
            'Segue em anexo a Nota Fiscal de Serviço Eletrônica (NFS-e) autorizada.',
            '',
            'Número:        ' . $e->numero,
            'Competência:   ' . optional($e->competencia)->format('m/Y'),
            'Verificação:   ' . ($e->provider_codigo_verificacao ?: '—'),
            'Valor:         R$ ' . number_format((float) $e->valor_servicos, 2, ',', '.'),
            '',
            'Anexos:',
        ];
        $linhas[] = $this->pdfNota !== null
            ? '  - NFS-e em PDF'
            : '  - (PDF da NFS-e indisponível no provedor — o XML abaixo é a nota)';
        $linhas[] = '  - XML autorizado (uso fiscal/contábil)';

        if ($this->boletos !== []) {
            $linhas[] = count($this->boletos) === 1 ? '  - Boleto para pagamento' : '  - Boletos para pagamento';
            $linhas[] = '';
            $linhas[] = count($this->boletos) === 1 ? 'Boleto:' : 'Boletos:';
            foreach ($this->boletos as $b) {
                $valor = 'R$ ' . number_format(((int) $b['valor_centavos']) / 100, 2, ',', '.');
                $linhas[] = '  - Vencimento ' . ($b['vencimento'] ?? '—') . ' · ' . $valor
                    . ($b['pdf'] === null ? ' (PDF indisponível — pague pela linha digitável)' : '');
                if (! empty($b['linha_digitavel'])) {
                    $linhas[] = '    Linha digitável: ' . $b['linha_digitavel'];
                }
            }
        }

        $linhas[] = '';
        $linhas[] = 'Esta é uma notificação automática.';

        return $linhas;
    }

    public function content(): Content
    {
        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;white-space:pre-wrap">'
            . e(implode("\n", $this->linhas())) . '</div>';

        return new Content(htmlString: $html);
    }

    public function attachments(): array
    {
        $base = 'nfse-' . (preg_replace('/[^0-9A-Za-z]/', '', (string) $this->emissao->numero) ?: $this->emissao->id);
        $anexos = [];

        if ($this->pdfNota !== null) {
            $pdf = $this->pdfNota;
            $anexos[] = Attachment::fromData(fn () => $pdf, "{$base}.pdf")->withMime('application/pdf');
        }

        $xml = $this->xml;
        $anexos[] = Attachment::fromData(fn () => $xml, "{$base}.xml")->withMime('application/xml');

        foreach ($this->boletos as $b) {
            if ($b['pdf'] !== null) {
                $boleto = $b['pdf'];
                $anexos[] = Attachment::fromData(fn () => $boleto, $b['nome'])->withMime('application/pdf');
            }
        }

        return $anexos;
    }
}
