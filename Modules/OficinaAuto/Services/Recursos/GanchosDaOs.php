<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Transaction;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\ServiceOrderItemService;

/**
 * Onde as funções por empresa entram no caminho que a OS já percorre. Cada gancho confere a chave antes de
 * agir: empresa sem função ligada segue pelo código de sempre. Exceção aqui desfaz a transição inteira.
 */
final class GanchosDaOs
{
    public const CANCELADO = ['cancelado', 'cancelada'];

    public function __construct(private readonly RecursosDaOficina $recursos) {}

    public function controla(ServiceOrder $os): bool
    {
        return $this->ligado($os, 'controle');
    }

    public function antesDeSalvar(ServiceOrder $os): void
    {
        if (! $os->isDirty(['current_stage_id', 'status'])) {
            return;
        }
        $etapa = $os->isDirty('current_stage_id') ? $this->chaveDaEtapa($os->current_stage_id) : null;
        if (in_array($etapa, self::CANCELADO, true) || ($os->isDirty('status') && $os->status === 'cancelada')) {
            $this->conferirCobranca($os);
        }
        if ($this->recursos->ligados((int) $os->business_id) === []) {
            return;
        }
        $deEtapa = $os->isDirty('current_stage_id') ? $this->chaveDaEtapa($os->getOriginal('current_stage_id')) : null;
        $situacao = $os->isDirty('status') ? (string) $os->status : null;
        if ((in_array($situacao, ['concluida', 'cancelada'], true) || in_array($etapa, self::CANCELADO, true)) && $this->ligado($os, 'equipe')) {
            app(TemposDaOs::class)->fechar((int) $os->business_id, (int) $os->id, $situacao === 'concluida' ? null : 'OS cancelada');
        }

        if ((in_array($etapa, self::CANCELADO, true) || $situacao === 'cancelada') && $this->ligado($os, 'controle')) {
            app(DesfazerCobrancaDaOs::class)->executar($os, 'OS cancelada');
            $os->status = 'cancelada';
            DB::table('vehicles')->where('business_id', $os->business_id)->where('id', $os->vehicle_id)
                ->where('current_rental_id', $os->id)->update(['current_rental_id' => null, 'updated_at' => now()]);

            return;
        }

        // Sem `controle`, a cobrança e a situação ficam como estão: só a peça separada volta ao saldo.
        if ((in_array($etapa, self::CANCELADO, true) || $situacao === 'cancelada') && $this->ligado($os, 'pecas')) {
            app(EstoqueDaOs::class)->soltar($os);
        }

        $aprovou = $deEtapa === 'aguardando_aprovacao' && in_array($etapa, EstoqueDaOs::ETAPAS_APROVADAS, true);
        if ($aprovou && $this->ligado($os, 'frota')) {
            app(FrotaDaOficina::class)->conferirAprovacao($os);
        }
        if ($aprovou && $this->ligado($os, 'pecas')) {
            app(EstoqueDaOs::class)->separar($os);
        }
        if ($situacao === 'concluida' && $this->ligado($os, 'frota')) {
            app(FrotaDaOficina::class)->conferirPedido($os);
        }
        if ($situacao === 'entregue' && $this->ligado($os, 'entrega')) {
            app(EntregaDaOs::class)->conferir($os);
        }
    }

    /**
     * UC-OSH-55: sem `controle` ninguém desfaz a venda nem devolve a peça usada, então a OS cobrada não se cancela.
     * Vale para toda empresa. Com `controle`, o cancelamento desfaz os dois e segue.
     */
    private function conferirCobranca(ServiceOrder $os): void
    {
        if (! $os->exists || $this->ligado($os, 'controle')) {
            return;
        }
        foreach (DesfazerCobrancaDaOs::vendasDaOs($os) as $venda) {
            if ((float) $venda->final_total > 0 || $venda->sell_lines()->exists()) {
                throw new RegraDaOficina('Esta OS já foi concluída e tem cobrança, por isso não pode ser cancelada: a venda ficaria a receber e as peças não voltariam ao estoque. Para cancelar OS já cobrada, peça ao suporte para ligar o controle da OS.');
            }
        }
    }

    public function aoCriar(ServiceOrder $os): void
    {
        if ($this->ligado($os, 'unidades')) {
            app(UnidadesDaOficina::class)->marcar($os);
        }
    }

    public function aoAprovar(ServiceOrder $os): void
    {
        if ($this->ligado($os, 'pecas')) {
            app(EstoqueDaOs::class)->separar($os);
        }
    }

    public function antesDeExcluir(ServiceOrder $os): void
    {
        if (! $this->ligado($os, 'controle')) {
            if ($this->ligado($os, 'pecas')) {
                app(EstoqueDaOs::class)->soltar($os);
            }

            return;
        }
        foreach (DesfazerCobrancaDaOs::vendasDaOs($os) as $venda) {
            throw new RegraDaOficina('Esta OS já gerou cobrança. Cancele a OS antes de excluir: assim a cobrança e as peças voltam junto.');
        }
        app(EstoqueDaOs::class)->soltar($os);
        DB::table('vehicles')->where('business_id', $os->business_id)->where('id', $os->vehicle_id)
            ->where('current_rental_id', $os->id)->update(['current_rental_id' => null, 'updated_at' => now()]);
    }

    /**
     * Conclusão com a venda detalhada (`venda`) ou dividida (`cobranca`). Devolve false quando a empresa segue
     * na venda de sempre. Falha aqui desfaz a conclusão: OS concluída sem cobrança é dinheiro perdido.
     *
     * @param array<string,mixed> $dados
     */
    public function cobrar(ServiceOrder $os, array $dados): bool
    {
        if (! $this->ligado($os, 'venda') && ! $this->ligado($os, 'cobranca')) {
            return false;
        }
        if (app(FichaDaOs::class)->itens($os)->isEmpty()) {
            return true; // nada lançado: não nasce venda de 0,00
        }
        DB::transaction(function () use ($os, $dados): void {
            $dados += $this->ligado($os, 'frota') ? app(FrotaDaOficina::class)->dadosDaVenda($os) : [];
            $venda = $this->ligado($os, 'cobranca')
                ? app(CobrancaDaOs::class)->concluir($os, $dados)
                : app(VendaDaOsOficina::class)->criar($os, $dados);
            $os->transaction_id = $venda->id;
            $os->saveQuietly();
            $this->comissoes($os, $venda);
        });

        return true;
    }

    /** Depois da venda de sempre: guarda de onde saiu a peça e calcula a comissão, se a empresa ligou. */
    public function depoisDaVenda(ServiceOrder $os, Transaction $venda, ServiceOrderItemService $itens): void
    {
        if ($this->ligado($os, 'controle') || $this->ligado($os, 'pecas')) {
            app(DesfazerCobrancaDaOs::class)->lembrarBaixa($os, $itens);
        }
        $this->comissoes($os, $venda);
    }

    private function comissoes(ServiceOrder $os, Transaction $venda): void
    {
        if ($this->ligado($os, 'equipe')) {
            app(ComissaoDoMecanico::class)->aoConcluir($os, $venda);
        }
    }

    private function ligado(ServiceOrder $os, string $recurso): bool
    {
        return $this->recursos->ligado((int) $os->business_id, $recurso);
    }

    private function chaveDaEtapa(mixed $id): ?string
    {
        return $id === null ? null : DB::table('sale_process_stages')->where('id', $id)->value('key');
    }
}
