<?php

namespace Modules\Juridico\Services\Dossie;

use App\Contact;
use App\User;
use Illuminate\Support\Collection;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Services\PainelDoCaso;

/**
 * Conteúdo do dossiê da perícia (US-JURIDICO-019 · ADR 0468 D5). A MESMA montagem alimenta a prévia da tela e o
 * PDF, para que o advogado confira exatamente o que vai sair.
 *
 * Regra dura: só entra prova ACEITA pelo advogado (`leitura = conferida`). Prova pendente, lida por OCR sem
 * conferência ou com falha fica fora do índice, da matriz, da linha do tempo e dos anexos. O texto lido (OCR) nunca
 * entra: o dossiê leva título, tipo, data, origem e sha256 de cada prova, e o próprio arquivo como anexo.
 *
 * A matriz e a linha do tempo são lidas do {@see PainelDoCaso} (uma regra só) e filtradas pelas provas aceitas; a
 * situação de cada quesito é recalculada só com elas. Nenhum valor de benefício, honorário ou êxito.
 */
class MontadorDoDossie
{
    /** Seções do PDF, na ordem em que saem. */
    public const SECOES = [
        'capa' => 'Capa e identificação',
        'resumo' => 'Resumo do caso',
        'matriz' => 'Matriz de quesitos',
        'tempo' => 'Linha do tempo clínica',
        'indice' => 'Índice de provas',
        'anexos' => 'Anexos',
    ];

    public function __construct(private readonly PainelDoCaso $painel) {}

    /**
     * @return array{
     *   caso: array{id: int, cliente: string, beneficio: string, situacao: string, aberto_em: string|null, advogado: string|null, oab: string|null},
     *   provas: list<array{numero: int, id: int, titulo: string, tipo: string, data: string|null, origem: string, sha256: string|null, anexo: string|null, arquivo: string|null}>,
     *   matriz: list<array{codigo: string, texto: string, situacao: string, provas: list<array{numero: int, titulo: string, forca: string}>}>,
     *   linha_do_tempo: list<array{data: string|null, tipo: string, titulo: string, origem: string, marco: bool, prova: int|null}>,
     *   resumo: array{provas_aceitas: int, provas_fora: int, quesitos: int, quesitos_fortes: int, completude: int|null, lacunas: list<string>},
     *   secoes: list<array{chave: string, rotulo: string, itens: int}>
     * }
     */
    public function montar(Caso $caso): array
    {
        $todas = Prova::query()->where('caso_id', $caso->id)->get();
        $aceitas = $todas->filter(fn (Prova $p) => $p->leitura === 'conferida')
            ->sortBy(fn (Prova $p) => ($p->data_documento?->toDateString() ?? '9999-12-31').'|'.str_pad((string) $p->id, 12, '0', STR_PAD_LEFT))
            ->values();

        // Número de cada prova no índice: é por ele que a matriz, a linha do tempo e os anexos se referem à prova.
        $numero = $aceitas->mapWithKeys(fn (Prova $p, int $i) => [(int) $p->id => $i + 1]);

        $provas = $aceitas->map(fn (Prova $p, int $i) => [
            'numero' => $i + 1,
            'id' => (int) $p->id,
            'titulo' => $p->titulo,
            'tipo' => (string) (config('juridico.tipos_prova')[$p->tipo] ?? $p->tipo),
            'data' => $p->data_documento?->toDateString(),
            'origem' => $p->origem,
            'sha256' => $p->sha256,
            'anexo' => $p->arquivo !== null ? strtolower((string) pathinfo($p->arquivo, PATHINFO_EXTENSION)) : null,
            // Só para o gerador; a prévia na tela não recebe o caminho do arquivo.
            'arquivo' => $p->arquivo,
        ])->values()->all();

        $matriz = $this->matriz($caso, $numero);
        $fortes = collect($matriz)->where('situacao', 'forte')->count();

        return [
            'caso' => $this->identificacao($caso),
            'provas' => $provas,
            'matriz' => $matriz,
            'linha_do_tempo' => $this->linhaDoTempo($caso, $numero),
            'resumo' => [
                'provas_aceitas' => count($provas),
                'provas_fora' => $todas->count() - count($provas),
                'quesitos' => count($matriz),
                'quesitos_fortes' => $fortes,
                'completude' => $matriz === [] ? null : (int) floor(100 * $fortes / count($matriz)),
                'lacunas' => collect($matriz)->where('situacao', 'lacuna')->pluck('codigo')->values()->all(),
            ],
            'secoes' => $this->secoes(count($matriz), count($provas)),
        ];
    }

    /**
     * Matriz só com as ligações cujas provas foram aceitas; a situação é recalculada com elas.
     *
     * @param  Collection<int, int>  $numero
     * @return list<array{codigo: string, texto: string, situacao: string, provas: list<array{numero: int, titulo: string, forca: string}>}>
     */
    private function matriz(Caso $caso, Collection $numero): array
    {
        return collect($this->painel->matriz($caso))->map(function (array $q) use ($numero) {
            $ligadas = collect($q['provas'])->filter(fn (array $l) => $numero->has($l['prova_id']))
                ->map(fn (array $l) => ['numero' => (int) $numero->get($l['prova_id']), 'titulo' => $l['titulo'], 'forca' => $l['forca']])
                ->sortBy('numero')->values();

            return [
                'codigo' => $q['codigo'],
                'texto' => $q['texto'],
                'situacao' => $ligadas->contains('forca', 'forte') ? 'forte' : ($ligadas->isNotEmpty() ? 'parcial' : 'lacuna'),
                'provas' => $ligadas->all(),
            ];
        })->values()->all();
    }

    /**
     * Linha do tempo do painel sem as provas não aceitas. Evento que aponta para prova não aceita fica, sem a prova.
     *
     * @param  Collection<int, int>  $numero
     * @return list<array{data: string|null, tipo: string, titulo: string, origem: string, marco: bool, prova: int|null}>
     */
    private function linhaDoTempo(Caso $caso, Collection $numero): array
    {
        return collect($this->painel->linhaDoTempo($caso))
            ->reject(fn (array $i) => $i['origem'] !== 'evento' && ! $numero->has((int) $i['prova_id']))
            ->map(fn (array $i) => [
                'data' => $i['data'],
                'tipo' => $i['tipo'],
                'titulo' => $i['titulo'],
                'origem' => $i['origem'],
                'marco' => $i['marco'],
                'prova' => $i['prova_id'] !== null && $numero->has((int) $i['prova_id']) ? (int) $numero->get((int) $i['prova_id']) : null,
            ])->values()->all();
    }

    /** @return array{id: int, cliente: string, beneficio: string, situacao: string, aberto_em: string|null, advogado: string|null, oab: string|null} */
    private function identificacao(Caso $caso): array
    {
        // Cliente pelo Model do dono (contacts é núcleo), sempre na empresa do caso.
        $cliente = Contact::query()->where('business_id', $caso->business_id)->whereKey($caso->contact_id)->value('name');
        $advogado = Advogado::query()->whereKey($caso->advogado_id)->first();
        $usuario = $advogado !== null ? User::query()->where('business_id', $caso->business_id)->whereKey($advogado->user_id)->first() : null;

        return [
            'id' => (int) $caso->id,
            'cliente' => (string) ($cliente ?? '—'),
            'beneficio' => (string) (config('juridico.beneficios_alvo')[$caso->beneficio_alvo] ?? '—'),
            'situacao' => (string) (config('juridico.situacoes_caso')[$caso->situacao] ?? $caso->situacao),
            'aberto_em' => $caso->created_at?->toDateString(),
            'advogado' => $usuario !== null ? trim(implode(' ', array_filter([$usuario->surname, $usuario->first_name, $usuario->last_name]))) : null,
            'oab' => $advogado !== null ? "OAB {$advogado->oab_uf} {$advogado->oab_numero}" : null,
        ];
    }

    /** @return list<array{chave: string, rotulo: string, itens: int}> */
    private function secoes(int $quesitos, int $provas): array
    {
        $itens = ['capa' => 1, 'resumo' => 1, 'matriz' => $quesitos, 'tempo' => 0, 'indice' => $provas, 'anexos' => $provas];

        return collect(self::SECOES)->map(fn (string $rotulo, string $chave) => ['chave' => $chave, 'rotulo' => $rotulo, 'itens' => $itens[$chave]])
            ->values()->all();
    }
}
