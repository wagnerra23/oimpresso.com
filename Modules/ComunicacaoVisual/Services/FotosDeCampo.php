<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Contracts\Arquivos\AnexosDoApp;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\FotoDeCampo;

/**
 * Fotos tiradas na rua (US-COMVIS-062..065), guardadas no módulo Arquivos. A cota desenhada fica em fração da foto
 * (0 a 1), separada da imagem: a foto original não muda. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class FotosDeCampo
{
    /** dono => tabela que ele tem de existir, nesta empresa */
    public const DONOS = ['visita' => 'comvis_visitas', 'ocorrencia' => 'comvis_ocorrencias', 'peca' => 'comvis_pecas_do_cliente',
        'ponto' => 'comvis_pontos', 'local' => 'comvis_locais', 'loja' => 'comvis_campanha_lojas', 'chamado' => 'comvis_chamados', 'campanha' => 'comvis_campanhas',
        'documento' => 'comvis_os_pendencias', 'arte' => 'comvis_campanhas', 'parceiro' => 'comvis_parceiros'];

    /** Donos que guardam arquivo, não foto: licença, arte da campanha e certificado do terceirizado aceitam PDF. */
    public const COM_PDF = ['documento', 'arte', 'parceiro'];

    public function __construct(private readonly AnexosDoApp $anexos) {}

    /** @param list<array{x1: float, y1: float, x2: float, y2: float, texto: string}>|null $marcacoes */
    public function anexar(int $businessId, string $dono, int $donoId, UploadedFile $arquivo, ?string $momento, ?string $legenda, ?array $marcacoes, ?int $userId): FotoDeCampo
    {
        $tabela = self::DONOS[$dono] ?? throw new \DomainException('Diga de onde é a foto.');
        DB::table($tabela)->where('business_id', $businessId)->where('id', $donoId)->exists() || throw (new ModelNotFoundException)->setModel(FotoDeCampo::class, [$donoId]);
        $aceita = [...ComprovanteInstalacao::EXTENSOES_FOTO, ...(in_array($dono, self::COM_PDF, true) ? ['pdf'] : [])];
        if (! in_array(strtolower($arquivo->getClientOriginalExtension()), $aceita, true)) {
            throw new \DomainException((in_array($dono, self::COM_PDF, true) ? 'O arquivo precisa ser ' : 'A foto precisa ser uma imagem ').'('.implode(', ', $aceita).').');
        }

        return DB::transaction(function () use ($businessId, $dono, $donoId, $arquivo, $momento, $legenda, $marcacoes, $userId) {
            $foto = FotoDeCampo::create(['business_id' => $businessId, 'dono' => $dono, 'dono_id' => $donoId, 'momento' => $momento,
                'legenda' => $legenda === null || trim($legenda) === '' ? null : mb_substr(trim($legenda), 0, 255), 'marcacoes_json' => self::limpar($marcacoes ?? []), 'user_id' => $userId]);
            if ($this->anexos->anexar($businessId, FotoDeCampo::class, (int) $foto->id, $arquivo) === null) {
                throw new \DomainException('O módulo Arquivos não está ativo nesta empresa: a foto não foi gravada.');
            }

            return $foto;
        });
    }

    /** @param list<array<string, mixed>> $marcacoes */
    public function marcar(int $businessId, int $id, array $marcacoes): FotoDeCampo
    {
        $foto = $this->achar($businessId, $id);
        $foto->fill(['marcacoes_json' => self::limpar($marcacoes)])->save();

        return $foto;
    }

    /** @return array{corpo: string, tipo: string, nome: string}|null */
    public function conteudo(int $businessId, int $id): ?array
    {
        $foto = $this->achar($businessId, $id);
        $arquivo = DB::table('arquivos')->where('business_id', $businessId)->where('arquivable_type', FotoDeCampo::class)->where('arquivable_id', $foto->id)->whereNull('deleted_at')->max('id');

        return $arquivo === null ? null : $this->anexos->conteudo($businessId, (int) $arquivo);
    }

    /** @param list<int> $donos @return list<array<string, mixed>> */
    public function listar(int $businessId, string $dono, array $donos): array
    {
        return $donos === [] ? [] : FotoDeCampo::query()->where('comvis_fotos.business_id', $businessId)->where('dono', $dono)->whereIn('dono_id', $donos)->orderBy('id')->get()
            ->map(fn (FotoDeCampo $f) => ['id' => (int) $f->id, 'dono_id' => (int) $f->dono_id, 'momento' => $f->momento, 'legenda' => $f->legenda, 'marcacoes' => $f->marcacoes_json ?? [],
                'url' => "/comunicacao-visual/api/fotos/{$f->id}"])->all();
    }

    private function achar(int $businessId, int $id): FotoDeCampo
    {
        return FotoDeCampo::query()->where('comvis_fotos.business_id', $businessId)->whereKey($id)->first() ?? throw (new ModelNotFoundException)->setModel(FotoDeCampo::class, [$id]);
    }

    /** @param list<array<string, mixed>> $marcacoes @return list<array{x1: float, y1: float, x2: float, y2: float, texto: string}> */
    private static function limpar(array $marcacoes): array
    {
        $f = fn (mixed $v) => round(min(1.0, max(0.0, (float) $v)), 4);

        return array_map(fn (array $m) => ['x1' => $f($m['x1'] ?? 0), 'y1' => $f($m['y1'] ?? 0), 'x2' => $f($m['x2'] ?? $m['x1'] ?? 0), 'y2' => $f($m['y2'] ?? $m['y1'] ?? 0),
            'texto' => mb_substr(trim((string) ($m['texto'] ?? '')), 0, 60)], array_slice(array_values(array_filter($marcacoes, 'is_array')), 0, 40));
    }
}
