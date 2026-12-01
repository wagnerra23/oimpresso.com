<?php

declare(strict_types=1);
// @covers-us US-TO-002
// @covers-us US-TO-003
// Cobre UC-TOP-05..07 (resources/js/Pages/TerapiaOcupacional/ProntuarioTo.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\TerapiaOcupacional\Entities\Aplicacao;
use Modules\TerapiaOcupacional\Services\Instrumentos\CatalogoFuncional;
use Modules\TerapiaOcupacional\Services\SecaoFuncionalDoLaudo;
use Modules\TerapiaOcupacional\Services\TerapiaOcupacionalAcesso as TO;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Instrumentos funcionais e seção funcional do laudo (US-TO-002/003 · ADR 0461). Critério de pronto do MVP:
 * o WHODAS aplicado em 3 momentos aparece em gráfico e pré-preenche a seção funcional do laudo conjunto com
 * os códigos CIF. A pontuação é do servidor; a TO fornece evidência, não calcula a deficiência.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('to_aplicacoes') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do TerapiaOcupacional, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, [TO::PACOTE, LC::PACOTE], true) && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);
    config(['terapiaocupacional.instrumentos_liberados' => CatalogoFuncional::INSTRUMENTOS]);

    $this->to = $this->usuarioComPermissoes([TO::PERMISSAO], $this->seededTenant());
    $this->to99 = $this->usuarioComPermissoes([TO::PERMISSAO], $this->seededSupportClientTenant());
    $this->pac = F::paciente($this->b98, (int) $this->to->id);
    $this->pac99 = F::paciente($this->b99, (int) $this->to99->id);
    $this->plano = toIPlano($this->b98, (int) $this->pac->id, $this->to, '12345-TO', 'SC');
    $this->plano99 = toIPlano($this->b99, (int) $this->pac99->id, $this->to99, '999-TO', 'PR');
    $this->url = "/terapia-ocupacional/planos/{$this->plano->id}";
});

function toIPlano(int $biz, int $pacienteId, $to, string $registro, string $uf): Plano
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pacienteId,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subMonths(7)->toDateString(),
    ]);
    // SUPERADMIN: idem.
    Membro::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => 'terapeuta_ocupacional',
        'user_id' => $to->id, 'conselho' => 'CREFITO', 'registro' => $registro, 'uf' => $uf, 'entrou_em' => now()->subMonths(7)->toDateString(),
    ]);

    return $plano;
}

function toIComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Respostas completas do instrumento, todas com o mesmo valor (ou o máximo do item). */
function toIRespostas(string $instrumento, int $valor): array
{
    $r = [];
    foreach (CatalogoFuncional::itens($instrumento) as $i) {
        $r[$i['codigo']] = in_array($valor, $i['valores'], true) ? $valor : max($i['valores']);
    }

    return $r;
}

it('UC-TOP-05 · WHODAS 12 em 3 momentos: pontuado no servidor e em série por data para o gráfico', function () {
    toIComo($this, $this->to);
    foreach ([[6, 'basal', 4], [3, '3 meses', 3], [0, '6 meses', 2]] as [$meses, $momento, $valor]) {
        $this->post("{$this->url}/instrumentos", [
            'instrumento' => 'whodas12', 'aplicado_em' => now()->subMonths($meses)->toDateString(), 'momento' => $momento,
            'respostas' => toIRespostas('whodas12', $valor),
        ])->assertRedirect()->assertSessionHasNoErrors();
    }
    $aps = Aplicacao::query()->where('plano_id', $this->plano->id)->orderBy('aplicado_em')->get();
    expect($aps)->toHaveCount(3)
        ->and($aps->pluck('crefito_registro')->unique()->values()->all())->toBe(['12345-TO'])
        ->and($aps->map(fn ($a) => (float) $a->escore)->all())->toBe([48.0, 36.0, 24.0])
        ->and($aps->map(fn ($a) => (float) $a->percentual)->all())->toBe([75.0, 50.0, 25.0]);

    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->has('aplicacoes', 3)
        ->where('aplicacoes.0.momento', 'basal')
        // O JSON da página manda 75.0 como 75: compara o número, não o tipo.
        ->where('aplicacoes.0.percentual', fn ($v) => (float) $v === 75.0)
        ->where('aplicacoes.2.percentual', fn ($v) => (float) $v === 25.0)
        ->where('aplicacoes.2.detalhe.D2.soma', 4)
        ->has('instrumentos', 4));
});

it('UC-TOP-06 · Barthel, Lawton e WHODAS 36; resposta inválida, data futura e instrumento fora do catálogo recusados', function () {
    toIComo($this, $this->to);
    $hoje = now()->toDateString();
    $this->post("{$this->url}/instrumentos", ['instrumento' => 'barthel', 'aplicado_em' => $hoje, 'respostas' => toIRespostas('barthel', 5)])->assertSessionHasNoErrors();
    $this->post("{$this->url}/instrumentos", ['instrumento' => 'lawton', 'aplicado_em' => $hoje, 'respostas' => toIRespostas('lawton', 1)])->assertSessionHasNoErrors();
    $semTrabalho = array_diff_key(toIRespostas('whodas36', 1), array_flip(CatalogoFuncional::WHODAS_TRABALHO));
    $this->post("{$this->url}/instrumentos", ['instrumento' => 'whodas36', 'aplicado_em' => $hoje, 'trabalha' => false, 'respostas' => $semTrabalho])->assertSessionHasNoErrors();
    $esc = Aplicacao::query()->where('plano_id', $this->plano->id)->orderBy('id')->get()->keyBy('instrumento');
    expect((float) $esc['barthel']->escore)->toBe(50.0)
        ->and((float) $esc['lawton']->escore)->toBe(8.0)
        ->and((float) $esc['whodas36']->escore)->toBe(32.0)
        ->and($esc['whodas36']->trabalha)->toBeFalse();

    $de = fn () => $this->from($this->url);
    $de()->post("{$this->url}/instrumentos", ['instrumento' => 'barthel', 'aplicado_em' => $hoje, 'respostas' => ['banho' => 10] + toIRespostas('barthel', 5)])
        ->assertSessionHasErrors('respostas.banho');
    $de()->post("{$this->url}/instrumentos", ['instrumento' => 'lawton', 'aplicado_em' => now()->addDay()->toDateString(), 'respostas' => toIRespostas('lawton', 1)])
        ->assertSessionHasErrors('aplicado_em');
    $de()->post("{$this->url}/instrumentos", ['instrumento' => 'copm', 'aplicado_em' => $hoje, 'respostas' => ['x' => 1]])
        ->assertSessionHasErrors('instrumento');
    $de()->post("{$this->url}/instrumentos", ['instrumento' => 'whodas36', 'aplicado_em' => $hoje, 'respostas' => $semTrabalho])
        ->assertSessionHasErrors('trabalha');

    // Sem o registro na OMS, o WHODAS fica desligado (só Barthel e Lawton liberados).
    config(['terapiaocupacional.instrumentos_liberados' => ['barthel', 'lawton']]);
    $de()->post("{$this->url}/instrumentos", ['instrumento' => 'whodas12', 'aplicado_em' => $hoje, 'respostas' => toIRespostas('whodas12', 1)])
        ->assertSessionHasErrors('instrumento');
    $this->get($this->url)->assertInertia(fn (AssertableInertia $p) => $p->has('instrumentos', 2));
    expect(Aplicacao::query()->where('plano_id', $this->plano->id)->count())->toBe(3);
});

it('UC-TOP-07 · a seção funcional do laudo sai pré-preenchida com a série e os códigos CIF; a 99 não entra', function () {
    toIComo($this, $this->to);
    foreach ([[6, 4], [3, 3], [0, 2]] as [$meses, $valor]) {
        $this->post("{$this->url}/instrumentos", [
            'instrumento' => 'whodas12', 'aplicado_em' => now()->subMonths($meses)->toDateString(), 'respostas' => toIRespostas('whodas12', $valor),
        ])->assertSessionHasNoErrors();
    }
    $this->post("{$this->url}/instrumentos", ['instrumento' => 'barthel', 'aplicado_em' => now()->toDateString(), 'respostas' => toIRespostas('barthel', 10)])->assertSessionHasNoErrors();
    // SUPERADMIN: aplicação da 99 para o mesmo número de paciente não pode vazar para a seção da 98.
    Aplicacao::withoutGlobalScopes()->create([
        'business_id' => $this->b99, 'plano_id' => $this->plano99->id, 'paciente_id' => $this->pac->id, 'instrumento' => 'lawton',
        'aplicado_em' => now()->toDateString(), 'respostas' => toIRespostas('lawton', 0), 'escore' => 0, 'escore_minimo' => 0,
        'escore_maximo' => 8, 'percentual' => 0, 'detalhe' => [], 'autor_id' => $this->to99->id, 'crefito_registro' => '999-TO', 'crefito_uf' => 'PR',
    ]);

    $secao = app(SecaoFuncionalDoLaudo::class)->resumo($this->b98, (int) $this->pac->id);
    expect($secao)->not->toBeNull();
    $dom = collect($secao['dominios'])->keyBy('dominio');
    expect(array_column($dom['locomocao']['serie'], 'percentual'))->toBe([75.0, 50.0, 25.0])
        ->and(array_column($dom['locomocao']['cif'], 'codigo'))->toBe(['d4154', 'd4501'])
        ->and(array_unique(array_column($dom['autocuidado']['serie'], 'instrumento')))->toEqualCanonicalizing(['whodas12', 'barthel'])
        ->and(array_column($dom['trabalho']['serie'], 'instrumento'))->not->toContain('lawton') // o Lawton da 99 não entra
        ->and(array_column($dom['trabalho']['cif'], 'codigo'))->toContain('d640', 'd850')
        ->and($secao['aviso'])->toContain('não calcula a deficiência');
    $rotulos = array_column($secao['itens'], 'rotulo');
    expect($rotulos)->toContain('Locomoção · CIF', 'Autocuidado · Índice de Barthel', 'Trabalho · WHODAS 2.0 (12 itens) D5');

    // A prévia da seção aparece no prontuário da TO.
    $this->get($this->url)->assertInertia(fn (AssertableInertia $p) => $p
        ->where('secao.titulo', 'Avaliação funcional da terapia ocupacional')
        ->has('secao.dominios', 3));

    // Paciente sem aplicação nesta empresa → sem seção (o laudo fica em texto livre).
    expect(app(SecaoFuncionalDoLaudo::class)->resumo($this->b99, (int) $this->pac99->id))->toBeNull();
});