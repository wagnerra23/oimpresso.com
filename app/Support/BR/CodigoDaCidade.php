<?php

declare(strict_types=1);

namespace App\Support\BR;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Código do IBGE de uma cidade, sempre do estado pedido. A lista oficial vem primeiro; a tabela `cidades`
 * recebe linhas digitadas pelas empresas e só vale quando o código é mesmo do estado.
 */
final class CodigoDaCidade
{
    /** Os dois primeiros números do código dizem o estado. */
    private const ESTADOS = [
        'RO' => 11, 'AC' => 12, 'AM' => 13, 'RR' => 14, 'PA' => 15, 'AP' => 16, 'TO' => 17, 'MA' => 21, 'PI' => 22, 'CE' => 23,
        'RN' => 24, 'PB' => 25, 'PE' => 26, 'AL' => 27, 'SE' => 28, 'BA' => 29, 'MG' => 31, 'ES' => 32, 'RJ' => 33, 'SP' => 35,
        'PR' => 41, 'SC' => 42, 'RS' => 43, 'MS' => 50, 'MT' => 51, 'GO' => 52, 'DF' => 53,
    ];

    /** @var array<string, array<string, int>>|null */
    private static ?array $lista = null;

    /** null = não há cidade com esse nome nesse estado. */
    public static function achar(?string $uf, ?string $nome): ?string
    {
        $uf = strtoupper(trim((string) $uf));
        $chave = self::chave((string) $nome);
        if ($chave === '' || ! isset(self::ESTADOS[$uf])) {
            return null;
        }
        $codigo = self::oficiais($uf)[$chave] ?? null;

        return $codigo !== null ? (string) $codigo : (self::daTabela($uf, (string) $nome) ?? self::porOutraGrafia($uf, (string) $nome));
    }

    /** O código existe e é do estado? O último número é o verificador; nove cidades antigas fogem da conta e estão na lista. */
    public static function doEstado(string|int|null $codigo, ?string $uf): bool
    {
        $codigo = (string) $codigo;
        $uf = strtoupper(trim((string) $uf));
        if (! preg_match('/^\d{7}$/', $codigo) || (int) substr($codigo, 0, 2) !== (self::ESTADOS[$uf] ?? 0)) {
            return false;
        }
        $soma = 0;
        for ($i = 0; $i < 6; $i++) {
            $p = (int) $codigo[$i] * ($i % 2 + 1);
            $soma += intdiv($p, 10) + $p % 10;
        }

        return (10 - $soma % 10) % 10 === (int) $codigo[6] || in_array((int) $codigo, self::oficiais($uf), true);
    }

    /** O código é de alguma cidade do país? Para quando o estado não é conhecido. */
    public static function existe(mixed $codigo): bool
    {
        return is_scalar($codigo) && self::doEstado((string) $codigo, (string) array_search((int) substr((string) $codigo, 0, 2), self::ESTADOS, true));
    }

    /** Sigla do estado do código; null = código que não é de cidade nenhuma. */
    public static function uf(?string $codigo): ?string
    {
        return self::existe($codigo) ? (string) array_search((int) substr((string) $codigo, 0, 2), self::ESTADOS, true) : null;
    }

    /** Nome com acento, como está no cadastro de cidades. */
    public static function nome(?string $codigo): ?string
    {
        $uf = self::uf($codigo);
        $nome = $uf === null ? null : DB::table('cidades')->where('uf', $uf)->whereNull('deleted_at')->where('officeimpresso_codigo', $codigo)->orderBy('id')->value('descricao');

        return filled($nome) ? (string) $nome : null;
    }

    /** @return array<string, int> */
    private static function oficiais(string $uf): array
    {
        self::$lista ??= require resource_path('dados/municipios-ibge.php');

        return self::$lista[$uf] ?? [];
    }

    private static function daTabela(string $uf, string $nome): ?string
    {
        $codigos = DB::table('cidades')->where('uf', $uf)->whereNull('deleted_at')->whereNotNull('officeimpresso_codigo')
            ->where('descricao', 'like', mb_substr(trim($nome), 0, 1) . '%')->orderBy('id')->get(['descricao', 'officeimpresso_codigo'])
            ->filter(fn ($c) => self::chave((string) $c->descricao) === self::chave($nome) && self::doEstado($c->officeimpresso_codigo, $uf))
            ->pluck('officeimpresso_codigo')->unique();

        return $codigos->count() === 1 ? (string) $codigos->first() : null;
    }

    /** "São Luis" por "São Luiz", "Moji" por "Mogi": só vale quando sobra uma cidade. */
    private static function porOutraGrafia(string $uf, string $nome): ?string
    {
        $som = fn (string $chave): string => (string) preg_replace(['/(.)\1+/', '/g(?=[ei])/'], ['$1', 'j'], strtr($chave, ['th' => 't', 'y' => 'i', 'z' => 's']));
        $chave = self::chave($nome);
        $iguais = array_unique(array_filter(self::oficiais($uf), fn ($c, $k) => $som((string) $k) === $som($chave), ARRAY_FILTER_USE_BOTH));

        return count($iguais) === 1 ? (string) reset($iguais) : null;
    }

    private static function chave(string $nome): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($nome)));
    }
}
