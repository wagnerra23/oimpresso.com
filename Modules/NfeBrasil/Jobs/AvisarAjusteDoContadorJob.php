<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeRevisaoContador;
use Modules\NfeBrasil\Services\Tributacao\PropostaDeImpostos;
use Modules\VozDoCliente\Services\AbrirChamado;

/**
 * O contador pediu ajuste (UC-NFTR-108): a nossa equipe recebe um chamado, e quem mandou a lista vê a resposta em Meus
 * chamados. Fica na fila porque a página do contador só pode tocar em regra fiscal e revisão (UC-NFTR-23).
 */
class AvisarAjusteDoContadorJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $businessId,
        public readonly int $revisaoId,
        public readonly string $contador,
        public readonly string $comentario,
        public readonly ?int $quemMandou,
    ) {}

    public function handle(AbrirChamado $chamados): void
    {
        $r = NfeRevisaoContador::query()->withoutGlobalScopes()->where('business_id', $this->businessId)->find($this->revisaoId); // SUPERADMIN: fila sem sessão, escopo no where explícito
        if ($r === null) {
            return;
        }
        $item = match (true) {
            $r->product_id !== null => 'produto ' . ($r->diff['produto'][1] ?? $r->product_id),
            $r->sugestao_id !== null => 'NCM ' . PropostaDeImpostos::ncm((int) DB::table('nfe_sugestoes_fiscais')->where('business_id', $this->businessId)->where('id', $r->sugestao_id)->value('alvo_id')) . ', proposta da IA que ainda não vale',
            default => 'NCM ' . DB::table('nfe_fiscal_rules')->where('business_id', $this->businessId)->where('id', $r->regra_id)->value('ncm'),
        };
        $chamados->abrir($this->businessId, 'sistema', "O contador {$this->contador} pediu um ajuste na lista de impostos ({$item}, revisão {$r->id}): {$this->comentario}", [
            'user_id' => $this->quemMandou, 'autor_nome' => $this->contador, 'tipo' => 'problema', 'severidade' => 3,
            'modulo' => 'Fiscal', 'tela' => 'Tributação', 'url_vista' => '/nfe-brasil/tributacao',
        ]);
    }
}
