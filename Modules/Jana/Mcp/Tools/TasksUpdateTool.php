<?php

declare(strict_types=1);

namespace Modules\Jana\Mcp\Tools;

use App\Support\Desenvolvimento\RecursosDoDesenvolvimento;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Modules\Jana\Services\TaskRegistry\CycleRefResolver;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Mcp\Tools\Concerns\AuthorizesMcpMutation;
use Modules\Jana\Services\TaskRegistry\EsperaDoDono;
use Modules\Jana\Services\TaskRegistry\TaskCrudService;

/**
 * TaskRegistry Fase 1 (US-TR-005) — Tool tasks-update.
 *
 * Atualiza campos de uma task (status/owner/sprint/priority) no DB.
 * NÃO modifica o SPEC.md — DB-only.
 *
 * ADR 0144 (2026-05-13): mudança via tasks-update é DURÁVEL. O webhook
 * de sync do SPEC.md NÃO sobrescreve mais status/owner/sprint/priority
 * em tasks já existentes — DB virou canon de estado vivo, SPEC virou
 * template descritivo. Não precisa mais editar o SPEC pra fixar o status.
 *
 * ADR 0502 (2026-12-17): `cycle` vincula a task a um cycle (key, id ou
 * `current`; "—" desvincula). `cycle_id` virou estado vivo — o sync do
 * SPEC não o apaga mais. Antes disto nenhuma tool gravava o vínculo.
 */
class TasksUpdateTool extends Tool
{
    use AuthorizesMcpMutation;

    protected string $name = 'tasks-update';

    protected string $title = 'Atualizar task (status/owner/sprint/priority/cycle)';

    protected string $description = 'Atualiza campos de uma US-* no DB. Mudança é DURÁVEL — o webhook de sync do SPEC.md não sobrescreve status/owner/sprint/priority/cycle em tasks existentes (ADR 0144 + 0502). Use pra mudar status, reatribuir owner, mudar priority ou vincular a um cycle (`cycle`). O SPEC.md continua sendo fonte da descrição/título/labels e do estado inicial de USs novas.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'task_id' => $schema->string()
                ->description('ID da task, ex: US-NFSE-001')
                ->required(),
            'status' => $schema->string()
                ->description('Novo status: todo|doing|review|done|blocked|cancelled'),
            'owner' => $schema->string()
                ->description('Novo owner (ex: eliana, wagner). Use "—" pra remover.'),
            'sprint' => $schema->string()
                ->description('Novo sprint (ex: B, 2026-W20). Use "—" pra remover.'),
            'priority' => $schema->string()
                ->description('Nova prioridade: p0|p1|p2|p3'),
            'cycle' => $schema->string()
                ->description('Vincular a um cycle: key (ex: CYCLE-2026-W52), id numérico ou "current" (o ativo). Use "—" pra desvincular. É o vínculo que o cycles-active lê; sprint é outro campo.'),
            'module' => $schema->string()
                ->description('Mover task pra outro módulo (ex: COPI→JANA pós-rename ADR 0088). Use uppercase.'),
            'acceptance_ref' => $schema->string()
                ->description('Prova de DoD pra fechar a task (URL do PR / commit SHA / path de teste Pest / evidência smoke). Recomendado ao mover pra done — Fase 2 ADR 0278. Use "—" pra limpar.'),
            'entrega' => $schema->object([
                'causa'    => $schema->string()->description('O que era'),
                'mudanca'  => $schema->string()->description('O que muda para quem usa'),
                'testes'   => $schema->string()->description('O que foi testado e o resultado'),
                'risco'    => $schema->string()->description('O que pode dar errado; "Baixo" se for o caso'),
                'link'     => $schema->string()->description('Endereço https do PR'),
                'resposta' => $schema->string()->description('Texto que quem relatou o chamado vai receber (até 500 letras)'),
                'novidade' => $schema->string()->description('Uma linha para as Novidades que todos os clientes leem (até 160 letras), só quando muda algo que eles percebem. Dúvida, elogio e mudança interna ficam sem. Se a mensagem do commit já traz a linha, vale a de lá'),
            ])->description('O que foi feito, para o cartão de decisão na Jana (chamados CHAM-*). Preencha ao mandar para review. Só os campos enviados mudam; "—" limpa. Nunca ponha nome, empresa, documento ou valor de cliente. Com PR em `link`, quem relatou só é avisado quando a correção entrar no ar.'),
            'author' => $schema->string()
                ->description('Quem está fazendo a mudança (para audit log). Default: wagner.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $taskId = trim((string) $request->get('task_id', ''));
        if ($taskId === '') {
            return Response::text('❌ task_id é obrigatório.');
        }

        $author = trim((string) $request->get('author', 'wagner')) ?: 'wagner';

        // A5 (ADR 0278): principal CONFIÁVEL = dono do token MCP (não o $author
        // auto-declarado/spoofável). Alimenta o sinal de mutação claim-less no
        // TaskCrudService. Mesmo idiom do TasksClaimTool (human_principal do lease).
        $user = $request->user();
        $principal = $user !== null
            ? (string) ($user->username ?? $user->email ?? ('user#' . $user->getAuthIdentifier()))
            : null;

        $campos = [];
        foreach (['status', 'owner', 'sprint', 'priority', 'module', 'acceptance_ref'] as $field) {
            $val = $request->get($field);
            if ($val !== null) {
                $v = trim((string) $val);
                if ($field === 'module') {
                    $v = strtoupper($v);
                }
                $campos[$field] = ($v === '' || $v === '—' || $v === '-') ? null : $v;
            }
        }

        if (($entrega = $request->get('entrega')) !== null) {
            $erro = $this->entrega($taskId, $entrega, $campos);
            if ($erro !== null) {
                return Response::text('❌ ' . $erro);
            }
        }

        // ADR 0502 — vínculo task→cycle. Resolve a referência e recusa cycle de
        // outro projeto (task sem projeto, que é a maioria das US de SPEC, aceita).
        $cycleRef = $request->get('cycle');
        if ($cycleRef !== null) {
            $ref = trim((string) $cycleRef);
            if ($ref === '' || $ref === '—' || $ref === '-') {
                $campos['cycle_id'] = null;
            } else {
                try {
                    $cycle = CycleRefResolver::resolver($ref);
                } catch (\RuntimeException $e) {
                    return Response::text('❌ ' . $e->getMessage());
                }
                $taskProject = McpTask::where('task_id', $taskId)->value('project_id');
                if ($taskProject !== null && (int) $taskProject !== (int) $cycle->project_id) {
                    return Response::text("❌ {$taskId} é de outro projeto que o cycle {$cycle->key}. Vínculo entre projetos é recusado.");
                }
                $campos['cycle_id'] = (int) $cycle->id;
            }
        }

        if (empty($campos)) {
            return Response::text('❌ Nenhum campo para atualizar. Informe ao menos um: status, owner, sprint, priority, cycle, module, entrega.');
        }

        // Valida status se fornecido
        if (isset($campos['status'])) {
            $validos = ['todo', 'doing', 'review', 'done', 'blocked', 'cancelled'];
            if (! in_array($campos['status'], $validos, true)) {
                return Response::text('❌ Status inválido: ' . $campos['status'] . '. Válidos: ' . implode(', ', $validos));
            }
        }

        // Valida priority se fornecida
        if (isset($campos['priority']) && ! in_array($campos['priority'], ['p0', 'p1', 'p2', 'p3'], true)) {
            return Response::text('❌ Priority inválida. Válidas: p0, p1, p2, p3.');
        }

        // A3 (ADR 0070/0278) — scope FINO advance vs close. Fechar (status→done/
        // cancelled) é transição terminal → exige jana.mcp.tasks.close; qualquer
        // outra mutação → jana.mcp.tasks.advance. Backward-safe: o umbrella legado
        // jana.mcp.tasks.write autoriza AMBOS (tokens existentes não quebram).
        // Checado AQUI (não no topo) porque advance/close depende do status parseado.
        $terminal = isset($campos['status']) && in_array($campos['status'], ['done', 'cancelled'], true);
        $scope = $terminal ? 'jana.mcp.tasks.close' : 'jana.mcp.tasks.advance';
        $deny = $this->authorizeMcpMutation($request, $scope);
        if ($deny !== null && $this->authorizeMcpMutation($request, 'jana.mcp.tasks.write') !== null) {
            return $deny; // sem o scope fino E sem o umbrella legado → nega
        }

        if (isset($campos['status']) && RecursosDoDesenvolvimento::ligado('so_dono_decide')) {
            $de = (string) McpTask::where('task_id', $taskId)->orWhere('identifier', $taskId)->value('status');
            if (! EsperaDoDono::podeDecidir($de, $user instanceof \Illuminate\Contracts\Auth\Access\Authorizable ? $user : null)) {
                return Response::error('⛔ ' . EsperaDoDono::AVISO);
            }
        }

        try {
            $result = app(TaskCrudService::class)->update($taskId, $campos, $author, $principal);
        } catch (\Throwable $e) {
            return Response::text('❌ ' . $e->getMessage());
        }

        $task   = $result['task'];
        $events = $result['events'];

        if (empty($events)) {
            return Response::text("ℹ️ Nenhuma mudança detectada — valores já são os mesmos em **{$task->task_id}**.");
        }

        $linhas  = "✅ **{$task->task_id}** atualizada por {$author}:\n\n";
        foreach ($events as $ev) {
            $from = $ev->from_value ? "`{$ev->from_value}`" : '_(vazio)_';
            $to   = $ev->to_value   ? "`{$ev->to_value}`"   : '_(removido)_';
            $linhas .= "- **{$ev->event_type}**: {$from} → {$to}\n";
        }
        $linhas .= "\n_DB atualizado — mudança é durável (ADR 0144: DB canon, SPEC template)._";

        return Response::text($linhas);
    }

    /** Campos da entrega e o tamanho máximo de cada um. */
    private const ENTREGA = ['causa' => 1000, 'mudanca' => 1000, 'testes' => 1000, 'risco' => 1000, 'link' => 300, 'resposta' => 500, 'novidade' => 160];

    /**
     * Junta a entrega ao que a tarefa já guarda em `custom_fields`; devolve o erro, ou nulo.
     *
     * @param  array<string, mixed>  $campos
     */
    private function entrega(string $taskId, mixed $nova, array &$campos): ?string
    {
        if (is_string($nova)) {
            $nova = json_decode($nova, true); // há cliente MCP que manda o objeto como texto
        }
        if (! is_array($nova) || $nova === [] || array_diff_key($nova, self::ENTREGA) !== []) {
            return 'entrega aceita só: ' . implode(', ', array_keys(self::ENTREGA)) . '.';
        }

        $atuais = McpTask::where('task_id', $taskId)->orWhere('identifier', $taskId)->first()?->custom_fields;
        $atuais = is_array($atuais) ? $atuais : [];
        $entrega = is_array($atuais['entrega'] ?? null) ? $atuais['entrega'] : [];
        foreach ($nova as $campo => $valor) {
            if ($valor !== null && ! is_string($valor)) {
                return "entrega.{$campo} precisa ser texto.";
            }
            $valor = trim((string) $valor);
            if (mb_strlen($valor) > self::ENTREGA[$campo]) {
                return "entrega.{$campo} passa de " . self::ENTREGA[$campo] . ' letras. Resuma.';
            }
            if (in_array($valor, ['', '—', '-'], true)) {
                unset($entrega[$campo]);

                continue;
            }
            if ($campo === 'link' && ! str_starts_with($valor, 'https://')) {
                return 'entrega.link precisa começar com https://.';
            }
            $entrega[$campo] = $valor;
        }
        $campos['custom_fields'] = ['entrega' => $entrega] + $atuais;

        return null;
    }
}
