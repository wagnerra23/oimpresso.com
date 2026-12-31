<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Support;

use App\Support\BR\Cnpj;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * O que a NF-e exige do cadastro do cliente e o esquema oficial recusa na assinatura (medido em 31/12/2026): CPF ou CNPJ, e CEP
 * de 8 números quando há CEP. Sem esta pergunta a prévia deixava confirmar, o número era reservado, a assinatura falhava e a
 * pessoa lia que o erro era nosso. A NFC-e sai sem cliente identificado. Rua, bairro e cidade vazios não impedem.
 */
final class ClienteDaNfe
{
    /** @throws RuntimeException com o texto que {@see RecusaDaNota} traduz */
    public static function exigir(Transaction $venda, string $modelo): void
    {
        if ($modelo !== '55') {
            return;
        }
        $c = $venda->contact_id ? DB::table('contacts')->where('business_id', (int) $venda->business_id)->where('id', (int) $venda->contact_id)->first(['is_default', 'tax_number', 'cpf_cnpj', 'zip_code']) : null;
        $temDocumento = $c !== null && in_array(strlen(Cnpj::documentoFiscal((string) ($c->tax_number ?: $c->cpf_cnpj))), [11, 14], true);
        if ($c === null || (! $temDocumento && (int) $c->is_default === 1)) {
            throw new RuntimeException("Venda {$venda->id} sem cliente identificado para a NF-e.");
        }
        if (! $temDocumento) {
            throw new RuntimeException('Cliente da venda sem CPF/CNPJ válido no cadastro.');
        }
        $cep = (string) preg_replace('/\D/', '', (string) $c->zip_code);
        if ($cep !== '' && strlen($cep) !== 8) {
            throw new RuntimeException('Cliente da venda com CEP incompleto no cadastro.');
        }
    }
}
