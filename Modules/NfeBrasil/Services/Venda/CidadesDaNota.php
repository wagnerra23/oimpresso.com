<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Venda;

use App\Support\BR\CodigoDaCidade;
use RuntimeException;

/**
 * Código do IBGE da cidade da empresa e do cliente na nota. A SEFAZ recusa código que não é do estado, então
 * ele é procurado de novo pelo nome e, sem resposta, a nota para aqui, antes de gastar o número.
 */
final class CidadesDaNota
{
    /** O programa grava 9999999 quando não sabe o código. */
    public const SEM_CODIGO = '9999999';

    public static function daEmpresa(string $uf, string $codigo, string $cidade): string
    {
        if (CodigoDaCidade::doEstado($codigo, $uf)) {
            return $codigo;
        }

        return CodigoDaCidade::achar($uf, $cidade)
            ?? throw new RuntimeException("A cidade da empresa, {$cidade}, não foi encontrada no estado {$uf}. Confira a cidade e o estado da empresa antes de emitir.");
    }

    /**
     * Cliente do estado da empresa com cidade não encontrada leva a cidade da empresa, como sempre foi, e a prévia
     * avisa. De outro estado não há o que pôr no lugar.
     *
     * @param array<string,mixed> $dest
     */
    public static function doCliente(array $dest, string $ufDaEmpresa, string $codigoDaEmpresa): string
    {
        $codigo = (string) ($dest['cod_municipio'] ?? '');
        if (! empty($dest['pais'])) {
            return $codigo; // Exterior: 9999999 é o código certo.
        }
        $uf = strtoupper((string) ($dest['uf'] ?? $ufDaEmpresa));
        $cidade = (string) ($dest['municipio'] ?? '');
        if (CodigoDaCidade::doEstado($codigo, $uf)) {
            return $codigo;
        }

        return CodigoDaCidade::achar($uf, $cidade)
            ?? ($uf === $ufDaEmpresa ? $codigoDaEmpresa : throw new RuntimeException(
                $cidade === '' || $cidade === 'NAO INFORMADO'
                    ? "Falta a cidade do cliente, que é de {$uf}. Preencha no cadastro dele antes de emitir."
                    : "A cidade {$cidade} não foi encontrada em {$uf}. Confira a cidade e o estado no cadastro do cliente antes de emitir."
            ));
    }

    /** Aviso da prévia quando a nota vai sair com a cidade da empresa no lugar da do cliente. */
    public static function aviso(object $cliente, string $ufDaEmpresa): ?string
    {
        $uf = strtoupper(trim((string) ($cliente->state ?? '')));
        $uf = preg_match('/^[A-Z]{2}$/', $uf) ? $uf : $ufDaEmpresa;
        $cidade = trim((string) ($cliente->city ?? ''));
        if (CodigoDaCidade::doEstado($cliente->city_code ?? null, $uf) || CodigoDaCidade::achar($uf, $cidade) !== null) {
            return null;
        }

        return ($cidade === '' ? 'O cliente está sem cidade no cadastro.' : "Não achei a cidade {$cidade} em {$uf}.")
            . ($uf === $ufDaEmpresa ? ' A nota sai com a cidade da empresa.' : ' A nota não sai sem isso.') . ' Confira o cadastro do cliente.';
    }
}
