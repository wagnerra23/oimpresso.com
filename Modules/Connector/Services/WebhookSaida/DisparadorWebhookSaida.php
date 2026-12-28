<?php

declare(strict_types=1);

namespace Modules\Connector\Services\WebhookSaida;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Connector\Entities\WebhookDestino;
use Modules\Connector\Entities\WebhookEntrega;
use Modules\Connector\Jobs\EnviarWebhookSaidaJob;
use Throwable;

/**
 * Cria uma entrega por destino da empresa que assina o evento e põe o envio na fila
 * (US-CONN-021). Sem destino cadastrado, não faz nada.
 *
 * O payload é ENXUTO de propósito: ids e campos de controle, sem dado pessoal. Quem recebe
 * busca o detalhe pela API do Connector com o próprio token — assim nada de cliente viaja num
 * webhook que pode ter sido apontado errado.
 */
class DisparadorWebhookSaida
{
    /**
     * O `exists()` de disparar() evita o caso comum; quem garante "uma vez" é o índice único. Outra
     * gravação simultânea que chegou antes já criou a entrega, então aqui não há o que fazer.
     *
     * @param  array<string, mixed>  $dados
     */
    private function criar(array $dados): ?WebhookEntrega
    {
        try {
            // SUPERADMIN: fila/CLI sem sessão — business_id vai explícito nos dados.
            return WebhookEntrega::withoutGlobalScopes()->create($dados);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return null;
        }
    }

    public const VENDA_FINALIZADA = 'venda.finalizada';

    /** Conversa do atendimento começou, voltou, mudou de situação ou de responsável (`o_que`). */
    public const CONVERSA_SITUACAO = 'conversa.situacao';

    /** Registros novos da auditoria da empresa, em lote (`auditoria:enviar`). */
    public const AUDITORIA_LOTE = 'auditoria.lote';

    /** Quem dispara é o Fiscal (`AvisoDeNota`), a cada nota que muda de situação. */
    public const NOTAS = ['nota.autorizada', 'nota.recusada', 'nota.cancelada', 'nfse.autorizada', 'nfse.recusada', 'nfse.cancelada'];

    public const CONTRATO_CRIADO = 'contrato.criado';
    public const CONTRATO_CANCELADO = 'contrato.cancelado';
    public const FATURA_GERADA = 'fatura.gerada';
    public const FATURA_PAGA = 'fatura.paga';

    /** Eventos que esta versão emite. Destino só pode assinar estes. */
    public const EVENTOS = [self::VENDA_FINALIZADA, self::CONVERSA_SITUACAO, self::CONTRATO_CRIADO, self::CONTRATO_CANCELADO, self::FATURA_GERADA, self::FATURA_PAGA, ...self::NOTAS, self::AUDITORIA_LOTE];

    /**
     * @param  array<string, mixed>  $dados
     * @param  bool  $umaVezPorRecurso  se true, não repete o evento para o mesmo recurso no mesmo destino
     * @return int quantas entregas foram criadas
     */
    public function disparar(int $businessId, string $evento, ?int $recursoId, array $dados, bool $umaVezPorRecurso = false): int
    {
        // Contexto pode ser fila/CLI (sem sessão): o escopo global não filtra, então a empresa
        // vai explícita em toda consulta.
        // SUPERADMIN: fila/CLI sem sessão, o escopo global não filtra — business_id vai explícito no where.
        $destinos = WebhookDestino::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->get()
            ->filter(fn (WebhookDestino $d) => $d->assina($evento));

        $criadas = 0;
        foreach ($destinos as $destino) {
            // SUPERADMIN: fila/CLI sem sessão, o escopo global não filtra — business_id vai explícito no where.
            if ($umaVezPorRecurso && $recursoId !== null && WebhookEntrega::withoutGlobalScopes()
                ->where('business_id', $businessId)
                ->where('destino_id', $destino->id)
                ->where('evento', $evento)
                ->where('recurso_id', $recursoId)
                ->exists()) {
                continue;
            }

            $uuid = (string) Str::uuid();
            $entrega = $this->criar([
                'business_id' => $businessId,
                'destino_id' => $destino->id,
                'entrega_uuid' => $uuid,
                'evento' => $evento,
                'recurso_id' => $recursoId,
                'chave_unica' => $umaVezPorRecurso && $recursoId !== null ? $evento.':'.$recursoId : null,
                'payload' => [
                    'id' => $uuid,
                    'evento' => $evento,
                    'ocorrido_em' => now()->toIso8601String(),
                    'dados' => $dados,
                ],
                'status' => WebhookEntrega::PENDENTE,
            ]);
            if ($entrega === null) {
                continue;
            }

            $this->enfileirarDepoisDoCommit($entrega);
            $criadas++;
        }

        return $criadas;
    }

    /**
     * Manda de novo um aviso que esgotou as tentativas, com o mesmo identificador, para o outro sistema não
     * contar duas vezes. A troca de situação vai na própria consulta: dois cliques juntos enviam uma vez só.
     *
     * @return string|null o motivo de não enviar; null = foi para a fila
     */
    public function reenviar(int $businessId, int $entregaId): ?string
    {
        // SUPERADMIN: pode rodar em fila/CLI sem sessão — business_id vai explícito em toda consulta.
        $entrega = WebhookEntrega::withoutGlobalScopes()->where('business_id', $businessId)->find($entregaId);
        if ($entrega === null) {
            return 'Aviso não encontrado nesta empresa.';
        }
        // SUPERADMIN: mesma razão acima.
        if (! WebhookDestino::withoutGlobalScopes()->where('business_id', $businessId)->whereKey($entrega->destino_id)->where('ativo', true)->exists()) {
            return 'O destino deste aviso está desativado. Cadastre o endereço de novo para voltar a avisar.';
        }
        // SUPERADMIN: mesma razão acima.
        $mudou = WebhookEntrega::withoutGlobalScopes()->where('business_id', $businessId)->whereKey($entregaId)
            ->where('status', WebhookEntrega::FALHOU)->update(['status' => WebhookEntrega::PENDENTE, 'ultimo_erro' => null]);
        if ($mudou === 0) {
            return 'Só dá para enviar de novo o aviso que não foi entregue.';
        }
        $this->enfileirarDepoisDoCommit($entrega->refresh());

        return null;
    }

    /**
     * Enfileira só depois do commit da venda. O callback roda DENTRO do commit, fora do try/catch
     * do listener: se a fila falhar aqui, a venda já foi gravada e não pode receber erro. A entrega
     * fica `falhou`, com o motivo, em vez de `pendente` sem ninguém para enviar.
     */
    private function enfileirarDepoisDoCommit(WebhookEntrega $entrega): void
    {
        DB::afterCommit(function () use ($entrega) {
            try {
                Queue::connection(EnviarWebhookSaidaJob::CONEXAO)
                    ->push(new EnviarWebhookSaidaJob((int) $entrega->business_id, (int) $entrega->id));
            } catch (Throwable $e) {
                Log::error('webhook de saída: entrega não entrou na fila', [
                    'business_id' => (int) $entrega->business_id,
                    'entrega_id' => (int) $entrega->id,
                    'erro' => class_basename($e),
                ]);
                rescue(fn () => $entrega->update([
                    'status' => WebhookEntrega::FALHOU,
                    'ultimo_erro' => 'não entrou na fila: '.class_basename($e),
                ]));
            }
        });
    }
}
