<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Account;
use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\Titulo;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CobrancaJaPagaException;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DividaJaCobradaException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Models\Cobranca;
use Throwable;

/**
 * Boleto de parcela que mudou de valor (Devolução V3.2, onda 3 — decisão do Luiz em 2026-12-08:
 * "Avisar e botão").
 *
 * Quando a devolução abate uma parcela que já tem boleto emitido, o boleto fica com o valor
 * errado. Aqui:
 *  - `marcarSePreciso()` marca o título com `metadata.boleto_a_reemitir` (valor do boleto e valor
 *    aberto) — ou tira a marca, se o valor voltou a bater. Não fala com o banco;
 *  - `reemitir()` é o clique da pessoa: cancela o boleto antigo no banco e, se ainda há valor a
 *    receber (1,00 ou mais), emite outro pelo mesmo motor do "Gerar boleto" da Visão Unificada.
 *    O banco pode cobrar tarifa, por isso nunca é automático.
 *
 * Boleto do título = cobrança `tipo = boleto` ainda pagável (`emitida`/`vencida`) do próprio título
 * (`origem_type = fin_titulo`) ou, no título principal da venda, a da venda (`origem_type = sale`).
 *
 * Tier 0: `business_id` explícito em toda consulta (roda também no observer, sem sessão).
 */
class ReemissaoBoletoDoTitulo
{
    private const PAGAVEL = ['emitida', 'vencida'];

    public function temBoletoPagavel(Titulo $titulo): bool
    {
        return $this->boletoPagavel($titulo) !== null;
    }

    /** Marca (ou desmarca) "boleto a reemitir" conforme o valor do boleto e o aberto do título. */
    public function marcarSePreciso(Titulo $titulo): void
    {
        $boleto = $this->boletoPagavel($titulo);
        $meta = (array) ($titulo->metadata ?? []);
        $aberto = (int) round(((float) $titulo->valor_aberto) * 100);
        $tinha = array_key_exists('boleto_a_reemitir', $meta);

        if ($boleto !== null && $boleto->principalCentavos() !== $aberto) {
            $meta['boleto_a_reemitir'] = [
                'cobranca_id' => (int) $boleto->id,
                'valor_boleto' => round(((int) $boleto->valor_centavos) / 100, 2),
                'valor_aberto' => round($aberto / 100, 2),
                'desde' => now()->toIso8601String(),
            ];
        } elseif ($tinha) {
            unset($meta['boleto_a_reemitir']);
        } else {
            return;
        }

        $titulo->metadata = $meta;
        $titulo->save();
    }

    /**
     * Cancela o boleto antigo e emite outro com o valor aberto.
     *
     * @return array{ok:bool, mensagem:string, linha_digitavel:?string}
     */
    public function reemitir(int $businessId, int $tituloId): array
    {
        // SUPERADMIN: chamada da tela com o business_id da sessão passado explicitamente
        $titulo = Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->find($tituloId);
        if ($titulo === null || $titulo->getAttribute('tipo') !== 'receber') {
            return ['ok' => false, 'mensagem' => 'Título não encontrado.', 'linha_digitavel' => null];
        }

        $gateway = app(PaymentGatewayContract::class);
        $antigo = $this->boletoPagavel($titulo);

        try {
            if ($antigo !== null) {
                $gateway->cancelar($antigo, 'Valor alterado por devolução de venda');
            }

            $meta = (array) ($titulo->metadata ?? []);
            unset($meta['boleto'], $meta['boleto_a_reemitir']);
            $aberto = (int) round(((float) $titulo->valor_aberto) * 100);

            if (in_array($titulo->status, ['quitado', 'cancelado'], true) || $aberto < 100) {
                $titulo->metadata = $meta;
                $titulo->save();

                return ['ok' => true, 'mensagem' => 'Boleto antigo cancelado. Não há valor a cobrar em boleto.', 'linha_digitavel' => null];
            }

            // Qualquer banco: a conta sai da regra única e o driver da credencial dela (2026-12-09).
            $conta = ContaBancaria::paraBoleto($businessId);
            $contaCore = $conta === null ? null : Account::query()->where('business_id', $businessId)->find($conta->account_id);
            if ($contaCore === null) {
                $titulo->metadata = $meta;
                $titulo->save();

                return ['ok' => false, 'mensagem' => 'Boleto antigo cancelado, mas não há conta bancária ativa para emitir o novo.', 'linha_digitavel' => null];
            }

            $vencimento = $titulo->vencimento->greaterThan(now()) ? $titulo->vencimento : now();
            // Pelo Model do dono (PaymentGateway), não DB::table cru (catraca de acoplamento por
            // tabela). Cobranca não tem SoftDeletes: conta as mesmas linhas, e a chave de
            // idempotência "-rN" não muda.
            // SUPERADMIN: só o escopo de empresa da sessão sai; o business_id do título filtra
            // explicitamente (cobrança de outra empresa com o mesmo origem_id não conta — UC-FDEV-18).
            $emissoes = (int) Cobranca::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)
                ->where('origem_type', 'fin_titulo')->where('origem_id', $titulo->id)->count();
            $numero = (string) $titulo->getAttribute('numero');

            $resultado = $gateway->for($contaCore)->emitirBoleto(new EmitirCobrancaInput(
                businessId: $businessId,
                contactId: (int) ($titulo->getAttribute('cliente_id') ?? 0),
                valorCentavos: $aberto,
                vencimento: new \DateTimeImmutable($vencimento->toDateString()),
                descricao: $numero !== '' ? "Título {$numero}" : 'Cobrança',
                idempotencyKey: 'fintitulo-'.$titulo->id.'-r'.($emissoes + 1),
                origemType: 'fin_titulo',
                origemId: (int) $titulo->id,
                meta: [
                    'payer_name' => $titulo->cliente_descricao,
                    'payer_cpf_cnpj' => $meta['cliente_documento'] ?? null,
                    'payer_email' => $meta['cliente_email'] ?? null,
                ],
            ));

            $meta['boleto'] = [
                'linha_digitavel' => $resultado->linhaDigitavel,
                'codigo_barras' => $resultado->codigoBarras,
                'nosso_numero' => $resultado->nossoNumero,
                'cobranca_id' => $resultado->cobrancaId,
                'gateway' => $conta->credencialGateway()?->gateway_key,
                'emitido_em' => now()->toIso8601String(),
                'reemitido_de' => $antigo?->id,
            ];
            $titulo->metadata = $meta;
            $titulo->save();

            return ['ok' => true, 'mensagem' => 'Boleto reemitido com o valor novo.', 'linha_digitavel' => $resultado->linhaDigitavel];
        } catch (CredentialMisconfiguredException $e) {
            return ['ok' => false, 'mensagem' => 'Credencial do banco não configurada para boleto: '.$e->getMessage(), 'linha_digitavel' => null];
        } catch (DividaJaCobradaException|CobrancaJaPagaException $e) {
            return ['ok' => false, 'mensagem' => $e->getMessage(), 'linha_digitavel' => null];
        } catch (InvalidPayerException $e) {
            return ['ok' => false, 'mensagem' => 'Dados do cliente incompletos para o boleto: '.$e->getMessage(), 'linha_digitavel' => null];
        } catch (GatewayUnavailableException $e) {
            return ['ok' => false, 'mensagem' => 'O banco não respondeu agora. Tente de novo em instantes.', 'linha_digitavel' => null];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'mensagem' => 'Falha ao reemitir o boleto. Detalhe registrado no log.', 'linha_digitavel' => null];
        }
    }

    private function boletoPagavel(Titulo $titulo): ?Cobranca
    {
        if (! Schema::hasTable('cobrancas')) {
            return null;
        }
        $principalDaVenda = $titulo->getAttribute('origem') === 'venda'
            && ! empty($titulo->origem_id)
            && $titulo->parcela_numero === null;

        // SUPERADMIN: observer sem sessão — cobrança pelo business_id do título
        return Cobranca::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $titulo->business_id)
            ->where('tipo', 'boleto')
            ->whereIn('status', self::PAGAVEL)
            ->where(function ($q) use ($titulo, $principalDaVenda) {
                $q->where(fn ($q) => $q->where('origem_type', 'fin_titulo')->where('origem_id', (int) $titulo->id));
                if ($principalDaVenda) {
                    $q->orWhere(fn ($q) => $q->where('origem_type', 'sale')->where('origem_id', (int) $titulo->origem_id));
                }
            })
            ->orderByDesc('id')
            ->first();
    }
}
