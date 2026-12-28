<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\Contracts\Chamados\ChamadoDoAtendimento;
use App\Events\ChamadoRespondido;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/** A conversa vira chamado com número, e o cliente fica sabendo quando ele termina. */
final class ChamadoDaConversa
{
    public function __construct(private readonly ChamadoDoAtendimento $chamados, private readonly RecursosDoAtendimento $recursos, private readonly RegistroDeAtendimento $registro,
        private readonly EnvioAutomatico $envio, private readonly Avisos $avisos) {}

    /** @return array{id: int, numero: string} */
    public function abrir(Conversation $c, string $texto, string $tipo, ?int $gravidade): array
    {
        $biz = (int) $c->business_id;
        $chamado = $this->chamados->abrir($biz, $texto, ['autor_nome' => $c->contact_name, 'tipo' => $tipo, 'severidade' => $gravidade]);
        $a = $this->registro->aberto($biz, (int) $c->id) ?? (object) ['id' => $this->registro->clienteEscreveu($biz, (int) $c->id, now())['id']];
        DB::table('whatsapp_atendimentos')->where('id', $a->id)->update(['chamado_id' => $chamado['id'], 'updated_at' => now()]);

        return $chamado;
    }

    /** Todos os que tiveram o mesmo chamado são avisados, uma vez por conversa. */
    public function terminou(ChamadoRespondido $e): void
    {
        $conversas = DB::table('whatsapp_atendimentos')->where('business_id', $e->businessId)->where('chamado_id', $e->chamadoId)->distinct()->pluck('conversation_id');
        // SUPERADMIN: roda no fechamento do chamado, que pode ser de quem cuida de várias empresas; empresa explícita.
        foreach (Conversation::query()->withoutGlobalScopes()->where('business_id', $e->businessId)->whereIn('id', $conversas)->get() as $c) {
            $this->avisos->avisar($e->businessId, [$c->assigned_user_id], Avisos::LEMBRETE, "O {$e->numero} de ".($c->contact_name ?: 'cliente').' foi concluído', (int) $c->id);
            if ($this->recursos->ligado($e->businessId, 'aviso_do_chamado')) {
                $this->envio->enviar($c, trim(strtr((string) $this->recursos->ajuste($e->businessId, 'texto_do_chamado'), ['{{numero}}' => $e->numero, '{{resposta}}' => $e->resposta])), 'whatsapp.chamado_concluido');
            }
        }
    }
}
