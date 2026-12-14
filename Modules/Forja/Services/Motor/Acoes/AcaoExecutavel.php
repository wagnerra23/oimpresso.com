<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Ação que o motor executa DEPOIS da aprovação do dono (ADR 0496 item 4, ADR 0497 proposta).
 *
 * - `preparar()` monta, por regra e com os campos lidos do banco da própria empresa, a mensagem
 *   (ou o rascunho) EXATO que sairia: texto em português, destinatário, canal e o hash do que foi
 *   montado. Não grava nada fora do motor e não envia nada.
 * - `executar()` só é chamado pelo ExecutorDeAcoes, que já conferiu empresa, aprovação, grupo,
 *   idempotência, limite de frequência e as duas chaves de envio. Mesmo assim, a ação que fala
 *   com o cliente confere `envio_cliente` de novo antes de tocar no canal (MotorAcoesArquiteturaTest).
 * - `chegaAoCliente()`: true = a ação manda algo para o cliente final e depende das duas chaves
 *   (config + política da empresa). false = registro interno (ex.: rascunho de compra).
 *
 * Campos de `preparado` (todos obrigatórios quando `status` = `pronto`):
 * `acao`, `status` (pronto | dispensada | sem_destinatario), `motivo`, `canal`, `destinatario`
 * (`cliente_id`, `nome`, `celular_final`), `mensagem`, `campos` (valores do banco citados no
 * texto), `hash` (do destinatário + canal + mensagem) e `preparado_em`.
 */
interface AcaoExecutavel
{
    public function acaoTipo(): string;

    public function chegaAoCliente(): bool;

    /** @return array<string, mixed> */
    public function preparar(int $businessId, Tarefa $t): array;

    /**
     * @param  array<string, mixed>  $preparado  o que `preparar()` devolveu agora
     * @return array<string, mixed> resultado: `status` (enviada | nao_enviada | sem_canal | rascunho_criado | ...) e `motivo`
     */
    public function executar(int $businessId, Tarefa $t, array $preparado): array;
}
