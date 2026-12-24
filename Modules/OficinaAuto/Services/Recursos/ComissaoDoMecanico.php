<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Transaction;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Services\OsDeGarantiaDaDevolucao;

/**
 * Comissão do mecânico sobre a mão de obra, calculada na conclusão. Percentual do usuário; sem ele, o da
 * empresa. Vários mecânicos no mesmo serviço dividem pelo tempo de cada um. É controle: não lança pagamento.
 */
final class ComissaoDoMecanico
{
    public function __construct(private readonly RecursosDaOficina $recursos, private readonly FichaDaOs $ficha) {}

    public function aoConcluir(ServiceOrder $os, Transaction $venda): void
    {
        $biz = (int) $os->business_id;
        foreach ($this->ficha->itens($os) as $p) {
            $base = (float) $p->item->valor_total;
            if ($p->item->tipo !== ServiceOrderItem::TIPO_MAO_OBRA || $base <= 0 || $p->item->notes === OrcamentoDaOs::CONSUMO) {
                continue;
            }
            foreach ($this->partes($biz, (int) $p->item->id, $p->ficha->mecanico_id ?? $os->assigned_user_id, $base) as $userId => $parte) {
                $pct = (float) DB::table('users')->where('business_id', $biz)->where('id', $userId)->value('cmmsn_percent') ?: (float) $this->recursos->ajuste($biz, 'comissao_pct');
                if ($pct > 0) {
                    DB::table('oficina_comissoes')->insertOrIgnore(['business_id' => $biz, 'service_order_id' => $os->id, 'item_id' => $p->item->id, 'user_id' => $userId,
                        'transaction_id' => $venda->id, 'base' => $parte, 'percentual' => $pct, 'valor' => round($parte * $pct / 100, 2), 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
        if ($os->retrabalho_tipo === OsDeGarantiaDaDevolucao::RETRABALHO_GARANTIA && $os->garantia_de_id !== null) {
            $this->estornarPeloRetorno($os);
        }
    }

    public function estornar(int $businessId, array $itens, string $motivo): int
    {
        return DB::table('oficina_comissoes')->where('business_id', $businessId)->whereIn('item_id', $itens)->whereNull('estornada_em')
            ->update(['estornada_em' => now(), 'estorno_motivo' => mb_substr($motivo, 0, 120), 'updated_at' => now()]);
    }

    /** @return list<array{user_id:int,nome:string,base:float,valor:float,estornado:float}> */
    public function resumo(int $businessId, string $de, string $ate): array
    {
        return DB::table('oficina_comissoes as c')->join('users as u', 'u.id', '=', 'c.user_id')->where('c.business_id', $businessId)
            ->whereBetween('c.created_at', [$de.' 00:00:00', $ate.' 23:59:59'])->groupBy('c.user_id', 'u.first_name', 'u.last_name')
            ->selectRaw('c.user_id, u.first_name, u.last_name, SUM(IF(c.estornada_em IS NULL, c.base, 0)) AS base, SUM(IF(c.estornada_em IS NULL, c.valor, 0)) AS valor, SUM(IF(c.estornada_em IS NULL, 0, c.valor)) AS estornado')
            ->orderByDesc('valor')->get()->map(fn ($l) => ['user_id' => (int) $l->user_id, 'nome' => trim($l->first_name.' '.$l->last_name),
                'base' => round((float) $l->base, 2), 'valor' => round((float) $l->valor, 2), 'estornado' => round((float) $l->estornado, 2)])->all();
    }

    private function estornarPeloRetorno(ServiceOrder $retorno): void
    {
        $evento = $this->ficha->eventos((int) $retorno->business_id, ['service_order_id' => (int) $retorno->garantia_de_id, 'tipo' => 'retorno'])
            ->first(fn ($e) => (int) ($e->dados['os'] ?? 0) === (int) $retorno->id);
        if ($evento !== null) {
            $this->estornar((int) $retorno->business_id, $evento->dados['itens'], "Retorno em garantia na OS {$retorno->id}");
        }
    }

    /** @return array<int,float> usuário => parte da base, fechando no centavo */
    private function partes(int $businessId, int $itemId, ?int $mecanico, float $base): array
    {
        $tempos = DB::table('oficina_os_tempos')->where('business_id', $businessId)->where('item_id', $itemId)->whereNotNull('fim')
            ->groupBy('user_id')->selectRaw('user_id, SUM(TIMESTAMPDIFF(SECOND, inicio, fim)) AS s')->pluck('s', 'user_id')->filter(fn ($s) => $s > 0);
        if ($tempos->count() < 2) {
            $quem = $tempos->keys()->first() ?? $mecanico;

            return $quem === null ? [] : [(int) $quem => $base];
        }
        $partes = [];
        $resta = $base;
        foreach ($tempos as $userId => $s) {
            $partes[(int) $userId] = count($partes) === $tempos->count() - 1 ? $resta : round($base * $s / $tempos->sum(), 2);
            $resta = round($resta - $partes[(int) $userId], 2);
        }

        return $partes;
    }
}
