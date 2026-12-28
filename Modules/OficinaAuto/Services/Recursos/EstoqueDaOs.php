<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Variation;
use App\VariationLocationDetails;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Services\UmaPorVez;

/**
 * Peça da OS no estoque: separar na aprovação (sai do saldo, então o balcão não vende a peça prometida),
 * soltar, baixar e devolver. Cada movimento é guardado, para voltar exatamente de onde saiu.
 * `save()` no saldo deixa rastro no registro de atividades (INV-1).
 */
final class EstoqueDaOs
{
    /** Etapas em que o cliente já disse sim: entrar numa delas separa as peças, e a peça que chega depois também. */
    public const ETAPAS_APROVADAS = ['aguardando_pecas', 'em_execucao'];

    public function __construct(private readonly FichaDaOs $ficha) {}

    /** Separa o que houver de cada peça. @return list<array{item:int,descricao:string,faltou:float}> o que falta comprar */
    public function separar(ServiceOrder $os): array
    {
        return DB::transaction(function () use ($os): array {
            UmaPorVez::aberta((int) $os->business_id, (int) $os->id);
            foreach ($this->pecas($os) as $p) {
                $this->separarItem($p->item, $this->localDaOs($os));
            }

            return $this->faltas($os);
        });
    }

    /**
     * A peça encomendada chegou: separa este item, só com o que há de saldo livre. OS ainda sem o sim do cliente não
     * separa aqui, porque a aprovação separa. Item já cobrado numa etapa já saiu do estoque.
     */
    public function separarChegada(ServiceOrderItem $item): void
    {
        DB::transaction(function () use ($item): void {
            $os = UmaPorVez::aberta((int) $item->business_id, (int) $item->service_order_id);
            $etapa = app(EtapaDaOs::class)->chave($os);
            if (in_array($etapa, GanchosDaOs::CANCELADO, true) || (! in_array($etapa, self::ETAPAS_APROVADAS, true) && $os->approval_state !== 'approved')) {
                return;
            }
            $par = $this->pecas($os)->first(fn ($p) => (int) $p->item->id === (int) $item->id && $p->ficha->cobrado_em === null);
            if ($par !== null) {
                $this->separarItem($par->item, $this->localDaOs($os));
            }
        });
    }

    /** Quem chama já travou a OS: a ficha diz quanto este item separou, e só vale lida depois da trava. */
    public function separarItem(ServiceOrderItem $item, ?int $preferido): void
    {
        $ficha = $this->ficha->item($item);
        $falta = round((float) $item->quantidade - (float) $ficha->reservado_qtd, 4);
        if ($falta <= 0) {
            return;
        }
        // Uma separação é de um local só: assim a volta é para o mesmo lugar.
        $local = $ficha->reservado_local !== null ? (int) $ficha->reservado_local : null;
        $saldo = $this->saldos((int) $item->business_id, (int) $item->product_id, $local ?? $preferido)
            ->first(fn ($s) => (float) $s->qty_available > 0 && ($local === null || (int) $s->location_id === $local));
        if ($saldo === null) {
            return;
        }
        $tira = min($falta, (float) $saldo->qty_available);
        $saldo->qty_available = (float) $saldo->qty_available - $tira;
        $saldo->save();
        $this->ficha->salvarItem($item, ['reservado_qtd' => (float) $ficha->reservado_qtd + $tira, 'reservado_local' => (int) $saldo->location_id]);
    }

    /** Devolve ao saldo a peça separada deste item. */
    public function soltarItem(ServiceOrderItem $item): float
    {
        return DB::transaction(function () use ($item): float {
            UmaPorVez::travar((int) $item->business_id, (int) $item->service_order_id);
            $ficha = $this->ficha->item($item);
            $qtd = (float) $ficha->reservado_qtd;
            if ($qtd <= 0) {
                return 0.0;
            }
            $this->mexer((int) $item->business_id, (int) $item->product_id, (int) $ficha->reservado_local, $qtd);
            $this->ficha->salvarItem($item, ['reservado_qtd' => 0, 'reservado_local' => null]);

            return $qtd;
        });
    }

    public function soltar(ServiceOrder $os): void
    {
        foreach ($this->pecas($os) as $p) {
            $this->soltarItem($p->item);
        }
    }

    /**
     * O que falta de cada peça: quantidade da OS, menos o separado, menos o saldo livre.
     *
     * @return list<array{item:int,descricao:string,faltou:float}>
     */
    public function faltas(ServiceOrder $os): array
    {
        $livre = [];
        $faltas = [];
        foreach ($this->pecas($os) as $p) {
            $produto = (int) $p->item->product_id;
            $livre[$produto] ??= max(0.0, (float) $this->saldos((int) $os->business_id, $produto, null, false)->sum('qty_available'));
            $precisa = max(0.0, (float) $p->item->quantidade - (float) $p->ficha->reservado_qtd);
            $falta = round(max(0.0, $precisa - $livre[$produto]), 4);
            $livre[$produto] = max(0.0, $livre[$produto] - $precisa);
            if ($falta > 0) {
                $faltas[] = ['item' => (int) $p->item->id, 'descricao' => (string) $p->item->descricao, 'faltou' => $falta];
            }
        }

        return $faltas;
    }

    /** Peças com controle de estoque, com a ficha. Peça trazida pelo cliente não é do estoque. */
    public function pecas(ServiceOrder $os): Collection
    {
        $itens = $this->ficha->itens($os)->filter(fn ($p) => $p->item->tipo === ServiceOrderItem::TIPO_PECA
            && $p->item->product_id !== null && $p->ficha->origem !== 'cliente');
        $comEstoque = DB::table('products')->where('business_id', $os->business_id)->where('enable_stock', 1)
            ->whereIn('id', $itens->pluck('item.product_id')->all())->pluck('id')->flip();

        return $itens->filter(fn ($p) => isset($comEstoque[$p->item->product_id]))->values();
    }

    /** Local da OS: o informado na ficha; sem ele, o que tem mais das peças dela; sem peça, o primeiro ativo. */
    public function localDaOs(ServiceOrder $os): ?int
    {
        $ficha = $this->ficha->os($os);
        if ($ficha->location_id !== null) {
            return (int) $ficha->location_id;
        }
        $itens = $this->ficha->itens($os);
        // Peça já separada diz de onde a OS está sendo atendida, mesmo que o saldo de lá tenha zerado.
        $separado = $itens->pluck('ficha.reservado_local')->filter()->first();
        if ($separado !== null) {
            return (int) $separado;
        }
        $produtos = $itens->pluck('item.product_id')->filter()->all();
        $id = $produtos === [] ? null : DB::table('variation_location_details as d')
            ->join('business_locations as l', 'l.id', '=', 'd.location_id')
            ->where('l.business_id', $os->business_id)->whereNull('l.deleted_at')->whereIn('d.product_id', $produtos)
            ->groupBy('d.location_id')->havingRaw('SUM(d.qty_available) > 0')->orderByRaw('SUM(d.qty_available) DESC')->value('d.location_id');
        $id ??= DB::table('business_locations')->where('business_id', $os->business_id)->whereNull('deleted_at')
            ->orderByDesc('is_active')->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Soma (ou tira, se negativa) no saldo do local, criando a linha quando o produto nunca passou por ali. */
    public function mexer(int $businessId, int $productId, int $locationId, float $qtd): void
    {
        $variacao = Variation::query()->where('product_id', $productId)
            ->whereIn('product_id', fn ($q) => $q->select('id')->from('products')->where('business_id', $businessId))->orderBy('id')->first();
        if ($variacao === null || $qtd == 0.0) {
            return;
        }
        $saldo = VariationLocationDetails::query()->where('product_id', $productId)->where('location_id', $locationId)->lockForUpdate()->first()
            ?? VariationLocationDetails::create(['product_id' => $productId, 'location_id' => $locationId, 'variation_id' => $variacao->id,
                'product_variation_id' => $variacao->product_variation_id, 'qty_available' => 0]);
        $saldo->qty_available = (float) $saldo->qty_available + $qtd;
        $saldo->save();
    }

    /** Saldos do produto nos locais da empresa: o preferido primeiro, depois o de maior saldo. */
    public function saldos(int $businessId, int $productId, ?int $preferido, bool $travar = true): Collection
    {
        return VariationLocationDetails::query()->where('product_id', $productId)
            ->whereIn('location_id', fn ($q) => $q->select('id')->from('business_locations')->where('business_id', $businessId))
            ->orderByRaw('location_id = ? DESC', [$preferido ?? 0])->orderByDesc('qty_available')->orderBy('id')
            ->when($travar, fn ($q) => $q->lockForUpdate())->get();
    }
}
