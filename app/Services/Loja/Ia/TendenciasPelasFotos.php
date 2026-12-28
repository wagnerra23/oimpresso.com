<?php

declare(strict_types=1);

namespace App\Services\Loja\Ia;

use App\Contracts\Ia\LimiteDeIa;
use App\Services\Loja\LojaException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Files\Image;

/**
 * Tendência lida das fotos que a compradora separou (caso IA-G05, chave `tendencia_por_foto`, UC-VLOJ-698 a 706).
 *
 * Nada é buscado em rede social: a pessoa envia até 20 fotos. Cada foto é um uso da IA, lida uma vez só, e a tela diz quantas
 * respostas vai gastar antes. Da resposta só fica o que está em `VocabularioDeModa`: item estranho é descartado.
 *
 * As fotos podem ter gente e ser de outra pessoa: ficam no disco privado, por empresa, regravadas sem os dados do aparelho
 * (local, data), saem só para quem é da empresa e são apagadas depois de 90 dias. Tier 0: empresa sempre explícita.
 */
final class TendenciasPelasFotos
{
    public const CHAVE = 'tendencia_por_foto';

    public const FOTOS = 20;

    public const DIAS = 90;

    /** Fora do webroot. O disco `local` deste sistema é público. */
    private const DISCO = 'arquivos';

    private const LADO = 1600;

    private const PECAS_POR_FOTO = 8;

    public function __construct(private readonly IaDaLoja $ia, private readonly LimiteDeIa $limite) {}

    public function criar(int $biz, string $nome, int $userId): int
    {
        return (int) DB::table('loja_tendencias')->insertGetId(['business_id' => $biz, 'nome' => $nome, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function guardar(int $biz, int $id, UploadedFile $foto): int
    {
        $jpeg = self::limpar((string) $foto->get());

        return DB::transaction(function () use ($biz, $id, $jpeg) {
            DB::table('loja_tendencias')->where('business_id', $biz)->where('id', $id)->lockForUpdate()->first(['id']) ?? abort(404);
            if (DB::table('loja_tendencia_fotos')->where('tendencia_id', $id)->count() >= self::FOTOS) {
                throw new LojaException('São até '.self::FOTOS.' fotos por vez. Tire uma, ou comece outra leitura.');
            }
            $caminho = "tendencias/{$biz}/{$id}/".Str::uuid().'.jpg';
            if (! Storage::disk(self::DISCO)->put($caminho, $jpeg)) {
                throw new LojaException('Não deu para guardar a foto. Tente de novo.');
            }

            return (int) DB::table('loja_tendencia_fotos')->insertGetId(['business_id' => $biz, 'tendencia_id' => $id, 'caminho' => $caminho, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** Quantas respostas da IA faltam gastar, e quantas a empresa ainda tem no mês. @return array{fotos: int, restam: ?int} */
    public function previa(int $biz, int $id): array
    {
        $e = $this->limite->estado($biz);

        return ['fotos' => $this->porLer($biz, $id)->count(), 'restam' => $e['franquia'] === null ? null : max(0, $e['franquia'] - $e['respostas'])];
    }

    /** Lê a próxima foto. Se a IA falhar ou o limite acabar, a foto continua esperando e nada é cobrado de novo pelas já lidas. @return array{faltam: int, pecas: int} */
    public function lerProxima(int $biz, int $id, int $userId): array
    {
        $trava = Cache::lock("loja:tendencia:{$id}", 120);
        if (! $trava->get()) {
            throw new LojaException('Esta leitura já está em andamento em outra tela.');
        }
        try {
            $foto = $this->porLer($biz, $id)->orderBy('id')->first();
            if ($foto === null) {
                return ['faltam' => 0, 'pecas' => 0];
            }
            $bruto = Storage::disk(self::DISCO)->get((string) $foto->caminho) ?? throw new LojaException('A foto não está mais guardada. Tire-a da lista e envie de novo.');
            $r = $this->ia->pedir($biz, $userId, self::CHAVE, new RoupasDaFotoAgent($biz), 'Diga quais roupas aparecem na foto anexa.', [Image::fromBase64(base64_encode($bruto), 'image/jpeg')]);
            $pecas = self::soOQueConhece($r['pecas'] ?? null);
            DB::table('loja_tendencia_fotos')->where('id', $foto->id)->update(['pecas' => json_encode($pecas), 'lida_em' => now(), 'updated_at' => now()]);

            return ['faltam' => $this->porLer($biz, $id)->count(), 'pecas' => count($pecas)];
        } finally {
            $trava->release();
        }
    }

    public function tirarFoto(int $biz, int $fotoId): void
    {
        $f = $this->foto($biz, $fotoId);
        DB::table('loja_tendencia_fotos')->where('id', $f->id)->delete();
        $this->apagarArquivo($f->caminho);
    }

    public function excluir(int $biz, int $id): void
    {
        abort_unless(DB::table('loja_tendencias')->where('business_id', $biz)->where('id', $id)->exists(), 404);
        $caminhos = DB::table('loja_tendencia_fotos')->where('business_id', $biz)->where('tendencia_id', $id)->pluck('caminho')->all();
        DB::transaction(function () use ($biz, $id) {
            DB::table('loja_tendencia_fotos')->where('business_id', $biz)->where('tendencia_id', $id)->delete();
            DB::table('loja_tendencias')->where('id', $id)->delete();
        });
        array_map($this->apagarArquivo(...), $caminhos);
    }

    /** O conteúdo da foto, para mostrar a quem é da empresa. Nulo = já apagada. */
    public function conteudo(int $biz, int $fotoId): ?string
    {
        $f = $this->foto($biz, $fotoId);

        return $f->caminho === null ? null : Storage::disk(self::DISCO)->get((string) $f->caminho);
    }

    /** Todo dia: foto com mais de 90 dias sai do disco. O que foi lido dela fica, porque só fala de roupa. @return int quantas */
    public function apagarVelhas(): int
    {
        $n = 0;
        DB::table('loja_tendencia_fotos')->whereNotNull('caminho')->where('created_at', '<', now()->subDays(self::DIAS))->orderBy('id')->chunkById(200, function ($fotos) use (&$n) {
            foreach ($fotos as $f) {
                if ($this->apagarArquivo($f->caminho)) {
                    DB::table('loja_tendencia_fotos')->where('id', $f->id)->update(['caminho' => null, 'updated_at' => now()]);
                    $n++;
                }
            }
        });

        return $n;
    }

    /**
     * Só o que está na lista, sem repetir. O resto da resposta, qualquer que seja, não é guardado.
     *
     * @return list<array{peca: string, cor: ?string, estampa: ?string, comprimento: ?string, estilo: ?string}>
     */
    public static function soOQueConhece(mixed $pecas): array
    {
        $saida = [];
        foreach (is_array($pecas) ? $pecas : [] as $p) {
            if (! is_array($p) || ($peca = VocabularioDeModa::valido('peca', $p['peca'] ?? null)) === null) {
                continue;
            }
            $item = ['peca' => $peca];
            foreach (['cor', 'estampa', 'comprimento', 'estilo'] as $campo) {
                $item[$campo] = VocabularioDeModa::valido($campo, $p[$campo] ?? null);
            }
            $saida[implode('|', array_map('strval', $item))] = $item;
        }

        return array_slice(array_values($saida), 0, self::PECAS_POR_FOTO);
    }

    private function porLer(int $biz, int $id): \Illuminate\Database\Query\Builder
    {
        return DB::table('loja_tendencia_fotos')->where('business_id', $biz)->where('tendencia_id', $id)->whereNull('lida_em')->whereNotNull('caminho');
    }

    private function foto(int $biz, int $id): object
    {
        $f = DB::table('loja_tendencia_fotos')->where('business_id', $biz)->where('id', $id)->first();
        abort_if($f === null, 404);

        return $f;
    }

    private function apagarArquivo(?string $caminho): bool
    {
        return $caminho === null || ! Storage::disk(self::DISCO)->exists($caminho) || Storage::disk(self::DISCO)->delete($caminho);
    }

    /** Regrava em JPEG de até 1600 px: some o que o celular escreveu na foto (lugar, data, aparelho) e a IA recebe menos. */
    private static function limpar(string $bruto): string
    {
        $medida = @getimagesizefromstring($bruto);
        // Uma foto minúscula em bytes pode abrir gigante na memória.
        if ($medida === false || $medida[0] * $medida[1] > 50_000_000) {
            throw new LojaException('Não consegui abrir esta foto. Envie em JPG, PNG ou WebP, com até 50 megapixels.');
        }
        $foto = @imagecreatefromstring($bruto);
        if ($foto === false) {
            throw new LojaException('Não consegui abrir esta foto. Envie em JPG, PNG ou WebP.');
        }
        $escala = min(1, self::LADO / max($medida[0], $medida[1]));
        [$l, $a] = [max(1, (int) round($medida[0] * $escala)), max(1, (int) round($medida[1] * $escala))];
        $nova = imagecreatetruecolor($l, $a);
        imagefill($nova, 0, 0, (int) imagecolorallocate($nova, 255, 255, 255));
        imagecopyresampled($nova, $foto, 0, 0, 0, 0, $l, $a, $medida[0], $medida[1]);
        ob_start();
        imagejpeg($nova, null, 85);

        return (string) ob_get_clean();
    }
}
