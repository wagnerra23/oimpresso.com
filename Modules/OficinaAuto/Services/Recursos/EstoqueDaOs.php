<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Variation;
use App\VariationLocationDetails;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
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

    public const CANCELADA = 'Esta OS foi cancelada: as peças dela já voltaram ao estoque.';

    public function __construct(private readonly FichaDaOs $ficha) {}

    /** Separa o que houver de cada peça ainda não cobrada (a cobrada numa etapa já saiu do estoque). @return list<array{item:int,descricao:string,faltou:float}> o que falta comprar */
    public function separar(ServiceOrder $os): array
    {
        return DB::transaction(function () use ($os): array {
            // Sem a função `controle`, cancelar muda só a etapa: a situação continua a de OS aberta.
            if (in_array(app(EtapaDaOs::class)->chave(UmaPorVez::aberta((int) $os->business_id, (int) $os->id)), GanchosDaOs::CANCELADO, true)) {
                throw new RegraDaOficina(self::CANCELADA);
            }
            foreach ($this->porCobrar($os) as $p) {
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
            $par = $this->porCobrar($os)->first(fn ($p) => (int) $p->item->id === (int) $item->id);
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
        // Primeiro o local de onde já saiu parte (ou o da OS), depois os outros. Guarda quanto saiu de cada um, para a
        // volta ser para o mesmo lugar.
        $de = array_column(FichaDaOs::separado($ficha), 'qtd', 'local');
        $primeiro = array_key_first($de);
        $antes = $falta;
        foreach ($this->saldos((int) $item->business_id, (int) $item->product_id, $primeiro ?? $preferido) as $saldo) {
            $tira = min($falta, max(0.0, (float) $saldo->qty_available));
            if ($tira <= 0) {
                continue;
            }
            $saldo->qty_available = (float) $saldo->qty_available - $tira;
            $saldo->save();
            $local = (int) $saldo->location_id;
            $primeiro ??= $local;
            $de[$local] = round(($de[$local] ?? 0) + $tira, 4);
            $falta = round($falta - $tira, 4);
        }
        if ($primeiro === null || $falta === $antes) {
            return;
        }
        $outros = array_diff_key($de, [$primeiro => true]);
        $this->ficha->salvarItem($item, ['reservado_qtd' => round(array_sum($de), 4), 'reservado_local' => $primeiro,
            'reservado_outros' => $outros === [] ? null : json_encode($outros)]);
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
            foreach (FichaDaOs::separado($ficha) as $de) {
                $this->mexer((int) $item->business_id, (int) $item->product_id, $de['local'], $de['qtd']);
            }
            $this->ficha->salvarItem($item, FichaDaOs::NADA_SEPARADO);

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
        foreach ($this->porCobrar($os) as $p) {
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

    /** Peças que ainda saem do estoque por esta OS: a cobrada numa etapa já saiu. @return Collection<int,\stdClass> */
    public function porCobrar(ServiceOrder $os): Collection
    {
        return $this->pecas($os)->filter(fn ($p) => $p->ficha->cobrado_em === null)->values();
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
        $fora = app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais((int) $os->business_id); // US-ESTOQUE-020
        $id = $produtos === [] ? null : DB::table('variation_location_details as d')
            ->join('business_locations as l', 'l.id', '=', 'd.location_id')
            ->where('l.business_id', $os->business_id)->whereNull('l.deleted_at')->whereNotIn('l.id', $fora)->whereIn('d.product_id', $produtos)
            ->groupBy('d.location_id')->havingRaw('SUM(d.qty_available) > 0')->orderByRaw('SUM(d.qty_available) DESC')->value('d.location_id');
        $id ??= DB::table('business_locations')->where('business_id', $os->business_id)->whereNull('deleted_at')->whereNotIn('id', $fora)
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

    /** Saldos do produto nos locais da empresa que vendem: o preferido primeiro, depois o de maior saldo. */
    public function saldos(int $businessId, int $productId, ?int $preferido, bool $travar = true): Collection
    {
        return VariationLocationDetails::query()->where('product_id', $productId)
            ->whereIn('location_id', fn ($q) => $q->select('id')->from('business_locations')->where('business_id', $businessId))
            ->whereNotIn('location_id', app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($businessId)) // US-ESTOQUE-020
            ->orderByRaw('location_id = ? DESC', [$preferido ?? 0])->orderByDesc('qty_available')->orderBy('id')
            ->when($travar, fn ($q) => $q->lockForUpdate())->get();
    }
}
