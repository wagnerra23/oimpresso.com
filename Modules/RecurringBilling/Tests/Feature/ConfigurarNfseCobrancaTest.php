<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Services\EmpresaDeCobranca;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/*
 * Configuração da NFS-e da empresa de cobrança ([W] 2026-12-20). A empresa de cobrança é o
 * tenant fictício 98 (assina o pacote); o 99 não assina e não pode ser configurado.
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do schema real (MySQL do CT 100).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '11.222.333/0001-81']); // CNPJ fictício de teste # pii-allowlist
    $pacote = DB::table('packages')->where('name', EmpresaDeCobranca::PACOTE_NOME)->value('id')
        ?? DB::table('packages')->insertGetId([
            'name' => EmpresaDeCobranca::PACOTE_NOME, 'description' => 'teste', 'location_count' => 0, 'user_count' => 0,
            'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years', 'interval_count' => 10, 'trial_days' => 0,
            'price' => 0, 'custom_permissions' => '{}', 'created_by' => 1, 'sort_order' => 0, 'is_active' => 1,
            'is_private' => 1, 'is_one_time' => 0, 'enable_custom_link' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    DB::table('subscriptions')->insert([
        'business_id' => $this->biz, 'package_id' => $pacote, 'start_date' => now()->toDateString(),
        'end_date' => now()->addYear()->toDateString(), 'package_price' => 0, 'package_details' => '{}',
        'created_id' => 1, 'paid_via' => 'offline', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('nfse_provider_configs')->where('business_id', $this->biz)->delete();
    // Regime já configurado na empresa de cobrança (o caso da cópia tem teste próprio).
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('nfe_business_configs')->insert([
        'business_id' => $this->biz, 'regime' => 'lucro_presumido', 'tributacao_default' => '{}',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->adversario = DB::table('nfse_provider_configs')->where('business_id', 99)->get();
});

function nfseCobRodar(int $biz, array $extra = []): int
{
    return Artisan::call('rb:configurar-nfse-cobranca', array_merge([
        'business' => $biz, '--cnae' => '6203-1/00', '--lc116' => '1.05', '--ctrib' => '010501', '--aliquota' => '0.02',
    ], $extra));
}

it('sem --confirm só mostra o antes→depois', function () {
    expect(nfseCobRodar($this->biz))->toBe(0)
        ->and(DB::table('nfse_provider_configs')->where('business_id', $this->biz)->count())->toBe(0);
});

it('grava a configuração em homologação e, rodando de novo, atualiza a mesma linha', function () {
    expect(nfseCobRodar($this->biz, ['--confirm' => true]))->toBe(0);
    $c = DB::table('nfse_provider_configs')->where('business_id', $this->biz)->first();
    expect($c->ambiente)->toBe('homologacao')
        ->and($c->provider)->toBe('sn_nfse_federal')
        ->and($c->municipio_codigo_ibge)->toBe('4218707')
        ->and($c->prestador_cnpj)->toBe('11222333000181')
        ->and($c->lc116_codigo_default)->toBe('1.05')
        ->and($c->ctrib_nac_default)->toBe('010501')
        ->and($c->nbs_default)->toBeNull()
        ->and($c->prestador_im)->toBeNull()
        ->and((float) $c->aliquota_iss)->toBe(0.02);

    expect(nfseCobRodar($this->biz, ['--aliquota' => '0.03', '--confirm' => true]))->toBe(0)
        ->and(DB::table('nfse_provider_configs')->where('business_id', $this->biz)->count())->toBe(1)
        ->and((float) DB::table('nfse_provider_configs')->where('business_id', $this->biz)->value('aliquota_iss'))->toBe(0.03)
        ->and(DB::table('nfse_provider_configs')->where('business_id', 99)->get())->toEqual($this->adversario);
});

it('repetir sem informar o município, o CNAE, a NBS e a inscrição mantém os que já estão gravados', function () {
    expect(nfseCobRodar($this->biz, ['--ibge' => '4205407', '--nbs' => '115022000', '--im' => '12345', '--confirm' => true]))->toBe(0);
    expect(Artisan::call('rb:configurar-nfse-cobranca', ['business' => $this->biz, '--lc116' => '1.05', '--ctrib' => '010501', '--aliquota' => '0.03', '--confirm' => true]))->toBe(0);
    $linhas = DB::table('nfse_provider_configs')->where('business_id', $this->biz)->get();
    expect($linhas)->toHaveCount(1)
        ->and($linhas[0]->municipio_codigo_ibge)->toBe('4205407')->and($linhas[0]->cnae)->toBe('6203-1/00')
        ->and($linhas[0]->nbs_default)->toBe('115022000')->and($linhas[0]->prestador_im)->toBe('12345')
        ->and((float) $linhas[0]->aliquota_iss)->toBe(0.03);
});

it('recusa empresa sem o pacote de cobrança (o 99) e não grava nada', function () {
    $antes = DB::table('nfse_provider_configs')->where('business_id', 99)->get();
    expect(nfseCobRodar(99, ['--confirm' => true]))->toBe(1)
        ->and(DB::table('nfse_provider_configs')->where('business_id', 99)->get())->toEqual($antes);
});

it('recusa cTribNac que não começa pelo item da LC 116', function () {
    expect(nfseCobRodar($this->biz, ['--ctrib' => '040802', '--confirm' => true]))->toBe(1)
        ->and(DB::table('nfse_provider_configs')->where('business_id', $this->biz)->count())->toBe(0);
});

it('não mexe em configuração que já está em produção', function () {
    nfseCobRodar($this->biz, ['--confirm' => true]);
    DB::table('nfse_provider_configs')->where('business_id', $this->biz)->update(['ambiente' => 'producao']);

    expect(nfseCobRodar($this->biz, ['--aliquota' => '0.05', '--confirm' => true]))->toBe(1)
        ->and((float) DB::table('nfse_provider_configs')->where('business_id', $this->biz)->value('aliquota_iss'))->toBe(0.02);
});

it('sem regime, copia o regime e a tributação da empresa de mesmo CNPJ; a origem não muda', function () {
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    // A origem é o 99 com o mesmo CNPJ fictício, só dentro da transação do teste.
    DB::table('business')->where('id', 99)->update(['cnpj' => '11222333000181']); // CNPJ fictício de teste # pii-allowlist
    DB::table('business')->where('id', '<>', 99)->where('id', '<>', $this->biz)
        ->whereRaw("REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '') = ?", ['11222333000181'])->update(['cnpj' => '']);
    DB::table('nfe_business_configs')->where('business_id', 99)->delete();
    DB::table('nfe_business_configs')->insert([
        'business_id' => 99, 'regime' => 'simples', 'tributacao_default' => '{"csosn":"102","cfop":"5102"}',
        'reforma_tributaria_modo' => 'legacy', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $origem = DB::table('nfe_business_configs')->where('business_id', 99)->first();

    expect(nfseCobRodar($this->biz))->toBe(0)
        ->and(DB::table('nfe_business_configs')->where('business_id', $this->biz)->count())->toBe(0);

    expect(nfseCobRodar($this->biz, ['--confirm' => true]))->toBe(0);
    $copia = DB::table('nfe_business_configs')->where('business_id', $this->biz)->first();
    expect($copia->regime)->toBe('simples')
        ->and(json_decode($copia->tributacao_default, true))->toBe(['csosn' => '102', 'cfop' => '5102'])
        ->and($copia->reforma_tributaria_modo)->toBe('legacy')
        ->and(DB::table('nfe_business_configs')->where('business_id', 99)->first())->toEqual($origem);
});

it('com regime já configurado, não troca pelo da origem', function () {
    expect(nfseCobRodar($this->biz, ['--confirm' => true]))->toBe(0)
        ->and(DB::table('nfe_business_configs')->where('business_id', $this->biz)->value('regime'))->toBe('lucro_presumido');
});

it('sem regime na empresa nem na origem, recusa e não grava a NFS-e', function () {
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->delete();
    DB::table('business')->where('id', '<>', $this->biz)
        ->whereRaw("REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '') = ?", ['11222333000181'])->update(['cnpj' => '']);

    expect(nfseCobRodar($this->biz, ['--confirm' => true]))->toBe(1)
        ->and(DB::table('nfse_provider_configs')->where('business_id', $this->biz)->count())->toBe(0);
});
