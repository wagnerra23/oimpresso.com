<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as DataDoExcel;
use Throwable;

/** Lê CSV ou planilha que a pessoa envia (extrato, contador, leitora) em linhas de células. O arquivo não fica guardado. */
final class LerTabela
{
    public const LIMITE = 10000;

    /** @return list<list<mixed>> */
    public function linhas(UploadedFile $arquivo): array
    {
        $caminho = (string) $arquivo->getRealPath();
        $ext = strtolower($arquivo->getClientOriginalExtension());
        if (in_array($ext, ['csv', 'txt'], true)) {
            $linhas = $this->csv((string) file_get_contents($caminho));
        } else {
            try {
                $leitor = IOFactory::createReader($ext === 'xls' ? 'Xls' : 'Xlsx');
                $leitor->setReadDataOnly(true);
                $linhas = array_values(array_map('array_values', $leitor->load($caminho)->getActiveSheet()->toArray(null, true, false, false)));
            } catch (Throwable) {
                throw new LojaException('Não consegui abrir esta planilha. Salve como .xlsx ou .csv e tente de novo.');
            }
        }
        if (count($linhas) > self::LIMITE) {
            throw new LojaException('Arquivo com mais de '.number_format(self::LIMITE, 0, ',', '.').' linhas. Baixe o extrato por um período menor.');
        }

        return $linhas;
    }

    /** @return list<list<string>> */
    private function csv(string $bruto): array
    {
        $bruto = (string) preg_replace('/^\xEF\xBB\xBF/', '', $bruto);
        if (! mb_check_encoding($bruto, 'UTF-8')) {
            $bruto = (string) mb_convert_encoding($bruto, 'UTF-8', 'Windows-1252');
        }
        // O separador é o que mais aparece nas primeiras linhas com conteúdo.
        $amostra = implode("\n", array_slice(preg_split('/\R/', $bruto) ?: [], 0, 30));
        $contagem = [';' => substr_count($amostra, ';'), "\t" => substr_count($amostra, "\t"), ',' => substr_count($amostra, ',')];
        // Vírgula também é a casa decimal: só vale se não houver outro separador.
        $separador = $contagem[';'] > 0 || $contagem["\t"] > 0 ? ($contagem[';'] >= $contagem["\t"] ? ';' : "\t") : ',';
        $f = fopen('php://temp', 'r+');
        if ($f === false) {
            return [];
        }
        fwrite($f, $bruto);
        rewind($f);
        $linhas = [];
        while (($l = fgetcsv($f, null, $separador, '"', '')) !== false) {
            if ($l !== [null]) {
                $linhas[] = array_map('strval', $l);
            }
        }
        fclose($f);

        return $linhas;
    }

    /** Número escrito por gente ou por planilha: "R$ 1.234,56", "1,234.56", "-12,5", "(12,50)". Nulo = não é número. */
    public static function numero(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $t = str_replace(['R$', "\u{00A0}", ' ', "\u{2212}"], ['', '', '', '-'], trim((string) $v));
        $negativo = preg_match('/^\(.*\)$/', $t) === 1;
        $t = trim($t, '()');
        if ($t === '' || preg_match('/^[+-]?[\d.,]*\d[\d.,]*$/', $t) !== 1) {
            return null;
        }
        $virgula = strrpos($t, ',');
        $ponto = strrpos($t, '.');
        if ($virgula !== false && $ponto !== false) {
            $t = $virgula > $ponto ? str_replace(',', '.', str_replace('.', '', $t)) : str_replace(',', '', $t);
        } elseif ($virgula !== false) {
            $t = str_replace(',', '.', $t);
        } elseif (preg_match('/^[+-]?\d{1,3}(\.\d{3})+$/', $t) === 1) {
            $t = str_replace('.', '', $t);
        }

        return is_numeric($t) ? ($negativo ? -1 : 1) * (float) $t : null;
    }

    /** "24/12/2026", "2026-12-24 10:00" ou o número da planilha → Y-m-d H:i. */
    public static function data(mixed $v): ?string
    {
        if (is_int($v) || is_float($v)) {
            return $v > 20000 && $v < 80000 ? DataDoExcel::excelToDateTimeObject($v)->format('Y-m-d H:i') : null;
        }
        $t = trim((string) $v);
        if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})(?:[ T,]+(\d{1,2}):(\d{2}))?#', $t, $m) === 1) {
            [$d, $mes, $a, $h, $min] = [(int) $m[1], (int) $m[2], (int) $m[3], (int) ($m[4] ?? 0), (int) ($m[5] ?? 0)];
        } elseif (preg_match('#^(\d{4})-(\d{2})-(\d{2})(?:[ T]+(\d{1,2}):(\d{2}))?#', $t, $m) === 1) {
            [$a, $mes, $d, $h, $min] = [(int) $m[1], (int) $m[2], (int) $m[3], (int) ($m[4] ?? 0), (int) ($m[5] ?? 0)];
        } else {
            return null;
        }

        return checkdate($mes, $d, $a) && $h < 24 && $min < 60 ? sprintf('%04d-%02d-%02d %02d:%02d', $a, $mes, $d, $h, $min) : null;
    }

    /** Título de coluna sem acento, caixa nem espaço sobrando, para comparar. */
    public static function titulo(mixed $v): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(\Illuminate\Support\Str::ascii((string) $v))));
    }
}
