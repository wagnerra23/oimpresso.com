<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\User;

/**
 * Itens da loja no menu Vendas. Cada um só aparece com a chave da empresa ligada e a permissão que a própria tela pede:
 * item no menu nunca leva a 403 ou 404.
 */
final class MenuDaLoja
{
    /** nome, endereço, chaves (basta uma ligada; lista vazia = não depende de chave) e permissões (basta uma) */
    private const ITENS = [
        ['nome' => 'Regras da loja', 'url' => '/loja/regras', 'chaves' => [], 'permissoes' => ['business_settings.access']],
        ['nome' => 'Leve e pague e cupons', 'url' => '/descontos/loja', 'chaves' => ['leve_pague', 'cupom'], 'permissoes' => ['discount.view', 'discount.manage']],
        ['nome' => 'Troca de presente', 'url' => '/vendas/troca-de-presente', 'chaves' => ['cupom_de_presente'], 'permissoes' => ['access_sell_return', 'access_own_sell_return']],
        ['nome' => 'Vale-presente', 'url' => '/loja/vales-presente', 'chaves' => ['vale_presente'], 'permissoes' => ['sell.create']],
        ['nome' => 'Metas do mês', 'url' => '/loja/metas', 'chaves' => ['metas_da_loja'], 'permissoes' => ['sell.create', 'essentials.access_sales_target']],
        ['nome' => 'Lista da vez', 'url' => '/loja/lista-da-vez', 'chaves' => ['lista_da_vez'], 'permissoes' => ['sell.create']],
        ['nome' => 'Receber transferência', 'url' => '/loja/receber-transferencias', 'chaves' => ['receber_conferindo'], 'permissoes' => ['purchase.update']],
        ['nome' => 'Notas de transferência', 'url' => '/loja/notas-de-transferencia', 'chaves' => ['transferencia_com_nota'], 'permissoes' => ['purchase.view', 'purchase.create', 'purchase.update']],
        ['nome' => 'Acerto entre lojas', 'url' => '/loja/acerto-entre-lojas', 'chaves' => ['acerto_entre_lojas'], 'permissoes' => ['purchase_n_sell_report.view']],
        ['nome' => 'Compra da funcionária', 'url' => '/loja/compra-da-funcionaria', 'chaves' => ['compra_da_funcionaria'], 'permissoes' => ['sell.create', 'direct_sell.access']],
        ['nome' => 'Ajuste e bainha', 'url' => '/loja/ajustes', 'chaves' => ['ajuste_de_peca'], 'permissoes' => ['sell.create', 'direct_sell.access']],
        ['nome' => 'Reservas e pedidos', 'url' => '/loja/pedidos', 'chaves' => ['reserva_com_sinal', 'pedido_online'], 'permissoes' => ['sell.view']],
        ['nome' => 'Troca de outra loja', 'url' => '/loja/troca-de-outra-loja', 'chaves' => ['troca_de_outra_loja'], 'permissoes' => ['access_sell_return', 'access_own_sell_return']],
        ['nome' => 'Ajuda da IA', 'url' => '/loja/ia', 'chaves' => ['texto_da_peca_com_ia', 'compra_pela_foto', 'resposta_sugerida'], 'permissoes' => ['product.create', 'product.update', 'purchase.create', 'sell.create']],
        ['nome' => 'Separação', 'url' => '/loja/separacao', 'chaves' => ['peca_de_outra_loja', 'pedido_do_site_na_loja'], 'permissoes' => ['sell.create', 'direct_sell.access']],
        ['nome' => 'Entrada pelo XML da nota', 'url' => '/loja/entrada-xml', 'chaves' => ['entrada_xml'], 'permissoes' => ['purchase.create']],
        ['nome' => 'Packs de fábrica', 'url' => '/loja/packs', 'chaves' => ['pack_na_compra'], 'permissoes' => ['purchase.create']],
        ['nome' => 'Qualidade no recebimento', 'url' => '/loja/qualidade', 'chaves' => ['qualidade_no_recebimento'], 'permissoes' => ['purchase.update']],
        ['nome' => 'Dividir a compra', 'url' => '/loja/distribuir-compra', 'chaves' => ['distribuir_compra'], 'permissoes' => ['purchase.create']],
        ['nome' => 'Consignado do fornecedor', 'url' => '/loja/consignados', 'chaves' => ['consignado_do_fornecedor'], 'permissoes' => ['purchase.create']],
        ['nome' => 'Alçada da compra', 'url' => '/loja/alcada-da-compra', 'chaves' => ['alcada_na_compra'], 'permissoes' => ['business_settings.access', 'compras.alcada.gerente', 'compras.alcada.diretoria']],
        ['nome' => 'Resumo da loja', 'url' => '/loja/resumo', 'chaves' => ['resumo_da_loja', 'aviso_de_tamanho'], 'permissoes' => AvisosDaLoja::PERMISSOES],
        ['nome' => 'Mais vendidas e encalhadas', 'url' => '/loja/mais-vendidas', 'chaves' => ['mais_vendidas_por_tamanho', 'veste_diferente'], 'permissoes' => ['stock_report.view']],
        ['nome' => 'Fechamento do dia', 'url' => '/loja/fechamento', 'chaves' => ['fechamento_da_rede'], 'permissoes' => ['close_cash_register']],
        ['nome' => 'Vendas divididas', 'url' => '/loja/vendas-divididas', 'chaves' => ['venda_dividida'], 'permissoes' => ['commission_agent.manage', 'essentials.access_sales_target']],
        ['nome' => 'Ajuda no atendimento', 'url' => '/loja/atendimento', 'chaves' => ['combina_com', 'tamanho_da_cliente'], 'permissoes' => ['sell.create']],
        ['nome' => 'Fora do padrão', 'url' => '/loja/fora-do-padrao', 'chaves' => ['fora_do_padrao'], 'permissoes' => ['sales_representative.view']],
        ['nome' => 'Remarcação programada', 'url' => '/loja/remarcacao-programada', 'chaves' => ['remarcacao_programada'], 'permissoes' => ['vestuario.remarcacao.aplicar', 'superadmin']],
        ['nome' => 'Estoque na internet', 'url' => '/loja/canais', 'chaves' => ['estoque_de_seguranca', 'saldo_no_mercado_livre'], 'permissoes' => ['business_settings.access']],
        ['nome' => 'Orçamento de compra', 'url' => '/loja/orcamento', 'chaves' => ['orcamento_de_compra'], 'permissoes' => ['purchase.create']],
        ['nome' => 'Previsão de compra', 'url' => '/loja/previsao', 'chaves' => ['previsao_de_compra'], 'permissoes' => ['purchase.create', 'purchase_requisition.create']],
        ['nome' => 'Devolução pelo correio', 'url' => '/loja/devolucao-pelo-correio', 'chaves' => ['devolucao_pelo_correio'], 'permissoes' => ['access_sell_return', 'access_own_sell_return']],
        ['nome' => 'Grupos de lojas', 'url' => '/loja/grupos', 'chaves' => ['grupos_de_lojas'], 'permissoes' => ['product.update']],
        ['nome' => 'Comparar lojas', 'url' => '/loja/comparar', 'chaves' => ['comparar_lojas'], 'permissoes' => ['purchase_n_sell_report.view']],
        ['nome' => 'Repor o salão', 'url' => '/loja/salao', 'chaves' => ['reposicao_do_salao'], 'permissoes' => ['sell.create']],
        ['nome' => 'Preço por quantidade', 'url' => '/loja/preco-por-quantidade', 'chaves' => ['pedido_por_grade'], 'permissoes' => ['product.update']],
        ['nome' => 'Fidelidade por nível', 'url' => '/loja/fidelidade', 'chaves' => ['fidelidade_por_nivel'], 'permissoes' => ['customer.view', 'customer.view_own']],
        ['nome' => 'Repasse do marketplace', 'url' => '/loja/repasses', 'chaves' => ['repasse_do_marketplace'], 'permissoes' => ['purchase_n_sell_report.view', 'business_settings.access']],
        ['nome' => 'Entradas e conversão', 'url' => '/loja/entradas', 'chaves' => ['entradas_na_loja'], 'permissoes' => ['sell.create', 'purchase_n_sell_report.view']],
        ['nome' => 'Confecção e facção', 'url' => '/loja/faccao', 'chaves' => ['faccao'], 'permissoes' => ['manufacturing.access_production']],
        ['nome' => 'Arrumar foto da peça', 'url' => '/loja/foto-da-peca', 'chaves' => ['foto_da_peca'], 'permissoes' => ['product.update']],
        ['nome' => 'Autoatendimento', 'url' => '/loja/autoatendimento/painel', 'chaves' => ['autoatendimento'], 'permissoes' => ['sell.create', 'direct_sell.access', 'business_settings.access']],
        ['nome' => 'Franquias', 'url' => '/loja/franquias', 'chaves' => ['franquia'], 'permissoes' => FranqueadosDaRede::PERMISSOES],
        ['nome' => 'Tendências pelas fotos', 'url' => '/loja/tendencias', 'chaves' => ['tendencia_por_foto'], 'permissoes' => ['purchase.create']],
        ['nome' => 'Clientes para chamar', 'url' => '/loja/campanhas', 'chaves' => ['campanhas_da_loja'], 'permissoes' => ['customer.view', 'customer.view_own']],
    ];

    /** Mora no Caixa, em Finanças (UC-VLOJ-794); em Vendas só para quem não tem aquele item no menu. */
    private const NO_CAIXA = '/loja/fechamento';

    public function __construct(private readonly RegrasDaLoja $regras) {}

    /** @return list<array{nome: string, url: string}> */
    public function itens(?User $user): array
    {
        if ($user === null || empty($user->business_id)) {
            return [];
        }
        $ligadas = array_filter($this->regras->todas((int) $user->business_id));
        $saida = [];
        foreach (self::ITENS as $item) {
            if ($item['url'] === self::NO_CAIXA && $this->temOCaixa($user)) {
                continue;
            }
            if (($item['chaves'] === [] || array_intersect_key(array_flip($item['chaves']), $ligadas) !== []) && $user->canAny($item['permissoes'])) {
                $saida[] = ['nome' => $item['nome'], 'url' => $item['url']];
            }
        }

        return $saida;
    }

    private function temOCaixa(User $user): bool
    {
        return \Nwidart\Modules\Facades\Module::isEnabled('Financeiro') && class_exists(\Modules\Financeiro\Http\Controllers\DataController::class)
            && app(\Modules\Financeiro\Http\Controllers\DataController::class)->temNoMenu($user);
    }
}
