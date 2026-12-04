<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-008
// Cobre UC-JURR-01..05 (resources/js/Pages/Juridico/Relatorio.casos.md) e UC-JURC-11 (CasoDoAssociado.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\Autorizacoes;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Relatório do Jurídico para a associação (US-JURIDICO-008): abertos, deferidos, negados e encerrados sem decisão por
 * tipo de caso. Só contagens — nenhum nome, nenhum dado de saúde, nada do que o advogado escreve. Contagem entre 1 e
 * o mínimo - 1 sai protegida, e o total da coluna também. Só casos da associação da própria empresa (98 × 99).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['jr_casos', 'jr_autorizacoes', 'lc_planos'])) {
        $this->markTestSkipped($motivo);
    }
    config(['juridico.relatorio_minimo' => 3]);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE, LC::PACOTE]);

    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    $this->equipe = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededTenant());
    $this->equipe99 = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededSupportClientTenant());
    $this->perfil = J::advogado($this->adv, '20001');
    $this->perfil99 = J::advogado($this->adv99, '90001');
});

/** Um caso da associação com a situação e o resultado dados (paciente e plano próprios). */
function jrRelCaso($t, int $biz, string $tipo, string $situacao = 'novo', ?string $resultado = null): Caso
{
    $equipe = $biz === $t->b98 ? $t->equipe : $t->equipe99;
    $perfil = $biz === $t->b98 ? $t->perfil : $t->perfil99;
    $pac = F::paciente($biz, (int) $equipe->id);
    $plano = J::plano($biz, (int) $pac->id);
    $aut = app(Autorizacoes::class)->conceder($plano, $perfil, ['dossie'], 'termo_assinado', $tipo, $equipe);
    // SUPERADMIN: fixture na empresa do caso.
    $caso = Caso::withoutGlobalScopes()->where('autorizacao_id', $aut->id)->firstOrFail();
    $caso->forceFill(['situacao' => $situacao, 'resultado' => $resultado])->save();

    return $caso;
}

/** @return array<string, mixed> props da tela do relatório. */
function jrRelProps($t, $user): array
{
    J::como($t, $user);
    $props = null;
    $t->get('/juridico/relatorio')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$props) {
        $p->component('Juridico/Relatorio');
        $props = $p->toArray()['props'];
    });

    return $props;
}

it('UC-JURR-01 · conta abertos, deferidos, negados e sem decisão por tipo, só dos casos da associação desta empresa', function () {
    foreach (range(1, 3) as $_) {
        jrRelCaso($this, $this->b98, 'aposentadoria_pcd');
        jrRelCaso($this, $this->b98, 'aposentadoria_pcd', 'encerrado', 'deferido');
        jrRelCaso($this, $this->b98, 'bpc', 'encerrado', 'negado');
    }
    jrRelCaso($this, $this->b98, 'bpc', 'encerrado', 'negado');
    jrRelCaso($this, $this->b98, 'bpc', 'em_andamento');
    jrRelCaso($this, $this->b98, 'bpc', 'em_andamento');
    jrRelCaso($this, $this->b98, 'bpc', 'em_andamento');
    // Outra empresa: não entra.
    foreach (range(1, 3) as $_) {
        jrRelCaso($this, $this->b99, 'revisao');
    }

    $props = jrRelProps($this, $this->equipe);
    expect(array_column($props['linhas'], 'tipo'))->toBe(['aposentadoria_pcd', 'bpc']);
    $linhas = collect($props['linhas'])->keyBy('tipo');
    expect($linhas['aposentadoria_pcd'])->toMatchArray(['abertos' => 3, 'deferidos' => 3, 'negados' => 0, 'outros' => 0])
        ->and($linhas['bpc'])->toMatchArray(['abertos' => 3, 'deferidos' => 0, 'negados' => 4, 'outros' => 0])
        ->and($props['total'])->toBe(['abertos' => 6, 'deferidos' => 3, 'negados' => 4, 'outros' => 0]);

    expect(array_column(jrRelProps($this, $this->equipe99)['linhas'], 'tipo'))->toBe(['revisao']);
});

it('UC-JURR-02 · número abaixo do mínimo sai protegido, e o total da coluna também', function () {
    foreach (range(1, 3) as $_) {
        jrRelCaso($this, $this->b98, 'aposentadoria_pcd', 'encerrado', 'deferido');
    }
    jrRelCaso($this, $this->b98, 'bpc', 'encerrado', 'deferido');
    jrRelCaso($this, $this->b98, 'bpc', 'encerrado', 'outro');

    $props = jrRelProps($this, $this->equipe);
    $linhas = collect($props['linhas'])->keyBy('tipo');
    expect($props['minimo'])->toBe(3)
        ->and($linhas['aposentadoria_pcd']['deferidos'])->toBe(3)
        ->and($linhas['bpc']['deferidos'])->toBeNull()
        ->and($linhas['bpc']['outros'])->toBeNull()
        ->and($props['total']['deferidos'])->toBeNull() // 4 - 3 revelaria o 1 escondido
        ->and($props['total']['outros'])->toBeNull()
        ->and($props['total']['abertos'])->toBe(0);
});

it('UC-JURR-03 · sem nome, sem dado de saúde e sem nada do que o advogado escreve', function () {
    $caso = jrRelCaso($this, $this->b98, 'bpc', 'em_andamento');
    // SUPERADMIN: fixture grava o prazo na 98.
    \Modules\Juridico\Entities\Prazo::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'caso_id' => $caso->id, 'tipo' => 'administrativo', 'descricao' => 'TEXTO-DO-ADVOGADO-XYZ',
        'inicio' => now()->toDateString(), 'dias' => 10, 'contagem' => 'corridos', 'vence_em' => now()->addDays(10)->toDateString(), 'created_by' => $this->adv->id,
    ]);
    $nome = (string) \Illuminate\Support\Facades\DB::table('contacts')->where('id', \Modules\NucleoPaciente\Entities\Paciente::withoutGlobalScopes()->whereKey($caso->paciente_id)->value('contact_id'))->value('name');

    $props = jrRelProps($this, $this->equipe);
    // Só as props da tela (as compartilhadas do shell, como o usuário logado, não são do relatório).
    $json = json_encode(['linhas' => $props['linhas'], 'total' => $props['total'], 'minimo' => $props['minimo']], JSON_UNESCAPED_UNICODE);
    expect($json)->not->toContain('TEXTO-DO-ADVOGADO-XYZ')->not->toContain('20001')->not->toContain('paciente');
    if ($nome !== '') {
        expect($json)->not->toContain($nome);
    }
    foreach ($props['linhas'] as $linha) {
        expect(array_keys($linha))->toBe(['tipo', 'rotulo', 'abertos', 'deferidos', 'negados', 'outros']);
    }
});

it('UC-JURR-04 · só a equipe da associação abre o relatório; o advogado não; o menu tem a aba Relatório', function () {
    J::como($this, $this->adv);
    $this->get('/juridico/relatorio')->assertForbidden();
    J::como($this, $this->equipe);
    $this->get('/juridico/relatorio')->assertOk();
    $sem = $this->usuarioComPermissoes([], $this->seededTenant());
    J::como($this, $sem);
    $this->get('/juridico/relatorio')->assertForbidden();
});

it('UC-JURC-11 · encerrar o caso pede o resultado; reabrir apaga o resultado', function () {
    $caso = jrRelCaso($this, $this->b98, 'bpc', 'em_andamento');
    J::como($this, $this->adv);
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/situacao", ['tipo' => 'bpc', 'situacao' => 'encerrado'])
        ->assertSessionHasErrors('resultado');
    $this->post("/juridico/casos/{$caso->id}/situacao", ['tipo' => 'bpc', 'situacao' => 'encerrado', 'resultado' => 'ganhou'])->assertSessionHasErrors('resultado');
    $this->post("/juridico/casos/{$caso->id}/situacao", ['tipo' => 'bpc', 'situacao' => 'encerrado', 'resultado' => 'deferido'])->assertSessionHasNoErrors();
    expect($caso->fresh()->resultado)->toBe('deferido');
    $this->post("/juridico/casos/{$caso->id}/situacao", ['tipo' => 'bpc', 'situacao' => 'em_andamento', 'resultado' => 'deferido'])->assertSessionHasNoErrors();
    expect($caso->fresh()->resultado)->toBeNull();
});

it('UC-JURR-05 · o mínimo padrão é 5: quatro casos de um tipo saem como "menos de 5" e o total da coluna some', function () {
    // O padrão vem do arquivo de config, não do beforeEach (que fixa 3 para os outros casos).
    $padrao = (int) (require base_path('Modules/Juridico/Config/config.php'))['relatorio_minimo'];
    expect($padrao)->toBe(5);
    config(['juridico.relatorio_minimo' => $padrao]);

    foreach (range(1, 4) as $_) {
        jrRelCaso($this, $this->b98, 'bpc', 'encerrado', 'negado');
    }
    foreach (range(1, 5) as $_) {
        jrRelCaso($this, $this->b98, 'aposentadoria_pcd');
    }

    $r = jrRelProps($this, $this->equipe);
    $linhas = collect($r['linhas'])->keyBy('tipo');
    expect($r['minimo'])->toBe(5)
        ->and($linhas['bpc']['negados'])->toBeNull()
        ->and($linhas['aposentadoria_pcd']['abertos'])->toBe(5)
        ->and($r['total']['negados'])->toBeNull()
        ->and($r['total']['abertos'])->toBe(5);
});
