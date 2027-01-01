<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\RegistroCheio;
use Tests\Support\SalvaSemMexer;

uses(DatabaseTransactions::class, RegistroCheio::class, SalvaSemMexer::class);

beforeEach(fn () => $this->prepararEmpresa());

it('conta, cobrança, regra de imposto e cadastro em React: salvar sem mexer não muda nada', function (string $caso) {
    $plano = fn (): int => $this->cheia('rb_plans', ['name' => 'SSM Plano', 'slug' => 'ssm-'.uniqid(), 'ciclo' => 'monthly', 'ciclo_dias' => null, 'fiscal_type' => 'nfe', 'fiscal_cfop' => '5102', 'fiscal_servico' => null, 'valor' => 199.9]);
    $this->provar($caso, match ($caso) {
        'conta no Financeiro' => (function ($id) {
            $this->nova('fin_contas_bancarias', ['account_id' => $id, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '00000000000191', 'beneficiario_razao_social' => 'Teste SSM']);

            return ['rota' => 'financeiro/contas-bancarias/{accountId}/cadastro', 'url' => "/financeiro/contas-bancarias/{$id}/cadastro", 'tela' => '/financeiro/contas-bancarias', 'roteiro' => 'editar na lista', 'dados' => ['nome' => 'SSM Conta']];
        })(
            $this->cheia('accounts', ['name' => 'SSM Conta', 'is_closed' => 0, 'account_type_id' => $this->cheia('account_types'), 'account_details' => json_encode([['label' => 'Pix', 'value' => 'chave ssm']])])),
        'categoria do Financeiro' => (fn ($id) => ['rota' => 'financeiro/categorias/{id}', 'url' => "/financeiro/categorias/{$id}", 'tela' => '/financeiro/categorias', 'roteiro' => 'editar na lista', 'dados' => ['nome' => 'SSM Categoria']])(
            $this->cheia('fin_categorias', ['nome' => 'SSM Categoria', 'tipo' => 'receita', 'cor' => '#FF6B6B', 'plano_conta_id' => $this->nova('fin_planos_conta', ['codigo' => '9.9.99.1', 'nome' => 'SSM Plano', 'tipo' => 'receita', 'nivel' => 4, 'natureza' => 'credito', 'aceita_lancamento' => 1])])),
        'plano de cobrança' => (fn ($id) => ['rota' => 'recurring-billing/planos/{id}', 'url' => "/recurring-billing/planos/{$id}", 'tela' => "/recurring-billing/planos/{$id}/editar", 'roteiro' => 'salvar'])($plano()),
        'cobrança recorrente' => (fn ($id) => ['rota' => 'recurring-billing/{id}', 'url' => "/recurring-billing/{$id}", 'tela' => '/recurring-billing', 'roteiro' => 'cobrança: editar pela ficha', 'dados' => ['nome' => 'Contato SSM']])(
            $this->cheia('rb_subscriptions', ['contact_id' => $this->contato(), 'plan_id' => $plano(), 'status' => 'active', 'payment_method' => 'boleto', 'start_date' => '2026-11-10', 'next_due_date' => today()->addDays(9), 'billing_anchor_date' => '2026-11-10',
                'paused_at' => null, 'paused_until' => null, 'canceled_at' => null, 'cancelar_em' => null, 'trial_ends_at' => null, 'churn_reason' => null, 'envio_chave' => null, 'reajuste_indice' => 'ipca', 'renovacao' => 'automatica', 'nivel_atendimento' => null,
                'metadata' => json_encode(['valor' => 189.9, 'ssm' => 'guardado por outro módulo'])])),
        // Editar a regra cria uma versão nova e encerra a antiga (R-NFE-019): o que não pode é a nova sair diferente.
        'regra de imposto' => (fn ($id) => ['podeMudar' => ['nfe_fiscal_rules', 'nfe_fiscal_rules.valida_ate', 'nfe_revisoes_contador'], 'depois' => function () use ($id) {
            $so = fn (object $r): array => array_diff_key((array) $r, array_flip(['id', 'valida_de', 'valida_ate', 'versao_origem_id', 'created_at', 'updated_at']));
            expect($so(DB::table('nfe_fiscal_rules')->where('id', '>', $id)->orderByDesc('id')->first()))->toEqual($so(DB::table('nfe_fiscal_rules')->find($id)));
        }, 'rota' => 'nfe-brasil/tributacao/regras/{id}', 'url' => "/nfe-brasil/tributacao/regras/{$id}", 'tela' => "/nfe-brasil/tributacao/regras/{$id}/edit", 'roteiro' => 'salvar'])(
            $this->cheia('nfe_fiscal_rules', ['ncm' => '39269090', 'cfop' => '5102', 'uf_origem' => 'SC', 'uf_destino' => 'PR', 'crt' => 1, 'csosn' => '102', 'cst' => null, 'cst_pis' => '49', 'cst_cofins' => '49', 'cst_ibs' => '000', 'cst_cbs' => '000', 'c_class_trib' => '000001',
                'aliquota_icms' => 0.1701, 'aliquota_pis' => 0.0065, 'aliquota_cofins' => 0.03, 'aliquota_ipi' => 0.0325, 'aliquota_ibs' => 0.001, 'aliquota_cbs' => 0.009, 'mva' => 0.4, 'fcp' => 0.02, 'reducao_base' => 0.3333, 'valida_de' => '2026-01-01', 'valida_ate' => '2027-12-31', 'metadata' => json_encode(['origem' => 'SSM']), 'c_benef' => 'SC850001'])),
        'desconto' => (fn ($id) => ['rota' => 'discount/{discount}', 'url' => "/discount/{$id}", 'tela' => '/discount', 'roteiro' => 'editar na lista', 'dados' => ['nome' => 'SSM Desconto']])(
            $this->cheia('discounts', ['name' => 'SSM Desconto', 'brand_id' => $this->cheia('brands'), 'category_id' => $this->cheia('categories', ['category_type' => 'product', 'parent_id' => 0]), 'location_id' => $this->local, 'discount_type' => 'percentage',
                'discount_amount' => 7.5, 'starts_at' => '2026-11-01 08:30:00', 'ends_at' => '2027-02-01 18:15:00', 'spg' => null])),
        'cliente' => (fn ($id) => ['rota' => 'contacts/{contact}', 'url' => "/contacts/{$id}", 'tela' => "/contacts/{$id}/edit", 'roteiro' => 'salvar'])(
            $this->cheia('contacts', ['type' => 'customer', 'contact_type' => 'business', 'contact_status' => 'active', 'contact_id' => 'SSM-9', 'email' => 'ssm@exemplo.test', 'pay_term_type' => 'days', 'cpf_cnpj' => null, 'indicador_ie' => 9, 'regime' => 'simples', 'inscricao_estadual' => null, 'dob' => '1990-05-05',
                'customer_group_id' => $this->cheia('customer_groups', ['price_calculation_type' => 'percentage'])])),
        'grupo de clientes' => (fn ($id) => ['rota' => 'customer-group/{customer_group}', 'url' => "/customer-group/{$id}", 'tela' => '/customer-group', 'roteiro' => 'editar no menu da linha', 'dados' => ['nome' => 'SSM Grupo']])(
            $this->cheia('customer_groups', ['name' => 'SSM Grupo', 'price_calculation_type' => 'percentage', 'amount' => 7.25])),
        'pessoa da Produção' => (function () {
            config(['constants.administrator_usernames' => $this->eu->username]); // o pacote da empresa não é o assunto daqui
            DB::table('users')->where('id', $this->eu->id)->update(['first_name' => 'SSM', 'last_name' => 'Pessoa']);
            $posto = $this->nova('pcp_postos', ['codigo' => 'SSM-'.uniqid(), 'nome' => 'SSM Posto', 'setor' => 'SSM Impressão', 'tipo_custo' => 'maquina', 'custo_hora' => 30, 'horas_por_dia' => 8]);
            $this->nova('pcp_posto_operadores', ['posto_id' => $posto, 'user_id' => $this->eu->id]);
            $this->nova('pcp_pessoas', ['user_id' => $this->eu->id, 'setor' => 'SSM Acabamento', 'inicio' => '07:15:00', 'fim' => '12:45:00', 'updated_by' => $this->eu->id]);

            return ['rota' => 'producao/pessoas/{userId}', 'url' => "/producao/pessoas/{$this->eu->id}", 'tela' => '/producao/pessoas', 'roteiro' => 'editar na lista', 'dados' => ['nome' => 'SSM Pessoa']];
        })(),
    });
})->with(['conta no Financeiro', 'categoria do Financeiro', 'plano de cobrança', 'cobrança recorrente', 'regra de imposto', 'desconto', 'cliente', 'grupo de clientes', 'pessoa da Produção']);
