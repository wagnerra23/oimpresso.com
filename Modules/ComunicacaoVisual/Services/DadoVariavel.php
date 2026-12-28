<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Dado variável de uma peça da OS (US-COMVIS-045): nome, número ou QR code, um por linha. Antes de imprimir, acha linha
 * vazia e valor repetido; depois, marca as que saíram com defeito e devolve só elas para reimprimir.
 * Tier 0 (ADR 0093): a peça tem de ser do `$businessId`.
 */
final class DadoVariavel
{
    /** @return array{linhas: int, vazias: list<int>, repetidos: list<array{valor: string, linhas: list<int>}>} */
    public static function conferir(string $texto): array
    {
        $linhas = self::linhas($texto);
        $por = [];
        foreach ($linhas as $n => $v) {
            if ($v !== '') {
                $por[mb_strtolower($v)][] = $n;
            }
        }

        return ['linhas' => count($linhas), 'vazias' => array_keys(array_filter($linhas, fn (string $v) => $v === '')),
            'repetidos' => array_values(array_map(fn (array $ns) => ['valor' => $linhas[$ns[0]], 'linhas' => $ns], array_filter($por, fn (array $ns) => count($ns) > 1)))];
    }

    /** Grava a lista da peça, trocando a anterior. Recusa com vazia ou repetido, dizendo as linhas. */
    public function guardar(int $businessId, int $itemId, string $texto): array
    {
        $this->peca($businessId, $itemId);
        $c = self::conferir($texto);
        if ($c['linhas'] === 0) {
            throw new \DomainException('A lista está vazia.');
        }
        if ($c['vazias'] !== [] || $c['repetidos'] !== []) {
            throw new \DomainException(trim(($c['vazias'] !== [] ? 'Linha vazia: '.implode(', ', array_slice($c['vazias'], 0, 10)).'. ' : '')
                .implode(' ', array_map(fn (array $r) => "\"{$r['valor']}\" repetido nas linhas ".implode(', ', array_slice($r['linhas'], 0, 10)).'.', array_slice($c['repetidos'], 0, 5)))));
        }
        DB::transaction(function () use ($businessId, $itemId, $texto) {
            DB::table('comvis_dados_variaveis')->where('business_id', $businessId)->where('os_item_id', $itemId)->delete();
            foreach (array_chunk(self::linhas($texto), 500, true) as $lote) {
                DB::table('comvis_dados_variaveis')->insert(array_map(fn (int $n, string $v) => ['business_id' => $businessId, 'os_item_id' => $itemId, 'linha' => $n, 'valor' => mb_substr($v, 0, 500),
                    'situacao' => 'ok', 'created_at' => now(), 'updated_at' => now()], array_keys($lote), $lote));
            }
        });

        return $this->resumo($businessId, $itemId);
    }

    /** @param list<int> $linhas */
    public function marcar(int $businessId, int $itemId, array $linhas, string $situacao): array
    {
        $this->peca($businessId, $itemId);
        $de = $situacao === 'reimpresso' ? ['falhou'] : ['ok', 'reimpresso'];
        $n = DB::table('comvis_dados_variaveis')->where('business_id', $businessId)->where('os_item_id', $itemId)->whereIn('linha', $linhas)->whereIn('situacao', $de)
            ->update(['situacao' => $situacao, 'updated_at' => now()]);
        if ($n === 0) {
            throw new \DomainException('Nenhuma dessas linhas mudou. Confira os números.');
        }

        return $this->resumo($businessId, $itemId);
    }

    /** @return array{total: int, falhou: list<array{linha: int, valor: string}>} o que reimprimir */
    public function resumo(int $businessId, int $itemId): array
    {
        $q = DB::table('comvis_dados_variaveis')->where('business_id', $businessId)->where('os_item_id', $itemId);

        return ['total' => (clone $q)->count(), 'falhou' => $q->where('situacao', 'falhou')->orderBy('linha')->get(['linha', 'valor'])->map(fn ($l) => ['linha' => (int) $l->linha, 'valor' => (string) $l->valor])->all()];
    }

    /** @return array<int, string> número da linha => valor; a última quebra não conta como linha */
    private static function linhas(string $texto): array
    {
        $l = explode("\n", rtrim(str_replace(["\r\n", "\r"], "\n", $texto), "\n"));
        if ($l === ['']) {
            return [];
        }

        return array_combine(range(1, count($l)), array_map('trim', $l));
    }

    private function peca(int $businessId, int $itemId): void
    {
        DB::table('comvis_os_itens')->where('business_id', $businessId)->where('id', $itemId)->exists() || throw (new ModelNotFoundException)->setModel(\Modules\ComunicacaoVisual\Entities\OsItem::class, [$itemId]);
    }
}
