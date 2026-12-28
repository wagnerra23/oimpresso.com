<?php

declare(strict_types=1);

namespace App\Support\Plataforma;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ai_usage_log`: o registro de uso de IA de toda a plataforma, uma linha por chamada. Fica no núcleo porque mais de um
 * módulo grava nele (a leitura de boleto, o limite de IA da Jana), e módulo não acessa tabela de outro.
 *
 * Tier 0 (ADR 0093): toda leitura e gravação recebe a empresa; sem escopo de sessão, porque job e aplicativo também usam.
 */
final class RegistroDeUsoDeIa
{
    private static ?bool $temTabela = null;

    /**
     * Falhar aqui não derruba a resposta que a IA já deu.
     *
     * @param  array{feature:string, provider:string, model:string, operation:string, input_tokens:int, output_tokens:int, cost_usd:float, user_id:int|null}  $uso
     */
    public function gravar(int $businessId, array $uso): void
    {
        if (! self::temTabela()) {
            return;
        }
        rescue(fn () => DB::table('ai_usage_log')->insert([
            'feature' => mb_substr($uso['feature'], 0, 64), 'provider' => mb_substr($uso['provider'], 0, 32),
            'model' => mb_substr($uso['model'], 0, 64), 'status' => 'ok', 'created_at' => now(), 'updated_at' => now(),
        ] + $uso + ['business_id' => $businessId]));
    }

    /** Usos do mês que deram certo, fora os da operação informada. */
    public function usosNoMes(int $businessId, string $foraOperacao): int
    {
        return self::temTabela()
            ? $this->noMes($businessId)->where('status', 'ok')->where('operation', '<>', $foraOperacao)->count()
            : 0;
    }

    /**
     * Usos do mês que deram certo de uma família de funções, com quem usou.
     *
     * @return Collection<int, \stdClass>
     */
    public function usosDaFamiliaNoMes(int $businessId, string $operacao, string $prefixo): Collection
    {
        return self::temTabela()
            ? $this->noMes($businessId)->where('status', 'ok')->where('operation', $operacao)->where('feature', 'like', $prefixo.'%')->get(['feature', 'user_id'])
            : collect();
    }

    public function custoUsdNoMes(int $businessId): float
    {
        return self::temTabela() ? (float) $this->noMes($businessId)->sum('cost_usd') : 0.0;
    }

    private function noMes(int $businessId): Builder
    {
        return DB::table('ai_usage_log')->where('business_id', $businessId)->where('created_at', '>=', now()->startOfMonth());
    }

    private static function temTabela(): bool
    {
        return self::$temTabela ??= Schema::hasTable('ai_usage_log');
    }
}
