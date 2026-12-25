<?php

declare(strict_types=1);
// @covers-us US-ASSOC-001
// @covers-us US-ASSOC-026

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Representante;
use Modules\Associacoes\Services\AssociacoesAcesso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Regra de acesso do módulo (ADR 0451 D4), que as ondas 3 a 6 usam em toda consulta:
 * pacote da empresa → `associacoes.access` → alcance. Sem papel de rede (ADR 0469): na empresa da
 * plataforma (a que guarda várias fichas) o superadmin vê todas e os demais só as associações em
 * que são representantes; `associacoes.rede` não existe mais. Tenant 98 × 99 (ADR 0358).
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_representantes')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    // Pacote ligado só para a 98 (idioma do ClienteVeiculosModuleGateTest: Mockery partial no container).
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $this->acesso = app(AssociacoesAcesso::class);
});

function assocAcessoComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function assocAcessoAssociacao(int $biz, string $nome): Associacao
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    return Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => $nome.' '.uniqid(), 'cidade' => 'Cidade Fixture']);
}

it('US-ASSOC-001 · sem o pacote da empresa ninguém entra, nem com a permissão', function () {
    $u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $semPermissao = $this->usuarioComPermissoes([], $this->seededTenant());

    expect($this->acesso->liberado($u98, $this->b98))->toBeTrue()
        ->and($this->acesso->liberado($u99, $this->b99))->toBeFalse()
        ->and($this->acesso->liberado($semPermissao, $this->b98))->toBeFalse()
        ->and($this->acesso->liberado(null, $this->b98))->toBeFalse();
});

it('US-ASSOC-001 · US-ASSOC-026 · representante vê só a associação dele; só o superadmin vê todas as fichas', function () {
    $a = assocAcessoAssociacao($this->b98, 'Associação A');
    $b = assocAcessoAssociacao($this->b98, 'Associação B');

    $rep = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $superadmin = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    config(['constants.administrator_usernames' => $superadmin->username]);
    // Sem o superadmin, nem o Admin da empresa abre todas: não existe mais `associacoes.rede`.
    $admin = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#'.$this->b98, 'business_id' => $this->b98, 'guard_name' => 'web']));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    // SUPERADMIN: fixture do vínculo.
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $a->id, 'user_id' => $rep->id]);

    assocAcessoComo($this, $rep);
    $ids = $this->acesso->restringir(Associacao::query(), $rep, 'id')->pluck('id')->map('intval')->all();
    expect($ids)->toBe([(int) $a->id])
        ->and($this->acesso->associacoesVisiveis($rep))->toBe([(int) $a->id]);

    // Discriminante: o superadmin (a plataforma) enxerga as duas (alcance null = todas as fichas).
    assocAcessoComo($this, $superadmin);
    expect($this->acesso->vePlataforma($superadmin))->toBeTrue()
        ->and($this->acesso->associacoesVisiveis($superadmin))->toBeNull()
        ->and($this->acesso->restringir(Associacao::query(), $superadmin, 'id')->pluck('id')->all())
        ->toContain($a->id)->toContain($b->id);

    // O Admin da empresa da plataforma, sem ser representante, não vê nenhuma (nem é a plataforma).
    assocAcessoComo($this, $admin);
    expect($this->acesso->vePlataforma($admin))->toBeFalse()
        ->and($this->acesso->associacoesVisiveis($admin))->toBe([]);
});

it('US-ASSOC-026 · a permissão `associacoes.rede` não existe mais (nem no papel, nem na regra)', function () {
    $valores = array_column((new \Modules\Associacoes\Http\Controllers\DataController)->user_permissions(), 'value');
    expect($valores)->not->toContain('associacoes.rede')
        ->and(defined(AssociacoesAcesso::class.'::PERMISSAO_REDE'))->toBeFalse()
        ->and(method_exists(AssociacoesAcesso::class, 'veARede'))->toBeFalse();

    $fontes = '';
    foreach (glob(base_path('Modules/Associacoes/{Services,Http/Controllers,Http/Middleware}/*.php'), GLOB_BRACE) ?: [] as $arq) {
        $fontes .= (string) file_get_contents($arq);
    }
    // Só sobra em comentário explicando que saiu; nenhum can('associacoes.rede').
    expect($fontes)->not->toMatch("/can\\(\\s*['\"]associacoes\\.rede/");
});

it('US-ASSOC-001 · na empresa da plataforma, usuário com acesso e sem vínculo não vê associação nenhuma', function () {
    // Duas fichas: a 98 faz o papel da empresa da plataforma.
    assocAcessoAssociacao($this->b98, 'Associação C');
    assocAcessoAssociacao($this->b98, 'Associação D');
    $semVinculo = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());

    assocAcessoComo($this, $semVinculo);
    expect($this->acesso->associacoesVisiveis($semVinculo))->toBe([])
        ->and($this->acesso->restringir(Associacao::query(), $semVinculo, 'id')->count())->toBe(0);
});

it('US-ASSOC-001 · a frase de "sem acesso" sai em português em qualquer idioma da empresa, nunca a chave', function (string $modulo) {
    $arquivo = collect(glob(base_path("Modules/*/Resources/lang/{pt,pt-BR}/{$modulo}.php"), GLOB_BRACE))->sole();
    foreach (['pt', 'pt-BR', 'en', 'es'] as $idioma) {
        app()->setLocale($idioma);
        foreach (require $arquivo as $chave => $frase) {
            expect(__("{$modulo}::{$modulo}.{$chave}"))->toBe($frase);
        }
    }
})->with([
    'associacoes', 'captacao', 'juridico', 'nucleopaciente', 'medicina', 'nutricao', 'psicologia', 'servicosocial',
    'terapiaocupacional', 'educacaofisica', 'linhacuidado', 'direitos', 'diagnosticofibro', 'fisio',
]);
