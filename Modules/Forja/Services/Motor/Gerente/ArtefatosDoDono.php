<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use App\Services\FeatureFlagService;
use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhoLongoReceita;

/**
 * Artefatos da tela única da Jana (UC-JUNICA-54, etapa 6): tudo o que ela terminou, o mais novo
 * primeiro. Nesta etapa um artefato é o resultado de uma tarefa longa feita (a frase e as tabelas
 * que hoje ficam no cartão da tarefa); o que ela monta pela conversa entra quando for guardado.
 *
 * "Novo" vale até a pessoa abrir o artefato, e só para o que terminou nos últimos dias
 * ({@see self::DIAS_DE_NOVO}): o que já era velho quando Artefatos chegou não acende como novo.
 *
 * Tier 0 (ADR 0093): toda leitura e escrita passa `business_id` explícito; artefato de outra
 * empresa não aparece nem se marca.
 */
final class ArtefatosDoDono
{
    /** Chave por empresa no GrowthBook (charter, etapa 6: cada parte atrás da própria chave). */
    public const CHAVE = 'useJanaArtefatos';

    /** Por quantos dias um artefato não aberto ainda conta como novo. */
    public const DIAS_DE_NOVO = 14;

    /** Quantos artefatos a lista traz. */
    public const LIMITE = 50;

    /** Ligada para a empresa. Desligada, a tela única não mostra Artefatos e a rota não marca nada. */
    public static function ligada(int $businessId): bool
    {
        return $businessId > 0 && app(FeatureFlagService::class)->isOn(self::CHAVE, ['business_id' => $businessId]);
    }

    /**
     * @return list<array{id: int, titulo: string, terminado_em: string|null, novo: bool, relatorio: array<string, mixed>}>
     */
    public function lista(int $businessId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0) {
            return [];
        }
        $corte = $hoje->subDays(self::DIAS_DE_NOVO)->startOfDay();

        return Trabalho::query()->where('business_id', $businessId)
            ->where('tipo', TrabalhoLongoReceita::TIPO)
            ->where('estado', Trabalho::FEITO)
            ->orderByDesc('concluido_em')->orderByDesc('id')
            ->limit(self::LIMITE * 2)->get()
            ->filter(static fn (Trabalho $t): bool => is_array(((array) ($t->dados ?? []))['relatorio'] ?? null))
            ->take(self::LIMITE)
            ->map(static function (Trabalho $t) use ($corte): array {
                $dados = (array) ($t->dados ?? []);

                return [
                    'id'           => (int) $t->id,
                    'titulo'       => (string) $t->titulo,
                    'terminado_em' => $t->concluido_em?->toIso8601String(),
                    'novo'         => ! isset($dados['artefato_aberto_em']) && $t->concluido_em !== null && $t->concluido_em->greaterThanOrEqualTo($corte),
                    'relatorio'    => (array) $dados['relatorio'],
                ];
            })
            ->values()->all();
    }

    /** A pessoa abriu o artefato: deixa de ser novo. Devolve false quando não é artefato desta empresa. */
    public function marcarAberto(int $businessId, int $trabalhoId, CarbonImmutable $agora): bool
    {
        if ($businessId <= 0) {
            return false;
        }
        $t = Trabalho::query()->where('business_id', $businessId)->whereKey($trabalhoId)
            ->where('tipo', TrabalhoLongoReceita::TIPO)->where('estado', Trabalho::FEITO)->first();
        if ($t === null) {
            return false;
        }
        $dados = (array) ($t->dados ?? []);
        // Já aberto antes: guarda a primeira vez, não a última.
        if (array_key_exists('artefato_aberto_em', $dados)) {
            return true;
        }
        $t->dados = [...$dados, 'artefato_aberto_em' => $agora->toIso8601String()];
        $t->save();

        return true;
    }
}
