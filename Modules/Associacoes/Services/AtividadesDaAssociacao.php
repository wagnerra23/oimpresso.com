<?php

namespace Modules\Associacoes\Services;

use App\Contracts\Rede\ProjetosDaCaptacao;
use App\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Atividade;
use Modules\Associacoes\Entities\DocumentoAssociacao;

/**
 * Atividades realizadas pela associação e o relatório anual delas (US-ASSOC-035 · canvas
 * AssocAtividades e AssocRelatorioAtividades).
 *
 *  - Só números e nomes de atividade. Nada de saúde e nenhuma lista nominal de associadas sai daqui.
 *  - A lista de presença assinada vira documento da associação (tipo `lista_presenca`) pelo mesmo
 *    {@see DocumentosDaAssociacao::anexar()} da tela de documentos. Trocar a lista tira a anterior
 *    da lista com motivo (documento não se apaga, ADR 0451 D3).
 *  - O relatório em PDF usa o mesmo caminho da ata ({@see AssembleiasDaAssociacao::gerarAta()}):
 *    DomPDF em A4 e, quando guardado, documento da associação do tipo `relatorio_anual`.
 *  - O projeto ligado é da Captação, outro pacote: só entra projeto da MESMA empresa, e só quando a
 *    tabela existe. Nunca valor: o relatório mostra o nome do projeto, não dinheiro.
 */
class AtividadesDaAssociacao
{
    public function __construct(private DocumentosDaAssociacao $documentos) {}

    /** @return array<string, mixed> */
    public static function regras(): array
    {
        return [
            'data' => ['required', 'date'],
            'titulo' => ['required', 'string', 'max:191'],
            'tipo' => ['required', 'string', Rule::in(Atividade::TIPOS)],
            'local' => ['nullable', 'string', 'max:191'],
            'duracao_min' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'responsavel' => ['nullable', 'string', 'max:120'],
            'presentes' => ['required', 'integer', 'min:0', 'max:100000'],
            'associadas_presentes' => ['nullable', 'integer', 'min:0', 'max:100000', 'lte:presentes'],
            'captacao_projeto_id' => ['nullable', 'integer'],
            // US-ASSOC-011: o item do plano de trabalho (a meta) que a atividade cumpre no projeto ligado.
            'plano_item' => ['nullable', 'integer', 'min:1', 'max:999'],
            'observacao' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public static function mensagens(): array
    {
        return [
            'data.required' => 'Informe a data da atividade.',
            'titulo.required' => 'Dê um nome para a atividade.',
            'tipo.required' => 'Escolha o tipo da atividade.',
            'tipo.in' => 'Escolha o tipo da atividade.',
            'presentes.required' => 'Informe quantas pessoas vieram.',
            'presentes.min' => 'Presentes não pode ser negativo.',
            'associadas_presentes.lte' => 'Associadas presentes não pode passar do total de presentes.',
            'associadas_presentes.min' => 'Associadas presentes não pode ser negativo.',
            'duracao_min.min' => 'A duração precisa ser de pelo menos 1 minuto.',
            'plano_item.min' => 'O item do plano começa no 1.',
        ];
    }

    /** @param array<string, mixed> $dados */
    public function registrar(Associacao $associacao, array $dados, int $autor): Atividade
    {
        return Atividade::query()->create($this->campos($associacao, $dados) + [
            'business_id' => (int) $associacao->business_id,
            'associacao_id' => (int) $associacao->id,
            'created_by' => $autor,
        ]);
    }

    /** @param array<string, mixed> $dados */
    public function atualizar(Atividade $atividade, Associacao $associacao, array $dados): Atividade
    {
        $atividade->fill($this->campos($associacao, $dados))->save();

        return $atividade;
    }

    /**
     * Anexa a lista de presença assinada. A lista anterior sai dos documentos com motivo.
     */
    public function anexarLista(Atividade $atividade, Associacao $associacao, UploadedFile $arquivo, User $autor): DocumentoAssociacao
    {
        return DB::transaction(function () use ($atividade, $associacao, $arquivo, $autor) {
            if ($atividade->lista_documento_id !== null) {
                $anterior = DocumentoAssociacao::query()->where('business_id', (int) $atividade->business_id)->find((int) $atividade->lista_documento_id);
                if ($anterior !== null) {
                    $this->documentos->tirar($anterior, $autor, 'Substituída por outra lista de presença.');
                }
            }
            $doc = $this->documentos->anexar($associacao, [
                'tipo' => 'lista_presenca',
                'descricao' => sprintf('Lista de presença · %s · %s', $atividade->titulo, $atividade->data->format('d/m/Y')),
            ], $arquivo, (int) $autor->id);
            $atividade->forceFill(['lista_documento_id' => (int) $doc->id])->save();

            return $doc;
        });
    }

    /**
     * Projetos da Captação desta empresa, para ligar à atividade. Vazio sem o Captação instalado.
     *
     * @return array<int, string> id => título
     */
    public function projetosDaEmpresa(int $businessId): array
    {
        // Dono é a Captação: lido pelo contrato do núcleo, sem tocar `captacao_projetos` (D5 · ADR 0485).
        return app(ProjetosDaCaptacao::class)->titulos($businessId);
    }

    /**
     * Resumo de um conjunto de atividades: contagens e somas de PRESENTES (pessoas, não dinheiro).
     *
     * @param  Collection<int, Atividade>  $lista
     * @return array{atividades: int, participacoes: int, media: float|null, minutos: int, sem_lista: int}
     */
    public static function resumo(Collection $lista): array
    {
        $n = $lista->count();
        $participacoes = (int) $lista->sum('presentes');

        return [
            'atividades' => $n,
            'participacoes' => $participacoes,
            'media' => $n > 0 ? round($participacoes / $n, 1) : null,
            'minutos' => (int) $lista->sum(fn (Atividade $a) => (int) ($a->duracao_min ?? 0)),
            'sem_lista' => $lista->whereNull('lista_documento_id')->count(),
        ];
    }

    /**
     * Atividades por projeto ligado ("Recurso próprio" quando sem projeto).
     *
     * @param  Collection<int, Atividade>  $lista
     * @param  array<int, string>  $projetos
     * @return list<array{projeto: string, ligado: bool, atividades: int, presentes: int, minutos: int}>
     */
    public static function porProjeto(Collection $lista, array $projetos): array
    {
        return $lista->groupBy(fn (Atividade $a) => $a->captacao_projeto_id !== null && isset($projetos[(int) $a->captacao_projeto_id]) ? (int) $a->captacao_projeto_id : 0)
            ->map(fn (Collection $g, $id) => [
                'projeto' => $id === 0 ? 'Recurso próprio' : $projetos[(int) $id],
                'ligado' => $id !== 0,
                'atividades' => $g->count(),
                'presentes' => (int) $g->sum('presentes'),
                'minutos' => (int) $g->sum(fn (Atividade $a) => (int) ($a->duracao_min ?? 0)),
            ])
            ->sortBy(fn (array $p) => [$p['ligado'] ? 0 : 1, $p['projeto']])
            ->values()->all();
    }

    /**
     * Atividades da associação no ano, em ordem de data.
     *
     * @return Collection<int, Atividade>
     */
    public function doAno(Associacao $associacao, int $ano): Collection
    {
        return Atividade::query()->where('business_id', (int) $associacao->business_id)
            ->where('associacao_id', (int) $associacao->id)
            ->whereYear('data', $ano)->orderBy('data')->orderBy('id')->get();
    }

    /** PDF A4 do relatório de atividades do ano (canvas AssocRelatorioAtividades). */
    public function relatorioPdf(Associacao $associacao, int $ano): string
    {
        $lista = $this->doAno($associacao, $ano);
        $projetos = $this->projetosDaEmpresa((int) $associacao->business_id);
        $resumo = self::resumo($lista);
        $tipos = $lista->countBy('tipo')->sortDesc()->map(fn ($n, $t) => $n.' '.mb_strtolower(Atividade::ROTULOS[$t] ?? $t).($n > 1 && $t !== 'rua' ? 's' : ''))->values()->all();

        return Pdf::loadView('associacoes::pdf.relatorio-atividades', [
            'associacao' => $associacao,
            'ano' => $ano,
            'resumo' => $resumo,
            'tipos' => $tipos,
            'atividades' => $lista->map(fn (Atividade $a) => [
                'data' => $a->data->format('d/m'),
                'titulo' => $a->titulo,
                'local' => (string) $a->local,
                'presentes' => (int) $a->presentes,
                'projeto' => $a->captacao_projeto_id !== null && isset($projetos[(int) $a->captacao_projeto_id]) ? $projetos[(int) $a->captacao_projeto_id] : 'Recurso próprio',
                'lista' => $a->lista_documento_id !== null,
            ])->values()->all(),
            'porProjeto' => self::porProjeto($lista, $projetos),
            'diretoria' => is_array($associacao->diretoria) ? $associacao->diretoria : [],
            'posicao' => Carbon::today()->format('d/m/Y'),
            'emitido' => Carbon::now()->format('d/m/Y'),
        ])->setPaper('a4', 'portrait')->output();
    }

    /**
     * Gera o relatório e guarda nos documentos da associação (tipo `relatorio_anual`, "Relatório de
     * atividades"). Um por ano: gerar de novo tira o anterior do mesmo ano com motivo.
     */
    public function guardarRelatorio(Associacao $associacao, int $ano, User $autor): DocumentoAssociacao
    {
        $pdf = $this->relatorioPdf($associacao, $ano);
        $descricao = 'Relatório de atividades '.$ano;
        $tmp = tempnam(sys_get_temp_dir(), 'rel');
        file_put_contents($tmp, $pdf);
        $arquivo = new UploadedFile($tmp, 'relatorio-atividades-'.$ano.'.pdf', 'application/pdf', null, true);

        try {
            return DB::transaction(function () use ($associacao, $descricao, $arquivo, $autor) {
                DocumentoAssociacao::query()->where('business_id', (int) $associacao->business_id)
                    ->where('associacao_id', (int) $associacao->id)->where('tipo', 'relatorio_anual')
                    ->where('descricao', $descricao)->whereNull('removido_em')->get()
                    ->each(fn (DocumentoAssociacao $d) => $this->documentos->tirar($d, $autor, 'Substituído por um relatório gerado de novo.'));

                return $this->documentos->anexar($associacao, ['tipo' => 'relatorio_anual', 'descricao' => $descricao], $arquivo, (int) $autor->id);
            });
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Presença marcada pelo celular no encontro (US-ASSOC-012): só o número sobe ou desce, nunca o
     * nome de quem veio. Atômico (duas pessoas marcando ao mesmo tempo não perdem contagem) e nunca
     * abaixo de zero nem abaixo das associadas presentes já informadas.
     */
    public function marcarPresenca(Atividade $atividade, int $delta): int
    {
        $q = Atividade::query()->where('business_id', (int) $atividade->business_id)->whereKey((int) $atividade->id);
        if ($delta > 0) {
            $q->increment('presentes', 1);
        } elseif ($delta < 0) {
            $q->where('presentes', '>', 0)
                ->where(fn ($w) => $w->whereNull('associadas_presentes')->orWhereColumn('presentes', '>', 'associadas_presentes'))
                ->decrement('presentes', 1);
        }

        return (int) Atividade::query()->where('business_id', (int) $atividade->business_id)->whereKey((int) $atividade->id)->value('presentes');
    }

    /**
     * Atividades da associação no mês, em ordem de data.
     *
     * @return Collection<int, Atividade>
     */
    public function doMes(Associacao $associacao, int $ano, int $mes): Collection
    {
        return Atividade::query()->where('business_id', (int) $associacao->business_id)
            ->where('associacao_id', (int) $associacao->id)
            ->whereYear('data', $ano)->whereMonth('data', $mes)->orderBy('data')->orderBy('id')->get();
    }

    /**
     * Presenças por meta: projeto da Captação + item do plano de trabalho (US-ASSOC-011). Atividade sem
     * projeto fica em "Recurso próprio"; com projeto e sem item, em "Sem item do plano".
     *
     * @param  Collection<int, Atividade>  $lista
     * @param  array<int, string>  $projetos
     * @return list<array{projeto: string, item: int|null, atividades: int, presentes: int}>
     */
    public static function porMeta(Collection $lista, array $projetos): array
    {
        return $lista->groupBy(function (Atividade $a) use ($projetos) {
            $p = $a->captacao_projeto_id !== null && isset($projetos[(int) $a->captacao_projeto_id]) ? (int) $a->captacao_projeto_id : 0;

            return $p.':'.($p === 0 ? 0 : (int) ($a->getAttribute('plano_item') ?? 0));
        })->map(function (Collection $g, string $chave) use ($projetos) {
            [$p, $i] = array_map('intval', explode(':', $chave));

            return [
                'projeto' => $p === 0 ? 'Recurso próprio' : $projetos[$p],
                'item' => $i === 0 ? null : $i,
                'atividades' => $g->count(),
                'presentes' => (int) $g->sum('presentes'),
            ];
        })->sortBy(fn (array $m) => [$m['projeto'] === 'Recurso próprio' ? 1 : 0, $m['projeto'], $m['item'] ?? 9999])->values()->all();
    }

    /** PDF A4 do relatório do mês, montado só do que foi lançado: ninguém digita nada (US-ASSOC-012). */
    public function relatorioMesPdf(Associacao $associacao, int $ano, int $mes): string
    {
        $lista = $this->doMes($associacao, $ano, $mes);
        $projetos = $this->projetosDaEmpresa((int) $associacao->business_id);
        $nomes = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

        return Pdf::loadView('associacoes::pdf.relatorio-atividades-mes', [
            'associacao' => $associacao,
            'periodo' => $nomes[$mes - 1].' de '.$ano,
            'resumo' => self::resumo($lista),
            'atividades' => $lista->map(fn (Atividade $a) => [
                'data' => $a->data->format('d/m'),
                'titulo' => $a->titulo,
                'presentes' => (int) $a->presentes,
                'meta' => $a->captacao_projeto_id !== null && isset($projetos[(int) $a->captacao_projeto_id])
                    ? $projetos[(int) $a->captacao_projeto_id].($a->getAttribute('plano_item') ? ' · item '.(int) $a->getAttribute('plano_item') : '')
                    : 'Recurso próprio',
            ])->values()->all(),
            'porMeta' => self::porMeta($lista, $projetos),
            'emitido' => Carbon::now()->format('d/m/Y'),
        ])->setPaper('a4', 'portrait')->output();
    }

    /**
     * Números da parceria (projeto da Captação) para o gabinete (US-ASSOC-011): só agregados — atividades,
     * presenças e metas (itens do plano) com atividade. Nenhum nome de associada, nenhum valor.
     *
     * @return array{projeto: string, atividades: int, presentes: int, metas: list<array{item: int, atividades: int, presentes: int}>, ultima: string|null}|null
     */
    public function numerosDaParceria(int $businessId, int $projetoId): ?array
    {
        $titulo = $this->projetosDaEmpresa($businessId)[$projetoId] ?? null;
        if ($titulo === null) {
            return null;
        }
        $lista = Atividade::withoutGlobalScopes() // SUPERADMIN: link assinado do gabinete; empresa vem da assinatura.
            ->where('business_id', $businessId)->where('captacao_projeto_id', $projetoId)
            ->orderBy('data')->get(['id', 'data', 'presentes', 'plano_item']);

        return [
            'projeto' => (string) $titulo,
            'atividades' => $lista->count(),
            'presentes' => (int) $lista->sum('presentes'),
            'metas' => $lista->whereNotNull('plano_item')->groupBy('plano_item')
                ->map(fn (Collection $g, $item) => ['item' => (int) $item, 'atividades' => $g->count(), 'presentes' => (int) $g->sum('presentes')])
                ->sortBy('item')->values()->all(),
            'ultima' => $lista->last()?->data?->format('d/m/Y'),
        ];
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function campos(Associacao $associacao, array $dados): array
    {
        $projeto = isset($dados['captacao_projeto_id']) ? (int) $dados['captacao_projeto_id'] : null;
        // Projeto de outra empresa (ou inexistente) não liga: fica recurso próprio.
        if ($projeto !== null && ! array_key_exists($projeto, $this->projetosDaEmpresa((int) $associacao->business_id))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['captacao_projeto_id' => 'Escolha um projeto da Captação desta associação.']);
        }
        $item = isset($dados['plano_item']) && $dados['plano_item'] !== '' ? (int) $dados['plano_item'] : null;
        if ($item !== null && $projeto === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['plano_item' => 'Ligue a atividade a um projeto antes de escolher o item do plano.']);
        }
        $texto = static fn ($v) => isset($v) && trim((string) $v) !== '' ? trim((string) $v) : null;

        return [
            'data' => $dados['data'],
            'titulo' => trim((string) $dados['titulo']),
            'tipo' => $dados['tipo'],
            'local' => $texto($dados['local'] ?? null),
            'duracao_min' => isset($dados['duracao_min']) ? (int) $dados['duracao_min'] : null,
            'responsavel' => $texto($dados['responsavel'] ?? null),
            'presentes' => (int) $dados['presentes'],
            'associadas_presentes' => isset($dados['associadas_presentes']) ? (int) $dados['associadas_presentes'] : null,
            'captacao_projeto_id' => $projeto,
            'plano_item' => $item,
            'observacao' => $texto($dados['observacao'] ?? null),
        ];
    }
}
