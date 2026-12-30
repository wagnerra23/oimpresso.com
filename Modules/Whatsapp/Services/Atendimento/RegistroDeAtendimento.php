<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Atendimento;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;

/**
 * Um atendimento começa quando o cliente escreve e ninguém o atende, e termina quando a conversa é
 * resolvida ou arquivada. A conversa é uma só para sempre; o atendimento é cada vez que ele volta. É
 * daqui que saem prazo, tempo de resposta, assunto e contrato (US-WA-335).
 *
 * Só registra: não manda mensagem nem muda a conversa. Quem chama pode estar na fila, sem sessão, por
 * isso a empresa é sempre explícita (ADR 0093) e as horas são as da empresa.
 */
final class RegistroDeAtendimento
{
    public function __construct(
        private readonly HorarioDeTrabalho $horario,
        private readonly Filas $filas,
        private readonly RecursosDoAtendimento $recursos,
        private readonly Contratos $contratos,
    ) {}

    public function aberto(int $biz, int $conversaId): ?object
    {
        return DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $conversaId)
            ->whereNull('resolvido_em')->orderByDesc('id')->first();
    }

    /** O cliente escreveu: abre o atendimento, se não houver, e a equipe passa a dever resposta. @return array{id: int, novo: bool} */
    public function clienteEscreveu(int $biz, int $conversaId, Carbon $quando): array
    {
        return DB::transaction(function () use ($biz, $conversaId, $quando) {
            // Conversa travada: duas mensagens juntas abrem um atendimento só.
            $c = DB::table('conversations')->where('business_id', $biz)->where('id', $conversaId)->lockForUpdate()->first(['channel_id', 'contact_id', 'assigned_user_id', 'queue_override']);
            $quando = $this->horario->noFuso($biz, $quando); // depois da trava, que tem de ser a primeira leitura
            $a = $this->aberto($biz, $conversaId);
            $novo = $a === null;
            if ($novo) {
                DB::table('whatsapp_atendimentos')->insert([
                    'business_id' => $biz, 'conversation_id' => $conversaId, 'channel_id' => $c?->channel_id, 'contact_id' => $c?->contact_id,
                    'responsavel_id' => $c?->assigned_user_id, 'fila' => $this->filas->slugDaConversa($biz, $conversaId, $c?->queue_override),
                    'aberto_em' => $quando, 'created_at' => $quando, 'updated_at' => $quando,
                ]);
                $a = $this->aberto($biz, $conversaId);
            } else {
                $this->fimDaEspera($biz, $a, $quando);
                if ($a->aviso_de_parada_em !== null) { // voltou a conversar: se parar de novo, é avisado de novo
                    DB::table('whatsapp_atendimentos')->where('id', $a->id)->update(['aviso_de_parada_em' => null]);
                }
            }
            if ($a->responder_ate === null) {
                $this->marcarPrazo($biz, $a, $quando);
            }

            return ['id' => (int) $a->id, 'novo' => $novo];
        });
    }

    /** Uma pessoa da equipe respondeu e a mensagem saiu. */
    public function equipeRespondeu(int $biz, int $conversaId, ?int $userId, Carbon $quando): void
    {
        $quando = $this->horario->noFuso($biz, $quando);
        $a = $this->aberto($biz, $conversaId);
        // Mensagem do celular que chega atrasada pode ser de antes deste atendimento: não responde a ele nem para o prazo.
        if ($a === null || $quando->lt($this->horario->ler($biz, $a->aberto_em))) {
            return;
        }
        $mudar = ['responder_ate' => null, 'avisado_em' => null, 'aviso_de_parada_em' => null, 'updated_at' => $quando];
        if ($a->primeira_resposta_em === null) {
            $mudar += ['primeira_resposta_em' => $quando, 'primeira_resposta_por' => $userId];
        }
        if ($a->responder_ate !== null) {
            $noPrazo = $quando->lte($this->horario->ler($biz, $a->responder_ate));
            // Uma resposta fora do prazo já descumpre o atendimento inteiro.
            $mudar['cumpriu_prazo'] = $a->cumpriu_prazo === 0 || $a->cumpriu_prazo === false ? false : $noPrazo;
        }
        DB::table('whatsapp_atendimentos')->where('id', $a->id)->update($mudar);
    }

    /** A equipe já fez a parte dela e espera o cliente: o relógio para até ele escrever. */
    public function esperarCliente(int $biz, int $conversaId, bool $espera): void
    {
        $a = $this->aberto($biz, $conversaId);
        $agora = $this->horario->agora($biz);
        if ($a === null) {
            return;
        }
        if (! $espera) {
            $this->fimDaEspera($biz, $a, $agora);
            $ultima = DB::table('conversations')->where('business_id', $biz)->where('id', $conversaId)->first(['last_inbound_at', 'last_outbound_at']);
            // A equipe ainda deve resposta? O prazo recomeça de agora: o tempo do cliente não conta.
            if ($a->responder_ate === null && $ultima?->last_inbound_at !== null && $ultima->last_inbound_at > (string) $ultima->last_outbound_at) {
                $this->marcarPrazo($biz, $a, $agora);
            }

            return;
        }
        DB::table('whatsapp_atendimentos')->where('id', $a->id)->update([
            'esperando_cliente_desde' => $a->esperando_cliente_desde ?? $agora, 'responder_ate' => null, 'avisado_em' => null, 'updated_at' => $agora,
        ]);
    }

    /** @param array{assunto?: ?string, solucao?: ?string, respostas?: ?array<string, mixed>} $como */
    public function encerrar(int $biz, int $conversaId, ?int $userId, array $como = []): ?int
    {
        return DB::transaction(function () use ($biz, $conversaId, $userId, $como) {
            // Conversa travada: dois cliques em Encerrar contam um atendimento.
            DB::table('conversations')->where('business_id', $biz)->where('id', $conversaId)->lockForUpdate()->value('id');

            return $this->encerrarTravada($biz, $conversaId, $userId, $como);
        });
    }

    /** @param array{assunto?: ?string, solucao?: ?string, respostas?: ?array<string, mixed>} $como */
    private function encerrarTravada(int $biz, int $conversaId, ?int $userId, array $como): ?int
    {
        $agora = $this->horario->agora($biz);
        $a = $this->aberto($biz, $conversaId);
        if ($a === null) {
            // Conversa de antes deste registro: guarda o fechamento com a hora da última mensagem do cliente.
            $c = DB::table('conversations')->where('business_id', $biz)->where('id', $conversaId)->first();
            if ($c === null || DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $conversaId)->exists()) {
                return null;
            }
            $this->clienteEscreveu($biz, $conversaId, $this->horario->ler($biz, $c->last_inbound_at) ?? $agora);
            $a = $this->aberto($biz, $conversaId);
        }
        $this->fimDaEspera($biz, $a, $agora);
        DB::table('whatsapp_atendimentos')->where('id', $a->id)->update([
            'resolvido_em' => $agora, 'resolvido_por' => $userId, 'responder_ate' => null, 'updated_at' => $agora,
            'assunto' => $como['assunto'] ?? $a->assunto, 'solucao' => $como['solucao'] ?? $a->solucao,
            'respostas_do_formulario' => ($como['respostas'] ?? null) ? json_encode($como['respostas'], JSON_UNESCAPED_UNICODE) : $a->respostas_do_formulario,
        ]);

        return (int) $a->id;
    }

    /** Alguém da equipe reabriu à mão: continua o mesmo atendimento, não conta outro. */
    public function reabrir(int $biz, int $conversaId): void
    {
        if ($this->aberto($biz, $conversaId) !== null) {
            return;
        }
        $ultimo = DB::table('whatsapp_atendimentos')->where('business_id', $biz)->where('conversation_id', $conversaId)->max('id');
        DB::table('whatsapp_atendimentos')->where('id', $ultimo)->update(['resolvido_em' => null, 'resolvido_por' => null]);
    }

    /** Fila ou responsável mudou: o atendimento aberto acompanha, e o prazo é o da fila nova. */
    public function conversaMudou(int $biz, int $conversaId): void
    {
        $a = $this->aberto($biz, $conversaId);
        $c = $a === null ? null : DB::table('conversations')->where('business_id', $biz)->where('id', $conversaId)->first(['contact_id', 'assigned_user_id', 'queue_override']);
        if ($c === null) {
            return;
        }
        $fila = $this->filas->slugDaConversa($biz, $conversaId, $c->queue_override);
        DB::table('whatsapp_atendimentos')->where('id', $a->id)->update(['fila' => $fila, 'responsavel_id' => $c->assigned_user_id, 'contact_id' => $c->contact_id]);
        if ($a->responder_ate !== null && ($fila !== $a->fila || $c->contact_id !== $a->contact_id)) {
            $desde = $this->horario->ler($biz, DB::table('conversations')->where('id', $conversaId)->value('last_inbound_at')) ?? $this->horario->agora($biz);
            $this->marcarPrazo($biz, $this->aberto($biz, $conversaId), $desde);
        }
    }

    private function fimDaEspera(int $biz, object $a, Carbon $quando): void
    {
        $desde = $this->horario->ler($biz, $a->esperando_cliente_desde);
        if ($desde === null) {
            return;
        }
        $a->esperando_cliente_desde = null;
        DB::table('whatsapp_atendimentos')->where('id', $a->id)->update([
            'esperando_cliente_desde' => null, 'aviso_de_parada_em' => null, 'updated_at' => $quando,
            'segundos_esperando_cliente' => (int) $a->segundos_esperando_cliente + ($quando->gt($desde) ? (int) $desde->diffInSeconds($quando, true) : 0),
        ]);
    }

    private function marcarPrazo(int $biz, object $a, Carbon $desde): void
    {
        $fila = $this->filas->daEmpresa($biz)[(string) $a->fila] ?? null;
        $minutos = ($a->contact_id !== null ? $this->contratos->prazoDoCliente($biz, (int) $a->contact_id) : null) ?? ($fila?->sla_minutes ? (int) $fila->sla_minutes : null);
        if ($minutos === null || ! $this->recursos->ligado($biz, 'prazos')) {
            return;
        }
        DB::table('whatsapp_atendimentos')->where('id', $a->id)->update([
            'prazo_minutos' => $minutos, 'avisado_em' => null, 'estourou_em' => null,
            'responder_ate' => $this->horario->somar($biz, $desde, $minutos, $fila?->regras ?? []),
        ]);
    }
}
