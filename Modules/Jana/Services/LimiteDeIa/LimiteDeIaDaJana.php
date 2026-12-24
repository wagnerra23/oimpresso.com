<?php

declare(strict_types=1);

namespace Modules\Jana\Services\LimiteDeIa;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Support\Plataforma\PlanoDaJana;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Entities\Mensagem;

/**
 * Quanto de IA a empresa usou no mês e o limite dela (UC-IALIM-01..06).
 *
 * Uso = respostas da Jana nas conversas da empresa + usos das outras funções, gravados em `ai_usage_log`, a tabela que já
 * guardava a leitura de boleto. As chamadas que a Jana faz por dentro de uma resposta (busca, resumo) entram ali como
 * `operation = llm`: somam gasto, não uso.
 *
 * Tier 0 (ADR 0093): toda consulta filtra pela empresa recebida; `ai_usage_log` é lida por DB, sem escopo de sessão, porque
 * job e aplicativo também perguntam.
 */
class LimiteDeIaDaJana implements LimiteDeIa
{
    public const CHAMADA_INTERNA = 'llm';

    private static ?bool $temTabela = null;

    public function __construct(private readonly PlanoDaJana $plano) {}

    public function estado(int $businessId): array
    {
        $franquia = $this->franquia($businessId);
        $respostas = $this->respostasNoMes($businessId);
        $acabou = $franquia !== null && ($respostas >= $franquia || $this->gastoEstourou($businessId));

        return [
            'respostas' => $respostas,
            'franquia' => $franquia,
            'parada' => $franquia === null || $acabou,
            'conversa_parada' => $acabou && $this->paraConversa(),
            'volta_em' => now()->addMonthNoOverflow()->startOfMonth()->toDateString(),
        ];
    }

    public function usar(int $businessId, string $funcao, callable $chamada, ?int $userId = null): mixed
    {
        $estado = $this->estado($businessId);
        if ($estado['parada']) {
            throw new LimiteDeIaAtingido($estado);
        }
        $resposta = $chamada();
        $this->registrar($businessId, $funcao, 'uso', userId: $userId);
        Cache::forget(self::chaveDoRodape($businessId));

        return $resposta;
    }

    /** Uma linha em `ai_usage_log`. Falhar aqui não derruba a resposta que a IA já deu. */
    public function registrar(int $businessId, string $funcao, string $operacao, string $provedor = 'openai', string $modelo = '',
        int $entrada = 0, int $saida = 0, ?int $userId = null): void
    {
        if (! self::temTabela()) {
            return;
        }
        rescue(fn () => DB::table('ai_usage_log')->insert([
            'business_id' => $businessId, 'feature' => mb_substr($funcao, 0, 64), 'provider' => mb_substr($provedor, 0, 32),
            'model' => mb_substr($modelo, 0, 64), 'operation' => $operacao, 'input_tokens' => $entrada, 'output_tokens' => $saida,
            'cost_usd' => self::custoUsd($modelo, $entrada, $saida), 'status' => 'ok', 'user_id' => $userId,
            'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    /** Desde o dia 1º: respostas da Jana mais os usos das outras funções. */
    public function respostasNoMes(int $businessId): int
    {
        $daJana = Mensagem::query()
            ->where('role', 'assistant')
            ->where('created_at', '>=', now()->startOfMonth())
            ->whereIn('conversa_id', Conversa::query()->where('business_id', $businessId)->select('id'))
            ->count();

        return $daJana + (self::temTabela()
            ? $this->noMes($businessId)->where('status', 'ok')->where('operation', '<>', self::CHAMADA_INTERNA)->count()
            : 0);
    }

    /** Gasto do mês em reais, pelas chamadas gravadas. Só para a plataforma: a tela do cliente mostra respostas. */
    public function gastoNoMes(int $businessId): float
    {
        return self::temTabela()
            ? round((float) $this->noMes($businessId)->sum('cost_usd') * (float) config('copiloto.ai.cambio_brl_usd', 5.50), 2)
            : 0.0;
    }

    public static function chaveDoRodape(int $businessId): string
    {
        return "jana:uso:biz:{$businessId}";
    }

    private function franquia(int $businessId): ?int
    {
        $valor = $this->plano->ehPro($businessId)
            ? config('copiloto.pro_franquia.respostas', 1000)
            : config('copiloto.limite_ia.respostas_sem_pro');

        return $valor === null ? null : max(0, (int) $valor);
    }

    private function gastoEstourou(int $businessId): bool
    {
        $teto = config('copiloto.limite_ia.gasto_maximo_brl');

        return $teto !== null && $this->gastoNoMes($businessId) >= (float) $teto;
    }

    /** A conversa e as funções que já existiam param no limite só a partir desta data: ninguém é pego no meio do mês. */
    private function paraConversa(): bool
    {
        return now()->toDateString() >= (string) config('copiloto.limite_ia.para_conversa_desde', '2027-01-01');
    }

    private function noMes(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('ai_usage_log')->where('business_id', $businessId)->where('created_at', '>=', now()->startOfMonth());
    }

    private static function custoUsd(string $modelo, int $entrada, int $saida): float
    {
        // Modelo com data no nome (`gpt-4o-2024-08-06`) usa o preço da família; sem preço conhecido, o do modelo padrão.
        $precos = (array) config('copiloto.ai.pricing', []);
        $familias = array_filter(array_keys($precos), fn (string $m) => str_starts_with($modelo, $m));
        usort($familias, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        $preco = $precos[$familias[0] ?? (string) config('copiloto.ai.pricing_default_model', '')] ?? ['input' => 0.0, 'output' => 0.0];

        return round($entrada / 1000 * (float) $preco['input'] + $saida / 1000 * (float) $preco['output'], 6);
    }

    private static function temTabela(): bool
    {
        return self::$temTabela ??= Schema::hasTable('ai_usage_log');
    }
}
