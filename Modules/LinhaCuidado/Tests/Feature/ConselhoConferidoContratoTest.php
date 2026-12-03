<?php

declare(strict_types=1);
// @covers-us US-LC-017
// Cobre C3-03 e C3-04 (aba Comercialização do plano VivaFibro · ADR 0472) e UC-LCPR-04/05
// (resources/js/Pages/LinhaCuidado/Profissionais.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\RegistroConselho;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho as C;
use Modules\LinhaCuidado\Tests\Support\ProfissionaisFixtures as P;
use Modules\Nutricao\Entities\Registro;
use Modules\Nutricao\Services\NutricaoAcesso as N;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Registro do conselho conferido (US-LC-017 · ADR 0472). Um serviço só decide, para as 7
 * profissões, quem escreve no prontuário: registro do conselho DAQUELA profissão, ativo e conferido
 * na consulta pública. Sem isso o profissional lê o que a permissão deixa e não escreve.
 * O driver da consulta é o falso de teste: nenhum teste acessa site de conselho.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (! P::tabelasProntas()) {
        $this->markTestSkipped('Exige MySQL com as migrations do LinhaCuidado, do Nutricao e do Fisio (ADR 0358).');
    }
    config(['linhacuidado.conselho.exigir_conferencia' => true, 'linhacuidado.conselho.driver' => 'manual']);
    $this->b98 = (int) $this->seededTenant()->id;
    P::pacotes([N::PACOTE, LC::PACOTE], [$this->b98]);

    $this->nutri = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $this->gestor = $this->usuarioComPermissoes([LC::PERMISSAO, LC::PERMISSAO_PROFISSIONAIS], $this->seededTenant());
    $this->plano = P::plano($this->b98, (int) F::paciente($this->b98, (int) $this->gestor->id)->id);
    P::membro($this->plano, $this->nutri, 'nutricionista', 'CRN', '12345', 'SC');
});

function c3Escreve($t, $plano): \Illuminate\Testing\TestResponse
{
    return $t->from("/nutricao/planos/{$plano->id}")->post("/nutricao/planos/{$plano->id}/registros", ['tipo' => 'evolucao', 'texto' => 'Evolução fictícia do atendimento']);
}

function c3PodeEscreverNaTela($t, $plano): bool
{
    $pode = null;
    $t->get("/nutricao/planos/{$plano->id}")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$pode) {
        $pode = $p->toArray()['props']['perfil']['pode_escrever'];
    });

    return (bool) $pode;
}

it('C3-03 · UC-LCPR-04 · UC-NUTP-07 · registro não conferido ou suspenso: lê o que a permissão deixa, não escreve', function () {
    // 1. Sem registro cadastrado: abre o prontuário, não escreve.
    P::como($this, $this->nutri);
    expect(c3PodeEscreverNaTela($this, $this->plano))->toBeFalse();
    c3Escreve($this, $this->plano)->assertForbidden();

    // 2. Registro cadastrado pela associação, ainda sem conferência (driver manual): continua sem escrever.
    P::como($this, $this->gestor);
    $this->post('/linha-cuidado/profissionais/registros', ['user_id' => $this->nutri->id, 'conselho' => 'CRN', 'numero' => '12345', 'uf' => 'sc'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $registro = RegistroConselho::query()->where('user_id', $this->nutri->id)->firstOrFail();
    expect($registro->situacao)->toBe('pendente')->and($registro->uf)->toBe('SC');
    P::como($this, $this->nutri);
    c3Escreve($this, $this->plano)->assertForbidden();

    // 3. Conferido na consulta pública e SUSPENSO: lê, não escreve.
    P::como($this, $this->gestor);
    $this->post("/linha-cuidado/profissionais/registros/{$registro->id}/conferencia", ['situacao' => 'suspenso', 'fonte' => 'https://consulta.exemplo.invalid/crn'])
        ->assertRedirect()->assertSessionHasNoErrors();
    P::como($this, $this->nutri);
    expect(c3PodeEscreverNaTela($this, $this->plano))->toBeFalse();
    c3Escreve($this, $this->plano)->assertForbidden();

    // 4. Conferido ATIVO: escreve. A conferência guarda data, fonte e quem conferiu.
    P::como($this, $this->gestor);
    $this->post("/linha-cuidado/profissionais/registros/{$registro->id}/conferencia", ['situacao' => 'ativo', 'fonte' => 'https://consulta.exemplo.invalid/crn'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $registro->refresh();
    expect($registro->conferido_em)->not->toBeNull()
        ->and($registro->fonte)->toBe('https://consulta.exemplo.invalid/crn')
        ->and((int) $registro->conferido_por)->toBe((int) $this->gestor->id);
    P::como($this, $this->nutri);
    expect(c3PodeEscreverNaTela($this, $this->plano))->toBeTrue();
    c3Escreve($this, $this->plano)->assertRedirect()->assertSessionHasNoErrors();
    expect(Registro::query()->where('plano_id', $this->plano->id)->count())->toBe(1);

    // 5. Conferência vencida: volta a só ler.
    DB::table('lc_registros_conselho')->where('id', $registro->id)->update(['conferido_em' => now()->subDays(400)]);
    c3Escreve($this, $this->plano)->assertForbidden();
    expect(Registro::query()->where('plano_id', $this->plano->id)->count())->toBe(1);
});

it('C3-03 · UC-LCPR-04 · consulta automática pelo driver (falso no teste); ninguém confere o próprio registro; fonte obrigatória', function () {
    config(['linhacuidado.conselho.driver' => 'teste', 'linhacuidado.conselho.teste_situacoes' => ['0000-SUSP' => 'suspenso']]);
    $c = app(C::class);
    $suspenso = $c->cadastrar($this->b98, (int) $this->nutri->id, 'CRN', '0000-SUSP', 'SC', $this->gestor);
    expect($suspenso->situacao)->toBe('suspenso')->and($suspenso->conferido_via)->toBe('teste')->and($suspenso->conferido_em)->not->toBeNull();

    // Número novo: a conferência anterior não vale; o driver confere de novo.
    $ativo = $c->cadastrar($this->b98, (int) $this->nutri->id, 'CRN', '777', 'SC', $this->gestor);
    expect($ativo->id)->toBe($suspenso->id)->and($ativo->situacao)->toBe('ativo');

    expect(fn () => $c->atestar($ativo, 'ativo', 'https://consulta.exemplo.invalid', $this->nutri))->toThrow(ValidationException::class);
    expect(fn () => $c->atestar($ativo, 'ativo', 'olhei no site', $this->gestor))->toThrow(ValidationException::class);
    expect(fn () => $c->cadastrar($this->b98, (int) $this->nutri->id, 'XYZ', '1', 'SC', $this->gestor))->toThrow(ValidationException::class);
});

it('C3-03 · UC-LCPR-04 · empresa sem a linha de cuidado não muda (clínica de fisioterapia segue com o CREFITO do perfil)', function () {
    P::pacotes([N::PACOTE], [$this->b98]);
    expect(app(C::class)->exigida($this->b98))->toBeFalse()
        ->and(app(C::class)->podeEscreverNaProfissao($this->nutri, 'fisio', $this->b98))->toBeTrue();
});

it('C3-04 · UC-LCPR-05 · só quem tem o conselho certo escreve no prontuário da sua profissão (matriz das 7 profissões)', function () {
    $c = app(C::class);
    expect(array_keys(C::PROFISSOES))->toBe(['medicina', 'psicologia', 'nutricao', 'servicosocial', 'educacaofisica', 'terapiaocupacional', 'fisio']);

    foreach (C::PROFISSOES as $profissao => $conselho) {
        $u = $this->usuarioComPermissoes([], $this->seededTenant());
        P::registro($u, $conselho);
        foreach (C::PROFISSOES as $outra => $conselhoDaOutra) {
            expect($c->podeEscreverNaProfissao($u, $outra, $this->b98))
                ->toBe($conselhoDaOutra === $conselho, "{$conselho} conferido em '{$outra}'");
        }
    }

    // Pela tela: nutricionista da equipe com CRM conferido (e não CRN) não escreve no prontuário nutricional.
    $medicoNaEquipe = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    P::membro($this->plano, $medicoNaEquipe, 'nutricionista', 'CRN');
    P::registro($medicoNaEquipe, 'CRM');
    P::como($this, $medicoNaEquipe);
    c3Escreve($this, $this->plano)->assertForbidden();
    P::registro($medicoNaEquipe, 'CRN');
    c3Escreve($this, $this->plano)->assertRedirect()->assertSessionHasNoErrors();
});

it('C3-04 · UC-LCPR-05 · os 7 módulos de profissão perguntam ao serviço único, cada um com a sua profissão', function () {
    $portas = [
        'Modules/Medicina/Services/MedicinaAcesso.php' => "podeEscreverNaProfissao(\$user, 'medicina'",
        'Modules/Psicologia/Services/PsicologiaAcesso.php' => "podeEscreverNaProfissao(\$user, 'psicologia'",
        'Modules/Nutricao/Services/NutricaoAcesso.php' => "podeEscreverNaProfissao(\$user, 'nutricao'",
        'Modules/ServicoSocial/Services/ServicoSocialAcesso.php' => "podeEscreverNaProfissao(\$user, 'servicosocial'",
        'Modules/EducacaoFisica/Services/EducacaoFisicaAcesso.php' => "podeEscreverNaProfissao(\$user, 'educacaofisica'",
        'Modules/TerapiaOcupacional/Services/TerapiaOcupacionalAcesso.php' => "podeEscreverNaProfissao(\$user, 'terapiaocupacional'",
        'Modules/Fisio/Http/Controllers/RegistrosController.php' => "podeEscreverNaProfissao(\$request->user(), 'fisio'",
    ];
    foreach ($portas as $arquivo => $chamada) {
        expect((string) file_get_contents(base_path($arquivo)))->toContain($chamada);
    }

    // E nenhuma rota de escrita autoriza só pelo número digitado na equipe (temConselho/temCrn/temCrefito):
    // a autorização passa pela porta que consulta a conferência.
    $atalhos = [];
    foreach (['EducacaoFisica', 'Nutricao', 'TerapiaOcupacional'] as $modulo) {
        foreach (glob(base_path("Modules/{$modulo}/Http/Controllers/*.php")) ?: [] as $arquivo) {
            if (preg_match('/abort_(unless|if)\(\s*!?\s*\$this->acesso->tem(Conselho|Crn|Crefito)\(/', (string) file_get_contents($arquivo))) {
                $atalhos[] = $arquivo;
            }
        }
    }
    expect($atalhos)->toBe([]);

    // Sem regra duplicada: só o LinhaCuidado lê a tabela de registros de conselho.
    $duplicados = [];
    foreach (array_keys(C::PROFISSOES) as $profissao) {
        $modulo = ['medicina' => 'Medicina', 'psicologia' => 'Psicologia', 'nutricao' => 'Nutricao', 'servicosocial' => 'ServicoSocial',
            'educacaofisica' => 'EducacaoFisica', 'terapiaocupacional' => 'TerapiaOcupacional', 'fisio' => 'Fisio'][$profissao];
        $raiz = base_path("Modules/{$modulo}");
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            $caminho = str_replace('\\', '/', (string) $arquivo);
            if (str_ends_with($caminho, '.php') && ! str_contains($caminho, '/Tests/')
                && preg_match('/RegistroConselho|lc_registros_conselho/', (string) file_get_contents($caminho))) {
                $duplicados[] = $caminho;
            }
        }
    }
    expect($duplicados)->toBe([]);
});

it('C3-04 · UC-LCPR-05 · o número carimbado no prontuário tem de ser o número conferido', function () {
    // CRN conferido é o 999/SC, mas na equipe ela aparece com o 12345/SC (de outra pessoa): não escreve.
    P::registro($this->nutri, 'CRN', 'ativo', 0, '999', 'SC');
    P::como($this, $this->nutri);
    c3Escreve($this, $this->plano)->assertForbidden();

    // Mesmo número com outra pontuação vale; outra UF não.
    DB::table('lc_registros_conselho')->where('user_id', $this->nutri->id)->update(['numero' => '12.345', 'uf' => 'PR']);
    c3Escreve($this, $this->plano)->assertForbidden();
    DB::table('lc_registros_conselho')->where('user_id', $this->nutri->id)->update(['uf' => 'SC']);
    c3Escreve($this, $this->plano)->assertRedirect()->assertSessionHasNoErrors();
});
