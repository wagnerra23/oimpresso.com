<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Services\Instrumentos;

use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Entities\Resposta;
use Modules\LinhaCuidado\Services\Escalas\Fiqr;

/**
 * Instrumentos comuns da linha nos marcos basal, 4, 8 e 12 semanas (US-LC-003 · ADR 0461 D2/D8).
 *
 * Só aparece o instrumento com licença liberada em `linhacuidado.instrumentos.*.licenca` (o FIQR
 * nasce desligado até a licença da Mapi Research Trust). O escore é número, nunca "diagnóstico".
 * A soma do ACR 2016 (WPI, SSS e FSQ) não mora aqui: é do Modules/DiagnosticoFibro (ADR 0458 D7).
 */
class InstrumentosComuns
{
    public function __construct(private readonly Fiqr $fiqr) {}

    /** @return array<string, array{rotulo: string, marcos: list<string>, minimo: int, maximo: int, itens: int, escala?: array{int, int}}> */
    public function liberados(): array
    {
        return array_filter(
            (array) config('linhacuidado.instrumentos', []),
            fn (array $def) => (bool) ($def['licenca'] ?? false),
        );
    }

    /** @return array<string, int> marco => semanas desde o basal */
    public function marcos(): array
    {
        return (array) config('linhacuidado.marcos', []);
    }

    /**
     * @param  array<int|string, mixed>  $respostas
     * @return array{escore: float, versao_regra: string, respostas: array<string, mixed>}
     */
    public function pontuar(string $instrumento, array $respostas): array
    {
        $def = $this->liberados()[$instrumento] ?? throw new InvalidArgumentException('Instrumento indisponível.');
        if ($instrumento === 'fiqr') {
            $itens = array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, (array) ($respostas['itens'] ?? []));

            return ['escore' => $this->fiqr->calcular($itens)['total'], 'versao_regra' => 'fiqr-bennett-2009', 'respostas' => ['itens' => $itens]];
        }
        $valor = $respostas['valor'] ?? null;
        if (! is_numeric($valor) || (int) $valor != $valor || $valor < $def['minimo'] || $valor > $def['maximo']) {
            throw new InvalidArgumentException("Resposta de {$def['rotulo']} precisa ser inteira de {$def['minimo']} a {$def['maximo']}.");
        }

        return ['escore' => (float) $valor, 'versao_regra' => "{$instrumento}-item-unico", 'respostas' => ['valor' => (int) $valor]];
    }

    /**
     * Marcos do plano com a data prevista e o lembrete: marco já vencido com instrumento sem resposta.
     *
     * @return list<array{marco: string, data: string, pendentes: list<string>, lembrete: bool}>
     */
    public function agenda(Plano $plano, ?Carbon $hoje = null): array
    {
        $hoje ??= now();
        $feitas = Resposta::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
            ->get(['instrumento', 'marco'])->map(fn (Resposta $r) => "{$r->instrumento}:{$r->marco}")->all();
        $saida = [];
        foreach ($this->marcos() as $marco => $semanas) {
            $data = $plano->inicio->copy()->addWeeks((int) $semanas);
            $pendentes = [];
            foreach ($this->liberados() as $codigo => $def) {
                if (in_array($marco, $def['marcos'], true) && ! in_array("{$codigo}:{$marco}", $feitas, true)) {
                    $pendentes[] = $codigo;
                }
            }
            $saida[] = ['marco' => $marco, 'data' => $data->toDateString(), 'pendentes' => $pendentes, 'lembrete' => $pendentes !== [] && $data->lte($hoje)];
        }

        return $saida;
    }

    /**
     * Série do gráfico único (US-LC-005): por instrumento liberado, o escore de cada marco e a posição
     * dele na escala do instrumento (0 a 100%), para FIQR, PGIC e EVA caberem no mesmo eixo. É só
     * reescala do número; quem lê a tendência é o profissional (ADR 0461 D8).
     *
     * @return list<array{codigo: string, rotulo: string, escala: array{0: int, 1: int}, pontos: list<array{marco: string, escore: float, percentual: float}>}>
     */
    public function serie(Plano $plano): array
    {
        $respostas = Resposta::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->whereNotNull('escore')->get();
        $ordem = array_keys($this->marcos());
        $saida = [];
        foreach ($this->liberados() as $codigo => $def) {
            [$min, $max] = $def['escala'] ?? [$def['minimo'], $def['maximo']];
            $pontos = $respostas->where('instrumento', $codigo)
                ->sortBy(fn (Resposta $r) => array_search($r->marco, $ordem, true))
                ->map(fn (Resposta $r) => [
                    'marco' => $r->marco,
                    'escore' => (float) $r->escore,
                    'percentual' => round(((float) $r->escore - $min) / max(1, $max - $min) * 100, 1),
                ])->values()->all();
            $saida[] = ['codigo' => $codigo, 'rotulo' => $def['rotulo'], 'escala' => [$min, $max], 'pontos' => $pontos];
        }

        return $saida;
    }
}
