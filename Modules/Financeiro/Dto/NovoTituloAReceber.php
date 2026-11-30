<?php

declare(strict_types=1);

namespace Modules\Financeiro\Dto;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * Pedido de título a receber vindo de OUTRO módulo (US-FIN-085).
 *
 * É o que um módulo (Fisio, RecurringBilling…) entrega ao Financeiro para lançar uma conta a
 * receber sem conhecer `fin_titulos`. A origem (tipo + id) é a chave de idempotência: a mesma
 * origem na mesma empresa nunca vira dois títulos.
 *
 * `origemTipo` é um nome curto do módulo de origem em snake_case (ex.: `fisio_pacote`,
 * `recurring`). Os tipos que o próprio Financeiro sincroniza sozinho (venda, compra, despesa,
 * caixa, manual) são recusados: o dono deles é o TituloAutoService.
 */
final class NovoTituloAReceber
{
    /** Tipos que o Financeiro gera por conta própria — outro módulo não lança título com eles. */
    public const ORIGENS_RESERVADAS = ['manual', 'venda', 'compra', 'despesa', 'caixa'];

    public readonly string $valor;

    public readonly string $vencimento;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly int $businessId,
        public readonly ?int $contatoId,
        string|int|float $valor,
        DateTimeInterface|string $vencimento,
        public readonly string $descricao,
        public readonly string $origemTipo,
        public readonly int $origemId,
        public readonly ?int $parcelaNumero = null,
        public readonly ?int $parcelaTotal = null,
        public readonly ?int $criadoPor = null,
        public readonly ?string $competenciaMes = null,
        public readonly ?string $observacoes = null,
        public readonly array $metadata = [],
    ) {
        if ($businessId <= 0) {
            throw new InvalidArgumentException('business_id é obrigatório.');
        }
        if (! preg_match('/^[a-z][a-z0-9_]{1,40}$/', $origemTipo)) {
            throw new InvalidArgumentException('origem_tipo deve ser snake_case curto (ex.: fisio_pacote).');
        }
        if (in_array($origemTipo, self::ORIGENS_RESERVADAS, true)) {
            throw new InvalidArgumentException("origem_tipo '{$origemTipo}' é do próprio Financeiro.");
        }
        if ($origemId <= 0) {
            throw new InvalidArgumentException('origem_id é obrigatório.');
        }
        if ($parcelaNumero !== null && $parcelaNumero <= 0) {
            throw new InvalidArgumentException('parcela_numero começa em 1.');
        }
        if (trim($descricao) === '') {
            throw new InvalidArgumentException('descrição é obrigatória.');
        }
        if ($competenciaMes !== null && ! preg_match('/^\d{4}-\d{2}$/', $competenciaMes)) {
            throw new InvalidArgumentException('competência deve ser AAAA-MM.');
        }

        $this->valor = self::normalizarValor($valor);
        $this->vencimento = self::normalizarData($vencimento);
    }

    /** Chave única da origem na empresa: `tipo:id` ou `tipo:id:pN` quando é parcela. */
    public function chaveDeOrigem(): string
    {
        return self::chave($this->origemTipo, $this->origemId, $this->parcelaNumero);
    }

    public static function chave(string $origemTipo, int $origemId, ?int $parcelaNumero = null): string
    {
        return $origemTipo.':'.$origemId.($parcelaNumero !== null ? ':p'.$parcelaNumero : '');
    }

    /** Valor em reais com 2 casas, sempre positivo; ponto decimal (nunca vírgula). */
    private static function normalizarValor(string|int|float $valor): string
    {
        $texto = is_string($valor) ? trim($valor) : (string) $valor;
        if (! is_numeric($texto)) {
            throw new InvalidArgumentException('valor deve ser numérico com ponto decimal.');
        }
        $centavos = (int) round(((float) $texto) * 100);
        if ($centavos <= 0) {
            throw new InvalidArgumentException('valor deve ser maior que zero.');
        }

        return sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);
    }

    private static function normalizarData(DateTimeInterface|string $data): string
    {
        if ($data instanceof DateTimeInterface) {
            return $data->format('Y-m-d');
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($data));
        if ($d === false || $d->format('Y-m-d') !== trim($data)) {
            throw new InvalidArgumentException('vencimento deve ser AAAA-MM-DD.');
        }

        return $d->format('Y-m-d');
    }
}
