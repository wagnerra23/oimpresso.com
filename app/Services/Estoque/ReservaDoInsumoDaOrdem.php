<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Domain\Fsm\Models\StockReservation;
use App\Services\Loja\SaldoDoCanal;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Utils\ProductUtil;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A ordem de fabricação em rascunho guarda o insumo dela (US-ESTOQUE-030), na mesma `stock_reservations` da venda e da OS:
 * `transaction_id` é a ordem (`production_purchase`), sem `subject_type` e sem vencimento.
 *
 *  - `acertar` deixa a reserva igual ao que a ordem pede agora. Chamar depois de criar, editar, dividir, trocar insumo,
 *    finalizar ou reabrir: rascunho reserva, finalizada consome. Repetir não duplica.
 *  - `conferir` recusa finalizar com o que está guardado para outro. Chamar dentro da transação, antes de mexer no saldo.
 *  - `soltar` devolve tudo ao livre (ordem excluída).
 *
 * A reserva é da necessidade inteira, mesmo sem saldo: é assim que a falta chega ao comprador (`NecessidadeDeCompra` =
 * reservas + mínimo − saldo − a caminho). Quem reservou antes é atendido antes, e o que a ordem aumenta depois vai para o
 * fim da fila. A reserva nunca muda o saldo: a baixa é a de sempre, ao finalizar.
 *
 * Só na empresa que ligou `reservar_insumo_da_ordem`; soltar e consumir valem sempre. Tier 0 (ADR 0093): empresa explícita.
 */
final class ReservaDoInsumoDaOrdem
{
    public const REGRA = 'reservar_insumo_da_ordem';

    private const FOLGA = 0.00005;

    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly ProductUtil $produtos, private readonly SaldoDoCanal $canal) {}

    public function ligada(int $empresa): bool
    {
        return $this->regras->ligada($empresa, self::REGRA);
    }

    public function acertar(int $empresa, int $ordemId): void
    {
        DB::transaction(function () use ($empresa, $ordemId): void {
            $ordem = DB::table('transactions')->where('business_id', $empresa)->where('type', 'production_purchase')->where('id', $ordemId)->lockForUpdate()->first(['location_id', 'mfg_is_final']);
            if ($ordem === null || (int) $ordem->mfg_is_final === 1) {
                $this->encerrar($empresa, $ordemId, $ordem === null ? StockReservation::STATUS_RELEASED : StockReservation::STATUS_CONSUMED);

                return;
            }
            if (! $this->ligada($empresa)) {
                $this->encerrar($empresa, $ordemId, StockReservation::STATUS_RELEASED);

                return;
            }
            $precisa = $this->insumos($empresa)->where('t.id', $ordemId)->get()->keyBy(fn ($i) => $ordem->location_id.':'.$i->variation_id);
            $mudou = [];
            $reservado = [];
            foreach ($this->daOrdem($empresa, $ordemId)->orderBy('id')->lockForUpdate()->get() as $r) {
                $chave = $r->location_id.':'.$r->variation_id;
                $cabe = min((float) $r->qty_reserved, max(0.0, round((float) ($precisa[$chave]->precisa ?? 0) - ($reservado[$chave] ?? 0.0), 4)));
                $reservado[$chave] = round(($reservado[$chave] ?? 0.0) + $cabe, 4);
                if ((float) $r->qty_reserved - $cabe > self::FOLGA) {
                    DB::table('stock_reservations')->where('id', $r->id)->update(($cabe > self::FOLGA ? ['qty_reserved' => $cabe] : ['status' => StockReservation::STATUS_RELEASED]) + ['updated_at' => now()]);
                    $mudou[] = (int) $r->product_id;
                }
            }
            foreach ($precisa as $chave => $i) {
                $novo = round((float) $i->precisa - ($reservado[$chave] ?? 0.0), 4);
                if ($novo > self::FOLGA) {
                    DB::table('stock_reservations')->insert(['business_id' => $empresa, 'transaction_id' => $ordemId, 'product_id' => $i->product_id, 'variation_id' => $i->variation_id, 'location_id' => $ordem->location_id,
                        'qty_reserved' => $novo, 'status' => StockReservation::STATUS_ACTIVE, 'expires_at' => null, 'created_at' => now(), 'updated_at' => now()]);
                    $mudou[] = (int) $i->product_id;
                }
            }
            $this->canal->reservaMudou($empresa, $mudou);
        });
    }

    /** Ordem excluída: o que ela guardava volta a ficar livre. */
    public function soltar(int $empresa, int $ordemId): void
    {
        $this->encerrar($empresa, $ordemId, StockReservation::STATUS_RELEASED);
    }

    /** A empresa desligou a regra: nenhuma ordem segue guardando insumo. */
    public function soltarTodas(int $empresa): void
    {
        $ordens = $this->ativas($empresa)->whereIn('transaction_id', DB::table('transactions')->where('business_id', $empresa)->where('type', 'production_purchase')->select('id'));
        $produtos = (clone $ordens)->distinct()->pluck('product_id')->map(fn ($p) => (int) $p)->all();
        $ordens->update(['status' => StockReservation::STATUS_RELEASED, 'updated_at' => now()]);
        $this->canal->reservaMudou($empresa, $produtos);
    }

    /**
     * Antes de finalizar: o insumo que sai não pode ser o que está guardado para outro. Trava os saldos e só então lê as
     * reservas, para duas ordens não gastarem o mesmo livre. Sem reserva de outro, quem decide é a regra de sempre do saldo.
     *
     * @param  array<int, float>  $necessidades  variação => quantidade que vai sair, na unidade do estoque
     * @param  int|null  $ordemId  a ordem dona da reserva; nulo quando ela nasce já finalizada
     * @param  int|null  $pronto  a variação que entra, travada junto e na mesma ordem
     */
    public function conferir(int $empresa, int $local, array $necessidades, ?int $ordemId, ?int $pronto = null): void
    {
        if ($necessidades === [] || ! $this->ligada($empresa)) {
            return;
        }
        if ($ordemId !== null) {
            DB::table('transactions')->where('business_id', $empresa)->where('id', $ordemId)->lockForUpdate()->value('id'); // o documento antes do saldo
        }
        $variacoes = array_keys($necessidades);
        $this->produtos->travarSaldos([...$variacoes, ...($pronto === null ? [] : [$pronto])], [$local]);
        [$atendido, $sobra, $reservas] = $this->fila($empresa, $variacoes, [$local], true);
        foreach ($necessidades as $v => $precisa) {
            $minhas = $reservas->filter(fn ($r) => (int) $r->variation_id === $v && $ordemId !== null && $this->ehDaOrdem($r, $ordemId));
            if ($reservas->where('variation_id', $v)->count() === $minhas->count()) {
                continue;
            }
            $livre = round($minhas->sum(fn ($r) => $atendido[$r->id]) + ($sobra["{$local}:{$v}"] ?? 0.0), 4);
            if ($precisa > $livre + self::FOLGA) {
                $nome = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->where('v.id', $v)->value('p.name');
                throw new DomainException("{$nome}: esta ordem precisa de {$this->br($precisa)} e só há {$this->br($livre)} livre. Faltam {$this->br($precisa - $livre)}; o resto está guardado para outro pedido.");
            }
        }
    }

    /**
     * Cada insumo de cada ordem em rascunho: quanto precisa, quanto guardou e quanto falta, pela ordem da fila.
     *
     * @param  list<int>|null  $filiais
     * @return list<array{ordem: int, ref: string, location_id: int, variation_id: int, precisa: float, reservado: float, falta: float}>
     */
    public function situacao(int $empresa, ?array $filiais = null, ?int $ordemId = null): array
    {
        $insumos = $this->insumos($empresa)->when($filiais !== null, fn ($q) => $q->whereIn('t.location_id', $filiais))->when($ordemId !== null, fn ($q) => $q->where('t.id', $ordemId))
            ->orderByDesc('t.id')->limit(2000)->get();
        [$atendido, $sobra, $reservas] = $this->fila($empresa, $insumos->pluck('variation_id')->map(fn ($v) => (int) $v)->unique()->values()->all(), $insumos->pluck('location_id')->map(fn ($l) => (int) $l)->unique()->values()->all());
        $porDono = $reservas->filter(fn ($r) => $this->ehDeTransacao($r))->groupBy(fn ($r) => "{$r->transaction_id}:{$r->location_id}:{$r->variation_id}");

        return array_values($insumos->map(function ($i) use ($porDono, $atendido, $sobra): array {
            $minhas = $porDono->get("{$i->ordem}:{$i->location_id}:{$i->variation_id}", collect());
            $livre = $minhas->sum(fn ($r) => $atendido[$r->id]) + ($sobra["{$i->location_id}:{$i->variation_id}"] ?? 0.0);

            return ['ordem' => (int) $i->ordem, 'ref' => (string) $i->ref_no, 'location_id' => (int) $i->location_id, 'variation_id' => (int) $i->variation_id, 'precisa' => round((float) $i->precisa, 4),
                'reservado' => round((float) $minhas->sum('qty_reserved'), 4), 'falta' => max(0.0, round((float) $i->precisa - $livre, 4))];
        })->all());
    }

    /**
     * O que sobra na filial depois de atender todas as reservas. Com `$travar`, segura os saldos e lê o que foi gravado por
     * último: chamar dentro da transação, com o documento já travado.
     *
     * @param  list<int>  $variacoes
     * @return array<int, float> variação => livre
     */
    public function livre(int $empresa, int $local, array $variacoes, bool $travar = false): array
    {
        if ($travar) {
            $this->produtos->travarSaldos($variacoes, [$local]);
        }
        [, $sobra] = $this->fila($empresa, $variacoes, [$local], $travar);

        return array_combine($variacoes, array_map(fn (int $v) => (float) ($sobra["{$local}:{$v}"] ?? 0.0), $variacoes));
    }

    /** O que dizer a quem acabou de salvar a ordem; vazio quando não falta nada ou a empresa não ligou. */
    public function aviso(int $empresa, int $ordemId): string
    {
        $faltas = $this->ligada($empresa) ? array_filter($this->situacao($empresa, null, $ordemId), fn ($x) => $x['falta'] > 0) : [];
        if ($faltas === []) {
            return '';
        }
        $nomes = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->whereIn('v.id', array_column($faltas, 'variation_id'))->pluck('p.name', 'v.id');

        return ' Falta insumo: '.implode(', ', array_map(fn ($x) => $this->br($x['falta']).' de '.$nomes[$x['variation_id']], array_slice($faltas, 0, 5))).'. A falta já aparece para o comprador.';
    }

    /**
     * Reparte o saldo pelas reservas ativas, de todos os donos, por ordem de chegada.
     *
     * @param  list<int>  $variacoes  @param  list<int>  $locais
     * @return array{0: array<int, float>, 1: array<string, float>, 2: \Illuminate\Support\Collection<int, \stdClass>} atendido por reserva, o que sobra livre por "filial:variação" e as reservas
     */
    private function fila(int $empresa, array $variacoes, array $locais, bool $travar = false): array
    {
        $sobra = [];
        $ids = DB::table('variation_location_details as d')->join('variations as v', 'v.id', '=', 'd.variation_id')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)
            ->whereIn('d.variation_id', $variacoes)->whereIn('d.location_id', $locais)->pluck('d.id');
        // A leitura com trava vê o que foi gravado por último, e não a fotografia do início da transação.
        foreach (DB::table('variation_location_details')->whereIn('id', $ids)->when($travar, fn ($q) => $q->sharedLock())->get(['location_id', 'variation_id', 'qty_available']) as $s) {
            $sobra["{$s->location_id}:{$s->variation_id}"] = max(0.0, (float) $s->qty_available + ($sobra["{$s->location_id}:{$s->variation_id}"] ?? 0.0));
        }
        $reservas = $this->ativas($empresa)->whereIn('variation_id', $variacoes)->whereIn('location_id', $locais)->orderBy('id')->when($travar, fn ($q) => $q->sharedLock())->get();
        $atendido = [];
        foreach ($reservas as $r) {
            $chave = "{$r->location_id}:{$r->variation_id}";
            $atendido[$r->id] = min((float) $r->qty_reserved, $sobra[$chave] ?? 0.0);
            $sobra[$chave] = round(($sobra[$chave] ?? 0.0) - $atendido[$r->id], 4);
        }

        return [$atendido, $sobra, $reservas];
    }

    /** O que cada ordem em rascunho consome, só do que controla estoque. */
    private function insumos(int $empresa): Builder
    {
        return DB::table('transactions as t')->join('transactions as c', 'c.mfg_parent_production_purchase_id', '=', 't.id')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 'c.id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('t.business_id', $empresa)->where('c.business_id', $empresa)->where('p.business_id', $empresa)->where('t.type', 'production_purchase')->where('c.type', 'production_sell')
            ->where('t.status', 'pending')->where('t.mfg_is_final', 0)->where('p.enable_stock', 1)
            ->groupBy('t.id', 't.ref_no', 't.location_id', 'l.product_id', 'l.variation_id')->selectRaw('t.id as ordem, t.ref_no, t.location_id, l.product_id, l.variation_id, SUM(l.quantity) as precisa');
    }

    private function encerrar(int $empresa, int $ordemId, string $situacao): void
    {
        $produtos = $this->daOrdem($empresa, $ordemId)->distinct()->pluck('product_id')->map(fn ($p) => (int) $p)->all();
        if ($produtos !== []) {
            $this->daOrdem($empresa, $ordemId)->update(['status' => $situacao, 'updated_at' => now()]);
            $this->canal->reservaMudou($empresa, $produtos);
        }
    }

    private function ativas(int $empresa): Builder
    {
        return DB::table('stock_reservations')->where('business_id', $empresa)->where('status', StockReservation::STATUS_ACTIVE);
    }

    private function daOrdem(int $empresa, int $ordemId): Builder
    {
        return $this->ativas($empresa)->where('transaction_id', $ordemId)->when(StockReservation::temTipoDoSujeito(), fn ($q) => $q->whereNull('subject_type'));
    }

    private function ehDaOrdem(\stdClass $reserva, int $ordemId): bool
    {
        return (int) $reserva->transaction_id === $ordemId && $this->ehDeTransacao($reserva);
    }

    /** OS de reparo guarda a classe dela em `subject_type`: o mesmo número não é a mesma coisa. */
    private function ehDeTransacao(\stdClass $reserva): bool
    {
        return ($reserva->subject_type ?? null) === null;
    }

    private function br(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, ',', '.'), '0'), ',');
    }
}
