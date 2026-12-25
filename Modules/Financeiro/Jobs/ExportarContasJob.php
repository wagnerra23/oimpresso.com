<?php

declare(strict_types=1);

namespace Modules\Financeiro\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Financeiro\Services\Rotinas\ExportarContas;

/** Monta a planilha em pedaços, sem carregar tudo na memória (US-FIN-102). */
final class ExportarContasJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    public int $timeout = 900;

    public function __construct(public readonly int $businessId, public readonly int $arquivoId, public readonly string $de, public readonly string $ate)
    {
    }

    public static function caminho(int $businessId, int $arquivoId): string
    {
        return "financeiro/arquivos/{$businessId}/{$arquivoId}.csv";
    }

    /** @param resource $f @return int quantas contas */
    public static function escrever($f, Builder $consulta): int
    {
        $celula = fn (mixed $v): string => preg_match('/^[=+\-@\t]/', (string) $v) ? "'{$v}" : (string) $v; // fórmula não entra na planilha
        fwrite($f, "\u{FEFF}");
        fputcsv($f, ['Conta', 'Tipo', 'Situação', 'Pessoa', 'Emissão', 'Vencimento', 'Valor', 'Em aberto'], ';', '"', '');
        $n = 0;
        foreach ($consulta->select(['id', 'numero', 'tipo', 'status', 'cliente_descricao', 'emissao', 'vencimento', 'valor_total', 'valor_aberto'])->lazyById(1000) as $t) {
            fputcsv($f, [$celula($t->numero), $t->tipo === 'receber' ? 'A receber' : 'A pagar', $t->status, $celula($t->cliente_descricao), $t->emissao, $t->vencimento,
                number_format((float) $t->valor_total, 2, ',', ''), number_format((float) $t->valor_aberto, 2, ',', '')], ';', '"', '');
            $n++;
        }

        return $n;
    }

    public function handle(): void
    {
        $f = tmpfile();
        $n = self::escrever($f, ExportarContas::consulta($this->businessId, $this->de, $this->ate));
        rewind($f);
        Storage::disk('local')->put(self::caminho($this->businessId, $this->arquivoId), $f);
        DB::table('fin_arquivos')->where('business_id', $this->businessId)->where('id', $this->arquivoId)->update(['situacao' => 'pronto', 'linhas' => $n, 'updated_at' => now()]);
    }

    public function failed(): void
    {
        DB::table('fin_arquivos')->where('business_id', $this->businessId)->where('id', $this->arquivoId)->update(['situacao' => 'falhou', 'updated_at' => now()]);
    }
}
