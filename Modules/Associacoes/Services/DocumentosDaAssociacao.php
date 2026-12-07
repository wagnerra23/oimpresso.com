<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Arquivos\Entities\Arquivo;
use Modules\Arquivos\Services\ArquivosService;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\DocumentoAssociacao;

/**
 * Documentos da associação (US-ASSOC-002 · ADR 0451 D3/D7): estatuto, ata da diretoria,
 * certidão e outros.
 *
 * O arquivo vai para o `Modules/Arquivos` (ADR 0123) ligado à linha do documento, no idioma do
 * Fisio (`DocumentosDoPaciente`). A empresa vem da ASSOCIAÇÃO (dona conferida antes), nunca do
 * corpo do request. Documento não se apaga: `tirar()` grava quando, quem e o motivo.
 *
 * Ata da diretoria enviada fecha a pendência de diretoria (D7) via {@see PendenciaDiretoria}.
 *
 * Motor de documentos (US-ASSOC-007 · ADR 0463 D3): situação enviado → em_conferencia → aceito |
 * recusado (recusa com motivo visível a quem enviou), hash do arquivo, versão nova que substitui sem
 * apagar, trilha de quem abriu e aviso 30 dias antes de vencer. Tipo sensível (laudo, exame, receita)
 * é recusado aqui: ele vai para o núcleo do paciente ({@see CatalogoDeDocumentos}).
 */
final class DocumentosDaAssociacao
{
    public const MIMES = [
        'image/jpeg' => 'foto',
        'image/png' => 'foto',
        'image/webp' => 'foto',
        'application/pdf' => 'pdf',
    ];

    public const MAX_KB = 10240;

    public const DIAS_AVISO = 30;

    public const MSG_SENSIVEL = 'Laudo, exame e receita são dado de saúde e não ficam na associação. Envie pelo app de saúde da pessoa (núcleo do paciente): lá ela guarda e escolhe quem vê.';

    public function __construct(private ArquivosService $arquivos, private PendenciaDiretoria $pendencia) {}

    /** @return array<string, mixed> */
    public static function regras(): array
    {
        return [
            'arquivo' => ['bail', 'required', 'file', 'mimes:jpg,jpeg,png,webp,pdf',
                'mimetypes:'.implode(',', array_keys(self::MIMES)), 'max:'.self::MAX_KB],
            'tipo' => ['bail', 'required', 'string', self::regraSensivel(), Rule::in(DocumentoAssociacao::TIPOS)],
            'descricao' => ['nullable', 'string', 'max:191'],
            'validade' => ['nullable', 'date'],
            'substitui_id' => ['nullable', 'integer'],
        ];
    }

    /** Tipo sensível é recusado na associação (vai para o núcleo do paciente, ADR 0463 D3). */
    public static function regraSensivel(): \Closure
    {
        return static function (string $atributo, mixed $valor, \Closure $falha): void {
            if (is_string($valor) && CatalogoDeDocumentos::sensivel($valor)) {
                $falha(self::MSG_SENSIVEL);
            }
        };
    }

    /** @return array<string, string> */
    public static function mensagens(): array
    {
        return [
            'arquivo.required' => 'Escolha um PDF ou uma foto do documento.',
            'arquivo.mimes' => 'Use PDF, ou foto JPG, PNG ou WebP.',
            'arquivo.mimetypes' => 'Use PDF, ou foto JPG, PNG ou WebP.',
            'arquivo.max' => 'O arquivo passa de 10 MB.',
            'tipo.required' => 'Escolha o tipo do documento.',
            'tipo.in' => 'Escolha o tipo do documento.',
        ];
    }

    /**
     * @param array{tipo: string, descricao?: ?string, validade?: ?string, substitui_id?: ?int} $dados
     *
     * `$autor` null = enviado pela associada (link + PIN), que vai em `$associada`.
     */
    public function anexar(Associacao $associacao, array $dados, UploadedFile $arquivo, ?int $autor, ?Associada $associada = null): DocumentoAssociacao
    {
        if (CatalogoDeDocumentos::sensivel((string) $dados['tipo'])) {
            throw new \InvalidArgumentException(self::MSG_SENSIVEL);
        }

        return DB::transaction(function () use ($associacao, $dados, $arquivo, $autor, $associada) {
            $biz = (int) $associacao->business_id;
            $motor = Schema::hasColumn('assoc_documentos', 'situacao');
            $anterior = null;
            if ($motor && ! empty($dados['substitui_id'])) {
                // Só a versão da MESMA associação e empresa, ainda na lista e não substituída.
                $anterior = DocumentoAssociacao::withoutGlobalScopes() // SUPERADMIN: filtro de empresa e associação explícito.
                    ->where('business_id', $biz)->where('associacao_id', (int) $associacao->id)
                    ->whereKey((int) $dados['substitui_id'])->whereNull('removido_em')->whereNull('substituido_em')
                    ->when($associada !== null, fn ($q) => $q->where('associada_id', (int) $associada->id))
                    ->first();
            }
            $campos = [
                'business_id' => $biz,
                'associacao_id' => (int) $associacao->id,
                'tipo' => $dados['tipo'],
                'descricao' => isset($dados['descricao']) && trim((string) $dados['descricao']) !== '' ? trim((string) $dados['descricao']) : null,
                'validade' => $dados['validade'] ?? null,
                'enviado_em' => now(),
                'enviado_por' => $autor,
            ];
            if ($motor) {
                $campos += [
                    'situacao' => 'enviado',
                    'hash_sha256' => hash_file('sha256', (string) $arquivo->getRealPath()) ?: null,
                    'associada_id' => $associada?->id,
                    'substitui_id' => $anterior?->id,
                ];
            }
            $doc = new DocumentoAssociacao;
            $doc->forceFill($campos)->save();
            $anterior?->forceFill(['substituido_em' => now()])->save();
            $salvo = $this->arquivos->attachNoNegocio($doc, $arquivo, $biz);
            $doc->forceFill(['arquivo_id' => (int) $salvo->id])->save();

            if ($doc->tipo === 'ata_diretoria') {
                $this->pendencia->ataRecebida($associacao, Carbon::today());
            }

            return $doc;
        });
    }

    /** Tira da lista sem apagar. Já tirado: não muda quem nem quando (devolve false). */
    public function tirar(DocumentoAssociacao $doc, User $autor, string $motivo): bool
    {
        if ($doc->removido_em !== null) {
            return false;
        }
        $doc->forceFill(['removido_em' => now(), 'removido_por' => (int) $autor->id, 'removido_motivo' => $motivo])->save();

        return true;
    }

    /** O arquivo do documento, filtrado pela empresa do documento além do escopo do Arquivo. */
    public function arquivo(DocumentoAssociacao $doc): ?Arquivo
    {
        if ($doc->arquivo_id === null) {
            return null;
        }
        /** @var ?Arquivo $a */
        $a = Arquivo::withoutGlobalScope('business_id') // SUPERADMIN: filtro de empresa explícito abaixo.
            ->whereKey((int) $doc->arquivo_id)
            ->where('business_id', (int) $doc->business_id)
            ->where('arquivable_type', DocumentoAssociacao::class)
            ->where('arquivable_id', (int) $doc->id)
            ->first();

        return ($a !== null && isset(self::MIMES[(string) $a->mime_type]) && $a->temConteudo()) ? $a : null;
    }

    /**
     * Conferência pela associação (US-ASSOC-007): enviado → em_conferencia → aceito | recusado.
     * Recusa exige motivo, que a pessoa que enviou vê. Devolve false se a transição não vale.
     */
    public function conferir(DocumentoAssociacao $doc, string $acao, int $autor, ?string $motivo = null): bool
    {
        $atual = (string) ($doc->situacao ?? 'enviado');
        $validas = ['em_conferencia' => ['enviado'], 'aceito' => ['enviado', 'em_conferencia'], 'recusado' => ['enviado', 'em_conferencia']];
        if (! isset($validas[$acao]) || ! in_array($atual, $validas[$acao], true)) {
            return false;
        }
        if ($acao === 'recusado' && trim((string) $motivo) === '') {
            throw new \InvalidArgumentException('Diga o motivo da recusa: quem enviou vai ver.');
        }
        $doc->forceFill([
            'situacao' => $acao,
            'conferido_por' => $autor,
            'conferido_em' => now(),
            'recusa_motivo' => $acao === 'recusado' ? trim((string) $motivo) : null,
        ])->save();

        return true;
    }

    /**
     * Fila de conferência (US-ASSOC-007): o que as associadas enviaram pelo link + PIN e ainda espera
     * a associação. Só nome de quem enviou e o tipo; nada de dado sensível (não entra aqui).
     *
     * @return list<array<string, mixed>>
     */
    public function aConferir(Associacao $associacao): array
    {
        if (! Schema::hasColumn('assoc_documentos', 'situacao')) {
            return [];
        }
        $tipos = CatalogoDeDocumentos::tipos();

        return DB::table('assoc_documentos as d')
            ->join('assoc_associadas as a', function ($j) {
                $j->on('a.id', '=', 'd.associada_id')->on('a.business_id', '=', 'd.business_id');
            })
            ->leftJoin('contacts as c', function ($j) {
                $j->on('c.id', '=', 'a.contact_id')->on('c.business_id', '=', 'a.business_id');
            })
            ->where('d.business_id', (int) $associacao->business_id)
            ->where('d.associacao_id', (int) $associacao->id)
            ->whereNull('d.removido_em')->whereNull('d.substituido_em')
            ->whereIn('d.situacao', ['enviado', 'em_conferencia'])
            ->orderBy('d.enviado_em')
            ->get(['d.id', 'd.tipo', 'd.situacao', 'd.enviado_em', 'd.substitui_id', 'a.id as associada_id', 'c.name as nome'])
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'tipo' => (string) $r->tipo,
                'nome_tipo' => $tipos[$r->tipo]['nome'] ?? (string) $r->tipo,
                'situacao' => (string) $r->situacao,
                'enviado_em' => substr((string) $r->enviado_em, 0, 10),
                'versao_nova' => $r->substitui_id !== null,
                'associada_id' => (int) $r->associada_id,
                'associada' => (string) $r->nome,
                'url' => "/associacoes/documentos/{$r->id}/arquivo",
            ])->values()->all();
    }

    /** Trilha de quem abriu (US-ASSOC-007): usuário da associação ou a associada. */
    public function registrarVista(DocumentoAssociacao $doc, ?int $userId, ?int $associadaId = null): void
    {
        if (! Schema::hasTable('assoc_documento_vistas')) {
            return;
        }
        DB::table('assoc_documento_vistas')->insert([
            'business_id' => (int) $doc->business_id,
            'documento_id' => (int) $doc->id,
            'user_id' => $userId,
            'associada_id' => $associadaId,
            'visto_em' => now(),
        ]);
    }

    /**
     * Documentos que vencem em até 30 dias (ou já venceram), na lista e não substituídos nem recusados.
     * É o aviso da associação (US-ASSOC-007).
     *
     * @return list<array{id: int, tipo: string, nome: string, validade: string, dias: int}>
     */
    public function avisosDeVencimento(Associacao $associacao, ?Carbon $hoje = null): array
    {
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        $tipos = CatalogoDeDocumentos::tipos();
        $q = DocumentoAssociacao::withoutGlobalScopes() // SUPERADMIN: empresa e associação explícitas.
            ->where('business_id', (int) $associacao->business_id)
            ->where('associacao_id', (int) $associacao->id)
            ->whereNull('removido_em')->whereNotNull('validade')
            ->whereDate('validade', '<=', $hoje->copy()->addDays(self::DIAS_AVISO)->toDateString());
        if (Schema::hasColumn('assoc_documentos', 'situacao')) {
            $q->whereNull('substituido_em')->where('situacao', '!=', 'recusado');
        }

        return $q->orderBy('validade')->get()->map(fn (DocumentoAssociacao $d) => [
            'id' => (int) $d->id,
            'tipo' => (string) $d->tipo,
            'nome' => $tipos[$d->tipo]['nome'] ?? (string) $d->tipo,
            'validade' => $d->validade->toDateString(),
            'dias' => (int) $hoje->diffInDays($d->validade, false),
        ])->values()->all();
    }

    /**
     * O que a ficha recebe: documentos na lista, sem caminho de disco nem nome de arquivo.
     *
     * @return list<array<string, mixed>>
     */
    public function daFicha(Associacao $associacao): array
    {
        $motor = Schema::hasColumn('assoc_documentos', 'situacao');
        $vistas = $motor && Schema::hasTable('assoc_documento_vistas')
            ? DB::table('assoc_documento_vistas')->where('business_id', (int) $associacao->business_id)->selectRaw('documento_id, count(*) as n')->groupBy('documento_id')->pluck('n', 'documento_id')->all()
            : [];
        $hoje = Carbon::today();

        return DocumentoAssociacao::query()
            ->where('associacao_id', (int) $associacao->id)
            ->whereNull('removido_em')
            // Documento da associada (link + PIN) é dela: aparece na fila de conferência e na ficha dela.
            ->when($motor, fn ($q) => $q->whereNull('substituido_em')->whereNull('associada_id'))
            ->orderByDesc('enviado_em')->orderByDesc('id')
            ->get()
            ->map(fn (DocumentoAssociacao $d) => [
                'situacao' => (string) ($d->situacao ?? 'aceito'),
                'recusa_motivo' => $d->recusa_motivo,
                'pela_associada' => $d->associada_id !== null,
                'substitui_id' => $d->substitui_id !== null ? (int) $d->substitui_id : null,
                'vence_em_30' => $d->validade !== null && $d->validade->lte($hoje->copy()->addDays(self::DIAS_AVISO)),
                'vistas' => (int) ($vistas[$d->id] ?? 0),
                'id' => (int) $d->id,
                'tipo' => $d->tipo,
                'descricao' => $d->descricao,
                'validade' => $d->validade?->toDateString(),
                'vencido' => $d->validade !== null && $d->validade->lt(Carbon::today()),
                'enviado_em' => $d->enviado_em->toDateString(),
                'url' => "/associacoes/documentos/{$d->id}/arquivo",
            ])->values()->all();
    }
}
