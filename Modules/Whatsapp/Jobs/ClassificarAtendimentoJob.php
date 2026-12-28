<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Jobs;

use App\Exceptions\LimiteDeIaAtingido;
use App\Support\Saude\AnaliseDeTerceiros;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Services\Atendimento\Avisos;
use Modules\Whatsapp\Services\Atendimento\IaDoAtendimento;
use Modules\Whatsapp\Services\Atendimento\RegistroDeAtendimento;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/** Lê o pedido novo e anota o assunto; se o cliente está parado, avisa quem atende. Só na empresa que ligou a IA. */
final class ClassificarAtendimentoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $businessId, public readonly int $conversaId) {}

    public function handle(IaDoAtendimento $ia, RegistroDeAtendimento $registro, RecursosDoAtendimento $recursos, Avisos $avisos): void
    {
        $a = $registro->aberto($this->businessId, $this->conversaId);
        if ($a === null || $a->assunto !== null || ! $recursos->ligado($this->businessId, 'ia') || AnaliseDeTerceiros::bloqueada($this->businessId)) {
            return;
        }
        // SUPERADMIN: job sem sessão; empresa explícita.
        $c = Conversation::query()->withoutGlobalScopes()->where('business_id', $this->businessId)->find($this->conversaId);
        if ($c === null) {
            return;
        }
        try {
            $r = $ia->classificar($c, null);
        } catch (LimiteDeIaAtingido) {
            return; // acabou o limite do mês: a pessoa classifica
        }
        if ($r['assunto'] !== null) {
            DB::table('whatsapp_atendimentos')->where('id', $a->id)->whereNull('assunto')->update(['assunto' => $r['assunto']]);
        }
        if ($r['urgente']) {
            $avisos->avisar($this->businessId, [$c->assigned_user_id ?? $recursos->ajuste($this->businessId, 'supervisor_id')], Avisos::PRAZO_PERTO, 'Cliente parado: '.($c->contact_name ?: 'cliente'), $this->conversaId);
        }
    }
}
