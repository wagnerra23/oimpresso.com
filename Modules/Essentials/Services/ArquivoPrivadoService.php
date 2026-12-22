<?php

namespace Modules\Essentials\Services;

use App\Media;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Arquivos do Essentials fora do webroot (auditoria Essentials 2026-12-22, A5).
 *
 * Documentos de funcionário e anexos de tarefa iam para o disco `local`, cuja raiz é
 * `public/uploads` — o servidor web entrega o arquivo por URL, sem login e sem a checagem
 * de dono das rotas de download. Os uploads NOVOS vão para o disco `essentials_privado`
 * (`storage/app/essentials-privado`) e só saem pelas rotas que conferem o acesso.
 *
 * Leitura com fallback: o arquivo antigo, que ficou em `public/uploads`, continua sendo
 * achado no disco `local`. Mover os antigos é decisão do [W]; a raiz do `local` é do núcleo
 * e não muda aqui.
 *
 * Pastas: `documents` (Documentos e memos) e `media` (anexos de tarefa), as mesmas do legado.
 */
class ArquivoPrivadoService
{
    public const DISCO = 'essentials_privado';

    /** Disco legado (raiz public/uploads) — só leitura e remoção dos arquivos antigos. */
    public const DISCO_LEGADO = 'local';

    /** Grava o upload em `<pasta>/<prefixo>_<nome seguro>` no disco privado; null se recusado. */
    public function guardar(UploadedFile $arquivo, string $pasta, string $prefixo): ?string
    {
        // A extensão decide (o MIME vem do navegador) — mesma regra do Util::uploadFile.
        $nomeSeguro = Media::nomeDeArquivoSeguro($arquivo->getClientOriginalName());
        if ($nomeSeguro === null || ! $arquivo->isValid()) {
            return null;
        }
        if ($arquivo->getSize() > config('constants.document_size_limit')) {
            return null;
        }

        $nome = $prefixo.'_'.$nomeSeguro;

        return $arquivo->storeAs($pasta, $nome, self::DISCO) ? $nome : null;
    }

    /** O disco onde o arquivo está: o privado primeiro, depois o legado. Null se sumiu. */
    public function discoCom(string $pasta, string $nome): ?Filesystem
    {
        if (! $this->nomeValido($nome)) {
            return null;
        }
        foreach ([self::DISCO, self::DISCO_LEGADO] as $disco) {
            $fs = Storage::disk($disco);
            if ($fs->exists($pasta.'/'.$nome)) {
                return $fs;
            }
        }

        return null;
    }

    /** Remove o arquivo de onde ele estiver (privado e legado). */
    public function apagar(string $pasta, string $nome): void
    {
        if (! $this->nomeValido($nome)) {
            return;
        }
        foreach ([self::DISCO, self::DISCO_LEGADO] as $disco) {
            Storage::disk($disco)->delete($pasta.'/'.$nome);
        }
    }

    /** Nome sem barra nem `..`: nunca sai da pasta. */
    public function nomeValido(string $nome): bool
    {
        return $nome !== '' && ! str_contains($nome, '/') && ! str_contains($nome, '\\') && ! str_contains($nome, '..');
    }
}
