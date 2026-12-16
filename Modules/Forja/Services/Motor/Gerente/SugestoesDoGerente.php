<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\CaixaDeFerramentas;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhoLongoReceita;

/**
 * "Sugestões da Jana" em Tarefas (UC-JUNICA-52): levantamentos que a Jana sugere porque os dados da
 * empresa mostram que há o que olhar. Cada sugestão é um pedido que a conversa já entende como
 * tarefa: "Pode fazer" manda o pedido para a conversa, e a tarefa nasce por lá, como qualquer outra.
 *
 * Só leitura, com as mesmas ferramentas do trabalhador ({@see CaixaDeFerramentas}): nada grava,
 * nada envia. Sem dado, sem sugestão. Some quando a mesma tarefa já está aberta, e por uma semana
 * quando o dono diz "Agora não".
 */
class SugestoesDoGerente
{
    public const DIAS_FORA = 7;

    /**
     * A ordem é a da tela. `pedido` precisa virar trabalho longo no {@see InterpretadorDePedidos}
     * (o teste confere frase por frase).
     */
    public const CATALOGO = [
        'clientes_parados' => [
            'titulo'      => 'Ver os clientes que pararam de comprar',
            'pedido'      => 'Levante os clientes que pararam de comprar há 90 dias',
            'ferramentas' => ['clientes_parados' => ['dias' => 90, 'limite' => 20]],
        ],
        'cobrar_semana' => [
            'titulo'      => 'Ver quem está devendo para a empresa',
            'pedido'      => 'Levante quem está devendo',
            'ferramentas' => ['titulos_vencidos' => ['dias_minimos' => 0, 'limite' => 20]],
        ],
        'os_atrasadas' => [
            'titulo'      => 'Ver as OS atrasadas e onde cada uma parou',
            'pedido'      => 'Levante as OS atrasadas',
            'ferramentas' => ['os_atrasadas' => ['limite' => 20]],
        ],
    ];

    public function __construct(private readonly CaixaDeFerramentas $caixa) {}

    /**
     * @return list<array{chave: string, titulo: string, porque: string, pedido: string}>
     */
    public function paraODono(int $businessId, int $userId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0 || $userId <= 0) {
            return [];
        }
        $abertos = $this->assuntosAbertos($businessId);
        $saida = [];
        foreach (self::CATALOGO as $chave => $s) {
            if (in_array($chave, $abertos, true) || Cache::has(self::chaveDoAgoraNao($businessId, $userId, $chave))) {
                continue;
            }
            $porque = '';
            foreach ($s['ferramentas'] as $nome => $args) {
                $f = $this->caixa->ferramenta($nome);
                $args = $this->caixa->argumentos($nome, $args);
                try {
                    $lido = $f->ler($businessId, $args, $hoje);
                } catch (\Throwable $e) {
                    Log::warning('forja.motor.sugestao.sem_leitura', ['business_id' => $businessId, 'sugestao' => $chave, 'erro' => $e->getMessage()]);
                    $lido = ['linhas' => []];
                }
                if (($lido['linhas'] ?? []) === []) {
                    continue 2;
                }
                $porque = (string) $lido['resumo'];
            }
            $saida[] = ['chave' => $chave, 'titulo' => $s['titulo'], 'porque' => $porque, 'pedido' => $s['pedido']];
        }

        return $saida;
    }

    /** "Agora não": a sugestão some para esta pessoa por {@see DIAS_FORA} dias. */
    public function agoraNao(int $businessId, int $userId, string $chave): void
    {
        if ($businessId <= 0 || $userId <= 0 || ! isset(self::CATALOGO[$chave])) {
            throw new \InvalidArgumentException('Sugestão desconhecida.');
        }
        Cache::put(self::chaveDoAgoraNao($businessId, $userId, $chave), true, now()->addDays(self::DIAS_FORA));
    }

    public static function chaveDoAgoraNao(int $businessId, int $userId, string $chave): string
    {
        return "forja:motor:sugestao:agora-nao:{$businessId}:{$userId}:{$chave}";
    }

    /** @return list<string> assuntos das tarefas longas ainda abertas na empresa */
    private function assuntosAbertos(int $businessId): array
    {
        return Trabalho::query()->where('business_id', $businessId)->where('tipo', TrabalhoLongoReceita::TIPO)
            ->whereIn('estado', [Trabalho::TRABALHANDO, Trabalho::PRECISA_DE_VOCE])->get()
            ->map(static fn (Trabalho $t): string => (string) ((((array) ($t->dados ?? []))['leitura'] ?? [])['assunto'] ?? ''))
            ->filter()->values()->all();
    }
}
