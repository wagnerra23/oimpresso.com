<?php

declare(strict_types=1);
// @covers-us US-TO-011
// @covers-us US-TO-003
// Cobre UC-TOP-08 (resources/js/Pages/TerapiaOcupacional/ProntuarioTo.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Perfil;
use Modules\ServicoSocial\Entities\Secao;
use Modules\ServicoSocial\Services\FontesDaSecao;
use Modules\ServicoSocial\Services\ServicoSocialAcesso as SS;
use Modules\TerapiaOcupacional\Entities\Aplicacao;
use Modules\TerapiaOcupacional\Services\Instrumentos\CatalogoFuncional;
use Modules\TerapiaOcupacional\Services\Instrumentos\PontuacaoFuncional;
use Modules\TerapiaOcupacional\Services\TerapiaOcupacionalAcesso as TO;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * A seção funcional da TO chega ao laudo biopsicossocial conjunto do ServicoSocial (US-TO-011 · US-SS-003 ·
 * ADR 0461 D5): o ServicoSocial lê pelo serviço do TerapiaOcupacional (dono dos dados), nunca pela tabela.
 * Sem o pacote da TO na empresa, a seção fica em texto livre. ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('to_aplicacoes') || ! Schema::hasTable('ss_laudos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do TerapiaOcupacional, do ServicoSocial, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    toLPacotes($this, [TO::PACOTE, LC::PACOTE, SS::PACOTE]);

    $this->social = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->to = $this->usuarioComPermissoes([SS::PERMISSAO, TO::PERMISSAO], $this->seededTenant());
    $this->pac = F::paciente($this->b98, (int) $this->social->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $this->pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subMonths(7)->toDateString(),
    ]);
    foreach ([[$this->social, 'assistente_social', 'CRESS', '1234'], [$this->to, 'terapeuta_ocupacional', 'CREFITO', '12345-TO']] as [$u, $papel, $conselho, $registro]) {
        // SUPERADMIN: fixture monta a equipe na empresa 98.
        Membro::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $u->id,
            'conselho' => $conselho, 'registro' => $registro, 'uf' => 'SC', 'entrou_em' => now()->subMonths(7)->toDateString(),
        ]);
    }
    // SUPERADMIN: perfil CRESS do assistente social do caso.
    Perfil::withoutGlobalScopes()->create(['business_id' => $this->b98, 'user_id' => $this->social->id, 'cress_numero' => '1234', 'cress_regiao' => '12ª Região', 'uf' => 'SC']);

    // WHODAS 12 em 3 momentos (todos 4, 3 e 2), pontuados pelo serviço do módulo.
    foreach ([[6, 4], [3, 3], [0, 2]] as [$meses, $valor]) {
        $respostas = array_fill_keys(array_keys(CatalogoFuncional::WHODAS12), $valor);
        $p = (new PontuacaoFuncional())->pontuar('whodas12', $respostas);
        // SUPERADMIN: fixture da série na empresa 98.
        Aplicacao::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'paciente_id' => $this->pac->id, 'instrumento' => 'whodas12',
            'aplicado_em' => now()->subMonths($meses)->toDateString(), 'respostas' => $p['respostas'], 'escore' => $p['escore'],
            'escore_minimo' => $p['minimo'], 'escore_maximo' => $p['maximo'], 'percentual' => $p['percentual'], 'detalhe' => $p['detalhe'],
            'autor_id' => $this->to->id, 'crefito_registro' => '12345-TO', 'crefito_uf' => 'SC',
        ]);
    }
});

/** Empresas 98 e 99 com os pacotes dados; nenhuma outra. */
function toLPacotes($t, array $pacotes): void
{
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $pacotes, true) && in_array((int) $biz, [$t->b98, $t->b99], true));
    app()->instance(ModuleUtil::class, $fake);
}

function toLComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

it('UC-TOP-08 · a seção da TO no laudo conjunto vem do TerapiaOcupacional com a série e os códigos CIF', function () {
    $fontes = app(FontesDaSecao::class);
    expect($fontes->temFonte('terapeuta_ocupacional'))->toBeTrue();
    $resumo = $fontes->resumo('terapeuta_ocupacional', $this->b98, (int) $this->pac->id);
    expect($resumo)->not->toBeNull()
        ->and($resumo['titulo'])->toBe('Avaliação funcional da terapia ocupacional')
        ->and($resumo['referencia'])->toStartWith('to_aplicacoes#');
    $porRotulo = collect($resumo['itens'])->pluck('valor', 'rotulo');
    expect($porRotulo['Locomoção · CIF'])->toContain('d4154')->toContain('d4501')
        ->and($porRotulo['Locomoção · WHODAS 2.0 (12 itens) D2'])->toContain('8 (2 a 10)')->toContain('6 (2 a 10)')->toContain('4 (2 a 10)')
        ->and($porRotulo['Aviso'])->toContain('não calcula a deficiência');

    // Fluxo do laudo: o assistente social inicia com a seção da TO; a TO salva e a seção grava a evidência.
    toLComo($this, $this->social);
    $this->post('/servico-social/laudos', ['plano_id' => $this->plano->id, 'profissoes' => ['terapeuta_ocupacional']])->assertRedirect()->assertSessionHasNoErrors();
    $laudo = Laudo::query()->where('plano_id', $this->plano->id)->latest('id')->firstOrFail();
    $secao = Secao::query()->where('laudo_id', $laudo->id)->where('profissao', 'terapeuta_ocupacional')->firstOrFail();
    toLComo($this, $this->to);
    $this->from("/servico-social/laudos/{$laudo->id}")->put("/servico-social/laudos/{$laudo->id}/secoes/{$secao->id}", ['texto' => 'Funcionalidade em melhora nos três domínios.'])
        ->assertSessionHasNoErrors();
    $gravada = Secao::query()->findOrFail($secao->id)->dados_modulo;
    expect($gravada['referencia'])->toStartWith('to_aplicacoes#')
        ->and(collect($gravada['itens'])->pluck('rotulo')->all())->toContain('Autocuidado · CIF', 'Trabalho · CIF', 'Locomoção · CIF');
});

it('UC-TOP-08 · sem o pacote da TO, ou para outra empresa, a seção fica em texto livre', function () {
    toLPacotes($this, [LC::PACOTE, SS::PACOTE]);
    expect(app(FontesDaSecao::class)->resumo('terapeuta_ocupacional', $this->b98, (int) $this->pac->id))->toBeNull();

    toLPacotes($this, [TO::PACOTE, LC::PACOTE, SS::PACOTE]);
    // A 99 não tem aplicação para esse paciente: nada vaza entre empresas.
    expect(app(FontesDaSecao::class)->resumo('terapeuta_ocupacional', $this->b99, (int) $this->pac->id))->toBeNull();
});