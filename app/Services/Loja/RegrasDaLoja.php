<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Business;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Chaves por empresa das regras de loja (pedido do [W] em 2026-12-24: função nova nasce desligada).
 *
 * Guardadas em `business.common_settings.regras_da_loja`. Regra ausente = desligada: a empresa que não
 * ligou nada segue exatamente como antes. Liga e desliga com `php artisan loja:regras` ou na tela Regras da loja; com
 * trabalho aberto na função, não desliga (`OQueSeguraAChave`).
 * Tier 0: a empresa é sempre explícita.
 */
final class RegrasDaLoja
{
    public const GRUPO = 'regras_da_loja';

    /** Regra => o que muda quando a empresa liga. */
    public const REGRAS = [
        'promocao_no_caixa' => 'A promoção cadastrada em Descontos vale no caixa: a busca traz o preço com desconto.',
        'desconto_do_item_no_limite' => 'O desconto dado no item também conta no limite de desconto da vendedora, na tela e na integração, e só se vende por tabela de preço que a pessoa tem.',
        'limite_de_credito' => 'O limite e o prazo digitados na ficha do cliente ficam gravados e valem na venda a prazo; a dívida desconta o que o Financeiro recebeu e o que foi devolvido.',
        'bloqueio_por_atraso' => 'Venda a prazo é recusada para cliente com parcela vencida há mais dias que o permitido (número de dias).',
        'comissao_desconta_devolucao' => 'Na comissão por valor recebido, a devolução a pagar só sai da base no dia em que o dinheiro volta à cliente.',
        'transito_fora_do_saldo' => 'Transferência em trânsito já baixa a loja de origem; o destino só soma ao receber.',
        'conferir_loja_ao_gravar' => 'Venda, compra, transferência, estoque, pagamento, despesa, entrega e abertura do caixa só gravam em loja que o usuário tem permissão de usar, na tela e na integração, e a tela Caixa soma só essas lojas. Receber a dívida pela ficha da cliente segue valendo para qualquer loja.',
        'tabela_por_loja' => 'Trocar a loja no caixa troca a tabela de preço para a daquela loja.',
        'alerta_por_tamanho' => 'O aviso de estoque baixo olha cada tamanho e cor, e não a soma do produto.',
        'credito_vence_na_hora' => 'O crédito de troca com validade deixa de pagar assim que vence, sem esperar a rotina da madrugada.',
        'troca_pelo_valor_pago' => 'A troca e a devolução creditam o que a cliente pagou na peça que teve desconto na linha.',
        'aniversario_da_ficha_na_regua' => 'A régua de relacionamento usa o aniversário preenchido na ficha do cliente.',
        'condicional' => 'Peças que o cliente leva para provar em casa, com prazo e comprovante; o que não volta vira venda (número: dias de prazo sugeridos).',
        'consignacao_com_revendedora' => 'A revendedora leva as peças para vender: saída com a lista, acerto do que vendeu (vira venda) e volta do que sobrou.',
        'contagem_de_estoque' => 'Tela de contagem de estoque com leitor, por setor e sem fechar a loja; só a diferença aprovada mexe no saldo.',
        'crediario' => 'Venda de balcão em parcelas com carnê e promissória, renegociação das parcelas, quem pode comprar na ficha, e a dívida recebida entra no turno do caixa, pela ordem do vencimento, com baixa no Financeiro. Também desfaz recebimento na Visão Unificada.',
        'juros_no_crediario' => 'Receber parcela vencida, pelo Financeiro, pela ficha do cliente ou pela venda, soma a multa e os juros da loja, e o acréscimo entra como receita à parte. Quem não pode dispensar também não os apaga mudando a data, o prazo ou o vencimento.',
        'crediario_multa_pct' => 'Multa da parcela vencida, em % do valor, cobrada uma vez (número, até 2 casas).',
        'crediario_juros_mes_pct' => 'Juros da parcela vencida, em % ao mês, contados por dia de atraso (número, até 2 casas).',
        'parcelas_na_compra' => 'Compra em parcelas (30/60/90 ou datas e valores): uma conta a pagar por parcela.',
        'colecao' => 'A peça ganha coleção e estação no cadastro, a remarcação filtra por elas e aparece o relatório Desempenho da coleção.',
        'remanejamento' => 'Aparece a sugestão de mandar tamanho parado de uma loja para a loja que vende, e o recolhimento da coleção.',
        'grade_cruzada' => 'O cadastro de produto monta a grade sozinho: escolhe as cores e uma grade de tamanhos e gera todos os pares.',
        'minimo_maximo' => 'Mínimo e máximo por loja, tamanho e cor, com sugestão de repor por transferência ou por requisição de compra.',
        'leve_pague' => 'Campanha "leve 3, pague 2": as peças mais baratas do grupo saem de graça no caixa, e a troca credita o valor rateado.',
        'cupom' => 'Cupom de desconto por código na venda, com cadastro, validade e limite de usos.',
        'cupom_de_presente' => 'Imprime o cupom de presente (sem preço), e a troca dá o vale a quem trouxe o presente.',
        'vale_presente' => 'Vende vale-presente com código e saldo, e aceita como pagamento na venda.',
        'metas_da_loja' => 'Painel do mês com meta por vendedora e por loja; a comissão por faixa da folha passa a descontar devolução.',
        'lista_da_vez' => 'Fila das vendedoras do dia, com o motivo de quem saiu sem comprar e a taxa de conversão.',
        'entrada_xml' => 'A nota do fornecedor (XML) vira compra depois de conferida: casa ou cria a peça, abre por cor e tamanho e não entra duas vezes.',
        'markup_na_compra' => 'Na compra recebida, sugere o preço de venda pelo custo mais o markup da loja, com final ,90; a pessoa aceita ou recusa (número: % de markup).',
        'pack_na_compra' => 'Pack de fábrica (caixa 1P-2M-2G-1GG): na compra, a caixa abre em peças por tamanho.',
        'alcada_na_compra' => 'Tela para definir até que valor cada nível aprova o pedido de compra.',
        'consignado_do_fornecedor' => 'Mercadoria consignada pelo fornecedor: entra sem dívida, paga o que vendeu e devolve o resto.',
        'distribuir_compra' => 'Divide a compra recebida entre as lojas, por tamanho e cor, e gera as transferências de uma vez.',
        'qualidade_no_recebimento' => 'Confere a qualidade da compra recebida, por amostra; o reprovado sai do estoque para devolver ao fornecedor (número: % da amostra).',
        'receber_conferindo' => 'Receber transferência contando peça por peça: a falta fica registrada e a gerente diz se voltou, se perdeu ou se apareceu.',
        'dados_do_cliente' => 'Na ficha do cliente: registra o que ele autoriza receber e apaga os dados pessoais quando ele pede, guardando as vendas.',
        'link_de_pagamento' => 'Link para o cliente pagar a parcela por Pix ou boleto, com baixa automática (precisa da conta de cobrança ligada).',
        'pix_confirmado_no_caixa' => 'O caixa mostra o QR do Pix e só conclui a venda quando o banco confirma (precisa da conta de cobrança ligada).',
        'frente_de_caixa' => 'Nova venda abre na frente de caixa: fotos das peças, carrinho sempre à vista, venda suspensa, troca e caixa do dia na mesma tela.',
        'venda_sem_internet' => 'Quando a internet cai, o caixa guarda a venda paga no navegador e envia ao voltar, sem repetir.',
        'compra_da_funcionaria' => 'Compra da funcionária com desconto e limite próprios, paga na hora ou descontada na folha do mês.',
        'ajuste_de_peca' => 'Manda a peça vendida para a costureira, com prazo e valor (ou cortesia), e mostra os prontos com o aviso escrito.',
        'reserva_com_sinal' => 'Guarda a peça para o cliente com sinal e prazo; vira venda abatendo o sinal, ou volta ao estoque (número: dias de prazo sugeridos).',
        'pedido_online' => 'Pedido do WhatsApp, do Instagram ou do catálogo com peça reservada, entrega ou retirada, até entregue.',
        'devolver_na_hora' => 'Na devolução de venda já paga, a cliente pode levar o dinheiro na hora: sai do caixa de quem recebe a peça, até o que entrou em dinheiro, Pix ou cartão.',
        'troca_de_outra_loja' => 'Quem atende em uma loja acha pelo número a venda feita em outra e recebe a troca: a peça entra na loja que recebeu.',
        'texto_da_peca_com_ia' => 'A IA escreve a descrição da peça e a legenda do post, pela foto e pelo cadastro, para você revisar. Conta no limite de IA.',
        'peca_pela_foto' => 'No cadastro de peça, a IA sugere nome, categoria e descrição pela foto. Preço e grade são seus. Conta no limite de IA.',
        'compra_pela_foto' => 'A IA lê a foto da nota ou do pedido do fornecedor e monta a compra pendente para conferir. Conta no limite de IA.',
        'resposta_sugerida' => 'A IA sugere a resposta para a cliente que pergunta tamanho ou se tem; quem manda é você. Conta no limite de IA.',
        'peca_de_outra_loja' => 'Vender ou reservar a peça que está em outra loja: ela separa e entrega, e o saldo sai de lá.',
        'pedido_do_site_na_loja' => 'O pedido do site ou do marketplace sai da loja escolhida (sugere a que tem a peça e mais saldo), para retirada ou envio.',
        'mais_vendidas_por_tamanho' => 'Tela com as peças mais vendidas e as encalhadas, por tamanho e cor, por loja e período.',
        'veste_diferente' => 'Aponta a peça que as clientes trocam quase sempre pelo tamanho de cima, ou de baixo.',
        'resumo_da_loja' => 'O dia da loja numa tela e um aviso no sino toda manhã: vendido, comparação com a semana passada e pendências.',
        'aviso_de_tamanho' => 'Avisa no sino o tamanho que vende e acabou, ou dura menos de 7 dias, com a reposição já montada para aprovar.',
        'fechamento_da_rede' => 'Uma tela com o dia de todas as lojas: vendido, recebido, pendências (caixa, transferência, venda sem receber) e quem fechou.',
        'venda_dividida' => 'Dividir a venda entre vendedoras, e a comissão de cada uma soma as vendas dela em todas as lojas (relatório, folha e metas).',
        'combina_com' => 'No atendimento, mostra o que costuma sair junto com a peça e tem saldo.',
        'tamanho_da_cliente' => 'No atendimento, diz o tamanho da cliente pelo que ela comprou e não devolveu.',
        'contagem_rotativa' => 'A contagem sugere todo dia até 50 itens: o que mais vende é contado todo mês, o meio a cada 3 meses e o resto a cada 6.',
        'fora_do_padrao' => 'Alerta de desconto, cancelamento e devolução muito acima do normal, por vendedora e por loja, com as vendas de cada caso.',
        'remarcacao_programada' => 'Sugere remarcar a peça parada pelas faixas de dias e giro que você define; você aprova a lista e o dia, e o preço muda sozinho nele.',
        'estoque_de_seguranca' => 'O site e o marketplace recebem o saldo menos as peças guardadas e as reservadas, tamanho por tamanho.',
        'saldo_no_mercado_livre' => 'O saldo vai para o anúncio do Mercado Livre sempre que muda (precisa da conta conectada).',
        'orcamento_de_compra' => 'Verba de compra por coleção: mostra o que já chegou, o que está pedido e quanto ainda dá para comprar.',
        'previsao_de_compra' => 'Diz quanto comprar de cada tamanho, por loja, pelo ritmo de venda, pelos dias que faltou e pela época do ano.',
        'devolucao_pelo_correio' => 'Autorizar a devolução pelo correio do que foi comprado no site, com código, prazo para postar e conferência na chegada.',
        'grupos_de_lojas' => 'Junta lojas parecidas em grupos e escolhe de uma vez as peças que cada grupo vende.',
        'comparar_lojas' => 'Compara as lojas com o mesmo período do ano passado, só entre as que já vendiam nele.',
        'reposicao_do_salao' => 'Lista do que está no depósito da loja e falta no salão (número: quantas peças de cada tamanho expor).',
        'pedido_por_grade' => 'Na Nova venda, digita o pedido numa grade de tamanho e cor, e o preço cai conforme a quantidade do modelo.',
        'fidelidade_por_nivel' => 'O que a cliente comprou no período define o nível dela, e o nível multiplica os pontos (número: meses do período; 12 se só ligar).',
        'campanhas_da_loja' => 'Separa clientes por compra, tamanho e tempo sem comprar, e traz a lista do dia de quem chamar, com o texto pronto. Quem manda é você.',
        'repasse_do_marketplace' => 'Importa o extrato do marketplace e mostra o que ele pagou, o que não pagou, a comissão diferente e o devolvido. Só confere.',
        'inventario_rfid' => 'Na contagem de estoque, cola ou envia o que a leitora de RFID leu: cada etiqueta conta uma vez, e as desconhecidas aparecem.',
        'entradas_na_loja' => 'Quantas pessoas entraram por hora, digitado ou do contador, e quantas compraram.',
        'faccao' => 'Ordem de confecção com a grade inteira, remessa do tecido cortado para a facção, retorno com perda e a mão de obra a pagar.',
        'caixa_por_loja' => 'O dinheiro da venda só entra no caixa aberto na loja da venda. Recebido em outra loja, aparece ao lado, fora do turno.',
        'autoatendimento' => 'O cliente passa as próprias peças num terminal da loja e paga no Pix ou no caixa; a atendente libera, confere por amostra e recebe.',
        'franquia' => 'Franqueados com contrato: pedido de mercadoria pela grade, royalties e fundo de propaganda do mês, com a cobrança no Financeiro.',
        'tendencia_por_foto' => 'A IA lê as roupas das fotos que você separou, soma o que se repete e compara com o seu estoque e as suas vendas. Conta no limite de IA.',
        'foto_da_peca' => 'Recorta, clareia e põe fundo branco na foto da peça, no próprio navegador. Você aprova, e a original fica guardada.',
        'nota_da_condicional' => 'Prepara em rascunho a nota da peça que sai em condicional e a do que volta, e avisa do prazo de 60 dias do ICMS. Quem transmite é você, no Fiscal.',
        'transferencia_com_nota' => 'Transferência entre lojas de CNPJ diferente prepara a nota em rascunho, pelo custo, e quem recebe confere com ela. Quem transmite é você, no Fiscal.',
        'peca_vende_onde_chegou' => 'A peça que entra numa loja por compra, transferência, contagem ou troca passa a ser achada na venda de lá, sem marcar a loja no cadastro.',
        'acerto_entre_lojas' => 'Mostra quanto uma loja deve à outra quando o vale, a troca ou a parcela de uma foi feita na outra, e fecha o período.',
    ];

    /** As que só ligam com um número (o painel as marca como obrigatórias). */
    public const SO_LIGA_COM_NUMERO = ['bloqueio_por_atraso', 'crediario_multa_pct', 'crediario_juros_mes_pct', 'markup_na_compra'];

    public function ligada(int $businessId, string $regra): bool
    {
        return (bool) $this->valor($businessId, $regra);
    }

    /** Valor cru da regra (número de dias, por exemplo). Nulo = desligada. */
    public function valor(int $businessId, string $regra): mixed
    {
        $this->conhecida($regra);

        return $this->todas($businessId)[$regra] ?? null;
    }

    /** @return array<string, mixed> só o que a empresa gravou */
    public function todas(int $businessId): array
    {
        // value() lê a coluna crua (o cast do model não roda): JSON em texto.
        $bruto = Business::query()->whereKey($businessId)->value('common_settings');
        $config = is_array($bruto) ? $bruto : (array) json_decode((string) $bruto, true);

        return self::comoFoiGravado($config);
    }

    /**
     * Quem salvou as Configurações da empresa antes do UC-VLOJ-798 ficou com as regras em texto ("7", "1", "2.5").
     * Aqui voltam a número e a sim/não, para todos os que leem. O "1" era quase sempre a regra só ligada: vira
     * sim, menos nas que só ligam com número (1% de multa, 1 dia de tolerância).
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private static function comoFoiGravado(array $config): array
    {
        $regras = is_array($config[self::GRUPO] ?? null) ? $config[self::GRUPO] : [];
        foreach ($regras as $chave => $valor) {
            if (is_string($valor)) {
                $regras[$chave] = match (true) {
                    ! is_numeric($valor) => $valor !== '',
                    $valor === '1' && ! in_array($chave, self::SO_LIGA_COM_NUMERO, true) => true,
                    default => $valor + 0,
                };
            }
        }

        return $regras;
    }

    /**
     * Liga (true ou um número; percentual guarda 2 casas), ou desliga (false, zero ou nulo).
     *
     * @throws LojaException desligar com trabalho aberto na função
     */
    public function definir(int $businessId, string $regra, bool|int|float|null $valor): void
    {
        $this->conhecida($regra);
        if (is_float($valor)) {
            $valor = round($valor, 2);
        }
        // Travada: duas pessoas ligando regras diferentes ao mesmo tempo não apagam uma a escolha da outra.
        DB::transaction(function () use ($businessId, $regra, $valor) {
            $business = Business::query()->lockForUpdate()->findOrFail($businessId);
            $config = (array) ($business->common_settings ?? []);
            $regras = self::comoFoiGravado($config);
            $antes = $regras[$regra] ?? null;
            if ($valor === null || $valor === false || (is_numeric($valor) && (float) $valor <= 0.0)) {
                if (! empty($antes) && ($recusa = app(OQueSeguraAChave::class)->recusa($businessId, $regra, $regras)) !== null) {
                    throw new LojaException($recusa);
                }
                unset($regras[$regra]);
            } else {
                $regras[$regra] = $valor;
            }
            $config[self::GRUPO] = $regras;
            $business->common_settings = $config;
            $business->save();
            $depois = $regras[$regra] ?? null;
            if ($antes !== $depois) {
                // Quem ligou o quê e quando, pela tela ou pelo comando (sem pessoa = comando).
                activity(self::GRUPO)->performedOn($business)->withProperties(['regra' => $regra, 'antes' => $antes, 'depois' => $depois])
                    ->log($depois === null ? 'desligou' : 'ligou');
            }
        });
    }

    private function conhecida(string $regra): void
    {
        if (! array_key_exists($regra, self::REGRAS)) {
            throw new InvalidArgumentException("Regra de loja desconhecida: {$regra}");
        }
    }
}
