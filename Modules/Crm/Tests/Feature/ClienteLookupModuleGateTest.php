<?php

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Modules\Crm\Http\Controllers\ClienteLookupController;
use Modules\NfeBrasil\Services\SefazConsultaCadastroService;

uses(Tests\TestCase::class);

/**
 * Gate de módulo do `ClienteLookupController` — auditoria Crm 2026-12-22, I-06.
 *
 * O serviço da SEFAZ é do NfeBrasil e era injetado no construtor: sem o NfeBrasil, o
 * controller nem montava e a busca de CEP (que não depende dele) caía junto. Agora ele é
 * resolvido só no cnpjSefaz(), depois do `isModuleInstalled('NfeBrasil')` — mesmo padrão
 * do ClienteVeiculosController com o OficinaAuto.
 *
 * Sem banco: o ModuleUtil é trocado por um dublê e o serviço da SEFAZ por um que estoura se
 * for resolvido. Tenant 98 só na sessão (ADR 0358). NUNCA biz=4.
 *
 * @see Modules/Crm/Http/Controllers/ClienteLookupController.php
 */
function lookupModuloNfe(bool $instalado): void
{
    $modulos = Mockery::mock(ModuleUtil::class)->makePartial();
    $modulos->shouldReceive('isModuleInstalled')->with('NfeBrasil')->andReturn($instalado);
    app()->instance(ModuleUtil::class, $modulos);
}

function lookupSefazProibida(): void
{
    app()->bind(SefazConsultaCadastroService::class, function () {
        throw new RuntimeException('o serviço do NfeBrasil não pode ser resolvido com o módulo fora');
    });
}

function lookupPedidoSefaz(): Request
{
    $request = Request::create('/cliente/lookup/cnpj/11222333000181/sefaz', 'GET', ['uf' => 'RS']);
    $request->setLaravelSession(app('session.store'));
    $request->session()->put('user.business_id', 98);

    return $request;
}

it('monta o controller e busca CEP sem tocar no serviço do NfeBrasil', function () {
    lookupModuloNfe(false);
    lookupSefazProibida();
    Http::fake([
        'viacep.com.br/*' => Http::response([
            'cep' => '01310-100', 'logradouro' => 'Avenida Paulista', 'bairro' => 'Bela Vista',
            'localidade' => 'Sao Paulo', 'uf' => 'SP',
        ], 200),
    ]);

    $resposta = app(ClienteLookupController::class)->cep('01310'.random_int(100, 999));

    expect($resposta->getStatusCode())->toBe(200)
        ->and($resposta->getData(true)['cidade'] ?? null)->toBe('Sao Paulo');
});

it('consulta SEFAZ com o NfeBrasil fora responde 404 module_off, sem resolver o serviço', function () {
    lookupModuloNfe(false);
    lookupSefazProibida();
    config(['fiscal.sefaz_consulta_cadastro_ufs_supported' => ['RS' => ['endpoint' => 'svrs', 'status' => 'production']]]);

    $resposta = app(ClienteLookupController::class)->cnpjSefaz(lookupPedidoSefaz(), '11222333000181');

    expect($resposta->getStatusCode())->toBe(404)
        ->and($resposta->getData(true)['reason'])->toBe('module_off');
});

it('com o NfeBrasil instalado a consulta SEFAZ segue indo ao serviço', function () {
    lookupModuloNfe(true);
    config(['fiscal.sefaz_consulta_cadastro_ufs_supported' => ['RS' => ['endpoint' => 'svrs', 'status' => 'production']]]);
    $sefaz = Mockery::mock(SefazConsultaCadastroService::class);
    $sefaz->shouldReceive('consultar')->once()->andReturn(['ie' => 'ISENTO', 'situacao' => 'ativa']);
    app()->instance(SefazConsultaCadastroService::class, $sefaz);

    $resposta = app(ClienteLookupController::class)->cnpjSefaz(lookupPedidoSefaz(), '11222333000181');

    expect($resposta->getStatusCode())->toBe(200)
        ->and($resposta->getData(true)['ie'])->toBe('ISENTO');
});

// S-20 (auditoria Crm 2026-12-22): a máscara do CPF rodava antes e deixava o fim do CNPJ à mostra.
it('S-20 · a máscara da auditoria cobre CNPJ sem pontuação e CPF', function () {
    $c = (new ReflectionClass(\Modules\Crm\Http\Controllers\ClienteAuditoriaController::class))->newInstanceWithoutConstructor();
    $mascara = new ReflectionMethod($c, 'maskPiiValue');

    expect($mascara->invoke($c, 'doc '.str_repeat('1', 12).'99'))->toBe('doc **.***.***/****-99');
    expect($mascara->invoke($c, 'doc '.str_repeat('2', 9).'88'))->toBe('doc ***.***.***-88');
});
