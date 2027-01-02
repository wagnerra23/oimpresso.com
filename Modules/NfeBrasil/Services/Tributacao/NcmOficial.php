<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * A tabela NCM que vale hoje, do arquivo público do Siscomex. Com ela dá para apontar o produto cujo NCM
 * saiu da tabela (a SEFAZ recusa com a rejeição 778) ou que tem data para sair. Só lê e avisa: trocar o
 * NCM do produto é decisão de quem cadastra.
 */
final class NcmOficial
{
    /** A tabela tem mais de 10 mil códigos; um arquivo com poucos está cortado e não pode aposentar o resto. */
    public const MINIMO_DE_CODIGOS = 5000;

    public const DIAS_DE_AVISO = 60;

    /** Baixa e grava. @return int códigos gravados */
    public static function atualizar(): int
    {
        $r = Http::timeout(60)->acceptJson()->get((string) config('nfebrasil.ncm.url'));
        if (! $r->successful()) {
            throw new RuntimeException("O Siscomex respondeu {$r->status()}. A tabela anterior continua valendo.");
        }

        return self::gravar((array) $r->json());
    }

    /**
     * @param array<string,mixed> $arquivo formato do Siscomex: `Nomenclaturas[]` com Codigo, Descricao, Data_Inicio e Data_Fim
     */
    public static function gravar(array $arquivo, int $minimo = self::MINIMO_DE_CODIGOS): int
    {
        $agora = now()->toDateTimeString();
        $linhas = [];
        foreach ((array) ($arquivo['Nomenclaturas'] ?? []) as $n) {
            $codigo = preg_replace('/\D/', '', (string) ($n['Codigo'] ?? ''));
            if (strlen($codigo) !== 8) {
                continue; // capítulo, posição e subposição: não vão na nota
            }
            $linhas[$codigo] = [
                'codigo' => $codigo,
                'descricao' => mb_substr(trim(strip_tags((string) ($n['Descricao'] ?? ''))), 0, 500),
                'inicio' => self::data($n['Data_Inicio'] ?? null),
                'fim' => self::data($n['Data_Fim'] ?? null),
                'conferido_em' => $agora,
            ];
        }
        if (count($linhas) < $minimo) {
            throw new RuntimeException('O arquivo do Siscomex veio incompleto. A tabela anterior continua valendo.');
        }
        DB::transaction(function () use ($linhas) {
            DB::table('nfe_ncm_oficial')->delete();
            foreach (array_chunk(array_values($linhas), 500) as $parte) {
                DB::table('nfe_ncm_oficial')->insert($parte);
            }
        });

        return count($linhas);
    }

    public static function carregada(): bool
    {
        return Schema::hasTable('nfe_ncm_oficial') && DB::table('nfe_ncm_oficial')->exists();
    }

    /**
     * Produtos ativos da empresa com NCM de 8 dígitos que não vale hoje, ou que para de valer em 60 dias.
     *
     * @return array{fora: list<int>, saindo: list<int>}
     */
    public static function produtosForaDaTabela(int $businessId): array
    {
        if (! self::carregada()) {
            return ['fora' => [], 'saindo' => []];
        }
        $hoje = now()->toDateString();
        $limite = now()->addDays(self::DIAS_DE_AVISO)->toDateString();
        $linhas = DB::table('products as p')->leftJoin('nfe_ncm_oficial as o', 'o.codigo', '=', 'p.ncm')
            ->where('p.business_id', $businessId)->where('p.is_inactive', 0)->whereNull('p.deleted_at')
            ->whereRaw("p.ncm REGEXP '^[0-9]{8}$'")->where('p.ncm', '!=', '00000000')
            ->where(fn ($w) => $w->whereNull('o.codigo')->orWhere('o.inicio', '>', $hoje)->orWhere('o.fim', '<', $limite))
            ->orderBy('p.id')->get(['p.id', 'o.codigo', 'o.inicio', 'o.fim']);
        $saindo = fn ($l) => $l->codigo !== null && ($l->inicio === null || $l->inicio <= $hoje) && $l->fim !== null && $l->fim >= $hoje;

        return [
            'fora' => $linhas->reject($saindo)->pluck('id')->map(fn ($i) => (int) $i)->values()->all(),
            'saindo' => $linhas->filter($saindo)->pluck('id')->map(fn ($i) => (int) $i)->values()->all(),
        ];
    }

    /**
     * Destes códigos, os que não valem hoje. Sem a tabela carregada não há o que dizer.
     *
     * @param list<string> $ncms
     * @return list<string>
     */
    public static function foraDaTabela(array $ncms): array
    {
        if ($ncms === [] || ! self::carregada()) {
            return [];
        }
        $hoje = now()->toDateString();
        $valem = DB::table('nfe_ncm_oficial')->whereIn('codigo', $ncms)->where(fn ($q) => $q->whereNull('inicio')->orWhere('inicio', '<=', $hoje))
            ->where(fn ($q) => $q->whereNull('fim')->orWhere('fim', '>=', $hoje))->pluck('codigo')->map(fn ($c) => (string) $c)->all();

        return array_values(array_diff($ncms, $valem));
    }

    private static function data(mixed $v): ?string
    {
        $d = Carbon::hasFormat((string) $v, 'd/m/Y') ? Carbon::createFromFormat('d/m/Y', (string) $v) : null;

        // 31/12/9999 é o "sem fim" do arquivo.
        return $d === null || $d->year > 9000 ? null : $d->toDateString();
    }
}
