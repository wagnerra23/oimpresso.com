<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Business;
use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use InvalidArgumentException;

/**
 * Chaves por empresa das regras de compra, estoque e fabricação (US-ESTOQUE-007): cada uma muda um costume,
 * então nasce desligada, menos as de `JA_LIGADAS`. Guardadas em `business.common_settings.regras_de_suprimentos`; ausente = como nasceu.
 * Liga e desliga com `php artisan suprimentos:regras`. Tier 0: a empresa é sempre explícita.
 */
final class RegrasDeSuprimentos
{
    public const GRUPO = 'regras_de_suprimentos';

    /** Regra => o que muda quando a empresa liga. */
    public const REGRAS = [
        'compra_paga_nao_exclui' => 'Compra com pagamento lançado só pode ser excluída depois de excluir o pagamento.',
        'receber_ate_o_pedido' => 'A compra feita de um pedido não recebe mais que o pedido (número = tolerância em %).',
        'compra_dentro_da_alcada' => 'Compra acima do limite de quem lança só entra de pedido aprovado, e até o valor aprovado (depende da alçada de compras ligada).',
        'pedido_recebido_nao_exclui' => 'Pedido que já recebeu mercadoria não pode ser excluído.',
        'compra_pela_nota' => 'A nova compra pode ser preenchida pelo XML da nota do fornecedor.',
        'cotacao_de_compra' => 'A tela de cotação entre fornecedores fica disponível.',
        'conferencia_no_recebimento' => 'A compra recebida pode ser conferida: o que falta ou tem defeito vira devolução ao fornecedor.',
        'conferencia_cega' => 'Quem confere a mercadoria não vê a quantidade da compra.',
        'vida_do_bem' => 'No patrimônio, a tela Vida do bem fica disponível: baixa, transferência, custo e plano de manutenção, etiqueta e conferência.',
        'consultas_de_estoque' => 'A tela de consultas fica disponível: giro e parado, saldo numa data, rastreio do lote e fornecedores.',
        'contagem_de_estoque' => 'A tela de contagem de estoque fica disponível.',
        'recontar_acima_de' => 'A contagem só fecha depois de contar de novo o item com diferença acima do limite (número = % do saldo).',
        'transferencia_cobre_venda_sem_lote' => 'Ao concluir a transferência pela situação, a venda sem lote do destino passa a sair do lote que chegou, e o custo dela muda.',
        'transferencia_pelo_custo_do_lote' => 'A transferência leva para o destino o custo do lote que saiu, não o do cadastro.',
        'vencido_nao_entra_na_fabricacao' => 'A ordem de fabricação não usa lote vencido.',
        'custo_so_para_quem_ve' => 'Quem não tem a permissão de ver preço de compra deixa de receber o custo na transferência, no ajuste, no produto, na lista e no detalhe da compra e no histórico da cotação; o servidor preenche. Também saem o lucro e a margem por produto, venda e cliente e o valor do estoque. Lançar ou editar compra, pedido, devolução ao fornecedor e estoque inicial fica com quem vê o preço. Seguem com a permissão deles: o total da compra para quem paga ao fornecedor ou tem o relatório de compras, os relatórios de impostos, o Financeiro, a trilha do fiscal e os custos da produção e da gráfica.',
        'cambio_na_compra' => 'Na empresa configurada para comprar em outra moeda, a compra nova pede o câmbio (sem a regra, grava com câmbio 1).',
        'bloquear_ate_conferir' => 'A mercadoria comprada só pode sair depois da conferência no recebimento (número = desde quando, AAAAMMDD).',
        'material_com_terceiro' => 'Controle do que é nosso e está com cliente ou fornecedor: segue no estoque, mas não é vendido.',
        'prazo_do_fornecedor' => 'Prazo de entrega por fornecedor e produto, comparado com o que ele cumpriu.',
        'custo_medio_movel' => 'O custo médio de cada produto é refeito a cada compra e devolução, e aparece na margem da venda.',
        'contagem_aprovada_por_outro' => 'Quem abriu a contagem não pode aprovar o ajuste dela.',
        'vence_primeiro_sai_primeiro' => 'Venda, perda e produção usam primeiro o lote que vence antes.',
        'periodo_fechado_ate' => 'O que mexe no estoque com data até a do valor (AAAAMMDD) não é lançado, mudado nem excluído: compra, venda, devolução, ajuste, transferência, estoque inicial e ordem.',
        'fechar_o_mes' => 'A própria empresa fecha o mês do estoque na tela, vendo antes o que está pendente, e reabre com motivo. Desligar solta o que ela fechou; a data da plataforma continua valendo.',
        'encerrar_pedido' => 'O pedido de compra pode ser encerrado com saldo que o fornecedor não vai entregar.',
        'andamento_da_ordem' => 'Na ordem em rascunho dá para terminar uma parte e trocar um insumo por outro.',
        'reabrir_ordem_finalizada' => 'A ordem de fabricação finalizada pode ser reaberta: o produto sai e os insumos voltam.',
        'requisicao_com_aprovacao' => 'A requisição de compra só vira pedido depois que outra pessoa aprova.',
        'contrato_de_fornecimento' => 'Contratos com preço e quantidade: o pedido desconta do contrato e não passa do preço nem do combinado.',
        'orcamento_de_compra' => 'Orçamento de compra por centro de custo e mês, com recusa do pedido que estourar.',
        'alcada_por_centro' => 'Alçada do pedido por centro de custo e filial, com substituto nas férias (depende da alçada de compras ligada).',
        'agenda_da_doca' => 'Agenda de entregas por doca, com peso da balança comparado ao da nota.',
        'trilha_de_compras' => 'Trilha de quem pediu, aprovou, recebeu, mudou e excluiu cada compra, que ninguém apaga.',
        'despesa_no_custo_da_compra' => 'Frete, taxa ou imposto cobrado à parte entra no custo dos itens da compra já recebida.',
        'enderecos_do_estoque' => 'Endereço de prateleira com saldo, sugestão de onde guardar, e o que está bloqueado ou em inspeção não é vendido.',
        'local_que_nao_vende' => 'Um local pode ser marcado como "não vende" (depósito de defeito): o que está nele segue no estoque e no valor, mas não é vendido, comprado pelo mínimo nem sugerido para as lojas.',
        'separacao_em_lote' => 'Separação de várias vendas numa lista só, conferida pelo código de barras.',
        'contagem_ciclica' => 'Contagem cíclica pela curva ABC, com o índice de acerto do estoque.',
        'pedido_entre_filiais' => 'Uma filial pede mercadoria para outra, que atende gerando a transferência.',
        'conferir_transferencia' => 'Receber a transferência contando, com a falta tratada como perda ou devolvida à origem.',
        'compra_para_filiais' => 'Dividir entre as filiais o que uma delas comprou para todas.',
        'numero_de_serie' => 'Número de série por peça, da compra à venda, com a garantia.',
        'serie_na_ordem' => 'Na assistência, a peça com número fica guardada na OS que a usa, vendida com a venda dela e recusada em outra (depende do número de série ligado).',
        'desmontar_aparelho' => 'Aparelho da empresa desmontado para tirar peças: ele sai do estoque e as peças entram com o custo dele, depois que outra pessoa aprova (número 1 = quem pede também pode aprovar).',
        'peca_com_tecnico' => 'Peças entregues ao técnico externo com prazo: o que aplicou, devolveu e o que falta explicar. O que está com ele não é vendido.',
        'mercadoria_de_terceiros' => 'Controle do material de cliente ou fornecedor que está com a empresa, fora do saldo próprio.',
        'plano_de_compra_e_producao' => 'Plano do que comprar e fabricar em todos os níveis da receita, com requisição e ordem em rascunho num toque.',
        'reposicao_entre_filiais' => 'Sugestão de transferir o que sobra numa filial antes de comprar para a outra.',
        'previsao_de_venda' => 'Previsão de saída por produto, com o acerto medido, para sugerir a compra.',
        'limites_por_filial' => 'Mínimo, ponto de pedido e máximo por filial, usados na reposição no lugar do alerta do cadastro.',
        'plano_da_semana' => 'Plano de fabricação por semana, comparado com o que ficou pronto.',
        'cotacao_pelo_link' => 'Endereço para o fornecedor responder a cotação sozinho, sem login.',
        'custo_por_filial' => 'Consulta do custo médio do que resta em cada filial.',
        'custo_padrao' => 'Custo padrão por produto, com a variação do real na compra e na fabricação.',
        'estoque_na_contabilidade' => 'Comparação do valor do estoque no fim do mês com o saldo da contabilidade.',
        'impostos_fora_do_custo' => 'Na compra pela nota, o imposto que a empresa recupera fica fora do custo (número = 1 ICMS + 2 PIS e Cofins + 4 IPI; confirme com o contador).',
        'inspecao_na_fabricacao' => 'Produto com ficha de inspeção só finaliza a ordem depois de aprovado.',
        'fabricacao_em_terceiro' => 'Remessa e retorno do que é feito fora, com o serviço no custo; a ordem só finaliza quando tudo volta.',
        'sobra_da_fabricacao' => 'Retalho e subproduto entram no estoque com valor, que sai do custo do produto principal.',
        'reservar_insumo_da_ordem' => 'A ordem de fabricação em rascunho guarda o insumo dela: outra ordem ou venda só enxerga o que está livre, e a falta aparece para o comprador.',
        'medida_da_sobra' => 'A sobra guarda medida e corrida do aço, copiada do material usado, e aparece como sugestão na próxima ordem (depende da sobra da fabricação ligada).',
        'perda_no_terceiro' => 'Mostra as peças e o material que estão com cada terceiro; a peça perdida lá sai da quantidade da ordem e pode ser cobrada (depende da fabricação em terceiro ligada).',
        'papel_em_kg' => 'O papel comprado em kg entra no estoque em folhas, pelo formato e pela gramatura de cada um, com o custo da folha fechando com o valor pago (número = diferença aceita na balança, em %; vazio = 4).',
        'acerto_e_tiragem' => 'A ordem de fabricação separa a perda do acerto da máquina (malas) da perda da tiragem, com o previsto e o usado de cada uma. As duas entram no consumo e no custo da ordem.',
        'insumo_equivalente' => 'Quando falta insumo para a ordem, mostra os equivalentes com saldo. A pessoa escolhe e a reserva passa para o escolhido; nada é trocado sozinho (depende da reserva do insumo da ordem ligada).',
        'desmontar_produto' => 'Desmontar o produto pronto e devolver os insumos ao estoque.',
        'aproveitamento_da_maquina' => 'Índice de aproveitamento (OEE) por máquina, com os motivos de parada.',
        'acerto_da_devolucao' => 'A devolução ao fornecedor pergunta de onde sai cada item e o que fazer com o valor. Abater já desconta do que falta pagar da compra, e o que sobra se paga no Financeiro; as outras opções são receber ou deixar de crédito.',
        'hora_certa_nas_listas' => 'Nas listas e fichas de compra, pedido, requisição, devolução, ajuste, transferência e ordem, a hora é a do lançamento. Sem a regra, aparece 3 horas adiantada, como sempre apareceu.',
        'custo_pelo_lote_consumido' => 'O custo do produto pronto usa o que foi pago nos lotes consumidos, não o custo do cadastro.',
        'validade_do_preparo' => 'A ordem finalizada sem validade digitada calcula a data pelo prazo do cadastro do produto, a partir da hora do preparo, usa o número da ordem como lote quando ele fica vazio, e imprime a etiqueta.',
        'consumo_da_receita' => 'Relatório por período do que saiu de cada insumo entre duas contagens contra o que as fichas e as ordens pediam, com a perda lançada e o que falta explicar.',
        'similares_na_venda' => 'Peças que servem uma no lugar da outra. Quando falta saldo, a venda oferece as similares que têm, e quem vende decide.',
        'peca_pelo_carro' => 'Achar a peça pelo carro (marca, modelo, motor e ano), na venda e na ordem de serviço.',
        'casco_na_venda' => 'Cobrar o casco junto da venda e devolver quando o cliente traz a peça velha. Fica fora do faturamento.',
        'venda_perdida' => 'Anotar o que o cliente pediu e não havia, ver o que se perdeu e usar isso na sugestão de compra.',
        'espera_do_tamanho' => 'Lista de quem espera um tamanho em falta: quando a peça chega, mostra quem avisar, na ordem em que pediram (número = dias que a pessoa avisada tem antes de passar para a próxima; sem número, 3).',
        'prazo_minimo_do_cliente' => 'Cada cliente pode ter um prazo mínimo de validade: a venda usa só lote dentro do prazo dele e, se não bastar, diz quanto falta.',
        'so_caixa_fechada' => 'O produto marcado só é vendido em caixa fechada; a venda quebrada precisa da liberação da gerente.',
        'pedido_a_entregar' => 'Lista do que cada pedido de venda ainda tem para sair, com o que está livre na loja, e o botão que abre a Nova venda com o que dá para entregar agora. A venda não leva mais do que falta no pedido.',
        'aviso_de_mes_entregue' => 'O estoque inicial que muda o saldo de um mês já entregue no SPED pede confirmação antes de gravar. Já vem ligada; só aparece para quem guardou o arquivo entregue.',
        'material_da_os_no_lucro' => 'O material gasto nas OS entra como custo no Lucro e prejuízo, no dia em que saiu do estoque. Já vem ligada; desligada, o lucro bruto ignora esse custo, como antes.',
    ];

    /** As que valem para quem nunca escolheu; a empresa pode desligar (decisão [W] de 2026-12-29). */
    public const JA_LIGADAS = ['aviso_de_mes_entregue', 'material_da_os_no_lucro'];

    /**
     * As que só acrescentam tela, botão ou aviso: ligadas, nada é recusado, preso nem muda de custo, preço ou data até
     * alguém usar. São as únicas que o comando liga em todas as empresas de uma vez (US-ESTOQUE-095). `pedido_a_entregar`
     * fica fora: além da lista, recusa a venda que passa do que falta no pedido.
     */
    public const SO_TELAS = [
        'consultas_de_estoque', 'compra_pela_nota', 'cotacao_de_compra', 'cotacao_pelo_link', 'vida_do_bem', 'contagem_de_estoque', 'contagem_ciclica',
        'prazo_do_fornecedor', 'encerrar_pedido', 'agenda_da_doca', 'trilha_de_compras', 'separacao_em_lote', 'pedido_entre_filiais', 'compra_para_filiais',
        'plano_de_compra_e_producao', 'reposicao_entre_filiais', 'previsao_de_venda', 'plano_da_semana', 'custo_por_filial', 'custo_padrao',
        'estoque_na_contabilidade', 'aproveitamento_da_maquina', 'consumo_da_receita', 'similares_na_venda', 'peca_pelo_carro', 'venda_perdida', 'espera_do_tamanho',
    ];

    public function ligada(int $businessId, string $regra): bool
    {
        return $this->valor($businessId, $regra) !== null;
    }

    /** Valor gravado (true ou um número). Nulo = desligada. */
    public function valor(int $businessId, string $regra): bool|int|null
    {
        $this->conhecida($regra);
        $valor = $this->todas($businessId)[$regra] ?? (in_array($regra, self::JA_LIGADAS, true) ? true : null);

        return $valor === false ? null : (is_numeric($valor) ? (int) $valor : ($valor === null ? null : (bool) $valor));
    }

    /** @return array<string, mixed> só o que a empresa gravou */
    public function todas(int $businessId): array
    {
        $grupo = data_get(Business::find($businessId)?->common_settings, self::GRUPO);

        return is_array($grupo) ? $grupo : [];
    }

    /** Liga (true ou um número, zero incluído) ou desliga (nulo). */
    public function definir(int $businessId, string $regra, bool|int|null $valor): void
    {
        $this->conhecida($regra);
        $business = Business::findOrFail($businessId);
        $config = (array) ($business->common_settings ?? []);
        $regras = $this->todas($businessId);
        if ($valor === null || $valor === false) {
            unset($regras[$regra]);
            if (in_array($regra, self::JA_LIGADAS, true)) {
                $regras[$regra] = false; // ausente voltaria a valer
            }
        } else {
            $regras[$regra] = $valor;
        }
        $config[self::GRUPO] = $regras;
        $business->common_settings = $config;
        $business->save();
        if ($regra === ReservaDoInsumoDaOrdem::REGRA && ($valor === null || $valor === false)) {
            app(ReservaDoInsumoDaOrdem::class)->soltarTodas($businessId); // sem a regra ninguém mais soltaria o que ficou guardado
        }
    }

    private function conhecida(string $regra): void
    {
        if (! array_key_exists($regra, self::REGRAS)) {
            throw new InvalidArgumentException("Regra de suprimentos desconhecida: {$regra}");
        }
    }
}
