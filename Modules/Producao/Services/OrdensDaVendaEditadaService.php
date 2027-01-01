<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use App\Contracts\Producao\OrdensDaVendaEditada;
use App\Exceptions\ProducaoJaComecou;
use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Facades\DB;
use Modules\Producao\Entities\Ordem;
use Modules\Producao\Entities\Programacao;

/**
 * As OS acompanham a venda editada na V3 (UC-V467). O contrato diz as regras; aqui elas rodam.
 *
 * "Começou" = a OS saiu das situações de espera, ou alguma etapa dela já foi iniciada ou concluída (a arte aprovada
 * pelo cliente conta: ele aprovou aquela medida), ou já saiu material. Trava as OS antes de decidir: o operador que
 * aperta Iniciar ao mesmo tempo espera, ou ganha e a edição é recusada.
 */
final class OrdensDaVendaEditadaService implements OrdensDaVendaEditada
{
    /** Situações em que ninguém começou a fazer a peça. */
    private const ESPERA = ['aguardando_liberacao', 'aguardando_material', 'na_fila'];

    /** O que define a peça. O resto do item é instrução, e instrução se corrige com a OS andando. */
    private const PECA = ['product_id', 'variation_id', 'quantidade', 'pecas', 'altura', 'largura', 'area'];

    public function __construct(
        private readonly MedidasDoItemDaVenda $medidas,
        private readonly SituacaoDaOrdem $situacao,
        private readonly ReservaDeInsumoDaOs $reserva,
        private readonly CriarOsDaVenda $criar,
    ) {}

    public function retrato(int $businessId, int $transactionId): array
    {
        return $this->ordens($businessId, $transactionId)->exists() ? $this->itens($businessId, $transactionId) : [];
    }

    public function acompanhar(int $businessId, int $transactionId, array $antes, ?int $userId): void
    {
        if ($antes === []) {
            return;
        }
        $agora = $this->itens($businessId, $transactionId);
        $ordens = $this->ordens($businessId, $transactionId)->with('currentStage')->orderBy('id')->lockForUpdate()->get();
        foreach ($ordens as $ordem) {
            $linha = (int) $ordem->transaction_sell_line_id;
            if (! isset($antes[$linha]) || $ordem->currentStage === null || $ordem->currentStage->is_terminal && $ordem->currentStage->is_cancelled) {
                continue;
            }
            $mudouPeca = ! isset($agora[$linha]) || self::peca($antes[$linha]) !== self::peca($agora[$linha]);
            if ($mudouPeca && $this->comecou($businessId, $ordem)) {
                $o = isset($agora[$linha]) ? 'mudar' : 'tirar';
                throw new ProducaoJaComecou("Não dá para {$o} \"{$this->nome($businessId, (int) $ordem->product_id)}\": a OS {$ordem->id} já começou. "
                    .'Cancele a OS na Produção antes, ou venda a diferença em outra venda.');
            }
            if (! isset($agora[$linha])) {
                $this->situacao->cancelarItemRetirado($businessId, $transactionId, (int) $ordem->id);

                continue;
            }
            if ($ordem->currentStage->is_terminal || $antes[$linha] === $agora[$linha]) {
                continue;
            }
            $ordem->forceFill($agora[$linha])->save();
            if ($mudouPeca) {
                $this->reserva->refazer($businessId, $ordem);
            }
        }
        if (array_diff_key($agora, $antes) !== []) {
            $this->criar->criar($businessId, $transactionId, $userId);
        }
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Ordem> */
    private function ordens(int $businessId, int $transactionId): \Illuminate\Database\Eloquent\Builder
    {
        // SUPERADMIN: a empresa vem da venda que está sendo gravada, conferida pelo update.
        return Ordem::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $businessId)->where('transaction_id', $transactionId)
            ->whereNotNull('transaction_sell_line_id');
    }

    /** @return array<int, array<string, mixed>> */
    private function itens(int $businessId, int $transactionId): array
    {
        $linhas = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $businessId)->where('l.transaction_id', $transactionId)->whereNull('l.parent_sell_line_id')
            ->orderBy('l.id')->get(['l.id', 'l.product_id', 'l.variation_id', 'l.quantity']);
        $medidas = $this->medidas->daVenda($businessId, $linhas->map(fn (object $l) => (int) $l->id)->all());
        $itens = [];
        foreach ($linhas as $l) {
            $itens[(int) $l->id] = ['product_id' => (int) $l->product_id, 'variation_id' => (int) $l->variation_id, 'quantidade' => (string) $l->quantity]
                + ($medidas[(int) $l->id] ?? []);
        }

        return $itens;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, string> a peça em texto de 4 casas, para comparar sem erro de float
     */
    private static function peca(array $item): array
    {
        $peca = [];
        foreach (self::PECA as $campo) {
            $peca[$campo] = isset($item[$campo]) ? number_format((float) $item[$campo], 4, '.', '') : '';
        }

        return $peca;
    }

    private function comecou(int $businessId, Ordem $ordem): bool
    {
        return ! in_array($ordem->currentStage?->key, self::ESPERA, true)
            || Programacao::query()->where('business_id', $businessId)->where('os_tipo', Ordem::OS_TIPO)->where('os_id', $ordem->id)
                ->whereIn('status', ['iniciada', 'concluida'])->exists()
            || DB::table('pcp_consumos')->where('business_id', $businessId)->where('ordem_id', $ordem->id)->exists();
    }

    private function nome(int $businessId, int $productId): string
    {
        return (string) DB::table('products')->where('business_id', $businessId)->where('id', $productId)->value('name');
    }
}
