<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use Illuminate\Support\Facades\DB;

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
    ];

    public function ligado(int $businessId, string $recurso): bool
    {
        return isset(self::CATALOGO[$recurso]) && DB::table('fin_recursos')
            ->where('business_id', $businessId)->where('recurso', $recurso)->where('ligado', true)->exists();
    }

    public function exigir(int $businessId, string $recurso): void
    {
        abort_unless($this->ligado($businessId, $recurso), 404);
    }

    /** @return array<string, bool> todas as chaves, ligadas ou não */
    public function daEmpresa(int $businessId): array
    {
        $ligados = DB::table('fin_recursos')->where('business_id', $businessId)->where('ligado', true)->pluck('recurso')->flip();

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
