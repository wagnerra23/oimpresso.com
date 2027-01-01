<?php

declare(strict_types=1);

// Contrato: Create.casos.md (UC-CCRE-07), Edit.casos.md (UC-CEDI-10) e Import.casos.md (UC-CIMP-05).

use App\Support\BR\Uf;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Support\TokenPassport;

/** O estado do cliente entra por extenso ou em sigla e grava a sigla; o que não é estado é recusado, nunca cortado. Cliente fictício, na empresa de teste. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: o cadastro vem do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $mod = Mockery::mock(ModuleUtil::class)->makePartial();
    $mod->shouldReceive('isSubscribed')->andReturn(true);
    $this->instance(ModuleUtil::class, $mod);
    $this->pessoa = $this->usuarioComPermissoes(['customer.create', 'customer.update', 'customer.view']);
    $this->actingAs($this->pessoa);
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz, 'user.id' => auth()->id()]);
    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);

    $this->dados = fn (array $x = []): array => $x + ['type' => 'customer', 'contact_type_radio' => 'person', 'first_name' => 'Cliente do Estado', 'mobile' => '48999990000',
        'city' => 'Tubarao', 'state' => 'SC', 'opening_balance' => '0', 'credit_limit' => ''];
    $this->cliente = fn (array $x): int => (int) DB::table('contacts')->insertGetId($x + ['business_id' => $this->biz, 'created_by' => auth()->id(), 'type' => 'customer', 'is_customer' => 1, 'name' => 'Cliente do Estado',
        'mobile' => '48999990000', 'created_at' => now(), 'updated_at' => now()]);
    $this->estado = fn (int|string $quem): ?string => DB::table('contacts')->where('business_id', $this->biz)->where(is_int($quem) ? 'id' : 'name', $quem)->value('state');
});

it('UC-CEDI-10 · a leitura do estado: nome e sigla viram sigla, outro país passa como veio, e o resto é recusado', function (string $texto, string $pais, string $gravado, ?string $esperado) {
    expect(Uf::doCadastro($texto, $pais, $gravado))->toBe($esperado);
})->with([
    ['Santa Catarina', '', '', 'SC'], [' são  paulo ', 'Brasil', '', 'SP'], ['sc', '', '', 'SC'], ['Parana', 'BR', '', 'PR'], ['ex', '', '', 'EX'], ['', '', 'SC', ''],
    ['Sa', '', '', null], ['Santa', '', '', null], ['XX', 'Brasil', '', null], ['Florida', 'Estados Unidos', '', 'Florida'],
    ['Sa', '', 'Sa', 'Sa'], // quem só muda o telefone de um cadastro antigo continua podendo salvar
]);

it('UC-CCRE-07 · Novo cliente grava a sigla e recusa o que não é estado, sem gravar o cliente', function () {
    $this->post('/contacts', ($this->dados)(['first_name' => 'Por Extenso', 'state' => 'Santa Catarina']))->assertSessionHasNoErrors();
    expect(($this->estado)('Por Extenso'))->toBe('SC');

    $this->post('/contacts', ($this->dados)(['first_name' => 'Cortado', 'state' => 'Sa']))->assertSessionHasErrors(['state' => Uf::RECUSA]);
    expect(DB::table('contacts')->where('business_id', $this->biz)->where('name', 'Cortado')->exists())->toBeFalse();
});

it('UC-CEDI-10 · Editar cliente grava a sigla, recusa o que não é estado e deixa salvar quem não mexeu nele', function () {
    $id = ($this->cliente)(['state' => 'SC']);
    $this->put("/contacts/{$id}", ($this->dados)(['state' => 'Rio Grande do Sul']))->assertSessionHasNoErrors();
    expect(($this->estado)($id))->toBe('RS');
    $this->put("/contacts/{$id}", ($this->dados)(['state' => 'Sa']))->assertSessionHasErrors(['state' => Uf::RECUSA]);
    expect(($this->estado)($id))->toBe('RS');

    $antigo = ($this->cliente)(['state' => 'Sa']);
    $this->put("/contacts/{$antigo}", ($this->dados)(['state' => 'Sa', 'city' => 'Criciuma']))->assertSessionHasNoErrors();
    expect(($this->estado)($antigo))->toBe('Sa')->and(DB::table('contacts')->where('id', $antigo)->value('city'))->toBe('Criciuma');

    $deFora = ($this->cliente)(['state' => 'Florida', 'country' => 'Estados Unidos']);
    $this->put("/contacts/{$deFora}", ($this->dados)(['state' => 'Georgia']))->assertSessionHasNoErrors();
    expect(($this->estado)($deFora))->toBe('Georgia');
    $this->patchJson("/cliente/{$deFora}/endereco", ['state' => 'Florida'])->assertOk();
    expect(($this->estado)($deFora))->toBe('Florida');
});

it('UC-CEDI-10 · o estado gravado em outra empresa não conta como "já estava assim"', function () {
    $outra = (int) $this->seededSupportClientTenant()->id;
    $alheio = ($this->cliente)(['state' => 'Sa', 'business_id' => $outra]);
    $this->put("/contacts/{$alheio}", ($this->dados)(['state' => 'Sa']))->assertSessionHasErrors('state');
});

it('UC-CEDI-10 · a ficha e o endereço de entrega também leem o nome por extenso', function () {
    $id = ($this->cliente)(['state' => 'SC']);
    $this->patchJson("/cliente/{$id}/endereco", ['state' => 'Paraná'])->assertOk();
    expect(($this->estado)($id))->toBe('PR');
    $this->patchJson("/cliente/{$id}/endereco", ['state' => 'EX'])->assertOk();
    $this->patchJson("/cliente/{$id}/endereco", ['state' => 'Sa'])->assertStatus(422);
    expect(($this->estado)($id))->toBe('EX');

    $this->postJson("/cliente/{$id}/enderecos", ['address_line_1' => 'Rua D', 'city' => 'Curitiba', 'state' => 'Paraná'])->assertSuccessful();
    expect(DB::table('contact_addresses')->where('contact_id', $id)->value('state'))->toBe('PR');
});

it('UC-CIMP-05 · a planilha grava a sigla, e o estado que não existe aponta a linha e não entra', function () {
    $planilha = function (string $nome, string $estado): UploadedFile {
        $linha = array_fill(0, 28, '');
        [$linha[0], $linha[2], $linha[13], $linha[16], $linha[17]] = [1, $nome, '4899999'.random_int(1000, 9999), 'Tubarao', $estado];

        return UploadedFile::fake()->createWithContent('c.csv', str_repeat('h,', 27)."h\n".implode(',', $linha)."\n");
    };
    $this->post('/contacts/import', ['contacts_csv' => $planilha('Planilha Certa', 'Santa Catarina')]);
    $this->post('/contacts/import', ['contacts_csv' => $planilha('Planilha Errada', 'Sa')]);
    $achar = fn (string $nome) => DB::table('contacts')->where('business_id', $this->biz)->whereRaw('trim(name) = ?', [$nome])->first();
    expect($achar('Planilha Certa')?->state)->toBe('SC')->and($achar('Planilha Errada'))->toBeNull();
    expect(session('notification.msg'))->toBe('Nada foi importado. Não reconheci o estado: "Sa" na linha 1. Use a sigla, como SC.');
});

it('UC-CIMP-05 · com várias linhas erradas, a mensagem traz todas de uma vez, e nenhuma linha entra', function () {
    $linhas = array_map(function (string $estado, int $i): string {
        $l = array_fill(0, 28, '');
        [$l[0], $l[2], $l[13], $l[17], $l[18]] = [1, "Planilha Mista {$i}", '489999'.random_int(10000, 99999), $estado, $estado === 'Florida' ? 'Estados Unidos' : ''];

        return implode(',', $l);
    }, ['SC', 'Sa', 'Parana', 'Xis', 'Sa', 'Florida'], range(1, 6));
    $this->post('/contacts/import', ['contacts_csv' => UploadedFile::fake()->createWithContent('c.csv', str_repeat('h,', 27)."h\n".implode("\n", $linhas)."\n")]);
    expect(session('notification.msg'))->toBe('Nada foi importado. Não reconheci o estado: "Sa" nas linhas 2, 5; "Xis" na linha 4. Use a sigla, como SC.')
        ->and(DB::table('contacts')->where('business_id', $this->biz)->where('name', 'like', '%Planilha Mista%')->exists())->toBeFalse();

    // E a tela mostra: até 2027-01-01 o motivo ficava na sessão e a pessoa não via nada.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao])->get('/contacts/import')->assertOk()
        ->assertJsonPath('props.notification.success', 0)->assertJsonPath('props.notification.msg', 'Nada foi importado. Não reconheci o estado: "Sa" nas linhas 2, 5; "Xis" na linha 4. Use a sigla, como SC.');
});

it('UC-CIMP-06 · arquivo estragado, vazio ou erro inesperado: a tela diz o que fazer, sem texto do programa', function () {
    $antes = DB::table('contacts')->where('business_id', $this->biz)->count();
    $enviar = function (string $nome, string $conteudo): string {
        $this->post('/contacts/import', ['contacts_csv' => UploadedFile::fake()->createWithContent($nome, $conteudo)])->assertRedirect(route('contacts.import'));

        return session('notification.msg');
    };
    expect($enviar('ruim.xlsx', 'isto não é uma planilha'))->toBe('Não consegui abrir o arquivo. Salve de novo em .xlsx ou .csv e envie outra vez.')
        ->and($enviar('ruim.xls', "\xD0\xCF\x11\xE0 cortado"))->toBe('Não consegui abrir o arquivo. Salve de novo em .xlsx ou .csv e envie outra vez.')
        ->and($enviar('foto.pdf', '%PDF-1.4'))->toBe('Não consegui abrir o arquivo. Salve de novo em .xlsx ou .csv e envie outra vez.')
        ->and($enviar('vazio.csv', ''))->toStartWith('Não consegui abrir o arquivo.')
        ->and($enviar('so-cabecalho.csv', str_repeat('h,', 27)."h\n"))->toStartWith('A planilha não tem nenhum cliente.');
    $this->post('/contacts/import')->assertRedirect(route('contacts.import'));
    expect(session('notification.msg'))->toStartWith('O arquivo não chegou.');

    app()->bind(\Modules\Crm\Services\ContatoRepetido::class, fn () => throw new \TypeError('Argument #1 in /var/www/app/X.php'));
    $linha = [1, '', 'Cliente Inesperado'] + array_fill(0, 28, '');
    $linha[13] = '48999990001';
    ksort($linha);
    expect($enviar('certa.csv', str_repeat('h,', 27)."h\n".implode(',', $linha)."\n"))->toStartWith('Não consegui importar a planilha, e nada foi importado.')
        ->and(DB::table('contacts')->where('business_id', $this->biz)->count())->toBe($antes);
});

it('UC-CEDI-10 · o aplicativo grava a sigla, recusa o que não é estado e deixa passar o que já estava', function () {
    TokenPassport::chaves();
    Passport::actingAs($this->pessoa, [], 'api');
    $id = ($this->cliente)(['state' => 'Sa']);
    $this->patchJson("/api/app/pessoas/{$id}", ['uf' => 'Sa', 'cidade' => 'Laguna'])->assertOk();
    expect(($this->estado)($id))->toBe('Sa');
    $this->patchJson("/api/app/pessoas/{$id}", ['uf' => 'Santa Catarina'])->assertOk();
    expect(($this->estado)($id))->toBe('SC');
    $this->patchJson("/api/app/pessoas/{$id}", ['uf' => 'Xis'])->assertStatus(422)->assertJsonPath('campos.uf', Uf::RECUSA);
});

it('UC-CEDI-10 · outro sistema que manda o nome grava a sigla, e o que não dá para ler fica inteiro', function () {
    TokenPassport::chaves();
    Passport::actingAs($this->pessoa, [], 'api');
    $id = ($this->cliente)(['state' => 'SC']);
    $this->putJson("/connector/api/contactapi/{$id}", ['state' => 'Minas Gerais'])->assertSuccessful();
    expect(($this->estado)($id))->toBe('MG');
    $this->putJson("/connector/api/contactapi/{$id}", ['state' => 'Regiao Sul'])->assertSuccessful();
    expect(($this->estado)($id))->toBe('Regiao Sul');
});
