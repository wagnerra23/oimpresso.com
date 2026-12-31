<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\Contracts\Motor\AtendenteDoCliente;
use App\Events\ConversaMudouDeSituacao;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Events\OmnichannelMessageReceived;
use Modules\Whatsapp\Jobs\ClassificarAtendimentoJob;
use Modules\Whatsapp\Services\BotMenu\AssistenteVirtual;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * O que acontece em volta de uma mensagem ou de uma conversa que mudou. É o único lugar que liga o
 * recebimento ao resto do atendimento. A mensagem já está gravada quando chega aqui: nada daqui pode
 * derrubar o recebimento, então o erro é registrado e a vida segue.
 */
final class CicloDoAtendimento
{
    private static ?bool $pronto = null;

    /** Sem as tabelas (deploy no meio, teste com schema mínimo) o ciclo não roda e nada muda. */
    public static function pronto(): bool
    {
        return self::$pronto ??= Schema::hasTable('whatsapp_atendimentos');
    }

    public static function esquecer(): void
    {
        self::$pronto = null;
    }

    /** O cliente escreveu, em tempo real (histórico reenviado não passa por aqui). */
    public function clienteEscreveu(Message $m, Carbon $quando, bool $anunciar = true): void
    {
        $this->respostaDoChamado($m);
        $this->tentar('cliente_escreveu', $m, function () use ($m, $quando, $anunciar) {
            $biz = (int) $m->business_id;
            $conversaId = (int) $m->conversation_id;
            $novo = app(RegistroDeAtendimento::class)->clienteEscreveu($biz, $conversaId, $quando)['novo'];

            // Menu, robô e resposta ao dono ouvem este evento. No canal em uso ele só existe para a
            // empresa que ligou: consertar o recebimento não faz ninguém começar a responder sozinho.
            if ($anunciar && app(RecursosDoAtendimento::class)->ligado($biz, 'respostas_automaticas')) {
                OmnichannelMessageReceived::dispatch($m);
            } elseif ($anunciar) {
                app(AssistenteVirtual::class)->assume($m); // tem a chave dele; sem ela, não faz nada
            }
            if ($novo) {
                $this->anunciarQueOClienteChegou($biz, $conversaId);
            }
            $this->semQuemAtenda($biz, $conversaId, $novo);
            if (! $novo || $this->comRobo($biz, $conversaId, (int) ($m->conversation?->getAttribute('channel_id') ?? 0))) {
                return;
            }
            app(Distribuicao::class)->distribuir($biz, $conversaId);
            if (app(RecursosDoAtendimento::class)->ligado($biz, 'ia')) {
                ClassificarAtendimentoJob::dispatch($biz, $conversaId)->delay(now()->addMinutes(3)); // o cliente costuma escrever em pedaços
            }
            // SUPERADMIN: roda na fila, sem sessão; empresa explícita.
            $conversa = Conversation::query()->withoutGlobalScopes()->where('business_id', $biz)->find($conversaId);
            if ($conversa !== null) {
                app(RotinaDoAtendimento::class)->foraDoHorario($biz, $conversa, $quando);
            }
        });
    }

    /** Separado do resto: um erro aqui não atrapalha o atendimento, nem o contrário. */
    private function respostaDoChamado(Message $m): void
    {
        $this->tentar('resposta_do_chamado', $m, fn () => app(ChamadoDaConversa::class)->clienteEscreveu($m));
    }

    /**
     * A conversa é de quem saiu da empresa: volta para a fila na hora, se a empresa ligou. De quem está ausente ou sem
     * o canal: ao começar outro atendimento, a fila distribui, se a empresa ligou. Se ninguém pegou, a equipe é avisada.
     */
    private function semQuemAtenda(int $biz, int $conversaId, bool $novo): void
    {
        // SUPERADMIN: roda na fila, sem sessão; empresa explícita.
        $c = Conversation::query()->withoutGlobalScopes()->where('business_id', $biz)->whereNotNull('assigned_user_id')->find($conversaId);
        $dono = $c === null ? null : (int) $c->assigned_user_id;
        if ($dono === null || app(Distribuicao::class)->quePodem($biz, [$dono], (int) $c->channel_id) !== []) {
            return;
        }
        $pessoa = \App\User::query()->where('business_id', $biz)->find($dono);
        $saiu = $pessoa === null || $pessoa->status !== 'active';
        $recursos = app(RecursosDoAtendimento::class);
        $solta = $saiu && $recursos->reabre($biz);
        if (! $solta && ! $novo) {
            return; // no meio de um atendimento, quem avisa é o prazo
        }
        if ($solta || $recursos->ligado($biz, 'distribuicao')) {
            $c->forceFill(['assigned_user_id' => null])->save();
            app(Distribuicao::class)->distribuir($biz, $conversaId);
            $c->refresh();
        }
        if ($c->assigned_user_id === null || (int) $c->assigned_user_id === $dono) {
            $filas = app(Filas::class);
            $slug = $filas->slugDaConversa($biz, $conversaId, $c->queue_override);
            $supervisor = $filas->regras($biz, $slug)['supervisor_id'] ?? $recursos->ajuste($biz, 'supervisor_id');
            $membros = array_diff($filas->daEmpresa($biz)[(string) $slug]->members ?? [], [$dono]);
            app(Avisos::class)->avisar($biz, [$supervisor, ...$membros], Avisos::SEM_QUEM_ATENDA, ($c->contact_name ?: 'Um cliente').' escreveu e '.($saiu ? 'quem atendia não está mais aqui' : 'quem atende está ausente'), $conversaId);
        }
    }

    /** Uma pessoa respondeu e a mensagem saiu (tela, celular ou app). */
    public function equipeRespondeu(Message $m, Carbon $quando): void
    {
        $this->tentar('equipe_respondeu', $m, fn () => app(RegistroDeAtendimento::class)
            ->equipeRespondeu((int) $m->business_id, (int) $m->conversation_id, $m->sender_user_id !== null ? (int) $m->sender_user_id : null, $quando));
    }

    public function conversaMudou(Conversation $c): void
    {
        $this->tentar('conversa_mudou', $c, function () use ($c) {
            $biz = (int) $c->business_id;
            $quem = auth()->id();
            $registro = app(RegistroDeAtendimento::class);
            $fechada = [Conversation::STATUS_RESOLVED, Conversation::STATUS_ARCHIVED];
            if ($c->wasChanged('status')) {
                if (in_array($c->status, $fechada, true)) {
                    $registro->encerrar($biz, (int) $c->id, $quem !== null ? (int) $quem : null);
                } elseif ($quem !== null && in_array($c->getPrevious()['status'] ?? null, $fechada, true)) {
                    $registro->reabrir($biz, (int) $c->id); // reaberta à mão; quando é o cliente que volta, é outro atendimento
                }
                if ($quem !== null || in_array($c->status, $fechada, true)) { // o cliente que volta é anunciado ao abrir o atendimento
                    $this->anunciar($c, 'situacao');
                }
            }
            if ($c->wasChanged(['queue_override', 'assigned_user_id', 'contact_id'])) {
                $registro->conversaMudou($biz, (int) $c->id);
            }
            if ($c->wasChanged('assigned_user_id') && ! $c->wasChanged('status')) {
                $this->anunciar($c, 'responsavel');
            }
            if ($c->wasChanged('assigned_user_id') && $c->assigned_user_id !== null && (int) $c->assigned_user_id !== (int) $quem) {
                app(Avisos::class)->avisar($biz, [$c->assigned_user_id], Avisos::ATRIBUIDA, 'Conversa com você: '.($c->contact_name ?: 'cliente'), (int) $c->id);
            }
            // O robô passou adiante, ou alguém mudou de fila e ninguém assumiu: a fila distribui.
            if ($c->assigned_user_id === null && ! in_array($c->status, $fechada, true) && $c->wasChanged(['status', 'queue_override'])
                && ! $this->comRobo($biz, (int) $c->id, null)) {
                app(Distribuicao::class)->distribuir($biz, (int) $c->id);
            }
        });
    }

    /** Primeira conversa ou volta do cliente: outro sistema fica sabendo, e a volta entra no histórico. */
    private function anunciarQueOClienteChegou(int $biz, int $conversaId): void
    {
        // SUPERADMIN: roda na fila, sem sessão; empresa explícita.
        $c = Conversation::query()->withoutGlobalScopes()->where('business_id', $biz)->find($conversaId);
        if ($c === null) {
            return;
        }
        $voltou = DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $conversaId)->whereNotNull('resolvido_em')->exists();
        if ($voltou) {
            activity('atendimento')->performedOn($c)->withProperties(['cliente_voltou' => true])->log('O cliente voltou a escrever');
        }
        $this->anunciar($c, $voltou ? 'cliente_voltou' : 'nova');
    }

    private function anunciar(Conversation $c, string $oQue): void
    {
        $biz = (int) $c->business_id;
        $a = DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $c->id)->orderByDesc('id')->first(['id', 'fila', 'assunto', 'chamado_id']);
        event(new ConversaMudouDeSituacao($biz, ['conversa_id' => (int) $c->id, 'o_que' => $oQue, 'situacao' => (string) $c->status, 'responsavel_id' => $c->assigned_user_id !== null ? (int) $c->assigned_user_id : null,
            'atendimento_id' => $a?->id, 'fila' => $a?->fila, 'assunto' => $a?->assunto, 'chamado_id' => $a?->chamado_id]));
    }

    /** O menu ou o robô está cuidando? Então a fila espera ele terminar. */
    private function comRobo(int $biz, int $conversaId, ?int $canalId): bool
    {
        $estado = DB::table('whatsapp_bot_menu_sessoes')->where('business_id', $biz)->where('conversation_id', $conversaId)->value('estado');
        if (in_array($estado, ['aguardando_opcao', 'aguardando_nome'], true)) {
            $tipo = DB::table('conversations')->join('channels', 'channels.id', '=', 'conversations.channel_id')->where('conversations.business_id', $biz)->where('conversations.id', $conversaId)->value('channels.type');

            return app(RecursosDoAtendimento::class)->respondeSozinho($biz, 'respostas_automaticas', $tipo);
        }
        if (! config('robo_whatsapp.enabled', false)) {
            return false;
        }

        // O assistente responde alguns segundos depois; nesse meio tempo a conversa é dele.
        return $estado === 'robo' || ($canalId !== null && app(AtendenteDoCliente::class)->ativo($biz, $canalId));
    }

    private function tentar(string $passo, Message|Conversation $de, callable $fazer): void
    {
        if (! self::pronto()) {
            return;
        }
        try {
            $fazer();
        } catch (\Throwable $e) {
            Log::error('[atendimento.ciclo] '.$passo.' falhou', ['business_id' => $de->business_id, 'id' => $de->getKey(), 'erro' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }
}
