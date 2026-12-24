<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Cnab\Drivers;

use Eduardokum\LaravelBoleto\Boleto\Banco\Inter as InterBoleto;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\Cnab\CnabBoletoAdapter;
use Modules\PaymentGateway\Services\Cnab\Inter\BoletoInterPorArquivo;
use Modules\PaymentGateway\Services\Cnab\Inter\InterRemessa400;

/**
 * Banco Inter por arquivo (CNAB 400, carteira 112), para quem não tem a API do banco liberada.
 *
 * Difere dos outros bancos por arquivo em dois pontos:
 *  - o nosso número é do banco. `emitirBoleto` só separa a cobrança para o próximo arquivo; linha digitável,
 *    código de barras e PDF nascem quando o retorno é lido ({@see \Modules\PaymentGateway\Services\Cnab\Inter\InterRetorno});
 *  - o arquivo é um só, com o lote ({@see \Modules\PaymentGateway\Services\Cnab\Inter\InterLoteRemessa}).
 *
 * Nada aqui fala com o banco: quem envia o arquivo é a pessoa, no Internet Banking.
 */
final class InterCnabDriver extends CnabBoletoAdapter
{
    public function key(): string
    {
        return BoletoInterPorArquivo::GATEWAY;
    }

    protected function getBoletoClass(): string
    {
        return InterBoleto::class;
    }

    protected function getLayoutVersion(): int
    {
        return 400;
    }

    /** @return array<int, string> */
    protected function camposObrigatoriosCnab(): array
    {
        return ['conta', 'conta_dv', 'cedente_nome', 'cedente_documento'];
    }

    public function emitirBoleto(EmitirCobrancaInput $input, object $cred): CobrancaEmitidaResult
    {
        $this->assertCredential($cred);
        if ($input->valorCentavos < InterRemessa400::VALOR_MINIMO_CENTAVOS) {
            throw new GatewayUnavailableException('Boleto abaixo do mínimo do Inter', 422, null, 'o Inter não aceita boleto de menos de R$ 2,50');
        }
        $meta = $input->meta;
        $config = $cred->config_json ?? [];

        return new CobrancaEmitidaResult(
            cobrancaId: 0, // setado pelo PaymentGatewayService após persistência
            gatewayExternalId: BoletoInterPorArquivo::controle($input->businessId, $input->idempotencyKey),
            tipo: 'boleto',
            emitidaEm: new \DateTimeImmutable(),
            payloadGateway: [
                'gateway_key' => $this->key(),
                'layout' => $this->getLayoutVersion(),
                'arquivo_situacao' => BoletoInterPorArquivo::A_ENVIAR,
                // O que foi combinado na emissão vai ao banco, mesmo que o cadastro mude até o arquivo sair.
                'arquivo_dados' => [
                    'endereco' => (string) ($meta['payer_address'] ?? ''),
                    'cidade' => (string) ($meta['payer_city'] ?? ''),
                    'uf' => (string) ($meta['payer_uf'] ?? ''),
                    'cep' => (string) ($meta['payer_cep'] ?? ''),
                    'juros' => (float) ($input->juros['percentual'] ?? 0),
                    'multa' => (float) ($input->multa['percentual'] ?? 0),
                    'desconto_centavos' => (int) ($input->desconto['valor_centavos'] ?? 0),
                    'desconto_ate' => $input->desconto['data_limite'] ?? null,
                    'dias_limite' => (int) ($config['dias_limite'] ?? InterRemessa400::DIAS_LIMITE_MAXIMO),
                    'mensagem' => trim($input->descricao.($input->instrucoesPagador !== null ? '. '.$input->instrucoesPagador : '')),
                ],
            ],
        );
    }

    /**
     * Antes de ir no arquivo, o cancelamento só tira a cobrança da fila. Depois do retorno, o pedido de baixa
     * vai no próximo arquivo. Entre os dois não há como: o pedido exige o nosso número, que ainda não voltou.
     */
    public function cancelar(object $cobranca, object $cred, string $motivo): void
    {
        $this->assertCredential($cred);
        // SUPERADMIN: também chamado por job sem sessão; a empresa é a da credencial.
        $linha = Cobranca::withoutGlobalScopes()
            ->where('business_id', $cred->business_id)
            ->where('payment_gateway_credential_id', $cred->id)
            ->where('gateway_external_id', (string) ($cobranca->gateway_external_id ?? ''))
            ->first();
        if ($linha === null) {
            throw new GatewayUnavailableException('Boleto do Inter por arquivo não encontrado nesta conta.', 422, null, 'o boleto não foi encontrado nesta conta');
        }

        $nova = match (BoletoInterPorArquivo::situacao($linha)) {
            BoletoInterPorArquivo::A_ENVIAR => BoletoInterPorArquivo::NAO_ENVIAR,
            BoletoInterPorArquivo::REGISTRADO, BoletoInterPorArquivo::BAIXA_RECUSADA => BoletoInterPorArquivo::BAIXA_A_ENVIAR,
            BoletoInterPorArquivo::NO_ARQUIVO => throw new GatewayUnavailableException(
                'Boleto do Inter enviado e ainda sem retorno.', 422, null,
                'o boleto já foi no arquivo de envio e o banco ainda não respondeu. Leia o arquivo de retorno e cancele de novo'
            ),
            default => null,
        };
        if ($nova !== null) {
            $linha->update(['payload_gateway' => array_merge((array) $linha->payload_gateway, [
                'arquivo_situacao' => $nova, 'cancelamento_motivo' => mb_substr($motivo, 0, 80),
            ])]);
            if ($cobranca instanceof Cobranca) {
                $cobranca->setRawAttributes($linha->getAttributes(), true);
            }
        }
    }
}
