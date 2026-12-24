<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Account;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\Recursos\AcrescimoDoAtraso;
use Modules\Financeiro\Services\Recursos\DivisaoDoRecebimento;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DividaJaCobradaException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Exceptions\PaymentGatewayException;
use Modules\RecurringBilling\Services\BoletoDaFatura;
use Throwable;

/**
 * Emite o boleto de um título a receber: a regra que era da tela da Visão Unificada, agora também do lote (US-FIN-101).
 * Uma dívida tem uma cobrança só: repetir o pedido devolve a que já existe.
 */
final class EmissaoDeBoletoDoTitulo
{
    /** @return array{ok: bool, mensagem: string} */
    public function emitir(Titulo $titulo, PaymentGatewayContract $gateway, ?int $contaId = null): array
    {
        $businessId = (int) $titulo->business_id;

        if ($titulo->getAttribute('tipo') !== 'receber') {
            return ['ok' => false, 'mensagem' => 'Boleto só pode ser gerado para título a receber.'];
        }
        if (in_array($titulo->status, ['quitado', 'cancelado'], true)) {
            return ['ok' => false, 'mensagem' => 'Título já '.$titulo->status.' — não gera boleto.'];
        }
        // UC-FBT-19: a cobrança que ficou com o valor antigo segue aberta no banco. Outra só depois de cancelar.
        $cobrancas = app(CobrancaAbertaDoTitulo::class);
        $antiga = $cobrancas->comValorAntigo($businessId, (int) $titulo->id);
        if ($antiga !== null) {
            return ['ok' => false, 'mensagem' => CobrancaAbertaDoTitulo::aviso($antiga)];
        }
        // A cobrança certa já existe, gerada na venda, na fatura ou pelo link do cliente: é ela que vale.
        $aberta = $cobrancas->abertas($businessId, (int) $titulo->id)->first();
        if ($aberta !== null) {
            return ['ok' => true, 'mensagem' => 'Boleto já emitido: '.($aberta->getAttribute('linha_digitavel')
                ?: 'a cobrança desta dívida está em Cobrança. Para trocar por outra, cancele antes.')];
        }
        // O boleto guardado que foi cancelado, ou pago por outro valor, não é "já emitido": sai do título, e a chave do novo é outra.
        if (app(BoletoPdfDosTitulos::class)->foraDeUso($businessId, [$titulo]) !== []) {
            $titulo->metadata = \Illuminate\Support\Arr::except((array) $titulo->metadata, ['boleto']);
        }

        // Idempotência leve: se já tem boleto emitido, devolve a linha digitável
        // (a idempotencyKey determinística abaixo também protege no gateway).
        $metadata = $titulo->metadata ?? [];
        if (! empty($metadata['boleto']['linha_digitavel'])) {
            return ['ok' => true, 'mensagem' => 'Boleto já emitido: '.$metadata['boleto']['linha_digitavel']];
        }

        // Mensalidade: com o boleto da fatura ligado, é ele que emite (líquido de quem retém, uma vez só).
        if ($titulo->getAttribute('origem') === 'recurring' && $titulo->origem_id
            && app(BoletoDaFatura::class)->habilitado()) {
            $r = app(BoletoDaFatura::class)->emitir($businessId, (int) $titulo->origem_id);

            return ['ok' => (bool) $r['ok'], 'mensagem' => rtrim($r['mensagem'].' '.($r['linha_digitavel'] ?? ''))];
        }

        // Conta ativa para boleto neste business, em qualquer banco (o driver vem da credencial).
        $conta = $contaId === null ? ContaBancaria::paraBoleto($businessId)
            : ContaBancaria::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)->where('ativo_para_boleto', true)->find($contaId); // SUPERADMIN: roda também em fila; a empresa filtra
        if (! $conta) {
            return ['ok' => false, 'mensagem' => 'Sem conta bancária ativa para boleto. Configure a credencial em /settings/payment-gateways.'];
        }

        $coreAccount = Account::query()->where('business_id', $businessId)->find($conta->account_id);
        if (! $coreAccount) {
            return ['ok' => false, 'mensagem' => 'Conta bancária core inválida (account_id).'];
        }

        // Vencimento nunca no passado — gateway exige >= hoje. Título atrasado
        // recai pra hoje, com multa e juros do atraso na empresa que ligou a função (US-FIN-099).
        // vencimento é cast 'date' (Carbon não-nulo). Atrasado → recai pra hoje.
        $vencCarbon = $titulo->vencimento->greaterThan(now())
            ? $titulo->vencimento
            : now();
        $vencimento = new \DateTimeImmutable($vencCarbon->toDateString());

        $valorCentavos = (int) round(((float) $titulo->valor_aberto) * 100);
        if ($valorCentavos < 100) {
            return ['ok' => false, 'mensagem' => 'Valor em aberto abaixo do mínimo de R$ 1,00 para boleto.'];
        }

        $atraso = app(RecursosDoFinanceiro::class)->ligado($businessId, 'acrescimos_na_segunda_via')
            ? app(AcrescimoDoAtraso::class)->calcular($businessId, $valorCentavos, $titulo->vencimento->toDateString())
            : ['total' => 0, 'dias' => 0];

        $numero = (string) $titulo->getAttribute('numero');
        $descricao = ($numero !== '' ? "Título {$numero}" : 'Cobrança')
            .($atraso['total'] > 0 ? ", com multa e juros de {$atraso['dias']} dia".($atraso['dias'] === 1 ? '' : 's').' de atraso' : '');

        $input = new EmitirCobrancaInput(
            businessId: $businessId,
            contactId: (int) ($titulo->getAttribute('cliente_id') ?? 0),
            valorCentavos: $valorCentavos + $atraso['total'],
            vencimento: $vencimento,
            descricao: $descricao,
            idempotencyKey: 'fintitulo-'.$titulo->id.$cobrancas->sufixoDaChave($businessId, (int) $titulo->id),
            origemType: 'fin_titulo',
            origemId: (int) $titulo->id,
            meta: [
                'payer_name'     => $titulo->cliente_descricao,
                'payer_cpf_cnpj' => $metadata['cliente_documento'] ?? null,
                'payer_email'    => $metadata['cliente_email'] ?? null,
            ] + DivisaoDoRecebimento::meta($businessId),
        );

        try {
            [$result, $conta] = $this->comReserva($gateway, $conta, $coreAccount, $input);
        } catch (CredentialMisconfiguredException $e) {
            // DriverNotSupportedException não chega aqui (Inter suporta boleto); se
            // chegar via for(), cai no catch Throwable abaixo. Catch específico
            // removido pra não regredir o ratchet PHPStan (dead catch).
            return ['ok' => false, 'mensagem' => 'Credencial do banco não configurada para boleto: '.$e->getMessage()];
        } catch (DividaJaCobradaException $e) {
            return ['ok' => false, 'mensagem' => $e->getMessage()];
        } catch (InvalidPayerException $e) {
            return ['ok' => false, 'mensagem' => 'Pagador inválido (CPF/CNPJ/endereço incompletos): '.$e->getMessage()];
        } catch (GatewayUnavailableException $e) {
            return ['ok' => false, 'mensagem' => 'Banco indisponível agora: '.$e->getMessage()];
        } catch (PaymentGatewayException | Throwable $e) {
            report($e);
            return ['ok' => false, 'mensagem' => 'Falha ao gerar boleto. Detalhe registrado no log.'];
        }

        if ($atraso['total'] > 0 && $result->cobrancaId) {
            // O que é acréscimo fica escrito na cobrança: pago o boleto, ele entra como juros, e não como sobra do cliente.
            \Modules\PaymentGateway\Models\Cobranca::query()->where('business_id', $businessId)->whereKey($result->cobrancaId)
                ->update(['acrescimo_centavos' => $atraso['total']]);
        }

        // Persiste a linha digitável/nosso número no título pra exibir no drawer.
        $titulo->metadata = array_merge($metadata, [
            'boleto' => [
                'linha_digitavel' => $result->linhaDigitavel,
                'codigo_barras'   => $result->codigoBarras,
                'nosso_numero'    => $result->nossoNumero,
                'cobranca_id'     => $result->cobrancaId,
                'gateway'         => $conta->credencialGateway()?->gateway_key,
                'emitido_em'      => now()->toIso8601String(),
            ],
        ]);
        $titulo->save();

        return ['ok' => true, 'mensagem' => 'Boleto gerado: '.($result->linhaDigitavel ?: $result->nossoNumero)];
    }

    /**
     * Emite pela conta da vez; se ela recusar, e a empresa ligou o banco de reserva, emite pela outra (US-FIN-102). Só
     * quando o banco disse não ou nem foi chamado: sem resposta, o boleto pode ter saído, e outro seria o segundo.
     *
     * @return array{0: CobrancaEmitidaResult, 1: ContaBancaria}
     */
    private function comReserva(PaymentGatewayContract $gateway, ContaBancaria $conta, Account $core, EmitirCobrancaInput $input): array
    {
        try {
            return [$gateway->for($core)->emitirBoleto($input), $conta];
        } catch (GatewayUnavailableException|CredentialMisconfiguredException $e) {
            $recursos = app(RecursosDoFinanceiro::class);
            $semRisco = $e instanceof CredentialMisconfiguredException || $e->recusado();
            $id = $recursos->ligado($input->businessId, 'banco_reserva') ? (int) ($recursos->opcoes($input->businessId, 'banco_reserva')['conta'] ?? 0) : 0;
            $reserva = ! $semRisco || $id === 0 || $id === (int) $conta->id ? null
                : ContaBancaria::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $input->businessId)->where('ativo_para_boleto', true)->find($id); // SUPERADMIN: roda também em fila; a empresa filtra
            $coreReserva = $reserva === null ? null : Account::query()->where('business_id', $input->businessId)->find($reserva->account_id);
            if ($reserva === null || $coreReserva === null) {
                throw $e;
            }

            return [$gateway->for($coreReserva)->emitirBoleto($input), $reserva];
        }
    }
}
