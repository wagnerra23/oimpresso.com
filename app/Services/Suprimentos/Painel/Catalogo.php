<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Painel;

use App\Services\Suprimentos\Assuntos as A;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\User;

/** Quais controles existem, em que grupo ficam, e quais esta empresa ligou e esta pessoa pode ver. */
final class Catalogo
{
    /** Grupo => [título, menu, [endereço => classe]]. */
    public const GRUPOS = [
        'compras' => ['Controle de compras', 'compras', [
            'pedidos' => A\PedidosParaAprovar::class,
            'requisicoes' => A\RequisicoesParaAprovar::class,
            'contratos' => A\ContratosDeFornecimento::class,
            'orcamento' => A\OrcamentoDeCompra::class,
            'centros' => A\CentrosDaCompra::class,
            'alcadas' => A\AlcadasPorCentro::class,
            'substitutos' => A\SubstitutosDaAlcada::class,
            'entregas' => A\AgendaDaDoca::class,
            'trilha' => A\TrilhaDaCompra::class,
        ]],
        'deposito' => ['Depósito', 'estoque', [
            'guardar' => A\OndeEstaCadaProduto::class,
            'enderecos' => A\Enderecos::class,
            'nao-vendem' => A\LocaisQueNaoVendem::class,
            'separacao' => A\SeparacaoEmLote::class,
            'ciclica' => A\ContagemCiclica::class,
            'pedidos-das-filiais' => A\PedidosDaFilial::class,
            'receber' => A\ReceberTransferencia::class,
            'dividir' => A\DividirCompra::class,
            'series' => A\NumerosDeSerie::class,
            'de-terceiros' => A\DeTerceiros::class,
            'com-terceiros' => A\ComTerceiros::class,
        ]],
        'planejamento' => ['Planejamento de estoque', 'estoque', [
            'plano' => A\OQueFazerHoje::class,
            'entre-filiais' => A\EntreFiliais::class,
            'previsao' => A\PrevisaoDosProdutos::class,
            'limites' => A\LimitesPorFilial::class,
            'prazos' => A\PrazoDoFornecedor::class,
            'semana' => A\PlanoDaSemana::class,
        ]],
        'custos' => ['Custos de estoque', 'estoque', [
            'despesas' => A\FreteEDespesas::class,
            'medio' => A\CustoMedioDaEmpresa::class,
            'por-filial' => A\CustoPorFilial::class,
            'padrao' => A\CustoPadrao::class,
            'consumo' => A\ConsumoRealETeorico::class,
            'contabilidade' => A\EstoqueNaContabilidade::class,
            'fechamento' => A\FecharOMes::class,
        ]],
        'fabricacao' => ['Controle da fabricação', 'estoque', [
            'inspecoes' => A\InspecoesDaOrdem::class,
            'fichas' => A\FichasDeInspecao::class,
            'reservas' => A\ReservasDaOrdem::class,
            'trocar-insumo' => A\TrocaDeInsumo::class,
            'equivalentes' => A\InsumosEquivalentes::class,
            'acerto' => A\AcertoDaOrdem::class,
            'papeis' => A\PapeisEmKg::class,
            'terceiros' => A\FabricacaoEmTerceiro::class,
            'sobras' => A\SobrasDaOrdem::class,
            'desmontar' => A\Desmontagens::class,
            'maquinas' => A\AproveitamentoDaMaquina::class,
        ]],
        'balcao' => ['Balcão de peças', 'estoque', [
            'similares' => A\PecasQueSeSubstituem::class,
            'por-carro' => A\PecasPorCarro::class,
            'cascos' => A\CascosDosClientes::class,
            'valor-do-casco' => A\CascoDeCadaPeca::class,
            'perdidas' => A\PedidosQueFaltaram::class,
        ]],
        'assistencia' => ['Peças da assistência', 'estoque', [
            'series-na-os' => A\SeriesNaOrdem::class,
            'desmontar-aparelho' => A\AparelhosDesmontados::class,
            'com-tecnico' => A\PecasComTecnico::class,
        ]],
        'vendas' => ['Regras de venda', 'estoque', [
            'a-entregar' => A\PedidosAEntregar::class,
            'espera' => A\EsperaDoTamanho::class,
            'prazo-do-cliente' => A\PrazoDosClientes::class,
            'caixa-fechada' => A\CaixasFechadas::class,
        ]],
    ];

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** @return array<string, Assunto> endereço => assunto, só os ligados e permitidos */
    public function doGrupo(int $empresa, string $grupo, ?User $usuario): array
    {
        $ligadas = $this->regras->todas($empresa);
        $lista = [];
        foreach (self::GRUPOS[$grupo][2] ?? [] as $endereco => $classe) {
            $assunto = app($classe);
            if ($assunto->ligado($empresa, $ligadas) && $usuario !== null && $assunto->podeVer($usuario)) {
                $lista[$endereco] = $assunto;
            }
        }

        return $lista;
    }

    /** Grupos com algo para mostrar no menu. @return array<string, string> grupo => título */
    public function menu(int $empresa, ?User $usuario, string $menu): array
    {
        return array_map(fn ($g) => $g[0], array_filter(
            self::GRUPOS,
            fn ($g, $nome) => $g[1] === $menu && $this->doGrupo($empresa, $nome, $usuario) !== [],
            ARRAY_FILTER_USE_BOTH,
        ));
    }
}
