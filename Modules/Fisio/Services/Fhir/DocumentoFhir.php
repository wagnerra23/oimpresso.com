<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Fhir;

use App\Casts\CifradoEmRepouso;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Arquivos\Entities\Arquivo;
use Modules\Arquivos\Services\VaultEncryptionService;
use Modules\Fisio\Entities\DocumentoPaciente;
use Modules\Fisio\Entities\LaudoBiopsicossocial;
use Modules\Fisio\Services\DocumentosDoPaciente;
use Modules\Fisio\Services\ImpressoPdf;
use Modules\Fisio\Services\Laudo\LaudoBiopsicossocialDocumento;
use Modules\NucleoPaciente\Contracts\AdaptadorFhir;

/**
 * `DocumentReference` do Fisio (ADR 0459 D4 · US-NP-010), de duas fontes:
 * - exames, receitas e atestados do prontuário (`fisio_patient_documents`, US-FISIO-063): só os que estão no
 *   prontuário e não saíram da lista; envio do portal ainda pendente ou recusado não entra. O arquivo vem do
 *   `Modules/Arquivos` com o mesmo filtro de empresa e de tipo da rota que o serve na ficha;
 * - laudo biopsicossocial finalizado e vigente (US-FISIO-060), no mesmo PDF que o paciente baixa no portal.
 *
 * O binário vai no pacote (`attachment.data`, base64) até `nucleopaciente.documento_max_kb`; acima disso o item
 * vai sem o binário, com o tamanho, e a descrição diz para pedir a cópia à clínica. Sem nome original do arquivo,
 * caminho de disco, quem anexou ou id interno. O id é tipo + data, com sufixo se repetir.
 * `registros()` lê banco e disco; `paraFhir()` é pura (contrato).
 */
final class DocumentoFhir implements AdaptadorFhir
{
    public function tipoRecurso(): string
    {
        return 'DocumentReference';
    }

    public function registros(int $businessId, int $pacienteId, ?DateTimeInterface $de, ?DateTimeInterface $ate): iterable
    {
        $limite = self::limiteBytes();
        $itens = [];

        $docs = DB::table('fisio_patient_documents')
            ->where('business_id', $businessId)->where('patient_id', $pacienteId)
            ->where('status', DocumentoPaciente::NO_PRONTUARIO)->whereNull('removed_at')
            ->orderByRaw('COALESCE(document_date, DATE(created_at))')->orderBy('id')
            ->get(['id', 'kind', 'document_date', 'note', 'created_at']);
        foreach ($docs as $d) {
            $data = $d->document_date !== null ? substr((string) $d->document_date, 0, 10) : substr((string) $d->created_at, 0, 10);
            if (! self::noPeriodo($data, $de, $ate)) {
                continue;
            }
            [$mime, $bytes, $tamanho] = self::arquivo($businessId, (int) $d->id);
            $itens[] = ['base' => 'documento-'.$d->kind.'-'.str_replace('-', '', $data), 'titulo' => DocumentoPaciente::TIPOS[$d->kind] ?? 'Documento',
                'data' => $data, 'descricao' => CifradoEmRepouso::abrir($d->note !== null ? (string) $d->note : null), 'mime' => $mime, 'bytes' => $bytes, 'tamanho' => $tamanho, 'limite' => $limite];
        }

        foreach (DiagnosticoFhir::laudosVigentes($businessId, $pacienteId, $de, $ate) as $l) {
            $data = substr((string) $l->finalizado_em, 0, 10);
            $itens[] = ['base' => 'laudo-biopsicossocial-'.str_replace('-', '', $data), 'titulo' => 'Laudo de avaliação biopsicossocial',
                'data' => $data, 'descricao' => null, 'mime' => 'application/pdf', 'bytes' => self::pdfDoLaudo($businessId, (int) $l->id), 'tamanho' => null, 'limite' => $limite];
        }

        $vistos = [];
        foreach ($itens as $i => $item) {
            $vistos[$item['base']] = ($vistos[$item['base']] ?? 0) + 1;
            $itens[$i]['id'] = $vistos[$item['base']] === 1 ? $item['base'] : $item['base'].'-'.$vistos[$item['base']];
        }

        return $itens;
    }

    public function paraFhir(mixed $registro): array
    {
        $bytes = $registro['bytes'];
        $tamanho = is_string($bytes) ? strlen($bytes) : (int) ($registro['tamanho'] ?? 0);
        $anexo = ['contentType' => $registro['mime'] ?? 'application/octet-stream', 'title' => $registro['titulo'], 'creation' => $registro['data']];
        $descricao = $registro['descricao'];
        if (is_string($bytes) && $tamanho <= (int) $registro['limite']) {
            $anexo += ['size' => $tamanho, 'data' => base64_encode($bytes)];
        } elseif ($tamanho > 0) {
            $anexo['size'] = $tamanho;
            $descricao = trim(($descricao ?? '').' Arquivo maior que o limite do pacote: peça a cópia à clínica.');
        } else {
            $descricao = trim(($descricao ?? '').' Arquivo indisponível: peça a cópia à clínica.');
        }

        $recurso = [
            'resourceType' => 'DocumentReference',
            'id' => $registro['id'],
            'status' => 'current',
            'type' => ['text' => $registro['titulo']],
            'subject' => ['reference' => 'Patient/'.PacienteFhir::ID],
            'content' => [['attachment' => $anexo]],
        ];

        return $descricao === null || $descricao === '' ? $recurso : $recurso + ['description' => $descricao];
    }

    /** Limite do binário no pacote — decisão aberta para [W] (SPEC US-NP-010 "[a conferir]"). */
    public static function limiteBytes(): int
    {
        return max(0, (int) config('nucleopaciente.documento_max_kb', 2048)) * 1024;
    }

    private static function noPeriodo(string $data, ?DateTimeInterface $de, ?DateTimeInterface $ate): bool
    {
        return ($de === null || $data >= $de->format('Y-m-d')) && ($ate === null || $data <= $ate->format('Y-m-d'));
    }

    /** @return array{0: ?string, 1: ?string, 2: ?int} tipo, conteúdo e tamanho gravado; nulos se não houver arquivo servível */
    private static function arquivo(int $businessId, int $documentoId): array
    {
        // SUPERADMIN: portal do paciente não tem sessão; a empresa vem do token e é filtrada aqui.
        $a = Arquivo::withoutGlobalScopes(['business_id'])
            ->where('arquivable_type', DocumentoPaciente::class)->where('arquivable_id', $documentoId)
            ->where('business_id', $businessId)
            ->orderByDesc('id')->first(['disk', 'storage_path', 'mime_type', 'size_bytes', 'encrypted']);
        if ($a === null || ! isset(DocumentosDoPaciente::MIMES[(string) $a->mime_type]) || trim((string) $a->storage_path) === '') {
            return [null, null, null];
        }
        // Acima do limite não lê o disco: o item vai só com o tamanho gravado.
        if ((int) $a->size_bytes > self::limiteBytes()) {
            return [(string) $a->mime_type, null, (int) $a->size_bytes];
        }
        $disco = (string) ($a->disk ?: config('arquivos.disk_default', 'local'));
        $conteudo = $a->encrypted
            ? app(VaultEncryptionService::class)->getDecrypted($disco, (string) $a->storage_path)
            : (Storage::disk($disco)->exists((string) $a->storage_path) ? Storage::disk($disco)->get((string) $a->storage_path) : null);

        return [(string) $a->mime_type, is_string($conteudo) ? $conteudo : null, null];
    }

    private static function pdfDoLaudo(int $businessId, int $laudoId): string
    {
        $laudo = LaudoBiopsicossocial::withoutGlobalScopes() // SUPERADMIN: portal sem sessão; filtra pela empresa do paciente.
            ->where('business_id', $businessId)->with('patient')->findOrFail($laudoId);

        return (string) app(ImpressoPdf::class)->gerar('fisio::pdf.laudo-biopsicossocial', app(LaudoBiopsicossocialDocumento::class)->montar($laudo, $businessId))->output();
    }
}
