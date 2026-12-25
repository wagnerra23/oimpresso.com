<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use Barryvdh\DomPDF\Facade\Pdf;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\DocumentoAssociacao;
use Modules\Associacoes\Entities\PresencaAssembleia;
use Modules\Associacoes\Entities\Representante;

/**
 * Assembleias da associação (ADR 0470): convocar, marcar presença, quórum, registrar como
 * realizada e gerar a ata em PDF.
 *
 *  - A empresa vem da ASSOCIAÇÃO (conferida antes pelo controller), nunca do request.
 *  - Presença só de associada ATIVA da mesma associação. A lista enviada substitui a anterior.
 *  - Quórum = presentes ÷ associadas ativas da associação no momento.
 *  - A ata é DomPDF e vira um documento da associação (tipo `ata_assembleia`) pelo mesmo
 *    {@see DocumentosDaAssociacao::anexar()} da tela de documentos. Gerar de novo tira a ata
 *    anterior da lista (com motivo) e guarda a nova: nada se apaga.
 *  - Nome da associada (ADR 0469 · ADR 0470 D0): na empresa da associação todos veem os nomes. Na
 *    empresa da plataforma (legado com várias fichas), só quem representa a associação; os demais
 *    veem a linha sem o nome.
 */
final class AssembleiasDaAssociacao
{
    public function __construct(
        private DocumentosDaAssociacao $documentos,
        private AssociacoesAcesso $acesso,
    ) {}

    /** @return array<string, mixed> */
    public static function regras(): array
    {
        return [
            'tipo' => ['required', Rule::in(Assembleia::TIPOS)],
            'data' => ['required', 'date'],
            'local' => ['required', 'string', 'min:3', 'max:191'],
            'pauta' => ['required', 'string', 'min:3', 'max:5000'],
            'edital_publicado_em' => ['nullable', 'date', 'before_or_equal:today'],
            // US-ASSOC-032 (canvas AssocConvocar): as duas chaves de "Edital e aviso".
            'avisar_whatsapp' => ['sometimes', 'boolean'],
            'mostrar_no_portal' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Texto do aviso de WhatsApp da convocação (US-ASSOC-032). O sistema NÃO envia mensagem: a tela
     * mostra o texto para copiar e o link wa.me para abrir no WhatsApp de quem convoca.
     */
    public static function mensagemWhatsApp(Assembleia $a, string $associacao): string
    {
        $tipo = $a->tipo === 'extraordinaria' ? 'Assembleia Geral Extraordinária' : 'Assembleia Geral Ordinária';
        $linhas = [
            trim($associacao) !== '' ? "{$associacao} convoca as associadas para a {$tipo}." : "Convocação para a {$tipo}.",
            'Quando: '.$a->data->format('d/m/Y').' às '.$a->data->format('H\hi').'.',
            'Onde: '.$a->local.'.',
        ];
        $itens = self::itensDaPauta((string) $a->pauta);
        if ($itens !== []) {
            $linhas[] = '';
            $linhas[] = 'Pauta:';
            foreach ($itens as $i => $item) {
                $linhas[] = ($i + 1).'. '.$item;
            }
        }
        if ($a->mostrar_no_portal) {
            $linhas[] = '';
            $linhas[] = 'Confirme sua presença no portal da associada.';
        }

        return implode("\n", $linhas);
    }

    /** @return array<string, string> */
    public static function mensagens(): array
    {
        return [
            'tipo.required' => 'Escolha se é ordinária ou extraordinária.',
            'tipo.in' => 'Escolha se é ordinária ou extraordinária.',
            'data.required' => 'Informe a data e a hora da assembleia.',
            'local.required' => 'Informe o local.',
            'local.min' => 'Informe o local.',
            'pauta.required' => 'Escreva a pauta.',
            'pauta.min' => 'Escreva a pauta.',
            'edital_publicado_em.before_or_equal' => 'O edital não pode ter sido publicado no futuro.',
        ];
    }

    /** @param array{tipo: string, data: string, local: string, pauta: string, edital_publicado_em?: ?string, avisar_whatsapp?: bool, mostrar_no_portal?: bool, online?: bool} $dados */
    public function convocar(Associacao $associacao, array $dados, int $autor): Assembleia
    {
        $f = app(FuncoesDaEmpresa::class);
        $biz = (int) $associacao->business_id;
        $segunda = null;
        if ($f->ligada($biz, 'associacoes', 'convocacao')) {
            // Prazo e segunda convocação são do estatuto de cada associação (Código Civil, art. 54, V e art. 60).
            $data = \Illuminate\Support\Carbon::parse($dados['data']);
            $dias = (int) $f->ajuste($biz, 'associacoes', 'convocacao', 'dias');
            if (now()->startOfDay()->diffInDays($data->copy()->startOfDay(), false) < $dias) {
                throw \Illuminate\Validation\ValidationException::withMessages(['data' => "O estatuto pede {$dias} dias de antecedência. A primeira data possível é ".now()->addDays($dias)->format('d/m/Y').'.']);
            }
            $min = (int) $f->ajuste($biz, 'associacoes', 'convocacao', 'segunda_minutos');
            $segunda = $min > 0 ? $data->copy()->addMinutes($min) : null;
        }

        return Assembleia::query()->create([
            'segunda_em' => $segunda,
            'online' => (bool) ($dados['online'] ?? false),
            'business_id' => (int) $associacao->business_id,
            'associacao_id' => (int) $associacao->id,
            'tipo' => $dados['tipo'],
            'data' => $dados['data'],
            'local' => trim($dados['local']),
            'pauta' => trim($dados['pauta']),
            'edital_publicado_em' => $dados['edital_publicado_em'] ?? null,
            'avisar_whatsapp' => (bool) ($dados['avisar_whatsapp'] ?? false),
            'mostrar_no_portal' => (bool) ($dados['mostrar_no_portal'] ?? true),
            'situacao' => 'convocada',
            'created_by' => $autor,
        ]);
    }

    /**
     * Grava a lista de presença (substitui a anterior). Contato que não é associada ativa da
     * associação é ignorado. Devolve quantas presenças ficaram.
     *
     * @param list<int> $contactIds
     */
    public function marcarPresencas(Assembleia $assembleia, array $contactIds): int
    {
        if ($assembleia->situacao === 'cancelada') {
            throw new DomainException('Assembleia cancelada não recebe presença.');
        }
        if ($assembleia->situacao === 'realizada') {
            throw new DomainException('A assembleia já foi registrada como realizada: a lista de presença está fechada.');
        }
        $validos = $this->ativas($assembleia)->pluck('contact_id')->map('intval')
            ->intersect(array_map('intval', $contactIds))->unique()->values()->all();

        DB::transaction(function () use ($assembleia, $validos) {
            PresencaAssembleia::query()->where('business_id', (int) $assembleia->business_id)
                ->where('assembleia_id', (int) $assembleia->id)->whereNotIn('contact_id', $validos ?: [0])->delete();
            foreach ($validos as $contactId) {
                PresencaAssembleia::query()->firstOrCreate([
                    'business_id' => (int) $assembleia->business_id,
                    'assembleia_id' => (int) $assembleia->id,
                    'contact_id' => $contactId,
                ]);
            }
        });

        return count($validos);
    }

    /** @return array{presentes: int, ativas: int, percentual: ?int} */
    public function quorum(Assembleia $assembleia): array
    {
        // Realizada: vale o número de associados do dia, mesmo que alguém entre, saia ou seja apagado depois.
        $ativas = $assembleia->aptos_congelados ?? $this->ativas($assembleia)->count();
        $presentes = PresencaAssembleia::query()->where('business_id', (int) $assembleia->business_id)
            ->where('assembleia_id', (int) $assembleia->id)->count();

        return ['presentes' => $presentes, 'ativas' => $ativas, 'percentual' => $ativas > 0 ? (int) floor($presentes * 100 / $ativas) : null];
    }

    /** Votos de um item não passam de quem estava presente (só confere com a lista já registrada). */
    private function conferirVotos(Assembleia $assembleia, array $itens): void
    {
        $presentes = $this->quorum($assembleia)['presentes'];
        if ($presentes === 0) {
            return;
        }
        foreach ($itens as $i) {
            $votos = (int) ($i['favor'] ?? 0) + (int) ($i['contra'] ?? 0) + (int) ($i['abstencao'] ?? 0);
            if ($votos > $presentes) {
                throw new DomainException("\"{$i['item']}\" soma {$votos} votos, e a lista tem {$presentes} ".($presentes === 1 ? 'presente' : 'presentes').'. Confira os votos ou a lista de presença.');
            }
        }
    }

    /** Convocada → realizada. Repetir não muda nada; cancelada não volta. */
    /**
     * Abre a assembleia: na primeira convocação com o quórum do estatuto, ou na segunda com o mínimo dela.
     *
     * @return array{convocacao: int, presentes: int, ativas: int, percentual: ?int}
     */
    public function instalar(Assembleia $assembleia, ?\Carbon\CarbonInterface $agora = null): array
    {
        if ($assembleia->situacao !== 'convocada' || $assembleia->convocacao !== null) {
            throw new DomainException('Esta assembleia já foi instalada, realizada ou cancelada.');
        }
        $agora = \Illuminate\Support\Carbon::parse($agora ?? now());
        if ($agora->lt($assembleia->data)) {
            throw new DomainException('A assembleia começa em '.$assembleia->data->format('d/m/Y').' às '.$assembleia->data->format('H:i').'.');
        }
        $f = app(FuncoesDaEmpresa::class);
        $biz = (int) $assembleia->business_id;
        $q = $this->quorum($assembleia);
        $primeira = (int) ceil($q['ativas'] * (int) $f->ajuste($biz, 'associacoes', 'convocacao', 'quorum') / 100);
        $segundaMin = (int) $f->ajuste($biz, 'associacoes', 'convocacao', 'segunda_quorum');
        $segunda = $assembleia->segunda_em !== null && $agora->gte($assembleia->segunda_em);
        if ($q['presentes'] >= max(1, $primeira)) {
            $n = $segunda ? 2 : 1;
        } elseif ($segunda && $q['presentes'] >= max(1, $segundaMin)) {
            $n = 2;
        } else {
            throw new DomainException("Faltam presentes: há {$q['presentes']}, e ".($segunda ? "a segunda convocação pede {$segundaMin}" : "a primeira convocação pede {$primeira} de {$q['ativas']}")
                .(! $segunda && $assembleia->segunda_em !== null ? '. A segunda é às '.\Illuminate\Support\Carbon::parse($assembleia->segunda_em)->format('H:i') : '').'.');
        }
        $assembleia->forceFill(['instalada_em' => $agora, 'convocacao' => $n, 'aptos_congelados' => $q['ativas']])->save();

        return ['convocacao' => $n] + $q;
    }

    public function realizar(Assembleia $assembleia): void
    {
        if ($assembleia->situacao === 'cancelada') {
            throw new DomainException('Assembleia cancelada não pode ser registrada como realizada.');
        }
        if ($assembleia->situacao !== 'realizada') {
            $this->conferirVotos($assembleia, (array) $assembleia->deliberacoes);
            $assembleia->forceFill(['situacao' => 'realizada', 'aptos_congelados' => $assembleia->aptos_congelados ?? $this->ativas($assembleia)->count()])->save();
        }
    }

    /**
     * Grava as deliberações (canvas AssocAssembleias): um item por linha da pauta, com votos a
     * favor, contra, abstenção e o resultado. Assembleia cancelada não recebe deliberação.
     *
     * @param list<array{item: string, favor?: ?int, contra?: ?int, abstencao?: ?int, resultado?: ?string}> $itens
     */
    public function salvarDeliberacoes(Assembleia $assembleia, array $itens): void
    {
        if ($assembleia->situacao === 'cancelada') {
            throw new DomainException('Assembleia cancelada não recebe deliberação.');
        }
        $limpo = array_values(array_map(static fn (array $i) => [
            'item' => trim((string) $i['item']),
            'favor' => max(0, (int) ($i['favor'] ?? 0)),
            'contra' => max(0, (int) ($i['contra'] ?? 0)),
            'abstencao' => max(0, (int) ($i['abstencao'] ?? 0)),
            'resultado' => in_array($i['resultado'] ?? 'pendente', Assembleia::RESULTADOS, true) ? (string) ($i['resultado'] ?? 'pendente') : 'pendente',
        ], array_filter($itens, static fn ($i) => trim($i['item']) !== '')));
        $this->conferirVotos($assembleia, $limpo);
        $assembleia->forceFill(['deliberacoes' => $limpo])->save();
    }

    /** Itens da pauta: uma linha por item, sem a numeração que a pessoa digitou. */
    public static function itensDaPauta(string $pauta): array
    {
        return array_values(array_filter(array_map(
            static fn ($l) => trim((string) preg_replace('/^\s*\d+[\.\)\-]\s*/', '', $l)),
            preg_split('/\r?\n/', $pauta) ?: []
        ), static fn ($l) => $l !== ''));
    }

    /** Quantas associadas disseram "Vou participar" no portal. */
    public function confirmacoes(Assembleia $assembleia): int
    {
        return \Modules\Associacoes\Entities\ConfirmacaoAssembleia::query()->where('business_id', (int) $assembleia->business_id)
            ->where('assembleia_id', (int) $assembleia->id)->count();
    }

    public function cancelar(Assembleia $assembleia): void
    {
        if ($assembleia->situacao === 'realizada') {
            throw new DomainException('Assembleia já realizada não se cancela.');
        }
        $assembleia->forceFill(['situacao' => 'cancelada'])->save();
    }
    /**
     * Gera a ata em PDF e guarda como documento da associação (tipo `ata_assembleia`). Só para
     * assembleia realizada. Se já havia ata, a anterior sai da lista com motivo.
     */
    public function gerarAta(Assembleia $assembleia, User $autor): DocumentoAssociacao
    {
        if ($assembleia->situacao !== 'realizada') {
            throw new DomainException('Registre a assembleia como realizada antes de gerar a ata.');
        }
        /** @var Associacao $associacao */
        $associacao = Associacao::query()->where('business_id', (int) $assembleia->business_id)->findOrFail((int) $assembleia->associacao_id);
        $lista = $this->listaDePresenca($assembleia, $autor);
        $presentes = array_values(array_filter($lista, static fn (array $a) => $a['presente']));

        $pdf = Pdf::loadView('associacoes::pdf.ata-assembleia', [
            'associacao' => $associacao,
            'assembleia' => $assembleia,
            'tipo' => $assembleia->tipo === 'extraordinaria' ? 'Extraordinária' : 'Ordinária',
            'quando' => $assembleia->data->format('d/m/Y \à\s H:i'),
            'edital' => $assembleia->edital_publicado_em?->format('d/m/Y'),
            'quorum' => $this->quorum($assembleia),
            'presentes' => $presentes,
            'deliberacoes' => $assembleia->deliberacoes ?: array_map(static fn ($i) => ['item' => $i, 'favor' => null, 'contra' => null, 'abstencao' => null, 'resultado' => 'pendente'], self::itensDaPauta((string) $assembleia->pauta)),
            'diretoria' => is_array($associacao->diretoria) ? $associacao->diretoria : [],
            'emitido' => Carbon::now()->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait')->output();

        $tmp = tempnam(sys_get_temp_dir(), 'ata');
        file_put_contents($tmp, $pdf);
        $arquivo = new UploadedFile($tmp, 'ata-assembleia-'.$assembleia->id.'.pdf', 'application/pdf', null, true);

        try {
            return DB::transaction(function () use ($assembleia, $associacao, $arquivo, $autor) {
                if ($assembleia->ata_documento_id !== null) {
                    $anterior = DocumentoAssociacao::query()->where('business_id', (int) $assembleia->business_id)->find((int) $assembleia->ata_documento_id);
                    if ($anterior !== null) {
                        $this->documentos->tirar($anterior, $autor, 'Substituída por uma ata gerada de novo.');
                    }
                }
                $doc = $this->documentos->anexar($associacao, [
                    'tipo' => 'ata_assembleia',
                    'descricao' => sprintf('Ata da assembleia %s de %s', $assembleia->tipo === 'extraordinaria' ? 'extraordinária' : 'ordinária', $assembleia->data->format('d/m/Y')),
                ], $arquivo, (int) $autor->id);
                $assembleia->forceFill(['ata_documento_id' => (int) $doc->id])->save();

                return $doc;
            });
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * Associadas ativas da associação, com presença e nome conforme quem olha (D5).
     *
     * @return list<array{contact_id: int, associada_id: int, nome: string, nome_visivel: bool, presente: bool}>
     */
    public function listaDePresenca(Assembleia $assembleia, User $quem): array
    {
        $ativas = $this->ativas($assembleia)->load('contato:id,name');
        $presentes = PresencaAssembleia::query()->where('business_id', (int) $assembleia->business_id)
            ->where('assembleia_id', (int) $assembleia->id)->pluck('contact_id')->map('intval')->all();
        $veTodos = $this->veTodosOsNomes($quem, (int) $assembleia->business_id, (int) $assembleia->associacao_id);

        return $ativas->map(function (Associada $a) use ($presentes, $veTodos) {
            $visivel = $veTodos;

            return [
                'contact_id' => (int) $a->contact_id,
                'associada_id' => (int) $a->id,
                'nome' => $visivel ? (string) $a->contato?->getAttribute('name') : 'Associada nº '.$a->id.' (nome reservado)',
                'nome_visivel' => $visivel,
                'presente' => in_array((int) $a->contact_id, $presentes, true),
            ];
        })->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /**
     * Na empresa da associação (cada associação é uma empresa — ADR 0470 D0) todos veem os nomes:
     * a empresa é a controladora. Na empresa da plataforma (ADR 0469, legado com várias fichas),
     * só quem representa a associação.
     */
    private function veTodosOsNomes(User $quem, int $businessId, int $associacaoId): bool
    {
        if (! $this->acesso->ehEmpresaDaPlataforma($businessId)) {
            return true;
        }

        return Representante::query()->where('business_id', $businessId)
            ->where('associacao_id', $associacaoId)->where('user_id', (int) $quem->id)->exists();
    }


    /**
     * Quem conta no quórum. Antes de realizada, as ativas de hoje; depois, quem era associada no dia
     * da assembleia, para o quórum da ata não mudar quando alguém entra ou sai mais tarde.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Associada>
     */
    private function ativas(Assembleia $assembleia)
    {
        $dia = $assembleia->data->toDateString();

        return Associada::query()->where('business_id', (int) $assembleia->business_id)
            ->where('associacao_id', (int) $assembleia->associacao_id)
            ->when(
                $assembleia->situacao === 'realizada',
                fn ($q) => $q->where(fn ($w) => $w->whereNull('entrou_em')->orWhereDate('entrou_em', '<=', $dia)
                    ->orWhereIn('contact_id', PresencaAssembleia::query()->where('business_id', (int) $assembleia->business_id)
                        ->where('assembleia_id', (int) $assembleia->id)->select('contact_id')))
                    ->where(fn ($w) => $w->where('situacao', 'ativa')->orWhereDate('desligada_em', '>', $dia)),
                fn ($q) => $q->where('situacao', 'ativa'),
            )
            ->get(['id', 'contact_id', 'associacao_id', 'business_id']);
    }
}