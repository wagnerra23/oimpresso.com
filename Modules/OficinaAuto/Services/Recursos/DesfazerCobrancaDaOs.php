<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Sells\VendaNaoCancelavelException;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\ServiceOrderItemService;

/**
 * Cancelar ou reabrir a OS desfaz tudo o que a conclusão fez: a venda (e o título dela), a peça no estoque e
 * a comissão. Venda com dinheiro recebido ou nota emitida não é desfeita: a mensagem diz o que resolver antes.
 */
final class DesfazerCobrancaDaOs
{
    public function __construct(
        private readonly CancelamentoDaVenda $cancelamento,
        private readonly EstoqueDaOs $estoque,
        private readonly FichaDaOs $ficha,
    ) {}

    /**
     * @param bool $ficaComplemento reabrir não cancela o complemento que a seguradora já aprovou: ele não é refeito na conclusão
     * @return list<int> vendas canceladas
     */
    public function executar(ServiceOrder $os, string $motivo, bool $ficaComplemento = false): array
    {
        return DB::transaction(function () use ($os, $motivo, $ficaComplemento): array {
            $canceladas = [];
            foreach (self::vendasDaOs($os) as $venda) {
                if ($ficaComplemento && str_starts_with((string) $venda->os_ref, "SO-{$os->id}-C")) {
                    continue;
                }
                $comLinhas = $venda->sell_lines()->exists();
                try {
                    $this->cancelamento->aplicar((int) $os->business_id, (int) $venda->id, $motivo);
                } catch (VendaNaoCancelavelException $e) {
                    throw new RegraDaOficina('A cobrança desta OS não pode ser desfeita ainda. '.$e->getMessage());
                }
                $this->devolverPecas($os, $venda, $comLinhas);
                $canceladas[] = (int) $venda->id;
            }
            $this->estoque->soltar($os);
            DB::table('oficina_os_item_fichas')->where('business_id', $os->business_id)->where('service_order_id', $os->id)
                ->whereNotNull('cobrado_em')->update(['cobrado_em' => null, 'updated_at' => now()]);
            DB::table('oficina_comissoes')->where('business_id', $os->business_id)->where('service_order_id', $os->id)->whereNull('estornada_em')
                ->update(['estornada_em' => now(), 'estorno_motivo' => mb_substr($motivo, 0, 120), 'updated_at' => now()]);

            return $canceladas;
        });
    }

    /** @return iterable<Transaction> vendas em pé desta OS: a da conclusão, as por etapa (-E) e a franquia (-F) */
    public static function vendasDaOs(ServiceOrder $os): iterable
    {
        return Transaction::query()->where('business_id', $os->business_id)->where('type', 'sell')->where('source', 'oficina')
            ->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->where('os_ref', "SO-{$os->id}")->orWhere('os_ref', 'like', "SO-{$os->id}-%"))
            ->orderBy('id')->get();
    }

    private function devolverPecas(ServiceOrder $os, Transaction $venda, bool $comLinhas): void
    {
        $evento = $this->ficha->eventos((int) $os->business_id, ['service_order_id' => (int) $os->id, 'tipo' => 'estoque_baixado'])
            ->last(fn ($e) => (int) ($e->dados['venda'] ?? 0) === (int) $venda->id);

        if ($comLinhas) {
            // O cancelamento já devolveu tudo ao local da venda: aqui só volta ao depósito o que tinha saído dele.
            foreach ($evento->dados['movimentos'] ?? [] as $m) {
                if ((int) $m['local'] !== (int) $venda->location_id) {
                    $this->estoque->mexer((int) $os->business_id, (int) $m['produto'], (int) $venda->location_id, -(float) $m['qtd']);
                    $this->estoque->mexer((int) $os->business_id, (int) $m['produto'], (int) $m['local'], (float) $m['qtd']);
                }
            }

            return;
        }

        if ($venda->getAttribute('location_id') !== null && $evento === null) {
            return; // venda desta função só com serviço ou franquia: não tirou peça nenhuma
        }

        // Venda de sempre, sem local e sem linhas de peça: a baixa foi pela lista da OS, então a volta também é.
        $movimentos = $evento->dados['movimentos'] ?? null;
        if ($movimentos === null) {
            $local = $this->estoque->localDaOs($os);
            $movimentos = $local === null ? [] : $this->estoque->pecas($os)
                ->map(fn ($p) => ['produto' => (int) $p->item->product_id, 'local' => $local, 'qtd' => (float) $p->item->quantidade])->all();
        }
        foreach ($movimentos as $m) {
            $this->estoque->mexer((int) $os->business_id, (int) $m['produto'], (int) $m['local'], (float) $m['qtd']);
        }
    }

    /** Guarda de onde saiu cada peça da conclusão sem linhas, para a volta ser exata. */
    public function lembrarBaixa(ServiceOrder $os, ServiceOrderItemService $itens): void
    {
        $this->ficha->evento((int) $os->business_id, 'estoque_baixado',
            ['venda' => (int) $os->transaction_id, 'movimentos' => $itens->movimentos], (int) $os->id);
    }
}
