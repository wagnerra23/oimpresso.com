<?php

declare(strict_types=1);
// @covers-us US-DIREITOS-009
// Cobre UC-DRD-09 e UC-DRD-10 (resources/js/Pages/Direitos/Dossie.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Direitos\Services\DireitosAcesso as DR;
use Modules\Direitos\Services\ExportacaoDoDossie;
use Modules\Direitos\Services\Portal\AutorizacaoDoDossie;
use Modules\Direitos\Tests\Support\DireitosFixtures as D;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\ConsentimentoDoApp;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AutorizacoesDasOrigens;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Exportar o dossiê de direitos com o consentimento do paciente (US-DIREITOS-009). A autorização é a do
 * NucleoPaciente (ConsentimentoDoApp, sem tabela própria), dada pela tela de autorizações do app; cada saída
 * vai para a auditoria do núcleo. ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('dr_pedidos') || ! Schema::hasTable('lc_planos')
        || ! Schema::hasTable('fisio_consents') || ! Schema::hasTable('np_auditoria')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Direitos, do LinhaCuidado, do Fisio e do NucleoPaciente (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    D::pacotes($this, [DR::PACOTE, LC::PACOTE]);
    $this->as = $this->usuarioComPermissoes([DR::PERMISSAO], $this->seededTenant());
    $this->as99 = $this->usuarioComPermissoes([DR::PERMISSAO], $this->seededSupportClientTenant());
    $this->pac = F::paciente($this->b98, (int) $this->as->id);
    $this->pac99 = F::paciente($this->b99, (int) $this->as99->id);
    $this->plano = D::plano($this->b98, (int) $this->pac->id);
    $this->plano99 = D::plano($this->b99, (int) $this->pac99->id);
    D::membro($this->plano, $this->as, 'assistente_social');
    D::membro($this->plano99, $this->as99, 'assistente_social');
});

/** O paciente como o app o vê (o id é o mesmo da ficha, ADR 0466 item 3). */
function drXPaciente(int $biz, int $id): Paciente
{
    return (new Paciente())->forceFill(['id' => $id, 'business_id' => $biz]);
}

function drXDownloads(int $biz, int $planoId): int
{
    // SUPERADMIN: conta a auditoria na empresa do plano.
    return Auditoria::withoutGlobalScopes()->where('business_id', $biz)->where('evento', 'download')
        ->where('referencia_tipo', 'direitos_dossie')->where('referencia_id', $planoId)->count();
}

it('UC-DRD-09 · sem a autorização do paciente nada sai; autorizado no app sai o PDF e a saída fica registrada; retirar vale na hora', function () {
    D::como($this, $this->as);
    $url = "/meus-direitos/planos/{$this->plano->id}/exportar";

    // Sem autorização: volta com o motivo, nada é registrado, e a tela mostra o botão desligado.
    $this->from("/meus-direitos/planos/{$this->plano->id}")->get($url)->assertRedirect()->assertSessionHasErrors('exportar');
    expect(drXDownloads($this->b98, $this->plano->id))->toBe(0);
    $this->get("/meus-direitos/planos/{$this->plano->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('exportacao.autorizado', false));

    // A pessoa liga no app, pela tela de autorizações do núcleo.
    $app = drXPaciente($this->b98, (int) $this->pac->id);
    expect(app(AutorizacoesDasOrigens::class)->mudar($app, 'direitos', ExportacaoDoDossie::FINALIDADE, true))->toBeTrue();
    // SUPERADMIN: confere o aceite na empresa do paciente.
    $aceite = ConsentimentoDoApp::withoutGlobalScopes()->where('business_id', $this->b98)->where('patient_id', $this->pac->id)
        ->where('purpose', ExportacaoDoDossie::FINALIDADE)->whereNull('revoked_at')->firstOrFail();
    expect($aceite->version)->toBe((string) config('direitos.exportacao.versao'))->and($aceite->channel)->toBe('app');

    $this->get("/meus-direitos/planos/{$this->plano->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('exportacao.autorizado', true));
    $res = $this->get($url)->assertOk();
    expect((string) $res->headers->get('content-type'))->toContain('application/pdf')
        ->and(drXDownloads($this->b98, $this->plano->id))->toBe(1);
    // SUPERADMIN: a linha da auditoria é da empresa e do paciente do plano.
    $log = Auditoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('referencia_id', $this->plano->id)->where('evento', 'download')->firstOrFail();
    expect($log->ator)->toBe('usuario')->and((int) $log->user_id)->toBe((int) $this->as->id)->and((int) $log->paciente_id)->toBe((int) $this->pac->id);

    // Retirou no app: para de sair na hora.
    app(AutorizacoesDasOrigens::class)->mudar($app, 'direitos', ExportacaoDoDossie::FINALIDADE, false);
    $this->from("/meus-direitos/planos/{$this->plano->id}")->get($url)->assertRedirect()->assertSessionHasErrors('exportar');
    expect(drXDownloads($this->b98, $this->plano->id))->toBe(1);
});

it('UC-DRD-10 · a autorização aparece no app só para quem tem plano na empresa com o pacote; aceite de uma empresa não vale na outra', function () {
    $app = drXPaciente($this->b98, (int) $this->pac->id);
    $lista = app(AutorizacaoDoDossie::class)->autorizacoes($app);
    expect($lista)->toHaveCount(1)
        ->and($lista[0]['finalidade'])->toBe(ExportacaoDoDossie::FINALIDADE)
        ->and($lista[0]['ativo'])->toBeFalse()->and($lista[0]['mudavel'])->toBeTrue()
        ->and(collect(app(AutorizacoesDasOrigens::class)->lista($app))->where('origem', 'direitos')->count())->toBe(1);

    // Finalidade desconhecida não grava nada.
    expect(app(AutorizacaoDoDossie::class)->mudar($app, 'outra_coisa', true))->toBeFalse();

    // Paciente sem plano nesta empresa: não aparece e não grava.
    $semPlano = F::paciente($this->b98, (int) $this->as->id);
    expect(app(AutorizacaoDoDossie::class)->autorizacoes(drXPaciente($this->b98, (int) $semPlano->id)))->toBe([])
        ->and(app(AutorizacaoDoDossie::class)->mudar(drXPaciente($this->b98, (int) $semPlano->id), ExportacaoDoDossie::FINALIDADE, true))->toBeFalse();

    // Aceite dado na 98 não libera o plano da 99, e o plano da 99 é 404 para a 98.
    app(AutorizacaoDoDossie::class)->mudar($app, ExportacaoDoDossie::FINALIDADE, true);
    expect(app(ExportacaoDoDossie::class)->autorizado($this->b99, (int) $this->pac99->id))->toBeFalse();
    D::como($this, $this->as);
    $this->get("/meus-direitos/planos/{$this->plano99->id}/exportar")->assertNotFound();
    D::como($this, $this->as99);
    $this->from("/meus-direitos/planos/{$this->plano99->id}")->get("/meus-direitos/planos/{$this->plano99->id}/exportar")->assertSessionHasErrors('exportar');
    expect(drXDownloads($this->b99, $this->plano99->id))->toBe(0);

    // Sem o pacote do Direitos, a autorização some do app.
    D::pacotes($this, [LC::PACOTE]);
    expect(app(AutorizacaoDoDossie::class)->autorizacoes($app))->toBe([]);
});
