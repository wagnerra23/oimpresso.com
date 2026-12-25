<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use App\Contracts\Artigos\ArtigosDaBase;
use App\Services\Envio\TravaDeEnvioAoCliente;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Services\Inbox\EnvioDeTextoNoCanal;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * O que o atendimento faz com o relógio, uma vez por minuto e só nas empresas que ligaram cada função:
 * avisa o prazo que está acabando, passa ao supervisor o que estourou (uma vez), manda o que alguém
 * agendou e encerra a conversa parada. Uma empresa com erro não para as outras.
 */
final class RotinaDoAtendimento
{
    /** Mensagem agendada mais atrasada que isto não sai. */
    private const HORAS_DE_ATRASO = 2;

    public function __construct(
        private readonly RecursosDoAtendimento $recursos,
        private readonly HorarioDeTrabalho $horario,
        private readonly Filas $filas,
        private readonly Avisos $avisos,
        private readonly RegistroDeAtendimento $registro,
        private readonly EnvioAutomatico $automatico,
        private readonly EnvioDeTextoNoCanal $envio,
        private readonly ContextoEmpresa $contexto,
        private readonly ArtigosDaBase $artigos,
    ) {}

    /** @return array<string, int> quantos em cada passo */
    public function rodar(): array
    {
        $feito = ['avisados' => 0, 'estourados' => 0, 'agendadas' => 0, 'paradas' => 0, 'artigos' => 0];
        foreach ([['prazos', 'prazos'], ['agendar', 'agendadas'], ['encerrar_parada', 'paradas'], ['rever_artigos', 'artigos']] as [$recurso, $passo]) {
            foreach ($this->recursos->empresasCom($recurso) as $biz) {
                try {
                    foreach ($this->contexto->comEmpresa($biz, fn () => $this->{$passo}($biz)) as $k => $n) {
                        $feito[$k] += $n;
                    }
                } catch (\Throwable $e) {
                    Log::error('[atendimento.rotina] falhou nesta empresa', ['business_id' => $biz, 'passo' => $passo, 'erro' => mb_substr($e->getMessage(), 0, 200)]);
                }
            }
        }

        return $feito;
    }

    /** @return array{avisados: int, estourados: int} */
    public function prazos(int $biz): array
    {
        $agora = $this->horario->agora($biz);
        $perto = $agora->copy()->addMinutes(max(1, (int) $this->recursos->ajuste($biz, 'minutos_de_aviso')));
        $devendo = DB::table('whatsapp_atendimentos as a')->join('conversations as c', 'c.id', '=', 'a.conversation_id')
            ->where('a.business_id', $biz)->where('c.business_id', $biz)->whereNull('a.resolvido_em')->whereNull('a.estourou_em')
            ->whereNotNull('a.responder_ate')->where('a.responder_ate', '<=', $perto)
            ->orderBy('a.responder_ate')->limit(500)->get(['a.*', 'c.contact_name', 'c.assigned_user_id']);

        $n = ['avisados' => 0, 'estourados' => 0];
        foreach ($devendo as $a) {
            $regras = $this->filas->regras($biz, $a->fila);
            $supervisor = (int) ($regras['supervisor_id'] ?? $this->recursos->ajuste($biz, 'supervisor_id') ?? 0) ?: null;
            $membros = $this->filas->daEmpresa($biz)[(string) $a->fila]->members ?? [];
            $quem = $a->contact_name ?: 'cliente';
            $hora = $this->horario->ler($biz, $a->responder_ate);
            if ($hora->gt($agora)) {
                // `whereNull` no UPDATE: duas rotinas ao mesmo tempo avisam uma vez só.
                if ($a->avisado_em === null && DB::table('whatsapp_atendimentos')->where('id', $a->id)->whereNull('avisado_em')->update(['avisado_em' => $agora])) {
                    $this->avisos->avisar($biz, $a->assigned_user_id ? [$a->assigned_user_id] : ($membros ?: [$supervisor]), Avisos::PRAZO_PERTO, "Responder {$quem} até {$hora->format('H:i')}", (int) $a->conversation_id);
                    $n['avisados']++;
                }

                continue;
            }
            if (! DB::table('whatsapp_atendimentos')->where('id', $a->id)->whereNull('estourou_em')->update(['estourou_em' => $agora, 'cumpriu_prazo' => false])) {
                continue;
            }
            $n['estourados']++;
            $this->avisos->avisar($biz, [$a->assigned_user_id, $supervisor], Avisos::PRAZO_ESTOURADO, "Passou do prazo: {$quem}, era até {$hora->format('H:i')}", (int) $a->conversation_id);
            // Passa ao supervisor só o que ninguém assumiu: não tira conversa da mão de quem está atendendo.
            if ($supervisor !== null && $a->assigned_user_id === null) {
                // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
                Conversation::query()->withoutGlobalScopes()->where('business_id', $biz)->where('id', $a->conversation_id)->whereNull('assigned_user_id')
                    ->first()?->forceFill(['assigned_user_id' => $supervisor])->save();
            }
        }

        return $n;
    }

    /** @return array{agendadas: int} */
    public function agendadas(int $biz): array
    {
        $agora = $this->horario->agora($biz);
        $n = 0;
        foreach (DB::table('whatsapp_mensagens_agendadas')->where('business_id', $biz)->where('situacao', 'agendada')->where('enviar_em', '<=', $agora)->orderBy('enviar_em')->limit(100)->get() as $m) {
            // Ficou para trás (função desligada, servidor parado): atrasada, ela confunde mais do que ajuda.
            $motivo = $this->horario->ler($biz, $m->enviar_em)->lt($agora->copy()->subHours(self::HORAS_DE_ATRASO)) ? 'passou da hora marcada.' : null;
            $this->mandar($biz, $m, sozinha: true, motivo: $motivo);
            $n++;
        }

        return ['agendadas' => $n];
    }

    /**
     * Manda uma mensagem agendada ou já aprovada, em nome de quem a escreveu. A agendada sai sozinha, então
     * pergunta à trava de envio; a aprovada sai no clique do supervisor. @return string|null o que deu errado
     */
    public function mandar(int $biz, object $m, bool $sozinha = false, ?string $motivo = null): ?string
    {
        $agora = $this->horario->agora($biz);
        // Pega para si antes de mandar: a mesma mensagem não sai duas vezes.
        if (! DB::table('whatsapp_mensagens_agendadas')->where('business_id', $biz)->where('id', $m->id)->where('situacao', 'agendada')->update(['situacao' => 'enviando', 'updated_at' => $agora])) {
            return 'Esta mensagem já foi enviada ou cancelada.';
        }
        // SUPERADMIN: roda na agenda, sem sessão; empresa explícita.
        $conversa = Conversation::query()->withoutGlobalScopes()->with(['channel' => fn ($q) => $q->withoutGlobalScopes()])->where('business_id', $biz)->where('id', $m->conversation_id)->first();
        $canal = $conversa?->channel;
        $erro = match (true) {
            $motivo !== null => $motivo,
            $conversa === null || ! $canal instanceof Channel => 'A conversa ou o canal não existe mais.',
            (bool) $conversa->is_blocked => 'O contato está bloqueado.',
            $sozinha && ! app(TravaDeEnvioAoCliente::class)->permite($conversa->phone_e164 ?: (string) $conversa->customer_external_id, 'whatsapp.agendada', $biz) => 'O envio automático a clientes está travado.',
            default => null,
        };
        $msg = null;
        if ($erro === null && $conversa !== null && $canal instanceof Channel) {
            // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
            $msg = Message::query()->withoutGlobalScopes()->create([
                'business_id' => $biz, 'conversation_id' => $conversa->id, 'direction' => Message::DIRECTION_OUTBOUND, 'provider' => $canal->type, 'type' => 'text',
                'body' => $m->texto, 'status' => Message::STATUS_QUEUED, 'sender_kind' => 'human', 'sender_user_id' => $m->user_id, 'is_internal_note' => false,
            ]);
            $erro = $this->envio->despachar($msg, $conversa, $canal, $m->texto)['erro'];
        }
        DB::table('whatsapp_mensagens_agendadas')->where('id', $m->id)->update([
            'situacao' => $erro === null ? 'enviada' : 'falhou', 'erro' => $erro === null ? null : mb_substr($erro, 0, 240), 'message_id' => $msg?->id, 'updated_at' => $agora,
        ]);
        if ($erro !== null) {
            $this->avisos->avisar($biz, [$m->user_id], Avisos::LEMBRETE, 'A mensagem não saiu: '.$erro, (int) $m->conversation_id);
        }

        return $erro;
    }

    /** Avisa quem está sumido e, sem resposta, encerra. Só depois de a equipe ter respondido. @return array{paradas: int} */
    public function paradas(int $biz): array
    {
        $agora = $this->horario->agora($biz);
        $n = 0;
        $ajustes = $this->recursos->ajustes($biz);
        $avisarAntesDe = $agora->copy()->subHours(max(1, (int) $ajustes['horas_do_aviso']));
        $esperar = max(1, (int) $ajustes['horas_para_encerrar'] - (int) $ajustes['horas_do_aviso']);
        $paradas = DB::table('whatsapp_atendimentos as a')->join('conversations as c', 'c.id', '=', 'a.conversation_id')
            ->where('a.business_id', $biz)->where('c.business_id', $biz)->whereNull('a.resolvido_em')->where('c.status', Conversation::STATUS_OPEN)->where('c.is_blocked', false)
            ->whereNull('a.responder_ate')->whereNotNull('c.last_outbound_at')->where('c.last_outbound_at', '<=', $avisarAntesDe)
            ->where(fn ($q) => $q->whereNull('c.last_inbound_at')->orWhereColumn('c.last_inbound_at', '<', 'c.last_outbound_at'))
            ->orderBy('c.last_outbound_at')->limit(200)->get(['a.id', 'a.conversation_id', 'a.aviso_de_parada_em']);
        foreach ($paradas as $p) {
            // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
            $conversa = Conversation::query()->withoutGlobalScopes()->where('business_id', $biz)->find($p->conversation_id);
            $avisado = $this->horario->ler($biz, $p->aviso_de_parada_em);
            if ($avisado === null) {
                // Marca antes de mandar, para duas rotinas não avisarem duas vezes. Se não saiu, desmarca: sem aviso,
                // ninguém é encerrado.
                $marca = fn (?Carbon $de, ?Carbon $para) => DB::table('whatsapp_atendimentos')->where('id', $p->id)->where('aviso_de_parada_em', $de)->update(['aviso_de_parada_em' => $para]);
                if (! $this->horario->aberto($biz, $agora) || $marca(null, $agora) === 0) {
                    continue;
                }
                $this->automatico->enviar($conversa, (string) $ajustes['texto_do_aviso'], 'whatsapp.encerrar_parada') !== null ? $n++ : $marca($agora, null);

                continue;
            }
            if ($avisado->lte($agora->copy()->subHours($esperar))) {
                $this->registro->encerrar($biz, (int) $conversa->id, null, ['assunto' => null, 'solucao' => 'Encerrado sem resposta do cliente.']);
                $conversa->forceFill(['status' => Conversation::STATUS_RESOLVED])->save();
                $n++;
            }
        }

        return ['paradas' => $n];
    }

    /** Artigo que ninguém confere há meses: avisa quem escreveu, ou o supervisor, uma vez a cada vencimento. @return array{artigos: int} */
    public function artigos(int $biz): array
    {
        $agora = $this->horario->agora($biz);
        if ($agora->hour !== 9) { // de manhã; repetir na mesma hora não avisa de novo
            return ['artigos' => 0];
        }
        $meses = max(1, (int) $this->recursos->ajuste($biz, 'meses_para_rever'));
        $n = 0;
        foreach ($this->artigos->paraRever($biz, $meses) as $a) {
            $texto = 'Artigo para rever: '.$a['titulo'];
            if (DB::table('whatsapp_avisos')->where('business_id', $biz)->where('tipo', Avisos::REVER_ARTIGO)->where('texto', mb_substr($texto, 0, 240))->where('created_at', '>', \Illuminate\Support\Carbon::parse($a['desde'])->addMonths($meses))->exists()) {
                continue;
            }
            $this->avisos->avisar($biz, [$a['autor_id'] ?? (int) $this->recursos->ajuste($biz, 'supervisor_id')], Avisos::REVER_ARTIGO, $texto);
            $n++;
        }

        return ['artigos' => $n];
    }

    /** Fora do expediente, na primeira mensagem do atendimento: quando a equipe volta. */
    public function foraDoHorario(int $biz, Conversation $conversa, Carbon $quando): bool
    {
        $regras = $this->filas->regras($biz, $this->filas->slugDaConversa($biz, (int) $conversa->id, $conversa->queue_override));
        if (! $this->recursos->ligado($biz, 'fora_do_horario') || $this->horario->aberto($biz, $quando, $regras)) {
            return false;
        }
        $volta = $this->horario->proximaAbertura($biz, $quando, $regras);
        $quandoVolta = $volta === null ? 'assim que possível' : match (true) {
            $volta->isSameDay($quando) => 'hoje às '.$volta->format('H:i'),
            $volta->isSameDay($quando->copy()->addDay()) => 'amanhã às '.$volta->format('H:i'),
            default => $volta->locale('pt_BR')->isoFormat('dddd, D [de] MMMM').' às '.$volta->format('H:i'),
        };

        return $this->automatico->enviar($conversa, str_replace('{{volta}}', $quandoVolta, (string) $this->recursos->ajuste($biz, 'texto_fora_do_horario')), 'whatsapp.fora_do_horario') !== null;
    }
}
