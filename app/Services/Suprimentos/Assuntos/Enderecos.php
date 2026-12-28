<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\EnderecosDoEstoque;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Os endereços da prateleira e o depósito a que pertencem: disponível, bloqueado ou em inspeção. */
final class Enderecos extends Assunto
{
    public function regra(): string
    {
        return EnderecosDoEstoque::REGRA;
    }

    public function titulo(): string
    {
        return 'Endereços';
    }

    public function explica(): string
    {
        return 'As prateleiras de cada filial. O que está em endereço bloqueado ou em inspeção não pode ser vendido.';
    }

    public function botao(): string
    {
        return 'Novo endereço';
    }

    public function campos(Contexto $c): array
    {
        return ['local' => ['rotulo' => 'Filial', 'tipo' => 'local'], 'codigo' => ['rotulo' => 'Código', 'tipo' => 'texto', 'ajuda' => 'Ex.: A-02-3 (rua, prateleira, nível).']] + $this->mudaveis($c);
    }

    private function mudaveis(Contexto $c): array
    {
        return ['situacao' => ['rotulo' => 'Situação', 'tipo' => 'escolha', 'opcoes' => EnderecosDoEstoque::SITUACOES, 'inicial' => 'disponivel'],
            'categoria' => ['rotulo' => 'Guarda só a categoria', 'tipo' => 'escolha', 'livre' => true, 'opcoes' => Listas::categorias($c->empresa), 'ajuda' => 'Vazio guarda qualquer produto.'],
            'capacidade' => ['rotulo' => 'Quanto cabe', 'tipo' => 'numero', 'livre' => true, 'ajuda' => 'Zero não limita.']];
    }

    public function colunas(): array
    {
        return ['codigo' => ['Endereço', 'texto'], 'filial' => ['Filial', 'texto'], 'categoria' => ['Categoria', 'texto'], 'usado' => ['Guardado', 'qtd'], 'capacidade' => ['Quanto cabe', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['mudar' => ['rotulo' => 'Mudar', 'campos' => $this->mudaveis($c)]];
    }

    public function linhas(Contexto $c): iterable
    {
        return DB::table('estoque_enderecos as e')->join('business_locations as f', 'f.id', '=', 'e.location_id')->leftJoin('categories as k', 'k.id', '=', 'e.category_id')
            ->where('e.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('e.location_id', $c->filiais))->orderBy('f.name')->orderBy('e.codigo')
            ->selectRaw('e.*, f.name as filial, k.name as categoria, (SELECT SUM(q.quantidade) FROM estoque_por_endereco q WHERE q.endereco_id = e.id) as usado')->get()
            ->map(fn ($e) => ['id' => $e->id, 'codigo' => $e->codigo, 'filial' => $e->filial, 'categoria' => $e->categoria ?? 'Qualquer', 'usado' => (float) $e->usado, 'capacidade' => $e->capacidade > 0 ? Listas::br($e->capacidade) : 'sem limite',
                'situacao' => [EnderecosDoEstoque::SITUACOES[$e->situacao], ['disponivel' => 'success', 'bloqueado' => 'destructive', 'inspecao' => 'warning'][$e->situacao]], 'acoes' => ['mudar'],
                'valores' => ['mudar' => ['situacao' => $e->situacao, 'categoria' => $e->category_id === null ? null : (string) $e->category_id, 'capacidade' => (float) $e->capacidade]]]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        if (DB::table('estoque_enderecos')->where('business_id', $c->empresa)->where('location_id', $d['local'])->where('codigo', $d['codigo'])->exists()) {
            $this->recusar('Já existe este endereço na filial.');
        }
        DB::table('estoque_enderecos')->insert(['business_id' => $c->empresa, 'location_id' => $d['local'], 'codigo' => mb_substr($d['codigo'], 0, 40), 'situacao' => $d['situacao'], 'category_id' => $d['categoria'],
            'capacidade' => $d['capacidade'] ?? 0, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Endereço gravado.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $e = $this->registro('estoque_enderecos', $c, $id);
        $c->podeFilial((int) $e->location_id) || $this->recusar('Este endereço é de outra filial.');
        DB::table('estoque_enderecos')->where('id', $e->id)->update(['situacao' => $d['situacao'], 'category_id' => $d['categoria'], 'capacidade' => $d['capacidade'] ?? 0, 'updated_at' => now()]);

        return 'Endereço mudado.';
    }

    /** Endereços de uma lista de filiais para escolher. @return array<int, string> */
    public static function opcoes(Contexto $c): array
    {
        return DB::table('estoque_enderecos as e')->join('business_locations as f', 'f.id', '=', 'e.location_id')->where('e.business_id', $c->empresa)
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('e.location_id', $c->filiais))->orderBy('f.name')->orderBy('e.codigo')
            ->selectRaw("e.id, CONCAT(e.codigo, ' · ', f.name, IF(e.situacao = 'disponivel', '', IF(e.situacao = 'bloqueado', ' (bloqueado)', ' (em inspeção)'))) as nome")->pluck('nome', 'id')->all();
    }
}
