<?php

declare(strict_types=1);

namespace Modules\Jana\Services\TaskRegistry;

use Illuminate\Support\Collection;
use Modules\Jana\Entities\Mcp\McpTaskEvent;

/**
 * O histórico de uma tarefa cujo relator pediu para sair (US-FORJA-030).
 *
 * `mcp_task_events` é auditoria e o banco não deixa mudar (gatilhos da migration 2026_06_15_160000; a
 * retenção está em Modules/Forja/Config/retention.php). Então as linhas de antes do pedido continuam
 * dizendo quem fez, quando e o quê, mas o texto livre não aparece em nenhuma tela nem para o Claude.
 * Todo leitor do histórico passa por aqui.
 */
final class HistoricoSemDados
{
    public const MARCA = 'Dados de quem relatou tirados das telas a pedido da pessoa; o registro antigo fica guardado, sem acesso por aqui';

    private const NO_LUGAR = 'mudou um texto, que saiu das telas a pedido de quem relatou';

    /** Campos de texto livre, com a nota que o histórico grava para cada um. */
    private const TEXTOS = [
        "Campo 'title' atualizado via tasks-update", "Campo 'description' atualizado via tasks-update",
        "Campo 'custom_fields' atualizado via tasks-update", "Campo 'acceptance_ref' atualizado via tasks-update",
        ExtrasDaTarefa::CAMPOS['como_testado'], ExtrasDaTarefa::CAMPOS['titulo_publico'],
        ExtrasDaTarefa::CAMPOS['resultado_esperado'], ExtrasDaTarefa::CAMPOS['resultado_obtido'],
    ];

    public static function marcar(string $tarefa): void
    {
        EventoDaTarefa::log(taskId: $tarefa, eventType: 'field_updated', author: 'sistema', note: self::MARCA);
    }

    /**
     * @param  Collection<int, McpTaskEvent>  $eventos  de uma tarefa só
     * @return Collection<int, McpTaskEvent>  os mesmos, só para ler: nunca gravar o que sai daqui
     */
    public static function ler(string $tarefa, Collection $eventos): Collection
    {
        $pedido = McpTaskEvent::where('task_id', $tarefa)->where('author', 'sistema')->where('note', self::MARCA)->max('id');
        if ($pedido === null) {
            return $eventos;
        }

        return $eventos->each(static function (McpTaskEvent $e) use ($pedido): void {
            if ($e->id >= $pedido) {
                return;
            }
            if ($e->event_type === 'commented') {
                $e->setAttribute('note', null);
            } elseif (in_array($e->note, self::TEXTOS, true)) {
                $e->forceFill(['from_value' => null, 'to_value' => null, 'texto_antes' => null, 'note' => self::NO_LUGAR]);
            }
        });
    }
}
