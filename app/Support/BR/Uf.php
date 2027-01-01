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

    public const RECUSA = 'Não reconheci o estado. Use a sigla, como SC, ou EX para cliente de fora do Brasil.';

    /**
     * O estado como vai para o cadastro: nome por extenso vira sigla e o resto é recusado (null), nunca cortado. Passam como vieram o que
     * já estava gravado, para quem só muda o telefone poder salvar, e o estado de quem tem outro país no cadastro.
     */
    public static function doCadastro(string $texto, string $pais = '', string $gravado = ''): ?string
    {
        $texto = trim($texto);
        if ($texto === '' || $texto === trim($gravado)) {
            return $texto;
        }
        if (strtoupper($texto) === 'EX') {
            return 'EX';
        }
        $pais = Str::of($pais)->ascii()->lower()->squish()->toString();

        return in_array($pais, ['', 'brasil', 'brazil', 'br', 'bra'], true) ? self::sigla($texto) : $texto;
    }

    /** @return array<string, string> a lista para escolher: as siglas em ordem e EX no fim */
    public static function opcoes(): array
    {
        $siglas = array_values(self::NOMES);
        sort($siglas);

        return array_combine($siglas, $siglas) + ['EX' => 'EX (fora do Brasil)'];
    }

    /** null = não dá para saber qual é o estado. */
    public static function sigla(string $texto): ?string
    {
        $limpo = Str::of($texto)->ascii()->lower()->squish()->toString();

        return self::NOMES[$limpo] ?? (in_array(strtoupper($limpo), self::NOMES, true) ? strtoupper($limpo) : null);
    }
}
