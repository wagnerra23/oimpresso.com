<?php

declare(strict_types=1);

namespace Modules\Ponto\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Modules\Ponto\Entities\Importacao;

/**
 * ponto:afd-mover-privado — move os AFD originais já gravados no disco `local`
 * (public/uploads, servido pelo webserver) para o disco privado do Ponto.
 * Auditoria do Ponto 2026-12-22, lote 0.5 (LGPD Art. 46).
 *
 * Idempotente: arquivo que já está no privado é pulado; se sobrou cópia no `local` com o
 * mesmo conteúdo (execução interrompida), ela é apagada. O caminho relativo gravado em
 * `ponto_importacoes.arquivo_path` não muda — só o disco onde ele mora.
 *
 * Segurança da cópia: só apaga do `local` depois de conferir que o sha256 do arquivo no
 * privado é igual ao do original. Saída sem nome de arquivo do cliente (só id e caminho
 * aleatório gerado pelo `store()`).
 *
 * Uso — SEMPRE o dry-run primeiro, e em produção só depois de o [W] ver a saída:
 *   php artisan ponto:afd-mover-privado --dry-run
 *   php artisan ponto:afd-mover-privado
 */
class AfdMoverPrivadoCommand extends Command
{
    protected $signature = 'ponto:afd-mover-privado
        {--dry-run : Só lista o que seria movido, sem copiar nem apagar}
        {--business-id= : Só este empregador (default: todos)}';

    protected $description = 'Move os AFD originais de public/uploads para o disco privado do Ponto (idempotente; use --dry-run antes).';

    public function handle(): int
    {
        $seco = (bool) $this->option('dry-run');
        $biz = $this->option('business-id');
        $privado = Storage::disk(Importacao::discoPrivado());
        $publico = Storage::disk('local');

        $contagem = ['mover' => 0, 'ja_privado' => 0, 'sem_arquivo' => 0, 'divergente' => 0];

        // SUPERADMIN: CLI sem sessão, varre todos os empregadores; filtro opcional explícito.
        Importacao::withoutGlobalScopes()
            ->when($biz !== null, fn ($q) => $q->where('business_id', (int) $biz))
            ->orderBy('id')
            ->each(function (Importacao $i) use ($seco, $privado, $publico, &$contagem) {
                $p = (string) $i->arquivo_path;
                $noPublico = $p !== '' && ! str_starts_with($p, '/') && $publico->exists($p);

                if ($privado->exists($p)) {
                    $contagem['ja_privado']++;
                    if ($noPublico && ! $seco && hash('sha256', (string) $publico->get($p)) === hash('sha256', (string) $privado->get($p))) {
                        $publico->delete($p); // sobra de execução interrompida
                    }

                    return;
                }
                if (! $noPublico) {
                    $contagem['sem_arquivo']++;

                    return;
                }

                $contagem['mover']++;
                $this->line(sprintf('#%d biz=%d %s (%d bytes)%s', $i->id, $i->business_id, $p, (int) $publico->size($p), $seco ? ' — seria movido' : ''));
                if ($seco) {
                    return;
                }

                $conteudo = (string) $publico->get($p);
                $privado->put($p, $conteudo);
                if (hash('sha256', (string) $privado->get($p)) !== hash('sha256', $conteudo)) {
                    $contagem['divergente']++;
                    $this->error("#{$i->id}: cópia no disco privado difere do original — original mantido.");

                    return;
                }
                $publico->delete($p);
            });

        $this->info(sprintf(
            '%s %d a mover · %d já no privado · %d sem arquivo no público · %d com cópia divergente.',
            $seco ? '[dry-run]' : '[feito]',
            $contagem['mover'], $contagem['ja_privado'], $contagem['sem_arquivo'], $contagem['divergente']
        ));

        return $contagem['divergente'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
