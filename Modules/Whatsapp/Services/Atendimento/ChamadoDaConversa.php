<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\Contracts\Chamados\ChamadoDoAtendimento;
use App\Contracts\Chamados\ConversaDoChamado;
use App\Events\ChamadoRespondido;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Privacidade\DadosSensiveis;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/** A conversa vira chamado com número, e o cliente fica sabendo quando ele termina. */
final class ChamadoDaConversa implements ConversaDoChamado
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

    public function alcanca(int $businessId, array $chamados): array
    {
        if ($chamados === [] || ! CicloDoAtendimento::pronto() || ! $this->recursos->ligado($businessId, 'aviso_do_chamado')) {
            return [];
        }

        return DB::table('whatsapp_atendimentos')->where('business_id', $businessId)->whereIn('chamado_id', $chamados)
            ->distinct()->pluck('chamado_id')->map(static fn ($id): int => (int) $id)->values()->all();
    }

    public function perguntar(int $businessId, int $chamadoId, string $pergunta): bool
    {
        if ($this->alcanca($businessId, [$chamadoId]) === []) {
            return false;
        }
        // SUPERADMIN: quem pergunta pode cuidar de várias empresas; empresa explícita.
        $c = Conversation::query()->withoutGlobalScopes()->where('business_id', $businessId)->find($this->deQuemAbriu($businessId, $chamadoId));

        return $c !== null && $this->envio->enviar($c, "Sobre o chamado CHAM-{$chamadoId}: {$pergunta}", 'whatsapp.chamado_pergunta') !== null;
    }

    /** O cliente escreveu: se a equipe esperava resposta de um chamado aberto por esta conversa, é ela. */
    public function clienteEscreveu(Message $m): void
    {
        $biz = (int) $m->business_id;
        $conversa = (int) $m->conversation_id;
        $texto = trim((string) DadosSensiveis::paraTela($biz, $m->body)) ?: 'Mandou um arquivo. Veja na conversa do WhatsApp.';
        $chamados = DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $conversa)
            ->whereNotNull('chamado_id')->distinct()->orderByDesc('chamado_id')->pluck('chamado_id');
        foreach ($chamados as $id) {
            if ($this->deQuemAbriu($biz, (int) $id) === $conversa && $this->chamados->responder($biz, (int) $id, $texto)) {
                return;
            }
        }
    }

    /** O mesmo chamado pode ter vindo de várias conversas: a pergunta e a resposta são só da primeira. */
    private function deQuemAbriu(int $biz, int $chamadoId): int
    {
        return (int) DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('chamado_id', $chamadoId)->orderBy('id')->value('conversation_id');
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
