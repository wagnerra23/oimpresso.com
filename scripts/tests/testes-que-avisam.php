<?php

declare(strict_types=1);

/**
 * Diz o que a fila testes-que-avisam roda neste PR: só os casos do que ele tocou. Sem argumento, tudo (é a rodada da noite).
 *
 *   php scripts/tests/testes-que-avisam.php mudou.txt
 *
 * mudou.txt: os nomes do git diff e, dos arquivos de rota, as linhas mudadas. Saída, uma por linha, para o GITHUB_OUTPUT:
 *   salvar=<filtro do Pest>  ·  juntos=<filtro>  ·  rotas=<sim>  ·  algo=<sim>. Vazio é "não roda"; "." é tudo.
 */

/** Caso de tests/Feature/SalvarSemMexer => controller e pasta da tela que o fazem falhar. Confere-se em RotasDeEdicaoTest. */
const SALVAR = [
    '~Financeiro, editar o lançamento' => 'Financeiro/.*UnificadoController|Pages/Financeiro/Unificado|\bUnificadoController\b',
    'venda|orçamento na venda nova|entrega da venda' => '/Sell(Pos)?Controller|Pages/Sells/|views/(sell|sale_pos)/|\bSell(Pos)?Controller\b',
    'compra|compra na tela antiga' => '/PurchaseController|Pages/Purchase/|views/purchase/|\bPurchaseController\b',
    'produto|produto na tela antiga' => '/ProductController|Pages/Produto/|views/product/|\bProductController\b',
    'transferência' => '/StockTransferController|Pages/StockTransfer/|\bStockTransferController\b',
    'pedido de compra' => '/PurchaseOrderController|views/purchase_order/|\bPurchaseOrderController\b',
    'despesa' => '/ExpenseController|views/expense/|\bExpenseController\b',
    'pagamento em dinheiro|pagamento em cartão|pagamento na janela antiga' => '/TransactionPaymentController|Pages/TransactionPayment|views/transaction_payment/|\bTransactionPaymentController\b',
    'imposto' => '/TaxRateController|views/tax_rate/|\bTaxRateController\b',
    'grupo de impostos' => '/GroupTaxController|views/tax_group/|\bGroupTaxController\b',
    'unidade' => '/UnitController|views/unit/|\bUnitController\b',
    'marca' => '/BrandController|views/brand/|\bBrandController\b',
    'numeração de nota' => '/InvoiceSchemeController|views/invoice_scheme/|\bInvoiceSchemeController\b',
    'modelo de nota' => '/InvoiceLayoutController|views/invoice_layout/|\bInvoiceLayoutController\b',
    'categoria de despesa' => '/ExpenseCategoryController|views/expense_category/|\bExpenseCategoryController\b',
    'grupo de preço' => '/SellingPriceGroupController|views/selling_price_group/|\bSellingPriceGroupController\b',
    'garantia' => '/WarrantyController|views/warranties/|\bWarrantyController\b',
    'tipo de serviço' => '/TypesOfServiceController|views/types_of_service/|\bTypesOfServiceController\b',
    'conta' => '/AccountController|views/account/|\bAccountController\b',
    'tipo de conta' => '/AccountTypeController|views/account_types/|\bAccountTypeController\b',
    'variação' => '/VariationTemplateController|views/variation/|\bVariationTemplateController\b',
    'categoria de produto' => '/TaxonomyController|views/taxonomy/|\bTaxonomyController\b',
    'conta no Financeiro' => 'Financeiro/.*ContaBancariaController|Pages/Financeiro/ContasBancarias|\bContaBancariaController\b',
    'categoria do Financeiro' => 'Financeiro/.*CategoriaController|Pages/Financeiro/Categorias|\bCategoriaController\b',
    'plano de cobrança|cobrança recorrente' => 'RecurringBilling/(Http/|Resources/|Routes/)|Pages/RecurringBilling/',
    'regra de imposto' => 'NfeBrasil/Http/.*(Regra|Tributacao)|Pages/NfeBrasil/Tributacao',
    'desconto' => '/DiscountController|Pages/Discount|views/discount/|\bDiscountController\b',
    'cliente' => '/ContactController|Pages/Cliente/|views/contact/|\bContactController\b',
    'grupo de clientes' => '/CustomerGroupController|Pages/Cliente/Grupos|\bCustomerGroupController\b',
    'pessoa da Produção' => 'Producao/.*/PessoasController|Pages/Producao/Pessoas|\bPessoasController\b',
];

/** Caso de DinheiroEEstoqueJuntosTest => o que ele protege. */
const JUNTOS = [
    'no Financeiro em quatro telas|receber uma parte|desfazer o recebimento|conta a pagar' => 'Financeiro/(Http|Services)/.*(Unificado|Baixa|Titulo|Estorno)|\bUnificadoController\b',
    'recebimento na venda' => '/TransactionPaymentController|\bTransactionPaymentController\b',
    '\(\'despesa\'\)' => '/ExpenseController|\bExpenseController\b',
    'mesma compra' => '/PurchaseController|\bPurchaseController\b',
    'transferir com clique' => '/StockTransferController|\bStockTransferController\b',
    'da frota' => 'OficinaAuto/.*(GestaoOficinaController|FrotaDaOficina)|AgrupamentoDeTitulos|\bGestaoOficinaController\b',
    'mensalidade do sistema' => 'RecurringBilling/(Services|Console|Http)/',
];

if (PHP_SAPI !== 'cli' || ! in_array(realpath($_SERVER['argv'][0] ?? ''), [__FILE__], true)) {
    return; // incluído pelo teste que confere as listas
}
$texto = isset($argv[1]) ? (string) file_get_contents($argv[1]) : null;
$apoio = fn (string $arquivos): bool => $texto === null || preg_match("#^({$arquivos}|\\.github/workflows/testes-que-avisam|scripts/tests/testes-que-avisam)#m", $texto) === 1;
$casos = fn (array $lista): string => implode('|', array_keys(array_filter($lista, fn (string $onde): bool => preg_match("#{$onde}#", (string) $texto) === 1)));

$salvar = $apoio('tests/Feature/SalvarSemMexer/|tests/Support/(FormularioBlade|FotoDoBanco|RegistroCheio|SalvaSemMexer|TelaDeVerdade)') ? '.' : $casos(SALVAR);
// No nome do caso, o Pest põe o dado entre aspas e parênteses: ('venda'). Com ~ na frente é o título do teste.
if ($salvar !== '' && $salvar !== '.') {
    $salvar = '/('.implode('|', array_map(fn (string $c): string => $c[0] === '~' ? substr($c, 1) : "\\('{$c}'\\)", explode('|', $salvar))).')/u';
}
$juntos = $apoio('tests/Feature/Concorrencia/DinheiroEEstoque|tests/Support/(CorridaDeCaixas|CenarioDoDinheiro|TelasJuntas|pedido_em_outro_processo|SuprimentosFixture|OficinaFixture)') ? '.' : $casos(JUNTOS);
$juntos === '' || $juntos === '.' || $juntos = "/({$juntos})/u";
$rotas = $texto === null || preg_match('#^(app/Http/Controllers/|Modules/\w+/Http/Controllers/|Modules/\w+/Api/|routes/|Modules/\w+/Routes/|tests/Support/(OutraPessoaAntes|AbertasDeProposito|FotoDoBanco|OQueMudou)|tests/Feature/Architecture/(RotaQueGrava|rotas-)|\.github/workflows/testes-que-avisam)#m', $texto) === 1 ? 'sim' : '';

echo "salvar={$salvar}\njuntos={$juntos}\nrotas={$rotas}\nalgo=".($salvar.$juntos.$rotas === '' ? '' : 'sim')."\n";
