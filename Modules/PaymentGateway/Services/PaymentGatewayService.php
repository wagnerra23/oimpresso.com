<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

use App\Account;
use Illuminate\Container\Container;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateway\Contracts\CartaoNaPaginaDriver;
use Modules\PaymentGateway\Contracts\CobrancaRecorrenteDriver;
use Modules\PaymentGateway\Contracts\NegativacaoDriver;
use Modules\PaymentGateway\Contracts\PaymentDriverContract;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CardToken;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\CobrancaStatus;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\PaymentGateway\Exceptions\CobrancaJaPagaException;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DividaJaCobradaException;
use Modules\PaymentGateway\Exceptions\DriverNotSupportedException;
use Modules\PaymentGateway\Exceptions\EmissaoSemRespostaException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\IdempotencyConflictException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Exceptions\PaymentGatewayException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\CnabBoletoAdapter;
use Modules\PaymentGateway\Services\Cnab\Drivers\AilosCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\BBCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\BanrisulCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\BradescoCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\BtgCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\CaixaCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\CresolCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\InterCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\ItauCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\SantanderCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\SicoobCnabDriver;
use Modules\PaymentGateway\Services\Cnab\Drivers\SicrediCnabDriver;
use Modules\PaymentGateway\Services\Drivers\AsaasDriver;
use Modules\PaymentGateway\Services\Drivers\BBApiDriver;
use Modules\PaymentGateway\Services\Drivers\BcbPixDriver;
use Modules\PaymentGateway\Services\Drivers\C6Driver;
use Modules\PaymentGateway\Services\Drivers\CoraDriver;
use Modules\PaymentGateway\Services\Drivers\SicrediApiDriver;
use Modules\PaymentGateway\Services\Drivers\InterDriver;
use Modules\PaymentGateway\Services\Drivers\PagarmeDriver;
use Modules\PaymentGateway\Services\Drivers\SicoobApiDriver;

/**
 * Implementação do PaymentGatewayContract — coordena drivers + persistência.
 *
 * Onda 4a — ADR 0170. Só InterDriver bindado por enquanto.
 * Onda 4b/4c/4d amarra C6/Asaas/BcbPix.
 *
 * Multi-tenant Tier 0 — Cobranca usa HasBusinessScope (ADR 0093).
 * for(Account) resolve credential ativa pra business_id atual.
 */
class PaymentGatewayService implements PaymentGatewayContract
{
    private ?PaymentGatewayCredential $activeCredential = null;

    /**
     * Mapa gateway_key → FQCN do driver.
     *
     * Onda 4a: inter
     * Onda 4b: + c6, asaas
     * Onda 4d.1: + bcb_pix (PIX Automático regulado BCB)
     * Onda 4e: + pagarme (Pagar.me v5 — Stone group — boleto/pix_cob/card)
     * Onda 4f.cnab: + 11 CnabDrivers (ADR 0170-bancos-nativos-top5-drivers-separados v3 Wagner 2026-05-26)
     *               — Bradesco/Itaú/BB/Santander/Caixa/Sicoob/Ailos/Sicredi/Cresol/Banrisul/BTG
     *               todos file-based via lib eduardokum/laravel-boleto sobre fundação CnabBoletoAdapter
     *               PRs mergeados: #1589 #1590 #1592 #1606-#1613
     * Onda 4f.sicoob_api: + sicoob_api (US-FIN-044 — Wagner aprovou 2026-05-27 a pedido
     *               de Kamila/Larissa biz=4 ROTA LIVRE; REST v3 OAuth2+mTLS+webhook real-time)
     *               PR1 skeleton, PR2 OAuth2+emissão, PR3 mTLS, PR4 webhook, PR5 UI, PR6 docs.
     * Onda 5/6: pesapal (deprecated → remoção)
     */
    private const DRIVERS = [
        // API REST drivers
        'inter'      => InterDriver::class,
        'c6'         => C6Driver::class,
        'asaas'      => AsaasDriver::class,
        'bcb_pix'    => BcbPixDriver::class,
        'pagarme'    => PagarmeDriver::class,
        'sicoob_api' => SicoobApiDriver::class,
        // US-PG-014: BB pela API Cobrança v2 (decisão [W] 2026-11-18, "vai ser api").
        'bb_api'     => BBApiDriver::class,
        // Cora Integração Direta (mTLS, boleto v2 com Pix) — [W] 2026-12-15.
        'cora'       => CoraDriver::class,
        'sicredi_api' => SicrediApiDriver::class,

        // CNAB drivers (file-based — boleto registrado via remessa/retorno)
        // Onda 4f.cnab — clientes emitem boleto dia 1 sem esperar homologação Open API (14-45d)
        'bradesco_cnab'  => BradescoCnabDriver::class,
        'itau_cnab'      => ItauCnabDriver::class,
        'bb_cnab'        => BBCnabDriver::class,
        'santander_cnab' => SantanderCnabDriver::class,
        'caixa_cnab'     => CaixaCnabDriver::class,
        'sicoob_cnab'    => SicoobCnabDriver::class,
        'ailos_cnab'     => AilosCnabDriver::class,
        'sicredi_cnab'   => SicrediCnabDriver::class,
        'cresol_cnab'    => CresolCnabDriver::class,
        'banrisul_cnab'  => BanrisulCnabDriver::class,
        'btg_cnab'       => BtgCnabDriver::class,
        // Inter por arquivo, para quem não tem a API liberada — [W] 2026-12-24.
        'inter_cnab'     => InterCnabDriver::class,
    ];

    /**
     * Resolve credencial ativa pra um Account UPOS.
     *
     * Ordem de resolução (Wagner 2026-05-19 — UX em 1 tela só):
     *   1. CANON: payment_gateway_credentials.conta_bancaria_id = Account.id
     *      (capturada pelo wizard SheetNovoGateway step 3)
     *   2. LEGACY 1: fin_contas_bancarias.payment_gateway_credential_id
     *      (vínculo via tela Financeiro/Contas Bancárias — coexiste pra contas
     *      pré-Onda 5 sem perder dados)
     *   3. LEGACY 2: accounts.payment_gateway_credential_id (coluna pode não
     *      existir em prod — fallback defensivo, geralmente null)
     */
    public function for(Account $account): self
    {
        $credential = $this->resolveCredentialForAccount($account);

        if ($credential === null) {
            throw new CredentialMisconfiguredException(
                "Account #{$account->id} não tem credencial PaymentGateway ativa. " .
                "Cadastre em /settings/payment-gateways e vincule esta conta no step 3 do wizard."
            );
        }
        if (! $credential->ativo) {
            throw new CredentialMisconfiguredException(
                "Credential #{$credential->id} ({$credential->gateway_key}) está inativa"
            );
        }

        $this->activeCredential = $credential;

        return $this;
    }

    /**
     * Lookup canon Onda 5 → resolve credencial ATIVA pra Account em 3 níveis.
     * Retorna null se nenhum FK matchar.
     */
    private function resolveCredentialForAccount(Account $account): ?PaymentGatewayCredential
    {
        // 1. CANON: payment_gateway_credentials.conta_bancaria_id (wizard step 3)
        $credential = PaymentGatewayCredential::query()
            ->where('conta_bancaria_id', $account->id)
            ->where('ativo', true)
            ->orderByDesc('id')
            ->first();
        if ($credential !== null) {
            return $credential;
        }

        // 2. LEGACY 1: fin_contas_bancarias.payment_gateway_credential_id
        $credentialId = \DB::table('fin_contas_bancarias')
            ->where('account_id', $account->id)
            ->value('payment_gateway_credential_id');
        if ($credentialId !== null) {
            return PaymentGatewayCredential::query()->find($credentialId);
        }

        // 3. LEGACY 2: accounts.payment_gateway_credential_id (coluna talvez null/inexistente)
        $credentialId = $account->payment_gateway_credential_id ?? null;
        if ($credentialId !== null) {
            return PaymentGatewayCredential::query()->find($credentialId);
        }

        return null;
    }

    public function emitirBoleto(EmitirCobrancaInput $input): CobrancaEmitidaResult
    {
        // Pagador do cadastro do cliente, conferido ANTES de gravar a cobrança pending: sem
        // CPF/CNPJ e endereço o banco registraria um pagador inventado (PagadorDoBoleto).
        $input = PagadorDoBoleto::completar($input);
        PagadorDoBoleto::exigir($input, $this->driverFor($this->requireCredential()));

        return $this->emitir($input, 'boleto', function ($driver, $cred) use (&$input) {
            $input = $this->comJurosMultaDaCarteira($this->comDescontoPontualidade($input, $driver), $driver, $cred);

            return $driver->emitirBoleto($input, $cred);
        }, function () use (&$input) {
            return $input->desconto;
        });
    }

    /**
     * P-086 — leva o desconto de pontualidade do cliente ao boleto, quando o chamador não mandou
     * desconto e o driver sabe enviá-lo ao banco (Inter pela API; BB e demais CNAB pelo segmento P).
     * Outros drivers seguem sem desconto: gravar um desconto que o banco não conhece seria mentir.
     */
    private function comDescontoPontualidade(EmitirCobrancaInput $input, PaymentDriverContract $driver): EmitirCobrancaInput
    {
        if ($input->desconto !== [] || ! ($driver instanceof InterDriver || $driver instanceof CnabBoletoAdapter)) {
            return $input;
        }

        $desconto = DescontoPontualidade::calcular(
            $input->businessId,
            $input->contactId,
            $input->valorCentavos,
            $input->vencimento,
            $input->origemType,
            $input->origemId,
        );
        if ($desconto === []) {
            return $input;
        }

        return new EmitirCobrancaInput(
            businessId: $input->businessId,
            contactId: $input->contactId,
            valorCentavos: $input->valorCentavos,
            vencimento: $input->vencimento,
            descricao: $input->descricao,
            idempotencyKey: $input->idempotencyKey,
            origemType: $input->origemType,
            origemId: $input->origemId,
            multa: $input->multa,
            juros: $input->juros,
            desconto: $desconto,
            instrucoesPagador: $input->instrucoesPagador,
            callbackUrl: $input->callbackUrl,
            meta: $input->meta,
        );
    }

    /**
     * Juros e multa da carteira (`config_json` da credencial) vão ao boleto quando o chamador não
     * mandou os seus e o driver sabe enviá-los (Inter pela API; BB e demais CNAB pelos segmentos
     * P e R). Não mexe no desconto.
     */
    private function comJurosMultaDaCarteira(EmitirCobrancaInput $input, PaymentDriverContract $driver, object $cred): EmitirCobrancaInput
    {
        if (! ($driver instanceof InterDriver || $driver instanceof CnabBoletoAdapter)) {
            return $input;
        }
        $carteira = JurosMultaCarteira::daCarteira((array) ($cred->config_json ?? []));
        $juros = $input->juros !== [] ? $input->juros : $carteira['juros'];
        $multa = $input->multa !== [] ? $input->multa : $carteira['multa'];
        if ($juros === $input->juros && $multa === $input->multa) {
            return $input;
        }

        return new EmitirCobrancaInput(
            businessId: $input->businessId,
            contactId: $input->contactId,
            valorCentavos: $input->valorCentavos,
            vencimento: $input->vencimento,
            descricao: $input->descricao,
            idempotencyKey: $input->idempotencyKey,
            origemType: $input->origemType,
            origemId: $input->origemId,
            multa: $multa,
            juros: $juros,
            desconto: $input->desconto,
            instrucoesPagador: $input->instrucoesPagador,
            callbackUrl: $input->callbackUrl,
            meta: $input->meta,
        );
    }

    public function emitirPix(EmitirCobrancaInput $input, string $tipo = 'cob'): CobrancaEmitidaResult
    {
        $tipoMap = match ($tipo) {
            'cob'  => 'pix_cob',
            'cobv' => 'pix_cobv',
            default => throw new DriverNotSupportedException("Tipo PIX desconhecido: {$tipo}"),
        };

        return $this->emitir($input, $tipoMap, fn ($driver, $cred) => $driver->emitirPix($input, $cred, $tipo));
    }

    public function emitirPixAutomatico(EmitirCobrancaInput $input): CobrancaEmitidaResult
    {
        return $this->emitir($input, 'pix_recv', fn ($driver, $cred) => $driver->emitirPixAutomatico($input, $cred));
    }

    /**
     * Cobrança de UM ciclo de uma recorrência Pix Automático já aprovada (US-RB-021). Mesmo
     * pipeline das outras emissões (idempotência + linha em `cobrancas`); só drivers que
     * implementam `CobrancaRecorrenteDriver` (hoje o BcbPix) fazem.
     */
    public function emitirCobrancaRecorrente(EmitirCobrancaInput $input, string $idRec): CobrancaEmitidaResult
    {
        return $this->emitir($input, 'pix_recv', function ($driver, $cred) use ($input, $idRec) {
            if (! $driver instanceof CobrancaRecorrenteDriver) {
                throw new DriverNotSupportedException("Gateway '{$cred->gateway_key}' não emite cobrança recorrente do Pix Automático");
            }

            return $driver->emitirCobrancaRecorrente($input, $cred, $idRec);
        });
    }

    /**
     * Usa uma credencial já resolvida (job sem Account — o motor de assinatura acha a credencial
     * `bcb_pix` ativa do business). Mesmas checagens do `for()`.
     */
    public function comCredencial(PaymentGatewayCredential $credential): self
    {
        if (! $credential->ativo) {
            throw new CredentialMisconfiguredException(
                "Credential #{$credential->id} ({$credential->gateway_key}) está inativa"
            );
        }
        $this->activeCredential = $credential;

        return $this;
    }

    public function cobrarCartao(EmitirCobrancaInput $input, CardToken $token): CobrancaEmitidaResult
    {
        return $this->emitir($input, 'card', fn ($driver, $cred) => $driver->cobrarCartao($input, $cred, $token));
    }

    /**
     * Cartão pela página do provedor, em até `$parcelas` vezes (US-FIN-107). O cartão é digitado lá. Sem resposta, a cobrança fica
     * em `erro` e pode ser pedida de novo: o driver procura pela mesma referência antes de criar outra.
     */
    public function cobrarCartaoNaPagina(EmitirCobrancaInput $input, int $parcelas): CobrancaEmitidaResult
    {
        $input = PagadorDoBoleto::completar($input);
        // O pedido que morreu no meio não prende a dívida: pedir de novo confere no provedor antes de criar.
        Cobranca::query()->where('business_id', $input->businessId)->where('idempotency_key', $input->idempotencyKey)->where('status', 'pending')->whereNull('gateway_external_id')
            ->where('updated_at', '<=', now()->subMinutes(CobrancaVivaDaDivida::MINUTOS_DO_PEDIDO))->update(['status' => 'erro', 'payload_gateway' => json_encode(['sem_resposta' => true])]);
        try {
            return $this->emitir($input, 'card', function ($driver, $cred) use ($input, $parcelas) {
                if (! $driver instanceof CartaoNaPaginaDriver) {
                    throw new DriverNotSupportedException("Gateway '{$cred->gateway_key}' não tem página de cartão");
                }

                return self::ouvir(fn () => $driver->cobrarCartaoNaPagina($input, $cred, $parcelas));
            }, null, true);
        } catch (UniqueConstraintViolationException) {
            // Duas pessoas no mesmo instante: a chave é uma por dívida, e a outra chegou antes.
            throw new DividaJaCobradaException(Cobranca::query()->where('business_id', $input->businessId)->where('idempotency_key', $input->idempotencyKey)->firstOrFail());
        } catch (EmissaoSemRespostaException $e) {
            throw $e;
        } catch (GatewayUnavailableException $e) {
            // Recusada já virou `erro`. Sem resposta, ela pode existir lá: fica marcada, e nenhuma outra sai sem conferir.
            Cobranca::query()->where('business_id', $input->businessId)->where('idempotency_key', $input->idempotencyKey)
                ->where('status', 'pending')->update(['status' => 'erro', 'payload_gateway' => json_encode(['sem_resposta' => true])]);
            throw $e;
        }
    }

    /**
     * O pedido de cartão ficou sem resposta: a cobrança existe no provedor? Existindo, passa a valer aqui, com o código, as vezes
     * e o valor de lá. Verdadeiro = existe. Ainda sendo pedida, ou sem resposta outra vez, lança: na dúvida nada novo sai.
     */
    public function conferirCartaoSemResposta(Cobranca $cobranca): bool
    {
        if ($cobranca->status === 'pending' && $cobranca->updated_at?->gt(now()->subMinutes(CobrancaVivaDaDivida::MINUTOS_DO_PEDIDO))) {
            throw new EmissaoSemRespostaException($cobranca);
        }
        // Pergunta a quem recebeu o pedido, e não ao banco que vai emitir agora: o Inter não sabe de uma página do Asaas.
        $cred = PaymentGatewayCredential::withoutGlobalScopes()->where('business_id', $cobranca->business_id)->find($cobranca->payment_gateway_credential_id); // SUPERADMIN: idem; empresa da cobrança.
        if ($cred === null) {
            throw new EmissaoSemRespostaException($cobranca, false);
        }
        $driver = $this->driverFor($cred);
        if (! $driver instanceof CartaoNaPaginaDriver) {
            return false;
        }
        $la = self::ouvir(fn () => $driver->cobrancaNaPagina((string) $cobranca->idempotency_key, $cred));
        // Só quem ainda está sem código: o pedido que respondeu neste meio tempo já se resolveu.
        $minha = Cobranca::query()->withoutGlobalScopes()->where('business_id', $cobranca->business_id)->whereKey($cobranca->getKey()) // SUPERADMIN: também roda na fila do aviso.
            ->whereNull('gateway_external_id')->whereIn('status', ['pending', 'erro']);
        if ($la === null) {
            $minha->update(['status' => 'erro', 'payload_gateway' => null]);

            return false;
        }
        $minha->update(['status' => 'emitida', 'gateway_external_id' => $la->gatewayExternalId, 'nosso_numero' => $la->nossoNumero, 'boleto_pdf_url' => $la->boletoPdfUrl,
            'valor_centavos' => $la->payloadGateway['total_centavos'], 'payload_gateway' => json_encode($la->payloadGateway)]);

        return true;
    }

    /** Nenhuma cobrança sai enquanto um pedido de cartão da mesma dívida pode estar vivo no provedor (US-FIN-107). */
    private function conferirCartoes(EmitirCobrancaInput $input): void
    {
        foreach (Container::getInstance()->make(CobrancaVivaDaDivida::class)->cartoesSemResposta($input->businessId, $input->origemType, $input->origemId) as $c) {
            if ($c->idempotency_key !== $input->idempotencyKey && $this->conferirCartaoSemResposta($c)) {
                throw new DividaJaCobradaException($c->refresh());
            }
        }
        $viva = Container::getInstance()->make(CobrancaVivaDaDivida::class)->cartaoVivo($input->businessId, $input->origemType, $input->origemId);
        if ($viva !== null && $viva->idempotency_key !== $input->idempotencyKey) {
            throw new DividaJaCobradaException($viva);
        }
    }

    /** Cartão e boleto pedidos juntos, por telas diferentes: cada um grava o seu e olha o do outro antes de falar com o banco. */
    private function recuarSeHaOutra(Cobranca $minha, EmitirCobrancaInput $input, bool $cartao): void
    {
        $outra = Container::getInstance()->make(CobrancaVivaDaDivida::class)->pedidaJunto($minha, $input->origemType, $input->origemId, $cartao);
        if ($outra !== null) {
            $minha->update(['status' => 'erro']);
            throw new DividaJaCobradaException($outra);
        }
    }

    /** O código da negativação que vale para a cobrança, ou null. */
    public function negativacaoViva(Cobranca $cobranca): ?string
    {
        $cred = $this->credentialForCobranca($cobranca);

        return self::ouvir(fn () => $this->queNegativa($cred)->negativacaoViva($cobranca, $cred));
    }

    /** @param array<string, string> $devedor @return string o código do pedido (US-FIN-107) */
    public function negativar(Cobranca $cobranca, array $devedor): string
    {
        $cred = $this->credentialForCobranca($cobranca);

        return self::ouvir(fn () => $this->queNegativa($cred)->negativar($cobranca, $cred, $devedor));
    }

    public function retirarNegativacao(Cobranca $cobranca, string $codigo): void
    {
        $cred = $this->credentialForCobranca($cobranca);
        self::ouvir(fn () => $this->queNegativa($cred)->retirarNegativacao($codigo, $cred));
    }

    /**
     * A conexão que caiu conta como provedor sem resposta, e não como erro do sistema.
     *
     * @template T
     *
     * @param  callable(): T  $pedido
     * @return T
     */
    private static function ouvir(callable $pedido): mixed
    {
        try {
            return $pedido();
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new GatewayUnavailableException('O provedor não respondeu', 0, $e);
        }
    }

    private function queNegativa(PaymentGatewayCredential $cred): NegativacaoDriver
    {
        $driver = $this->driverFor($cred);

        return $driver instanceof NegativacaoDriver ? $driver : throw new DriverNotSupportedException("Gateway '{$cred->gateway_key}' não negativa por aqui");
    }

    /**
     * Cobrança paga não se cancela (US-FIN-116): pergunta ao banco antes, porque o aviso dele pode atrasar. É o único
     * caminho até o driver, então vale para toda porta (app, rotina, mensalidade, venda cancelada, valor atualizado).
     *
     * @throws CobrancaJaPagaException o cliente já pagou: nada é pedido ao banco nem gravado
     */
    public function cancelar(object $cobranca, string $motivo): void
    {
        if ($cobranca instanceof Cobranca && CobrancaVivaDaDivida::podeEstarViva($cobranca)) { // cartão sem resposta: só se cancela o que existe lá
            if (! $this->conferirCartaoSemResposta($cobranca)) {
                $cobranca->refresh();

                return;
            }
            $cobranca->refresh();
        }
        $cred = $this->credentialForCobranca($cobranca);
        $driver = $this->driverFor($cred);

        $noBanco = $this->situacaoNoBanco($driver, $cobranca, $cred);
        if ($noBanco === 'paga') {
            throw new CobrancaJaPagaException();
        }
        // Já cancelada lá: o cliente não tem o que pagar, e não se pede de novo.
        if ($noBanco !== 'cancelada') {
            try {
                self::ouvir(fn () => $driver->cancelar($cobranca, $cred, $motivo));
            } catch (GatewayUnavailableException $e) {
                throw $this->pagouEnquantoCancelava($driver, $cobranca, $cred) ? new CobrancaJaPagaException($e) : $e;
            }
        }

        if ($cobranca instanceof Cobranca) {
            $this->gravarCancelada($cobranca);
        }
    }

    /** O banco por arquivo não responde na hora e devolve null. Se ele não respondeu, lança: na dúvida, não cancela. */
    private function situacaoNoBanco(PaymentDriverContract $driver, object $cobranca, PaymentGatewayCredential $cred): ?string
    {
        try {
            return self::ouvir(fn () => $driver->consultar($cobranca, $cred))->status;
        } catch (DriverNotSupportedException) {
            return null;
        } catch (GatewayUnavailableException $e) {
            // Não achada lá: quem decide é o cancelamento, que só solta a cobrança se o banco confirmar que ela não existe.
            return $e->getCode() === 404 ? null : throw $e;
        }
    }

    private function pagouEnquantoCancelava(PaymentDriverContract $driver, object $cobranca, PaymentGatewayCredential $cred): bool
    {
        try {
            return $this->situacaoNoBanco($driver, $cobranca, $cred) === 'paga';
        } catch (PaymentGatewayException) {
            return false; // sem resposta de novo: vale o erro do cancelamento
        }
    }

    /** O aviso de pagamento pode ter entrado durante o pedido: relê a linha com trava, e `paga` nunca vira `cancelada`. */
    private function gravarCancelada(Cobranca $cobranca): void
    {
        DB::transaction(function () use ($cobranca): void {
            // SUPERADMIN: roda também em job sem sessão; a empresa da própria cobrança filtra.
            $agora = Cobranca::withoutGlobalScopes()->where('business_id', $cobranca->getAttribute('business_id'))
                ->whereKey($cobranca->getKey())->lockForUpdate()->first();
            if ($agora?->getAttribute('status') === 'paga') {
                $cobranca->setRawAttributes($agora->getAttributes(), true);
                throw new CobrancaJaPagaException();
            }
            $cobranca->update(['status' => 'cancelada']);
        });
    }

    public function refund(object $cobranca, ?int $valorCentavos, string $motivo): void
    {
        $cred = $this->credentialForCobranca($cobranca);
        $driver = $this->driverFor($cred);
        $driver->refund($cobranca, $cred, $valorCentavos, $motivo);
    }

    public function consultar(object $cobranca): CobrancaStatus
    {
        $cred = $this->credentialForCobranca($cobranca);
        $driver = $this->driverFor($cred);

        return $driver->consultar($cobranca, $cred);
    }

    // ─── helpers ─────────────────────────────────────────────────────────

    /**
     * Pipeline canônica de emissão:
     *   1. Idempotência: já existe Cobranca paga/emitida com mesma key? retorna ela.
     *   2. Cria Cobranca em status 'pending'
     *   3. Delega driver
     *   4. Atualiza Cobranca com artefatos retornados
     */
    private function emitir(EmitirCobrancaInput $input, string $tipo, callable $driverCall, ?callable $descontoEnviado = null, bool $driverConfere = false): CobrancaEmitidaResult
    {
        $cred = $this->requireCredential();
        $driver = $this->driverFor($cred);

        // 1. Idempotência
        $existing = Cobranca::query()
            ->where('business_id', $input->businessId)
            ->where('idempotency_key', $input->idempotencyKey)
            ->first();

        if ($existing !== null) {
            if (in_array($existing->status, ['paga', 'cancelada'], true)) {
                throw new IdempotencyConflictException(
                    "Cobranca {$existing->id} com idempotency_key={$input->idempotencyKey} já está em status terminal ({$existing->status})"
                );
            }

            // Emitida ou vencida: o cliente já tem. O boleto que o banco recusou, ou não respondeu, não é
            // "já emitido": ver saiuNoBanco().
            $podeNaoTerSaido = $existing->status === 'erro' || ($existing->status === 'pending' && ! $existing->gateway_external_id);
            if (($tipo !== 'boleto' && ! $driverConfere) || ! $podeNaoTerSaido) {
                return $this->resultFromExisting($existing);
            }
            if ($tipo === 'boleto' && $this->saiuNoBanco($existing)) {
                return $this->resultFromExisting($existing->refresh());
            }
        }

        // A dívida já cobrada por outra tela (venda × título × fatura) não ganha uma segunda cobrança.
        // Fica aqui para valer em toda porta que emite, e antes de gravar ou falar com o banco.
        $viva = Container::getInstance()->make(CobrancaVivaDaDivida::class)
            ->comOutroNome($input->businessId, $input->origemType, $input->origemId);
        if ($viva !== null) {
            throw new DividaJaCobradaException($viva);
        }
        $this->conferirCartoes($input);
        if ($tipo === 'boleto' || $driverConfere) {
            $this->conferirSemResposta($input);
        }

        // 2. Cria pending (ou reabre a que o banco recusou, com os dados de agora)
        $dados = [
            'business_id'                   => $input->businessId,
            'payment_gateway_credential_id' => $cred->id,
            'tipo'                          => $tipo,
            'status'                        => 'pending',
            'valor_centavos'                => $input->valorCentavos,
            'vencimento'                    => $input->vencimento,
            'contact_id'                    => $input->contactId,
            'payer_cpf_cnpj'                => $input->meta['payer_cpf_cnpj'] ?? null,
            'payer_name'                    => $input->meta['payer_name'] ?? null,
            'payer_email'                   => $input->meta['payer_email'] ?? null,
            'descricao'                     => $input->descricao,
            'idempotency_key'                => $input->idempotencyKey,
            'origem_type'                   => $input->origemType,
            'origem_id'                     => $input->origemId,
        ];
        $cobranca = $existing === null ? Cobranca::query()->create($dados) : $this->reabrir($existing, $dados);
        $this->recuarSeHaOutra($cobranca, $input, $driverConfere);

        // 3. Driver
        try {
            $result = $driverCall($driver, $cred);
        } catch (GatewayUnavailableException $e) {
            // O banco leu e disse não: nada foi criado lá, e a próxima tentativa pode falar com ele de novo.
            // Sem resposta, a cobrança segue `pending`.
            if ($e->recusado()) {
                $cobranca->update(['status' => 'erro', 'payload_gateway' => ['recusa' => [
                    'http' => $e->getCode(), 'motivo' => $e->motivo, 'em' => now()->toIso8601String(),
                ]]]);
            }
            throw $e;
        } catch (CredentialMisconfiguredException | DriverNotSupportedException | InvalidPayerException $e) {
            // Nem chegou ao banco: falta acesso, ou dado do pagador.
            $cobranca->update(['status' => 'erro']);
            throw $e;
        }

        // 4. Atualiza com artefatos
        $cobranca->update(($driverConfere ? ['valor_centavos' => $result->payloadGateway['total_centavos'] ?? $input->valorCentavos] : []) + [
            'status'              => 'emitida',
            'gateway_external_id' => $result->gatewayExternalId,
            'linha_digitavel'     => $result->linhaDigitavel,
            'codigo_barras'       => $result->codigoBarras,
            'pix_emv'             => $result->pixEmv,
            'pix_qr_code_path'    => $result->pixQrCodePath,
            'boleto_pdf_url'      => $result->boletoPdfUrl,
            'nosso_numero'        => $result->nossoNumero,
            // P-086: o desconto que foi ao banco fica gravado na cobrança; a baixa lê daqui.
            'payload_gateway'     => ($desconto = $descontoEnviado ? $descontoEnviado() : []) !== []
                ? array_merge($result->payloadGateway ?? [], ['desconto_pontualidade' => $desconto])
                : $result->payloadGateway,
        ]);

        // US-RB-060: avisa quem quiser saber que há cobrança nova (o Financeiro manda ao cliente, se a
        // empresa ligou). Só na emissão nova — o caminho idempotente acima devolve a existente sem evento.
        event(new CobrancaEmitida(
            cobrancaId: (int) $cobranca->getKey(),
            businessId: $input->businessId,
            tipo: $tipo,
            valorCentavos: $input->valorCentavos,
            vencimento: $input->vencimento,
            occurredAt: new \DateTimeImmutable(),
            origemType: $input->origemType,
            origemId: $input->origemId,
        ));

        // Retorna result com cobrancaId real (driver retornou 0).
        return new CobrancaEmitidaResult(
            cobrancaId: $cobranca->id,
            gatewayExternalId: $result->gatewayExternalId,
            tipo: $result->tipo,
            emitidaEm: $result->emitidaEm,
            linhaDigitavel: $result->linhaDigitavel,
            codigoBarras: $result->codigoBarras,
            pixEmv: $result->pixEmv,
            pixQrCodePath: $result->pixQrCodePath,
            boletoPdfUrl: $result->boletoPdfUrl,
            nossoNumero: $result->nossoNumero,
            payloadGateway: $result->payloadGateway,
        );
    }

    /**
     * O pedido anterior com esta mesma chave. Verdadeiro = o banco tinha o boleto, e ele foi adotado.
     * Falso = com certeza não saiu, pode pedir de novo. Na dúvida, lança: nada é emitido.
     */
    private function saiuNoBanco(Cobranca $anterior): bool
    {
        if ($anterior->status === 'erro') {
            return false;
        }

        return match ((new ConferirEmissaoPendente($this))->conferir((int) $anterior->business_id, (int) $anterior->getKey())) {
            ConferirEmissaoPendente::CONFIRMADA => true,
            ConferirEmissaoPendente::NAO_SAIU => false,
            ConferirEmissaoPendente::CANCELADA => throw new IdempotencyConflictException(
                "A cobrança #{$anterior->getKey()} foi cancelada no banco. Gere de novo para emitir outra."
            ),
            ConferirEmissaoPendente::SEM_CONSULTA => throw new EmissaoSemRespostaException($anterior, false),
            default => throw new EmissaoSemRespostaException($anterior),
        };
    }

    /**
     * Pedido de boleto da mesma dívida, com outra chave ou outro nome (venda × título), que ficou sem
     * resposta. A mensalidade fica de fora: o BoletoDaFatura já conferiu a dela antes de chegar aqui.
     */
    private function conferirSemResposta(EmitirCobrancaInput $input): void
    {
        if ($input->origemType === 'invoice') {
            return;
        }
        $semResposta = Container::getInstance()->make(CobrancaVivaDaDivida::class)
            ->boletosSemResposta($input->businessId, $input->origemType, $input->origemId);
        foreach ($semResposta as $anterior) {
            if ($anterior->idempotency_key !== $input->idempotencyKey && $this->saiuNoBanco($anterior)) {
                throw new DividaJaCobradaException($anterior->refresh());
            }
        }
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function reabrir(Cobranca $recusada, array $dados): Cobranca
    {
        // Dois cliques: só um leva a linha de `erro` para `pending`. `created_at` é a hora deste pedido.
        $minha = Cobranca::query()->where('business_id', $recusada->business_id)->whereKey($recusada->getKey())
            ->where('status', 'erro')->update(['status' => 'pending', 'created_at' => now()]);
        if ($minha === 0) {
            throw new EmissaoSemRespostaException($recusada);
        }
        $recusada->refresh()->update($dados + ['gateway_external_id' => null, 'nosso_numero' => null, 'payload_gateway' => null]);

        return $recusada;
    }

    private function resultFromExisting(Cobranca $existing): CobrancaEmitidaResult
    {
        return new CobrancaEmitidaResult(
            cobrancaId: $existing->id,
            gatewayExternalId: (string) $existing->gateway_external_id,
            tipo: $existing->tipo,
            emitidaEm: $existing->updated_at?->toDateTimeImmutable() ?? new \DateTimeImmutable(),
            linhaDigitavel: $existing->linha_digitavel,
            codigoBarras: $existing->codigo_barras,
            pixEmv: $existing->pix_emv,
            pixQrCodePath: $existing->pix_qr_code_path,
            boletoPdfUrl: $existing->boleto_pdf_url,
            nossoNumero: $existing->nosso_numero,
            payloadGateway: $existing->payload_gateway ?? [],
        );
    }

    private function credentialForCobranca(object $cobranca): PaymentGatewayCredential
    {
        if ($this->activeCredential !== null) {
            return $this->activeCredential;
        }

        if ($cobranca instanceof Cobranca && $cobranca->payment_gateway_credential_id) {
            $cred = PaymentGatewayCredential::query()->find($cobranca->payment_gateway_credential_id);
            if ($cred !== null) {
                return $cred;
            }
        }

        throw new CredentialMisconfiguredException(
            'Sem credential ativa — chame ->for($account) antes ou cobranca precisa ter payment_gateway_credential_id'
        );
    }

    private function requireCredential(): PaymentGatewayCredential
    {
        if ($this->activeCredential === null) {
            throw new CredentialMisconfiguredException(
                'Sem credential ativa — chame ->for($account) antes de emitir'
            );
        }

        return $this->activeCredential;
    }

    private function driverFor(PaymentGatewayCredential $cred): PaymentDriverContract
    {
        $key = $cred->gateway_key;
        $class = self::DRIVERS[$key] ?? null;

        if ($class === null) {
            throw new DriverNotSupportedException(
                "Driver pra gateway_key='{$key}' não disponível nesta onda. " .
                "Onda 4a só Inter; C6/Asaas/BCB-Pix chegam nas próximas."
            );
        }

        return Container::getInstance()->make($class);
    }

    /**
     * Resolve uma instância de driver direto pela gateway_key (sem credencial).
     *
     * Usado pelo linkage de webhook (CobrancaWebhookResolver) onde só temos a
     * gateway_key da linha de gateway_webhook_events. Diferente de driverFor():
     * retorna null pra gateway desconhecida em vez de lançar — no contexto de
     * webhook/cron um driver ausente significa "não dá pra linkar" (fica órfão),
     * NÃO um erro fatal que derruba a ingestão do webhook.
     */
    public function driverForKey(string $gatewayKey): ?PaymentDriverContract
    {
        $class = self::DRIVERS[$gatewayKey] ?? null;

        if ($class === null) {
            return null;
        }

        return Container::getInstance()->make($class);
    }
}
