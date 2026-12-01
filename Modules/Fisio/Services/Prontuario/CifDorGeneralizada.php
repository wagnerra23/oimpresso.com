<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Prontuario;

/**
 * Qualificadores CIF da avaliação fisioterapêutica na fibromialgia (US-FISIO-081; Res. COFFITO
 * 414/2012; ADR 0461) — serviço PURO, sem DB.
 *
 * Categorias do Brief ICF Core Set para dor generalizada crônica (Cieza A, Stucki G, Weigl M, et
 * al. ICF Core Sets for chronic widespread pain. J Rehabil Med. 2004;(44 Suppl):63-8;
 * DOI 10.1080/16501960410016046). ⚠️ A lista abaixo aguarda conferência da responsável técnica
 * contra a publicação (pendência registrada no SPEC, US-FISIO-081); código fora da lista é recusado.
 *
 * Qualificador genérico da CIF: 0 nenhuma, 1 leve, 2 moderada, 3 grave, 4 completa, 8 não
 * especificada, 9 não aplicável. Fatores ambientais (e) aceitam também facilitador (+1 a +4).
 * O software não interpreta o qualificador: guarda o que o fisioterapeuta marcou.
 */
final class CifDorGeneralizada
{
    public const VERSAO = 'brief-icf-cwp-cieza-2004';

    /** @var array<string, string> código => categoria */
    public const CATEGORIAS = [
        'b130' => 'Funções da energia e dos impulsos',
        'b134' => 'Funções do sono',
        'b152' => 'Funções emocionais',
        'b280' => 'Sensação de dor',
        'b455' => 'Funções de tolerância ao exercício',
        'b730' => 'Funções relacionadas à força muscular',
        'd160' => 'Concentrar a atenção',
        'd230' => 'Executar a rotina diária',
        'd240' => 'Lidar com o estresse e outras exigências psicológicas',
        'd430' => 'Levantar e carregar objetos',
        'd450' => 'Andar',
        'd640' => 'Realizar as tarefas domésticas',
        'd760' => 'Relações familiares',
        'd850' => 'Trabalho remunerado',
        'e1101' => 'Medicamentos',
        'e310' => 'Família imediata',
        'e355' => 'Profissionais da saúde',
        'e410' => 'Atitudes individuais de membros da família imediata',
        'e570' => 'Serviços, sistemas e políticas da previdência social',
        'e580' => 'Serviços, sistemas e políticas de saúde',
    ];

    /** @var array<int, string> chave = qualificador (0–4, 8, 9) */
    public const QUALIFICADORES = [
        '0' => 'nenhuma',
        '1' => 'leve',
        '2' => 'moderada',
        '3' => 'grave',
        '4' => 'completa',
        '8' => 'não especificada',
        '9' => 'não aplicável',
    ];

    /** @var array<string, string> só fatores ambientais */
    public const FACILITADORES = [
        '+1' => 'facilitador leve',
        '+2' => 'facilitador moderado',
        '+3' => 'facilitador substancial',
        '+4' => 'facilitador completo',
    ];

    /** @return list<string> qualificadores aceitos para o código */
    public static function qualificadoresDe(string $codigo): array
    {
        $base = array_map('strval', array_keys(self::QUALIFICADORES));

        return str_starts_with($codigo, 'e') ? [...$base, ...array_keys(self::FACILITADORES)] : $base;
    }

    /**
     * Valida e normaliza a lista marcada na avaliação. Devolve a mensagem de erro por índice.
     *
     * @param  mixed  $cif
     * @return array{0: list<array{codigo: string, qualificador: string}>, 1: array<string, string>}
     */
    public static function normalizar(mixed $cif): array
    {
        if ($cif === null) {
            return [[], []];
        }
        if (! is_array($cif) || ! array_is_list($cif) || count($cif) > count(self::CATEGORIAS)) {
            return [[], ['body.cif' => 'Lista de qualificadores CIF inválida.']];
        }
        $saida = [];
        $erros = [];
        $vistos = [];
        foreach ($cif as $i => $linha) {
            $codigo = is_array($linha) ? (string) ($linha['codigo'] ?? '') : '';
            $qual = is_array($linha) ? (string) ($linha['qualificador'] ?? '') : '';
            if (! array_key_exists($codigo, self::CATEGORIAS)) {
                $erros["body.cif.{$i}.codigo"] = 'Categoria fora do Brief ICF Core Set de dor generalizada.';

                continue;
            }
            if (in_array($codigo, $vistos, true)) {
                $erros["body.cif.{$i}.codigo"] = "Categoria {$codigo} repetida.";

                continue;
            }
            if (! in_array($qual, self::qualificadoresDe($codigo), true)) {
                $erros["body.cif.{$i}.qualificador"] = "Qualificador inválido para {$codigo}.";

                continue;
            }
            $vistos[] = $codigo;
            $saida[] = ['codigo' => $codigo, 'qualificador' => $qual];
        }

        return [$saida, $erros];
    }

    /** Uma linha legível por categoria: "b280 Sensação de dor: 3 (grave)". */
    public static function legivel(array $cif): string
    {
        $linhas = [];
        foreach ($cif as $l) {
            if (! is_array($l)) {
                continue;
            }
            $c = (string) ($l['codigo'] ?? '');
            $q = (string) ($l['qualificador'] ?? '');
            $rotulo = ctype_digit($q) ? (self::QUALIFICADORES[(int) $q] ?? '') : (self::FACILITADORES[$q] ?? '');
            $linhas[] = trim("{$c} ".(self::CATEGORIAS[$c] ?? '').": {$q}".($rotulo !== '' ? " ({$rotulo})" : ''));
        }

        return implode('; ', $linhas);
    }

    /** @return list<array{codigo: string, categoria: string, componente: string, qualificadores: list<string>}> */
    public static function catalogo(): array
    {
        /** @var array<string, string> $comp */
        $comp = ['b' => 'Funções do corpo', 'd' => 'Atividades e participação', 'e' => 'Fatores ambientais'];
        $saida = [];
        foreach (self::CATEGORIAS as $codigo => $categoria) {
            $saida[] = [
                'codigo' => $codigo,
                'categoria' => $categoria,
                'componente' => $comp[$codigo[0]],
                'qualificadores' => self::qualificadoresDe($codigo),
            ];
        }

        return $saida;
    }
}