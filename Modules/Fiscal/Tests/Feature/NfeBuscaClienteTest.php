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
    $this->user = DB::table('users')->where('business_id', $this->biz)->first() ?? $this->usuarioComPermissoes([]);
    // O seed do CI não dá local à vizinha; pular aqui deixava o arquivo inteiro sem rodar.
    $local = fn (int $biz): int => (int) (DB::table('business_locations')->where('business_id', $biz)->value('id')
        ?? DB::table('business_locations')->insertGetId([
            'business_id' => $biz, 'name' => 'Loja de teste', 'country' => 'Brasil', 'state' => 'SC',
            'city' => 'Cidade', 'zip_code' => '8800000', 'is_active' => 1,
            'invoice_scheme_id' => DB::table('invoice_schemes')->insertGetId(['business_id' => $biz, 'name' => 'Esq ' . uniqid(), 'scheme_type' => 'blank']),
            'invoice_layout_id' => DB::table('invoice_layouts')->insertGetId(['business_id' => $biz, 'name' => 'Lay ' . uniqid()]),
            'created_at' => now(), 'updated_at' => now(),
        ]));
    $this->local = $local($this->biz);
    $this->localVizinha = $local($this->vizinha);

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

    $this->nota = function (int $biz, int $numero, ?int $venda, ?array $metadata = null): void {
        // SUPERADMIN: plantar o fixture das duas empresas fora do escopo é o setup do teste de isolamento
        NfeEmissao::withoutGlobalScopes()->create([
            'business_id' => $biz, 'transaction_id' => $venda, 'modelo' => '55', 'serie' => '946',
            'numero' => $numero, 'status' => 'autorizada', 'cstat' => 100, 'valor_total' => 10.00,
            'emitido_em' => now(), 'chave_44' => str_pad($numero . 'NBCFISCAL', 44, '0', STR_PAD_RIGHT),
            'metadata' => $metadata,
        ]);
    };

    $this->actingAs(\App\User::findOrFail($this->user->id));
    session(['business.id' => $this->biz, 'user.business_id' => $this->biz]);

    $this->lista = function (string $busca, string $cliente = ''): array {
        $controller = new NfeCockpitController();
        $metodo = new ReflectionMethod($controller, 'buildRowsPayload');
        $metodo->setAccessible(true);
        $payload = $metodo->invoke($controller, ['search' => $busca, 'cliente' => $cliente, 'status' => 'todas', 'tab' => 'todos', 'focus' => '']);

        return collect($payload['data'])
            ->filter(fn ($r) => (int) $r['num'] >= 6620001 && (int) $r['num'] <= 6620009)
            ->keyBy('num')
            ->sortKeys() // notas do teste nascem no mesmo segundo: a ordem da lista entre elas não é garantida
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

it('UC-FCKP-34 · o Painel mostra o mesmo cliente da lista de NF-e: o da venda, só da empresa', function () {
    $empresa = ($this->venda)($this->biz, $this->local, [
        'name' => 'Contato Gráfica', 'supplier_business_name' => 'Gráfica Exemplo Ltda',
        'tax_number' => '11.222.333/0001-81', 'state' => 'sc', // pii-allowlist: documento sintético de teste
    ]);
    $pessoa = ($this->venda)($this->biz, $this->local, ['name' => 'Maria Exemplo', 'cpf_cnpj' => '123.456.789-09']); // pii-allowlist: documento sintético de teste
    $vizinha = ($this->venda)($this->vizinha, $this->localVizinha, ['name' => 'Cliente da Vizinha']);
    ($this->nota)($this->biz, 6620001, $empresa);
    ($this->nota)($this->biz, 6620002, $pessoa);
    ($this->nota)($this->biz, 6620003, null);
    ($this->nota)($this->biz, 6620005, $vizinha); // nota minha apontando para venda alheia: o nome não vaza
    ($this->nota)($this->biz, 6620006, ($this->venda)($this->biz, $this->local, ['name' => 'Outro Cadastro']), ['dest_name' => 'Nome Gravado na Nota']);
    \Modules\NfeBrasil\Models\NfeEmissao::query()->where('business_id', $this->biz)->where('serie', '946')->update(['emitido_em' => now()->addYears(5)]); // dentro das 50 do Painel

    $linhas = collect(app(\Modules\Fiscal\Services\NotasUnifiedService::class)->listar())->where('serie', '946')->keyBy('num');

    expect($linhas['6620001'])->toMatchArray(['cliente' => 'Gráfica Exemplo Ltda', 'doc' => '11222333000181', 'uf' => 'SC'])
        ->and($linhas['6620002'])->toMatchArray(['cliente' => 'Maria Exemplo', 'doc' => '12345678909', 'cnpj' => null, 'cpf' => '12345678909'])
        ->and($linhas['6620003'])->toMatchArray(['cliente' => '—', 'doc' => '—'])
        ->and($linhas['6620005']['cliente'])->toBe('—')
        ->and($linhas['6620006']['cliente'])->toBe('Nome Gravado na Nota');
});

it('UC-FNFE-93 · clicar no cliente filtra pelo nome que a coluna mostra, exato, só da empresa', function () {
    $razao = ($this->venda)($this->biz, $this->local, ['name' => 'Contato Gráfica', 'supplier_business_name' => 'Gráfica Exemplo Ltda']);
    $parecido = ($this->venda)($this->biz, $this->local, ['name' => 'Gráfica Exemplo Ltda ME']);
    $vizinha = ($this->venda)($this->vizinha, $this->localVizinha, ['name' => 'Gráfica Exemplo Ltda']);
    ($this->nota)($this->biz, 6620001, $razao);
    ($this->nota)($this->biz, 6620002, $parecido);
    ($this->nota)($this->biz, 6620003, null, ['dest_name' => 'Gráfica Exemplo Ltda']); // sem venda, nome no metadata
    ($this->nota)($this->biz, 6620005, null);
    ($this->nota)($this->vizinha, 6620004, $vizinha);

    // A coluna mostra a razão social: é ela que o clique manda, e só ela casa.
    expect(($this->lista)('')[6620001]['dest'])->toBe('Gráfica Exemplo Ltda');
    expect(array_keys(($this->lista)('', 'Gráfica Exemplo Ltda')))->toBe([6620001, 6620003]);
    // O nome do contato não é o que a coluna mostra quando há razão social.
    expect(($this->lista)('', 'Contato Gráfica'))->toBe([]);
    expect(array_keys(($this->lista)('', 'Gráfica Exemplo Ltda ME')))->toBe([6620002]);
    // Sem cliente, a lista é a de sempre.
    expect(array_keys(($this->lista)('')))->toBe([6620001, 6620002, 6620003, 6620005]);
});
