<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Contact;
use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\Services\Pessoas\PessoaEscopo;
use App\Transaction;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * O cliente ao lado da conversa da Jana. O cadastro é do núcleo, por isso mora em `app/`.
 *
 * Quem vê é a regra única da ficha do cliente ({@see PessoaEscopo}), com "só os próprios" incluído.
 */
final class ClienteAoLado implements FichaAoLado
{
    private const LIMITE_OBSERVACAO = 300;

    public function tipo(): string
    {
        return 'cliente';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        // Os mesmos tipos que `/cliente/{id}` abre.
        $c = Contact::where('contacts.business_id', $businessId)
            ->whereIn('contacts.type', ['customer', 'both'])
            ->find($id);
        if ($c === null || ! $usuario instanceof User
            || ! PessoaEscopo::temPermissaoNoPapel($c, $usuario, 'view')
            || ! PessoaEscopo::podeVerContato($c, $usuario)) {
            return null;
        }

        $compras = Transaction::filtrarSemBonificacao(
            Transaction::where('business_id', $businessId)->where('contact_id', $id)->where('type', 'sell')->where('status', 'final')
        )->selectRaw('MIN(transaction_date) as primeira, MAX(transaction_date) as ultima')->toBase()->first();

        $campos = [
            // A primeira venda, e não a data do cadastro: cliente importado tem a data da importação.
            ['contato', 'Contato', self::junta(', ', $c->getAttribute('contato'), $c->getAttribute('cargo'))],
            ['celular', 'Celular', (string) $c->mobile],
            ['cidade', 'Cidade', self::junta('/', $c->city, $c->state)],
            ['primeira_compra', 'Primeira compra no sistema', self::data($compras?->primeira)],
            ['ultima_compra', 'Última compra', self::data($compras?->ultima)],
            ['cuidado', 'Observação comercial', Str::limit(trim((string) $c->getAttribute('obs_comercial')), self::LIMITE_OBSERVACAO)],
        ];

        return new Ficha(
            caminho: 'Cadastro › Clientes',
            titulo: trim((string) ($c->name ?: $c->supplier_business_name)) ?: 'Cliente',
            campos: array_values(array_map(
                fn (array $l) => ['chave' => $l[0], 'rotulo' => $l[1], 'valor' => $l[2]],
                array_filter($campos, fn (array $l) => trim($l[2]) !== ''),
            )),
            href: "/cliente/{$id}",
            rotuloDoLink: 'Abrir em Clientes',
        );
    }

    private static function junta(string $com, mixed ...$partes): string
    {
        return implode($com, array_filter(array_map(fn ($p) => trim((string) $p), $partes)));
    }

    private static function data(mixed $quando): string
    {
        return $quando ? Carbon::parse($quando)->format('d/m/Y') : '';
    }
}
