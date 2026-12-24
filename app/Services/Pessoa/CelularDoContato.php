<?php

declare(strict_types=1);

namespace App\Services\Pessoa;

use Illuminate\Support\Facades\DB;

/**
 * Celular brasileiro do contato: normaliza e acha a ficha (`contacts`) da empresa pelo celular
 * (E1-02 · ADR 0478). Não é a ficha da pessoa: a ficha única do associado é a do U1
 * (`Modules\Associacoes\Services\FichaDoAssociado`, ADR 0475), que lê cada aba do módulo dono.
 * Esta classe só responde "que contato desta empresa tem este celular?", para o cadastro pelo
 * link não criar a mesma pessoa duas vezes.
 *
 * Os dois lados viram número NACIONAL antes de comparar: sai o DDI 55 (quando sobram 12/13
 * dígitos) e o zero de operadora, e o nono dígito é tratado (celular de 11 dígitos acha a ficha
 * antiga de 10, e vice-versa). Fixo (começa por 2–5) não ganha nono dígito.
 *
 * Multi-tenant Tier 0 (ADR 0093): a busca filtra a empresa explicitamente.
 */
final class CelularDoContato
{
    /** Contato da empresa com este celular (o mais antigo), ou null. */
    public function contatoPorCelular(int $businessId, string $celular): ?int
    {
        return $this->contatosPorCelular($businessId, $celular)[0] ?? null;
    }

    /** Todos os contatos da empresa com este celular, do mais antigo ao mais novo. @return list<int> */
    public function contatosPorCelular(int $businessId, string $celular): array
    {
        $candidatos = self::variantesNacionais($celular);
        if ($candidatos === []) {
            return [];
        }
        $digitos = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(mobile, ''), ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', '')";
        $semZero = "(CASE WHEN LEFT({$digitos}, 1) = '0' AND LENGTH({$digitos}) IN (11, 12, 13, 14) THEN SUBSTRING({$digitos}, 2) ELSE {$digitos} END)";
        $nacional = "(CASE WHEN LENGTH({$semZero}) IN (12, 13) AND LEFT({$semZero}, 2) = '55' THEN SUBSTRING({$semZero}, 3) ELSE {$semZero} END)";
        return DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')
            ->whereRaw($nacional.' IN ('.implode(', ', array_fill(0, count($candidatos), '?')).')', $candidatos)
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Número nacional (DDD + número): sem DDI 55 e sem zero de operadora; '' se não for número BR. */
    public static function nacional(string $celular): string
    {
        $n = self::soNumeros($celular);
        if (str_starts_with($n, '0') && in_array(strlen($n), [11, 12, 13, 14], true)) {
            $n = substr($n, 1);
        }
        if (in_array(strlen($n), [12, 13], true) && str_starts_with($n, '55')) {
            $n = substr($n, 2);
        }

        return in_array(strlen($n), [10, 11], true) ? $n : '';
    }

    /**
     * Forma canônica: celular sempre com o nono dígito (11 dígitos); fixo como está. É a chave das
     * contas por número (limite do cadastro), para as duas grafias contarem juntas.
     */
    public static function canonico(string $celular): string
    {
        $n = self::nacional($celular);
        if (strlen($n) === 10 && in_array($n[2], ['6', '7', '8', '9'], true)) {
            return substr($n, 0, 2).'9'.substr($n, 2);
        }

        return $n;
    }

    /**
     * O número nacional e a sua forma com/sem o nono dígito.
     *
     * @return list<string>
     */
    public static function variantesNacionais(string $celular): array
    {
        $n = self::nacional($celular);
        if ($n === '') {
            return [];
        }
        $out = [$n];
        if (strlen($n) === 11 && $n[2] === '9') {
            $out[] = substr($n, 0, 2).substr($n, 3);
        } elseif (strlen($n) === 10 && in_array($n[2], ['6', '7', '8', '9'], true)) {
            $out[] = substr($n, 0, 2).'9'.substr($n, 2);
        }

        return $out;
    }

    public static function soNumeros(string $valor): string
    {
        return preg_replace('/\D/', '', $valor) ?? '';
    }
}