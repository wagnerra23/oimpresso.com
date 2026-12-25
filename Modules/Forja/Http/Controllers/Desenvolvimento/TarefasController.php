<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Desenvolvimento;

use App\Http\Controllers\Controller;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Forja\Services\Desenvolvimento\Ajudante;
use Modules\Forja\Services\Desenvolvimento\FilaPorResultado;
use Modules\Forja\Services\Desenvolvimento\PessoasDaEquipe;
use Modules\Forja\Services\Desenvolvimento\Planilha;
use Modules\Forja\Services\Desenvolvimento\TarefasDaEquipe;
use Modules\Jana\Entities\Mcp\McpTask;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A tarefa na tela da Equipe: nova tarefa, gaveta, mudar várias, fila por resultado e planilha.
 *
 * Plataforma, sem empresa: `mcp_tasks` é da equipe inteira, e a permissão é a mesma da lista.
 */
class TarefasController extends Controller
{
    use RespondeNaTela;

    public function __construct(private readonly TarefasDaEquipe $tarefas)
    {
        $this->middleware('auth');
        $this->middleware('can:jana.mcp.usage.all');
    }

    public function mostrar(string $id): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', fn (User $eu): array => [
            'tarefa' => $this->tarefas->detalhe($id),
            'pode'   => array_map(fn (string $p): bool => app(PessoasDaEquipe::class)->pode($eu, $p), ['fazer' => 'fazer', 'decidir' => 'decidir']),
        ]);
    }

    public function criar(Request $request): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', function (User $eu) use ($request): array {
            $id = $this->tarefas->criar($request->validate([
                'titulo'     => ['required', 'string', 'min:3', 'max:250'],
                'detalhes'   => ['nullable', 'string', 'max:20000'],
                'tipo'       => ['nullable', Rule::in(['bug', 'task', 'chore', 'story'])],
                'modulo'     => ['nullable', 'string', 'max:60'],
                'quem'       => ['nullable', Rule::in($this->quemPode())],
                'prioridade' => ['nullable', Rule::in(McpTask::PRIORITIES)],
                'prazo'      => ['nullable', 'date_format:Y-m-d'],
                'horas'      => ['nullable', 'numeric', 'min:0', 'max:9999'],
                'principal'  => ['nullable', 'string', 'max:40'],
            ], ['titulo.*' => 'Escreva o que precisa ser feito.']), $eu);

            return ['msg' => "Tarefa {$id} criada.", 'id' => $id];
        });
    }

    public function mudar(Request $request, string $id): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', function (User $eu) use ($request, $id): string {
            $campos = $this->campos($request);
            $vistos = $request->validate(['vistos' => ['sometimes', 'array'], 'vistos.*' => ['nullable', static fn (string $c, mixed $v, \Closure $nao) => is_array($v) ? $nao('Abra a tarefa de novo antes de gravar.') : null]])['vistos'] ?? [];
            // Texto que chega sem dizer o que a pessoa leu só entra onde estava vazio.
            $vistos += array_fill_keys(array_intersect(TarefasDaEquipe::TEXTOS, array_keys($campos)), null);
            $this->tarefas->mudar($id, $campos, $eu, $vistos);

            return 'Salvo.';
        });
    }

    public function mudarVarias(Request $request): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', function (User $eu) use ($request): array {
            $ids = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['string', 'max:40']])['ids'];
            $r = $this->tarefas->mudarVarias($ids, $this->campos($request), $eu);
            $n = count($r['recusadas']);

            return $r + ['msg' => ($r['mudadas'] === 1 ? '1 tarefa mudou' : "{$r['mudadas']} tarefas mudaram") . ($n === 0 ? '.' : ($n === 1 ? '; 1 não pôde.' : "; {$n} não puderam."))];
        });
    }

    public function comentar(Request $request, string $id): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', function (User $eu) use ($request, $id): string {
            $this->tarefas->comentar($id, $request->validate(['texto' => ['required', 'string', 'max:5000']], ['texto.required' => 'Escreva o comentário.'])['texto'], $eu);

            return 'Comentário enviado.';
        });
    }

    public function conferir(string $id): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', function (User $eu) use ($id): string {
            $this->tarefas->conferir($id, $eu);

            return "Tarefa {$id} terminada.";
        });
    }

    public function devolver(Request $request, string $id): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', function (User $eu) use ($request, $id): string {
            $this->tarefas->devolver($id, $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:500']], ['motivo.*' => 'Escreva o que falta.'])['motivo'], $eu);

            return 'Devolvida para quem fez.';
        });
    }

    public function aprovar(string $id): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', function (User $eu) use ($id): string {
            $n = $this->tarefas->aprovar($id, $eu);

            return $n >= 2 ? 'Aprovada pelas duas pessoas.' : 'Aprovada por você. Falta mais uma pessoa.';
        });
    }

    public function depender(Request $request, string $id): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', function (User $eu) use ($request, $id): string {
            $de = strtoupper($request->validate(['de' => ['required', 'string', 'max:40']])['de']);
            $this->tarefas->depender($id, $de, $eu);

            return "{$id} espera {$de}.";
        });
    }

    /** A fila do que ainda não começou, com a conta de cada uma e quando deve sair. */
    public function fila(Request $request, FilaPorResultado $fila): JsonResponse
    {
        return $this->fazer('fila_por_resultado', fn (User $eu): array => $fila->daEquipe($eu, $request->integer('equipe') ?: null));
    }

    public function parecidos(Request $request, Ajudante $ajudante): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', function (User $eu) use ($request, $ajudante): array {
            $d = $request->validate(['texto' => ['required', 'string', 'max:2000'], 'menos' => ['nullable', 'string', 'max:40'], 'chamado' => ['nullable', 'integer']]);

            return ['parecidos' => $ajudante->parecidos($d['texto'], $eu, $d['menos'] ?? null, isset($d['chamado']) ? (int) $d['chamado'] : null)];
        });
    }

    /** Antes de aceitar o chamado: a IA lê o que já existe, também na Entrada. A pessoa decide o que fazer. */
    public function parecidosPelaIa(Request $request, Ajudante $ajudante): JsonResponse
    {
        return $this->fazer('ia', function (User $eu) use ($request, $ajudante): array {
            $d = $request->validate(['texto' => ['required', 'string', 'max:2000'], 'chamado' => ['nullable', 'integer']]);

            return ['parecidos' => $ajudante->parecidosPelaIa($d['texto'], isset($d['chamado']) ? (int) $d['chamado'] : null, $eu)];
        });
    }

    public function sugerir(Request $request, Ajudante $ajudante): JsonResponse
    {
        return $this->fazer('ia', function (User $eu) use ($request, $ajudante): array {
            $d = $request->validate(['relato' => ['required', 'string', 'min:10', 'max:4000'], 'modulos' => ['present', 'array', 'max:80'], 'modulos.*' => ['string', 'max:60']]);

            return ['sugestao' => $ajudante->triar($d['relato'], $d['modulos'], $eu)];
        });
    }

    /** Rascunho da resposta a quem pediu; a pessoa lê e manda, ou não. */
    public function rascunho(Request $request, Ajudante $ajudante): JsonResponse
    {
        return $this->fazer('ia', fn (User $eu): array => ['texto' => $ajudante->rascunho('resposta', $request->validate(['texto' => ['required', 'string', 'max:5000']])['texto'], $eu)]);
    }

    public function baixar(Planilha $planilha): StreamedResponse
    {
        abort_unless(Recursos::ligado('tarefa_na_tela'), 404);

        return $planilha->tarefas();
    }

    public function trazer(Request $request, Planilha $planilha): JsonResponse
    {
        return $this->fazer('tarefa_na_tela', function (User $eu) use ($request, $planilha): array {
            $request->validate(['arquivo' => ['required', 'file', 'max:5120', 'extensions:csv,txt']], ['arquivo.*' => 'Escolha um arquivo CSV de até 5 MB.']);
            $r = $planilha->trazer($request->file('arquivo')->getRealPath(), $eu);

            $diz = static fn (int $n, string $um, string $muitos): ?string => $n === 0 ? null : "{$n} " . ($n === 1 ? $um : $muitos);
            $frase = implode(', ', array_filter([$diz($r['criadas'], 'tarefa criada', 'tarefas criadas'), $diz($r['repetidas'], 'já tinha vindo antes', 'já tinham vindo antes'), $diz(count($r['recusadas']), 'recusada', 'recusadas')]));

            return $r + ['msg' => $frase === '' ? 'A planilha não tem nenhuma tarefa.' : "{$frase}."];
        });
    }

    /** @return array<string, mixed>  só o que veio no pedido */
    private function campos(Request $request): array
    {
        $d = $request->validate([
            'title'          => ['sometimes', 'required', 'string', 'min:3', 'max:250'],
            'description'    => ['sometimes', 'nullable', 'string', 'max:20000'],
            'status'         => ['sometimes', Rule::in(McpTask::STATUSES)],
            'type'           => ['sometimes', Rule::in(['bug', 'task', 'chore', 'story', 'spike'])],
            'priority'       => ['sometimes', Rule::in(McpTask::PRIORITIES)],
            'module'         => ['sometimes', 'required', 'string', 'max:60'],
            'owner'          => ['sometimes', 'nullable', Rule::in($this->quemPode())],
            'due_date'       => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'estimate_h'     => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999'],
            'motivo_recusa'  => ['sometimes', 'string', 'max:500'],
            'como_testado'   => ['sometimes', 'nullable', 'string', 'max:5000'],
            'prazo_cliente'  => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'gravidade'      => ['sometimes', 'nullable', 'integer', 'between:0,4'],
            'impacto'        => ['sometimes', 'nullable', 'integer', 'between:0,3'],
            'manutencao'     => ['sometimes', 'boolean'],
            'sensivel'       => ['sometimes', 'boolean'],
            'titulo_publico' => ['sometimes', 'nullable', 'string', 'max:160'],
            'resultado_esperado' => ['sometimes', 'nullable', 'string', 'max:500'],
            'resultado_obtido'   => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        if (isset($d['due_date'])) {
            $d['due_date'] = CarbonImmutable::parse($d['due_date']);
        }
        if (isset($d['motivo_recusa'])) {
            $t = McpTask::where('task_id', $request->route('id'))->first();
            $d['custom_fields'] = [McpTask::REFUSAL_REASON_KEY => $d['motivo_recusa']] + (is_array($t?->custom_fields) ? $t->custom_fields : []);
            unset($d['motivo_recusa']);
        }
        abort_if($d === [], 422);

        return $d;
    }

    /** @return list<string> */
    private function quemPode(): array
    {
        return [...app(PessoasDaEquipe::class)->todas()->pluck('usuario')->all(), 'claude'];
    }
}
