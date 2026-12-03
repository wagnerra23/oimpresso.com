<?php

declare(strict_types=1);

namespace Modules\Associacoes\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Services\ImportarPesquisaSc;
use RuntimeException;

/**
 * Importa/atualiza as entidades da plataforma a partir da planilha da pesquisa (CSV) — ADR 0472 D6.
 *
 *  - Casa por CNPJ e, sem CNPJ, pelo nome; célula vazia nunca apaga dado.
 *  - Por padrão é DRY-RUN: só imprime o que mudaria. Grava só com `--aplicar` (e `--dry-run`, se vier
 *    junto, ganha: nada é gravado).
 *  - `--business` é a empresa da plataforma (padrão 1). Em produção pede confirmação antes de gravar.
 */
class ImportarPesquisaScCommand extends Command
{
    protected $signature = 'associacoes:importar-pesquisa-sc
        {arquivo : caminho do CSV (; ou ,) com cabeçalho}
        {--dry-run : só mostra o que mudaria (é o padrão)}
        {--aplicar : grava de verdade}
        {--business=1 : empresa da plataforma}
        {--uf=SC : UF de quem não traz UF na planilha}';

    protected $description = 'Associações: importa a pesquisa das entidades (CSV) por CNPJ ou nome — dry-run por padrão';

    public function handle(ImportarPesquisaSc $importador): int
    {
        if (! Schema::hasTable('assoc_mapa') || ! Schema::hasColumn('assoc_mapa', 'decisao')) {
            $this->error('Rode as migrations do Modules/Associacoes antes (assoc_mapa.decisao).');

            return self::FAILURE;
        }
        $biz = (int) $this->option('business');
        try {
            $linhas = ImportarPesquisaSc::lerCsv((string) $this->argument('arquivo'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $plano = $importador->planejar($biz, $linhas, strtoupper((string) $this->option('uf')) ?: 'SC');

        $this->table(['Linha', 'Ação', 'Entidade', 'O que muda'], array_map(fn ($p) => [
            $p['linha'],
            $p['acao'],
            $p['entidade'],
            $p['erro'] ?? implode('; ', array_map(
                fn ($campo, $m) => $campo.': '.self::curto($m['de']).' → '.self::curto($m['para']),
                array_keys($p['mudancas']),
                $p['mudancas'],
            )),
        ], $plano));

        $conta = array_count_values(array_column($plano, 'acao'));
        $resumo = sprintf('%d linha(s): %d a criar, %d a atualizar, %d iguais, %d com erro.',
            count($plano), $conta['criar'] ?? 0, $conta['atualizar'] ?? 0, $conta['igual'] ?? 0, $conta['erro'] ?? 0);

        if (! $this->option('aplicar') || $this->option('dry-run')) {
            $this->info('Simulação (dry-run): nada foi gravado. '.$resumo.' Use --aplicar para gravar.');

            return self::SUCCESS;
        }
        if (app()->environment('production') && ! $this->confirm("Gravar na empresa {$biz} em PRODUÇÃO? {$resumo}")) {
            $this->warn('Cancelado.');

            return self::FAILURE;
        }
        $r = $importador->aplicar($biz, $plano);
        $this->info("Gravado: {$r['criadas']} criada(s), {$r['atualizadas']} atualizada(s).");

        return self::SUCCESS;
    }

    private static function curto(mixed $v): string
    {
        $s = is_scalar($v) || $v === null ? (string) ($v ?? '—') : (string) json_encode($v, JSON_UNESCAPED_UNICODE);

        return mb_strimwidth($s === '' ? '—' : $s, 0, 40, '…');
    }
}
