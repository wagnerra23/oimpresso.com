<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Services;

use App\Contracts\Tarefas\PedidosDoCliente;
use App\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\VozDoCliente\Entities\Sinal;
use Modules\VozDoCliente\Entities\SinalMovimento;

/**
 * O que a Equipe pode saber dos chamados por trás de uma tarefa: quantos, de quais empresas, desde
 * quando e quanto dói. Nunca o texto nem o nome.
 *
 * SUPERADMIN: a tarefa é da plataforma e pode ter pedidos de várias empresas; por isso as leituras
 * daqui não filtram pela sessão. Quem chama já passou pela permissão da Equipe.
 */
final class PedidosPorTarefa implements PedidosDoCliente
{
    public function porTarefa(array $tarefas): array
    {
        if ($tarefas === []) {
            return [];
        }
        $diretos = DB::table('voz_sinais')->whereIn('triado_para_us', $tarefas)
            ->get(['id', 'business_id', 'triado_para_us as tarefa', 'severidade', 'created_at']);
        $dona = $diretos->pluck('tarefa', 'id');
        $juntos = DB::table('voz_sinais')->whereIn('igual_a', $dona->keys())
            ->get(['id', 'business_id', 'igual_a', 'severidade', 'created_at'])
            ->each(fn (object $s) => $s->tarefa = $dona[$s->igual_a]);

        return $diretos->concat($juntos)->groupBy('tarefa')->map(fn ($s): array => [
            'empresas'  => $s->pluck('business_id')->map(intval(...))->unique()->values()->all(),
            'pedidos'   => $s->count(),
            'gravidade' => (int) $s->max('severidade'),
            'desde'     => (string) $s->min('created_at'),
        ])->all();
    }

    public function avisarPrazo(string $tarefa): int
    {
        return $this->daTarefa($tarefa)->whereNotNull('user_id')->where('status', '!=', Sinal::STATUS_FECHADO)
            ->update(['tem_novidade' => true]);
    }

    public function pediu(string $tarefa, User $pessoa): bool
    {
        return $this->daTarefa($tarefa)->where('business_id', $pessoa->business_id)->where('user_id', $pessoa->id)->exists();
    }

    public function daEmpresa(int $businessId, CarbonInterface $de, CarbonInterface $ate): array
    {
        $chamados = DB::table('voz_sinais')->where('business_id', $businessId)
            ->whereBetween('created_at', [$de, $ate])->orderBy('id')->get(['id', 'triado_para_us', 'severidade', 'status', 'created_at']);
        $atos = DB::table('voz_sinal_movimentos')->where('business_id', $businessId)->whereIn('sinal_id', $chamados->pluck('id'))
            ->orderBy('id')->get(['sinal_id', 'acao', 'created_at'])->groupBy('sinal_id');

        return $chamados->map(function (object $c) use ($atos): array {
            $meus = $atos->get($c->id, collect());

            return [
                'id'            => (int) $c->id,
                'tarefa'        => $c->triado_para_us,
                'gravidade'     => (int) $c->severidade,
                'aberto_em'     => (string) $c->created_at,
                'respondido_em' => $meus->first(fn (object $m): bool => ! in_array($m->acao, [SinalMovimento::RESPONDEU, SinalMovimento::VOLTOU], true))?->created_at,
                'fechado_em'    => $c->status === Sinal::STATUS_FECHADO
                    ? $meus->whereIn('acao', [SinalMovimento::FECHADO, SinalMovimento::CONCLUIDO])->last()?->created_at : null,
            ];
        })->all();
    }

    private function daTarefa(string $tarefa): Builder
    {
        $diretos = DB::table('voz_sinais')->where('triado_para_us', $tarefa)->pluck('id');

        return DB::table('voz_sinais')->where(fn (Builder $q) => $q->whereIn('id', $diretos)->orWhereIn('igual_a', $diretos));
    }
}
