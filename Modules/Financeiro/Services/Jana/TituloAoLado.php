<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Financeiro\Models\Titulo;

/** O título a receber ou a pagar ao lado da conversa da Jana, com a permissão da Visão Unificada. */
final class TituloAoLado implements FichaAoLado
{
    public function tipo(): string
    {
        return 'titulo';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        // `business_id` explícito: o escopo do model não vale para superadmin.
        $t = Titulo::query()
            ->where('business_id', $businessId)
            ->whereIn('tipo', Titulo::tiposVisiveisPara($usuario))
            ->find($id);
        if ($t === null) {
            return null;
        }

        $receber = $t->tipo === 'receber';
        $numero = trim((string) $t->numero);
        // Vence hoje ainda não está vencido.
        $vencido = in_array($t->status, ['aberto', 'parcial'], true) && $t->vencimento?->lt(today());
        $campos = [
            ['contraparte', $receber ? 'Cliente' : 'Fornecedor', (string) $t->cliente_descricao],
            ['parcela', 'Parcela', (int) $t->parcela_total > 1 ? "{$t->parcela_numero} de {$t->parcela_total}" : ''],
            ['valor', 'Valor', self::brl($t->valor_total)],
            ['aberto', 'Em aberto', self::brl($t->valor_aberto)],
            ['vencimento', $vencido ? 'Venceu em' : 'Vencimento', (string) $t->vencimento?->format('d/m/Y')],
            ['situacao', 'Situação', $vencido ? ($t->status === 'parcial' ? 'Vencido, pago em parte' : 'Vencido') : self::situacao((string) $t->status)],
        ];

        return new Ficha(
            caminho: $receber ? 'Finanças › Contas a receber' : 'Finanças › Contas a pagar',
            titulo: $numero === '' ? 'Título' : "Título {$numero}",
            campos: array_values(array_map(
                fn (array $c) => ['chave' => $c[0], 'rotulo' => $c[1], 'valor' => $c[2]],
                array_filter($campos, fn (array $c) => trim($c[2]) !== ''),
            )),
            href: '/financeiro/unificado?'.http_build_query(array_filter(['lente' => $t->tipo, 'busca' => $numero])),
            rotuloDoLink: $receber ? 'Abrir em Contas a receber' : 'Abrir em Contas a pagar',
        );
    }

    private static function brl(mixed $valor): string
    {
        return 'R$ '.number_format((float) $valor, 2, ',', '.');
    }

    private static function situacao(string $status): string
    {
        return match ($status) {
            'aberto' => 'Em aberto',
            'parcial' => 'Pago em parte',
            'quitado' => 'Quitado',
            'cancelado' => 'Cancelado',
            default => $status,
        };
    }
}
