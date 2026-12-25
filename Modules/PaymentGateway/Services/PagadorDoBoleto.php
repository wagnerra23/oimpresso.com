<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateway\Contracts\PaymentDriverContract;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Services\Cnab\CnabBoletoAdapter;
use Modules\PaymentGateway\Services\Drivers\C6Driver;
use Modules\PaymentGateway\Services\Drivers\InterDriver;
use Modules\PaymentGateway\Services\Drivers\SicoobApiDriver;

/**
 * Dados do pagador de um boleto: vêm do cadastro do cliente e nunca são inventados.
 *
 * Antes (auditoria de usabilidade do Financeiro, 2026-12-11): os chamadores mandavam o nome e às
 * vezes o CPF/CNPJ, nenhum mandava endereço, e os drivers que registram o boleto no banco (CNAB,
 * Inter, Sicoob API) preenchiam o que faltava com documento zerado, "Não informado" e
 * São Paulo/SP. O boleto saía registrado com o pagador errado.
 *
 * - completar(): com contact_id, o que faltar no `meta` vem do cadastro do cliente (`contacts`),
 *   sempre filtrado pela empresa da cobrança (Tier 0). O que o chamador mandou não é trocado.
 * - exigir(): nesses drivers, sem CPF/CNPJ (11 ou 14 dígitos), endereço, CEP de 8 dígitos,
 *   cidade e UF o boleto não sai, e a mensagem diz o que completar no cadastro. Os outros drivers
 *   (Asaas, Pagar.me, C6...) têm a própria checagem e não mudam aqui.
 */
final class PagadorDoBoleto
{
    public static function completar(EmitirCobrancaInput $input): EmitirCobrancaInput
    {
        $meta = $input->meta;

        if ($input->contactId > 0 && Schema::hasTable('contacts')) {
            $c = DB::table('contacts')
                ->where('business_id', $input->businessId)
                ->where('id', $input->contactId)
                ->first();

            if ($c !== null) {
                $get = fn (string $col): string => trim((string) ($c->{$col} ?? ''));
                $rua = $get('address_line_1');
                $numero = $get('numero');
                $endereco = $rua.($rua !== '' && $numero !== '' ? ', '.$numero : '');
                $complemento = $get('address_line_2');
                if ($endereco !== '' && $complemento !== '') {
                    $endereco .= ' - '.$complemento;
                }

                $doCadastro = [
                    'payer_name'     => $get('supplier_business_name') !== '' ? $get('supplier_business_name') : $get('name'),
                    'payer_cpf_cnpj' => (string) preg_replace('/\D/', '', $get('tax_number') ?: $get('cpf_cnpj')), // o cadastro em página inteira grava só o segundo
                    'payer_email'    => $get('email'),
                    'payer_address'  => $endereco,
                    'payer_district' => $get('neighborhood'),
                    'payer_cep'      => (string) preg_replace('/\D/', '', $get('zip_code')),
                    'payer_city'     => $get('city'),
                    'payer_uf'       => strtoupper($get('state')),
                ];

                foreach ($doCadastro as $chave => $valor) {
                    if (self::vazio($meta[$chave] ?? null) && $valor !== '') {
                        $meta[$chave] = $valor;
                    }
                }
            }
        }

        if (! self::vazio($meta['payer_cpf_cnpj'] ?? null)) {
            // cobrancas.payer_cpf_cnpj tem 14 posições: só dígitos.
            $meta['payer_cpf_cnpj'] = (string) preg_replace('/\D/', '', (string) $meta['payer_cpf_cnpj']);
        }

        if ($meta === $input->meta) {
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
            desconto: $input->desconto,
            instrucoesPagador: $input->instrucoesPagador,
            callbackUrl: $input->callbackUrl,
            meta: $meta,
        );
    }

    /** @throws InvalidPayerException */
    public static function exigir(EmitirCobrancaInput $input, PaymentDriverContract $driver): void
    {
        if (! self::registraPagadorNoBanco($driver)) {
            return;
        }

        $meta = $input->meta;
        $faltando = [];

        $doc = (string) preg_replace('/\D/', '', (string) ($meta['payer_cpf_cnpj'] ?? ''));
        if (! in_array(strlen($doc), [11, 14], true) || preg_match('/^(\d)\1+$/', $doc) === 1) {
            $faltando[] = 'CPF ou CNPJ';
        }
        if (self::vazio($meta['payer_address'] ?? null)) {
            $faltando[] = 'endereço';
        }
        if (strlen((string) preg_replace('/\D/', '', (string) ($meta['payer_cep'] ?? ''))) !== 8) {
            $faltando[] = 'CEP';
        }
        if (self::vazio($meta['payer_city'] ?? null)) {
            $faltando[] = 'cidade';
        }
        if (preg_match('/^[A-Za-z]{2}$/', trim((string) ($meta['payer_uf'] ?? ''))) !== 1) {
            $faltando[] = 'UF';
        }

        if ($faltando !== []) {
            throw new InvalidPayerException(
                'Para emitir o boleto, complete no cadastro do cliente: '.implode(', ', $faltando).'.'
            );
        }
    }

    private static function registraPagadorNoBanco(PaymentDriverContract $driver): bool
    {
        return $driver instanceof CnabBoletoAdapter
            || $driver instanceof C6Driver
            || $driver instanceof InterDriver
            || $driver instanceof SicoobApiDriver;
    }

    private static function vazio(mixed $v): bool
    {
        return $v === null || trim((string) $v) === '';
    }
}
