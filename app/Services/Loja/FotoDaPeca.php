<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Media;
use App\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Trocar a foto da peça pela que a pessoa arrumou no navegador e aprovou (caso IA-P08, chave `foto_da_peca`, UC-VLOJ-579 a
 * 581). A original fica guardada e dá para voltar a ela. Nenhuma foto sai daqui para serviço de fora. Tier 0: a peça vem
 * sempre pela empresa recebida.
 */
final class FotoDaPeca
{
    public const CHAVE = 'foto_da_peca';

    /** @return array{id: int, nome: string, foto: ?string, original: ?string}|null */
    public function peca(int $biz, int $produtoId): ?array
    {
        $p = Product::query()->where('business_id', $biz)->find($produtoId);
        if ($p === null) {
            return null;
        }
        $guardada = $this->guardada($biz, $p);

        return ['id' => (int) $p->id, 'nome' => (string) $p->name, 'foto' => empty($p->image) ? null : self::url((string) $p->image), 'original' => $guardada === null ? null : self::url($guardada)];
    }

    /** `$original`: só quando a pessoa partiu de uma foto do aparelho, e não da que já estava no cadastro. */
    public function trocar(int $biz, int $produtoId, UploadedFile $nova, ?UploadedFile $original, int $userId): void
    {
        DB::transaction(function () use ($biz, $produtoId, $nova, $original, $userId) {
            $p = Product::query()->where('business_id', $biz)->lockForUpdate()->findOrFail($produtoId);
            if ($original === null && empty($p->image)) {
                throw new LojaException('Esta peça não tem foto. Escolha uma do aparelho.');
            }
            // Arrumar de novo a já arrumada não perde a primeira de todas.
            $antes = $original !== null ? $this->guardar($original) : ($this->guardada($biz, $p) ?? (string) $p->image);
            $arquivo = $this->guardar($nova);
            DB::table('loja_fotos_da_peca')->insert(['business_id' => $biz, 'product_id' => $p->id, 'original' => $antes, 'nova' => $arquivo, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            $p->image = $arquivo;
            $p->save();
        });
    }

    public function voltar(int $biz, int $produtoId): void
    {
        DB::transaction(function () use ($biz, $produtoId) {
            $p = Product::query()->where('business_id', $biz)->lockForUpdate()->findOrFail($produtoId);
            $original = $this->guardada($biz, $p) ?? throw new LojaException('A foto desta peça já é a original, ou foi trocada no cadastro depois.');
            $p->image = $original;
            $p->save();
        });
    }

    /** A original da foto que a peça usa agora. Se trocaram a foto no cadastro, não há a que voltar. */
    private function guardada(int $biz, Product $p): ?string
    {
        return empty($p->image) ? null : DB::table('loja_fotos_da_peca')->where('business_id', $biz)->where('product_id', $p->id)->where('nova', $p->image)->orderByDesc('id')->value('original');
    }

    private function guardar(UploadedFile $foto): string
    {
        $nome = Media::nomeDeArquivoSeguro($foto->getClientOriginalName()) ?? throw new LojaException('Este arquivo não é uma foto.');
        $nome = now()->timestamp.'_'.bin2hex(random_bytes(4)).'_'.mb_substr($nome, -80);
        if ($foto->storeAs((string) config('constants.product_img_path'), $nome) === false) {
            throw new LojaException('Não deu para gravar a foto. Tente de novo.');
        }

        return $nome;
    }

    private static function url(string $arquivo): string
    {
        return asset('/uploads/img/'.rawurlencode($arquivo));
    }
}
