<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Quem aprova no lugar de quem está fora, só nas datas marcadas. A permissão da pessoa não muda. */
final class SubstitutosDaAlcada extends Assunto
{
    public function regra(): string
    {
        return 'alcada_por_centro';
    }

    public function titulo(): string
    {
        return 'Substitutos';
    }

    public function explica(): string
    {
        return 'Quem aprova pedido no lugar de quem está de férias, só entre as datas marcadas.';
    }

    public function permissaoDeVer(): string
    {
        return 'purchase_order.view_all';
    }

    public function permissaoDeMudar(): string
    {
        return 'business_settings.access';
    }

    public function botao(): string
    {
        return 'Novo substituto';
    }

    public function campos(Contexto $c): array
    {
        $pessoas = Listas::pessoas($c->empresa);

        return ['titular' => ['rotulo' => 'Quem sai', 'tipo' => 'escolha', 'opcoes' => $pessoas], 'substituto' => ['rotulo' => 'Quem aprova no lugar', 'tipo' => 'escolha', 'opcoes' => $pessoas],
            'de' => ['rotulo' => 'De', 'tipo' => 'data', 'inicial' => now()->toDateString()], 'ate' => ['rotulo' => 'Até', 'tipo' => 'data']];
    }

    public function colunas(): array
    {
        return ['titular' => ['Quem sai', 'texto'], 'substituto' => ['Quem aprova no lugar', 'texto'], 'de' => ['De', 'data'], 'ate' => ['Até', 'data'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['encerrar' => ['rotulo' => 'Encerrar', 'confirma' => 'O substituto deixa de aprovar agora.']];
    }

    public function linhas(Contexto $c): iterable
    {
        $hoje = now()->toDateString();

        return DB::table('compras_alcada_substitutos as s')->join('users as a', 'a.id', '=', 's.titular_id')->join('users as b', 'b.id', '=', 's.substituto_id')->where('s.business_id', $c->empresa)
            ->orderByDesc('s.ate')->selectRaw('s.*, '.Listas::pessoa('a').' as titular, '.Listas::pessoa('b').' as substituto')->get()
            ->map(fn ($s) => ['id' => $s->id, 'titular' => $s->titular, 'substituto' => $s->substituto, 'de' => $s->de, 'ate' => $s->ate,
                'situacao' => $s->ate < $hoje ? ['Terminou', 'neutral'] : ($s->de > $hoje ? ['Ainda não começou', 'warning'] : ['Valendo', 'success']), 'acoes' => $s->ate < $hoje ? [] : ['encerrar']]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        if ($d['titular'] === $d['substituto']) {
            $this->recusar('Escolha outra pessoa para substituir.');
        }
        if ($d['ate'] < $d['de']) {
            $this->recusar('A data final precisa ser depois da inicial.');
        }
        DB::table('compras_alcada_substitutos')->insert(['business_id' => $c->empresa, 'titular_id' => $d['titular'], 'substituto_id' => $d['substituto'], 'de' => $d['de'], 'ate' => $d['ate'],
            'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Substituto gravado.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        DB::table('compras_alcada_substitutos')->where('id', $this->registro('compras_alcada_substitutos', $c, $id)->id)->update(['ate' => now()->subDay()->toDateString(), 'updated_at' => now()]);

        return 'Substituição encerrada.';
    }
}
