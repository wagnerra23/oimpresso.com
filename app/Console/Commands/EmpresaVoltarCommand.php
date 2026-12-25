<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Backup\ExportacaoEmpresa\TabelasDaEmpresa;
use App\Business;
use App\Services\Acesso\RegistroDeAcesso;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Traz de volta os dados de UMA empresa a partir de uma cópia de segurança restaurada em outra conexão,
 * sem tocar nas outras. Sem `--gravar`, só mostra o que mudaria. Por padrão devolve o que sumiu; com
 * `--exato`, também desfaz o que mudou e tira o que nasceu depois da cópia.
 *
 * As linhas dos dois lados saem de `TabelasDaEmpresa`, que nunca devolve consulta sem o filtro da empresa.
 * Credencial, senha e certificado não voltam: a regra é a mesma da exportação.
 */
final class EmpresaVoltarCommand extends Command
{
    protected $signature = 'empresa:voltar {empresa : id da empresa} {--conexao= : Conexão com a cópia restaurada} {--exato : Também desfaz mudança e tira o que veio depois} {--gravar : Grava; sem isto só mostra}';

    protected $description = 'Volta uma empresa ao que era na cópia de segurança, sem mexer nas outras';

    private const LOTE = 500;

    /** Registro do que aconteceu não anda para trás. */
    private const FORA = ['activity_log', 'acesso_entradas', 'acesso_aparelhos', 'acesso_leituras', 'acesso_uso', 'support_access_logs'];

    public function handle(TabelasDaEmpresa $tabelas): int
    {
        $biz = (int) $this->argument('empresa');
        $copia = (string) $this->option('conexao');
        $config = config("database.connections.{$copia}");
        if ($copia === '' || $copia === config('database.default') || ! is_array($config) || ($config['database'] ?? null) === DB::getDatabaseName()) {
            $this->error('Informe em --conexao o banco com a cópia restaurada, separado do banco em uso.');

            return self::INVALID;
        }
        $empresa = Business::query()->find($biz);
        if ($empresa === null || ! DB::connection($copia)->table('business')->where('id', $biz)->exists()) {
            $this->error('Esta empresa não está nos dois bancos.');

            return self::INVALID;
        }

        $gravar = (bool) $this->option('gravar');
        $plano = [];
        $semId = [];
        foreach ($tabelas->tabelas() as $t) {
            if (in_array($t, self::FORA, true) || ! Schema::connection($copia)->hasTable($t)) {
                continue;
            }
            if (! Schema::hasColumn($t, 'id')) {
                $semId[] = $t;

                continue;
            }
            $d = $this->diferenca($tabelas, $t, $biz, $copia);
            if (array_filter($d) !== []) {
                $plano[$t] = $d;
            }
        }
        $exato = (bool) $this->option('exato');
        $this->table(['Tabela', 'Volta', 'Mudou depois', 'Nasceu depois'], array_map(fn ($t, $d) => [$t, count($d['some']), count($d['muda']), count($d['nasceu'])], array_keys($plano), $plano));
        if ($semId !== []) {
            $this->line('Sem número próprio, ficam como estão: '.implode(', ', $semId).'.');
        }
        if (! $gravar) {
            $this->line('Nada foi gravado. Para gravar, repita com --gravar'.($exato ? '' : ' (sem --exato, só volta o que sumiu)').'.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($plano, $exato, $tabelas, $biz, $copia, $empresa): void {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            try {
                foreach ($plano as $t => $d) {
                    foreach (array_chunk($d['some'], self::LOTE) as $ids) {
                        DB::table($t)->insert($this->linhas($tabelas, $t, $biz, $copia, $ids));
                    }
                    if (! $exato) {
                        continue;
                    }
                    foreach (array_chunk($d['muda'], self::LOTE) as $ids) {
                        foreach ($this->linhas($tabelas, $t, $biz, $copia, $ids) as $l) {
                            DB::table($t)->where('id', $l['id'])->update($l);
                        }
                    }
                    foreach (array_chunk($d['nasceu'], self::LOTE) as $ids) {
                        DB::table($t)->whereIn('id', $ids)->delete();
                    }
                }
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1');
            }
            app(RegistroDeAcesso::class)->aconteceu($empresa, 'empresa_voltou_da_copia', $biz, ['exato' => $exato,
                'tabelas' => array_map(fn ($d) => ['voltou' => count($d['some']), 'desfez' => $exato ? count($d['muda']) : 0, 'tirou' => $exato ? count($d['nasceu']) : 0], $plano)]);
        });
        $this->info('Pronto.');

        return self::SUCCESS;
    }

    /** @return array{some: array<int, int|string>, muda: array<int, int|string>, nasceu: array<int, int|string>} */
    private function diferenca(TabelasDaEmpresa $tabelas, string $t, int $biz, string $copia): array
    {
        $antes = $this->impressoes($tabelas, $t, $biz, $copia, $copia);
        $agora = $this->impressoes($tabelas, $t, $biz, null, $copia);
        $some = array_keys(array_diff_key($antes, $agora));
        if ($some !== []) {
            // O número pode ter ido parar em outra empresa ou outro pai: linha que existe não se escreve por cima.
            $ocupados = [];
            foreach (array_chunk($some, self::LOTE) as $ids) {
                $ocupados = array_merge($ocupados, DB::table($t)->whereIn('id', $ids)->pluck('id')->all());
            }
            $some = array_values(array_diff($some, $ocupados));
        }

        return ['some' => $some, 'muda' => array_keys(array_filter(array_intersect_key($antes, $agora), fn ($h, $id) => $h !== $agora[$id], ARRAY_FILTER_USE_BOTH)),
            'nasceu' => array_keys(array_diff_key($agora, $antes))];
    }

    /** @return array<int|string, string> id => impressão da linha */
    private function impressoes(TabelasDaEmpresa $tabelas, string $t, int $biz, ?string $conexao, string $copia): array
    {
        $saida = [];
        foreach ($this->consulta($tabelas, $t, $biz, $conexao, $copia)->orderBy('id')->cursor() as $l) {
            $saida[$l->id] = md5(serialize((array) $l));
        }

        return $saida;
    }

    /** @param  array<int, int|string>  $ids @return array<int, array<string, mixed>> */
    private function linhas(TabelasDaEmpresa $tabelas, string $t, int $biz, string $copia, array $ids): array
    {
        return $this->consulta($tabelas, $t, $biz, $copia, $copia)->whereIn('id', $ids)->get()->map(fn ($l) => (array) $l)->all();
    }

    /** A mesma consulta filtrada, no banco pedido, só com as colunas que existem nos dois e que se gravam. */
    private function consulta(TabelasDaEmpresa $tabelas, string $t, int $biz, ?string $conexao, string $copia): \Illuminate\Database\Query\Builder
    {
        $geradas = array_map(fn ($l) => $l->n, DB::select("SELECT COLUMN_NAME n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND EXTRA LIKE '%GENERATED%'", [$t]));
        $colunas = array_values(array_diff(array_intersect($tabelas->colunas($t), Schema::connection($copia)->getColumnListing($t)), $geradas));
        $q = $tabelas->consulta($t, $biz, $conexao)->select($colunas);

        return $q;
    }
}
