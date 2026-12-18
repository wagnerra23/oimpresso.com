<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * contatos:copiar-entre-empresas — copia o CADASTRO de clientes de uma empresa para outra.
 * Tenants fictícios 98 (origem) → 99 (destino), ADR 0358; nunca biz=4.
 *
 * Contrato: simulação não grava; --aplicar cria no destino com código da sequência do destino;
 * rodar de novo não duplica; CPF/CNPJ que já existe no destino liga ao existente; a origem fica
 * intacta; nada do destino aparece na origem; saldo, limite e prazo não são copiados.
 *
 * Roda no CT 100 (MySQL real): docker exec -e DB_CONNECTION=mysql oimpresso-staging
 *   php artisan test --filter=ContatosCopiarEntreEmpresas
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('contato_copias_entre_empresas')) {
        $this->markTestSkipped('Requer MySQL com a tabela contato_copias_entre_empresas (migration 2026_12_19_120000).');
    }

    $this->de = $this->seededTenant();
    $this->para = $this->seededSupportClientTenant();

    $this->novo = function (int $bizId, array $o = []): int {
        return (int) DB::table('contacts')->insertGetId(array_merge([
            'business_id' => $bizId,
            'type' => 'customer',
            'name' => 'Copia T0 '.uniqid(),
            'mobile' => '47999990000',
            'contact_id' => 'CPY-'.uniqid(),
            'contact_status' => 'active',
            'created_by' => DB::table('business')->where('id', $bizId)->value('owner_id'),
            'created_at' => now(),
            'updated_at' => now(),
        ], $o));
    };
});

function cpy_rodar(array $args): string
{
    Artisan::call('contatos:copiar-entre-empresas', $args);

    return Artisan::output();
}

function cpy_ponte(int $de, int $origemId, int $para): ?object
{
    return DB::table('contato_copias_entre_empresas')
        ->where('origem_business_id', $de)->where('origem_contact_id', $origemId)->where('business_id', $para)
        ->first();
}

test('simulação não grava nada e conta o que seria criado e pulado', function () {
    $comDoc = ($this->novo)($this->de->id, ['tax_number' => cpy_doc()]);
    $semDoc = ($this->novo)($this->de->id, ['tax_number' => null, 'cpf_cnpj' => null]);
    $contatosAntes = DB::table('contacts')->where('business_id', $this->para->id)->count();

    $saida = cpy_rodar(['--de' => $this->de->id, '--para' => $this->para->id, '--ids' => "{$comDoc},{$semDoc},999999999"]);

    expect($saida)->toContain('SIMULAÇÃO')
        ->and($saida)->toMatch('/Seriam criados\s*\|\s*1\s*\|/')
        ->and($saida)->toMatch('/Pulados: sem CPF\/CNPJ\s*\|\s*1\s*\|/')
        ->and($saida)->toMatch('/Pulados: id não existe na origem[^|]*\|\s*1\s*\|/')
        ->and(DB::table('contacts')->where('business_id', $this->para->id)->count())->toBe($contatosAntes)
        ->and(cpy_ponte($this->de->id, $comDoc, $this->para->id))->toBeNull();
});

test('aplicar cria no destino só com o cadastro, com código do destino e sem dado financeiro', function () {
    $doc = cpy_doc();
    $origemId = ($this->novo)($this->de->id, [
        'tax_number' => $doc, 'cpf_cnpj' => $doc, 'email' => 'cobranca@exemplo.test', 'email_nfe' => 'nfe@exemplo.test',
        'inscricao_municipal' => '12345', 'cep' => '88000000', 'whatsapp_consent' => 1,
        'credit_limit' => 5000, 'balance' => 321, 'pay_term_number' => 30, 'pay_term_type' => 'days',
        'total_rp' => 7, 'contact_id' => 'ORIG-'.uniqid(),
    ]);

    cpy_rodar(['--de' => $this->de->id, '--para' => $this->para->id, '--ids' => (string) $origemId, '--aplicar' => true]);

    $ponte = cpy_ponte($this->de->id, $origemId, $this->para->id);
    expect($ponte)->not->toBeNull()->and($ponte->modo)->toBe('criado');

    $origem = DB::table('contacts')->find($origemId);
    $destino = DB::table('contacts')->find($ponte->contact_id);
    expect((int) $destino->business_id)->toBe((int) $this->para->id)
        ->and($destino->name)->toBe($origem->name)
        ->and($destino->tax_number)->toBe($doc)
        ->and($destino->email_nfe)->toBe('nfe@exemplo.test')
        ->and($destino->inscricao_municipal)->toBe('12345')
        ->and((int) $destino->whatsapp_consent)->toBe(1)
        ->and($destino->contact_id)->not->toBe($origem->contact_id)
        ->and($destino->credit_limit)->toBeNull()
        ->and($destino->balance)->toBeNull()
        ->and($destino->pay_term_number)->toBeNull()
        ->and((int) $destino->total_rp)->toBe(0)
        ->and((int) $destino->created_by)->toBe((int) $this->para->owner_id);
});

test('segunda execução não duplica', function () {
    $origemId = ($this->novo)($this->de->id, ['tax_number' => cpy_doc()]);
    $args = ['--de' => $this->de->id, '--para' => $this->para->id, '--ids' => (string) $origemId, '--aplicar' => true];

    cpy_rodar($args);
    $contatos = DB::table('contacts')->where('business_id', $this->para->id)->count();
    $saida = cpy_rodar($args);

    expect(DB::table('contacts')->where('business_id', $this->para->id)->count())->toBe($contatos)
        ->and(DB::table('contato_copias_entre_empresas')->where('origem_contact_id', $origemId)->count())->toBe(1)
        ->and($saida)->toMatch('/Já copiados antes\s*\|\s*1\s*\|/');
});

test('CPF/CNPJ que já existe no destino liga ao existente sem criar', function () {
    $doc = cpy_doc();
    $existente = ($this->novo)($this->para->id, ['tax_number' => substr($doc, 0, 2).'.'.substr($doc, 2)]);
    $origemId = ($this->novo)($this->de->id, ['cpf_cnpj' => $doc]);
    $contatos = DB::table('contacts')->where('business_id', $this->para->id)->count();

    cpy_rodar(['--de' => $this->de->id, '--para' => $this->para->id, '--ids' => (string) $origemId, '--aplicar' => true]);

    $ponte = cpy_ponte($this->de->id, $origemId, $this->para->id);
    expect($ponte->modo)->toBe('ligado')
        ->and((int) $ponte->contact_id)->toBe($existente)
        ->and(DB::table('contacts')->where('business_id', $this->para->id)->count())->toBe($contatos);
});

test('origem intacta e nada da 99 vaza para a 98', function () {
    $origemId = ($this->novo)($this->de->id, ['tax_number' => cpy_doc(), 'balance' => 10]);
    $antes = (array) DB::table('contacts')->find($origemId);
    $contatos98 = DB::table('contacts')->where('business_id', $this->de->id)->count();

    cpy_rodar(['--de' => $this->de->id, '--para' => $this->para->id, '--ids' => (string) $origemId, '--aplicar' => true]);

    $destinoId = (int) cpy_ponte($this->de->id, $origemId, $this->para->id)->contact_id;
    expect((array) DB::table('contacts')->find($origemId))->toBe($antes)
        ->and(DB::table('contacts')->where('business_id', $this->de->id)->count())->toBe($contatos98)
        ->and(DB::table('contacts')->where('business_id', $this->de->id)->where('id', $destinoId)->exists())->toBeFalse()
        ->and(DB::table('contato_copias_entre_empresas')->where('business_id', $this->de->id)->where('origem_contact_id', $origemId)->exists())->toBeFalse();
});

test('--todos-clientes pega cliente e deixa fornecedor de fora', function () {
    $cliente = ($this->novo)($this->de->id, ['tax_number' => cpy_doc()]);
    $fornecedor = ($this->novo)($this->de->id, ['tax_number' => cpy_doc(), 'type' => 'supplier', 'is_customer' => 0, 'is_supplier' => 1]);

    cpy_rodar(['--de' => $this->de->id, '--para' => $this->para->id, '--todos-clientes' => true, '--aplicar' => true]);

    expect(cpy_ponte($this->de->id, $cliente, $this->para->id))->not->toBeNull()
        ->and(cpy_ponte($this->de->id, $fornecedor, $this->para->id))->toBeNull();
});

test('recusa origem igual ao destino e empresa inexistente', function () {
    expect(Artisan::call('contatos:copiar-entre-empresas', ['--de' => $this->de->id, '--para' => $this->de->id, '--todos-clientes' => true]))->toBe(1)
        ->and(Artisan::call('contatos:copiar-entre-empresas', ['--de' => $this->de->id, '--para' => 999999999, '--todos-clientes' => true]))->toBe(1);
});

function cpy_doc(): string
{
    return (string) random_int(10000000000000, 99999999999999);
}
