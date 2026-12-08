<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\UsabilidadeEvento;
use App\Scopes\ScopeByBusiness;
use App\Services\Usabilidade\RelatorioUsabilidade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * usabilidade:relatorio — agrega o uso real das tarefas principais (tabela
 * `usabilidade_eventos`) por tarefa: mediana e p90 de tempo, taxa de conclusão,
 * cliques médios e erros por tentativa.
 *
 * Padrão do repo (igual route-hits:export): por padrão IMPRIME (dry-run).
 *   --write   regrava a seção gerada de
 *             memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md (entre os
 *             marcadores usabilidade-uso-real:inicio/fim). Só dado agregado — sem
 *             valor, sem pessoa. Não rodar no servidor de produção: lá o arquivo é
 *             checkout do git (proibicoes §"arquivo no servidor"); copie a saída.
 *   --salvar  grava o agregado em storage/app/usabilidade/<empresa>-<data>.json
 *             (é o que o agendamento diário faz — retrato de cada dia, fora do git).
 *
 * PHP puro, sem node (§5 2026-08-08: o cron do Hostinger não enxerga o node).
 *
 *   php artisan usabilidade:relatorio 1 --dias=7
 *   php artisan usabilidade:relatorio --todas --salvar
 */
class UsabilidadeRelatorioCommand extends Command
{
    public const MARCA_INICIO = '<!-- usabilidade-uso-real:inicio -->';

    public const MARCA_FIM = '<!-- usabilidade-uso-real:fim -->';

    public const DOC = 'memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md';

    protected $signature = 'usabilidade:relatorio
        {business? : ID da empresa}
        {--dias=7 : Janela em dias}
        {--todas : Todas as empresas com evento na janela}
        {--salvar : Grava o agregado em storage/app/usabilidade/}
        {--write : Regrava a seção gerada de USABILIDADE-POR-TAREFA.md (uma empresa)}
        {--detail : Mostra abandonos e campos por tarefa}';

    protected $description = 'Agrega o uso real das tarefas (tempo mediana/p90, conclusão, cliques, erros) por empresa.';

    public function handle(RelatorioUsabilidade $relatorio): int
    {
        $dias = max(1, (int) $this->option('dias'));
        $desde = now()->subDays($dias);

        $empresas = $this->empresas($desde);
        if ($empresas === null) {
            return self::FAILURE;
        }
        if ($empresas === []) {
            $this->info("Nenhum evento de usabilidade nos últimos {$dias} dias.");

            return self::SUCCESS;
        }

        foreach ($empresas as $businessId) {
            $dados = $relatorio->porTarefa($businessId, $desde);
            $this->line("Empresa {$businessId} — últimos {$dias} dias");
            $this->imprimir($dados);

            if ($this->option('salvar')) {
                $arquivo = sprintf('usabilidade/%d-%s.json', $businessId, now()->format('Y-m-d'));
                Storage::disk('local')->put($arquivo, (string) json_encode([
                    'business_id' => $businessId,
                    'janela_dias' => $dias,
                    'gerado_em'   => now()->toIso8601String(),
                    'tarefas'     => $dados,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $this->line("  gravado: storage/app/{$arquivo}");
            }
        }

        if ($this->option('write')) {
            if (count($empresas) !== 1) {
                $this->error('--write grava UMA empresa: passe o ID da empresa.');

                return self::FAILURE;
            }

            return $this->gravarDoc($empresas[0], $dias, $relatorio->porTarefa($empresas[0], $desde));
        }

        return self::SUCCESS;
    }

    /** @return list<int>|null */
    private function empresas(\Carbon\CarbonInterface $desde): ?array
    {
        if ($this->option('todas')) {
            // SUPERADMIN: CLI sem sessão — lista as empresas que têm evento na janela.
            return UsabilidadeEvento::withoutGlobalScope(ScopeByBusiness::class)
                ->where('created_at', '>=', $desde)
                ->distinct()
                ->orderBy('business_id')
                ->pluck('business_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $id = (int) $this->argument('business');
        if ($id <= 0) {
            $this->error('Informe o ID da empresa ou use --todas.');

            return null;
        }

        return [$id];
    }

    /** @param array<string, array<string, int|float|null>> $dados */
    private function imprimir(array $dados): void
    {
        if ($dados === []) {
            $this->line('  (sem eventos)');

            return;
        }
        $cab = ['Tarefa', 'Tentativas', 'Conclusão %', 'Mediana', 'p90', 'Cliques', 'Erros valid.', 'Erros console'];
        if ($this->option('detail')) {
            array_push($cab, 'Abandonos', 'Campos');
        }
        $linhas = [];
        foreach ($dados as $tarefa => $m) {
            $l = [
                $tarefa, $m['tentativas'], self::fmt($m['taxa_conclusao']),
                self::segundos($m['mediana_ms']), self::segundos($m['p90_ms']),
                self::fmt($m['cliques_medio']), self::fmt($m['erros_validacao']), self::fmt($m['erros_console']),
            ];
            if ($this->option('detail')) {
                array_push($l, $m['abandonos'], self::fmt($m['campos_medio']));
            }
            $linhas[] = $l;
        }
        $this->table($cab, $linhas);
    }

    /** @param array<string, array<string, int|float|null>> $dados */
    public static function markdown(int $businessId, int $dias, array $dados, string $geradoEm): string
    {
        $md = "Empresa {$businessId} · últimos {$dias} dias · gerado em {$geradoEm} por `php artisan usabilidade:relatorio {$businessId} --dias={$dias} --write`. Não editar à mão.\n\n";
        if ($dados === []) {
            return $md."_Sem eventos na janela._\n";
        }
        $md .= "| Tarefa | Tentativas | Conclusão | Tempo mediana | Tempo p90 | Cliques (média) | Erros de validação / tentativa | Erros de console / tentativa |\n";
        $md .= "|---|---|---|---|---|---|---|---|\n";
        foreach ($dados as $tarefa => $m) {
            $md .= sprintf(
                "| %s | %d | %s%% | %s | %s | %s | %s | %s |\n",
                $tarefa, $m['tentativas'], self::fmt($m['taxa_conclusao']),
                self::segundos($m['mediana_ms']), self::segundos($m['p90_ms']),
                self::fmt($m['cliques_medio']), self::fmt($m['erros_validacao']), self::fmt($m['erros_console']),
            );
        }

        return $md;
    }

    /** @param array<string, array<string, int|float|null>> $dados */
    private function gravarDoc(int $businessId, int $dias, array $dados): int
    {
        $caminho = base_path(self::DOC);
        $texto = is_file($caminho) ? (string) file_get_contents($caminho) : '';
        $i = strpos($texto, self::MARCA_INICIO);
        $f = strpos($texto, self::MARCA_FIM);
        if ($i === false || $f === false || $f < $i) {
            $this->error('Marcadores da seção gerada não encontrados em '.self::DOC);

            return self::FAILURE;
        }
        $bloco = self::MARCA_INICIO."\n".self::markdown($businessId, $dias, $dados, now()->format('Y-m-d'))."\n";
        $novo = substr($texto, 0, $i).$bloco.substr($texto, $f);
        file_put_contents($caminho, $novo);
        $this->info('Seção gerada regravada em '.self::DOC);

        return self::SUCCESS;
    }

    private static function fmt(int|float|null $v): string
    {
        return $v === null ? '—' : str_replace('.', ',', (string) $v);
    }

    private static function segundos(?int $ms): string
    {
        return $ms === null ? '—' : str_replace('.', ',', (string) round($ms / 1000, 1)).' s';
    }
}
