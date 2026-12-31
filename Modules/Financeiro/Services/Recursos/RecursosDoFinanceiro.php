<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Funções novas do Financeiro, ligadas por empresa (US-FIN-099). Todas nascem DESLIGADAS: sem linha em `fin_recursos`, ou
 * com `ligado` = 0, a tela não muda e a rota da função responde 404.
 *
 * Tier 0 (ADR 0093): o `$businessId` é sempre recebido e filtrado.
 */
final class RecursosDoFinanceiro
{
    /** @var array<string, array{0: string, 1: string}> chave => [nome, o que passa a acontecer] */
    public const CATALOGO = [
        'acrescimos_na_baixa' => ['Juros, multa e desconto na baixa', 'Ao receber ou pagar, os acréscimos e o desconto entram separados do valor da conta.'],
        'caixa_movimentos' => ['Sangria e suprimento', 'Retirada e reforço de dinheiro mudam o esperado do caixa, com motivo e conta de destino.'],
        'caixa_conferencia' => ['Conferência do caixa', 'O fechamento guarda a sobra ou a falta de cada forma de pagamento.'],
        'conciliar_baixando' => ['Conciliar já dando baixa', 'Confirmar a linha do extrato dá baixa na conta. Uma linha pode pagar várias contas. Desfazer tira a baixa.'],
        'lancar_do_extrato' => ['Lançar pela linha do extrato', 'Tarifa e outros lançamentos nascem pagos, direto da linha do banco.'],
        'baixa_automatica' => ['Baixa automática pelo extrato', 'Quando só uma conta bate com a linha, em valor, lado e data, a baixa é feita sozinha.'],
        'acrescimos_na_segunda_via' => ['Juros e multa na segunda via', 'O boleto novo de uma conta vencida sai com o acréscimo do atraso.'],
        'perda' => ['Dar a dívida como perda', 'A conta sai do que há a receber sem contar como dinheiro recebido.'],
        'sugerir_categoria' => ['Sugerir a categoria', 'Ao lançar, sugere a categoria mais usada com aquela pessoa.'],
        'avisar_repetido' => ['Avisar lançamento repetido', 'Antes de gravar, mostra a conta igual que já existe.'],
        // Rotinas com prévia (US-FIN-100), em /financeiro/rotinas
        'renegociar' => ['Renegociar dívida', 'Troca contas em aberto de um cliente por parcelas novas, com acréscimo se houver.'],
        'importar_planilha' => ['Importar contas de uma planilha', 'Mostra os erros linha por linha antes de gravar.'],
        'reter_imposto' => ['Reter imposto de um pagamento', 'Desconta o imposto do que vai ao fornecedor e lança a guia a pagar.'],
        'reembolso' => ['Reembolso de funcionário', 'A despesa vira conta a pagar ao funcionário e espera aprovação.'],
        'centros_de_custo' => ['Dividir entre centros de custo', 'Reparte uma conta entre centros, por percentual, com a soma fechando.'],
        'cheques' => ['Cheques', 'Guarda o cheque pré-datado, deposita e trata a devolução.'],
        'promessas' => ['Promessa de pagamento', 'Anota o que o cliente prometeu e para quando.'],
        'reajuste' => ['Reajustar mensalidades', 'Aplica um percentual às assinaturas escolhidas, com prévia.'],
        'comissao_do_mes' => ['Fechar a comissão do mês', 'Lança a conta a pagar de cada vendedor sobre o que foi recebido.'],
        'orcamento' => ['Orçamento', 'Previsto contra realizado por conta, mês a mês.'],
        'fechar_mes' => ['Fechar o mês', 'Nada mais entra nem muda em mês fechado. Reabrir pede motivo.'],
        'emprestimos' => ['Empréstimos', 'Lança as parcelas com o principal separado dos juros e mostra o saldo devedor.'],
        'aplicacoes' => ['Aplicação e resgate', 'O dinheiro muda de lugar e só o rendimento vira receita.'],
        'antecipar' => ['Antecipar recebíveis', 'Baixa as contas antecipadas e lança a taxa como despesa.'],
        // Empresa grande (US-FIN-101)
        'cobradores' => ['Carteira por cobrador', 'Cada cliente com um cobrador, a meta do mês e quanto entrou.'],
        'alcada' => ['Alçada de pagamento', 'Conta a partir do limite nasce pedindo aprovação, e quem pediu não aprova.'],
        'dados_bancarios' => ['Dados bancários do fornecedor', 'Trocar a chave de pagamento pede a conferência de uma segunda pessoa.'],
        'lote_pagamentos' => ['Lote de pagamentos', 'Paga várias contas de uma vez pelo banco, só para chave conferida.'],
        'boletos_em_lote' => ['Boletos em lote', 'Emite o boleto de várias contas em fila, pela conta escolhida, sem repetir.'],
        'cartao' => ['Cartão: taxa e prazo', 'O que a operadora deve depositar e quando, e a conferência com o extrato.'],
        'regras_extrato' => ['Regra para linha que se repete', 'A linha do extrato com o texto escolhido já nasce lançada e classificada.'],
        'moeda' => ['Conta em moeda estrangeira', 'Guarda o valor na moeda, atualiza pela cotação e lança a variação.'],
        'contratos' => ['Contrato com medição', 'Cada medição vira conta a pagar ou a receber e desce o saldo do contrato.'],
        'protesto' => ['Protesto com prazo e aprovação', 'Separa as contas para protesto; outra pessoa aprova. O envio ao cartório é seu.'],
        'cartao_parcelado' => ['Cobrar no cartão em várias vezes', 'Cria a página do Asaas em que o cliente paga a conta no cartão, em até 12 vezes.'],
        'negativacao' => ['Negativar pelo Asaas', 'Depois da aprovação e do prazo dado ao cliente, pede a negativação da cobrança vencida; paga a conta, pede a retirada.'],
        'grupo' => ['Empresas do mesmo dono', 'Junta o resultado de empresas que aceitaram, sem contar duas vezes o que uma cobra da outra.'],
        'devedores' => ['Quem deve', 'Quanto cada um deve e há quantos dias, por pessoa, loja, vendedor ou cobrador.'],
        'saldo_diario' => ['Saldo por dia', 'O movimento de cada dia de uma conta, com o saldo que passa para o seguinte.'],
        'resultado_recebido' => ['Resultado pelo que foi vendido e pelo que foi recebido', 'As duas contas lado a lado, por conta do plano.'],
        'resultado_por_centro' => ['Resultado por loja e por centro de custo', 'Receitas e gastos de cada um no mês.'],
        'provisao' => ['Provisão para perda', 'Quanto da dívida deve se perder, por faixa de atraso.'],
        'cenarios' => ['Cenários de caixa', 'O caixa dos próximos dias se atrasarem, se vender menos ou se entrar um gasto, explicado em português.'],
        'gasto_fora' => ['Gasto fora do normal', 'Contas bem acima do que se costuma pagar àquela pessoa.'],
        'indicios' => ['Conferir antes de pagar', 'Favorecido novo, conta parecida, valor quebrado, fora de hora ou logo abaixo do limite.'],
        'dados_da_pessoa' => ['Dados de cobrança de uma pessoa', 'Tudo o que o financeiro guarda dela, para entregar a pedido.'],
        'pausar_lembretes' => ['Pausar os lembretes de um cliente', 'Quem negociou não recebe lembrete até a data combinada; promessa de pagamento também pausa.'],
        'comissao_por_faixa' => ['Comissão por faixa e do gerente', 'O percentual muda conforme o recebido no mês, e o gerente ganha sobre o total.'],
        'devolver_pix' => ['Devolver um Pix', 'Devolve pelo banco o Pix inteiro ou uma parte, e a conta volta a ficar em aberto.'],
        'boletos_recebidos' => ['Boletos emitidos contra a empresa', 'Os que o banco avisou, para lançar a pagar ou descartar.'],
        'banco_reserva' => ['Banco de reserva para o boleto', 'Se o banco da vez recusar a conexão, o boleto sai pela conta de reserva.'],
        'dividir_recebimento' => ['Dividir o recebimento com parceiro', 'Uma parte de cada cobrança pelo Asaas vai direto para a conta do parceiro.'],
        'exportar_arquivo' => ['Relatório grande em arquivo', 'Monta a planilha das contas em segundo plano e avisa quando estiver pronta.'],
        'chave_de_integracao' => ['Cobrança por outro sistema', 'Uma chave própria para outro sistema criar e consultar cobrança. Dá para revogar.'],
        'por_loja' => ['Contas só da própria loja', 'Quem não tem acesso a todas as lojas vê só as contas das lojas dele. Empresa de uma loja só não limita ninguém. Loja desativada que já teve movimento conta, e fica para quem a tem marcada.'],
        'portal_do_contador' => ['Portal do contador', 'Cria a senha do contador, que vê o resultado e baixa os lançamentos, sem gravar nada.'],
        'aviso_do_dia' => ['Aviso da manhã', 'O que vence hoje e o que atrasou, no sino da pessoa escolhida.'],
        'trilha' => ['Trilha do financeiro', 'Registro encadeado do que foi feito: apagar ou mudar uma linha aparece.'],
        // Números que batem com o dinheiro (US-FIN-104)
        'estornar_na_tela' => ['Desfazer recebimento ou pagamento', 'Na conta já recebida ou paga, um botão desfaz com motivo e ela volta a ficar em aberto.'],
        'so_dinheiro' => ['Recebido e Pago só com dinheiro', 'Agrupar contas deixa de somar no Recebido e na base do DAS, e a despesa paga em Despesas entra no Pago.'],
        'saldo_da_conta' => ['A baixa move o saldo da conta', 'Receber ou pagar aqui muda o saldo da conta escolhida; desfazer devolve.'],
        'saldo_previsto_do_periodo' => ['Saldo previsto sem saldo do banco', 'Quando nenhuma conta tem o saldo informado, o previsto soma o que já entrou e saiu no período, e não só o que falta.'],
        'gaveta_completa' => ['Tudo o que é pago em dinheiro passa pela gaveta', 'Receber venda antiga ou pagar despesa em dinheiro, com o caixa aberto, entra no esperado do caixa.'],
        'juros_no_resultado' => ['Juros e multa no resultado', 'Os juros e a multa recebidos ou pagos aparecem no resultado do mês da baixa.'],
        // Resultado para quem decide (US-FIN-105)
        'resultado_mes_a_mes' => ['Resultado mês a mês', 'Doze meses lado a lado, uma coluna por mês.'],
        'abrir_linha_do_resultado' => ['Abrir uma linha do resultado', 'Os lançamentos que formam a linha, com a soma conferida contra a tela.'],
        'conferir_com_contador' => ['Conferir com o contador', 'Os números que ele mandou contra os daqui, linha por linha, com as diferenças.'],
        'regua_por_grupo' => ['Lembrete por tipo de cliente', 'Cada grupo de clientes com os seus dias, ou sem lembrete nenhum.'],
        'pessoa_da_origem' => ['A conta acompanha a pessoa da compra ou da venda', 'Trocar o fornecedor da compra ou o cliente da venda troca também a pessoa e o nome na conta. O nome escrito à mão fica.'],
        'por_conta' => ['Conta bancária só para quem você escolher', 'Quem não está na lista não vê a conta nem recebe, paga ou concilia por ela.'],
    ];

    private static bool $instalado = false;

    /** Entre o código novo no ar e a migração, a tabela ainda não existe: vale tudo desligado, sem erro na tela. */
    public static function instalado(): bool
    {
        $tem = self::$instalado || Schema::hasTable('fin_recursos');
        self::$instalado = $tem && DB::connection()->getDriverName() === 'mysql'; // no sqlite dos testes a tabela vai e volta

        return $tem;
    }

    public function ligado(int $businessId, string $recurso): bool
    {
        return isset(self::CATALOGO[$recurso]) && self::instalado() && DB::table('fin_recursos')
            ->where('business_id', $businessId)->where('recurso', $recurso)->where('ligado', true)->exists();
    }

    /** Está ligada ou já esteve: o que a função começou precisa terminar, mesmo depois de desligada. */
    public function jaLigou(int $businessId, string $recurso): bool
    {
        return self::instalado() && DB::table('fin_recursos')->where('business_id', $businessId)->where('recurso', $recurso)->exists();
    }

    public function exigir(int $businessId, string $recurso): void
    {
        abort_unless($this->ligado($businessId, $recurso), 404);
    }

    /** @return array<string, bool> todas as chaves, ligadas ou não */
    public function daEmpresa(int $businessId): array
    {
        $ligados = self::instalado() ? DB::table('fin_recursos')->where('business_id', $businessId)->where('ligado', true)->pluck('recurso')->flip() : collect();

        return collect(self::CATALOGO)->map(fn ($v, string $chave) => $ligados->has($chave))->all();
    }

    /** @return array<string, mixed> */
    public function opcoes(int $businessId, string $recurso): array
    {
        return (array) json_decode((string) DB::table('fin_recursos')->where('business_id', $businessId)->where('recurso', $recurso)->value('opcoes'), true);
    }

    /** @param array<string, mixed>|null $opcoes null = mantém as que há */
    public function definir(int $businessId, string $recurso, bool $ligado, ?int $userId = null, ?array $opcoes = null): void
    {
        if (! isset(self::CATALOGO[$recurso])) {
            throw new \DomainException("Função desconhecida: {$recurso}.");
        }
        DB::table('fin_recursos')->upsert(
            [['business_id' => $businessId, 'recurso' => $recurso, 'ligado' => $ligado, 'opcoes' => $opcoes === null ? null : json_encode($opcoes),
                'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]],
            ['business_id', 'recurso'],
            [...['ligado', 'user_id', 'updated_at'], ...($opcoes === null ? [] : ['opcoes'])],
        );
    }
}
