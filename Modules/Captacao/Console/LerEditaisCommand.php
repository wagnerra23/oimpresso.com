<?php

declare(strict_types=1);

namespace Modules\Captacao\Console;

use Illuminate\Console\Command;
use Modules\Captacao\Entities\PaginaDeEditais;
use Modules\Captacao\Services\LeitorDeEditais;

/**
 * Robô de editais (ADR 0504 D4). Agendado todo dia no Kernel; também serve para cadastrar uma
 * página oficial enquanto a tela da plataforma (onda 3) não existe.
 *
 *   php artisan captacao:editais-ler
 *   php artisan captacao:editais-ler --pagina=3
 *   php artisan captacao:editais-ler --adicionar="https://..." --nome="Funarte — editais abertos"
 */
class LerEditaisCommand extends Command
{
    protected $signature = 'captacao:editais-ler
        {--pagina= : Lê só a página com este id}
        {--adicionar= : Cadastra esta url como página monitorada (não lê)}
        {--nome= : Nome da página cadastrada com --adicionar}';

    protected $description = 'Lê as páginas oficiais monitoradas e põe os editais novos na fila de aprovação (ADR 0504)';

    public function handle(LeitorDeEditais $leitor): int
    {
        $url = $this->option('adicionar');
        if (is_string($url) && $url !== '') {
            if (! preg_match('#^https?://#i', $url)) {
                $this->error('A url precisa começar com http:// ou https://.');

                return self::FAILURE;
            }
            $nome = (string) ($this->option('nome') ?: parse_url($url, PHP_URL_HOST));
            $p = PaginaDeEditais::cadastrar($nome, $url);
            $this->info("Página #{$p->id} monitorada: {$p->nome}");

            return self::SUCCESS;
        }

        if (! config('captacao.robo_editais.ligado', false)) {
            $this->warn('Robô de editais desligado (captacao.robo_editais.ligado).');

            return self::SUCCESS;
        }

        $pagina = $this->option('pagina');
        $linhas = $leitor->lerTodas(is_numeric($pagina) ? (int) $pagina : null);
        $this->table(['Página', 'Situação', 'Novos'], array_map(fn ($l) => [$l['pagina'], $l['situacao'], $l['novos']], $linhas));
        $erros = count(array_filter($linhas, fn ($l) => $l['situacao'] === 'erro'));
        $this->line(count($linhas).' página(s), '.array_sum(array_column($linhas, 'novos')).' edital(is) novo(s) na fila, '.$erros.' com erro.');

        return self::SUCCESS;
    }
}
