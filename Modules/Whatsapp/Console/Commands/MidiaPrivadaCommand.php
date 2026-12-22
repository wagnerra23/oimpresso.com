<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Whatsapp\Services\Midia\MidiaDaConversa;

/**
 * Tira do disco público a mídia de conversa gravada antes da US-WA-072 passar a usar disco privado.
 *
 * Copia, confere o conteúdo e só então apaga a origem. O caminho relativo não muda, então
 * `messages.media_url` fica como está. Rodar de novo é seguro: o que já foi movido não aparece
 * mais, e cópia interrompida no meio é concluída.
 *
 * Arquivo que existe nos dois discos com conteúdo diferente é conflito: nada é tocado e o comando
 * sai com erro, para alguém olhar.
 *
 *   php artisan whatsapp:midia-privada --dry-run
 *   php artisan whatsapp:midia-privada --business=98
 */
class MidiaPrivadaCommand extends Command
{
    protected $signature = 'whatsapp:midia-privada
                            {--business= : Só esta empresa (padrão: todas)}
                            {--dry-run : Só conta, não copia nem apaga}';

    protected $description = 'Move a mídia das conversas do disco público para o privado (idempotente).';

    public function handle(): int
    {
        $opcao = $this->option('business');
        $empresa = $opcao === null ? null : (string) $opcao;
        if ($empresa !== null && ! ctype_digit($empresa)) {
            $this->error('--business precisa ser o número da empresa.');

            return self::INVALID;
        }

        $simular = (bool) $this->option('dry-run');
        $total = ['mover' => 0, 'copiados' => 0, 'conflitos' => 0, 'falhas' => 0];

        foreach ($this->pastas($empresa) as $pasta) {
            foreach (Storage::disk(MidiaDaConversa::DISCO_ANTIGO)->allFiles($pasta) as $caminho) {
                $total[$this->tratar($caminho, $simular)]++;
            }
        }

        $this->line(($simular ? 'a mover: ' : 'movidos: ').$total['mover']);
        $this->line('já copiados: '.$total['copiados']);
        $this->line('conflitos: '.$total['conflitos']);
        $this->line('falhas: '.$total['falhas']);

        Log::info('whatsapp:midia-privada', ['empresa' => $empresa ?? 'todas', 'simulacao' => $simular] + $total);

        return $total['conflitos'] + $total['falhas'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<string> */
    private function pastas(?string $empresa): array
    {
        if ($empresa !== null) {
            return ["whatsapp/{$empresa}"];
        }

        return array_values(array_filter(
            Storage::disk(MidiaDaConversa::DISCO_ANTIGO)->directories('whatsapp'),
            fn (string $pasta) => ctype_digit(basename($pasta)),
        ));
    }

    /** @return 'mover'|'copiados'|'conflitos'|'falhas' */
    private function tratar(string $caminho, bool $simular): string
    {
        $origem = Storage::disk(MidiaDaConversa::DISCO_ANTIGO);
        $destino = Storage::disk(MidiaDaConversa::disco());

        $jaExistia = $destino->exists($caminho);
        if ($jaExistia && ! $this->iguais($caminho)) {
            $this->warn("conflito em {$caminho}: conteúdo diferente nos dois discos");

            return 'conflitos';
        }
        if ($simular) {
            return $jaExistia ? 'copiados' : 'mover';
        }

        if (! $jaExistia) {
            $leitura = $origem->readStream($caminho);
            $gravou = is_resource($leitura) && $destino->writeStream($caminho, $leitura);
            if (is_resource($leitura)) {
                fclose($leitura);
            }
            if (! $gravou || ! $this->iguais($caminho)) {
                $destino->delete($caminho); // cópia parcial não pode virar "conflito" na próxima rodada
                $this->warn("falha ao copiar {$caminho}");

                return 'falhas';
            }
        }
        if (! $origem->delete($caminho)) {
            $this->warn("copiado, mas a origem não foi apagada: {$caminho}");

            return 'falhas';
        }

        return $jaExistia ? 'copiados' : 'mover';
    }

    private function iguais(string $caminho): bool
    {
        $a = Storage::disk(MidiaDaConversa::DISCO_ANTIGO)->checksum($caminho);

        return $a !== false && $a === Storage::disk(MidiaDaConversa::disco())->checksum($caminho);
    }
}
