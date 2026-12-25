<?php

declare(strict_types=1);

namespace App\Services\Funcoes;

use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Funções que cada empresa liga quando quiser. O catálogo mora na config do módulo dono, em
 * `<area>.funcoes`: chave → rotulo, ajuda e, se houver, `ajustes` (campo → rotulo, tipo, padrao,
 * min, max, opcoes). Tudo nasce desligado: sem linha no banco, a função não existe para a empresa.
 *
 * Tier 0: a empresa vem sempre no parâmetro, nunca da sessão. Assim jobs e páginas públicas leem o
 * mesmo que a tela.
 */
final class FuncoesDaEmpresa
{
    /** @return array<string, array<string, mixed>> */
    public static function catalogo(string $area): array
    {
        return (array) config($area.'.funcoes', []);
    }

    public function ligada(int $businessId, string $area, string $funcao): bool
    {
        $this->exigirNoCatalogo($area, $funcao);

        return (bool) DB::table('empresa_funcoes')->where('business_id', $businessId)
            ->where('area', $area)->where('funcao', $funcao)->value('ligada');
    }

    /** Recusa com mensagem de gente quando a função está desligada. */
    public function exigir(int $businessId, string $area, string $funcao): void
    {
        if (! $this->ligada($businessId, $area, $funcao)) {
            throw new DomainException('"'.(self::catalogo($area)[$funcao]['rotulo'] ?? $funcao).'" está desligada nesta empresa. Ligue em Funções.');
        }
    }

    /** Valor do ajuste gravado, ou o padrão do catálogo. */
    public function ajuste(int $businessId, string $area, string $funcao, string $campo): mixed
    {
        $this->exigirNoCatalogo($area, $funcao);
        $def = self::catalogo($area)[$funcao]['ajustes'][$campo] ?? throw new InvalidArgumentException("Ajuste desconhecido: {$area}.{$funcao}.{$campo}");
        $json = DB::table('empresa_funcoes')->where('business_id', $businessId)->where('area', $area)->where('funcao', $funcao)->value('ajustes');
        $gravado = is_string($json) ? (json_decode($json, true) ?: []) : [];

        return $gravado[$campo] ?? $def['padrao'];
    }

    /** @param  array<string, mixed>  $ajustes */
    public function definir(int $businessId, string $area, string $funcao, bool $ligada, array $ajustes = [], ?int $autorId = null): void
    {
        $this->exigirNoCatalogo($area, $funcao);
        $limpos = [];
        foreach ((array) (self::catalogo($area)[$funcao]['ajustes'] ?? []) as $campo => $def) {
            if (array_key_exists($campo, $ajustes) && $ajustes[$campo] !== null && $ajustes[$campo] !== '') {
                $limpos[$campo] = $this->conferir($def, $ajustes[$campo]);
            }
        }
        DB::transaction(function () use ($businessId, $area, $funcao, $ligada, $limpos, $autorId) {
            $chave = ['business_id' => $businessId, 'area' => $area, 'funcao' => $funcao];
            DB::table('empresa_funcoes')->insertOrIgnore($chave + ['ligada' => false, 'created_at' => now(), 'updated_at' => now()]);
            $antes = DB::table('empresa_funcoes')->where($chave)->lockForUpdate()->first(['ligada', 'ajustes']);
            $guardados = array_merge(json_decode((string) $antes->ajustes, true) ?: [], $limpos);
            DB::table('empresa_funcoes')->where($chave)->update([
                'ligada' => $ligada, 'ajustes' => json_encode($guardados, JSON_THROW_ON_ERROR), 'alterada_por' => $autorId, 'updated_at' => now(),
            ]);
            activity('funcoes')->withProperties($chave + ['antes' => (bool) $antes->ligada, 'depois' => $ligada, 'ajustes' => $guardados, 'user_id' => $autorId])
                ->log($ligada ? 'funcao_ligada' : 'funcao_desligada');
        });
    }

    /**
     * O catálogo da área com a situação da empresa, para a tela.
     *
     * @return list<array<string, mixed>>
     */
    public function lista(int $businessId, string $area): array
    {
        $linhas = DB::table('empresa_funcoes')->where('business_id', $businessId)->where('area', $area)->get()->keyBy('funcao');
        $out = [];
        foreach (self::catalogo($area) as $chave => $def) {
            $g = json_decode((string) ($linhas[$chave]->ajustes ?? ''), true) ?: [];
            $out[] = [
                'chave' => $chave,
                'grupo' => (string) ($def['grupo'] ?? ''),
                'rotulo' => (string) $def['rotulo'],
                'ajuda' => (string) ($def['ajuda'] ?? ''),
                'ligada' => (bool) ($linhas[$chave]->ligada ?? false),
                'ajustes' => collect((array) ($def['ajustes'] ?? []))->map(fn (array $a, string $c) => [
                    'campo' => $c, 'rotulo' => (string) $a['rotulo'], 'tipo' => (string) $a['tipo'], 'valor' => $g[$c] ?? $a['padrao'],
                    'opcoes' => $a['opcoes'] ?? null, 'min' => $a['min'] ?? null, 'max' => $a['max'] ?? null,
                ])->values()->all(),
            ];
        }

        return $out;
    }

    /** @param  array<string, mixed>  $def */
    private function conferir(array $def, mixed $valor): mixed
    {
        $rotulo = (string) $def['rotulo'];
        if ($def['tipo'] === 'sim_nao') {
            return filter_var($valor, FILTER_VALIDATE_BOOLEAN);
        }
        if ($def['tipo'] === 'opcao') {
            return array_key_exists((string) $valor, (array) $def['opcoes']) ? (string) $valor : throw new DomainException("{$rotulo}: escolha uma opção da lista.");
        }
        if ($def['tipo'] === 'texto') {
            return mb_substr(trim((string) $valor), 0, (int) ($def['max'] ?? 191));
        }
        if (! is_numeric($valor)) {
            throw new DomainException("{$rotulo}: informe um número.");
        }
        $n = $def['tipo'] === 'inteiro' ? (int) $valor : round((float) $valor, 2);
        if ($n < ($def['min'] ?? 0) || $n > ($def['max'] ?? PHP_INT_MAX)) {
            throw new DomainException("{$rotulo}: use um valor entre ".($def['min'] ?? 0).' e '.($def['max'] ?? PHP_INT_MAX).'.');
        }

        return $n;
    }

    private function exigirNoCatalogo(string $area, string $funcao): void
    {
        if (! array_key_exists($funcao, self::catalogo($area))) {
            throw new InvalidArgumentException("Função desconhecida: {$area}.{$funcao}");
        }
    }
}
