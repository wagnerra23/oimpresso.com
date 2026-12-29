<?php

declare(strict_types=1);

// Contrato da tela: resources/js/Pages/Fiscal/Config.casos.md — UC-FCFG-13 · 14 · 22 · 23 · 36
// @covers-us US-NFSE-026 — a alíquota provisória do Simples não vai para produção (UC-FCFG-36)

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

/**
 * POST /nfse/configuracao — ambiente da NFS-e e dados do prestador, por empresa.
 *
 * ÂNCORA: achado B4 da auditoria NFSe (2026-11-18, aprovado por [W]): "o ambiente da NFS-e
 * e os dados do prestador não têm tela; a troca para produção exige a mesma permissão e
 * confirmação da NF-e" (cerimônia do UC-FCFG-07: nome do destino digitado + motivo 15+).
 *
 * Tenant 98, vizinho 99 (ADR 0358). Nunca biz=4. MySQL-only (nfse_provider_configs tem FK
 * para business e enum de ambiente).
 */

function ncfA(): int
{
    return test()->seededTenant()->id;
}

function ncfB(): int
{
    return test()->seededSupportClientTenant()->id;
}

function ncfConfig(int $biz): ?object
{
    return DB::table('nfse_provider_configs')->where('business_id', $biz)->whereNull('deleted_at')->first();
}

function ncfLimpar(): void
{
    DB::table('nfse_provider_configs')->whereIn('business_id', [ncfA(), ncfB()])->delete();
}

/** Regime da empresa; o que havia antes volta no afterEach. */
function ncfRegime(int $biz, string $regime): void
{
    DB::table('nfe_business_configs')->where('business_id', $biz)->delete();
    DB::table('nfe_business_configs')->insert([
        'business_id' => $biz, 'regime' => $regime, 'tributacao_default' => '[]', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function ncfComo(\App\User $u, int $biz): void
{
    test()->actingAs($u)->withSession(['business.id' => $biz, 'user.business_id' => $biz]);
}

function ncfDados(array $extra = []): array
{
    return array_merge([
        'ambiente'              => 'homologacao',
        'municipio_codigo_ibge' => '4218707',
        'prestador_cnpj'        => '11.222.333/0001-81', # pii-allowlist (CNPJ fictício de teste)
        'prestador_im'          => '12345',
        'serie_default'         => '1',
        'cnae'                  => '6201-5/00',
    ], $extra);
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: nfse_provider_configs tem FK para business e enum de ambiente.');
    }
    if (! Schema::hasTable('nfse_provider_configs')) {
        $this->markTestSkipped('Migrations do NFSe não rodaram.');
    }
    ncfLimpar();
    $this->regimesAntes = DB::table('nfe_business_configs')->whereIn('business_id', [ncfA(), ncfB()])->get();
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite' && Schema::hasTable('nfse_provider_configs')) {
        ncfLimpar();
        DB::table('nfe_business_configs')->whereIn('business_id', [ncfA(), ncfB()])->delete();
        foreach ($this->regimesAntes as $linha) {
            DB::table('nfe_business_configs')->insert((array) $linha);
        }
    }
});

// ---------------------------------------------------------------------------------------
// UC-FCFG-13 · Dados do prestador gravam na empresa da sessão  [T0]
// ---------------------------------------------------------------------------------------
it('UC-FCFG-13 · grava na empresa da sessão e ignora business_id do request', function () {
    $semGate = test()->usuarioComPermissoes(['fiscal.access']);
    $editorA = test()->usuarioComPermissoes(['fiscal.config.edit']);

    // Sem fiscal.config.edit → 403, nada gravado.
    ncfComo($semGate, ncfA());
    $this->post('/nfse/configuracao', ncfDados())->assertForbidden();
    expect(ncfConfig(ncfA()))->toBeNull();

    // Município com 6 dígitos → erro no campo, nada gravado.
    ncfComo($editorA, ncfA());
    $this->post('/nfse/configuracao', ncfDados(['municipio_codigo_ibge' => '421870']))
        ->assertSessionHasErrors('municipio_codigo_ibge');
    expect(ncfConfig(ncfA()))->toBeNull();

    // Válido, com business_id da OUTRA empresa no corpo: grava na da sessão, a outra intacta.
    $this->post('/nfse/configuracao', ncfDados(['business_id' => ncfB()]))->assertSessionHasNoErrors();

    $a = ncfConfig(ncfA());
    expect($a)->not->toBeNull();
    expect($a->prestador_cnpj)->toBe('11222333000181');
    expect($a->prestador_im)->toBe('12345');
    expect($a->municipio_codigo_ibge)->toBe('4218707');
    expect($a->ambiente)->toBe('homologacao');
    expect(ncfConfig(ncfB()))->toBeNull();

    // Editor da empresa B só alcança a configuração da B.
    $editorB = test()->usuarioComPermissoes(['fiscal.config.edit'], test()->seededSupportClientTenant());
    ncfComo($editorB, ncfB());
    $this->post('/nfse/configuracao', ncfDados(['prestador_im' => '99999']))->assertSessionHasNoErrors();
    expect(ncfConfig(ncfB())->prestador_im)->toBe('99999');
    expect(ncfConfig(ncfA())->prestador_im)->toBe('12345');
});

// ---------------------------------------------------------------------------------------
// UC-FCFG-14 · Trocar o ambiente da NFS-e tem a trava da NF-e  [T0]
// ---------------------------------------------------------------------------------------
it('UC-FCFG-14 · produção exige fiscal.config.ambiente, destino digitado e motivo', function () {
    $editor = test()->usuarioComPermissoes(['fiscal.config.edit']);
    $comGate = test()->usuarioComPermissoes(['fiscal.config.edit', 'fiscal.config.ambiente']);
    ncfRegime(ncfA(), 'lucro_presumido'); // fora do Simples: a trava da alíquota é o UC-FCFG-36

    ncfComo($editor, ncfA());
    $this->post('/nfse/configuracao', ncfDados())->assertSessionHasNoErrors();
    expect(ncfConfig(ncfA())->ambiente)->toBe('homologacao');

    // Só fiscal.config.edit: pedir produção é 403 e o ambiente não muda.
    $this->post('/nfse/configuracao', ncfDados([
        'ambiente' => 'producao', 'motivo' => 'fim dos testes com o contador', 'confirmacao' => 'PRODUÇÃO',
    ]))->assertForbidden();
    expect(ncfConfig(ncfA())->ambiente)->toBe('homologacao');

    ncfComo($comGate, ncfA());

    // Sem cerimônia → erro nos dois campos, nada muda.
    $this->post('/nfse/configuracao', ncfDados(['ambiente' => 'producao']))
        ->assertSessionHasErrors(['motivo', 'confirmacao']);
    expect(ncfConfig(ncfA())->ambiente)->toBe('homologacao');

    // "sim" não é o nome do destino → nada muda.
    $this->post('/nfse/configuracao', ncfDados([
        'ambiente' => 'producao', 'motivo' => 'fim dos testes com o contador', 'confirmacao' => 'sim',
    ]))->assertSessionHasErrors('confirmacao');
    expect(ncfConfig(ncfA())->ambiente)->toBe('homologacao');

    // Cerimônia completa (sem acento, minúsculo: a fricção é escrever a palavra) → troca.
    $this->post('/nfse/configuracao', ncfDados([
        'ambiente' => 'producao', 'motivo' => 'fim dos testes com o contador', 'confirmacao' => 'producao',
    ]))->assertSessionHasNoErrors();
    expect(ncfConfig(ncfA())->ambiente)->toBe('producao');

    // A troca vira evento de auditoria com o motivo.
    if (Schema::hasTable('activity_log')) {
        $evento = DB::table('activity_log')
            ->where('log_name', 'nfse.config')
            ->where('description', 'nfse.ambiente_alterado')
            ->where('causer_id', $comGate->id)
            ->latest('id')
            ->first();
        expect($evento)->not->toBeNull();
        expect($evento->properties)->toContain('fim dos testes com o contador');
    }

    // A empresa vizinha segue sem configuração nenhuma.
    expect(ncfConfig(ncfB()))->toBeNull();
});

// ---------------------------------------------------------------------------------------
// UC-FCFG-22 · Alíquota efetiva do Simples (pTotTribSN do ME/EPP) grava na empresa da sessão  [T0]
// Decisão [W] 2026-12-21 ("Aprovo a opção (a)"): a Sefin recusa o indTotTrib do ME/EPP.
// ---------------------------------------------------------------------------------------
it('UC-FCFG-22 · alíquota do Simples grava na empresa da sessão, valida o formato e chega ao payload da emissão', function () {
    $editorA = test()->usuarioComPermissoes(['fiscal.config.edit']);
    $editorB = test()->usuarioComPermissoes(['fiscal.config.edit'], test()->seededSupportClientTenant());

    // B tem a sua alíquota; A grava a dela mandando o business_id da B no corpo.
    ncfComo($editorB, ncfB());
    $this->post('/nfse/configuracao', ncfDados(['aliquota_simples_nacional' => '4.50']))->assertSessionHasNoErrors();

    ncfComo($editorA, ncfA());
    foreach (['100', '6.125', '-1', 'abc'] as $ruim) {
        $this->post('/nfse/configuracao', ncfDados(['aliquota_simples_nacional' => $ruim]))
            ->assertSessionHasErrors('aliquota_simples_nacional');
    }
    expect(ncfConfig(ncfA()))->toBeNull();

    $this->post('/nfse/configuracao', ncfDados(['aliquota_simples_nacional' => '6', 'business_id' => ncfB()]))
        ->assertSessionHasNoErrors();
    expect((string) ncfConfig(ncfA())->aliquota_simples_nacional)->toBe('6.00')
        ->and((string) ncfConfig(ncfB())->aliquota_simples_nacional)->toBe('4.50');

    // O payload da emissão lê a alíquota da empresa, formatada para o TSDec2V2.
    $servico = app(\Modules\NFSe\Services\NfseEmissaoService::class);
    $dados = [
        'competencia' => '2026-12', 'tomador_nome' => 'Tomador Teste', 'descricao' => 'Teste',
        'lc116_codigo' => '1.05', 'valor_servicos' => '1.00', 'aliquota_iss' => '0.02',
    ];
    expect($servico->montarPayload($dados, ncfA())->aliquotaSimplesNacional)->toBe('6.00')
        ->and($servico->montarPayload($dados, ncfB())->aliquotaSimplesNacional)->toBe('4.50');

    // Apagar o campo volta a "não informada" (a emissão do ME/EPP passa a recusar antes da Sefin).
    $this->post('/nfse/configuracao', ncfDados(['aliquota_simples_nacional' => '']))->assertSessionHasNoErrors();
    expect(ncfConfig(ncfA())->aliquota_simples_nacional)->toBeNull()
        ->and($servico->montarPayload($dados, ncfA())->aliquotaSimplesNacional)->toBeNull()
        ->and((string) ncfConfig(ncfB())->aliquota_simples_nacional)->toBe('4.50');
});

// ---------------------------------------------------------------------------------------
// UC-FCFG-23 · Config antiga com série "RPS" abre com "1" e o card salva  [T0]
// ---------------------------------------------------------------------------------------
it('UC-FCFG-23 · config com a série antiga "RPS" abre com "1" e salvar o card passa', function () {
    $this->withoutVite();
    $editorA = test()->usuarioComPermissoes(['fiscal.access', 'fiscal.config.edit']);
    $editorB = test()->usuarioComPermissoes(['fiscal.config.edit'], test()->seededSupportClientTenant());

    // As duas empresas com a configuração de antes da validação: série "RPS" (padrão da coluna).
    ncfComo($editorB, ncfB());
    $this->post('/nfse/configuracao', ncfDados())->assertSessionHasNoErrors();
    ncfComo($editorA, ncfA());
    $this->post('/nfse/configuracao', ncfDados())->assertSessionHasNoErrors();
    DB::table('nfse_provider_configs')->whereIn('business_id', [ncfA(), ncfB()])->update(['serie_default' => 'RPS']);

    // Reenviar "RPS" é recusado (a regra do POST não mudou) e nada grava.
    $this->post('/nfse/configuracao', ncfDados(['serie_default' => 'RPS', 'aliquota_simples_nacional' => '6']))
        ->assertSessionHasErrors('serie_default');
    expect(ncfConfig(ncfA())->aliquota_simples_nacional)->toBeNull();

    // A tela recebe "1" no lugar de "RPS"; salvar com o que ela mostra passa.
    $this->get('/fiscal/config?tab=ambiente')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Fiscal/Config')->where('nfse.serie', '1'));
    $this->post('/nfse/configuracao', ncfDados(['serie_default' => '1', 'aliquota_simples_nacional' => '6']))
        ->assertSessionHasNoErrors();

    expect(ncfConfig(ncfA())->serie_default)->toBe('1')
        ->and((string) ncfConfig(ncfA())->aliquota_simples_nacional)->toBe('6.00')
        // A outra empresa segue com o que tinha: abrir a tela não grava nada.
        ->and(ncfConfig(ncfB())->serie_default)->toBe('RPS');
});

// ---------------------------------------------------------------------------------------
// UC-FCFG-36 · Alíquota provisória do Simples não vai para produção  [T0]
// Decisão [W] 2026-12-28 ("Fazer a trava").
// ---------------------------------------------------------------------------------------
it('UC-FCFG-36 · ME/EPP só vai para produção com a alíquota confirmada, e mudar o número pede confirmar de novo', function () {
    $dono = test()->usuarioComPermissoes(['fiscal.config.edit', 'fiscal.config.ambiente']);
    ncfRegime(ncfA(), 'simples');
    ncfRegime(ncfB(), 'simples');
    $producao = ['ambiente' => 'producao', 'motivo' => 'fim dos testes com o contador', 'confirmacao' => 'PRODUÇÃO'];

    // Em homologação a provisória grava normalmente.
    ncfComo($dono, ncfA());
    $this->post('/nfse/configuracao', ncfDados(['aliquota_simples_nacional' => '6.00']))->assertSessionHasNoErrors();
    expect(ncfConfig(ncfA())->aliquota_simples_confirmada_em)->toBeNull();

    // Produção: sem alíquota e com alíquota provisória, recusa e nada muda.
    $this->post('/nfse/configuracao', ncfDados($producao))->assertSessionHasErrors('aliquota_simples_nacional');
    $this->post('/nfse/configuracao', ncfDados($producao + ['aliquota_simples_nacional' => '7.30']))
        ->assertSessionHasErrors('aliquota_simples_confirmada');
    // Marcar sem número não confirma nada.
    $this->post('/nfse/configuracao', ncfDados($producao + ['aliquota_simples_confirmada' => '1']))
        ->assertSessionHasErrors('aliquota_simples_nacional');
    expect(ncfConfig(ncfA())->ambiente)->toBe('homologacao')
        ->and((string) ncfConfig(ncfA())->aliquota_simples_nacional)->toBe('6.00');

    // Confirmada: passa, com a data e o registro de quem confirmou.
    $this->post('/nfse/configuracao', ncfDados($producao + ['aliquota_simples_nacional' => '7.30', 'aliquota_simples_confirmada' => '1']))
        ->assertSessionHasNoErrors();
    expect(ncfConfig(ncfA())->ambiente)->toBe('producao')
        ->and(ncfConfig(ncfA())->aliquota_simples_confirmada_em)->not->toBeNull();
    $evento = DB::table('activity_log')->where('log_name', 'nfse.config')->where('causer_id', $dono->id)
        ->where('description', 'nfse.aliquota_simples_confirmada')->latest('id')->first();
    expect($evento)->not->toBeNull()->and($evento->properties)->toContain('7.30');

    // Salvar de novo o mesmo número confirmado conserva a data da confirmação.
    DB::table('nfse_provider_configs')->where('business_id', ncfA())->update(['aliquota_simples_confirmada_em' => '2026-01-02 10:00:00']);
    $this->post('/nfse/configuracao', ncfDados(['ambiente' => 'producao', 'aliquota_simples_nacional' => '7.3', 'aliquota_simples_confirmada' => '1']))
        ->assertSessionHasNoErrors();
    expect((string) ncfConfig(ncfA())->aliquota_simples_confirmada_em)->toBe('2026-01-02 10:00:00');

    // Já em produção, número novo sem confirmar é recusado.
    $this->post('/nfse/configuracao', ncfDados(['ambiente' => 'producao', 'aliquota_simples_nacional' => '8.00']))
        ->assertSessionHasErrors('aliquota_simples_confirmada');
    expect((string) ncfConfig(ncfA())->aliquota_simples_nacional)->toBe('7.30');

    // A confirmação da A não vale para a B.
    $donoB = test()->usuarioComPermissoes(['fiscal.config.edit', 'fiscal.config.ambiente'], test()->seededSupportClientTenant());
    ncfComo($donoB, ncfB());
    $this->post('/nfse/configuracao', ncfDados($producao + ['aliquota_simples_nacional' => '7.30']))
        ->assertSessionHasErrors('aliquota_simples_confirmada');
    expect(ncfConfig(ncfB()))->toBeNull();
});

it('UC-FCFG-36 · na emissão, a provisória para em produção antes de chamar a Sefin e passa em homologação', function () {
    ncfRegime(ncfA(), 'simples');
    $cert = Mockery::mock(\Modules\NfeBrasil\Services\CertificadoService::class);
    $cert->shouldReceive('certificadoAtivo')->andReturn(new \Modules\NfeBrasil\Models\NfeCertificado(['valido_ate' => now()->addYear()]));
    $cert->shouldReceive('carregarCertificado')->andReturn(['pfx_binary' => 'pfx-ficticio', 'senha' => 'x']);
    app()->instance(\Modules\NfeBrasil\Services\CertificadoService::class, $cert);
    $provedor = Mockery::mock(\Modules\NFSe\Contracts\NfseProviderInterface::class);
    $chamadas = 0;
    $provedor->shouldReceive('emitir')->andReturnUsing(function () use (&$chamadas) {
        $chamadas++;
        throw new \Modules\NFSe\Exceptions\NfseException('recusa simulada da Sefin', 'SIMULADA');
    });
    $servico = new \Modules\NFSe\Services\NfseEmissaoService($provedor);
    $emitir = function (string $ambiente, ?string $confirmadaEm) use ($servico): string {
        ncfLimpar();
        DB::table('nfse_provider_configs')->insert([
            'business_id' => ncfA(), 'provider' => 'sn_nfse_federal', 'municipio_codigo_ibge' => '4218707', 'serie_default' => '1',
            'lc116_codigo_default' => '1.05', 'aliquota_iss' => 0.02, 'aliquota_simples_nacional' => 6, 'ambiente' => $ambiente,
            'aliquota_simples_confirmada_em' => $confirmadaEm, 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            $servico->emitir($servico->montarPayload([
                'competencia' => '2026-12', 'tomador_nome' => 'Tomador Teste', 'descricao' => 'Teste '.uniqid(),
                'lc116_codigo' => '1.05', 'valor_servicos' => '1.00', 'aliquota_iss' => '0.02',
            ], ncfA()));
        } catch (\Modules\NFSe\Exceptions\NfseException $e) {
            return $e->getMessage();
        } finally {
            DB::table('nfse_emissoes')->where('business_id', ncfA())->where('tomador_nome', 'Tomador Teste')->delete();
        }

        return 'emitida';
    };

    expect($emitir('producao', null))->toContain('ainda é provisória')->and($chamadas)->toBe(0);
    expect($emitir('homologacao', null))->toContain('recusa simulada')->and($chamadas)->toBe(1);
    expect($emitir('producao', '2026-12-28 10:00:00'))->toContain('recusa simulada')->and($chamadas)->toBe(2);
});
