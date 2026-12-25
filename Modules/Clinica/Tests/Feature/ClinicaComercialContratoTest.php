<?php

declare(strict_types=1);
// @covers-us US-CLIN-005
// @covers-us US-CLIN-006

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Clinica\Services\IndicacoesDaPlataforma;
use Modules\Clinica\Tests\Support\ClinicaFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * PR C4 · lista fechada C4-07 e C4-13 (ADR 0474 D8/D9). Contratos:
 * Modules/Clinica/Resources/js/Pages/Clinica/EmBreve.casos.md (UC-CLIPLN-01..02) e
 * Plataforma/Indicacoes.casos.md (UC-CLIIND-01..02). Sem preço inventado e sem cobrança.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + triggers. A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('clinica_interesses')) {
        $this->markTestSkipped('Exige MySQL com as migrations do C4 (ADR 0358).');
    }
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->b98 = (int) $this->seededTenant()->id;
    F::ambiente();
    F::conselhoFalso();
    $this->portal = F::associadoNoPortal($this->b98, (int) DB::table('business')->where('id', $this->b98)->value('owner_id'));
});

function c4mInertia($t, string $url)
{
    return $t->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
}

it('C4-07 · UC-CLIPLN-01 · UC-CLIPLN-02 · recurso pago bloqueado no Grátis mostra o que ganha ao assinar, sem travar o prontuário', function () {
    $c = F::clinicaIndicada($this, $this->portal['token']);
    F::como($this, $c['user'], $c['biz']);

    foreach (['agenda', 'lembretes', 'financeiro', 'nfse'] as $recurso) {
        $r = c4mInertia($this, "/clinica/{$recurso}")->assertOk();
        expect($r->json('component'))->toBe('Clinica/EmBreve')
            ->and($r->json('props.recurso.ganho'))->not->toBe('')
            ->and($r->json('props.planos.pagos.0.em_breve'))->toBeTrue()
            ->and($r->json('props.pode_pedir'))->toBeTrue()
            ->and($r->getContent())->not->toMatch('/R\$\s*\d/');
    }
    // O prontuário segue livre no Grátis, na mesma sessão.
    $this->postJson("/clinica/pacientes/{$c['contato']}/atendimentos", ['evolucao' => 'Atendimento no Grátis fixture'])->assertCreated();
    c4mInertia($this, "/clinica/pacientes/{$c['contato']}")->assertOk();

    // "Quero saber quando sair": entra na lista de interesse, sem cobrança nenhuma.
    $this->postJson('/clinica/interesse', ['plano' => 'gestao', 'recurso' => 'agenda'])->assertOk()->assertJsonPath('interessado', true);
    $this->postJson('/clinica/interesse', ['plano' => 'gestao'])->assertOk();
    expect(DB::table('clinica_interesses')->where('business_id', $c['biz'])->count())->toBe(1)
        ->and(c4mInertia($this, '/clinica/agenda')->json('props.interessado'))->toBeTrue();
    foreach (['rb_subscriptions', 'rb_invoices'] as $tab) {
        if (Schema::hasTable($tab)) {
            expect(DB::table($tab)->where('business_id', $c['biz'])->count())->toBe(0);
        }
    }

    // Quem não decide o plano vê a tela, mas não pede; quem não tem o recurso não abre.
    $prof = F::membro($c['biz'], 'profissional');
    F::como($this, $prof, $c['biz']);
    expect(c4mInertia($this, '/clinica/agenda')->json('props.pode_pedir'))->toBeFalse();
    $this->postJson('/clinica/interesse', ['plano' => 'gestao'])->assertForbidden();
    F::como($this, F::membro($c['biz'], 'leitura'), $c['biz']);
    $this->get('/clinica/agenda')->assertForbidden();
    // Fora da clínica, a página diz o motivo em vez de só "403".
    F::como($this, $this->usuarioComPermissoes([], $this->seededSupportClientTenant()), (int) $this->seededSupportClientTenant()->id);
    expect($this->get('/clinica/agenda')->assertForbidden()->exception?->getMessage())->toContain('não tem o módulo Clínica');
    // Nenhum valor em reais na configuração dos planos.
    expect(json_encode(config('clinica.planos'), JSON_UNESCAPED_UNICODE))->not->toMatch('/R\$|\bpreco\b|\bprice\b/');
});

it('C4-13 · UC-CLIIND-01 · UC-CLIIND-02 · painel da plataforma mostra convites, aceites e clínicas ativas, sem nome de paciente nem dado clínico', function () {
    $antes = app(IndicacoesDaPlataforma::class)->resumo();
    $c = F::clinicaIndicada($this, $this->portal['token']);
    F::como($this, $c['user'], $c['biz']);
    $this->postJson("/clinica/pacientes/{$c['contato']}/atendimentos", ['evolucao' => 'EVOLUCAO SIGILOSA FIXTURE'])->assertCreated();
    F::sair($this);
    $this->postJson("/associacoes/m/{$this->portal['token']}/profissionais/convites", ['nome' => 'Dr. Aberto Fixture', 'canal' => 'email', 'contato' => 'aberto@exemplo.test'])->assertCreated();

    $admin = $this->usuarioComPermissoes([], $this->seededTenant());
    config(['constants.administrator_usernames' => $admin->username]);
    F::como($this, $admin, $this->b98);
    $r = c4mInertia($this, '/clinica-plataforma/indicacoes')->assertOk();
    expect($r->json('component'))->toBe('Clinica/Plataforma/Indicacoes');
    $depois = $r->json('props.resumo');
    expect($depois['convites']['enviados'] - $antes['convites']['enviados'])->toBe(2)
        ->and($depois['convites']['aceitos'] - $antes['convites']['aceitos'])->toBe(1)
        ->and($depois['convites']['abertos'] - $antes['convites']['abertos'])->toBe(1)
        ->and($depois['clinicas']['total'] - $antes['clinicas']['total'])->toBe(1)
        ->and($depois['clinicas']['ativas_30d'] - $antes['clinicas']['ativas_30d'])->toBe(1)
        ->and($depois['semanas'])->toHaveCount(8);
    $conteudo = $r->getContent();
    foreach (['Maria Fixture', 'Dra. Fixture', 'Dr. Aberto', 'Clínica Fixture', 'EVOLUCAO SIGILOSA', 'exemplo.test'] as $proibido) {
        expect($conteudo)->not->toContain($proibido);
    }
    // O serviço não toca coluna de nome, contato ou texto clínico (lido no código, como o AgregadoDaRede).
    $fonte = (string) file_get_contents(base_path('Modules/Clinica/Services/IndicacoesDaPlataforma.php'));
    foreach (["'name'", "'nome'", "'nome_paciente'", "'nome_profissional'", "'contato_mascara'", "'evolucao'", "'nota_privada'", "'contacts'", "'users'"] as $coluna) {
        expect($fonte)->not->toContain($coluna);
    }

    // Só o administrador do sistema abre.
    F::como($this, $c['user'], $c['biz']);
    $this->get('/clinica-plataforma/indicacoes')->assertForbidden();
});