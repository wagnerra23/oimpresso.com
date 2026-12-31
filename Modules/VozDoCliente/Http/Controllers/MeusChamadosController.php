<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Http\Controllers;

use App\Contracts\Arquivos\AnexosDoApp;
use App\Contracts\Tarefas\AvisoDoSistema;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Closure;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Entities\SinalMovimento;
use Modules\VozDoCliente\Services\FotosDoChamado;
use Modules\VozDoCliente\Services\TriarChamado;

/**
 * "Meus chamados": o lado de quem relatou (ADR 0495). Não pede permissão, mas só alcança o que a
 * própria pessoa escreveu, na empresa da sessão. O andamento interno e o número do chamado igual
 * nunca saem daqui: ele pode ser de outra empresa.
 */
class MeusChamadosController extends Controller
{
    private const QUANTOS = 30;

    public function index(): JsonResponse
    {
        $chamados = $this->meus()->orderByDesc('tem_novidade')->orderByDesc('id')->limit(self::QUANTOS)->get();
        $conversas = SinalMovimento::query()->where('business_id', $this->empresa())
            ->whereIn('sinal_id', $chamados->pluck('id'))->orderBy('id')->get()->groupBy('sinal_id');

        $doTrabalho = $this->doTrabalho($chamados);

        return response()->json([
            'chamados' => $chamados->map(fn (Sinal $s) => $this->paraTela($s, $conversas->get($s->id, collect())) + $doTrabalho[$s->id])->values(),
        ]);
    }

    /**
     * O prazo prometido, a nota e se já saiu nas Novidades, só com as chaves ligadas para esta empresa (US-FORJA-030). O chamado
     * junto de outro lê a tarefa do original, sem dizer qual é.
     *
     * @param  Collection<int, Sinal>  $chamados
     * @return array<int, array{prazo: ?string, avaliar: ?string, nota: ?int, na_novidade: bool}>
     */
    private function doTrabalho(Collection $chamados): array
    {
        $prazo = Recursos::ligado('cliente_prazo', $this->empresa());
        $nota = Recursos::ligado('cliente_nota', $this->empresa());
        $novidade = Recursos::ligado('cliente_novidades', $this->empresa());
        $vazio = ['prazo' => null, 'avaliar' => null, 'nota' => null, 'na_novidade' => false];
        if (! $prazo && ! $nota && ! $novidade) {
            return $chamados->mapWithKeys(fn (Sinal $s): array => [$s->id => $vazio])->all();
        }
        // SUPERADMIN: o original pode ser de outra empresa; daqui só sai a data.
        $originais = Sinal::withoutGlobalScope('business_id')->whereIn('id', $chamados->pluck('igual_a')->filter())->pluck('triado_para_us', 'id');
        $tarefa = $chamados->mapWithKeys(fn (Sinal $s): array => [$s->id => $s->triado_para_us ?? $originais[$s->getAttribute('igual_a')] ?? null]);
        $datas = $prazo ? DB::table('mcp_task_extras')->whereIn('task_id', $tarefa->filter())->pluck('prazo_cliente', 'task_id') : collect();
        $prontas = $nota ? DB::table('mcp_tasks')->whereIn('task_id', $tarefa->filter())->where('status', 'done')->pluck('task_id')->flip() : collect();
        $dadas = $nota ? DB::table('forja_dev_avaliacoes')->where('user_id', (int) auth()->id())->whereIn('task_id', $prontas->keys())->pluck('nota', 'task_id') : collect();
        /** @var User $eu */
        $eu = auth()->user();
        $publicadas = $novidade ? app(AvisoDoSistema::class)->publicadas($tarefa->filter()->values()->all(), $eu) : [];

        return $chamados->mapWithKeys(fn (Sinal $s): array => [$s->id => [
            'prazo'   => $s->status === Sinal::STATUS_FECHADO && $s->getAttribute('igual_a') === null ? null : ($datas[$tarefa[$s->id]] ?? null),
            'avaliar' => $s->status === Sinal::STATUS_FECHADO && $prontas->has($tarefa[$s->id]) ? $tarefa[$s->id] : null,
            'nota'    => isset($dadas[$tarefa[$s->id]]) ? (int) $dadas[$tarefa[$s->id]] : null,
            'na_novidade' => $s->status === Sinal::STATUS_FECHADO && in_array($tarefa[$s->id], $publicadas, true),
        ]])->all();
    }

    /** A pessoa leu as respostas. A pergunta sem resposta continua avisando. */
    public function lidos(Request $request): JsonResponse
    {
        // Com `id`, só aquele: na lista de assuntos da Jana abre-se um chamado por vez (UC-JUNICA-94).
        $so = $request->validate(['id' => ['nullable', 'integer']])['id'] ?? null;

        // O prazo novo chega com o chamado aberto: lido, também para de avisar.
        $this->meus()->where('tem_novidade', true)->when($so !== null, fn ($q) => $q->where('voz_sinais.id', $so))
            ->where(fn ($q) => $q->where('status', Sinal::STATUS_FECHADO)->orWhereNull('vez')->orWhere('vez', '!=', TriarChamado::VEZ_DA_PESSOA))
            ->update(['tem_novidade' => false]);

        return response()->json(['ok' => true]);
    }

    public function responder(Request $request, int $id, TriarChamado $triagem): JsonResponse
    {
        return $this->falar($request, $id, 'Escreva a resposta.', 1, function (string $texto, User $eu) use ($id, $triagem): string {
            $triagem->responder($id, $texto, $eu);

            return "Resposta enviada. O chamado {$id} continua com a equipe.";
        });
    }

    public function voltou(Request $request, int $id, TriarChamado $triagem): JsonResponse
    {
        return $this->falar($request, $id, 'Conte o que ainda acontece.', 5, function (string $texto, User $eu) use ($id, $triagem): string {
            $triagem->voltou($id, $texto, $eu);

            return "O chamado {$id} voltou para a equipe.";
        });
    }

    /** A foto só abre pelo chamado: para quem relatou ou para quem pode ler a caixa dele. */
    public function foto(int $id, int $foto, AnexosDoApp $anexos): Response
    {
        $eu = auth()->user();
        // SUPERADMIN: a caixa dele é de todas as empresas (decisão [W] 2026-12-11).
        $chamado = $eu->can('superadmin')
            ? Sinal::withoutGlobalScope('business_id')->findOrFail($id)
            : Sinal::query()->where('business_id', $this->empresa())->findOrFail($id);
        abort_unless($eu->can('superadmin') || $eu->can('vozdocliente.triar') || (int) $chamado->user_id === (int) $eu->id, 404);
        abort_unless(in_array($foto, FotosDoChamado::ids($chamado), true), 404);

        $arquivo = $anexos->conteudo((int) $chamado->business_id, $foto);
        abort_if($arquivo === null || ! str_starts_with($arquivo['tipo'], 'image/'), 404);

        return response($arquivo['corpo'], 200, [
            'Content-Type'           => $arquivo['tipo'],
            'Cache-Control'          => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function empresa(): int
    {
        return (int) (session('user.business_id') ?? session('business.id'));
    }

    private function meus()
    {
        return Sinal::query()->where('voz_sinais.business_id', $this->empresa())->where('user_id', (int) auth()->id());
    }

    /** @param  Closure(string, User): string  $acao */
    private function falar(Request $request, int $id, string $falta, int $minimo, Closure $acao): JsonResponse
    {
        $this->meus()->findOrFail($id);
        $texto = $request->validate(['texto' => ['required', 'string', "min:{$minimo}", 'max:500']], [
            'texto.required' => $falta,
            'texto.min'      => $falta,
            'texto.max'      => 'Resuma em até 500 letras.',
        ])['texto'];

        /** @var User $eu */
        $eu = auth()->user();

        try {
            return response()->json(['ok' => true, 'msg' => $acao($texto, $eu)]);
        } catch (DomainException $e) {
            return response()->json(['ok' => false, 'msg' => $e->getMessage()], 409);
        }
    }

    /**
     * @param  Collection<int, SinalMovimento>  $movimentos
     * @return array<string, mixed>
     */
    private function paraTela(Sinal $s, Collection $movimentos): array
    {
        $fechado = $s->status === Sinal::STATUS_FECHADO;
        $fim = $fechado
            ? ($movimentos->whereIn('acao', [SinalMovimento::FECHADO, SinalMovimento::CONCLUIDO])->last()?->motivo ?? 'Resolvido')
            : null;
        $junto = $fim === TriarChamado::MOTIVOS['duplicado'];

        return [
            'id'       => $s->id,
            'texto'    => $s->texto,
            'tipo'     => $s->getAttribute('tipo') ?? 'problema',
            'tela'     => $s->getAttribute('tela'),
            'quando'   => $s->getAttribute('created_at')?->toIso8601String(),
            // Quando a equipe falou por último: a lista de assuntos da Jana é por ordem de chegada.
            'respondido_em' => $movimentos->whereIn('acao', [SinalMovimento::PERGUNTOU, SinalMovimento::FECHADO, SinalMovimento::CONCLUIDO])->last()?->created_at?->toIso8601String(),
            'situacao' => match (true) {
                $fechado => 'fim',
                $s->getAttribute('vez') === TriarChamado::VEZ_DA_PESSOA => 'pergunta',
                $s->status === Sinal::STATUS_TRIADO => 'resolvendo',
                default => 'recebido',
            },
            'fim'      => $junto ? 'Já estamos cuidando' : ($fim === TriarChamado::MOTIVOS['duvida'] ? 'Respondido' : $fim),
            'bom'      => $fechado && ! $junto && $fim !== TriarChamado::MOTIVOS['nao_vamos_fazer'],
            'resposta' => $fechado ? $s->getAttribute('resposta') : null,
            'nova'     => (bool) $s->getAttribute('tem_novidade'),
            // Elogio não volta; o que espera o outro igual também não.
            'pode_voltar' => $fechado && ! $junto && $s->getAttribute('tipo') !== 'elogio',
            'conversa' => $movimentos->whereIn('acao', [SinalMovimento::PERGUNTOU, SinalMovimento::RESPONDEU, SinalMovimento::VOLTOU])
                ->map(fn (SinalMovimento $m) => ['equipe' => $m->acao === SinalMovimento::PERGUNTOU, 'texto' => $m->motivo])->values(),
            'fotos'    => FotosDoChamado::enderecos($s),
        ];
    }
}
