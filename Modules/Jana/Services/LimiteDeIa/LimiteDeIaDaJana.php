<?php

declare(strict_types=1);

namespace Modules\Jana\Services\LimiteDeIa;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Support\Plataforma\PlanoDaJana;
use App\Support\Plataforma\RegistroDeUsoDeIa;
use Illuminate\Support\Facades\Cache;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Entities\Mensagem;
use Modules\Jana\Support\RespostaQueFalhou;

/**
 * Quanto de IA a empresa usou no mês e o limite dela (UC-IALIM-01..06).
 *
 * Uso = respostas da Jana nas conversas da empresa + usos das outras funções, gravados em `ai_usage_log`, a tabela que já
 * guardava a leitura de boleto. As chamadas que a Jana faz por dentro de uma resposta (busca, resumo) entram ali como
 * `operation = llm`: somam gasto, não uso.
 *
 * Tier 0 (ADR 0093): toda consulta filtra pela empresa recebida.
 */
class LimiteDeIaDaJana implements LimiteDeIa
{
    public const CHAMADA_INTERNA = 'llm';

    /** @var list<int> a empresa de cada `usar()` em andamento: o agente que não diz de quem é a chamada herda a de quem o chamou */
    private static array $emUso = [];

    public function __construct(private readonly PlanoDaJana $plano, private readonly RegistroDeUsoDeIa $registro) {}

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
        self::$emUso[] = $businessId;
        try {
            $resposta = $chamada();
        } finally {
            array_pop(self::$emUso);
        }
        $this->registrar($businessId, $funcao, 'uso', userId: $userId);
        Cache::forget(self::chaveDoRodape($businessId));

        return $resposta;
    }

    public static function empresaEmUso(): ?int
    {
        return self::$emUso === [] ? null : self::$emUso[array_key_last(self::$emUso)];
    }

    /** Uma linha em `ai_usage_log`. Falhar aqui não derruba a resposta que a IA já deu. */
    public function registrar(int $businessId, string $funcao, string $operacao, string $provedor = 'openai', string $modelo = '',
        int $entrada = 0, int $saida = 0, ?int $userId = null): void
    {
        $this->registro->gravar($businessId, [
            'feature' => $funcao, 'provider' => $provedor, 'model' => $modelo, 'operation' => $operacao,
            'input_tokens' => $entrada, 'output_tokens' => $saida, 'cost_usd' => self::custoUsd($modelo, $entrada, $saida), 'user_id' => $userId,
        ]);
    }

    /** Desde o dia 1º: respostas da Jana, menos as que falharam (UC-IALIM-10), mais os usos das outras funções. */
    public function respostasNoMes(int $businessId): int
    {
        $daJana = RespostaQueFalhou::tirarDe(Mensagem::query()
            ->where('role', 'assistant')
            ->where('created_at', '>=', now()->startOfMonth())
            ->whereIn('conversa_id', Conversa::query()->where('business_id', $businessId)->select('id')))
            ->count();

        return $daJana + $this->registro->usosNoMes($businessId, self::CHAMADA_INTERNA);
    }

    /** Gasto do mês em reais, pelas chamadas gravadas. Só para a plataforma: a tela do cliente mostra respostas. */
    public function gastoNoMes(int $businessId): float
    {
        return round($this->registro->custoUsdNoMes($businessId) * (float) config('copiloto.ai.cambio_brl_usd', 5.50), 2);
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

    private static function custoUsd(string $modelo, int $entrada, int $saida): float
    {
        // Modelo com data no nome (`gpt-4o-2024-08-06`) usa o preço da família; sem preço conhecido, o do modelo padrão.
        $precos = (array) config('copiloto.ai.pricing', []);
        $familias = array_filter(array_keys($precos), fn (string $m) => str_starts_with($modelo, $m));
        usort($familias, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        $preco = $precos[$familias[0] ?? (string) config('copiloto.ai.pricing_default_model', '')] ?? ['input' => 0.0, 'output' => 0.0];

        return round($entrada / 1000 * (float) $preco['input'] + $saida / 1000 * (float) $preco['output'], 6);
    }
}
