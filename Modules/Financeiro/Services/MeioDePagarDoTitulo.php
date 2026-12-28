<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Modules\PaymentGateway\Models\Cobranca;

/**
 * Como o cliente paga um título a receber — para a régua de cobrança pôr na mensagem
 * (US-FIN-033 · lacuna P0 "régua com link de pagamento").
 *
 * Procura a cobrança AINDA PAGÁVEL (`emitida`/`vencida`) do próprio título
 * (`origem_type = 'fin_titulo'`, o "Gerar boleto" do Unificado) e, para título de venda, a da venda
 * de origem (`origem_type = 'sale'`). Título de mensalidade (`origem = 'recurring'`, `origem_id` = a
 * fatura) usa a cobrança da fatura (`origem_type = 'invoice'`). A mais recente vale. Paga, cancelada ou com erro não entra:
 * mandar o cliente pagar um Pix que já foi pago ou cancelado é pior do que não mandar nada.
 * Nem a que cobra outro valor: o título mudou de valor, ou parte dele já foi recebida, depois da emissão
 * (`CobrancaAbertaDoTitulo`).
 *
 * Só lê. Não emite cobrança nem gera link novo — título sem cobrança segue sem meio de pagar.
 * Lê pelo Model do dono (`Modules\PaymentGateway\Models\Cobranca`), não por `DB::table`.
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
class MeioDePagarDoTitulo
{
    /**
     * @return array{linha_digitavel: ?string, pix_copia_cola: ?string, boleto_url: ?string, cartao?: true}|null
     */
    public function de(int $businessId, object $titulo): ?array
    {
        $abertas = app(CobrancaAbertaDoTitulo::class);
        $cobranca = $abertas->abertas($businessId, (int) $titulo->id)
            ->first(fn (Cobranca $c) => $abertas->cobraOValorDe($c, $businessId, (int) $titulo->id));

        return $cobranca === null ? null : $this->daCobranca($cobranca);
    }

    /**
     * Meio de pagar de UMA cobrança já carregada (envio ao emitir, US-RB-060). No cartão, `boleto_url` é a página de pagamento.
     *
     * @return array{linha_digitavel: ?string, pix_copia_cola: ?string, boleto_url: ?string, cartao?: true}|null
     */
    public function daCobranca(object $cobranca): ?array
    {
        $meio = [
            'linha_digitavel' => $this->texto($cobranca->linha_digitavel ?? null),
            'pix_copia_cola' => $this->texto($cobranca->pix_emv ?? null),
            'boleto_url' => $this->texto($cobranca->boleto_pdf_url ?? null),
        ];

        return array_filter($meio) === [] ? null : $meio + (($cobranca->tipo ?? null) === 'card' ? ['cartao' => true] : []);
    }

    /** Parágrafo pronto para o corpo do e-mail (vazio quando não há meio de pagar). */
    public function paragrafo(?array $meio): string
    {
        if ($meio === null) {
            return '';
        }
        $linhas = [];
        if ($meio['pix_copia_cola']) {
            $linhas[] = "Pix copia e cola: {$meio['pix_copia_cola']}";
        }
        if ($meio['linha_digitavel']) {
            $linhas[] = "Linha digitável do boleto: {$meio['linha_digitavel']}";
        }
        if ($meio['boleto_url']) {
            $linhas[] = (empty($meio['cartao']) ? 'Boleto: ' : 'Página para pagar no cartão: ').$meio['boleto_url'];
        }

        return "\n\n".implode("\n", $linhas);
    }

    private function texto(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
