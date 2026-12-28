<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\AprovacaoDosItens;
use Modules\OficinaAuto\Services\ServiceOrderItemService;

/**
 * Função `orcamento`: serviço pronto, aprovação de parte, recusados, desconto e material de consumo.
 * O total da OS é sempre a soma de `valor_total` dos itens vivos: item recusado sai da OS e vai para a lista
 * do veículo, e o desconto é repartido entre os itens. Assim tela, link do cliente e venda leem o mesmo número.
 */
final class OrcamentoDaOs
{
    /** A linha é reconhecida por esta observação, que também aparece na tela. */
    public const CONSUMO = 'Calculado sobre a mão de obra';

    public const RELANCADO = 'Recusado em visita anterior';

    public function __construct(
        private readonly RecursosDaOficina $recursos,
        private readonly FichaDaOs $ficha,
        private readonly ServiceOrderItemService $itens,
    ) {}

    // ---- Serviços prontos (valem para todas as unidades da empresa) ------------------------------------

    /** @param array<string,mixed> $dados nome, minutos, garantia e itens */
    public function salvarServico(int $businessId, array $dados, ?int $id = null): int
    {
        return DB::transaction(function () use ($businessId, $dados, $id): int {
            foreach ($dados['itens'] as $i) {
                if (! empty($i['product_id']) && DB::table('products')->where('business_id', $businessId)->where('id', $i['product_id'])->doesntExist()) {
                    throw new RegraDaOficina('Há peça que não é desta empresa.');
                }
            }
            $campos = ['nome' => $dados['nome'], 'minutos' => $dados['minutos'] ?? null, 'garantia_dias' => $dados['garantia_dias'] ?? null,
                'garantia_km' => $dados['garantia_km'] ?? null, 'ativo' => $dados['ativo'] ?? true, 'updated_at' => now()];
            if ($id === null) {
                $id = (int) DB::table('oficina_servicos')->insertGetId($campos + ['business_id' => $businessId, 'created_at' => now()]);
            } elseif (DB::table('oficina_servicos')->where('business_id', $businessId)->where('id', $id)->update($campos) === 0) {
                throw new RegraDaOficina('Serviço não encontrado.');
            }
            DB::table('oficina_servico_itens')->where('business_id', $businessId)->where('servico_id', $id)->delete();
            foreach ($dados['itens'] as $i) {
                DB::table('oficina_servico_itens')->insert(['business_id' => $businessId, 'servico_id' => $id, 'tipo' => $i['tipo'],
                    'descricao' => $i['descricao'], 'quantidade' => $i['quantidade'] ?? 1, 'valor_unitario' => $i['valor_unitario'] ?? 0,
                    'product_id' => $i['product_id'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            }

            return $id;
        });
    }

    /** @return Collection<int,\stdClass> */
    public function servicos(int $businessId): Collection
    {
        $itens = DB::table('oficina_servico_itens')->where('business_id', $businessId)->orderBy('id')->get()->groupBy('servico_id');

        return DB::table('oficina_servicos')->where('business_id', $businessId)->where('ativo', true)->orderBy('nome')->get()
            ->map(function (\stdClass $s) use ($itens): \stdClass {
                $s->itens = ($itens[$s->id] ?? collect())->values();
                $s->total = round((float) $s->itens->sum(fn ($i) => round($i->quantidade * $i->valor_unitario, 2)), 2);

                return $s;
            });
    }

    /** Lança todos os itens do serviço de uma vez, já com tempo previsto e garantia. @return list<int> */
    public function lancarServico(ServiceOrder $os, int $servicoId): array
    {
        $servico = $this->servicos((int) $os->business_id)->firstWhere('id', $servicoId);
        if ($servico === null) {
            throw new RegraDaOficina('Serviço não encontrado.');
        }

        return DB::transaction(function () use ($os, $servico): array {
            $ids = [];
            $minutos = $servico->minutos;
            foreach ($servico->itens as $i) {
                $item = $this->itens->addItem((int) $os->business_id, (int) $os->id, ['tipo' => $i->tipo, 'descricao' => $i->descricao,
                    'quantidade' => $i->quantidade, 'valor_unitario' => $i->valor_unitario, 'product_id' => $i->product_id]);
                $ficha = array_filter(['garantia_dias' => $servico->garantia_dias, 'garantia_km' => $servico->garantia_km], fn ($v) => $v !== null);
                if ($i->tipo === ServiceOrderItem::TIPO_MAO_OBRA && $minutos !== null) {
                    $ficha['minutos_previstos'] = $minutos; // o tempo é do serviço: vai na primeira mão de obra
                    $minutos = null;
                }
                if ($ficha !== []) {
                    $this->ficha->salvarItem($item, $ficha);
                }
                $ids[] = (int) $item->id;
            }

            return $ids;
        });
    }

    // ---- Decisão do cliente ------------------------------------------------------------------------------

    /**
     * Aprovação por telefone, balcão ou mensagem: quem disse sim, por onde e a quais itens.
     *
     * @param array{nome:string,meio:string,contact_id?:?int,itens?:?list<int>,ciencia?:?string} $dados
     */
    public function aprovar(ServiceOrder $os, array $dados): void
    {
        DB::transaction(function () use ($os, $dados): void {
            $os = ServiceOrder::query()->where('business_id', $os->business_id)->lockForUpdate()->findOrFail($os->id);
            if ($os->itensFechados() || $os->approval_decision === 'approved') {
                throw new RegraDaOficina('Esta OS já está aprovada, concluída ou cancelada.');
            }
            if ($this->recursos->ligado((int) $os->business_id, 'frota')) {
                app(FrotaDaOficina::class)->conferirQuemAprova($os, isset($dados['contact_id']) ? (int) $dados['contact_id'] : null);
            }
            $this->separarRecusados($os, $dados['itens'] ?? null, $dados['ciencia'] ?? null);
            $this->ficha->evento((int) $os->business_id, 'aprovacao', ['nome' => $dados['nome'], 'meio' => $dados['meio'],
                'contact_id' => $dados['contact_id'] ?? null, 'total' => $this->itens->recalcularTotal((int) $os->id)], (int) $os->id);
            $os->forceFill(['status' => 'aprovada', 'approval_requested_at' => $os->approval_requested_at ?? now(),
                'approval_decided_at' => now(), 'approval_decision' => 'approved']);
            app(AprovacaoDosItens::class)->fotografar($os); // UC-OBD-17: o sim vale para estes itens
            $os->save();
        });
    }

    /**
     * Tira da OS o que não foi aprovado. `null` = aprovou tudo. Item de segurança só sai com o nome de quem
     * tomou ciência do risco.
     *
     * @param list<int>|null $aprovados
     */
    public function separarRecusados(ServiceOrder $os, ?array $aprovados, ?string $ciencia): void
    {
        if ($aprovados === null) {
            return;
        }
        $itens = $this->ficha->itens($os);
        if (array_diff($aprovados, $itens->pluck('item.id')->map(fn ($id) => (int) $id)->all()) !== []) {
            throw new RegraDaOficina('Há item que não é desta OS.');
        }
        if ($aprovados === []) {
            throw new RegraDaOficina('Nenhum item aprovado: use Recusar orçamento.');
        }
        foreach ($itens as $p) {
            if (! in_array((int) $p->item->id, $aprovados, true)) {
                $this->recusar($os, $p->item, $p->ficha, $ciencia, true);
            } else {
                $this->ficha->salvarItem($p->item, ['decisao' => 'aprovado']);
            }
        }
    }

    public function recusar(ServiceOrder $os, ServiceOrderItem $item, object $ficha, ?string $ciencia, bool $exigeCiencia = false): void
    {
        if ($exigeCiencia && $ficha->seguranca && trim((string) $ciencia) === '') {
            throw new RegraDaOficina("\"{$item->descricao}\" é item de segurança: informe o nome de quem está ciente do risco.");
        }
        if ($item->notes !== self::CONSUMO) {
            DB::table('oficina_servicos_recusados')->insert(['business_id' => $os->business_id, 'vehicle_id' => $os->vehicle_id, 'service_order_id' => $os->id,
                'tipo' => $item->tipo, 'descricao' => $item->descricao, 'quantidade' => $item->quantidade, 'valor_unitario' => $item->valor_unitario,
                'valor_total' => $item->valor_total, 'product_id' => $item->product_id, 'seguranca' => (bool) $ficha->seguranca,
                'ciencia_de' => $ciencia, 'created_at' => now(), 'updated_at' => now()]);
        }
        $item->delete();
    }

    /** Recusados do veículo que ainda não voltaram para uma OS. @return Collection<int,object> */
    public function recusados(int $businessId, int $vehicleId): Collection
    {
        return DB::table('oficina_servicos_recusados')->where('business_id', $businessId)->where('vehicle_id', $vehicleId)
            ->whereNull('relancado_na_os')->orderByDesc('seguranca')->orderByDesc('id')->get();
    }

    public function relancar(ServiceOrder $os, int $recusadoId): int
    {
        return DB::transaction(function () use ($os, $recusadoId): int {
            $r = DB::table('oficina_servicos_recusados')->where('business_id', $os->business_id)->where('vehicle_id', $os->vehicle_id)
                ->where('id', $recusadoId)->whereNull('relancado_na_os')->lockForUpdate()->first();
            if ($r === null) {
                throw new RegraDaOficina('Serviço recusado não encontrado para este veículo.');
            }
            $item = $this->itens->addItem((int) $os->business_id, (int) $os->id, ['tipo' => $r->tipo, 'descricao' => $r->descricao,
                'quantidade' => $r->quantidade, 'valor_unitario' => $r->valor_unitario, 'product_id' => $r->product_id, 'notes' => self::RELANCADO]);
            if ($r->seguranca) {
                $this->ficha->salvarItem($item, ['seguranca' => true]);
            }
            DB::table('oficina_servicos_recusados')->where('id', $r->id)->update(['relancado_na_os' => $os->id, 'updated_at' => now()]);

            return (int) $item->id;
        });
    }

    // ---- Preço -------------------------------------------------------------------------------------------

    /** Reparte o desconto entre os itens, no centavo. Zero desfaz. Acima do limite da empresa, só o gerente. */
    public function desconto(ServiceOrder $os, float $valor, string $motivo, bool $gerente): float
    {
        return DB::transaction(function () use ($os, $valor, $motivo, $gerente): float {
            $this->desfazerDesconto($os);
            $itens = $this->ficha->itens($os)->filter(fn ($p) => (float) $p->item->valor_total > 0 && $p->ficha->cobrado_em === null)->values(); // o que já foi cobrado numa etapa não muda
            $total = round((float) $itens->sum(fn ($p) => (float) $p->item->valor_total), 2);
            $valor = round($valor, 2);
            if ($valor < 0 || $valor > $total) {
                throw new RegraDaOficina('O desconto não pode passar do que falta cobrar desta OS.');
            }
            $limite = (float) $this->recursos->ajuste((int) $os->business_id, 'desconto_max_pct');
            if ($total > 0 && $valor > round($total * $limite / 100, 2) && ! $gerente) {
                throw new RegraDaOficina('Desconto acima de '.str_replace('.', ',', (string) $limite).'%: peça ao gerente para aplicar.');
            }
            $antes = [];
            $resta = $valor;
            foreach ($itens as $n => $p) {
                $cheio = (float) $p->item->valor_total;
                $parte = $n === $itens->count() - 1 ? $resta : round($valor * $cheio / $total, 2);
                $resta = round($resta - $parte, 2);
                $antes[(int) $p->item->id] = ['de' => $cheio, 'para' => round($cheio - $parte, 2)];
                $this->gravarTotal($p->item, round($cheio - $parte, 2));
            }
            $this->ficha->salvarOs($os, ['desconto_valor' => $valor, 'desconto_motivo' => $motivo, 'desconto_por' => auth()->id()]);
            $this->ficha->evento((int) $os->business_id, 'desconto', ['valor' => $valor, 'motivo' => $motivo, 'itens' => $antes], (int) $os->id);

            return $this->itens->recalcularTotal((int) $os->id);
        });
    }

    private function desfazerDesconto(ServiceOrder $os): void
    {
        $ultimo = $this->ficha->eventos((int) $os->business_id, ['service_order_id' => (int) $os->id, 'tipo' => 'desconto'])->last();
        foreach ($ultimo->dados['itens'] ?? [] as $id => $v) {
            $item = $this->ficha->itens($os)->first(fn ($p) => (int) $p->item->id === (int) $id && $p->ficha->cobrado_em === null)?->item;
            // Item com preço mexido depois do desconto fica como está: o valor novo é o que vale.
            if ($item !== null && abs((float) $item->valor_total - (float) $v['para']) < 0.005) {
                $this->gravarTotal($item, (float) $v['de']);
            }
        }
    }

    /** Taxa de material de consumo sobre a mão de obra, com teto. Uma linha só por OS, recalculada a cada chamada. */
    public function consumo(ServiceOrder $os): float
    {
        $ajustes = $this->recursos->ajustes((int) $os->business_id);
        $itens = $this->ficha->itens($os)->pluck('item');
        $linha = $itens->firstWhere('notes', self::CONSUMO);
        if ($linha !== null && $this->ficha->item($linha)->cobrado_em !== null) {
            return (float) $linha->valor_total;
        }
        $base = (float) $itens->filter(fn ($i) => $i->tipo === ServiceOrderItem::TIPO_MAO_OBRA && $i->notes !== self::CONSUMO)->sum(fn ($i) => (float) $i->valor_total);
        $valor = round($base * (float) $ajustes['consumo_pct'] / 100, 2);
        $valor = (float) $ajustes['consumo_teto'] > 0 ? min($valor, (float) $ajustes['consumo_teto']) : $valor;
        if ($valor <= 0) {
            $linha?->delete();
        } elseif ($linha !== null) {
            $linha->update(['valor_unitario' => $valor, 'valor_total' => $valor]);
        } else {
            $this->itens->addItem((int) $os->business_id, (int) $os->id, ['tipo' => ServiceOrderItem::TIPO_MAO_OBRA,
                'descricao' => 'Material de consumo', 'quantidade' => 1, 'valor_unitario' => $valor, 'notes' => self::CONSUMO]);
        }

        return $valor;
    }

    /** @return array{decididas:int,aprovadas:int,taxa:?float,os_cobradas:int,valor_medio:?float} */
    public function indicadores(int $businessId, string $de, string $ate): array
    {
        $decididas = DB::table('service_orders')->where('business_id', $businessId)->whereNull('deleted_at')
            ->whereNotNull('approval_decision')->whereBetween('approval_decided_at', [$de.' 00:00:00', $ate.' 23:59:59']);
        $total = (clone $decididas)->count();
        $aprovadas = $decididas->where('approval_decision', 'approved')->count();
        $cobradas = DB::table('service_orders as o')->join('transactions as t', 't.id', '=', 'o.transaction_id')
            ->where('o.business_id', $businessId)->whereNull('o.deleted_at')->where('t.status', 'final')->where('t.final_total', '>', 0)
            ->whereBetween('t.transaction_date', [$de.' 00:00:00', $ate.' 23:59:59'])
            ->selectRaw('COUNT(DISTINCT o.id) AS n, SUM(t.final_total) AS v')->first();

        return ['decididas' => $total, 'aprovadas' => $aprovadas, 'taxa' => $total > 0 ? round($aprovadas * 100 / $total, 1) : null,
            'os_cobradas' => (int) $cobradas->n, 'valor_medio' => $cobradas->n > 0 ? round((float) $cobradas->v / (int) $cobradas->n, 2) : null];
    }

    /** `valor_total` sozinho: o modelo só recalcula quando muda quantidade ou preço, e só zera se vier zero na criação. */
    private function gravarTotal(ServiceOrderItem $item, float $valor): void
    {
        $item->fill(['valor_total' => $valor]);
        $item->save();
    }
}
