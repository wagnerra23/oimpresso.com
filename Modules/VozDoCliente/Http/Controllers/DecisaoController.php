<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Http\Controllers;

use App\Contracts\Tarefas\AvisoDoSistema;
use App\User;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Jana\Entities\Mcp\McpTask;
use Modules\Jana\Entities\Mcp\McpTaskEvent;
use Modules\Jana\Services\TaskRegistry\CorrecaoNoAr;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Services\TriarChamado;

/**
 * O canal Chamados da Jana (ADR 0507): o que espera a decisão do dono da plataforma.
 *
 * Duas esperas: o aceito por outra pessoa, que pede para começar, e o pronto, que pede o sim. O que
 * a equipe ou o Claude fez vem de `custom_fields.entrega` da tarefa; sem ele, o cartão diz só o que
 * se sabe. Aprovar conclui o chamado; não publica nada. Com PR na entrega, o chamado só conclui, e
 * quem relatou só é avisado, quando a correção entra no ar (`chamados:concluir-publicados`).
 */
class DecisaoController extends Controller
{
    /** Campos da entrega que o cartão mostra. */
    private const ENTREGA = ['causa', 'mudanca', 'testes', 'risco', 'link', 'novidade'];

    public function index(AvisoDoSistema $novidades): JsonResponse
    {
        $this->soODono();

        $tarefas = McpTask::where('task_id', 'like', TriarChamado::PROJETO . '-%')
            ->whereIn('status', ['review', McpTask::AWAITING_HUMAN])->get()->keyBy('task_id');
        // SUPERADMIN: soODono() conferiu; o canal junta os chamados de todas as empresas.
        $chamados = Sinal::withoutGlobalScope('business_id')
            ->leftJoin('business', 'business.id', '=', 'voz_sinais.business_id')
            ->where('voz_sinais.status', Sinal::STATUS_TRIADO)
            ->whereIn('voz_sinais.triado_para_us', $tarefas->keys()->all())
            ->orderByDesc('voz_sinais.severidade')->orderBy('voz_sinais.id')->limit(30)
            ->get(['voz_sinais.*', 'business.name as empresa_nome']);

        // Quando passou a esperar o dono: a lista de assuntos da Jana é por ordem de chegada (UC-JUNICA-94).
        $desde = McpTaskEvent::query()->whereIn('task_id', $chamados->pluck('triado_para_us'))
            ->whereIn('to_value', ['review', McpTask::AWAITING_HUMAN])->orderBy('id')->pluck('created_at', 'task_id');

        return response()->json(['decisoes' => $chamados->map(function (Sinal $s) use ($tarefas, $desde): array {
            /** @var McpTask $tarefa */
            $tarefa = $tarefas->get($s->triado_para_us);
            $campos = $tarefa->custom_fields;
            $entrega = is_array($campos) && is_array($campos['entrega'] ?? null) ? $campos['entrega'] : [];

            return [
                'id'       => $s->id,
                'etapa'    => $tarefa->status === McpTask::AWAITING_HUMAN ? 'comecar' : 'entrega',
                'titulo'   => $tarefa->title,
                'chegou_em' => ($desde->get($s->triado_para_us) ?? $s->getAttribute('created_at'))?->toIso8601String(),
                'modulo'   => $s->modulo_sugerido,
                'empresa'  => $s->getAttribute('empresa_nome'),
                'autor'    => $s->autor_nome,
                'relato'   => $s->texto,
                'quem_fez' => $tarefa->owner,
                'entrega'  => array_filter(
                    array_map(fn ($v) => is_scalar($v) ? (string) $v : '', array_intersect_key($entrega, array_flip(self::ENTREGA)))
                ),
                'espera_publicar' => CorrecaoNoAr::prDe($tarefa) !== null,
                // O que quem relatou vai receber: o cartão mostra este texto e o Aprovar envia o mesmo.
                'resposta' => is_string($entrega['resposta'] ?? null) && trim($entrega['resposta']) !== ''
                    ? mb_substr(trim($entrega['resposta']), 0, 500) : TriarChamado::RESPOSTA_PADRAO,
            ];
        })->values(), 'novidade' => $novidades->esperandoODono()]);
    }

    public function decidir(Request $request, int $id, TriarChamado $triagem): JsonResponse
    {
        $quem = $this->soODono();
        $dados = $request->validate([
            'acao'  => ['required', Rule::in(['aprovar', 'ajuste', 'recusar'])],
            'texto' => ['required_unless:acao,aprovar', 'nullable', 'string', 'max:500'],
        ], ['texto.required_unless' => $request->input('acao') === 'ajuste' ? 'Escreva o que falta ajustar.' : 'Diga por que não.',
            'texto.max' => 'Resuma em até 500 letras.']);

        try {
            $msg = $triagem->decidir($id, $dados['acao'], trim((string) ($dados['texto'] ?? '')), $quem);

            return response()->json(['ok' => true, 'msg' => $msg]);
        } catch (DomainException $e) {
            return response()->json(['ok' => false, 'msg' => $e->getMessage()], 409);
        }
    }

    private function soODono(): User
    {
        $quem = auth()->user();
        abort_unless($quem instanceof User && $quem->can('superadmin'), 403);

        return $quem;
    }
}
