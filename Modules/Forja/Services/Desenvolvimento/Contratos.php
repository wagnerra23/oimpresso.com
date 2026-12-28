<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Desenvolvimento;

use App\Contracts\Tarefas\PedidosDoCliente;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use App\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Entities\Mcp\McpTask;

/** O que foi combinado com cada cliente: horas incluídas, prazo de atendimento e valor (só o dono). */
final class Contratos
{
    public function __construct(private readonly PessoasDaEquipe $pessoas, private readonly PedidosDoCliente $pedidos, private readonly HorasUteis $uteis) {}

    /** @param  array{minutos_mes?: ?int, prazos?: ?array<int, int>, valor_mes?: ?float}  $d */
    public function gravar(int $empresa, array $d, User $quem): void
    {
        $this->pessoas->exigir($quem, 'decidir');
        if (array_key_exists('valor_mes', $d)) {
            $this->pessoas->exigirDono($quem, 'mudar o valor');
        }
        DB::table('business')->where('id', $empresa)->exists() || throw new \DomainException('Escolha o cliente.');
        if (array_key_exists('prazos', $d)) {
            $d['prazos'] = $d['prazos'] === null ? null : json_encode(array_filter(array_map(intval(...), $d['prazos'])));
        }
        DB::table('forja_dev_contratos')->updateOrInsert(['business_id' => $empresa], $d + ['updated_at' => now()]);
    }

    /** @return list<array<string, mixed>> */
    public function lista(User $quem): array
    {
        return DB::table('forja_dev_contratos as c')->join('business as b', 'b.id', '=', 'c.business_id')->orderBy('b.name')->get(['c.*', 'b.name'])
            ->map(fn (object $c): array => [
                'id' => (int) $c->business_id, 'cliente' => $c->name, 'minutos_mes' => $c->minutos_mes, 'prazos' => json_decode((string) $c->prazos, true) ?: [],
            ] + ($quem->can('superadmin') ? ['valor_mes' => $c->valor_mes === null ? null : (float) $c->valor_mes] : []))->all();
    }

    /**
     * O relatório que se leva ao cliente: o que pediu, o que foi entregue, as horas e o prazo.
     *
     * @return array<string, mixed>
     */
    public function relatorio(int $empresa, CarbonImmutable $de, CarbonImmutable $ate): array
    {
        $chamados = $this->pedidos->daEmpresa($empresa, $de, $ate);
        $combinado = json_decode((string) DB::table('forja_dev_contratos')->where('business_id', $empresa)->value('prazos'), true) ?: [];
        $noPrazo = $fora = 0;
        foreach ($chamados as &$c) {
            $limite = (float) ($combinado[$c['gravidade']] ?? Recursos::ajuste('horas_gravidade_' . max(1, min(4, $c['gravidade']))));
            $c['horas_uteis'] = $this->uteis->entre(CarbonImmutable::parse($c['aberto_em']), CarbonImmutable::parse($c['fechado_em'] ?? now()));
            $c['limite'] = $limite;
            $c['no_prazo'] = $c['horas_uteis'] <= $limite;
            // O aberto que ainda cabe no prazo não conta nem a favor nem contra.
            if ($c['fechado_em'] !== null || ! $c['no_prazo']) {
                $c['no_prazo'] ? $noPrazo++ : $fora++;
            }
        }
        unset($c);
        $minutos = DB::table('forja_dev_horas')->where('business_id', $empresa)->whereBetween('dia', [$de->toDateString(), $ate->toDateString()])
            ->selectRaw('cobra, sum(minutos) as m')->groupBy('cobra')->pluck('m', 'cobra');
        $nome = DB::table('business')->where('id', $empresa)->value('name');

        return [
            'cliente'   => $nome,
            'de'        => $de->toDateString(), 'ate' => $ate->toDateString(),
            'pedidos'   => count($chamados),
            'atendidos' => count(array_filter($chamados, static fn (array $c): bool => $c['fechado_em'] !== null)),
            'entregas'  => McpTask::whereIn('task_id', array_filter(array_column($chamados, 'tarefa')))->where('status', 'done')->count(),
            'no_prazo'  => $noPrazo, 'fora_do_prazo' => $fora,
            'cumprido_pct' => $noPrazo + $fora === 0 ? null : (int) round($noPrazo * 100 / ($noPrazo + $fora)),
            'minutos_cobra' => (int) ($minutos[1] ?? 0), 'minutos_nao_cobra' => (int) ($minutos[0] ?? 0),
            'chamados'  => $chamados,
        ];
    }
}
