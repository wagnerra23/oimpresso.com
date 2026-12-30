<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Jobs\ExportarContasJob;

/** Planilha grande de contas, montada em segundo plano (US-FIN-102). O arquivo fica na lista da própria rotina, só para a empresa. */
final class ExportarContas extends Rotina
{
    public function chave(): string
    {
        return 'exportar_arquivo';
    }

    /** Só lê: monta a planilha do que a tela já mostra. */
    public function paraFazer(): array
    {
        return [];
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'de', 'rotulo' => 'Vencimento de', 'tipo' => 'data', 'obrigatorio' => true, 'padrao' => now()->startOfYear()->toDateString()], ['nome' => 'ate', 'rotulo' => 'Até', 'tipo' => 'data', 'obrigatorio' => true, 'padrao' => now()->toDateString()]];
    }

    /** O que entra no arquivo. Também lido pelo job. */
    public static function consulta(int $biz, string $de, string $ate): \Illuminate\Database\Query\Builder
    {
        return DB::table('fin_titulos')->where('business_id', $biz)->whereNull('deleted_at')->whereBetween('vencimento', [$de, $ate]);
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$de, $ate] = $this->conta($d);
        $t = self::consulta($biz, $de, $ate)->groupBy('tipo')->selectRaw('tipo, COUNT(*) AS n, SUM(valor_total) AS soma')->get();

        return $this->quadro(['Contas', 'Quantas', 'Total'], $t->map(fn (object $x): array => [$x->tipo === 'receber' ? 'A receber' : 'A pagar', (string) $x->n, self::reais(self::centavos($x->soma))])->values()->all());
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        [$de, $ate] = $this->conta($d);
        $id = DB::table('fin_arquivos')->insertGetId(['business_id' => $biz, 'nome' => "contas-{$de}-a-{$ate}.csv", 'situacao' => 'montando', 'user_id' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
        ExportarContasJob::dispatch($biz, (int) $id, $de, $ate)->afterCommit();

        return 'Montando o arquivo. Ele aparece aqui embaixo quando ficar pronto.';
    }

    public function arquivos(int $biz): array
    {
        return DB::table('fin_arquivos')->where('business_id', $biz)->orderByDesc('id')->limit(10)->get()
            ->map(fn (object $a): array => ['nome' => (string) $a->nome, 'situacao' => (string) $a->situacao, 'url' => $a->situacao === 'pronto' ? "/financeiro/rotinas/arquivo/{$a->id}" : null])->all();
    }

    /** @return array{0: string, 1: string} */
    private function conta(array $d): array
    {
        [$de, $ate] = [self::data($d, 'de'), self::data($d, 'ate')];

        return $de->lte($ate) && $de->diffInDays($ate) <= 3660 ? [$de->toDateString(), $ate->toDateString()] : throw new \DomainException('O período vai de um dia a dez anos.');
    }
}
