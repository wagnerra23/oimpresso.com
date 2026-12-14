<?php

declare(strict_types=1);

namespace Modules\Juridico\Jobs;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Services\Provas\LeituraDaProva;
use Throwable;

/**
 * Lê a prova por OCR em fila (US-JURIDICO-016 · ADR 0468 D5). Recebe a empresa no construtor — fila não tem
 * sessão (ADR 0093). Até 10 páginas em 2 minutos; passou disso, a leitura fica `falhou` e o advogado confere pelo
 * original. Uma tentativa só: reler é ação do advogado ("Ler de novo"), nunca retry automático com o documento.
 */
class LerProvaPorOcr implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    /**
     * Fila própria, com worker não condicionado no Kernel. A `default` só é drenada com
     * `queue.backlog_worker_enabled` (padrão false) e está na lista do `jobs:purge-represados`:
     * despachada para lá, a leitura ficaria parada na tabela `jobs`, em silêncio. Mesmo motivo
     * das filas `backups`, `attendance-import` e `sales-import`.
     */
    public const FILA = 'juridico-ocr';

    /**
     * PHP 8.4 + Laravel 13: o trait `Queueable` declara `public $queue;` sem default; redeclarar
     * a property é fatal na carga. A forma do repo é `onQueue()` no construtor.
     */
    public function __construct(public readonly int $businessId, public readonly int $provaId)
    {
        $this->onQueue(self::FILA);
    }

    public function handle(LeituraDaProva $leitura): void
    {
        // Contexto de empresa explícito (ADR 0453): qualquer consulta com escopo dentro da leitura vê a empresa do job.
        app(ContextoEmpresa::class)->comEmpresa($this->businessId, fn () => $leitura->ler($this->businessId, $this->provaId));
    }

    /** Estourou o tempo ou caiu: a prova não fica presa em `pendente`. */
    public function failed(?Throwable $e): void
    {
        // SUPERADMIN: fila sem sessão; a empresa vem explícita do job.
        Prova::withoutGlobalScopes()->where('business_id', $this->businessId)->whereKey($this->provaId)
            ->where('leitura', 'pendente')->update(['leitura' => 'falhou', 'lida_em' => now()]);
    }
}
