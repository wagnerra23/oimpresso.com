<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Contact;
use App\Services\Envio\TravaDeEnvioAoCliente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Modules\Financeiro\Mail\CobrancaAoClienteMail;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\Cnab\Inter\BoletoInterPorArquivo;

/**
 * Manda a cobrança ao cliente e grava cada tentativa em `fin_cobranca_envios` — US-RB-060/061/062.
 *
 * Um dono só para o texto, o e-mail, o WhatsApp e o histórico, usado pelo envio ao emitir
 * ({@see \Modules\Financeiro\Listeners\EnviarCobrancaEmitidaAoCliente}) e pela 2ª via do drawer
 * (`CobrancaController::enviar`).
 *
 * - `ORIGEM_AO_EMITIR`: grava `chave_auto` = "{cobranca}:{canal}", UNIQUE — o evento repetido não
 *   manda de novo.
 * - `ORIGEM_MANUAL`: `chave_auto` NULL e `user_id` de quem mandou; cada clique é um envio.
 *
 * Quem chama já buscou a cobrança e o contato pela empresa certa (Tier 0, ADR 0093); aqui só se
 * grava com o `business_id` da cobrança.
 */
class EnvioDeCobrancaAoCliente
{
    public const ORIGEM_AO_EMITIR = 'ao_emitir';

    public const ORIGEM_MANUAL = 'manual';

    /** Tipos em que o cliente tem de pagar. Pix Automático e cartão são débito automático. */
    public const TIPOS_A_PAGAR = ['boleto', 'pix_cob', 'pix_cobv'];

    /** Status em que ainda há o que pagar. */
    public const STATUS_A_PAGAR = ['emitida', 'vencida'];

    public function __construct(private readonly CanaisDeCobranca $canais) {}

    /**
     * @param  list<string>  $canais  `whatsapp`, `email` e/ou {@see CanaisDeCobranca::EMAIL_SE_WHATSAPP_FALHAR}
     * @return array<string, array{status: string, motivo: ?string}> por canal efetivamente tentado
     */
    public function enviar(Cobranca $cobranca, ?Contact $contato, array $canais, string $origem, ?int $userId = null): array
    {
        // 2ª via é uma pessoa que manda: a trava do envio automático não a barra.
        return $origem === self::ORIGEM_MANUAL
            ? app(TravaDeEnvioAoCliente::class)->foraDaTrava(fn () => $this->mandar($cobranca, $contato, $canais, $origem, $userId))
            : $this->mandar($cobranca, $contato, $canais, $origem, $userId);
    }

    /**
     * @param  list<string>  $canais
     * @return array<string, array{status: string, motivo: ?string}>
     */
    private function mandar(Cobranca $cobranca, ?Contact $contato, array $canais, string $origem, ?int $userId): array
    {
        $biz = (int) $cobranca->getAttribute('business_id');
        $cobrancaId = (int) $cobranca->getKey();
        $texto = $contato !== null ? $this->texto($cobranca, $contato) : '';
        $whatsappFalhou = false;
        $resultado = [];

        foreach ($canais as $canal) {
            $soSeFalhar = $canal === CanaisDeCobranca::EMAIL_SE_WHATSAPP_FALHAR;
            $canal = $soSeFalhar ? 'email' : $canal;
            if ($soSeFalhar && ! $whatsappFalhou) {
                continue;
            }

            $linha = [
                'business_id' => $biz, 'cobranca_id' => $cobrancaId, 'canal' => $canal, 'origem' => $origem,
                'user_id' => $userId, 'status' => 'nao_enviado', 'motivo' => 'pendente',
                'created_at' => now(), 'updated_at' => now(),
            ];
            if ($origem === self::ORIGEM_AO_EMITIR) {
                $linha['chave_auto'] = $cobrancaId.':'.$canal;
                if (DB::table('fin_cobranca_envios')->insertOrIgnore($linha) === 0) {
                    continue; // já enviado por este canal — idempotência
                }
                $id = (int) DB::table('fin_cobranca_envios')->where('chave_auto', $linha['chave_auto'])->value('id');
            } else {
                $id = (int) DB::table('fin_cobranca_envios')->insertGetId($linha);
            }

            // 2ª via pedida antes de o banco devolver o boleto: não há com o que pagar.
            [$status, $motivo] = match (true) {
                BoletoInterPorArquivo::esperaOBanco($cobranca) => ['nao_enviado', EsperaDoBanco::SEM_LINHA],
                $canal === 'whatsapp' => $this->canais->whatsapp($biz, $contato, $texto),
                default => $this->email($cobranca, $contato, $texto),
            };
            if ($canal === 'whatsapp') {
                $whatsappFalhou = $status !== 'enviado';
            } elseif ($soSeFalhar && $status === 'enviado') {
                $motivo = CanaisDeCobranca::MOTIVO_FALLBACK;
            }

            DB::table('fin_cobranca_envios')
                ->where('business_id', $biz)
                ->where('id', $id)
                ->update([
                    'status' => $status,
                    'motivo' => $motivo,
                    'enviado_em' => $status === 'enviado' ? now() : null,
                    'updated_at' => now(),
                ]);
            $resultado[$canal] = ['status' => $status, 'motivo' => $motivo];
        }

        return $resultado;
    }

    public function texto(Cobranca $cobranca, Contact $contato): string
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

        if (! app(TravaDeEnvioAoCliente::class)->permite($email, 'financeiro.cobranca_ao_cliente', (int) $cobranca->getAttribute('business_id'))) {
            return ['nao_enviado', TravaDeEnvioAoCliente::MOTIVO];
        }

        try {
            Mail::to($email)->send(new CobrancaAoClienteMail(
                (int) $cobranca->getAttribute('business_id'),
                (int) $cobranca->getKey(),
                'Sua cobrança: vencimento em '.Carbon::parse((string) $cobranca->getAttribute('vencimento'))->format('d/m/Y'),
                $texto,
            ));
        } catch (\Throwable $e) {
            Log::error('[financeiro.cobranca_ao_cliente] falha no e-mail', [
                'business_id' => $cobranca->getAttribute('business_id'), 'cobranca_id' => $cobranca->getKey(),
                'error' => $e->getMessage(),
            ]);

            return ['nao_enviado', 'falha_envio'];
        }

        return ['enviado', null];
    }

    /** Centavos inteiros → reais com milhar e vírgula (123456 → "1.234,56" com o prefixo R$), sem float. */
    public static function reais(int $centavos): string
    {
        $sinal = $centavos < 0 ? '-' : '';
        $abs = abs($centavos);

        return $sinal.'R$ '.number_format(intdiv($abs, 100), 0, ',', '.').','.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }
}
