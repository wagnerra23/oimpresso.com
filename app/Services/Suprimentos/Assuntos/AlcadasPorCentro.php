<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;
use Modules\Compras\Services\AlcadaDoPedido;

/** Limites de aprovação por centro de custo e filial. Quem aplica é `AlcadaDoPedido`; no empate vale o limite menor. */
final class AlcadasPorCentro extends Assunto
{
    public function regra(): string
    {
        return 'alcada_por_centro';
    }

    public function titulo(): string
    {
        return 'Alçadas';
    }

    public function explica(): string
    {
        return 'Até quanto o comprador e o gerente aprovam em cada centro de custo e filial. Sem linha aqui, vale o limite geral da empresa.';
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
        return 'Nova alçada';
    }

    public function campos(Contexto $c): array
    {
        return ['centro' => ['rotulo' => 'Centro de custo', 'tipo' => 'escolha', 'livre' => true, 'opcoes' => Listas::centros($c->empresa), 'ajuda' => 'Vazio vale para todos.'],
            'filial' => ['rotulo' => 'Filial', 'tipo' => 'local', 'livre' => true, 'ajuda' => 'Vazio vale para todas.'],
            'comprador_ate' => ['rotulo' => 'Comprador até', 'tipo' => 'dinheiro'], 'gerente_ate' => ['rotulo' => 'Gerente até', 'tipo' => 'dinheiro', 'ajuda' => 'Acima disso, só a diretoria.']];
    }

    public function colunas(): array
    {
        return ['centro' => ['Centro de custo', 'texto'], 'filial' => ['Filial', 'texto'], 'comprador_ate' => ['Comprador até', 'dinheiro'], 'gerente_ate' => ['Gerente até', 'dinheiro']];
    }

    public function acoes(Contexto $c): array
    {
        return ['tirar' => ['rotulo' => 'Tirar', 'confirma' => 'Volta a valer o limite geral da empresa.'],
            'geral' => ['rotulo' => 'Mudar', 'confirma' => 'Vale para todo pedido sem linha própria. Desligada, nenhum pedido espera aprovação.', 'campos' => [
                'ativo' => ['rotulo' => 'Pedir aprovação', 'tipo' => 'sim'], 'comprador_ate' => ['rotulo' => 'Comprador até', 'tipo' => 'dinheiro'], 'gerente_ate' => ['rotulo' => 'Gerente até', 'tipo' => 'dinheiro']]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $g = app(AlcadaDoPedido::class)->config($c->empresa);
        $geral = ['comprador_ate' => (float) $g['comprador_ate'], 'gerente_ate' => (float) $g['gerente_ate']];

        return collect([['id' => 'geral', 'centro' => $g['ativo'] ? 'Limite geral' : 'Limite geral (desligado)', 'filial' => 'Todas', 'acoes' => ['geral'], 'valores' => ['geral' => ['ativo' => $g['ativo']] + $geral]] + $geral])->concat(DB::table('compras_alcadas as a')->leftJoin('fin_centros_custo as cc', 'cc.id', '=', 'a.centro_custo_id')->leftJoin('business_locations as f', 'f.id', '=', 'a.location_id')
            ->where('a.business_id', $c->empresa)->orderBy('cc.nome')->get(['a.*', 'cc.nome', 'f.name'])
            ->map(fn ($a) => ['id' => $a->id, 'centro' => $a->nome ?? 'Todos', 'filial' => $a->name ?? 'Todas', 'comprador_ate' => (float) $a->comprador_ate, 'gerente_ate' => (float) $a->gerente_ate, 'acoes' => ['tirar']]));
    }

    public function gravar(Contexto $c, array $d): string
    {
        if ($d['gerente_ate'] < $d['comprador_ate']) {
            $this->recusar('O limite do gerente precisa ser maior ou igual ao do comprador.');
        }
        $igual = ['business_id' => $c->empresa, 'centro_custo_id' => $d['centro'], 'location_id' => $d['filial']];
        if (DB::table('compras_alcadas')->where($igual)->exists()) {
            $this->recusar('Já existe alçada para esse centro e filial. Tire a antiga antes.');
        }
        DB::table('compras_alcadas')->insert($igual + ['comprador_ate' => $d['comprador_ate'], 'gerente_ate' => $d['gerente_ate'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Alçada gravada.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        if ($acao === 'geral') {
            app(AlcadaDoPedido::class)->definir($c->empresa, $d['ativo'], number_format($d['comprador_ate'], 4, '.', ''), number_format($d['gerente_ate'], 4, '.', ''));

            return 'Limite geral gravado.';
        }
        DB::table('compras_alcadas')->where('id', $this->registro('compras_alcadas', $c, $id)->id)->delete();

        return 'Alçada tirada.';
    }
}
