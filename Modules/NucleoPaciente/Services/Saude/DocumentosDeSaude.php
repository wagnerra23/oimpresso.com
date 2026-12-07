<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Saude;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Arquivos\Entities\Arquivo;
use Modules\Arquivos\Services\ArquivosService;
use Modules\Arquivos\Services\VaultEncryptionService;
use Modules\NucleoPaciente\Entities\DocumentoDeSaude;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Documentos de saúde que a pessoa guarda pelo app (US-ASSOC-041 e 042 · UC-AMB-41 e 44).
 *
 * Um toque: foto (ou PDF) + o tipo. Foto nova de um documento que já está guardado é uma linha nova
 * que aponta a anterior: nada é substituído nem apagado. O arquivo vai para o Modules/Arquivos com a
 * empresa do PACIENTE (do token), nunca do request. A tela recebe só a rota que serve o arquivo
 * conferindo dono e empresa, nunca o caminho em disco.
 *
 * Resultado de exame: o que a pessoa digitou (nome, valor, unidade), marcado "digitado por você". O app
 * não guarda nem mostra faixa de referência e não diz se está alto ou baixo (ADR 0450).
 *
 * Rota pública, sem sessão: toda leitura filtra o business e o paciente do token (ADR 0093).
 */
class DocumentosDeSaude
{
    /** Tipos de arquivo aceitos. Lista fechada; quem decide é o servidor. */
    public const MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public function __construct(private readonly ArquivosService $arquivos) {}

    /** @return array<string, mixed> */
    public static function regras(): array
    {
        return [
            'arquivo' => ['bail', 'required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'mimetypes:'.implode(',', self::MIMES),
                'max:'.(int) config('nucleopaciente.saude.documento_max_kb', 10240)],
            'tipo' => ['required', 'string', Rule::in(array_keys(DocumentoDeSaude::TIPOS))],
            'anterior_id' => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public static function mensagens(): array
    {
        return [
            'arquivo.required' => 'Tire a foto ou escolha o arquivo.',
            'arquivo.mimes' => 'Use foto JPG, PNG ou WebP, ou PDF.',
            'arquivo.mimetypes' => 'Use foto JPG, PNG ou WebP, ou PDF.',
            'arquivo.max' => 'O arquivo é grande demais.',
            'tipo.required' => 'Escolha o tipo do documento.',
            'tipo.in' => 'Escolha o tipo do documento.',
        ];
    }

    /** Documento da pessoa (do business e do paciente do token), ou null. */
    public function daPessoa(Paciente $paciente, int $id): ?DocumentoDeSaude
    {
        return DocumentoDeSaude::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business e pelo paciente do token.
            ->where('business_id', (int) $paciente->business_id)
            ->where('paciente_id', (int) $paciente->id)
            ->whereKey($id)
            ->first();
    }

    /**
     * Guarda a foto. Com `anterior`, a foto nova se soma ao mesmo documento e a anterior continua.
     */
    public function guardar(Paciente $paciente, string $tipo, UploadedFile $arquivo, ?DocumentoDeSaude $anterior = null): DocumentoDeSaude
    {
        return DB::transaction(function () use ($paciente, $tipo, $arquivo, $anterior) {
            $doc = DocumentoDeSaude::withoutGlobalScopes() // SUPERADMIN: grava na empresa do PRÓPRIO paciente (rota pública, sem sessão).
                ->create([
                    'business_id' => (int) $paciente->business_id,
                    'paciente_id' => (int) $paciente->id,
                    'tipo' => $anterior?->tipo ?? $tipo,
                    'anterior_id' => $anterior?->id,
                ]);
            $this->arquivos->attachNoNegocio($doc, $arquivo, (int) $paciente->business_id);

            return $doc;
        });
    }

    /**
     * Resultado digitado pela pessoa ao lado da foto do exame. Só exame; uma vez (corrigir é outro caso).
     *
     * @return bool false quando não é exame ou já foi digitado
     */
    public function digitarExame(DocumentoDeSaude $doc, string $nome, string $valor, ?string $unidade): bool
    {
        if ($doc->tipo !== 'exame' || $doc->exame_digitado_em !== null) {
            return false;
        }
        $doc->forceFill([
            'exame_nome' => trim($nome),
            'exame_valor' => trim($valor),
            'exame_unidade' => $unidade !== null && trim($unidade) !== '' ? trim($unidade) : null,
            'exame_digitado_em' => now(),
        ])->save();

        return true;
    }

    /**
     * A lista da tela: cada documento com a foto mais nova em cima e as anteriores guardadas embaixo.
     *
     * @return list<array<string, mixed>>
     */
    public function lista(Paciente $paciente, string $token): array
    {
        $todos = DocumentoDeSaude::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pelo business e pelo paciente do token.
            ->where('business_id', (int) $paciente->business_id)
            ->where('paciente_id', (int) $paciente->id)
            ->orderByDesc('id')
            ->get()
            ->keyBy('id');
        $substituidos = $todos->pluck('anterior_id')->filter()->map('intval')->all();

        $out = [];
        foreach ($todos as $doc) {
            if (in_array((int) $doc->id, $substituidos, true)) {
                continue; // aparece dentro do documento mais novo, como foto anterior
            }
            $anteriores = [];
            $atual = $doc;
            while ($atual->anterior_id !== null && isset($todos[$atual->anterior_id])) {
                $atual = $todos[$atual->anterior_id];
                $anteriores[] = ['id' => (int) $atual->id, 'guardado_em' => $atual->created_at->toIso8601String(), 'url' => $this->url($token, $atual)];
            }
            $out[] = $this->linha($doc, $token) + ['anteriores' => $anteriores];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function linha(DocumentoDeSaude $doc, string $token): array
    {
        return [
            'id' => (int) $doc->id,
            'tipo' => $doc->tipo,
            'rotulo' => DocumentoDeSaude::TIPOS[$doc->tipo] ?? 'Documento',
            'guardado_em' => $doc->created_at->toIso8601String(),
            'url' => $this->url($token, $doc),
            'exame' => $doc->exame_digitado_em === null ? null : [
                'nome' => $doc->exame_nome,
                'valor' => $doc->exame_valor,
                'unidade' => $doc->exame_unidade,
                'digitado_por_voce' => true,
            ],
        ];
    }

    /** Arquivo mais recente ligado ao documento, na empresa dele. */
    public function arquivo(DocumentoDeSaude $doc): ?Arquivo
    {
        /** @var ?Arquivo $a */
        $a = Arquivo::withoutGlobalScope('business_id') // SUPERADMIN: o filtro de empresa é explícito abaixo (rota pública).
            ->where('arquivable_type', DocumentoDeSaude::class)
            ->where('arquivable_id', $doc->id)
            ->where('business_id', (int) $doc->business_id)
            ->orderByDesc('id')
            ->first();

        return $a !== null && in_array((string) $a->mime_type, self::MIMES, true) && $a->temConteudo() ? $a : null;
    }

    /** @return array{bytes: string, mime: string}|null */
    public function conteudo(DocumentoDeSaude $doc): ?array
    {
        $a = $this->arquivo($doc);
        if ($a === null) {
            return null;
        }
        $disco = (string) ($a->disk ?: config('arquivos.disk_default', 'local'));
        if (! Storage::disk($disco)->exists((string) $a->storage_path)) {
            return null;
        }
        $bytes = $a->encrypted
            ? app(VaultEncryptionService::class)->getDecrypted($disco, (string) $a->storage_path)
            : Storage::disk($disco)->get((string) $a->storage_path);

        return $bytes === null ? null : ['bytes' => $bytes, 'mime' => (string) $a->mime_type];
    }

    private function url(string $token, DocumentoDeSaude $doc): string
    {
        return route('nucleopaciente.app.saude.documentos.arquivo', ['token' => $token, 'documento' => $doc->id]);
    }
}
