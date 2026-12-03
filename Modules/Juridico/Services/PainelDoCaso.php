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
     * Linha do tempo única do caso (US-JURIDICO-016): provas pela data do documento e eventos clínicos e
     * funcionais (os que vieram do cliente, US-JURIDICO-015), em ordem de data. Sem data, no fim.
     *
     * @return list<array{data: string|null, tipo: string, titulo: string, origem: string, marco: bool, prova_id: int|null}>
     */
    public function linhaDoTempo(Caso $caso): array
    {
        $provas = Prova::query()->where('caso_id', $caso->id)->get(['id', 'tipo', 'titulo', 'origem', 'data_documento', 'leitura'])
            ->map(fn (Prova $p) => [
                'data' => $p->data_documento?->toDateString(),
                'leitura' => $p->leitura,
                'tipo' => (string) (config('juridico.tipos_prova')[$p->tipo] ?? $p->tipo),
                'titulo' => $p->titulo,
                'origem' => $p->origem,
                'marco' => false,
                'prova_id' => (int) $p->id,
            ]);
        $eventos = EventoFuncional::query()->where('caso_id', $caso->id)->get()
            ->map(fn (EventoFuncional $e) => [
                'data' => $e->data->toDateString(),
                'tipo' => (string) $e->tipo,
                'titulo' => (string) $e->descricao,
                'origem' => 'evento',
                'marco' => (bool) $e->marco,
                'prova_id' => $e->prova_id !== null ? (int) $e->prova_id : null,
            ]);

        return $provas->concat($eventos)
            ->sortBy(fn (array $i) => $i['data'] ?? '9999-12-31')
            ->values()->all();
    }

    /**
     * Matriz prova × quesito (US-JURIDICO-017): para cada quesito do benefício, as provas cuja última ligação não é
     * `falta`, e a situação do quesito — `forte` (há prova forte), `parcial` (só parcial) ou `lacuna` (nenhuma).
     *
     * @return list<array{id: int, codigo: string, texto: string, origem: string, situacao: string,
     *                    provas: list<array{prova_id: int, titulo: string, forca: string, em: string|null, por: int}>}>
     */
    public function matriz(Caso $caso): array
    {
        $quesitos = $this->quesitosDoBeneficio($caso->beneficio_alvo);
        $provas = Prova::query()->where('caso_id', $caso->id)->get(['id', 'titulo'])->keyBy('id');
        $vigentes = $provas->isEmpty() || $quesitos->isEmpty() ? collect() : ProvaQuesito::query()
            ->whereIn('prova_id', $provas->keys())->whereIn('quesito_id', $quesitos->pluck('id'))->orderBy('id')->get()
            ->groupBy(fn (ProvaQuesito $l) => $l->prova_id.'|'.$l->quesito_id)
            ->map(fn (Collection $linhas) => $linhas->last())
            ->reject(fn (ProvaQuesito $l) => $l->forca === 'falta')
            ->groupBy('quesito_id');

        return $quesitos->map(function (Quesito $q) use ($vigentes, $provas) {
            $ligadas = ($vigentes->get($q->id) ?? collect())->map(fn (ProvaQuesito $l) => [
                'prova_id' => (int) $l->prova_id,
                'titulo' => (string) ($provas->get($l->prova_id)->titulo ?? ''),
                'forca' => $l->forca,
                'em' => $l->created_at?->toDateTimeString(),
                'por' => (int) $l->registrado_por,
            ])->values();

            return [
                'id' => (int) $q->id,
                'codigo' => $q->codigo,
                'texto' => $q->texto,
                'origem' => $q->origem,
                'situacao' => $ligadas->contains('forca', 'forte') ? 'forte' : ($ligadas->isNotEmpty() ? 'parcial' : 'lacuna'),
                'provas' => $ligadas->all(),
            ];
        })->values()->all();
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
