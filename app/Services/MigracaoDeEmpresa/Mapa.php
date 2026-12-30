<?php

declare(strict_types=1);

namespace App\Services\MigracaoDeEmpresa;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** O que o banco diz de si mesmo: tabelas com empresa, chaves únicas, gatilhos e ligações. Só leitura. */
final class Mapa
{
    /** @var array<string, string|null> tabela com business_id => coluna da chave primária (null = composta ou ausente) */
    public readonly array $tabelas;

    /** @var array<string, array<string, list<string>>> tabela => índice => colunas, só índice único com business_id */
    public readonly array $unicas;

    /** @var array<string, true> tabelas com gatilho BEFORE UPDATE */
    public readonly array $travadas;

    /** @var list<array{tabela: string, coluna: string, pai: string}> */
    public readonly array $vinculos;

    /** @var array<string, array<string, string>> tabela => coluna => extra (ex.: "on update CURRENT_TIMESTAMP") */
    private array $colunas = [];

    /** @param array<string, mixed> $regras config('migracao_empresa') */
    public function __construct(private readonly array $regras)
    {
        foreach ($this->ler('SELECT c.table_name t, c.column_name c, c.extra e FROM information_schema.columns c JOIN information_schema.tables b
            ON b.table_schema = c.table_schema AND b.table_name = c.table_name AND b.table_type = \'BASE TABLE\' WHERE c.table_schema = DATABASE()') as $l) {
            $this->colunas[$l->t][$l->c] = strtolower((string) $l->e);
        }

        $indices = [];
        foreach ($this->ler('SELECT table_name t, index_name i, column_name c FROM information_schema.statistics
            WHERE table_schema = DATABASE() AND non_unique = 0 ORDER BY table_name, index_name, seq_in_index') as $l) {
            $indices[$l->t][$l->i][] = $l->c;
        }
        $tabelas = $unicas = [];
        foreach ($this->colunas as $t => $colunas) {
            if (! isset($colunas['business_id'])) {
                continue;
            }
            $pk = $indices[$t]['PRIMARY'] ?? [];
            $tabelas[$t] = count($pk) === 1 && $pk[0] !== 'business_id' ? $pk[0] : null;
            $unicas[$t] = array_filter($indices[$t] ?? [], static fn (array $c): bool => in_array('business_id', $c, true));
        }
        ksort($tabelas);
        $this->tabelas = $tabelas;
        $this->unicas = $unicas;

        $this->travadas = array_fill_keys(array_column($this->ler('SELECT DISTINCT event_object_table t FROM information_schema.triggers
            WHERE trigger_schema = DATABASE() AND event_manipulation = \'UPDATE\' AND action_timing = \'BEFORE\''), 't'), true);

        $vinculos = [];
        foreach ($this->ler('SELECT table_name t, column_name c, referenced_table_name p FROM information_schema.key_column_usage
            WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL AND referenced_column_name = \'id\'') as $l) {
            $vinculos["{$l->t}.{$l->c}"] = ['tabela' => $l->t, 'coluna' => $l->c, 'pai' => $l->p];
        }
        foreach ($this->regras['vinculos'] as $t => $porColuna) {
            foreach ($porColuna as $c => $pai) {
                if ($this->tem($t, $c)) {
                    $vinculos["{$t}.{$c}"] ??= ['tabela' => $t, 'coluna' => $c, 'pai' => $pai];
                }
            }
        }
        // O cliente é o registro mais apontado, e boa parte das colunas não tem chave estrangeira.
        foreach ($this->colunas as $t => $colunas) {
            foreach (array_keys($colunas) as $c) {
                if (Str::endsWith($c, ['contact_id', 'contato_id', 'cliente_id']) || in_array($c, $this->regras['colunas_de_contato'], true)) {
                    if (! ($t === 'contacts' && $c === 'contact_id')) { // contacts.contact_id é o código do cliente, não um id
                        $vinculos["{$t}.{$c}"] ??= ['tabela' => $t, 'coluna' => $c, 'pai' => 'contacts'];
                    }
                }
            }
        }
        $saida = [];
        foreach ($vinculos as $v) {
            if ($v['pai'] !== 'business') {
                $saida[] = ['tabela' => (string) $v['tabela'], 'coluna' => (string) $v['coluna'], 'pai' => (string) $v['pai']];
            }
        }
        $this->vinculos = $saida;
    }

    public function tem(string $tabela, string $coluna): bool
    {
        return isset($this->colunas[$tabela][$coluna]);
    }

    public function fica(string $tabela): bool
    {
        return Str::is($this->regras['ficam'], $tabela);
    }

    /** Mantém `updated_at` e parecidas quando a coluna se atualiza sozinha no UPDATE. @return array<string, \Illuminate\Contracts\Database\Query\Expression> */
    public function semMexerNaData(string $tabela): array
    {
        $saida = [];
        foreach ($this->colunas[$tabela] ?? [] as $c => $extra) {
            if (str_contains($extra, 'on update')) {
                $saida[$c] = DB::raw("`{$c}`");
            }
        }

        return $saida;
    }

    /** @return list<object> */
    private function ler(string $sql): array
    {
        // O MySQL 8 devolve o nome da coluna em maiúscula em algumas visões; o apelido garante a caixa.
        return array_map(static fn (object $l): object => (object) array_change_key_case((array) $l), DB::select($sql));
    }
}
