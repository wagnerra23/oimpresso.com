<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

use App\Contracts\Cobranca\CobrancaDoApp;
use App\Contracts\Cobranca\FalhaCobranca;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CobrancaJaPagaException;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DriverNotSupportedException;
use Modules\PaymentGateway\Exceptions\EmissaoSemRespostaException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\IdempotencyConflictException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Exceptions\PaymentGatewayException;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * Implementação do contrato do núcleo CobrancaDoApp (tela 15 do app das lojas): o mesmo caminho
 * de emissão da venda web (PaymentGatewayContract + ContaBancaria::padraoParaCobranca) e a mesma
 * reconciliação do webhook (ReconciliarCobrancaService::marcarPaga).
 *
 * O valor chega pronto do núcleo (saldo em aberto, decisão [W] 2026-10-02); aqui não se calcula
 * valor nenhum.
 *
 * - Se o provedor falhar, a linha `pending` que o serviço já criou vira `erro` — fora da lista do
 *   app e não conta como cobrança aberta.
 * - Cancelar recusa cobrança já paga (`nao_cancelavel`).
 *
 * Tier 0 (ADR 0093): o model Cobranca filtra pela sessão, que a API não tem — toda busca aqui
 * filtra o business_id recebido; cobrança de outra empresa = `nao_encontrado`.
 */
final class CobrancaDoAppGateway implements CobrancaDoApp
{
    public function __construct(
        private PaymentGatewayContract $gateway,
        private ReconciliarCobrancaService $reconciliar,
    ) {
    }

    public function emitir(int $businessId, array $dados): int
    {
        $conta = ContaBancaria::padraoParaCobranca($businessId);
        $account = $conta
            ? \App\Account::query()->where('business_id', $businessId)->find($conta->getAttribute('account_id'))
            : null;
        if (! $account) {
            throw new FalhaCobranca('sem_configuracao', 'Nenhuma conta com gateway de cobrança configurada.');
        }

        $chave = (string) Str::uuid();
        $input = new EmitirCobrancaInput(
            businessId: $businessId,
            contactId: (int) $dados['contact_id'],
            valorCentavos: (int) $dados['valor_centavos'],
            vencimento: new \DateTimeImmutable($dados['vencimento']),
            descricao: (string) $dados['descricao'],
            idempotencyKey: $chave,
            // UC-VLOJ-372: o Pix do caixa nasce antes da venda (`avulsa`, sem origem).
            origemType: $dados['origem_type'] ?? 'sale',
            origemId: isset($dados['origem_id']) ? (int) $dados['origem_id'] : null,
            meta: [
                'payer_name' => $dados['pagador']['nome'] ?? null,
                'payer_cpf_cnpj' => $dados['pagador']['documento'] ?? null,
                'payer_email' => $dados['pagador']['email'] ?? null,
                'origem' => 'app',
            ],
        );

        try {
            $gw = $this->gateway->for($account);
            $res = $dados['metodo'] === 'pix' ? $gw->emitirPix($input, ! empty($dados['imediato']) ? 'cob' : 'cobv') : $gw->emitirBoleto($input);
        } catch (CredentialMisconfiguredException | DriverNotSupportedException $e) {
            $this->marcarErro($businessId, $chave);
            throw new FalhaCobranca('sem_configuracao', 'O gateway de cobrança não está configurado para isso.', $e);
        } catch (EmissaoSemRespostaException $e) {
            throw new FalhaCobranca('ja_existe', $e->getMessage(), $e);
        } catch (GatewayUnavailableException $e) {
            // Boleto sem resposta segue `pending`: ele pode ter saído, e a próxima tentativa confere no banco.
            // O Pix sem resposta não chegou a ninguém: pode ser pedido de novo.
            if ($dados['metodo'] === 'pix') {
                $this->marcarErro($businessId, $chave);
            } elseif ($e->recusado()) {
                throw new FalhaCobranca('pagador_invalido', 'O banco recusou o boleto'
                    .($e->motivo !== null ? ': '.rtrim($e->motivo, '. ') : '').'. Corrija e gere de novo.', $e);
            }
            throw new FalhaCobranca('provedor_indisponivel', 'O banco não respondeu. Tente de novo em instantes.', $e);
        } catch (InvalidPayerException $e) {
            $this->marcarErro($businessId, $chave);
            throw new FalhaCobranca('pagador_invalido', 'O cadastro do cliente não serve para cobrança (documento ou endereço).', $e);
        } catch (IdempotencyConflictException $e) {
            throw new FalhaCobranca('ja_existe', 'Já existe uma cobrança para este documento.', $e);
        } catch (PaymentGatewayException $e) {
            $this->marcarErro($businessId, $chave);
            report($e);
            throw new FalhaCobranca('provedor_indisponivel', 'Não foi possível gerar a cobrança.', $e);
        }

        return (int) $res->cobrancaId;
    }

    /**
     * $incluirCancelada: o aviso do banco pergunta também pela cobrança cancelada, porque ela pode
     * ter sido paga (vira pendência no Financeiro). A consulta do app não muda.
     */
    public function consultar(int $businessId, int $cobrancaId, bool $incluirCancelada = false): void
    {
        $cobranca = $this->cobranca($businessId, $cobrancaId);
        $consultaveis = ['pending', 'emitida', 'vencida'];
        if ($incluirCancelada) {
            $consultaveis[] = 'cancelada';
        }
        if (! in_array($cobranca->getAttribute('status'), $consultaveis, true)) {
            return;
        }
        try {
            $st = $this->gateway->consultar($cobranca);
        } catch (PaymentGatewayException $e) {
            throw new FalhaCobranca('provedor_indisponivel', 'O banco não respondeu. Tente de novo em instantes.', $e);
        }
        if ($st->status === 'paga') {
            $this->reconciliar->marcarPaga(
                $cobranca,
                $businessId,
                (int) ($st->valorPagoCentavos ?? $cobranca->getAttribute('valor_centavos')),
                $st->pagaEm ?? new \DateTimeImmutable(),
                (string) ($st->formaPagamento ?? 'pix'),
            );
        }
    }

    /** @param string $canal por onde pediram o cancelamento (`app` ou `tela`): fica no log da cobrança */
    public function cancelar(int $businessId, int $cobrancaId, string $motivo = 'Cancelada pelo app', ?int $userId = null, string $canal = 'app'): void
    {
        $cobranca = $this->cobranca($businessId, $cobrancaId, true);
        if ($cobranca->getAttribute('status') === 'paga') {
            throw new FalhaCobranca('nao_cancelavel', 'Cobrança já paga não pode ser cancelada.');
        }
        if ($cobranca->getAttribute('status') === 'cancelada') {
            return;
        }
        try {
            $this->gateway->cancelar($cobranca, $motivo);
        } catch (CobrancaJaPagaException $e) {
            throw new FalhaCobranca('nao_cancelavel', 'Cobrança já paga não pode ser cancelada.', $e);
        } catch (EmissaoSemRespostaException $e) {
            throw new FalhaCobranca('provedor_indisponivel', 'Este pedido ainda está sem resposta do banco. Tente de novo em alguns minutos.', $e);
        } catch (PaymentGatewayException $e) {
            throw new FalhaCobranca('provedor_indisponivel', match (true) {
                $e instanceof GatewayUnavailableException && $e->recusado() => 'O banco recusou o cancelamento. A cobrança continua valendo.',
                $e->getCode() >= 400 && $e->getCode() < 500 => 'O banco não aceitou o pedido. A chave do banco pode ter mudado: confira no painel do banco.',
                default => 'O banco não respondeu. Tente de novo em instantes.',
            }, $e);
        }

        // Quem cancelou e por quê (UC-COB-15). O motivo é texto do usuário: fica no log da
        // cobrança, não no log da aplicação.
        activity('paymentgateway.cobranca')
            ->performedOn($cobranca)
            ->causedBy($userId !== null ? \App\User::query()->find($userId) : null)
            ->withProperties(['motivo' => $motivo, 'canal' => $canal])
            ->log($cobranca->getAttribute('status') === 'erro' ? 'conferida: não existe no banco' : 'cancelada'); // a empresa vem da cobrança (ActivityCauserKindObserver)
    }

    /** `$comSemResposta`: o cartão cujo pedido ficou sem resposta também se cancela, depois de conferido no banco. */
    private function cobranca(int $businessId, int $cobrancaId, bool $comSemResposta = false): Cobranca
    {
        $c = Cobranca::query()->withoutGlobalScopes() // SUPERADMIN: API sem sessão; business_id explícito abaixo.
            ->where('business_id', $businessId)
            ->find($cobrancaId);
        if (! $c || ($c->getAttribute('status') === 'erro' && ! ($comSemResposta && CobrancaVivaDaDivida::podeEstarViva($c)))) {
            throw new FalhaCobranca('nao_encontrado', 'Cobrança não encontrada.');
        }

        return $c;
    }

    /** Linha `pending` que o serviço criou antes de o provedor falhar vira `erro` (fora da lista). */
    private function marcarErro(int $businessId, string $chave): void
    {
        DB::table('cobrancas')
            ->where('business_id', $businessId)
            ->where('idempotency_key', $chave)
            ->where('status', 'pending')
            ->update(['status' => 'erro', 'updated_at' => now()]);
    }
}
