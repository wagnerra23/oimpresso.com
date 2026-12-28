<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use App\Contact;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\CanaisDeCobranca;
use Modules\Financeiro\Services\EnvioDeCobrancaAoCliente;
use Modules\Financeiro\Services\ReguaCobrancaConfig;
use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\Cnab\Inter\BoletoInterPorArquivo;

/**
 * Manda a cobrança ao cliente assim que ela é emitida — US-RB-060 (+ US-RB-061: um registro por canal).
 *
 * Escuta `CobrancaEmitida` do PaymentGateway, que vale para qualquer origem: fatura recorrente, venda,
 * título, avulsa. Por isso não importa qual tela ou sessão emitiu o boleto — o envio sai do mesmo lugar.
 *
 * Travas, na ordem:
 *  1. a empresa ligou "Enviar a cobrança ao emitir" (`ReguaCobrancaConfig::de()['ao_emitir']`, desligado
 *     por padrão — nenhum cliente recebe mensagem nova por efeito de deploy);
 *  2. só boleto e Pix para pagar (`boleto`, `pix_cob`, `pix_cobv`). Pix Automático (`pix_recv`) e cartão
 *     são débito automático: mandar "pague" seria errado;
 *  3. a cobrança é da empresa do evento e está `emitida` (Tier 0, ADR 0093);
 *  4. canais pela regra única {@see CanaisDeCobranca} (preferência do cliente, WhatsApp ligado, fallback);
 *  5. `fin_cobranca_envios.chave_auto` UNIQUE: o evento repetido não manda de novo.
 *
 * O envio em si (texto, e-mail, WhatsApp, histórico) é do {@see EnvioDeCobrancaAoCliente}, o mesmo
 * da 2ª via do drawer.
 *
 * Fila com `afterCommit`: quem emite pode estar dentro de uma transação; o cliente só recebe o que
 * ficou gravado. Nunca lança por falta de pré-condição — registra o motivo e loga sem PII.
 */
class EnviarCobrancaEmitidaAoCliente implements ShouldQueue
{
    public bool $afterCommit = true;

    /** Tipos em que o cliente tem de pagar. */
    public const TIPOS_A_PAGAR = EnvioDeCobrancaAoCliente::TIPOS_A_PAGAR;

    public function handle(CobrancaEmitida $evento): void
    {
        $biz = $evento->businessId;
        $config = app(ReguaCobrancaConfig::class)->de($biz);
        if (! $config['ao_emitir'] || ! in_array($evento->tipo, self::TIPOS_A_PAGAR, true)
            || ! Schema::hasColumn('fin_cobranca_envios', 'chave_auto')) {
            return;
        }

        // SUPERADMIN: listener em fila, sem sessão; o business_id vem do evento e filtra a busca.
        $cobranca = Cobranca::withoutGlobalScopes()
            ->where('business_id', $biz)
            ->whereKey($evento->cobrancaId)
            ->first(['id', 'business_id', 'contact_id', 'status', 'tipo', 'valor_centavos', 'vencimento',
                'descricao', 'linha_digitavel', 'pix_emv', 'boleto_pdf_url', 'payload_gateway']);
        // Boleto por arquivo ainda sem linha digitável: o evento volta quando o retorno do banco a trouxer.
        if ($cobranca === null || $cobranca->getAttribute('status') !== 'emitida' || BoletoInterPorArquivo::esperaOBanco($cobranca)) {
            return;
        }

        $contactId = (int) ($cobranca->getAttribute('contact_id') ?? 0);
        $contato = $contactId > 0
            ? Contact::withoutGlobalScopes() // SUPERADMIN: idem; business_id explícito
                ->where('business_id', $biz)
                ->find($contactId)
            : null;

        app(EnvioDeCobrancaAoCliente::class)->enviar(
            $cobranca,
            $contato,
            app(CanaisDeCobranca::class)->para($contato, $config['whatsapp']),
            EnvioDeCobrancaAoCliente::ORIGEM_AO_EMITIR,
        );
    }
}
