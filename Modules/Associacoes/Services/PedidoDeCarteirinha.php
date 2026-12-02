<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Acompanhamento do pedido da carteirinha (US-ASSOC-019 · [W] 2026-12-02).
 *
 * Seis etapas: pedido → documentos → UBS → avaliação → laudo → carteirinha (CIPF/FCEE). A associação
 * marca a etapa e deixa um recado; a associada vê pelo link + PIN. Só a etapa, as datas e o recado
 * ficam aqui: laudo e documentos clínicos nunca (ADR 0463 D3).
 */
class PedidoDeCarteirinha
{
    /** @var array<int, array{titulo: string, dica: string}> */
    public const ETAPAS = [
        1 => ['titulo' => 'Pedido feito', 'dica' => 'A associação registrou o seu pedido.'],
        2 => ['titulo' => 'Documentos entregues', 'dica' => 'Laudo médico com o CID M79.7, documento com foto, CPF e comprovante de residência.'],
        3 => ['titulo' => 'Encaminhada pela UBS', 'dica' => 'Peça na UBS o encaminhamento para a avaliação.'],
        4 => ['titulo' => 'Avaliação biopsicossocial', 'dica' => 'Dois profissionais de áreas diferentes, um deles médico, avaliam você.'],
        5 => ['titulo' => 'Laudo pronto', 'dica' => 'A associação confere o laudo antes de enviar.'],
        6 => ['titulo' => 'Carteirinha emitida', 'dica' => 'A FCEE emite a sua carteirinha (CIPF).'],
    ];

    /**
     * Datas das etapas depois de mudar para $etapa: a etapa nova ganha a data de hoje (se ainda não
     * tinha); as de depois são limpas (voltar uma etapa desfaz as seguintes).
     *
     * @param  array<int|string, string|null>  $datas
     * @return array<int, string|null>
     */
    public static function datas(array $datas, int $etapa, string $hoje): array
    {
        $saida = [];
        foreach (array_keys(self::ETAPAS) as $n) {
            $atual = $datas[$n] ?? $datas[(string) $n] ?? null;
            if ($n < $etapa) {
                $saida[$n] = $atual;
            } elseif ($n === $etapa) {
                $saida[$n] = $atual ?? $hoje;
            } else {
                $saida[$n] = null;
            }
        }

        return $saida;
    }

    public function registrar(int $businessId, int $associadaId, int $etapa, ?string $recado): void
    {
        $atual = DB::table('assoc_carteirinhas')->where('business_id', $businessId)->where('associada_id', $associadaId)->first();
        $datas = self::datas($atual ? (array) json_decode((string) $atual->datas, true) : [], $etapa, now()->toDateString());
        DB::table('assoc_carteirinhas')->updateOrInsert(
            ['business_id' => $businessId, 'associada_id' => $associadaId],
            ['etapa' => $etapa, 'datas' => json_encode($datas), 'recado' => $recado, 'updated_at' => now(), 'created_at' => $atual->created_at ?? now()],
        );
    }

    /**
     * Para o portal e para a ficha: null quando não há pedido.
     *
     * @return array{etapa: int, etapas: list<array{n: int, titulo: string, dica: string, data: string|null}>, recado: string|null}|null
     */
    public function daAssociada(int $businessId, int $associadaId): ?array
    {
        if (! Schema::hasTable('assoc_carteirinhas')) {
            return null;
        }
        $l = DB::table('assoc_carteirinhas')->where('business_id', $businessId)->where('associada_id', $associadaId)->first();
        if ($l === null) {
            return null;
        }
        $datas = (array) json_decode((string) $l->datas, true);
        $etapas = [];
        foreach (self::ETAPAS as $n => $e) {
            $etapas[] = ['n' => $n, 'titulo' => $e['titulo'], 'dica' => $e['dica'], 'data' => $datas[$n] ?? $datas[(string) $n] ?? null];
        }

        return ['etapa' => (int) $l->etapa, 'etapas' => $etapas, 'recado' => $l->recado];
    }

    /**
     * Etapa de cada associada da lista, numa consulta.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    public function etapas(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('assoc_carteirinhas')) {
            return [];
        }

        return DB::table('assoc_carteirinhas')->where('business_id', $businessId)->whereIn('associada_id', $ids)
            ->pluck('etapa', 'associada_id')->map(fn ($e) => (int) $e)->all();
    }
}
