<?php

declare(strict_types=1);

namespace Modules\Crm\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Services\Vendas\ImportacaoDeLista;

/** Lê um pedaço da planilha por vez e se põe de novo na fila: a carga grande não prende o sistema (US-CRM-103). */
class ImportarListaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    /** Tier 0 (ADR 0093): a empresa viaja no job; não há sessão na fila. */
    public function __construct(public readonly int $businessId, public readonly int $loteId) {}

    public function handle(ImportacaoDeLista $lista): void
    {
        if ($lista->pedaco($this->businessId, $this->loteId)) {
            self::dispatch($this->businessId, $this->loteId);
        }
    }

    /** O que entrou continua gravado e no lote, para poder desfazer. */
    public function failed(?\Throwable $e): void
    {
        DB::table('crm_lotes_importacao')->where('business_id', $this->businessId)->where('id', $this->loteId)->update(['situacao' => 'falhou', 'updated_at' => now()]);
    }
}
