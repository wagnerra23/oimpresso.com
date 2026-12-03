<?php

declare(strict_types=1);

namespace Modules\Associacoes\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Services\CompletarDossies;

/**
 * Leva os dados do antigo Gerente de Associações para os dossiês (ADR 0477 · US-ASSOC-030). A regra está
 * no {@see CompletarDossies}; aqui só a impressão e a confirmação.
 *
 *  - Por padrão SIMULA: imprime, por entidade, o que mudaria, as ligações ficha ↔ mapa e as leis.
 *  - Grava só com `--aplicar`, numa transação; em produção pede confirmação. Idempotente.
 *  - `--business` é a empresa da plataforma (padrão 1).
 */
class CompletarDossiesCommand extends Command
{
    protected $signature = 'associacoes:completar-dossies
        {--business=1 : empresa da plataforma}
        {--aplicar : grava de verdade (sem isto é simulação)}';

    protected $description = 'Associações: normaliza o interno do Gerente, liga as fichas ao mapa e relata as leis — simulação por padrão';

    public function handle(CompletarDossies $servico): int
    {
        if (! Schema::hasTable('assoc_mapa') || ! Schema::hasColumn('assoc_mapa', 'associacao_id')) {
            $this->error('Rode as migrations do Modules/Associacoes antes (assoc_mapa.associacao_id).');

            return self::FAILURE;
        }
        $biz = (int) $this->option('business');
        $plano = $servico->planejar($biz);
        $this->imprimir($plano);
        $r = $plano['resumo'];
        $resumo = sprintf('%d entidade(s): %d a completar; fichas: %d a ligar, %d já ligadas, %d sem par, %d em conflito.',
            $r['entidades'], $r['a_mudar'], $r['a_ligar'], $r['ja_ligadas'], $r['sem_par'], $r['conflitos']);

        if (! $this->option('aplicar')) {
            $this->info('Simulação: nada foi gravado. '.$resumo.' Use --aplicar para gravar.');

            return self::SUCCESS;
        }
        if ($r['a_mudar'] === 0 && $r['a_ligar'] === 0) {
            $this->info('Nada a gravar. '.$resumo);

            return self::SUCCESS;
        }
        if (app()->environment('production') && ! $this->confirm("Gravar na empresa {$biz} em PRODUÇÃO? {$resumo}")) {
            $this->warn('Cancelado.');

            return self::FAILURE;
        }
        $gravado = $servico->aplicar($biz);
        $this->info(sprintf('Gravado: %d entidade(s) completada(s), %d ficha(s) ligada(s).', $gravado['resumo']['a_mudar'], $gravado['resumo']['a_ligar']));

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $plano */
    private function imprimir(array $plano): void
    {
        $this->line('<comment>a. Entidades do mapa</comment>');
        $this->table(['#', 'Entidade', 'Onde', 'O que muda', 'Leis F/E/M'], array_map(fn ($e) => [
            $e['id'],
            mb_strimwidth($e['entidade'], 0, 30, '…'),
            trim(($e['cidade'] ?? '').'/'.($e['uf'] ?? ''), '/') ?: '—',
            implode('; ', [...$e['mudancas'], ...array_map(fn ($a) => 'conferir: '.$a, $e['avisos'])]) ?: '—',
            $e['leis']['federal'].'/'.$e['leis']['estadual'].'/'.$e['leis']['municipal'],
        ], $plano['entidades']));

        $this->line('<comment>b. Fichas de associação ↔ linha do mapa</comment>');
        $this->table(['Ficha', 'Associação', 'Situação', 'Linha do mapa', 'Detalhe'], array_map(fn ($l) => [
            $l['associacao_id'],
            $l['associacao'],
            $l['situacao'],
            $l['mapa_id'] !== null ? '#'.$l['mapa_id'].' '.$l['entidade'] : '—',
            $l['detalhe'],
        ], $plano['ligacoes']));
        $semPar = array_filter($plano['ligacoes'], fn ($l) => in_array($l['situacao'], ['sem_par', 'ambigua', 'conflito'], true));
        if ($semPar !== []) {
            $this->warn('Não casaram: '.implode(', ', array_map(fn ($l) => $l['associacao'].' ('.$l['detalhe'].')', $semPar)).'.');
        }

        $this->line('<comment>c. Leis</comment>');
        $est = $plano['sem_lei']['estadual'];
        $mun = $plano['sem_lei']['municipal'];
        $this->line('UFs sem nenhuma lei estadual na biblioteca: '.($est === [] ? 'nenhuma' : implode(', ', array_map(fn ($uf, $n) => "{$uf} ({$n})", array_keys($est), $est))));
        $this->line('Cidades sem nenhuma lei municipal ('.count($mun).'): '.($mun === [] ? 'nenhuma' : implode(', ', array_map(fn ($c, $n) => "{$c} ({$n})", array_keys($mun), $mun))));
    }
}
