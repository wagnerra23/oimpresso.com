<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Retalho;

/**
 * Retalho de bobina ou chapa guardado com a medida e usado depois (US-COMVIS-036).
 * Não mexe no estoque de insumos nem no custo: quem olha o retalho para não baixar duas vezes é o `BaixaDeMaterial`.
 * Tier 0 (ADR 0093): material e OS têm de ser do `$businessId`.
 */
final class RetalhosDaGrafica
{
    public function guardar(int $businessId, int $materialId, float $largura, float $altura, ?string $onde, ?int $osId, ?int $userId): Retalho
    {
        if ($largura <= 0 || $altura <= 0) {
            throw new \DomainException('Informe a largura e a altura do retalho.');
        }
        $this->existe('comvis_materiais', $businessId, $materialId);
        if ($osId !== null) {
            $this->existe('comvis_os', $businessId, $osId);
        }

        return Retalho::create(['business_id' => $businessId, 'material_id' => $materialId, 'largura_m' => round($largura, 3), 'altura_m' => round($altura, 3),
            'onde' => trim((string) $onde) !== '' ? mb_substr(trim((string) $onde), 0, 40) : null, 'os_origem_id' => $osId, 'user_id' => $userId]);
    }

    /** Usa numa OS (fica no histórico dela), ou descarta quando `$osId` é nulo. */
    public function baixar(int $businessId, int $id, ?int $osId, ?int $userId = null): Retalho
    {
        if ($osId !== null) {
            $this->existe('comvis_os', $businessId, $osId);
        }

        return DB::transaction(function () use ($businessId, $id, $osId, $userId) {
            $r = Retalho::query()->where('comvis_retalhos.business_id', $businessId)->whereKey($id)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel(Retalho::class, [$id]);
            if ($r->baixado_em !== null) {
                throw new \DomainException('Este retalho já saiu.');
            }
            $r->forceFill(['os_uso_id' => $osId, 'baixado_em' => now()])->save();
            if ($osId !== null) {
                $this->anotar($r, $osId, 'retalho_usado', $userId);
                app(ReservaDeMaterialDaOs::class)->acertar($businessId, $osId); // a peça que sai do retalho não precisa de lona nova
            }

            return $r;
        });
    }

    /** Tocou sem querer ou não usou: o retalho marcado numa OS volta para a lista de sobras (UC-CVDIA-10). */
    public function desfazerUso(int $businessId, int $id, ?int $userId): Retalho
    {
        return DB::transaction(function () use ($businessId, $id, $userId) {
            $r = Retalho::query()->where('comvis_retalhos.business_id', $businessId)->whereKey($id)->lockForUpdate()->first()
                ?? throw (new ModelNotFoundException)->setModel(Retalho::class, [$id]);
            if ($r->os_uso_id === null) {
                throw new \DomainException('Este retalho não está marcado em nenhuma OS.');
            }
            $os = (int) $r->os_uso_id;
            if (DB::table('comvis_os')->where('business_id', $businessId)->where('id', $os)->value('status_etapa') === 'concluida') {
                throw new \DomainException('A OS já foi entregue: o retalho foi junto.');
            }
            $r->forceFill(['os_uso_id' => null, 'baixado_em' => null])->save();
            $this->anotar($r, $os, 'retalho_devolvido', $userId);
            app(ReservaDeMaterialDaOs::class)->acertar($businessId, $os);

            return $r;
        });
    }

    /** Retalhos marcados nesta OS. @return list<array{id: int, material: string, largura_m: float, altura_m: float}> */
    public function usadosNaOs(int $businessId, int $osId): array
    {
        return DB::table('comvis_retalhos as r')->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'r.material_id')->on('m.business_id', '=', 'r.business_id'))
            ->where('r.business_id', $businessId)->where('r.os_uso_id', $osId)->orderBy('r.id')->get(['r.id', 'm.nome', 'r.largura_m', 'r.altura_m'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'material' => (string) $r->nome, 'largura_m' => (float) $r->largura_m, 'altura_m' => (float) $r->altura_m])->all();
    }

    private function anotar(Retalho $r, int $osId, string $tipo, ?int $userId): void
    {
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
        MudancaDaOs::create(['business_id' => (int) $r->business_id, 'os_id' => $osId, 'tipo' => $tipo, 'valor_cobrar' => 0, 'user_id' => $userId,
            'motivo' => sprintf('%s, %s × %s m', DB::table('comvis_materiais')->where('business_id', $r->business_id)->where('id', $r->material_id)->value('nome'), $n($r->largura_m), $n($r->altura_m)),
            'dados_json' => ['retalho_id' => (int) $r->id]]);
    }

    /**
     * Retalhos guardados em que cabe ao menos uma peça da OS (girando se precisar), o menor primeiro.
     *
     * @return list<array{id: int, material: string, largura_m: float, altura_m: float, onde: string|null, serve_para: string}>
     */
    public function paraAOs(int $businessId, int $osId): array
    {
        $pecas = DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $osId)->whereNotNull('material_id')
            ->where('largura_m', '>', 0)->where('altura_m', '>', 0)->get(['descricao', 'material_id', 'largura_m', 'altura_m']);
        if ($pecas->isEmpty()) {
            return [];
        }

        return DB::table('comvis_retalhos as r')->join('comvis_materiais as m', fn ($j) => $j->on('m.id', '=', 'r.material_id')->on('m.business_id', '=', 'r.business_id'))
            ->where('r.business_id', $businessId)->whereNull('r.baixado_em')->whereIn('r.material_id', $pecas->pluck('material_id')->unique()->all())
            ->orderByRaw('r.largura_m * r.altura_m')->orderBy('r.id')->get(['r.id', 'r.material_id', 'm.nome', 'r.largura_m', 'r.altura_m', 'r.onde'])
            ->map(function ($r) use ($pecas) {
                [$rMenor, $rMaior] = [min($r->largura_m, $r->altura_m), max($r->largura_m, $r->altura_m)];
                $peca = $pecas->first(fn ($p) => $p->material_id === $r->material_id && (float) min($p->largura_m, $p->altura_m) <= (float) $rMenor
                    && (float) max($p->largura_m, $p->altura_m) <= (float) $rMaior);

                return $peca === null ? null : ['id' => (int) $r->id, 'material' => (string) $r->nome, 'largura_m' => (float) $r->largura_m,
                    'altura_m' => (float) $r->altura_m, 'onde' => $r->onde, 'serve_para' => (string) $peca->descricao];
            })->filter()->values()->all();
    }

    private function existe(string $tabela, int $businessId, int $id): void
    {
        DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->whereNull('deleted_at')->exists()
            || throw (new ModelNotFoundException)->setModel($tabela, [$id]);
    }
}
