<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Support\EstoqueFixture;
use Tests\Support\TokenPassport;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-CONN-005 — PUT contactapi/{id}: só o que veio no corpo muda; o resto do cadastro, saldo inicial incluso, fica igual.
 * Tenants fictícios 98 × 99 (ADR 0358).
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    $this->seededSupportClientTenant();
    TokenPassport::chaves();
    $this->entrar = function (array $permissoes) {
        $user = $this->usuarioComPermissoes($permissoes);
        Passport::actingAs($user, [], 'api');

        return $user;
    };
});

function contatoDaApi(int $biz = 98, array $campos = []): int
{
    return (int) DB::table('contacts')->insertGetId($campos + [
        'business_id' => $biz, 'type' => 'customer', 'is_customer' => 1, 'name' => 'Maria Teste', 'mobile' => '4800000000',
        'email' => 'maria@example.com', 'city' => 'Gravatal', 'dob' => '1990-01-02', 'contact_id' => 'API'.uniqid(), 'tax_number' => 'DOC'.uniqid(),
        'credit_limit' => 300, 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => '2026-01-01 00:00:00',
    ]);
}

function linhaDoContato(int $id): array
{
    return collect((array) DB::table('contacts')->where('id', $id)->first())->except('updated_at')->all();
}

function mudarContato(int $id, array $corpo)
{
    return test()->putJson('/connector/api/contactapi/'.$id, $corpo);
}

it('só o que veio muda; o resto do cadastro e o saldo inicial ficam iguais', function (array $corpo, array $gravado) {
    ($this->entrar)(['customer.update', 'customer.view']);
    $id = contatoDaApi();
    $saldo = (int) DB::table('transactions')->insertGetId([
        'business_id' => 98, 'location_id' => EstoqueFixture::locationId(98, '-CTT'), 'type' => 'opening_balance', 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => $id, 'transaction_date' => now(), 'total_before_tax' => 75, 'final_total' => 75, 'created_by' => EstoqueFixture::userId(98), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $antes = linhaDoContato($id);

    mudarContato($id, $corpo)->assertSuccessful();

    expect(linhaDoContato($id))->toEqual($gravado + $antes);
    expect((float) DB::table('transactions')->where('id', $saldo)->value('final_total'))->toBe(75.0);
})->with([
    'nada' => [[], []],
    'só o celular' => [['mobile' => '4811111111'], ['mobile' => '4811111111']],
    'celular apagado' => [['mobile' => null], ['mobile' => '']],
    'nome inteiro' => [['prefix' => 'Sra.', 'first_name' => 'Ana', 'last_name' => 'Lima'], ['name' => 'Sra. Ana Lima']],
    'vira fornecedor também' => [['type' => 'both', 'dob' => '2000-06-13'], ['type' => 'both', 'is_supplier' => 1, 'dob' => '2000-06-13']],
]);

it('corpo errado é recusado com 422 e nada muda', function (array $corpo, string $campo) {
    ($this->entrar)(['customer.update', 'customer.view']);
    contatoDaApi(98, ['contact_id' => 'REPETIDO', 'tax_number' => 'DOC-REPETIDO']);
    $id = contatoDaApi();
    $antes = linhaDoContato($id);

    mudarContato($id, $corpo + ['city' => 'Outra'])->assertStatus(422)->assertJsonValidationErrors($campo);

    expect(linhaDoContato($id))->toEqual($antes);
})->with([
    'tipo inventado' => [['type' => 'amigo'], 'type'],
    'e-mail' => [['email' => 'nao-e-email'], 'email'],
    'data brasileira' => [['dob' => '31/12/1990'], 'dob'],
    'prazo negativo' => [['pay_term_number' => -30], 'pay_term_number'],
    'primeiro nome vazio' => [['first_name' => ''], 'first_name'],
    'só o sobrenome' => [['last_name' => 'Lima'], 'first_name'],
    'código repetido' => [['contact_id' => 'REPETIDO'], 'contact_id'],
    'documento repetido' => [['tax_number' => 'DOC-REPETIDO'], 'tax_number'],
]);

it('contato e grupo de outra empresa são recusados', function () {
    ($this->entrar)(['customer.update', 'customer.view']);
    $alheio = contatoDaApi(99);
    $grupo = DB::table('customer_groups')->insertGetId(['business_id' => 99, 'name' => 'G99', 'amount' => 0, 'created_by' => EstoqueFixture::userId(99), 'created_at' => now(), 'updated_at' => now()]);
    $meu = contatoDaApi();
    [$antesAlheio, $antesMeu] = [linhaDoContato($alheio), linhaDoContato($meu)];

    mudarContato($alheio, ['city' => 'Outra'])->assertNotFound();
    mudarContato($meu, ['city' => 'Outra', 'customer_group_id' => $grupo])->assertStatus(400);

    expect(linhaDoContato($alheio))->toEqual($antesAlheio)->and(linhaDoContato($meu))->toEqual($antesMeu);
});

it('vale a permissão do tipo do cadastro, e quem só vê os próprios só muda os próprios', function () {
    $cliente = contatoDaApi();
    $antes = linhaDoContato($cliente);

    ($this->entrar)(['supplier.update', 'supplier.view']);
    mudarContato($cliente, ['type' => 'supplier', 'city' => 'Outra'])->assertForbidden();

    $user = ($this->entrar)(['customer.view_own']);
    mudarContato($cliente, ['city' => 'Outra'])->assertForbidden();
    expect(linhaDoContato($cliente))->toEqual($antes);

    $proprio = contatoDaApi(98, ['created_by' => $user->id]);
    mudarContato($proprio, ['city' => 'Outra'])->assertSuccessful();
    expect(linhaDoContato($proprio)['city'])->toBe('Outra');
});

it('lead: muda sem perder o responsável, recusa responsável de outra empresa e não vira cliente por aqui', function () {
    $user = ($this->entrar)(['crm.access_own_leads']);
    $lead = contatoDaApi(98, ['type' => 'lead', 'is_customer' => 0]);
    mudarContato($lead, ['city' => 'Outra'])->assertForbidden();

    DB::table('crm_lead_users')->insert(['contact_id' => $lead, 'user_id' => $user->id]);
    $responsaveis = fn () => DB::table('crm_lead_users')->where('contact_id', $lead)->pluck('user_id')->all();

    mudarContato($lead, ['city' => 'Outra'])->assertSuccessful();
    expect(linhaDoContato($lead)['city'])->toBe('Outra')->and($responsaveis())->toEqual([$user->id]);

    mudarContato($lead, ['city' => 'Terceira', 'assigned_to' => [EstoqueFixture::userId(99)]])->assertStatus(400);
    expect(linhaDoContato($lead)['city'])->toBe('Outra')->and($responsaveis())->toEqual([$user->id]);

    ($this->entrar)(['crm.access_all_leads', 'customer.update', 'customer.view']);
    mudarContato($lead, ['type' => 'customer'])->assertStatus(400);
    expect(linhaDoContato($lead)['type'])->toBe('lead');
});
