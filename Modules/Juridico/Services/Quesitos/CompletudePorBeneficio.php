<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Quesitos;

use Illuminate\Support\Collection;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Entities\ProvaQuesito;
use Modules\Juridico\Services\PainelDoCaso;

/**
 * Completude do dossiê por benefício (US-JURIDICO-017): para cada benefício pretendido do catálogo, quesitos daquele
 * benefício com prova FORTE (última ligação de cada par) ÷ quesitos do benefício — com as provas DESTE caso. Mostra ao
 * advogado como o mesmo conjunto de provas cobre cada benefício. Rascunho da IA não conta (só jr_prova_quesito).
 * Sem quesito cadastrado no benefício, completude null (a tela mostra o vazio, não 0%).
 */
class CompletudePorBeneficio
{
    public function __construct(private readonly PainelDoCaso $painel) {}

    /**
     * @return list<array{beneficio: string, rotulo: string, alvo: bool, quesitos: int, fortes: int, completude: int|null}>
     */
    public function doCaso(Caso $caso): array
    {
        $fortes = $this->quesitosComProvaForte($caso);

        return collect((array) config('juridico.beneficios_alvo'))->map(function ($rotulo, $chave) use ($caso, $fortes) {
            $quesitos = $this->painel->quesitosDoBeneficio((string) $chave)->pluck('id')->map(fn ($i) => (int) $i);
            $comProva = $quesitos->intersect($fortes)->count();

            return [
                'beneficio' => (string) $chave,
                'rotulo' => (string) $rotulo,
                'alvo' => $caso->beneficio_alvo === $chave,
                'quesitos' => $quesitos->count(),
                'fortes' => $comProva,
                'completude' => $quesitos->isEmpty() ? null : (int) floor(100 * $comProva / $quesitos->count()),
            ];
        })->values()->all();
    }

    /** @return Collection<int, int> ids de quesito com ao menos uma prova cuja ÚLTIMA ligação é forte */
    private function quesitosComProvaForte(Caso $caso): Collection
    {
        $provas = Prova::query()->where('caso_id', $caso->id)->pluck('id');
        if ($provas->isEmpty()) {
            return collect();
        }

        return ProvaQuesito::query()->whereIn('prova_id', $provas)->orderBy('id')->get()
            ->groupBy(fn (ProvaQuesito $l) => $l->prova_id.'|'.$l->quesito_id)
            ->map(fn (Collection $linhas) => $linhas->last())
            ->filter(fn (ProvaQuesito $l) => $l->forca === 'forte')
            ->pluck('quesito_id')->map(fn ($i) => (int) $i)->unique()->values();
    }
}
