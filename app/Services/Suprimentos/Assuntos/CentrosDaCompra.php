<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Diz em que centro de custo cai a compra de cada categoria e filial. */
final class CentrosDaCompra extends Assunto
{
    public function regra(): string
    {
        return 'orcamento_de_compra';
    }

    public function titulo(): string
    {
        return 'Centros de custo';
    }

    public function explica(): string
    {
        return 'Em que centro de custo cai a compra de cada categoria e filial. A regra mais específica vence.';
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
        return 'Nova regra';
    }

    public function campos(Contexto $c): array
    {
        return ['centro' => ['rotulo' => 'Centro de custo', 'tipo' => 'escolha', 'opcoes' => Listas::centros($c->empresa), 'ajuda' => 'Os centros são os do Financeiro.'],
            'categoria' => ['rotulo' => 'Categoria', 'tipo' => 'escolha', 'livre' => true, 'opcoes' => Listas::categorias($c->empresa), 'ajuda' => 'Vazio vale para todas.'],
            'filial' => ['rotulo' => 'Filial', 'tipo' => 'local', 'livre' => true, 'ajuda' => 'Vazio vale para todas.']];
    }

    public function colunas(): array
    {
        return ['categoria' => ['Categoria', 'texto'], 'filial' => ['Filial', 'texto'], 'centro' => ['Centro de custo', 'texto']];
    }

    public function acoes(Contexto $c): array
    {
        return ['tirar' => ['rotulo' => 'Tirar', 'confirma' => 'As compras dessa categoria e filial passam a seguir a próxima regra que servir.']];
    }

    public function linhas(Contexto $c): iterable
    {
        return DB::table('compras_centro_regras as r')->join('fin_centros_custo as cc', 'cc.id', '=', 'r.centro_custo_id')->leftJoin('categories as k', 'k.id', '=', 'r.category_id')
            ->leftJoin('business_locations as f', 'f.id', '=', 'r.location_id')->where('r.business_id', $c->empresa)->orderBy('k.name')->orderBy('f.name')
            ->get(['r.id', 'cc.nome', 'k.name as categoria', 'f.name as filial'])
            ->map(fn ($r) => ['id' => $r->id, 'categoria' => $r->categoria ?? 'Todas', 'filial' => $r->filial ?? 'Todas', 'centro' => $r->nome, 'acoes' => ['tirar']]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $igual = ['business_id' => $c->empresa, 'category_id' => $d['categoria'], 'location_id' => $d['filial']];
        if (DB::table('compras_centro_regras')->where($igual)->exists()) {
            $this->recusar('Já existe regra para essa categoria e filial. Tire a antiga antes.');
        }
        DB::table('compras_centro_regras')->insert($igual + ['centro_custo_id' => $d['centro'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Regra gravada.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        DB::table('compras_centro_regras')->where('id', $this->registro('compras_centro_regras', $c, $id)->id)->delete();

        return 'Regra tirada.';
    }
}
