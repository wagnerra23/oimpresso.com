<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\ServiceOrderItemService;

/** Função `controle`: reabrir a OS concluída, encerrar cobrando só o que foi feito e edição simultânea. */
final class CicloDaOs
{
    public function __construct(
        private readonly DesfazerCobrancaDaOs $desfazer,
        private readonly EtapaDaOs $etapa,
        private readonly FichaDaOs $ficha,
        private readonly ServiceOrderItemService $itens,
    ) {}

    /** Volta para a execução com a cobrança, o estoque e a comissão desfeitos: concluir de novo gera tudo certo. */
    public function reabrir(ServiceOrder $os, string $motivo): void
    {
        DB::transaction(function () use ($os, $motivo): void {
            $os = $this->travar($os);
            if (! in_array($os->status, ['concluida', 'entregue'], true)) {
                throw new RegraDaOficina('Só uma OS concluída ou entregue pode ser reaberta.');
            }
            $vendas = $this->desfazer->executar($os, 'OS reaberta: '.$motivo, ficaComplemento: true);
            $os->forceFill(['transaction_id' => null, 'status' => 'em_servico', 'completed_at' => null, 'delivered_at' => null])->save();
            $this->etapa->mover($os, 'em_execucao', $motivo);
            $this->ficha->evento((int) $os->business_id, 'reaberta', ['motivo' => $motivo, 'vendas' => $vendas], (int) $os->id);
        });
    }

    /**
     * O cliente desistiu (ou recusou o orçamento) e o que já foi feito é cobrado. O resto sai da OS e fica
     * guardado como serviço recusado do veículo.
     *
     * @param list<int> $cobrar itens feitos
     * @param array{descricao:string,valor:float}|null $diagnostico
     */
    public function encerrar(ServiceOrder $os, string $motivo, array $cobrar, ?array $diagnostico): void
    {
        DB::transaction(function () use ($os, $motivo, $cobrar, $diagnostico): void {
            $os = $this->travar($os);
            if ($os->itensFechados()) {
                throw new RegraDaOficina('Esta OS já foi concluída ou cancelada.');
            }
            $itens = $this->ficha->itens($os);
            if (array_diff($cobrar, $itens->pluck('item.id')->map(fn ($id) => (int) $id)->all()) !== []) {
                throw new RegraDaOficina('Há item que não é desta OS.');
            }
            if ($diagnostico !== null && $diagnostico['valor'] > 0) {
                $novo = $this->itens->addItem((int) $os->business_id, (int) $os->id, ['tipo' => ServiceOrderItem::TIPO_MAO_OBRA,
                    'descricao' => $diagnostico['descricao'], 'quantidade' => 1, 'valor_unitario' => $diagnostico['valor']]);
                $cobrar[] = (int) $novo->id;
            }
            if ($cobrar === []) {
                throw new RegraDaOficina('Nada a cobrar: use Cancelar OS.');
            }
            foreach ($itens as $p) {
                if (! in_array((int) $p->item->id, $cobrar, true) && $p->ficha->cobrado_em === null) {
                    app(OrcamentoDaOs::class)->recusar($os, $p->item, $p->ficha, null);
                }
            }
            $this->ficha->evento((int) $os->business_id, 'encerrada', ['motivo' => $motivo, 'cobrados' => $cobrar], (int) $os->id);
            $os->forceFill(['status' => 'concluida', 'completed_at' => now()])->save();
            $this->etapa->mover($os, 'pronto_retirada', $motivo);
        });
    }

    /** Impressão digital da OS e dos itens: muda se alguém salvou depois que a tela foi aberta. */
    public function versao(ServiceOrder $os): string
    {
        $campos = array_diff_key((array) DB::table('service_orders')->where('business_id', $os->business_id)->where('id', $os->id)->first(),
            array_flip(['updated_at', 'approval_pin_attempts', 'approval_pin_window_start_at']));
        $itens = DB::table('oficina_service_order_items')->where('business_id', $os->business_id)->where('service_order_id', $os->id)
            ->whereNull('deleted_at')->orderBy('id')->get(['id', 'tipo', 'descricao', 'quantidade', 'valor_unitario', 'valor_total', 'product_id']);

        return substr(sha1(json_encode([$campos, $itens])), 0, 16);
    }

    public function conferirVersao(ServiceOrder $os, ?string $versao): void
    {
        if ($versao !== null && $versao !== '' && $versao !== $this->versao($os)) {
            throw new RegraDaOficina('Outra pessoa alterou esta OS enquanto você editava. Atualize a tela para não apagar o que ela fez.');
        }
    }

    private function travar(ServiceOrder $os): ServiceOrder
    {
        return ServiceOrder::query()->where('business_id', $os->business_id)->lockForUpdate()->findOrFail($os->id);
    }
}
