<?php

declare(strict_types=1);

namespace App\Support\BR;

use Illuminate\Support\Str;

/** Sigla do estado a partir do que a pessoa escreveu: "sc", "Santa Catarina", "PARANA". */
final class Uf
{
    private const NOMES = [
        'acre' => 'AC', 'alagoas' => 'AL', 'amapa' => 'AP', 'amazonas' => 'AM', 'bahia' => 'BA', 'ceara' => 'CE',
        'distrito federal' => 'DF', 'espirito santo' => 'ES', 'goias' => 'GO', 'maranhao' => 'MA', 'mato grosso' => 'MT',
        'mato grosso do sul' => 'MS', 'minas gerais' => 'MG', 'para' => 'PA', 'paraiba' => 'PB', 'parana' => 'PR',
        'pernambuco' => 'PE', 'piaui' => 'PI', 'rio de janeiro' => 'RJ', 'rio grande do norte' => 'RN',
        'rio grande do sul' => 'RS', 'rondonia' => 'RO', 'roraima' => 'RR', 'santa catarina' => 'SC', 'sao paulo' => 'SP',
        'sergipe' => 'SE', 'tocantins' => 'TO',
    ];

    /** null = não dá para saber qual é o estado. */
    public static function sigla(string $texto): ?string
    {
        $limpo = Str::of($texto)->ascii()->lower()->squish()->toString();

        return self::NOMES[$limpo] ?? (in_array(strtoupper($limpo), self::NOMES, true) ? strtoupper($limpo) : null);
    }
}
