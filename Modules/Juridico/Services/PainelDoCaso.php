<?php

namespace Modules\Juridico\Services;

use Illuminate\Support\Collection;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\EventoFuncional;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Entities\ProvaQuesito;
use Modules\Juridico\Entities\Quesito;

/**
 * Painel do caso do escritório (US-JURIDICO-014 · ADR 0468). Só conta o que já existe; sem dado, devolve null e a
 * tela mostra a ação certa em vez de um número inventado.
 *
 * Completude do dossiê (US-JURIDICO-017): quesitos do benefício com prova FORTE ÷ quesitos do benefício. A ligação
 * prova → quesito é só inclusão (jr_prova_quesito): mudar a força grava outra linha, e vale a última de cada par.
 */
class PainelDoCaso
{
    /**
     * @return array{provas: int, provas_pendentes: int, eventos: int, quesitos: int, quesitos_fortes: int,
     *               completude: int|null, lacunas: int|null, proximo_prazo: array{vence_em: string, descricao: string|null}|null}
     */
    public function montar(Caso $caso): array
    {
        $provas = Prova::query()->where('caso_id', $caso->id)->get(['id', 'leitura']);
        $quesitos = $this->quesitosDoBeneficio($caso->beneficio_alvo);
        $fortes = $this->quesitosComProvaForte($provas->pluck('id'), $quesitos->pluck('id'));
        $prazo = Prazo::query()->where('caso_id', $caso->id)->whereNull('cumprido_em')->orderBy('vence_em')->first();

        return [
            'provas' => $provas->count(),
            'provas_pendentes' => $provas->where('leitura', '!=', 'conferida')->count(),
            'eventos' => EventoFuncional::query()->where('caso_id', $caso->id)->count(),
            'quesitos' => $quesitos->count(),
            'quesitos_fortes' => $fortes,
            'completude' => $quesitos->isEmpty() ? null : (int) floor(100 * $fortes / $quesitos->count()),
            'lacunas' => $quesitos->isEmpty() ? null : $quesitos->count() - $fortes,
            'proximo_prazo' => $prazo === null ? null : ['vence_em' => $prazo->vence_em->toDateString(), 'descricao' => $prazo->descricao],
        ];
    }

    /**
     * Versão mais recente de cada quesito do modelo que vale para o benefício pretendido.
     *
     * @return Collection<int, Quesito>
     */
    public function quesitosDoBeneficio(?string $beneficio): Collection
    {
        $modelos = (array) (config('juridico.quesitos_por_beneficio')[$beneficio] ?? []);
        if ($modelos === []) {
            return collect();
        }

        return Quesito::query()->whereIn('modelo', $modelos)->orderBy('ordem')->get()
            ->groupBy(fn (Quesito $q) => $q->modelo.'|'.$q->codigo)
            ->map(fn (Collection $versoes) => $versoes->sortByDesc('versao')->first())
            ->values();
    }

    /**
     * Quantos quesitos têm ao menos uma prova cuja ÚLTIMA ligação é forte.
     *
     * @param  Collection<int, int>  $provaIds
     * @param  Collection<int, int>  $quesitoIds
     */
    private function quesitosComProvaForte(Collection $provaIds, Collection $quesitoIds): int
    {
        if ($provaIds->isEmpty() || $quesitoIds->isEmpty()) {
            return 0;
        }

        return ProvaQuesito::query()->whereIn('prova_id', $provaIds)->whereIn('quesito_id', $quesitoIds)->orderBy('id')->get()
            ->groupBy(fn (ProvaQuesito $l) => $l->prova_id.'|'.$l->quesito_id)
            ->map(fn (Collection $linhas) => $linhas->last())
            ->filter(fn (ProvaQuesito $l) => $l->forca === 'forte')
            ->pluck('quesito_id')->unique()->count();
    }
}
