<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fiscal\Http\Controllers\NfeCockpitController;
use Modules\NfeBrasil\Models\NfeEmissao;
use Tests\Support\WithSeededTenant;

uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/**
 * UC-FNFE-92 · A lista de NF-e acha a nota pelo cliente (nome ou CPF/CNPJ) e mostra quem é.
 *
 * Em 2026-12-17 nenhuma emissão gravava `dest_name` em metadata, e a coluna "Cliente / chave" saía
 * "—" em toda nota de produção (medido: 21 de 21). O cliente está no cadastro da venda ligada à nota;
 * a lista passa a ler de lá e a busca também.
 *
 * Tenants fictícios: o seed (98) e a vizinha (99), ADR 0358. Documentos são os exemplos públicos
 * de CNPJ/CPF, não de cliente real.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('nfe_emissoes')) {
        $this->markTestSkipped('Schema MySQL ausente — roda na lane nfebrasil-pest.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }
    $this->user = DB::table('users')->where('business_id', $this->biz)->first();
    $this->local = (int) DB::table('business_locations')->where('business_id', $this->biz)->value('id');
    $this->localVizinha = (int) DB::table('business_locations')->where('business_id', $this->vizinha)->value('id');
    if (! $this->user || ! $this->local || ! $this->localVizinha) {
        $this->markTestSkipped('Empresa de teste sem usuário ou local no seed.');
    }

    // Venda com cliente; devolve o id da venda.
    $this->venda = function (int $biz, int $local, array $cliente): int {
        $uid = (int) (DB::table('users')->where('business_id', $biz)->value('id') ?: $this->user->id);
        $contato = (int) DB::table('contacts')->insertGetId($cliente + [
            'business_id' => $biz, 'type' => 'customer', 'mobile' => '', 'created_by' => $uid,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('transactions')->insertGetId([
            'business_id' => $biz, 'location_id' => $local, 'type' => 'sell', 'status' => 'final',
            'payment_status' => 'due', 'contact_id' => $contato, 'transaction_date' => now(),
            'final_total' => 10.00, 'invoice_no' => 'NBC-' . uniqid(), 'created_by' => $uid,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };

    $this->nota = function (int $biz, int $numero, ?int $venda): void {
        // SUPERADMIN: plantar o fixture das duas empresas fora do escopo é o setup do teste de isolamento
        NfeEmissao::withoutGlobalScopes()->create([
            'business_id' => $biz, 'transaction_id' => $venda, 'modelo' => '55', 'serie' => '946',
            'numero' => $numero, 'status' => 'autorizada', 'cstat' => 100, 'valor_total' => 10.00,
            'emitido_em' => now(), 'chave_44' => str_pad($numero . 'NBCFISCAL', 44, '0', STR_PAD_RIGHT),
        ]);
    };

    $this->actingAs(\App\User::findOrFail($this->user->id));
    session(['business.id' => $this->biz, 'user.business_id' => $this->biz]);

    $this->lista = function (string $busca): array {
        $controller = new NfeCockpitController();
        $metodo = new ReflectionMethod($controller, 'buildRowsPayload');
        $metodo->setAccessible(true);
        $payload = $metodo->invoke($controller, ['search' => $busca, 'status' => 'todas', 'tab' => 'todos', 'focus' => '']);

        return collect($payload['data'])
            ->filter(fn ($r) => (int) $r['num'] >= 6620001 && (int) $r['num'] <= 6620009)
            ->keyBy('num')
            ->all();
    };
});

it('UC-FNFE-92 · a busca acha a nota pelo nome, pela razão social e pelo CNPJ/CPF do cliente da venda, só da empresa', function () {
    $empresa = ($this->venda)($this->biz, $this->local, [
        'name' => 'Contato Gráfica', 'supplier_business_name' => 'Gráfica Exemplo Ltda',
        'tax_number' => '11.222.333/0001-81', 'state' => 'sc', // pii-allowlist: documento sintético de teste
    ]);
    $pessoa = ($this->venda)($this->biz, $this->local, ['name' => 'Maria Exemplo', 'cpf_cnpj' => '123.456.789-09']); // pii-allowlist: documento sintético de teste
    $vizinha = ($this->venda)($this->vizinha, $this->localVizinha, [
        'name' => 'Gráfica Exemplo Vizinha', 'tax_number' => '11222333000181',
    ]);
    ($this->nota)($this->biz, 6620001, $empresa);
    ($this->nota)($this->biz, 6620002, $pessoa);
    ($this->nota)($this->biz, 6620003, null);          // sem venda
    ($this->nota)($this->vizinha, 6620004, $vizinha);  // a vizinha, com o mesmo CNPJ e nome parecido

    expect(array_keys(($this->lista)('Gráfica Exemplo')))->toBe([6620001]);        // razão social
    expect(array_keys(($this->lista)('Contato Grá')))->toBe([6620001]);            // nome
    expect(array_keys(($this->lista)('11.222.333/0001-81')))->toBe([6620001]);     // CNPJ formatado · pii-allowlist: documento sintético de teste
    expect(array_keys(($this->lista)('333000181')))->toBe([6620001]);              // parte do CNPJ
    expect(array_keys(($this->lista)('Maria')))->toBe([6620002]);
    expect(array_keys(($this->lista)('45678909')))->toBe([6620002]);               // CPF guardado em cpf_cnpj
    expect(array_keys(($this->lista)('6620003')))->toBe([6620003]);                // o número segue achando
});

it('UC-FNFE-92 · a coluna mostra o cliente da venda: razão social, documento e UF; sem venda segue "—"', function () {
    $empresa = ($this->venda)($this->biz, $this->local, [
        'name' => 'Contato Gráfica', 'supplier_business_name' => 'Gráfica Exemplo Ltda',
        'tax_number' => '11.222.333/0001-81', 'state' => 'sc', // pii-allowlist: documento sintético de teste
    ]);
    $pessoa = ($this->venda)($this->biz, $this->local, ['name' => 'Maria Exemplo', 'cpf_cnpj' => '123.456.789-09']); // pii-allowlist: documento sintético de teste
    ($this->nota)($this->biz, 6620001, $empresa);
    ($this->nota)($this->biz, 6620002, $pessoa);
    ($this->nota)($this->biz, 6620003, null);

    $linhas = ($this->lista)('');

    expect($linhas[6620001])->toMatchArray(['dest' => 'Gráfica Exemplo Ltda', 'cnpj' => '11222333000181', 'cpf' => null, 'uf' => 'SC']);
    expect($linhas[6620002])->toMatchArray(['dest' => 'Maria Exemplo', 'cnpj' => null, 'cpf' => '12345678909', 'uf' => null]);
    expect($linhas[6620003])->toMatchArray(['dest' => '—', 'cnpj' => null, 'cpf' => null]);
});
