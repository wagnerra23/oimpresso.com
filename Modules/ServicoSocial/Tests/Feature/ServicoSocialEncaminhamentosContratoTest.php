<?php

declare(strict_types=1);
// @covers-us US-SS-004
// Cobre UC-SSC-06 e UC-SSC-07 (resources/js/Pages/ServicoSocial/Caso.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Direitos\Services\ChecklistDireitos;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\ServicoSocial\Entities\Auditoria;
use Modules\ServicoSocial\Entities\Encaminhamento;
use Modules\ServicoSocial\Services\ServicoSocialAcesso as SS;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Checklist de direitos com encaminhamentos à rede (US-SS-004). As regras são do Modules/Direitos
 * (ChecklistDireitos); o ServicoSocial só encaminha, com status e retorno. Isolamento 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('ss_encaminhamentos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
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
    // O gestor registra o perfil CRESS do assistente social pela tela.
    ssEncComo($this, $this->gestor);
    $this->from('/servico-social')->post('/servico-social/perfis', ['user_id' => $this->social->id, 'cress_numero' => '1234', 'cress_regiao' => '12ª Região', 'uf' => 'sc'])
        ->assertSessionHasNoErrors();
});

function ssEncComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function ssEncUrl($t): string
{
    return "/servico-social/casos/{$t->plano->id}/encaminhamentos";
}

it('UC-SSC-06 · encaminha só o que a regra do Direitos aplica às respostas, com a versão da regra e o destino na rede', function () {
    ssEncComo($this, $this->social);
    $props = $this->get("/servico-social/casos/{$this->plano->id}")->assertOk()->viewData('page')['props'];
    expect($props['checklist']['versao'])->toBe(ChecklistDireitos::VERSAO)
        ->and(collect($props['checklist']['direitos'])->pluck('chave')->all())->toBe(array_column(ChecklistDireitos::direitos(), 'chave'))
        ->and($props['encaminhamentos'])->toBe([]);

    // Laudo sim + avaliação não → só "pedir a avaliação" se aplica; BPC não.
    $resp = ['laudo' => true, 'avaliacao' => false];
    $this->from("/servico-social/casos/{$this->plano->id}")->post(ssEncUrl($this), ['direito' => 'bpc', 'respostas' => $resp])->assertSessionHasErrors('direito');
    $this->from("/servico-social/casos/{$this->plano->id}")->post(ssEncUrl($this), ['direito' => 'pedir_avaliacao', 'respostas' => $resp + ['inventada' => true]])
        ->assertSessionHasNoErrors();

    $e = Encaminhamento::query()->where('plano_id', $this->plano->id)->sole();
    expect($e->direito)->toBe('pedir_avaliacao')->and($e->destino)->toBe('UBS')->and($e->situacao)->toBe('enviado')
        ->and($e->regra_versao)->toBe(ChecklistDireitos::VERSAO)
        ->and($e->respostas)->toBe(['laudo' => true, 'avaliacao' => false]);
    expect(Auditoria::query()->where('plano_id', $this->plano->id)->where('acao', 'encaminhamento_criado')->count())->toBe(1);

    // Destino informado substitui o padrão.
    $this->from("/servico-social/casos/{$this->plano->id}")->post(ssEncUrl($this), ['direito' => 'pedir_avaliacao', 'respostas' => $resp, 'destino' => 'UBS Centro'])->assertSessionHasNoErrors();
    expect(Encaminhamento::query()->where('plano_id', $this->plano->id)->latest('id')->first()->destino)->toBe('UBS Centro');
});

it('UC-SSC-07 · a situação anda pela ordem, encerrar pede o retorno (cifrado); só o assistente social do caso escreve; 99 → 404', function () {
    ssEncComo($this, $this->social);
    $this->from("/servico-social/casos/{$this->plano->id}")->post(ssEncUrl($this), ['direito' => 'cipf', 'respostas' => ['sc' => true, 'avaliacao' => true]])->assertSessionHasNoErrors();
    $e = Encaminhamento::query()->where('plano_id', $this->plano->id)->sole();
    expect($e->destino)->toBe('FCEE');
    $url = "/servico-social/encaminhamentos/{$e->id}/situacao";

    $this->from("/servico-social/casos/{$this->plano->id}")->post($url, ['situacao' => 'em_andamento'])->assertSessionHasNoErrors();
    $this->from("/servico-social/casos/{$this->plano->id}")->post($url, ['situacao' => 'atendido'])->assertSessionHasErrors('retorno');
    $this->from("/servico-social/casos/{$this->plano->id}")->post($url, ['situacao' => 'atendido', 'retorno' => 'Carteira emitida pela FCEE.', 'retorno_em' => now()->toDateString()])
        ->assertSessionHasNoErrors();
    $e->refresh();
    expect($e->situacao)->toBe('atendido')->and($e->retorno)->toBe('Carteira emitida pela FCEE.')
        ->and(DB::table('ss_encaminhamentos')->where('id', $e->id)->value('retorno'))->not->toContain('FCEE');
    // Encerrado não volta.
    $this->from("/servico-social/casos/{$this->plano->id}")->post($url, ['situacao' => 'em_andamento'])->assertSessionHasErrors('situacao');
    expect(Auditoria::query()->where('plano_id', $this->plano->id)->where('acao', 'encaminhamento_atualizado')->count())->toBe(2)
        ->and(fn () => $e->delete())->toThrow(LogicException::class);

    // Médico da equipe e gestor não encaminham.
    foreach ([$this->medico, $this->gestor] as $u) {
        ssEncComo($this, $u);
        $this->post(ssEncUrl($this), ['direito' => 'cipf', 'respostas' => ['sc' => true, 'avaliacao' => true]])->assertForbidden();
    }
    // Outra empresa: plano e encaminhamento são 404.
    ssEncComo($this, $this->u99);
    $this->post(ssEncUrl($this), ['direito' => 'cipf', 'respostas' => ['sc' => true, 'avaliacao' => true]])->assertNotFound();
    $this->post($url, ['situacao' => 'nao_atendido', 'retorno' => 'x'])->assertNotFound();
    expect(Encaminhamento::withoutGlobalScopes()->where('plano_id', $this->plano->id)->count())->toBe(1); // SUPERADMIN: confere que nada entrou.
});
