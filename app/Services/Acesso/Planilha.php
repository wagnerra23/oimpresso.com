<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** CSV que o Excel em português abre certo, sem deixar célula virar fórmula. */
final class Planilha
{
    /**
     * @param  array<int, string>  $colunas
     * @param  iterable<int, array<int, mixed>>  $linhas
     */
    public static function baixar(string $nome, array $colunas, iterable $linhas): StreamedResponse
    {
        return response()->streamDownload(function () use ($colunas, $linhas): void {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, $colunas, ';', '"', '');
            foreach ($linhas as $linha) {
                fputcsv($f, array_map(fn ($c) => preg_match('/^[=+\-@\t]/', (string) $c) ? "'".$c : (string) $c, $linha), ';', '"', '');
            }
            fclose($f);
        }, $nome.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
