<?php

declare(strict_types=1);

namespace App\Services\Fila;

use App\Services\Acesso\RegrasDaPlataforma;
use App\Tenancy\DefinirContextoEmpresaDoJob;
use Illuminate\Database\Query\Builder;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\Jobs\DatabaseJobRecord;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * A fila do banco com as empresas se revezando (UC-SITU-04): quem põe cinco mil trabalhos de uma vez não segura a de quem pôs um.
 * Dentro de cada empresa a ordem continua a de chegada; o que não é de empresa nenhuma reveza como se fosse mais uma.
 *
 * Só com a regra da plataforma `fila_em_rodizio`. Desligada, ou se algo falhar na escolha da vez, é a fila de sempre.
 */
final class FilaEmRodizio extends DatabaseQueue
{
    /** No pacote do trabalho, para continuar sabendo de quem ele é ao voltar para a fila. */
    public const MARCA = 'empresa_da_fila';

    private static ?bool $temColuna = null;

    /** @return array<string, int> o que entra no pacote: a empresa do trabalho, ou a de quem o pediu */
    public static function marca(mixed $trabalho): array
    {
        if (! self::ligada()) {
            return [];
        }
        $empresa = (is_object($trabalho) ? DefinirContextoEmpresaDoJob::empresaDo($trabalho) : null)
            ?? (app()->runningInConsole() ? null : session('user.business_id'));

        return [self::MARCA => (int) $empresa];
    }

    public static function ligada(): bool
    {
        try {
            return app(RegrasDaPlataforma::class)->vale('fila_em_rodizio') && (self::$temColuna ??= Schema::hasColumn('jobs', 'business_id'));
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    protected function buildDatabaseRecord($queue, $payload, $availableAt, $attempts = 0)
    {
        $linha = parent::buildDatabaseRecord($queue, $payload, $availableAt, $attempts);
        if (self::ligada()) {
            $linha['business_id'] = preg_match('/"'.self::MARCA.'":(\d+)/', (string) $payload, $m) === 1 ? (int) $m[1] : 0;
        }

        return $linha;
    }

    protected function getNextAvailableJob($queue)
    {
        if (! self::ligada()) {
            return parent::getNextAvailableJob($queue);
        }
        try {
            $vez = 'fila.vez.'.$this->getQueue($queue);
            $ultima = (int) Cache::get($vez, -1);
            // A próxima empresa com trabalho pronto depois da última atendida; no fim da roda, volta ao começo.
            $empresa = $this->prontos($queue)->where('business_id', '>', $ultima)->min('business_id') ?? $this->prontos($queue)->min('business_id');
            $linha = $empresa === null ? null : $this->prontos($queue)->lock($this->getLockForPopping())->where('business_id', $empresa)->orderBy('id')->first();
            if ($linha !== null) {
                Cache::put($vez, (int) $empresa, 3600);

                return new DatabaseJobRecord((object) $linha);
            }
        } catch (Throwable $e) {
            Log::warning('fila.rodizio.falhou', ['erro' => $e->getMessage()]);
        }

        // Outro trabalhador pegou o último da empresa da vez, ou a escolha falhou: segue pela ordem de chegada.
        return parent::getNextAvailableJob($queue);
    }

    /** Os mesmos critérios da fila de sempre: pronto para rodar, ou reservado há tempo demais. */
    private function prontos(?string $queue): Builder
    {
        return $this->database->table($this->table)->where('queue', $this->getQueue($queue))->where(function ($q): void {
            $this->isAvailable($q);
            $this->isReservedButExpired($q);
        });
    }
}
