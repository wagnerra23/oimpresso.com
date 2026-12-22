<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use App\Account;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\RecurringBilling\Models\Invoice;
use Throwable;

/**
 * US-RECURRINGBILLING-003 · o boleto da fatura recorrente.
 *
 * A fatura emite boleto pelo mesmo motor do resto do sistema: `PaymentGatewayContract::emitirBoleto`,
 * que grava a linha em `cobrancas` (PDF, linha digitável, nosso número) com `origem_type = invoice`.
 * Daí em diante nada é novo:
 *  - o envio ao cliente é o `EnviarCobrancaEmitidaAoCliente` do Financeiro (opção por empresa,
 *    US-RB-060) — por isso não existe `SendBoletoEmailJob` aqui;
 *  - o pagamento fecha a fatura pelo `MarcarFaturaPagaDaCobranca` (US-RB-057);
 *  - o cancelamento da fatura cancela no banco, porque a fatura passa a ter `gateway` + `gateway_ref`.
 *
 * VALOR (regra mestre): o boleto sai com o valor da fatura em centavos inteiros (`Centavos::de`
 * sobre o decimal em texto, sem float), menos a retenção congelada na fatura quando o cliente
 * retém (RetencaoDaFatura, decisão [W] 2026-12-18). Vencimento: o da fatura, ou hoje se ela já venceu.
 *
 * Idempotente: com boleto pagável (`emitida`/`vencida`) da fatura, devolve o existente e não fala
 * com o banco — o banco cobra tarifa por emissão. Fatura paga, cancelada ou estornada não emite.
 *
 * Desligado por padrão (`recurringbilling.boleto_da_fatura`). Ligar é decisão [W].
 *
 * Tier 0 (ADR 0093): fatura, conta e cobrança lidas com o `business_id` de quem chama.
 */
final class BoletoDaFatura
{
    private const PAGAVEL = ['emitida', 'vencida'];

    private const EMITE = ['open', 'overdue'];

    public function habilitado(): bool
    {
        return (bool) config('recurringbilling.boleto_da_fatura', false);
    }

    /**
     * Boleto pagável de cada fatura da lista, numa consulta só.
     *
     * @param  array<int>  $faturaIds
     * @return Collection<int, Cobranca> chave = id da fatura
     */
    public function pagaveis(int $businessId, array $faturaIds): Collection
    {
        if ($faturaIds === []) {
            return collect();
        }

        // SUPERADMIN: o business_id de quem chama filtra a busca explicitamente.
        return Cobranca::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('tipo', 'boleto')
            ->whereIn('status', self::PAGAVEL)
            ->where('origem_type', 'invoice')
            ->whereIn('origem_id', $faturaIds)
            ->orderBy('id')
            ->get()
            ->keyBy(fn (Cobranca $c) => (int) $c->origem_id); // o mais novo vence
    }

    /**
     * @return array{ok:bool, http_status:int, mensagem:string, emitido:bool, boleto_pdf_url:?string, linha_digitavel:?string}
     */
    public function emitir(int $businessId, int $faturaId): array
    {
        if (! $this->habilitado()) {
            return self::falha(403, 'Boleto da fatura desligado nesta instalação.');
        }

        // SUPERADMIN: o business_id da sessão é passado explicitamente e filtra a fatura.
        $fatura = Invoice::withoutGlobalScopes()->where('business_id', $businessId)->find($faturaId);
        if ($fatura === null) {
            return self::falha(404, 'Fatura não encontrada.');
        }
        if (! in_array($fatura->status, self::EMITE, true)) {
            return self::falha(422, 'Só fatura em aberto ou atrasada recebe boleto.');
        }

        $existente = $this->pagaveis($businessId, [$faturaId])->get($faturaId);
        if ($existente !== null) {
            return [
                'ok' => true, 'http_status' => 200, 'mensagem' => 'A fatura já tem boleto.', 'emitido' => false,
                'boleto_pdf_url' => $existente->boleto_pdf_url, 'linha_digitavel' => $existente->linha_digitavel,
            ];
        }

        $conta = $this->conta($businessId, $fatura);
        $contaCore = $conta === null ? null
            : Account::query()->where('business_id', $businessId)->find($conta->account_id);
        if ($contaCore === null) {
            return self::falha(422, 'Nenhuma conta bancária ativa para boleto nesta empresa.');
        }

        // Cliente que retém paga o líquido (decisão [W] 2026-12-18): bruto menos a retenção da fatura.
        $valorCentavos = RetencaoDaFatura::aCobrarCentavos((string) $fatura->getRawOriginal('valor'), $fatura->getRawOriginal('metadata'));
        if ($valorCentavos < 100) {
            return self::falha(422, 'Boleto exige valor de pelo menos 1,00.');
        }

        // Coluna crua: `vencimento` pode vir nula do banco, e o cast `date` esconde isso do tipo.
        $vencBanco = $fatura->getRawOriginal('vencimento');
        $vencimento = $vencBanco !== null && Carbon::parse((string) $vencBanco)->greaterThan(Carbon::today())
            ? Carbon::parse((string) $vencBanco)->toDateString()
            : Carbon::today()->toDateString();

        // SUPERADMIN: idem — conta só as emissões desta fatura nesta empresa (ids colidem entre empresas).
        $emissoes = Cobranca::withoutGlobalScopes()->where('business_id', $businessId)
            ->where('origem_type', 'invoice')->where('origem_id', $faturaId)->count();
        $numero = (string) $fatura->numero_documento;

        try {
            $resultado = app(PaymentGatewayContract::class)->for($contaCore)->emitirBoleto(new EmitirCobrancaInput(
                businessId: $businessId,
                contactId: (int) ($fatura->contact_id ?? 0),
                valorCentavos: $valorCentavos,
                vencimento: new \DateTimeImmutable($vencimento),
                descricao: $numero !== '' ? "Fatura {$numero}" : 'Fatura',
                idempotencyKey: 'rbinvoice-'.$faturaId.'-e'.($emissoes + 1),
                origemType: 'invoice',
                origemId: $faturaId,
                // A régua cobra depois do vencimento com este mesmo boleto; o texto padrão do Inter e do
                // CNAB manda não receber.
                instrucoesPagador: 'Pagável após o vencimento',
            ));
        } catch (CredentialMisconfiguredException $e) {
            return self::falha(422, 'Credencial do banco não configurada para boleto: '.$e->getMessage());
        } catch (InvalidPayerException $e) {
            return self::falha(422, 'Dados do cliente incompletos para o boleto: '.$e->getMessage());
        } catch (GatewayUnavailableException) {
            return self::falha(502, 'O banco não respondeu agora. Tente de novo em instantes.');
        } catch (Throwable $e) {
            report($e);

            return self::falha(500, 'Falha ao gerar o boleto. Detalhe registrado no log.');
        }

        // A fatura passa a apontar para a cobrança: o cancelamento dela cancela no banco.
        $fatura->forceFill([
            'gateway' => $conta->credencialGateway()?->gateway_key,
            'gateway_ref' => $resultado->gatewayExternalId,
        ])->save();

        return [
            'ok' => true, 'http_status' => 201, 'mensagem' => 'Boleto gerado.', 'emitido' => true,
            'boleto_pdf_url' => $resultado->boletoPdfUrl, 'linha_digitavel' => $resultado->linhaDigitavel,
        ];
    }

    /** A conta da fatura, se ela tiver uma ativa para boleto; senão a regra única do Financeiro. */
    private function conta(int $businessId, Invoice $fatura): ?ContaBancaria
    {
        if ($fatura->conta_bancaria_id) {
            // SUPERADMIN: só o escopo de sessão sai; o business_id explícito filtra (Tier 0).
            $propria = ContaBancaria::query()
                ->withoutGlobalScope(\Modules\Financeiro\Models\Concerns\BusinessScopeImpl::class)
                ->where('business_id', $businessId)
                ->where('ativo_para_boleto', true)
                ->find($fatura->conta_bancaria_id);
            if ($propria !== null) {
                return $propria;
            }
        }

        return ContaBancaria::paraBoleto($businessId);
    }

    /** @return array{ok:false, http_status:int, mensagem:string, emitido:false, boleto_pdf_url:null, linha_digitavel:null} */
    private static function falha(int $status, string $mensagem): array
    {
        return [
            'ok' => false, 'http_status' => $status, 'mensagem' => $mensagem, 'emitido' => false,
            'boleto_pdf_url' => null, 'linha_digitavel' => null,
        ];
    }
}
