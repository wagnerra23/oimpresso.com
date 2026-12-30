<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MigracaoDeEmpresa\MigracaoRecusada;
use App\Services\MigracaoDeEmpresa\Migrador;
use App\Services\MigracaoDeEmpresa\Volta;
use Illuminate\Console\Command;

/**
 * Move os dados de uma empresa do grupo para outra, mantendo os ids. Migrar em produção exige o sim do [W].
 *
 * 1. Prévia, só leitura:      php artisan empresa:migrar 98 99
 * 2. Ensaio, grava e desfaz:  php artisan empresa:migrar 98 99 --decisoes=/caminho/decisoes.json --ensaiar
 * 3. Para valer:              php artisan empresa:migrar 98 99 --decisoes=/caminho/decisoes.json --gravar=98:99
 * 4. Voltar:                  php artisan empresa:migrar 98 99 --voltar=ID [--gravar=98:99]
 *
 * O ensaio trava as linhas das duas empresas enquanto roda: é para a cópia do banco ou para o sistema parado.
 * Ensaio e gravação só rodam com MIGRACAO_EMPRESA_LIGADA=true. O arquivo de decisões tem ids e papéis, nunca vai ao repositório:
 *   {"contatos": {"ID_NO_DESTINO": ID_NA_ORIGEM}, "usuarios": {"ID": "Nome do papel no destino", "ID": null}}
 */
class EmpresaMigrarCommand extends Command
{
    protected $signature = 'empresa:migrar
        {origem : business_id de onde os dados saem}
        {destino : business_id para onde vão}
        {--decisoes= : arquivo JSON com o cliente escolhido em cada repetição e o papel de cada usuário}
        {--ensaiar : move, confere e desfaz tudo no fim}
        {--gravar= : move para valer; repita as duas empresas, ORIGEM:DESTINO}
        {--voltar= : desfaz a migração com este número; sem --gravar só ensaia a volta}';

    protected $description = 'Move os dados de uma empresa do grupo para outra (prévia por padrão; desligada sem MIGRACAO_EMPRESA_LIGADA)';

    public function handle(): int
    {
        $origem = (int) $this->argument('origem');
        $destino = (int) $this->argument('destino');
        $gravar = $this->option('gravar') !== null;
        if ($origem <= 0 || $destino <= 0 || $origem === $destino) {
            $this->error('Informe duas empresas diferentes.');

            return self::INVALID;
        }
        if ($gravar && $this->option('gravar') !== "{$origem}:{$destino}") {
            $this->error("Para gravar, use --gravar={$origem}:{$destino}. Nada foi alterado.");

            return self::INVALID;
        }
        $escreve = $gravar || $this->option('ensaiar') || $this->option('voltar') !== null;
        if ($escreve && ! config('migracao_empresa.ligada')) {
            $this->error('A rotina está desligada (MIGRACAO_EMPRESA_LIGADA). Só a prévia roda. Nada foi alterado.');

            return self::FAILURE;
        }
        $decisoes = $this->decisoes();
        if ($decisoes === null) {
            $this->error('O arquivo de --decisoes não existe ou não é um JSON válido.');

            return self::INVALID;
        }

        $inicio = microtime(true);
        try {
            if ($this->option('voltar') !== null) {
                $r = (new Volta())->desfazer((int) $this->option('voltar'), $gravar);
                $this->info(($gravar ? 'Migração desfeita' : 'Ensaio da volta, nada gravado').": {$r['voltaram']} linhas voltam, {$r['acompanharam']} nascidas depois acompanham, {$r['mudados_depois']} valores mudados depois ficam como estão.");

                return self::SUCCESS;
            }

            $migrador = new Migrador($origem, $destino, $decisoes);
            if (! $escreve) {
                return $this->previa($migrador->prever());
            }
            $r = $migrador->mover($gravar);
        } catch (MigracaoRecusada $e) {
            $this->error('Recusado. Nada foi alterado:');
            foreach ($e->motivos as $m) {
                $this->line(" - {$m}");
            }

            return self::FAILURE;
        }

        $this->table(['Tabela', 'Linhas movidas'], array_map(null, array_keys($r['movidas']), array_values($r['movidas'])));
        foreach ($r['resumo'] as $nome => $n) {
            $this->line(str_replace('_', ' ', $nome).": {$n}");
        }
        $this->line('Ficam na origem: '.implode(', ', array_map(fn (string $t, int $n): string => "{$t} ({$n})", array_keys($r['ficaram']), $r['ficaram'])));
        $this->info(sprintf('%s em %d s. Contagens, valores e ligações conferem.', $gravar ? "Migração {$r['migracao']} gravada" : 'Ensaio feito e desfeito, nada gravado', (int) round(microtime(true) - $inicio)));

        return self::SUCCESS;
    }

    /** @param array{tabelas: list<array{tabela: string, origem: int, destino: int, acao: string}>, clientes: int, impedimentos: list<string>, avisos: list<string>} $p */
    private function previa(array $p): int
    {
        $this->table(['Tabela', 'Na origem', 'No destino', 'O que acontece'], array_map('array_values', $p['tabelas']));
        $this->line("Clientes nas duas empresas, que serão unidos: {$p['clientes']}");
        foreach ($p['avisos'] as $a) {
            $this->line("Aviso: {$a}");
        }
        foreach ($p['impedimentos'] as $i) {
            $this->warn("Impede: {$i}");
        }
        $this->info('Prévia: nada foi gravado. '.($p['impedimentos'] === [] ? 'Pode ensaiar.' : count($p['impedimentos']).' pontos a resolver antes.'));

        return $p['impedimentos'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @return array{contatos?: array<int|string, int>, usuarios?: array<int|string, string|null>}|null */
    private function decisoes(): ?array
    {
        $arquivo = $this->option('decisoes');
        if ($arquivo === null) {
            return [];
        }
        $lido = is_file((string) $arquivo) ? json_decode((string) file_get_contents((string) $arquivo), true) : null;

        return is_array($lido) ? $lido : null;
    }
}
