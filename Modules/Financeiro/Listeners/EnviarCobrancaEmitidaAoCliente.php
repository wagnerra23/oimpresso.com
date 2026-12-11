<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use App\Contact;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Mail\CobrancaAoClienteMail;
use Modules\Financeiro\Services\CanaisDeCobranca;
use Modules\Financeiro\Services\MeioDePagarDoTitulo;
use Modules\Financeiro\Services\ReguaCobrancaConfig;
use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\PaymentGateway\Models\Cobranca;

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
 *  5. `fin_cobranca_envios` UNIQUE (cobranca_id, canal): o evento repetido não manda de novo.
 *
 * Fila com `afterCommit`: quem emite pode estar dentro de uma transação; o cliente só recebe o que
 * ficou gravado. Nunca lança por falta de pré-condição — registra o motivo e loga sem PII.
 */
class EnviarCobrancaEmitidaAoCliente implements ShouldQueue
{
    public bool $afterCommit = true;

    /** Tipos em que o cliente tem de pagar. */
    public const TIPOS_A_PAGAR = ['boleto', 'pix_cob', 'pix_cobv'];

    public function handle(CobrancaEmitida $evento): void
    {
        $biz = $evento->businessId;
        $config = app(ReguaCobrancaConfig::class)->de($biz);
        if (! $config['ao_emitir'] || ! in_array($evento->tipo, self::TIPOS_A_PAGAR, true)
            || ! Schema::hasTable('fin_cobranca_envios')) {
            return;
        }

        // SUPERADMIN: listener em fila, sem sessão; o business_id vem do evento e filtra a busca.
        $cobranca = Cobranca::withoutGlobalScopes()
            ->where('business_id', $biz)
            ->whereKey($evento->cobrancaId)
            ->first(['id', 'business_id', 'contact_id', 'status', 'tipo', 'valor_centavos', 'vencimento',
                'descricao', 'linha_digitavel', 'pix_emv', 'boleto_pdf_url']);
        if ($cobranca === null || $cobranca->getAttribute('status') !== 'emitida') {
            return;
        }

        $contactId = (int) ($cobranca->getAttribute('contact_id') ?? 0);
        $contato = $contactId > 0
            ? Contact::withoutGlobalScopes() // SUPERADMIN: idem; business_id explícito
                ->where('business_id', $biz)
                ->find($contactId)
            : null;

        $texto = $contato !== null ? $this->texto($cobranca, $contato) : '';
        $canais = app(CanaisDeCobranca::class);
        $whatsappFalhou = false;

        foreach ($canais->para($contato, $config['whatsapp']) as $canal) {
            $soSeFalhar = $canal === CanaisDeCobranca::EMAIL_SE_WHATSAPP_FALHAR;
            $canal = $soSeFalhar ? 'email' : $canal;
            if ($soSeFalhar && ! $whatsappFalhou) {
                continue;
            }

            $inseridos = DB::table('fin_cobranca_envios')->insertOrIgnore([
                'business_id' => $biz, 'cobranca_id' => (int) $cobranca->getKey(), 'canal' => $canal,
                'status' => 'nao_enviado', 'motivo' => 'pendente', 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($inseridos === 0) {
                continue; // já enviado por este canal — idempotência
            }

            [$status, $motivo] = $canal === 'whatsapp'
                ? $canais->whatsapp($biz, $contato, $texto)
                : $this->email($cobranca, $contato, $texto);
            if ($canal === 'whatsapp') {
                $whatsappFalhou = $status !== 'enviado';
            } elseif ($soSeFalhar && $status === 'enviado') {
                $motivo = CanaisDeCobranca::MOTIVO_FALLBACK;
            }

            DB::table('fin_cobranca_envios')
                ->where('business_id', $biz)
                ->where('cobranca_id', (int) $cobranca->getKey())
                ->where('canal', $canal)
                ->update([
                    'status' => $status,
                    'motivo' => $motivo,
                    'enviado_em' => $status === 'enviado' ? now() : null,
                    'updated_at' => now(),
                ]);
        }
    }

    private function texto(Cobranca $cobranca, Contact $contato): string
    {
        $vencimento = Carbon::parse((string) $cobranca->getAttribute('vencimento'))->format('d/m/Y');
        $valor = self::reais((int) $cobranca->getAttribute('valor_centavos'));
        $descricao = trim((string) $cobranca->getAttribute('descricao'));

        $corpo = "Olá, {$contato->name}.\n\nSegue a sua cobrança de {$valor}, com vencimento em {$vencimento}."
            .($descricao !== '' ? "\nReferente a: {$descricao}." : '');
        $meio = app(MeioDePagarDoTitulo::class);

        return $corpo.$meio->paragrafo($meio->daCobranca($cobranca));
    }

    /** @return array{0: string, 1: ?string} */
    private function email(Cobranca $cobranca, ?Contact $contato, string $texto): array
    {
        if ($contato === null) {
            return ['nao_enviado', 'sem_contato'];
        }
        if (! $contato->canReceiveEmailNotification()) {
            return ['nao_enviado', 'opt_out_email'];
        }
        $email = trim((string) $contato->email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['nao_enviado', 'sem_email'];
        }

        try {
            Mail::to($email)->send(new CobrancaAoClienteMail(
                (int) $cobranca->getAttribute('business_id'),
                (int) $cobranca->getKey(),
                'Sua cobrança: vencimento em '.Carbon::parse((string) $cobranca->getAttribute('vencimento'))->format('d/m/Y'),
                $texto,
            ));
        } catch (\Throwable $e) {
            Log::error('[financeiro.cobranca_ao_emitir] falha no e-mail', [
                'business_id' => $cobranca->getAttribute('business_id'), 'cobranca_id' => $cobranca->getKey(),
                'error' => $e->getMessage(),
            ]);

            return ['nao_enviado', 'falha_envio'];
        }

        return ['enviado', null];
    }

    /** Centavos inteiros → reais com milhar e vírgula (123456 → "1.234,56" com o prefixo R$), sem float. */
    private static function reais(int $centavos): string
    {
        $sinal = $centavos < 0 ? '-' : '';
        $abs = abs($centavos);

        return $sinal.'R$ '.number_format(intdiv($abs, 100), 0, ',', '.').','.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}
