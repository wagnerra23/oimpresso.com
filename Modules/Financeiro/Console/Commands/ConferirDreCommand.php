<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use App\Domain\Fsm\Modelos\CatalogoModelos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\ConferenciaDaDre;
use Modules\Financeiro\Services\DadosParaAnalisarDre;
use Modules\Financeiro\Services\RegrasDreDaEmpresa;
use Modules\Financeiro\Services\Simulacao\SimuladorRegrasDre;

/**
 * financeiro:conferir-dre — cada venda, compra e despesa chegou à DRE? (US-FIN-109 · ADR 0482 D-G7)
 *
 * NÃO GRAVA NADA: não corrige, não avisa e não escreve log nem arquivo. Os valores saem só no terminal.
 *
 *   php artisan financeiro:conferir-dre --business=98                              o mês passado
 *   php artisan financeiro:conferir-dre --business=98 --de=2026-01 --ate=2026-12   mês a mês
 *   php artisan financeiro:conferir-dre                                            todas as empresas com lançamento
 *
 * Com `--dados`, mostra também se a empresa tem os dados que a DRE do ramo dela precisa (US-FIN-111).
 *
 * Saída: 0 conferiu (com ou sem diferença) · 1 parâmetro errado ou alguma empresa não pôde ser conferida.
 */
class ConferirDreCommand extends Command
{
    protected $signature = 'financeiro:conferir-dre
        {--business= : Só esta empresa (padrão: todas as que têm lançamento)}
        {--de= : Primeiro mês, AAAA-MM (padrão: o mês passado)}
        {--ate= : Último mês, AAAA-MM (padrão: o mesmo de --de; no máximo 36 meses)}
        {--exemplos=5 : Quantas operações citar em cada situação}
        {--dados : Mostra também o que falta lançar para analisar a DRE do ramo da empresa}
        {--json : Saída em JSON}';

    protected $description = 'Confere se cada venda, compra e despesa chegou à DRE, por empresa e mês (só leitura)';

    public function handle(ConferenciaDaDre $conferencia, DadosParaAnalisarDre $dados): int
    {
        if (! Schema::hasTable('fin_titulos')) {
            $this->error('Tabelas do Financeiro ausentes.');

            return self::FAILURE;
        }
        $de = (string) ($this->option('de') ?: now()->subMonthNoOverflow()->format('Y-m'));
        $ate = (string) ($this->option('ate') ?: $de);
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $de) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ate) || $ate < $de) {
            $this->error('--de e --ate no formato AAAA-MM, com --ate igual ou depois de --de.');

            return self::FAILURE;
        }
        if ($this->option('business') !== null && (int) $this->option('business') <= 0) {
            $this->error('--business precisa ser o número de uma empresa.');

            return self::FAILURE;
        }

        $meses = SimuladorRegrasDre::meses($de, $ate);
        // SUPERADMIN: rotina de plataforma sem sessão; cada empresa é conferida sozinha, com o próprio id.
        $empresas = $this->option('business') !== null
            ? [(int) $this->option('business')]
            : DB::table('fin_titulos')->distinct()->orderBy('business_id')->pluck('business_id')->map(fn ($v) => (int) $v)->all();

        $resultado = [];
        $falhou = false;
        foreach ($empresas as $id) {
            foreach ($meses as $mes) {
                try {
                    $resultado[$id][$mes] = $conferencia->mes($id, $mes, max(0, (int) $this->option('exemplos')));
                    if ($this->option('dados')) {
                        $resultado[$id][$mes]['dados'] = $dados->medir($id, $mes);
                    }
                } catch (\Throwable $e) {
                    // Uma empresa com erro não pode calar a conferência das outras.
                    $falhou = true;
                    $this->error("Empresa {$id}, {$mes}: não consegui conferir ({$e->getMessage()}).");
                }
            }
        }

        $this->option('json')
            ? $this->line((string) json_encode(['empresas' => (object) $resultado], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))
            : $this->mostrar($resultado);

        return $falhou ? self::FAILURE : self::SUCCESS;
    }

    /** @param array<int, array<string, array<string, mixed>>> $resultado */
    private function mostrar(array $resultado): void
    {
        $rs = fn (float $v) => number_format($v, 2, ',', '.');
        foreach ($resultado as $empresa => $meses) {
            $this->info(sprintf('Empresa %d · regra D2 %s · só leitura', $empresa, RegrasDreDaEmpresa::ativa($empresa, 'd2') ? 'ligada' : 'desligada'));
            foreach ($meses as $mes => $q) {
                if ($q['operacoes'] === [] && $q['sobras'] === [] && $q['origens'] === []) {
                    $this->line("  {$mes}: sem movimento.");
                    $this->mostrarDados($q['dados'] ?? null);

                    continue;
                }
                $this->line("  {$mes}: ".(ConferenciaDaDre::temDivergencia($q) ? 'há diferença' : 'confere'));
                $this->table(['Operação', 'Qtd', 'Lançado', 'Na DRE', 'Diferença'], array_map(
                    fn (string $tipo, array $o) => [ConferenciaDaDre::TIPOS[$tipo][0], $o['qtd'], $rs($o['esperado']), $rs($o['na_dre']), $rs($o['falta'])],
                    array_keys($q['operacoes']), $q['operacoes']
                ));
                foreach ($q['operacoes'] as $tipo => $o) {
                    foreach (array_diff_key($o['situacoes'], ['chegou' => true]) as $chave => $s) {
                        $this->line(sprintf('    %s · %s: %d (%s)%s', ConferenciaDaDre::TIPOS[$tipo][0], ConferenciaDaDre::SITUACOES[$chave], $s['qtd'], $rs($s['valor']),
                            $chave === 'pelo_caixa' || $s['exemplos'] === [] ? '' : ' · ex.: '.implode(', ', array_column($s['exemplos'], 'id'))));
                    }
                }
                foreach ($q['sobras'] as $chave => $s) {
                    $this->warn(sprintf('    %s: %d (%s)%s', ConferenciaDaDre::SOBRAS[$chave], $s['qtd'], $rs($s['valor']),
                        $s['exemplos'] === [] ? '' : ' · contas: '.implode(', ', $s['exemplos'])));
                }
                if ($q['a_classificar']['qtd'] > 0) {
                    $this->line(sprintf('    Nas contas "a classificar": %d (a receber %s, a pagar %s)', $q['a_classificar']['qtd'],
                        $rs($q['a_classificar']['receber']), $rs($q['a_classificar']['pagar'])));
                }
                $this->line('    De onde vem a DRE do mês: '.implode(' · ', array_map(
                    fn (string $origem, array $o) => sprintf('%s %d (a receber %s, a pagar %s)', $origem, $o['qtd'], $rs($o['receber']), $rs($o['pagar'])),
                    array_keys($q['origens']), $q['origens']
                )));
                $this->mostrarDados($q['dados'] ?? null);
            }
        }
    }

    /** @param array{mes: string, atividade: string|null, itens: array<string, array{situacao: string, tem: int|null, de: int|null}>}|null $dados */
    private function mostrarDados(?array $dados): void
    {
        if ($dados === null) {
            return;
        }
        $nomes = [DadosParaAnalisarDre::PRONTO => 'pronto', DadosParaAnalisarDre::PARCIAL => 'em parte', DadosParaAnalisarDre::FALTA => 'falta',
            DadosParaAnalisarDre::SEM_DADO => 'nada a medir no mês'];
        $this->line('    Dados para analisar a DRE · '.($dados['atividade'] === null ? 'atividade não informada' : CatalogoModelos::ATIVIDADES[$dados['atividade']]));
        $this->table(['O que precisa', 'Situação', 'Quanto', 'O que fazer'], array_map(fn (string $item, array $i) => [
            DadosParaAnalisarDre::ITENS[$item][0], $nomes[$i['situacao']], ($i['de'] ?? 0) > 0 ? "{$i['tem']} de {$i['de']}" : '',
            in_array($i['situacao'], [DadosParaAnalisarDre::PARCIAL, DadosParaAnalisarDre::FALTA], true) ? DadosParaAnalisarDre::ITENS[$item][1] : '',
        ], array_keys($dados['itens']), $dados['itens']));
    }
}
