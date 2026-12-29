<?php

declare(strict_types=1);

namespace Modules\AssetManagement\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\AssetManagement\Entities\Asset;

/**
 * A vida do bem depois do cadastro (US-ASSET-010 e 012): baixa, transferência entre filiais, manutenção com custo,
 * plano preventivo e conferência pela etiqueta.
 *
 * A baixa tira a quantidade do bem e guarda o residual gerencial daquele dia (`DepreciacaoGerencial`); desfazer devolve.
 * Resultado da baixa = recebido − residual. Não lança no financeiro. Tier 0 (ADR 0093): sempre pela empresa do argumento.
 */
final class VidaDoBem
{
    public const MOTIVOS = ['venda' => 'Venda', 'perda' => 'Perda ou roubo', 'descarte' => 'Descarte', 'doacao' => 'Doação'];

    public const MEDIDAS = ['dias', 'horas', 'km'];

    public function baixar(int $businessId, int $assetId, float $quantidade, string $motivo, ?float $valor, ?string $detalhe): void
    {
        DB::transaction(function () use ($businessId, $assetId, $quantidade, $motivo, $valor, $detalhe): void {
            $bem = $this->travar($businessId, $assetId);
            $livre = round((float) $bem->getAttribute('quantity') - $this->alocado($businessId, $assetId) - EmprestimosDoPatrimonio::emConsertoDe($businessId, $assetId), 4);
            if ($quantidade <= 0 || $quantidade > $livre) {
                throw new InvalidArgumentException($livre > 0 ? "Dá para baixar até {$this->n($livre)}. O que está com alguém precisa ser devolvido antes." : 'Não há o que baixar: tudo está com alguém ou já foi baixado.');
            }
            $residual = DepreciacaoGerencial::residualCentavos((string) $bem->getAttribute('unit_price'), (string) $quantidade, $this->texto($bem->getAttribute('depreciation')),
                $this->texto($bem->getAttribute('purchase_date')), Carbon::today());
            $bem->update(['quantity' => round((float) $bem->getAttribute('quantity') - $quantidade, 4)]);
            $this->registrar($bem, 'baixa', ['quantidade' => $quantidade, 'motivo' => $motivo, 'valor' => $valor, 'residual' => $residual === null ? null : $residual / 100, 'detalhe' => $detalhe]);
        });
    }

    public function desfazerBaixa(int $businessId, int $assetId, int $eventoId): void
    {
        DB::transaction(function () use ($businessId, $assetId, $eventoId): void {
            $bem = $this->travar($businessId, $assetId);
            $evento = DB::table('asset_events')->where('business_id', $businessId)->where('asset_id', $assetId)->where('tipo', 'baixa')->whereNull('desfeito_em')->where('id', $eventoId)->first();
            if ($evento === null) {
                throw new InvalidArgumentException('Esta baixa já foi desfeita.');
            }
            $bem->update(['quantity' => round((float) $bem->getAttribute('quantity') + (float) $evento->quantidade, 4)]);
            DB::table('asset_events')->where('id', $eventoId)->update(['desfeito_em' => now(), 'updated_at' => now()]);
        });
    }

    public function transferir(int $businessId, int $assetId, int $paraLocal, ?string $detalhe): void
    {
        DB::transaction(function () use ($businessId, $assetId, $paraLocal, $detalhe): void {
            $bem = $this->travar($businessId, $assetId);
            if (! DB::table('business_locations')->where('business_id', $businessId)->where('id', $paraLocal)->exists()) {
                throw new InvalidArgumentException('Filial não encontrada nesta empresa.');
            }
            $de = $bem->getAttribute('location_id');
            if ((int) $de === $paraLocal) {
                throw new InvalidArgumentException('O bem já está nesta filial.');
            }
            $bem->update(['location_id' => $paraLocal]);
            $this->registrar($bem, 'transferencia', ['de_local' => $de, 'para_local' => $paraLocal, 'quantidade' => $bem->getAttribute('quantity'), 'detalhe' => $detalhe]);
        });
    }

    /** Manutenção feita; com o plano, marca a próxima a partir de hoje (ou do uso informado). */
    public function manutencao(int $businessId, int $assetId, float $valor, string $detalhe, ?int $planoId, ?float $uso): void
    {
        DB::transaction(function () use ($businessId, $assetId, $valor, $detalhe, $planoId, $uso): void {
            $bem = $this->travar($businessId, $assetId);
            if ($planoId !== null) {
                $plano = $this->plano($businessId, $assetId, $planoId);
                DB::table('asset_maintenance_plans')->where('id', $planoId)->update($this->proxima($plano->medida, (int) $plano->cada, $uso ?? (float) $plano->uso_atual) + ['updated_at' => now()]);
            }
            $this->registrar($bem, 'manutencao', ['valor' => $valor, 'detalhe' => $detalhe]);
        });
    }

    public function criarPlano(int $businessId, int $assetId, string $nome, int $cada, string $medida, ?float $uso): void
    {
        $this->travar($businessId, $assetId);
        DB::table('asset_maintenance_plans')->insert(['business_id' => $businessId, 'asset_id' => $assetId, 'nome' => $nome, 'cada' => $cada, 'medida' => $medida,
            'created_at' => now(), 'updated_at' => now()] + $this->proxima($medida, $cada, $uso ?? 0.0));
    }

    /** Leitura do relógio de horas ou do hodômetro. */
    public function informarUso(int $businessId, int $assetId, int $planoId, float $uso): void
    {
        $plano = $this->plano($businessId, $assetId, $planoId);
        if ($plano->medida === 'dias' || $uso < (float) $plano->uso_atual) {
            throw new InvalidArgumentException($plano->medida === 'dias' ? 'Este plano é por tempo.' : "A leitura não pode ser menor que a última, {$this->n((float) $plano->uso_atual)}.");
        }
        DB::table('asset_maintenance_plans')->where('id', $planoId)->update(['uso_atual' => $uso, 'updated_at' => now()]);
    }

    public function encerrarPlano(int $businessId, int $assetId, int $planoId): void
    {
        $this->plano($businessId, $assetId, $planoId);
        DB::table('asset_maintenance_plans')->where('id', $planoId)->update(['encerrado_em' => now(), 'updated_at' => now()]);
    }

    /** O bem lido pela etiqueta (código ou número de série) na filial em que a pessoa está. Devolve o bem. */
    public function conferir(int $businessId, string $codigo, int $local): Asset
    {
        $bens = Asset::where('business_id', $businessId)->where(fn ($q) => $q->where('asset_code', $codigo)->orWhere('serial_no', $codigo))->limit(2)->get();
        if ($bens->count() !== 1) {
            throw new InvalidArgumentException($bens->isEmpty() ? "Nenhum bem com o código {$codigo}." : "Mais de um bem com o código {$codigo}: acerte o cadastro antes.");
        }
        $bem = $bens->first();
        $this->registrar($bem, 'conferencia', ['de_local' => $bem->getAttribute('location_id'), 'para_local' => $local]);

        return $bem;
    }

    /** Quanto do bem está com pessoas: alocado menos devolvido. */
    public function alocado(int $businessId, int $assetId): float
    {
        return (float) DB::table('asset_transactions')->where('business_id', $businessId)->where('asset_id', $assetId)
            ->selectRaw("COALESCE(SUM(CASE transaction_type WHEN 'allocate' THEN quantity WHEN 'revoke' THEN -quantity ELSE 0 END), 0) as q")->value('q');
    }

    private function travar(int $businessId, int $assetId): Asset
    {
        return Asset::where('business_id', $businessId)->lockForUpdate()->findOrFail($assetId);
    }

    private function plano(int $businessId, int $assetId, int $planoId): \stdClass
    {
        $plano = DB::table('asset_maintenance_plans')->where('business_id', $businessId)->where('asset_id', $assetId)->whereNull('encerrado_em')->where('id', $planoId)->first();
        if ($plano === null) {
            throw new InvalidArgumentException('Plano de manutenção não encontrado neste bem.');
        }

        return $plano;
    }

    /** @return array<string, mixed> */
    private function proxima(string $medida, int $cada, float $uso): array
    {
        return $medida === 'dias'
            ? ['proxima_em' => Carbon::today()->addDays($cada)->toDateString(), 'proximo_uso' => null, 'uso_atual' => null]
            : ['proxima_em' => null, 'proximo_uso' => $uso + $cada, 'uso_atual' => $uso];
    }

    /** @param  array<string, mixed>  $dados */
    private function registrar(Asset $bem, string $tipo, array $dados): void
    {
        DB::table('asset_events')->insert($dados + ['business_id' => $bem->getAttribute('business_id'), 'asset_id' => $bem->getKey(), 'tipo' => $tipo, 'data' => Carbon::today()->toDateString(),
            'created_by' => (int) auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function texto(mixed $v): ?string
    {
        return $v === null ? null : (string) $v;
    }

    private function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, ',', '.'), '0'), ',');
    }
}
