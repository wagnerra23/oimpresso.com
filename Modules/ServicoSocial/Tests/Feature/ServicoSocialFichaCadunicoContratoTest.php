<?php

declare(strict_types=1);
// @covers-us US-SS-005
// Cobre UC-SSC-08 (resources/js/Pages/ServicoSocial/Caso.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\ServicoSocial\Entities\Auditoria;
use Modules\ServicoSocial\Entities\FichaSocioeconomica;
use Modules\ServicoSocial\Services\ServicoSocialAcesso as SS;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Ficha socioeconômica compatível com o CadÚnico (US-SS-005), digitada da folha resumo, sem integração
 * automática. Só inclusão, campos sensíveis cifrados, só o assistente social do caso. 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('ss_fichas_socioeconomicas') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do ServicoSocial, LinhaCuidado e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === SS::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->gestor = $this->usuarioComPermissoes([SS::PERMISSAO, SS::PERMISSAO_GERIR, LC::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->social = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->medico = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([SS::PERMISSAO, SS::PERMISSAO_GERIR, LC::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $pac = F::paciente($this->b98, (int) $this->gestor->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
    foreach ([[$this->social, 'assistente_social', 'CRESS'], [$this->medico, 'medico', 'CRM']] as [$u, $papel, $conselho]) {
        // SUPERADMIN: fixture monta a equipe na empresa 98.
        Membro::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $u->id,
            'conselho' => $conselho, 'registro' => (string) random_int(1000, 99999), 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
        ]);
    }
    ssFichaComo($this, $this->gestor);
    $this->from('/servico-social')->post('/servico-social/perfis', ['user_id' => $this->social->id, 'cress_numero' => '1234', 'cress_regiao' => '12ª Região', 'uf' => 'sc'])
        ->assertSessionHasNoErrors();
});

function ssFichaComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function ssFichaDados(array $extra = []): array
{
    return array_merge([
        'codigo_familiar' => '00000000001', 'cadunico_atualizado_em' => now()->subMonths(3)->toDateString(), 'pessoas' => 3,
        'renda_per_capita' => 120.5, 'faixa' => 'pobreza', 'beneficios' => ['bolsa_familia'], 'moradia' => 'alugada',
        'observacao' => 'Família mora em área rural.',
    ], $extra);
}

it('UC-SSC-08 · o assistente social registra a ficha da folha resumo; só inclusão, cifrada, com aviso de CadÚnico vencido; outros papéis e outra empresa não', function () {
    ssFichaComo($this, $this->social);
    $caso = "/servico-social/casos/{$this->plano->id}";
    $url = "{$caso}/ficha";

    $props = $this->get($caso)->assertOk()->viewData('page')['props'];
    expect($props['ficha'])->toBeNull()->and(array_keys($props['cadunico']['faixas']))->toContain('pobreza');

    // Listas fechadas e datas.
    $this->from($caso)->post($url, ssFichaDados(['faixa' => 'inventada']))->assertSessionHasErrors('faixa');
    $this->from($caso)->post($url, ssFichaDados(['beneficios' => ['auxilio_x']]))->assertSessionHasErrors('beneficios.0');
    $this->from($caso)->post($url, ssFichaDados(['cadunico_atualizado_em' => now()->addDay()->toDateString()]))->assertSessionHasErrors('cadunico_atualizado_em');
    $this->from($caso)->post($url, ssFichaDados(['pessoas' => 0]))->assertSessionHasErrors('pessoas');
    expect(FichaSocioeconomica::query()->where('plano_id', $this->plano->id)->count())->toBe(0);

    $this->from($caso)->post($url, ssFichaDados())->assertSessionHasNoErrors();
    $f = FichaSocioeconomica::query()->where('plano_id', $this->plano->id)->sole();
    expect($f->pessoas)->toBe(3)->and((float) $f->renda_per_capita)->toBe(120.5)->and($f->beneficios)->toBe(['bolsa_familia'])
        ->and($f->codigo_familiar)->toBe('00000000001');
    $bruto = DB::table('ss_fichas_socioeconomicas')->where('id', $f->id)->first();
    expect((string) $bruto->codigo_familiar)->not->toContain('00000000001')->and((string) $bruto->observacao)->not->toContain('rural');
    expect(Auditoria::query()->where('plano_id', $this->plano->id)->where('acao', 'ficha_registrada')->count())->toBe(1);

    // Registrar de novo cria outra linha; a vigente é a mais recente e avisa que o CadÚnico venceu.
    $this->from($caso)->post($url, ssFichaDados(['cadunico_atualizado_em' => now()->subMonths(30)->toDateString(), 'pessoas' => 4]))->assertSessionHasNoErrors();
    $props = $this->get($caso)->viewData('page')['props'];
    expect($props['ficha']['pessoas'])->toBe(4)->and($props['ficha']['desatualizada'])->toBeTrue()->and($props['ficha']['registros'])->toBe(2);
    // Só inclusão: nem o model nem o banco deixam mudar ou apagar.
    expect(fn () => $f->fill(['pessoas' => 9])->save())->toThrow(LogicException::class)
        ->and(fn () => DB::table('ss_fichas_socioeconomicas')->where('id', $f->id)->update(['pessoas' => 9]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('ss_fichas_socioeconomicas')->where('id', $f->id)->delete())->toThrow(QueryException::class);

    // Médico da equipe e gestor não registram; outra empresa recebe 404.
    foreach ([$this->medico, $this->gestor] as $u) {
        ssFichaComo($this, $u);
        $this->post($url, ssFichaDados())->assertForbidden();
    }
    ssFichaComo($this, $this->u99);
    $this->post($url, ssFichaDados())->assertNotFound();
    // SUPERADMIN: confere que nada entrou além das duas fichas do assistente social.
    expect(FichaSocioeconomica::withoutGlobalScopes()->where('plano_id', $this->plano->id)->count())->toBe(2);
});
