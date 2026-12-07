<?php

declare(strict_types=1);
// @covers-us US-NP-017
// Cobre UC-NPL-00..05 (Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Pacientes/Index.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Http\Controllers\DataController as FisioMenu;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as A;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lista "Pacientes" da SAÚDE (ADR 0466 item 5 · US-NP-017). Isolamento 98 × 99 (ADR 0358) e alcance
 * dentro da empresa pela regra do Dossiê: carteira vê todos; sem ela, só os pacientes dos planos em
 * que o usuário está na equipe. A prop `paginator` é deferida: o 2º request leva os headers que o
 * cliente Inertia manda de fato. ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    $tabelas = ['np_pacientes', 'lc_planos', 'fisio_patients'];
    if (DB::connection()->getDriverName() === 'sqlite' || collect($tabelas)->contains(fn ($t) => ! Schema::hasTable($t))) {
        $this->markTestSkipped('Exige MySQL com as migrations do NucleoPaciente, LinhaCuidado e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->pacotes = [A::PACOTE => [$this->b98, $this->b99], 'fisio_module' => [$this->b98, $this->b99]];
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array((int) $biz, $this->pacotes[$perm] ?? [], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->gestor = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->prof = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->semPerm = $this->usuarioComPermissoes([], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $this->ana = nplPaciente($this->b98, (int) $this->gestor->id, 'Ana Lista Npl');
    $this->bia = nplPaciente($this->b98, (int) $this->gestor->id, 'Bia Lista Npl');
    $this->caio = nplPaciente($this->b98, (int) $this->gestor->id, 'Caio Lista Npl', ['blocked_at' => now()]);
    $this->davi99 = nplPaciente($this->b99, (int) $this->u99->id, 'Davi Lista Npl');

    // SUPERADMIN: fixture grava nas empresas do teste; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem — o profissional só está na equipe do plano da Ana.
    $plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $this->ana->id,
        'titulo' => 'Plano Npl', 'situacao' => 'ativo', 'inicio' => now()->subMonth()->toDateString(),
    ]);
    // SUPERADMIN: idem.
    Membro::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => 'fisioterapeuta',
        'user_id' => $this->prof->id, 'conselho' => 'CREFITO', 'registro' => '4321-F', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
    ]);
});

function nplPaciente(int $biz, int $userId, string $nome, array $extra = []): Patient
{
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48999990000',
        'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);

    return F::paciente($biz, $userId, array_merge(['contact_id' => $contato], $extra));
}

function nplComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** @return list<array<string, mixed>> linhas da prop deferida `paginator`, só as fixtures deste teste. */
function nplLinhas($t, string $query = ''): array
{
    $url = '/pacientes'.($query !== '' ? '?'.$query : '');
    $primeira = $t->get($url)->assertOk();
    $primeira->assertInertia(fn (AssertableInertia $p) => $p->component('NucleoPaciente/Pacientes/Index')->missing('paginator'));
    $versao = (string) ($primeira->viewData('page')['version'] ?? '');

    $parcial = $t->get($url, [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => $versao,
        'X-Inertia-Partial-Component' => 'NucleoPaciente/Pacientes/Index',
        'X-Inertia-Partial-Data' => 'paginator',
    ])->assertOk();

    $linhas = $parcial->json('props.paginator.data');
    expect($linhas)->toBeArray();

    return array_values(array_filter($linhas, fn ($l) => str_ends_with((string) $l['nome'], 'Lista Npl')));
}

it('UC-NPL-01 · sem login 302; sem o pacote da Linha de cuidado ou sem a permissão, 404', function () {
    $this->get('/pacientes')->assertRedirect();

    nplComo($this, $this->semPerm);
    $this->get('/pacientes')->assertNotFound();

    $this->pacotes[A::PACOTE] = [$this->b99];
    nplComo($this, $this->gestor);
    $this->get('/pacientes')->assertNotFound();
});

it('UC-NPL-02 · com a carteira vê os pacientes da empresa, nunca os da outra, e cada linha abre o Dossiê', function () {
    nplComo($this, $this->gestor);
    $linhas = nplLinhas($this);

    expect(array_column($linhas, 'nome'))->toBe(['Bia Lista Npl', 'Ana Lista Npl'])
        ->and(array_column($linhas, 'href'))->toBe(["/linha-cuidado/pacientes/{$this->bia->id}", "/linha-cuidado/pacientes/{$this->ana->id}"])
        ->and(array_column($linhas, 'situacao'))->toBe(['ativo', 'ativo']);

    nplComo($this, $this->u99);
    expect(array_column(nplLinhas($this), 'nome'))->toBe(['Davi Lista Npl']);
});

it('UC-NPL-03 · sem a carteira, só os pacientes dos planos em que está na equipe', function () {
    nplComo($this, $this->prof);

    expect(array_column(nplLinhas($this, 'situacao=todos'), 'id'))->toBe([(int) $this->ana->id]);
});

it('UC-NPL-04 · filtra por situação e busca pelo nome', function () {
    nplComo($this, $this->gestor);

    expect(array_column(nplLinhas($this, 'situacao=bloqueados'), 'nome'))->toBe(['Caio Lista Npl'])
        ->and(array_column(nplLinhas($this, 'situacao=todos'), 'nome'))->toBe(['Caio Lista Npl', 'Bia Lista Npl', 'Ana Lista Npl'])
        ->and(array_column(nplLinhas($this, 'q=Bia+Lista'), 'nome'))->toBe(['Bia Lista Npl'])
        ->and(array_column(nplLinhas($this, 'q=Davi'), 'nome'))->toBe([]);
});

it('UC-NPL-00 · o item Pacientes da SAÚDE abre a lista única quando a Linha de cuidado está ligada', function () {
    $hrefDoMenu = function (): string {
        \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
        (new FisioMenu())->modifyAdminMenu();
        $item = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Pacientes');

        return (string) parse_url((string) ($item['href'] ?? ''), PHP_URL_PATH);
    };
    $comFisio = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_CARTEIRA, F::PERM_ACESSO], $this->seededTenant());

    nplComo($this, $comFisio);
    expect($hrefDoMenu())->toBe('/pacientes');

    $this->pacotes[A::PACOTE] = [];
    expect($hrefDoMenu())->toBe('/fisio/pacientes');
});
