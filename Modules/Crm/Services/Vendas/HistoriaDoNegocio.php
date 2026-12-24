<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** A história do negócio (US-CRM-100): o que mudou, quando e quem mudou. Só acrescenta; ninguém apaga nem edita. */
final class HistoriaDoNegocio
{
    /** @param array<string, mixed>|null $dados antes e depois */
    public static function anotar(int $businessId, int $dealId, string $tipo, string $texto, ?array $dados = null, ?int $userId = null): void
    {
        DB::table('crm_negocio_eventos')->insert([
            'business_id' => $businessId, 'deal_id' => $dealId, 'tipo' => $tipo, 'texto' => mb_substr($texto, 0, 1000),
            'dados' => $dados === null ? null : json_encode($dados, JSON_UNESCAPED_UNICODE), 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Passagens antigas (gravadas no próprio negócio antes desta função) e os eventos novos, do mais novo ao mais velho.
     *
     * @return list<array{tipo: string, texto: string, dados: array<string, mixed>|null, quem: string|null, quando: string}>
     */
    public static function do(int $businessId, object $deal): array
    {
        $eventos = DB::table('crm_negocio_eventos as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.business_id', $businessId)->where('e.deal_id', $deal->id)->orderByDesc('e.id')->limit(300)
            ->get(['e.tipo', 'e.texto', 'e.dados', 'e.created_at', 'u.first_name'])
            ->map(fn ($e) => ['tipo' => (string) $e->tipo, 'texto' => (string) $e->texto, 'dados' => $e->dados ? (array) json_decode($e->dados, true) : null,
                'quem' => $e->first_name, 'quando' => Carbon::parse($e->created_at)->toIso8601String()])->all();

        $meta = (array) json_decode((string) ($deal->metadata ?? ''), true);
        $antigas = array_map(fn ($t) => ['tipo' => 'etapa', 'texto' => 'Mudou de etapa', 'dados' => ['de' => $t['from'] ?? null, 'para' => $t['to'] ?? null], 'quem' => null, 'quando' => (string) ($t['at'] ?? '')],
            array_filter((array) ($meta['transitions'] ?? []), fn ($t) => empty($t['no_historico'])));
        $tudo = [...$eventos, ...$antigas, ['tipo' => 'criado', 'texto' => 'Negócio criado', 'dados' => null, 'quem' => null, 'quando' => Carbon::parse($deal->created_at)->toIso8601String()]];
        usort($tudo, fn ($a, $b) => strtotime($b['quando']) <=> strtotime($a['quando']));

        return $tudo;
    }
}
