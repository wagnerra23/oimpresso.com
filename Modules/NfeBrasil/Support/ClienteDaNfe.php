<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Support;

use App\Support\BR\Cnpj;
use App\Support\BR\EnderecoDoContato;
use App\Support\BR\Uf;
use App\Transaction;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * O que a NF-e exige do cadastro do cliente: CPF ou CNPJ, o endereço (rua, bairro, cidade e estado) e CEP de 8 números quando há
 * CEP. O sistema não preenche endereço por conta própria: até 31/12/2026, sem rua ou bairro, a nota saía com "NAO INFORMADO" e
 * "CENTRO" (UC-FNFE-154). A recusa vem antes de reservar o número. A NFC-e sai sem cliente identificado e sem endereço.
 */
final class ClienteDaNfe
{
    /** @throws RuntimeException com o texto que {@see RecusaDaNota} traduz */
    public static function exigir(Transaction $venda, string $modelo): void
    {
        if ($modelo !== '55') {
            return;
        }
        $c = $venda->contact_id ? DB::table('contacts')->where('business_id', (int) $venda->business_id)->where('id', (int) $venda->contact_id)->first() : null;
        $temDocumento = $c !== null && in_array(strlen(Cnpj::documentoFiscal((string) ($c->tax_number ?: $c->cpf_cnpj))), [11, 14], true);
        if ($c === null || (! $temDocumento && (int) $c->is_default === 1)) {
            throw new RuntimeException("Venda {$venda->id} sem cliente identificado para a NF-e.");
        }
        if (! $temDocumento) {
            throw new RuntimeException('Cliente da venda sem CPF/CNPJ válido no cadastro.');
        }
        self::recusar(self::faltaNoEndereco($c));
    }

    /** Começo da recusa por endereço; depois vem o que falta, no nome que a pessoa lê. {@see RecusaDaNota} lê daqui. */
    public const SEM_ENDERECO = 'Cliente sem o endereço da NF-e no cadastro: falta ';

    private const CEP = 'o CEP completo';

    private const NUMERO = 'o número (ou S/N)';

    /** O campo da aba Endereço do cadastro do primeiro item que falta ("a rua e o bairro" => endereco); nulo = não é dessa aba. */
    public static function campo(string $falta): ?string
    {
        $primeiro = preg_split('/, | e /', $falta)[0];

        return ['a rua' => 'endereco', self::NUMERO => 'numero', 'o bairro' => 'bairro', 'a cidade' => 'cidade', 'a sigla do estado' => 'uf', 'o estado' => 'uf', 'o CEP' => 'cep', self::CEP => 'cep'][$primeiro] ?? null;
    }

    /** A sigla que a nota leva: "Santa Catarina" vira SC, sem mudar o cadastro. Nulo = não dá para saber. EX é o exterior. */
    public static function uf(mixed $estado): ?string
    {
        $escrito = trim((string) $estado);

        return strtoupper($escrito) === 'EX' ? 'EX' : Uf::sigla($escrito);
    }

    /**
     * O que falta do endereço no cadastro, lido também nas colunas da carga do Delphi ({@see EnderecoDoContato}). Uma letra só não conta: o esquema da nota pede duas.
     *
     * @return list<string>
     */
    public static function faltaNoEndereco(object $c): array
    {
        $cep = EnderecoDoContato::cep($c);
        $vazio = fn (mixed $v): bool => mb_strlen(trim((string) $v)) < 2;

        return array_keys(array_filter([
            'a rua' => $vazio(EnderecoDoContato::rua($c)),
            self::NUMERO => EnderecoDoContato::numeroDeOutraRua($c), // sem número nenhum a nota sai, com SN
            'o bairro' => $vazio(EnderecoDoContato::bairro($c)),
            'a cidade' => $vazio($c->city ?? ''),
            'a sigla do estado' => self::uf($c->state ?? null) === null,
            self::CEP => $cep !== '' && strlen($cep) !== 8, // sem CEP a nota sai; com CEP pela metade, não
        ]));
    }

    /**
     * A mesma recusa para quem emite sem passar pela venda (fatura, devolução, operação de fora, rascunho e pedido de
     * marketplace), com o destinatário já montado. Exterior e NFC-e não passam por aqui.
     *
     * @param array<string,mixed> $dest
     */
    public static function exigirNoDestinatario(array $dest): void
    {
        self::recusar($dest['falta_no_endereco'] ?? []);
    }

    /** @param list<string> $falta */
    private static function recusar(array $falta): void
    {
        if ($falta !== []) {
            throw new RuntimeException($falta === [self::CEP] ? 'Cliente da venda com CEP incompleto no cadastro.' : self::SEM_ENDERECO . Arr::join($falta, ', ', ' e ') . '.');
        }
    }
}
