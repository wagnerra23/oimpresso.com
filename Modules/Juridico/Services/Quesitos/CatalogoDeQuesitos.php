<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Quesitos;

use Illuminate\Support\Collection;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Entities\ProvaQuesito;
use Modules\Juridico\Entities\Quesito;
use Modules\Juridico\Services\JuridicoAcesso;

/**
 * Catálogo de quesitos para a tela Quesitos do escritório (US-JURIDICO-017 · ADR 0468 D4).
 *
 * O catálogo é GLOBAL e versionado (jr_quesitos, carregado pela migration seed_juridico_quesitos_guia): os textos são
 * quesitos-guia em redação própria, origem `guia`, com as bases marcadas [a conferir]. O texto oficial (origem `cnj`)
 * só entra como modelo novo quando for transcrito e conferido na fonte — nada aqui inventa texto oficial.
 *
 * O que é da EMPRESA (escopo global de business_id): em quantos casos do escritório cada modelo vale e que tipos de
 * prova este escritório já ligou com força forte a cada quesito ("provas que costumam responder"). Nenhum número de
 * outro escritório entra.
 */
class CatalogoDeQuesitos
{
    public function __construct(private readonly JuridicoAcesso $acesso) {}

    /**
     * @return list<array{modelo: string, beneficios: list<string>, casos: int, origens: list<string>,
     *                    quesitos: list<array{id: int, codigo: string, texto: string, origem: string, versao: int, tipos_que_respondem: list<string>}>}>
     */
    public function montar(): array
    {
        $porBeneficio = (array) config('juridico.quesitos_por_beneficio');
        $rotulos = (array) config('juridico.beneficios_alvo');
        $casosPorBeneficio = $this->acesso->casosDoEscritorio()->whereNotNull('beneficio_alvo')->get(['id', 'beneficio_alvo'])
            ->countBy('beneficio_alvo');
        $tipos = $this->tiposQueRespondem();

        return $this->versaoVigente()->groupBy('modelo')->map(function (Collection $quesitos, string $modelo) use ($porBeneficio, $rotulos, $casosPorBeneficio, $tipos) {
            $beneficios = collect($porBeneficio)->filter(fn ($modelos) => in_array($modelo, (array) $modelos, true))->keys();

            return [
                'modelo' => $modelo,
                'beneficios' => $beneficios->map(fn ($b) => (string) ($rotulos[$b] ?? $b))->values()->all(),
                'casos' => (int) $beneficios->sum(fn ($b) => (int) ($casosPorBeneficio[$b] ?? 0)),
                'origens' => $quesitos->pluck('origem')->unique()->values()->all(),
                'quesitos' => $quesitos->sortBy('ordem')->map(fn (Quesito $q) => [
                    'id' => (int) $q->id,
                    'codigo' => $q->codigo,
                    'texto' => $q->texto,
                    'origem' => $q->origem,
                    'versao' => $q->versao,
                    'tipos_que_respondem' => $tipos[$q->modelo.'|'.$q->codigo] ?? [],
                ])->values()->all(),
            ];
        })->values()->all();
    }

    /** @return Collection<int, Quesito> versão mais recente de cada (modelo, código) */
    private function versaoVigente(): Collection
    {
        return Quesito::query()->orderBy('modelo')->orderBy('ordem')->get()
            ->groupBy(fn (Quesito $q) => $q->modelo.'|'.$q->codigo)
            ->map(fn (Collection $v) => $v->sortByDesc('versao')->first())
            ->values();
    }

    /**
     * Tipos de prova (rótulo) que ESTE escritório ligou com força forte a cada quesito, do mais ao menos frequente (até 3).
     * Agrupa por modelo+código para atravessar versões do mesmo quesito.
     *
     * @return array<string, list<string>>
     */
    private function tiposQueRespondem(): array
    {
        $ligacoes = ProvaQuesito::query()->orderBy('id')->get(['id', 'prova_id', 'quesito_id', 'forca'])
            ->groupBy(fn (ProvaQuesito $l) => $l->prova_id.'|'.$l->quesito_id)
            ->map(fn (Collection $linhas) => $linhas->last())
            ->filter(fn (ProvaQuesito $l) => $l->forca === 'forte');
        if ($ligacoes->isEmpty()) {
            return [];
        }
        $provas = Prova::query()->whereIn('id', $ligacoes->pluck('prova_id'))->pluck('tipo', 'id');
        $quesitos = Quesito::query()->whereIn('id', $ligacoes->pluck('quesito_id'))->get(['id', 'modelo', 'codigo'])->keyBy('id');
        $rotulos = (array) config('juridico.tipos_prova');

        return $ligacoes->groupBy(fn (ProvaQuesito $l) => ($quesitos[$l->quesito_id]->modelo ?? '').'|'.($quesitos[$l->quesito_id]->codigo ?? ''))
            ->map(fn (Collection $ls) => $ls->map(fn (ProvaQuesito $l) => (string) ($provas[$l->prova_id] ?? ''))->filter()
                ->countBy()->sortDesc()->keys()->take(3)->map(fn ($t) => (string) ($rotulos[$t] ?? $t))->values()->all())
            ->all();
    }
}
