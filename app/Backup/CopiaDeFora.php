<?php

declare(strict_types=1);

namespace App\Backup;

use Illuminate\Support\Facades\File;

/**
 * A cópia que outro servidor vem buscar todo dia. Quem entrega (`scripts/infra/backup-externo-servir.sh`) anota aqui o último
 * arquivo levado inteiro; assim, se quem busca parar, é o próprio sistema que percebe. Quem busca avisa quando a cópia chega errada.
 */
final class CopiaDeFora
{
    /** Quem busca vem uma vez por dia. */
    public const HORAS = 26;

    /** @return array{quando: string|null, arquivo: string|null, em_dia: bool} */
    public static function estado(): array
    {
        $anotado = self::arquivo();
        $zip = is_file($anotado) ? trim((string) @file_get_contents($anotado)) : '';
        if ($zip === '') {
            return ['quando' => null, 'arquivo' => null, 'em_dia' => false];
        }
        $quando = \Illuminate\Support\Carbon::createFromTimestamp((int) filemtime($anotado), config('app.timezone'));

        return ['quando' => $quando->toIso8601String(), 'arquivo' => $zip, 'em_dia' => $quando->gte(now()->subHours(self::HORAS))];
    }

    /** Sem anotação nenhuma, começa a contar agora: o primeiro dia não é atraso. */
    public static function atrasada(): bool
    {
        $anotado = self::arquivo();
        if (! is_file($anotado)) {
            File::ensureDirectoryExists(dirname($anotado));
            touch($anotado, now()->getTimestamp());
        }

        return (int) filemtime($anotado) < now()->subHours(self::HORAS)->getTimestamp();
    }

    /**
     * A cópia das sessões do WhatsApp, que vem do CT 100 para cá (`scripts/infra/whatsmeow-copia-receber.sh`, US-WA-338).
     * Sem anotação nenhuma, a cópia ainda não foi instalada: não há atraso a acusar.
     */
    public static function whatsappAtrasada(): bool
    {
        clearstatcache();
        $anotado = (string) config('backup.whatsmeow_de_fora');

        return $anotado !== '' && is_file($anotado) && (int) filemtime($anotado) < now()->subHours(self::HORAS)->getTimestamp();
    }

    private static function arquivo(): string
    {
        clearstatcache();

        return (string) config('backup.copia_de_fora');
    }
}
