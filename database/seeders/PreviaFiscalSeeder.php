<?php

namespace Database\Seeders;

use App\Transaction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Só no ramo das fotos: a empresa fictícia 98 vira uma gráfica que emite nota, com três vendas.
 * FOTO_ESTADO troca só a configuração: `pronta`, `sem-ncm` ou `sem-certificado`. O certificado é gerado aqui e não vale na SEFAZ.
 */
class PreviaFiscalSeeder extends Seeder
{
    private const BIZ = 98;

    private const DONO = 98;

    private const CNPJ = '11222333000181'; // pii-allowlist (documento fictício)

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Seeder de foto não roda em produção.');
        }
        auth()->onceUsingId(self::DONO);
        session(['user.business_id' => self::BIZ, 'business.id' => self::BIZ]);
        $estado = (string) (getenv('FOTO_ESTADO') ?: 'pronta');
        if (! DB::table('transactions')->where('business_id', self::BIZ)->where('invoice_no', 'F-101')->exists()) {
            $this->empresa();
            $this->vendas();
        }
        // Duas notas recusadas pela SEFAZ, para o Retransmitir: a da venda F-101 e a da F-105, de cliente sem CPF.
        foreach (['F-101' => 501, 'F-105' => 502] as $venda => $numero) {
            $tx = DB::table('transactions')->where('business_id', self::BIZ)->where('invoice_no', $venda)->first();
            DB::table('nfe_emissoes')->updateOrInsert(['business_id' => self::BIZ, 'modelo' => '55', 'serie' => '1', 'numero' => $numero], ['transaction_id' => $tx->id, 'status' => 'rejeitada', 'cstat' => '778',
                'motivo' => 'Rejeição: Informado NCM inexistente', 'valor_total' => $tx->final_total, 'emitido_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('nfe_certificados')->where('business_id', self::BIZ)->update(['ativo' => ! str_ends_with($estado, 'certificado')]);
        DB::table('nfe_business_configs')->updateOrInsert(['business_id' => self::BIZ], ['regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
            'tributacao_default' => json_encode((str_starts_with($estado, 'sem-ncm') ? [] : ['ncm_default' => '49111090']) + ['cfop' => '5102', 'csosn' => '102'])]);
    }

    private function empresa(): void
    {
        $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
        DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => self::BIZ]);
        DB::table('business')->where('id', self::BIZ)->update(['name' => 'Gráfica Fictícia', 'date_format' => 'd/m/Y', 'time_format' => 24, 'cidade_id' => $cidade,
            'cnpj' => self::CNPJ, 'razao_social' => 'GRAFICA FICTICIA LTDA', 'ie' => '251040852', 'rua' => 'RUA B', 'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000',
            'enabled_modules' => json_encode(['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses', 'account'])]);
        DB::table('business_locations')->where('business_id', self::BIZ)->update(['state' => 'SC', 'name' => 'Loja Centro']);
        DB::table('users')->where('id', self::DONO)->update(['first_name' => 'Dona', 'last_name' => 'Fictícia']);

        $plano = DB::table('subscriptions')->where('business_id', self::BIZ)->where('status', 'approved')->orderByDesc('id')->first();
        DB::table('subscriptions')->where('id', $plano->id)->update(['package_details' => json_encode(['nfebrasil_module' => '1', 'fiscal_module' => '1', 'financeiro_module' => '1'] + (array) json_decode((string) $plano->package_details, true))]);

        $senha = bin2hex(random_bytes(8));
        $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $pedido = openssl_csr_new(['commonName' => 'GRAFICA FICTICIA LTDA:' . self::CNPJ], $chave, ['digest_alg' => 'sha256']);
        openssl_pkcs12_export(openssl_csr_sign($pedido, null, $chave, 365, ['digest_alg' => 'sha256']), $pfx, $chave, $senha);
        app(\Modules\NfeBrasil\Services\CertificadoService::class)->salvar(self::BIZ, base64_encode($pfx), $senha);
    }

    private function vendas(): void
    {
        $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => self::BIZ, 'created_by' => self::DONO, 'type' => 'customer', 'name' => 'Padaria Fictícia', 'contact_id' => 'CLI-0101',
            'tax_number' => '529.982.247-25', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', // pii-allowlist (documento fictício)
            'address_line_1' => 'Rua D', 'numero' => '5', 'neighborhood' => 'Centro', 'zip_code' => '88701000', 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $produto = $this->produto();
        $paga = $this->venda('F-101', 180, $cliente, $produto, 'paid');
        DB::table('transaction_payments')->insert(['transaction_id' => $paga->id, 'business_id' => self::BIZ, 'amount' => 180, 'method' => 'cash', 'is_return' => 0, 'paid_on' => now(),
            'created_by' => self::DONO, 'created_at' => now(), 'updated_at' => now()]);

        // A prazo em três vezes, com a função das parcelas ligada: a nota leva um vencimento por parcela.
        \Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal::definir(self::BIZ, ['parcelas']);
        $prazo = $this->venda('F-104', 300, $cliente, $produto, 'due');
        foreach ([30, 60, 90] as $i => $dias) {
            \Modules\Financeiro\Models\Titulo::create(['business_id' => self::BIZ, 'tipo' => 'receber', 'status' => 'aberto', 'moeda' => 'BRL', 'emissao' => now(), 'origem' => 'venda', 'origem_id' => $prazo->id,
                'numero' => 'F-104/' . ($i + 1), 'parcela_numero' => $i + 1, 'parcela_total' => 3, 'valor_total' => 100, 'valor_aberto' => 100, 'vencimento' => now()->addDays($dias)->toDateString(),
                'competencia_mes' => now()->format('Y-m'), 'created_by' => self::DONO, 'cliente_id' => $cliente]);
        }

        // Cliente sem CPF ou CNPJ: a NF-e não sai, a NFC-e sai.
        $semCpf = (int) DB::table('contacts')->insertGetId(['business_id' => self::BIZ, 'created_by' => self::DONO, 'type' => 'customer', 'name' => 'Cliente Fictício sem CPF', 'contact_id' => 'CLI-0105',
            'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->venda('F-105', 90, $semCpf, $produto, 'due');

        // Duas vendas num acerto só: 150,00 quitados com 135,00 no Pix e 15,00 de desconto.
        $titulo = fn (Transaction $v) => (int) app(\Modules\Financeiro\Services\TituloAutoService::class)->sincronizarDeTransacao($v)->id;
        $ids = array_map($titulo, [$this->venda('F-102', 100, $cliente, $produto, 'due'), $this->venda('F-103', 50, $cliente, $produto, 'due')]);
        $grupo = app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->agrupar(self::BIZ, $ids, self::DONO);
        $conta = DB::table('accounts')->insertGetId(['business_id' => self::BIZ, 'name' => 'Conta Fictícia', 'account_number' => '0001', 'created_by' => self::DONO, 'created_at' => now(), 'updated_at' => now()]);
        $banco = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => self::BIZ, 'account_id' => $conta, 'banco_codigo' => '077', 'carteira' => '112',
            'beneficiario_documento' => self::CNPJ, 'beneficiario_razao_social' => 'GRAFICA FICTICIA LTDA', 'created_at' => now(), 'updated_at' => now()]);
        DB::transaction(fn () => app(\Modules\Financeiro\Services\BaixaManual::class)
            ->gravar(\Modules\Financeiro\Models\Titulo::findOrFail($grupo['titulo_id']), $banco, null, 'pix', now()->toDateString(), self::DONO, '', ['desconto' => 15.0]));
        app(\Modules\Financeiro\Services\BaixaManual::class)->acertarOrigem(self::BIZ, $grupo['titulo_id']); // a tela do Financeiro faz o mesmo
    }

    /** @return array{0:int,1:int} */
    private function produto(): array
    {
        $unidade = (int) DB::table('units')->where('business_id', self::BIZ)->value('id');
        $id = (int) DB::table('products')->insertGetId(['name' => 'Banner fictício 60 x 90', 'business_id' => self::BIZ, 'type' => 'single', 'unit_id' => $unidade, 'sku' => 'BAN-01', 'barcode_type' => 'C128',
            'enable_stock' => 0, 'not_for_selling' => 0, 'is_inactive' => 0, 'tax_type' => 'exclusive', 'created_by' => self::DONO, 'created_at' => now(), 'updated_at' => now()]);
        $grade = DB::table('product_variations')->insertGetId(['product_id' => $id, 'name' => 'DUMMY', 'is_dummy' => 1]);
        $variacao = (int) DB::table('variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $id, 'product_variation_id' => $grade, 'sub_sku' => 'BAN-01', 'default_purchase_price' => 40, 'dpp_inc_tax' => 40,
            'profit_percent' => 100, 'default_sell_price' => 100, 'sell_price_inc_tax' => 100]);
        DB::table('product_locations')->insertOrIgnore(['product_id' => $id, 'location_id' => DB::table('business_locations')->where('business_id', self::BIZ)->value('id')]);

        return [$id, $variacao];
    }

    /** @param array{0:int,1:int} $produto */
    private function venda(string $numero, float $total, int $cliente, array $produto, string $situacao): Transaction
    {
        $id = (int) DB::table('transactions')->insertGetId(['business_id' => self::BIZ, 'location_id' => DB::table('business_locations')->where('business_id', self::BIZ)->value('id'), 'type' => 'sell', 'status' => 'final',
            'payment_status' => $situacao, 'contact_id' => $cliente, 'invoice_no' => $numero, 'transaction_date' => now(), 'total_before_tax' => $total, 'final_total' => $total, 'is_direct_sale' => 1,
            'created_by' => self::DONO, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $id, 'product_id' => $produto[0], 'variation_id' => $produto[1], 'quantity' => 1, 'quantity_returned' => 0,
            'unit_price_before_discount' => $total, 'unit_price' => $total, 'unit_price_inc_tax' => $total, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return Transaction::findOrFail($id);
    }
}
