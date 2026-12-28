<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** As perguntas que cada produto precisa passar antes de entrar no estoque. */
final class FichasDeInspecao extends Assunto
{
    public function regra(): string
    {
        return 'inspecao_na_fabricacao';
    }

    public function titulo(): string
    {
        return 'Fichas de inspeção';
    }

    public function explica(): string
    {
        return 'O que conferir em cada produto antes de ele entrar no estoque.';
    }

    public function permissaoDeVer(): string
    {
        return 'manufacturing.access_production';
    }

    public function permissaoDeMudar(): string
    {
        return 'manufacturing.add_recipe';
    }

    public function botao(): string
    {
        return 'Nova ficha';
    }

    private function perguntas(): array
    {
        return ['perguntas' => ['rotulo' => 'O que conferir', 'tipo' => 'area', 'ajuda' => 'Uma pergunta por linha, que se responde com sim ou não. Ex.: A cor bate com a prova?']];
    }

    public function campos(Contexto $c): array
    {
        return ['produto' => ['rotulo' => 'Produto', 'tipo' => 'produto']] + $this->perguntas();
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'perguntas' => ['O que conferir', 'texto']];
    }

    public function acoes(Contexto $c): array
    {
        return ['mudar' => ['rotulo' => 'Mudar', 'campos' => $this->perguntas()], 'tirar' => ['rotulo' => 'Tirar', 'confirma' => 'O produto deixa de exigir inspeção. As já feitas ficam guardadas.']];
    }

    public function linhas(Contexto $c): iterable
    {
        return Listas::comProduto(DB::table('mfg_fichas_inspecao as x'), $c->empresa, 'x.variation_id')->where('x.business_id', $c->empresa)->orderBy('p.name')->selectRaw('x.*, '.Listas::produto().' as produto')->get()
            ->map(fn ($x) => ['id' => $x->id, 'produto' => $x->produto, 'perguntas' => implode(' · ', json_decode((string) $x->perguntas, true)), 'acoes' => ['mudar', 'tirar'], 'valores' => ['mudar' => ['perguntas' => implode("\n", json_decode((string) $x->perguntas, true))]]]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        if (DB::table('mfg_fichas_inspecao')->where('business_id', $c->empresa)->where('variation_id', $d['produto'])->exists()) {
            $this->recusar('Este produto já tem ficha. Use Mudar.');
        }
        DB::table('mfg_fichas_inspecao')->insert(['business_id' => $c->empresa, 'variation_id' => $d['produto'], 'perguntas' => $this->ler($d['perguntas']), 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Ficha gravada.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro('mfg_fichas_inspecao', $c, $id);
        $acao === 'tirar' ? DB::table('mfg_fichas_inspecao')->where('id', $x->id)->delete() : DB::table('mfg_fichas_inspecao')->where('id', $x->id)->update(['perguntas' => $this->ler($d['perguntas']), 'updated_at' => now()]);

        return $acao === 'tirar' ? 'Ficha tirada.' : 'Ficha mudada.';
    }

    private function ler(string $texto): string
    {
        $l = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $texto) ?: []))));

        return $l === [] ? $this->recusar('Escreva ao menos uma pergunta.') : (string) json_encode(array_map(fn ($p) => mb_substr($p, 0, 191), $l), JSON_UNESCAPED_UNICODE);
    }
}
