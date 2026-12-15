<?php

declare(strict_types=1);

namespace App\Domain\Produto;

/**
 * O tipo do item do cadastro de produto (`products.tipo_item`): o que o item é para a empresa.
 *
 * Não é `products.type` (simples, variável, composição) nem a natureza fiscal, que é decisão do
 * contador e continua mandando na nota. Nulo = não informado, e vale para todo produto que já existia.
 * A migração do Delphi preenche pelo MODELO do tipo de lá (`CLASSIFICACAO`), nunca pelo nome.
 * Decisão: memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md.
 */
final class TipoDoItem
{
    /** Valor gravado => nome na tela. A ordem é a do seletor. */
    public const OPCOES = [
        'produto' => 'Produto',
        'servico' => 'Serviço',
        'materia_prima' => 'Matéria-prima',
        'uso_consumo' => 'Uso e consumo',
        'patrimonio' => 'Patrimônio',
    ];

    /** O valor a gravar: um dos cinco, ou null para vazio. Fora da lista também vira null. */
    public static function normalizar(mixed $valor): ?string
    {
        $texto = is_string($valor) ? trim($valor) : '';

        return array_key_exists($texto, self::OPCOES) ? $texto : null;
    }

    /**
     * "Veio do Delphi como …": o nome e o modelo que o tipo tinha lá, sem tradução. Null quando o
     * produto não veio de lá (os dois vazios).
     *
     * @return array{nome: string|null, modelo: string|null}|null
     */
    public static function origem(?string $nome, ?string $modelo): ?array
    {
        $nome = $nome !== null && trim($nome) !== '' ? trim($nome) : null;
        $modelo = $modelo !== null && trim($modelo) !== '' ? trim($modelo) : null;

        return $nome === null && $modelo === null ? null : ['nome' => $nome, 'modelo' => $modelo];
    }
}
