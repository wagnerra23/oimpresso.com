<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Domain\Fsm\Models\StockReservation;
use App\Services\Loja\SaldoDoCanal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * A lona (ou outro material) fica guardada para a OS que o cliente aprovou (US-COMVIS-085), na mesma `stock_reservations`
 * da venda, da produção e do reparo: `transaction_id` é a OS, `subject_type` é a classe dela, sem vencimento.
 *
 *  acertar   deixa a reserva igual ao que a OS ainda vai tirar (`BaixaDeMaterial::aSair`). Repetir não muda nada. O que já
 *            saiu deixa de estar guardado; OS entregue consome, cancelada ou excluída solta, uma vez só
 *  segura    recusa começar com o material que está guardado para outra
 *  passarAVez  solta e guarda de novo no fim da fila, quando esta OS vai demorar
 *
 * A reserva é do que a OS precisa, mesmo sem saldo: é assim que a falta chega ao comprador (`NecessidadeDeCompra` =
 * reservas + mínimo − saldo − a caminho). Quem reservou antes é atendido antes, e o que a OS aumenta vai para o fim da
 * fila. A reserva nunca muda o saldo; quem baixa é a `BaixaDeMaterial`. O apontamento que já aconteceu não é recusado:
 * o material foi gasto.
 *
 * Vale com "reserva_material" e "baixa_estoque" ligadas: sem baixa, ninguém consumiria a reserva. OS aberta antes de ligar
 * entra ao ir para a produção ou pelo botão. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class ReservaDeMaterialDaOs
{
    public const FUNCAO = 'reserva_material';

    private const FOLGA = 0.00005;

    private const ENCERRADAS = ['concluida', 'cancelada'];

    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly BaixaDeMaterial $baixa, private readonly SaldoDoCanal $canal) {}

    public function ligada(int $businessId): bool
    {
        return $this->recursos->ligado($businessId, self::FUNCAO) && $this->recursos->ligado($businessId, 'baixa_estoque');
    }

    /** O que esta OS guarda agora; null = o banco ainda não separa a reserva da OS da reserva da venda de mesmo número. */
    public static function ativas(int $businessId, ?int $osId = null): ?Builder
    {
        return ! StockReservation::temTipoDoSujeito() ? null : DB::table('stock_reservations')->where('business_id', $businessId)
            ->where('subject_type', (new Os)->getMorphClass())->where('status', StockReservation::STATUS_ACTIVE)
            ->when($osId !== null, fn ($q) => $q->where('transaction_id', $osId));
    }

    /** @param bool $gastou o que diminuiu foi porque o material saiu, e não porque a OS deixou de precisar */
    public function acertar(int $businessId, int $osId, bool $gastou = false): void
    {
        if (self::ativas($businessId) === null) {
            return;
        }
        DB::transaction(function () use ($businessId, $osId, $gastou): void {
            $os = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->lockForUpdate()->first(['status_etapa', 'deleted_at']);
            $aberta = $os !== null && $os->deleted_at === null && ! in_array($os->status_etapa, self::ENCERRADAS, true);
            $precisa = $aberta && $this->ligada($businessId) ? $this->baixa->aSair($businessId, $osId) : [];
            $fim = $gastou ? StockReservation::STATUS_CONSUMED : StockReservation::STATUS_RELEASED;
            $guardado = [];
            $mudou = [];
            foreach (self::ativas($businessId, $osId)?->orderBy('id')->lockForUpdate()->get() ?? [] as $r) {
                $chave = "{$r->location_id}:{$r->variation_id}";
                $tinha = (float) $r->qty_reserved;
                $fica = min($tinha, max(0.0, round(($precisa[$chave]['m2'] ?? 0.0) - ($guardado[$chave] ?? 0.0), 4)));
                $guardado[$chave] = round(($guardado[$chave] ?? 0.0) + $fica, 4);
                if ($tinha - $fica > self::FOLGA) {
                    DB::table('stock_reservations')->where('business_id', $businessId)->where('id', $r->id)
                        ->update(($fica > self::FOLGA ? ['qty_reserved' => $fica] : ['status' => $fim]) + ['updated_at' => now()]);
                    $mudou[] = (int) $r->product_id;
                }
            }
            foreach ($precisa as $chave => $p) {
                $novo = round($p['m2'] - ($guardado[$chave] ?? 0.0), 4);
                if ($novo > self::FOLGA) {
                    DB::table('stock_reservations')->insert(['business_id' => $businessId, 'transaction_id' => $osId, 'subject_type' => (new Os)->getMorphClass(), 'product_id' => $p['product_id'],
                        'variation_id' => $p['variation_id'], 'location_id' => $p['location_id'], 'qty_reserved' => $novo, 'status' => StockReservation::STATUS_ACTIVE, 'expires_at' => null, 'created_at' => now(), 'updated_at' => now()]);
                    $mudou[] = $p['product_id'];
                }
            }
            $this->canal->reservaMudou($businessId, $mudou);
        });
    }

    /** A pessoa pediu: guarda o material da OS que nasceu antes de a função ser ligada. */
    public function reservar(int $businessId, int $osId): void
    {
        $this->aberta($businessId, $osId);
        $this->acertar($businessId, $osId);
    }

    /** Esta OS vai demorar: o material dela passa a servir primeiro a quem reservou depois. */
    public function passarAVez(int $businessId, int $osId, ?int $userId): void
    {
        DB::transaction(function () use ($businessId, $osId, $userId): void {
            $this->aberta($businessId, $osId);
            $minhas = self::ativas($businessId, $osId)?->pluck('id') ?? collect();
            if ($minhas->isEmpty()) {
                throw new \DomainException('Esta OS não tem material guardado.');
            }
            DB::table('stock_reservations')->where('business_id', $businessId)->whereIn('id', $minhas)->update(['status' => StockReservation::STATUS_RELEASED, 'updated_at' => now()]);
            $this->acertar($businessId, $osId);
            MudancaDaOs::create(['business_id' => $businessId, 'os_id' => $osId, 'tipo' => 'reserva_passou', 'responsavel' => 'grafica', 'motivo' => 'O material guardado foi para o fim da fila', 'valor_cobrar' => 0, 'user_id' => $userId]);
        });
    }

    /** A empresa desligou a função, ou a baixa do estoque: nenhuma OS segue guardando material. */
    public function soltarTodas(int $businessId): void
    {
        $produtos = self::ativas($businessId)?->distinct()->pluck('product_id')->map(fn ($p) => (int) $p)->all() ?? [];
        if ($produtos !== []) {
            self::ativas($businessId)?->update(['status' => StockReservation::STATUS_RELEASED, 'updated_at' => now()]);
            $this->canal->reservaMudou($businessId, $produtos);
        }
    }

    /**
     * Por que a OS (ou só a peça `$itemId`) não pode começar: o material que há está guardado para outra. Falta de saldo sem
     * ninguém na frente não segura: a gráfica pode ter o rolo na mão antes de lançar a compra.
     */
    public function segura(int $businessId, int $osId, ?int $itemId = null): ?string
    {
        $produto = $itemId === null ? null : (int) DB::table('comvis_os_itens as i')->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'i.material_id')->on('m.business_id', '=', 'i.business_id'))
            ->where('i.business_id', $businessId)->where('i.os_id', $osId)->where('i.orcamento_item_id', $itemId)->value('m.product_id');
        foreach ($this->situacao($businessId, $osId) as $s) {
            if ($s['de_outra'] && $s['falta'] > 0 && ($produto === null || $produto === $s['product_id'])) {
                return "{$s['material']}: esta OS precisa de {$this->br($s['precisa'])} m² e só há {$this->br($s['precisa'] - $s['falta'])} livres. Faltam {$this->br($s['falta'])} m²; o resto está guardado para outro pedido.";
            }
        }

        return null;
    }

    /**
     * Cada material da OS: quanto ainda vai usar, quanto tem garantido pela ordem da fila e quanto falta. Só lê.
     *
     * @return list<array{material: string, product_id: int, precisa: float, guardado: float, falta: float, de_outra: bool, reservou: bool}>
     */
    public function situacao(int $businessId, int $osId): array
    {
        if (self::ativas($businessId) === null || ! $this->ligada($businessId)) {
            return [];
        }
        $precisa = $this->baixa->aSair($businessId, $osId);
        $variacoes = array_values(array_unique(array_column($precisa, 'variation_id')));
        $saldo = DB::table('variation_location_details as d')->join('products as p', 'p.id', '=', 'd.product_id')->where('p.business_id', $businessId)->whereIn('d.variation_id', $variacoes)
            ->groupBy('d.location_id', 'd.variation_id')->get(['d.location_id', 'd.variation_id', DB::raw('SUM(d.qty_available) as q')])
            ->mapWithKeys(fn ($s) => ["{$s->location_id}:{$s->variation_id}" => max(0.0, (float) $s->q)])->all();
        $reservas = DB::table('stock_reservations')->where('business_id', $businessId)->where('status', StockReservation::STATUS_ACTIVE)->whereIn('variation_id', $variacoes)->orderBy('id')->get();

        return array_values(array_map(function (array $p, string $chave) use ($saldo, $reservas, $osId): array {
            $resta = $saldo[$chave] ?? 0.0;
            $meu = $deOutra = 0.0;
            $reservou = false;
            foreach ($reservas as $r) { // quem reservou antes é atendido antes
                if ("{$r->location_id}:{$r->variation_id}" !== $chave) {
                    continue;
                }
                $atendido = min((float) $r->qty_reserved, $resta);
                $resta = round($resta - $atendido, 4);
                if ((int) $r->transaction_id === $osId && $r->subject_type === (new Os)->getMorphClass()) {
                    $meu += $atendido;
                    $reservou = true;
                } else {
                    $deOutra += $atendido;
                }
            }
            $falta = max(0.0, round($p['m2'] - $meu - $resta, 3));

            return ['material' => $p['material'], 'product_id' => $p['product_id'], 'precisa' => $p['m2'], 'guardado' => round($meu, 3), 'falta' => $falta, 'de_outra' => $deOutra > self::FOLGA, 'reservou' => $reservou];
        }, $precisa, array_keys($precisa)));
    }

    private function aberta(int $businessId, int $osId): void
    {
        $etapa = DB::table('comvis_os')->where('business_id', $businessId)->where('id', $osId)->whereNull('deleted_at')->lockForUpdate()->value('status_etapa')
            ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        if (in_array($etapa, self::ENCERRADAS, true)) {
            throw new \DomainException('A OS está encerrada.');
        }
        if (! $this->ligada($businessId)) {
            throw new \DomainException('Ligue também "Tirar o material do estoque" para guardar o material da OS.');
        }
    }

    private function br(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, ',', '.'), '0'), ',');
    }
}
