<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\RecurringBilling\Services\EmpresaDeCobranca;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/*
 * Empresa de cobrança com o mesmo CNPJ da origem ([W] 2026-12-20). Origem = tenant fictício 98;
 * o 99 é o adversário que não pode ser tocado. CNPJ fictício, nunca de cliente.
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        // Criar empresa passa por papéis, permissões, local e assinatura: precisa do schema real.
        $this->markTestSkipped('Precisa do schema real (MySQL do CT 100).');
    }
    // Permissões que a empresa nova dá ao papel Caixa (BusinessUtil::newBusinessDefaultResources).
    foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $perm) {
        Spatie\Permission\Models\Permission::findOrCreate($perm, 'web');
    }
    $this->origem = (int) $this->seededTenant()->id;
    $this->cnpj = '11.222.333/0001-81'; // CNPJ fictício de teste # pii-allowlist
    DB::table('business')->where('id', $this->origem)->update([
        'cnpj' => $this->cnpj, 'razao_social' => 'EMPRESA TESTE LTDA', 'tax_number_2' => 'IE-TESTE',
        'regime' => 1, 'cep' => '88700-000', 'certificado' => 'blob-teste', 'senha_certificado' => 'senha-teste',
    ]);
    // Nenhuma outra empresa da base com este CNPJ fictício.
    DB::table('business')->where('id', '<>', $this->origem)
        ->whereRaw("REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '') = ?", ['11222333000181'])
        ->update(['cnpj' => '']);

    Storage::fake('nfe_certs');
    $this->uuid = (string) Str::uuid();
    Storage::disk('nfe_certs')->put(sprintf('%d/cert/%s.pfx.enc', $this->origem, $this->uuid), 'conteudo-cifrado');
    DB::table('nfe_certificados')->where('business_id', $this->origem)->update(['ativo' => 0]);
    $this->certId = DB::table('nfe_certificados')->insertGetId([
        'business_id' => $this->origem, 'uuid' => $this->uuid, 'cnpj_titular' => '11222333000181',
        'valido_ate' => now()->addYear()->toDateString(), 'encrypted_password' => 'senha-cifrada', 'ativo' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->adversario = DB::table('business')->where('id', 99)->first();
});

function empCobrancaRodar(int $origem, bool $confirmar): int
{
    return Artisan::call('rb:criar-empresa-cobranca', array_filter([
        'origem' => $origem, '--nome' => 'Empresa Teste Cobrança', '--cidade' => 'Tubarão', '--uf' => 'SC',
        '--usuario' => 'cobranca.teste.'.Str::lower(Str::random(6)), '--confirm' => $confirmar ?: null,
    ]));
}

it('sem --confirm só mostra o plano e não grava nada', function () {
    $antes = DB::table('business')->count();
    expect(empCobrancaRodar($this->origem, false))->toBe(0)
        ->and(DB::table('business')->count())->toBe($antes)
        ->and(app(EmpresaDeCobranca::class)->existente($this->origem))->toBeNull();
});

it('cria a empresa com os dados fiscais, o certificado e o pacote; rodar de novo não cria outra', function () {
    expect(empCobrancaRodar($this->origem, true))->toBe(0);
    $nova = app(EmpresaDeCobranca::class)->existente($this->origem);
    expect($nova)->not->toBeNull()->not->toBe($this->origem);

    // Dados fiscais iguais aos da origem, comparados no banco.
    foreach (EmpresaDeCobranca::COLUNAS_FISCAIS as $c) {
        $igual = DB::selectOne("SELECT n.`{$c}` <=> o.`{$c}` AS igual FROM business n JOIN business o ON o.id = ? WHERE n.id = ?", [$this->origem, $nova]);
        expect((int) $igual->igual)->toBe(1, "coluna {$c}");
    }

    // Certificado: linha nova ativa na empresa nova, mesma senha cifrada, arquivo copiado; o da origem intacto.
    $cert = DB::table('nfe_certificados')->where('business_id', $nova)->where('ativo', 1)->first();
    expect($cert)->not->toBeNull()
        ->and($cert->encrypted_password)->toBe('senha-cifrada')
        ->and($cert->uuid)->not->toBe($this->uuid)
        ->and(Storage::disk('nfe_certs')->get(sprintf('%d/cert/%s.pfx.enc', $nova, $cert->uuid)))->toBe('conteudo-cifrado')
        ->and(DB::table('nfe_certificados')->where('id', $this->certId)->value('ativo'))->toBe(1);

    // Módulos só pelo pacote do Superadmin.
    $pacote = app(EmpresaDeCobranca::class)->pacote();
    expect($pacote)->not->toBeNull();
    foreach (EmpresaDeCobranca::PERMISSOES as $perm) {
        expect((int) ($pacote->custom_permissions[$perm] ?? 0))->toBe(1);
    }
    $assinatura = DB::table('subscriptions')->where('business_id', $nova)->where('package_id', $pacote->id)->first();
    expect($assinatura)->not->toBeNull()->and($assinatura->status)->toBe('approved');

    // Idempotente.
    $total = DB::table('business')->count();
    expect(empCobrancaRodar($this->origem, true))->toBe(0)
        ->and(DB::table('business')->count())->toBe($total)
        ->and(app(EmpresaDeCobranca::class)->existente($this->origem))->toBe($nova);

    // O adversário 99 não foi tocado.
    expect(DB::table('business')->where('id', 99)->first())->toEqual($this->adversario);
});

it('sem o arquivo do certificado no disco a criação é desfeita inteira', function () {
    Storage::disk('nfe_certs')->delete(sprintf('%d/cert/%s.pfx.enc', $this->origem, $this->uuid));
    $antes = DB::table('business')->count();

    expect(fn () => empCobrancaRodar($this->origem, true))->toThrow(RuntimeException::class);
    expect(DB::table('business')->count())->toBe($antes)
        ->and(app(EmpresaDeCobranca::class)->existente($this->origem))->toBeNull();
});

it('recusa origem sem CNPJ', function () {
    DB::table('business')->where('id', $this->origem)->update(['cnpj' => '']);

    expect(fn () => empCobrancaRodar($this->origem, true))->toThrow(RuntimeException::class, 'não tem CNPJ');
});
