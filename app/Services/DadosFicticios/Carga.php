<?php

declare(strict_types=1);

namespace App\Services\DadosFicticios;

use App\BusinessLocation;
use App\InvoiceLayout;
use App\InvoiceScheme;
use App\Utils\BusinessUtil;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cria clientes, produtos, vendas, OS e contas fictícios numa empresa liberada pela `Trava`.
 *
 * Grava direto nas tabelas, sem os eventos do Eloquent: criar uma venda fictícia não emite nota, não cobra, não
 * avisa ninguém e não chama integração. Nenhum contato tem documento, e-mail ou telefone que exista.
 * Valores em centavos inteiros. Todo registro leva a MARCA, que é por onde a `Limpeza` o encontra.
 */
class Carga
{
    public const MARCA = 'DADO-TESTE-';

    public const NOME = '[TESTE] ';

    private const ESTOQUE_INICIAL = 100;

    private const CLIENTES = ['Gráfica Sol', 'Padaria Trigo Bom', 'Oficina Roda Certa', 'Loja Bem Vestir', 'Mercado da Praça', 'Clínica Boa Vida',
        'Escola Aprender', 'Restaurante Panela Cheia', 'Imobiliária Porta Aberta', 'Academia Corpo Leve', 'Pet Shop Amigo Fiel', 'Farmácia Central'];

    private const FORNECEDORES = ['Distribuidora de Lonas', 'Papelaria Atacado', 'Tintas e Cia'];

    /** @var list<array{string, int, int, bool}> nome, custo, preço (centavos), controla estoque */
    private const PRODUTOS = [
        ['Banner em lona 60x90', 2150, 5990, true], ['Adesivo em vinil A3', 480, 1590, true], ['Cartão de visita (100 un.)', 1290, 4500, true],
        ['Placa em PVC 40x60', 1875, 6250, true], ['Camiseta estampada', 1840, 4990, true], ['Caneca personalizada', 1115, 3490, true],
        ['Panfleto A5 (500 un.)', 5230, 14990, true], ['Crachá com cordão', 365, 1250, true],
        ['Criação de arte', 0, 12000, false], ['Instalação no local', 0, 18000, false],
    ];

    /** @var list<array{string, int, int, bool}> descrição, valor (centavos), dias até vencer, paga */
    private const CONTAS = [['Aluguel', 180000, -40, true], ['Energia', 42035, -25, true], ['Internet', 11990, -20, true], ['Aluguel', 180000, -10, true],
        ['Lona em rolo', 96540, -5, false], ['Energia', 43810, 5, false], ['Internet', 11990, 10, false], ['Aluguel', 180000, 20, false]];

    private const VENDAS = 30;

    private int $usuario;

    private int $local;

    private CarbonImmutable $hoje;

    public function __construct(private readonly int $empresa)
    {
        $this->hoje = CarbonImmutable::today();
    }

    /** @return list<string> tudo o que impede a carga agora */
    public function impedimentos(): array
    {
        $trava = new Trava($this->empresa);
        if (($motivos = $trava->empresa()) !== []) {
            return $motivos;
        }
        $motivos = $trava->envios();
        if ($this->usuarioAtivo() === null) {
            $motivos[] = 'A empresa não tem usuário ativo: crie um antes.';
        }
        if (DB::table('contacts')->where('business_id', $this->empresa)->where('contact_id', 'like', self::MARCA.'%')->exists()) {
            $motivos[] = 'Os dados fictícios já estão nesta empresa. Para refazer, limpe antes.';
        }

        return $motivos;
    }

    /** @return array<string, int> quantos registros a carga cria */
    public static function plano(): array
    {
        return ['clientes' => count(self::CLIENTES), 'fornecedores' => count(self::FORNECEDORES), 'produtos' => count(self::PRODUTOS),
            'vendas' => self::VENDAS, 'ordens de serviço' => 6, 'contas a pagar' => count(self::CONTAS)];
    }

    public function criar(): void
    {
        DB::transaction(function (): void {
            DB::table('business')->where('id', $this->empresa)->lockForUpdate()->first(['id']); // duas cargas juntas duplicariam tudo
            if (($motivos = $this->impedimentos()) !== []) {
                throw new Recusado($motivos);
            }
            $this->usuario = (int) $this->usuarioAtivo();
            $this->local = $this->garantirLoja();
            $this->garantirConsumidorFinal();
            $clientes = $this->contatos(self::CLIENTES, 'customer', 'C');
            $fornecedores = $this->contatos(self::FORNECEDORES, 'supplier', 'F');
            $this->vendas($clientes, $this->produtos());
            $this->ordensDeServico($clientes);
            $this->contasAPagar($fornecedores);
        });
    }

    private function usuarioAtivo(): ?int
    {
        return DB::table('users')->where('business_id', $this->empresa)->where('user_type', 'user')->where('status', 'active')
            ->whereNull('deleted_at')->orderBy('id')->value('id');
    }

    /** @param array<string, mixed> $dados */
    private function inserir(string $tabela, array $dados, ?CarbonImmutable $quando = null): int
    {
        return (int) DB::table($tabela)->insertGetId($dados + ['created_at' => $quando ?? now(), 'updated_at' => $quando ?? now()]);
    }

    /** A mudança de empresa leva loja e modelos de recibo. Sem eles nenhuma tela de venda abre. */
    private function garantirLoja(): int
    {
        $local = DB::table('business_locations')->where('business_id', $this->empresa)->whereNull('deleted_at')->orderBy('id')->value('id');
        if ($local !== null) {
            return (int) $local;
        }
        $esquema = InvoiceScheme::firstOrCreate(['business_id' => $this->empresa, 'is_default' => 1],
            ['name' => 'Padrão', 'scheme_type' => 'blank', 'prefix' => '', 'start_number' => 1, 'total_digits' => 4]);
        $modelo = InvoiceLayout::firstOrCreate(['business_id' => $this->empresa, 'is_default' => 1],
            ['name' => 'Padrão', 'invoice_no_prefix' => 'Venda nº', 'invoice_heading' => 'Comprovante de venda', 'sub_total_label' => 'Subtotal',
                'discount_label' => 'Desconto', 'tax_label' => 'Imposto', 'total_label' => 'Total', 'highlight_color' => '#000000', 'footer_text' => '',
                'invoice_heading_not_paid' => '', 'invoice_heading_paid' => '', 'total_due_label' => 'Falta pagar', 'paid_label' => 'Total pago',
                'show_payments' => 1, 'show_customer' => 1, 'customer_label' => 'Cliente', 'table_product_label' => 'Produto',
                'table_qty_label' => 'Quantidade', 'table_unit_price_label' => 'Preço unitário', 'table_subtotal_label' => 'Subtotal', 'date_label' => 'Data']);
        /** @var BusinessLocation $loja o docblock do addLocation diz `location`, classe que não existe */
        $loja = app(BusinessUtil::class)->addLocation($this->empresa, ['name' => self::NOME.'Loja', 'landmark' => 'Rua de Teste, 100',
            'city' => 'Cidade Teste', 'state' => 'SC', 'zip_code' => '0000000', 'country' => 'Brasil'], $esquema->id, $modelo->id);
        DB::table('permissions')->insertOrIgnore(['name' => "location.{$loja->id}", 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);

        return (int) $loja->id;
    }

    private function garantirConsumidorFinal(): void
    {
        if (! DB::table('contacts')->where('business_id', $this->empresa)->where('is_default', 1)->whereNull('deleted_at')->exists()) {
            $this->inserir('contacts', ['business_id' => $this->empresa, 'type' => 'customer', 'is_customer' => 1, 'name' => 'Consumidor final',
                'contact_id' => 'CONSUMIDOR', 'mobile' => '', 'is_default' => 1, 'credit_limit' => 0, 'created_by' => $this->usuario]);
        }
    }

    /** @param list<string> $nomes @return list<int> */
    private function contatos(array $nomes, string $tipo, string $letra): array
    {
        return array_map(fn (string $nome, int $i): int => $this->inserir('contacts', [
            'business_id' => $this->empresa, 'type' => $tipo, 'is_customer' => (int) ($tipo === 'customer'), 'is_supplier' => (int) ($tipo === 'supplier'),
            'name' => self::NOME.$nome, 'supplier_business_name' => $tipo === 'supplier' ? self::NOME.$nome : null,
            'contact_id' => self::codigo($letra, $i + 1), 'mobile' => '(00) 00000-0000', 'city' => 'Cidade Teste', 'state' => 'SC', 'country' => 'Brasil',
            'email_consent' => 0, 'whatsapp_consent' => 0, 'created_by' => $this->usuario,
        ]), $nomes, array_keys($nomes));
    }

    /** @return list<array{produto: int, variacao: int, compra: int|null, preco: int}> */
    private function produtos(): array
    {
        $unidade = (int) (DB::table('units')->where('business_id', $this->empresa)->whereNull('deleted_at')->orderBy('id')->value('id')
            ?? $this->inserir('units', ['business_id' => $this->empresa, 'actual_name' => 'Unidade', 'short_name' => 'un', 'allow_decimal' => 0, 'created_by' => $this->usuario]));

        return array_map(fn (array $p, int $i): array => $this->produto($i + 1, $unidade, ...$p), self::PRODUTOS, array_keys(self::PRODUTOS));
    }

    /** @return array{produto: int, variacao: int, compra: int|null, preco: int} */
    private function produto(int $n, int $unidade, string $nome, int $custo, int $preco, bool $controla): array
    {
        $sku = self::codigo('P', $n);
        $produto = $this->inserir('products', ['business_id' => $this->empresa, 'name' => self::NOME.$nome, 'type' => 'single', 'unit_id' => $unidade,
            'tax_type' => 'exclusive', 'enable_stock' => (int) $controla, 'alert_quantity' => $controla ? 10 : null, 'sku' => $sku,
            'woocommerce_disable_sync' => 1, 'created_by' => $this->usuario]);
        $grupo = $this->inserir('product_variations', ['name' => 'DUMMY', 'product_id' => $produto, 'is_dummy' => 1]);
        $variacao = $this->inserir('variations', ['name' => 'DUMMY', 'product_id' => $produto, 'sub_sku' => $sku, 'product_variation_id' => $grupo,
            'default_purchase_price' => self::reais($custo), 'dpp_inc_tax' => self::reais($custo),
            'profit_percent' => $custo > 0 ? round(($preco - $custo) * 100 / $custo, 4) : 0,
            'default_sell_price' => self::reais($preco), 'sell_price_inc_tax' => self::reais($preco)]);
        DB::table('product_locations')->insert(['product_id' => $produto, 'location_id' => $this->local]);
        if (! $controla) {
            return ['produto' => $produto, 'variacao' => $variacao, 'compra' => null, 'preco' => $preco];
        }

        $inicio = $this->hoje->subDays(120);
        $total = self::reais($custo * self::ESTOQUE_INICIAL);
        $entrada = $this->inserir('transactions', ['business_id' => $this->empresa, 'location_id' => $this->local, 'type' => 'opening_stock',
            'status' => 'received', 'payment_status' => 'paid', 'ref_no' => self::codigo('E', $n), 'opening_stock_product_id' => $produto,
            'transaction_date' => $inicio, 'total_before_tax' => $total, 'final_total' => $total, 'essentials_duration' => 0, 'created_by' => $this->usuario], $inicio);
        $compra = $this->inserir('purchase_lines', ['transaction_id' => $entrada, 'product_id' => $produto, 'variation_id' => $variacao,
            'quantity' => self::ESTOQUE_INICIAL, 'pp_without_discount' => self::reais($custo), 'purchase_price' => self::reais($custo),
            'purchase_price_inc_tax' => self::reais($custo), 'item_tax' => 0], $inicio);
        $this->inserir('variation_location_details', ['product_id' => $produto, 'product_variation_id' => $grupo, 'variation_id' => $variacao,
            'location_id' => $this->local, 'qty_available' => self::ESTOQUE_INICIAL]);

        return ['produto' => $produto, 'variacao' => $variacao, 'compra' => $compra, 'preco' => $preco];
    }

    /**
     * Uma venda a cada 3 dias, até hoje. Uma em cada três fica a receber, e aí nasce o título, como no sistema.
     *
     * @param list<int> $clientes
     * @param list<array{produto: int, variacao: int, compra: int|null, preco: int}> $produtos
     */
    private function vendas(array $clientes, array $produtos): void
    {
        for ($n = 1; $n <= self::VENDAS; $n++) {
            $data = $this->hoje->subDays((self::VENDAS - $n) * 3);
            $itens = [];
            foreach ([$n % count($produtos) => 1 + $n % 3, ($n * 3 + 1) % count($produtos) => 1] as $qual => $quantidade) {
                $itens[] = $produtos[$qual] + ['quantidade' => $quantidade];
            }
            $total = array_sum(array_map(static fn (array $i): int => $i['preco'] * $i['quantidade'], $itens));
            $aReceber = $n % 3 === 0;
            $cliente = $clientes[$n % count($clientes)];
            $venda = $this->inserir('transactions', ['business_id' => $this->empresa, 'location_id' => $this->local, 'type' => 'sell', 'status' => 'final',
                'payment_status' => $aReceber ? 'due' : 'paid', 'contact_id' => $cliente, 'invoice_no' => self::codigo('V', $n), 'is_direct_sale' => 1,
                'transaction_date' => $data, 'pay_term_number' => $aReceber ? 30 : null, 'pay_term_type' => $aReceber ? 'days' : null,
                'total_before_tax' => self::reais($total), 'final_total' => self::reais($total), 'essentials_duration' => 0, 'created_by' => $this->usuario], $data);
            foreach ($itens as $item) {
                $this->itemDaVenda($venda, $item, $data);
            }
            if (! $aReceber) {
                $this->inserir('transaction_payments', ['transaction_id' => $venda, 'business_id' => $this->empresa, 'amount' => self::reais($total),
                    'method' => ['cash', 'card', 'bank_transfer'][$n % 3], 'paid_on' => $data, 'payment_for' => $cliente,
                    'payment_ref_no' => self::codigo('R', $n), 'created_by' => $this->usuario], $data);

                continue;
            }
            $this->titulo(['numero' => self::codigo('R', $n), 'tipo' => 'receber', 'cliente_id' => $cliente, 'origem' => 'venda', 'origem_id' => $venda,
                'cliente_descricao' => self::NOME.self::CLIENTES[$n % count($clientes)]." · #V-{$venda}", 'observacoes' => self::MARCA.'venda'], $total, $data, $data->addDays(30));
        }
    }

    /** @param array{produto: int, variacao: int, compra: int|null, preco: int, quantidade: int} $item */
    private function itemDaVenda(int $venda, array $item, CarbonImmutable $data): void
    {
        $preco = self::reais($item['preco']);
        $linha = $this->inserir('transaction_sell_lines', ['transaction_id' => $venda, 'product_id' => $item['produto'], 'variation_id' => $item['variacao'],
            'quantity' => $item['quantidade'], 'unit_price_before_discount' => $preco, 'unit_price' => $preco, 'unit_price_inc_tax' => $preco, 'item_tax' => 0], $data);
        if ($item['compra'] === null) {
            return;
        }
        $this->inserir('transaction_sell_lines_purchase_lines', ['sell_line_id' => $linha, 'purchase_line_id' => $item['compra'], 'quantity' => $item['quantidade']], $data);
        DB::table('purchase_lines')->where('id', $item['compra'])->increment('quantity_sold', $item['quantidade']);
        DB::table('variation_location_details')->where('variation_id', $item['variacao'])->where('location_id', $this->local)->decrement('qty_available', $item['quantidade']);
    }

    /** @param list<int> $clientes */
    private function ordensDeServico(array $clientes): void
    {
        $situacoes = [];
        foreach (['Recebida', 'Em andamento', 'Pronta'] as $i => $nome) {
            $situacoes[] = DB::table('repair_statuses')->where('business_id', $this->empresa)->where('name', self::NOME.$nome)->value('id')
                ?? $this->inserir('repair_statuses', ['name' => self::NOME.$nome, 'color' => ['#6b7280', '#2563eb', '#16a34a'][$i], 'sort_order' => $i + 1,
                    'business_id' => $this->empresa, 'is_completed_status' => (int) ($i === 2)]);
        }
        for ($n = 1; $n <= self::plano()['ordens de serviço']; $n++) {
            $data = $this->hoje->subDays(14 - $n * 2);
            $this->inserir('repair_job_sheets', ['business_id' => $this->empresa, 'location_id' => $this->local, 'contact_id' => $clientes[$n],
                'job_sheet_no' => self::codigo('OS', $n), 'service_type' => 'carry_in', 'serial_no' => self::codigo('S', $n), 'status_id' => $situacoes[$n % 3],
                'delivery_date' => $data->addDays(7), 'defects' => '[{"value":"Defeito de teste"}]', 'estimated_cost' => self::reais(5000 + $n * 1250),
                'created_by' => $this->usuario], $data);
        }
    }

    /** @param list<int> $fornecedores */
    private function contasAPagar(array $fornecedores): void
    {
        $conta = $this->inserir('accounts', ['business_id' => $this->empresa, 'name' => self::NOME.'Conta fictícia', 'account_number' => self::MARCA.'0',
            'note' => self::MARCA.'conta', 'created_by' => $this->usuario]);
        $banco = $this->inserir('fin_contas_bancarias', ['business_id' => $this->empresa, 'account_id' => $conta, 'banco_codigo' => '000', 'agencia' => '0000',
            'carteira' => '00', 'beneficiario_documento' => 'TESTE', 'beneficiario_razao_social' => self::NOME.'Conta fictícia', 'ativo_para_boleto' => 0]);
        foreach (self::CONTAS as $i => [$descricao, $valor, $dias, $paga]) {
            $vence = $this->hoje->addDays($dias);
            $titulo = $this->titulo(['numero' => self::codigo('D', $i + 1), 'tipo' => 'pagar', 'cliente_id' => $fornecedores[$i % count($fornecedores)],
                'cliente_descricao' => self::NOME.$descricao, 'origem' => 'manual', 'observacoes' => self::MARCA.$descricao], $valor, $vence->subDays(15), $vence, $paga);
            if ($paga) {
                DB::table('fin_titulo_baixas')->insert(['business_id' => $this->empresa, 'titulo_id' => $titulo, 'conta_bancaria_id' => $banco,
                    'valor_baixa' => self::reais($valor), 'data_baixa' => $vence->toDateString(), 'meio_pagamento' => 'pix',
                    'idempotency_key' => self::codigo('B', $i + 1), 'observacoes' => self::MARCA.'baixa', 'created_by' => $this->usuario, 'created_at' => $vence]);
            }
        }
    }

    /** @param array<string, mixed> $dados */
    private function titulo(array $dados, int $valor, CarbonImmutable $emissao, CarbonImmutable $vence, bool $pago = false): int
    {
        return $this->inserir('fin_titulos', $dados + ['business_id' => $this->empresa, 'status' => $pago ? 'quitado' : 'aberto',
            'valor_total' => self::reais($valor), 'valor_aberto' => self::reais($pago ? 0 : $valor), 'emissao' => $emissao->toDateString(),
            'vencimento' => $vence->toDateString(), 'competencia_mes' => $emissao->format('Y-m'), 'created_by' => $this->usuario], $emissao);
    }

    private static function codigo(string $letra, int $n): string
    {
        return self::MARCA.$letra.str_pad((string) $n, 3, '0', STR_PAD_LEFT);
    }

    /** Centavos para o texto que o banco grava, sem passar por float. */
    private static function reais(int $centavos): string
    {
        return sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);
    }
}
