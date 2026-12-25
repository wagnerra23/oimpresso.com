<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Media;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * A arte e as fotos da OS (US-COMVIS-020 e 082): o cliente aceita o orçamento e só depois manda a arte, ou manda outra.
 *
 * Mesmo lugar e mesmas regras do arquivo do orçamento (`media` do core). A OS nasce apontando para os MESMOS arquivos em
 * disco, então tirar daqui só apaga o arquivo quando ninguém mais aponta para ele. Mexer na arte já aprovada, na etapa Arte,
 * pede nova aprovação; na produção, só quando sai um arquivo que o cliente já tinha aprovado; depois dela fica só o registro. Tier 0 (ADR 0093): `media` não tem escopo, tudo filtra o `$businessId`.
 */
final class ArquivosDaOs
{
    /** @param list<UploadedFile> $arquivos @param int|null $troca o arquivo que estes substituem */
    public function anexar(int $businessId, int $osId, array $arquivos, ?int $userId, ?int $troca = null): void
    {
        $apagar = DB::transaction(function () use ($businessId, $osId, $arquivos, $userId, $troca) {
            $os = $this->aberta($businessId, $osId);
            $antigo = $troca === null ? null : $this->arquivo($businessId, $osId, $troca);
            $nomes = [];
            foreach ($arquivos as $arquivo) {
                $nome = Media::uploadFile($arquivo, (int) config('comunicacao-visual.arte_max_mb', 50) * 1024 * 1024) ?? throw new \DomainException('Não consegui gravar '.$arquivo->getClientOriginalName().'. Confira o nome e o tamanho.');
                $nomes[] = Media::create(['business_id' => $businessId, 'file_name' => $nome, 'uploaded_by' => $userId, 'model_type' => Os::class, 'model_id' => $osId])->display_name;
            }
            $this->mudou($os, $antigo === null ? 'Entrou '.implode(', ', $nomes) : "Saiu {$antigo->display_name}, entrou ".implode(', ', $nomes), $userId, $antigo);

            return $antigo === null ? null : $this->tirar($antigo);
        });
        $apagar && Storage::delete($apagar);
    }

    public function remover(int $businessId, int $osId, int $id, ?int $userId): void
    {
        $apagar = DB::transaction(function () use ($businessId, $osId, $id, $userId) {
            $os = $this->aberta($businessId, $osId);
            $m = $this->arquivo($businessId, $osId, $id);
            $this->mudou($os, "Saiu {$m->display_name}", $userId, $m);

            return $this->tirar($m);
        });
        $apagar && Storage::delete($apagar);
    }

    /** @return list<string> */
    public function nomes(int $businessId, int $osId): array
    {
        return $this->daOs($businessId, $osId)->get()->map(fn (Media $m) => (string) $m->display_name)->all();
    }

    /** A conferência de cada arquivo contra as medidas das peças. @return array<int, array{situacao: string, avisos: list<string>, graves: list<string>}> por id do arquivo */
    public function conferidos(int $businessId, int $osId): array
    {
        $pecas = DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $osId)->orderBy('ordem')->get(['descricao', 'largura_m', 'altura_m'])
            ->map(fn ($i) => ['descricao' => (string) $i->descricao, 'largura_m' => (float) $i->largura_m, 'altura_m' => (float) $i->altura_m])->all();

        return $this->daOs($businessId, $osId)->get()->mapWithKeys(fn (Media $m) => [(int) $m->id => ConferenciaDoArquivo::conferir(Storage::path('media/'.basename((string) $m->file_name)), $pecas)])->all();
    }

    /** Proporção errada ou resolução baixa, com o nome do arquivo. Vazio com a conferência desligada. @return list<string> */
    public function avisosGraves(int $businessId, int $osId): array
    {
        if (! app(RecursosDaGrafica::class)->ligado($businessId, 'conferir_arquivo')) {
            return [];
        }
        $nomes = $this->daOs($businessId, $osId)->get()->mapWithKeys(fn (Media $m) => [(int) $m->id => (string) $m->display_name]);
        $saida = [];
        foreach ($this->conferidos($businessId, $osId) as $id => $c) {
            foreach ($c['graves'] as $aviso) {
                $saida[] = "{$nomes[$id]}: {$aviso}";
            }
        }

        return $saida;
    }

    private function mudou(Os $os, string $oQue, ?int $userId, ?Media $saiu = null): void
    {
        $aprovadoSaiu = $os->status_etapa === 'producao' && $saiu !== null && $saiu->created_at !== null && $os->arte_aprovada_em?->gte($saiu->created_at);
        if ($os->arte_aprovada_em !== null && ($os->status_etapa === 'arte' || $aprovadoSaiu)) {
            app(LiberacaoDaOs::class)->reabrirArte((int) $os->business_id, (int) $os->id, $userId, mb_substr("O arquivo mudou depois de aprovado. {$oQue}", 0, 500));

            return;
        }
        MudancaDaOs::create(['business_id' => (int) $os->business_id, 'os_id' => (int) $os->id, 'tipo' => 'arquivo_mudou', 'responsavel' => 'grafica', 'motivo' => mb_substr($oQue, 0, 500), 'valor_cobrar' => 0, 'user_id' => $userId]);
    }

    /** @return string|null caminho a apagar do disco; nulo quando o orçamento ainda usa o mesmo arquivo */
    private function tirar(Media $m): ?string
    {
        $m->delete();

        return Media::query()->where('business_id', $m->business_id)->where('file_name', $m->file_name)->exists() ? null : 'media/'.basename((string) $m->file_name);
    }

    private function arquivo(int $businessId, int $osId, int $id): Media
    {
        return $this->daOs($businessId, $osId)->whereKey($id)->first() ?? throw (new ModelNotFoundException)->setModel(Media::class, [$id]);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Media> */
    private function daOs(int $businessId, int $osId): \Illuminate\Database\Eloquent\Builder
    {
        return Media::query()->where('business_id', $businessId)->where('model_type', Os::class)->where('model_id', $osId)->orderBy('id');
    }

    private function aberta(int $businessId, int $osId): Os
    {
        $os = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        if (in_array($os->status_etapa, ['concluida', 'cancelada'], true)) {
            throw new \DomainException('A '.NumeroDaOs::com($os->numero).' está encerrada e os arquivos dela não mudam mais.');
        }

        return $os;
    }
}
