<?php

declare(strict_types=1);

// @covers-us US-PROD-032 — item 1: alíquotas do Simples por empresa e competência.
// Contrato da tela: resources/js/Pages/Fiscal/Config.casos.md — UC-FCFG-42

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\Tributacao\ApuracaoDasService;

uses(Tests\TestCase::class, Illuminate\Foundation\Testing\DatabaseTransactions::class);

/** MySQL-only · tenant 98, vizinho 99 (ADR 0358). Relógio parado em 15/12/2026: a DAS mais nova é a de 11/2026. */
function aliquotaDasComo(\App\User $u, int $biz): void
{
    test()->actingAs($u)->withSession(['business.id' => $biz, 'user.business_id' => $biz]);
}

function aliquotaDasLinhas(int $biz): \Illuminate\Support\Collection
{
    return DB::table('nfe_aliquotas_simples')->where('business_id', $biz)->orderBy('competencia')->get();
}

function aliquotaDasRegime(int $biz, string $regime): void
{
    DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $biz], ['regime' => $regime, 'tributacao_default' => '{}', 'updated_at' => now(), 'created_at' => now()]);
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('nfe_aliquotas_simples')) {
        $this->markTestSkipped('MySQL-only: precisa da migração 2027_01_01_160000 do NfeBrasil.');
    }
    Carbon::setTestNow('2026-12-15 10:00:00');
    $this->a = $this->seededTenant()->id;
    $this->b = $this->seededSupportClientTenant()->id;
    DB::table('nfe_aliquotas_simples')->whereIn('business_id', [$this->a, $this->b])->delete();
    aliquotaDasRegime($this->a, 'simples');
    aliquotaDasRegime($this->b, 'simples');
    $this->editor = $this->usuarioComPermissoes(['fiscal.config.edit']);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-FCFG-42 · guarda uma linha por competência, com autor, e a tela mostra da mais nova para a mais antiga', function () {
    aliquotaDasComo($this->editor, $this->a);
    $this->post('/fiscal/config/aliquota-das', ['competencia' => '2026-10', 'mercadoria' => '7.8512', 'servico' => '11.2'])->assertSessionHasNoErrors();
    $this->post('/fiscal/config/aliquota-das', ['competencia' => '2026-11', 'mercadoria' => '8', 'servico' => ''])->assertSessionHasNoErrors();

    $l = aliquotaDasLinhas($this->a);
    expect($l)->toHaveCount(2)
        ->and($l[0]->mercadoria)->toBe('7.8512')->and($l[0]->servico)->toBe('11.2000')
        ->and($l[1]->mercadoria)->toBe('8.0000')->and($l[1]->servico)->toBeNull()
        ->and((int) $l[1]->informado_por)->toBe($this->editor->id);

    $this->get('/fiscal/config')->assertOk()->assertInertia(fn ($p) => $p->component('Fiscal/Config')
        ->where('aliquotasDaDas.linhas.0.competencia', '2026-11')
        ->where('aliquotasDaDas.linhas.0.servico', null)
        ->where('aliquotasDaDas.linhas.0.por', $this->editor->first_name)
        ->where('aliquotasDaDas.linhas.1.competencia', '2026-10')
        ->where('aliquotasDaDas.esperada', '2026-11')
        ->where('aliquotasDaDas.atrasada', false));
});

it('UC-FCFG-42 · clique duplo grava uma vez, e número diferente só entra por Corrigir', function () {
    aliquotaDasComo($this->editor, $this->a);
    $dados = ['competencia' => '2026-11', 'mercadoria' => '8', 'servico' => '12'];
    $registros = fn () => DB::table('activity_log')->where('log_name', 'fiscal.config')->where('description', 'aliquota_da_das.salva')->where('causer_id', $this->editor->id)->count();
    $antes = $registros();
    $this->post('/fiscal/config/aliquota-das', $dados)->assertSessionHasNoErrors();
    $this->post('/fiscal/config/aliquota-das', $dados)->assertSessionHasNoErrors();
    expect(aliquotaDasLinhas($this->a))->toHaveCount(1)->and($registros() - $antes)->toBe(1);

    $this->post('/fiscal/config/aliquota-das', ['mercadoria' => '9'] + $dados)->assertSessionHasErrors('competencia');
    expect(aliquotaDasLinhas($this->a)[0]->mercadoria)->toBe('8.0000');

    $this->post('/fiscal/config/aliquota-das', ['mercadoria' => '9', 'corrigir' => true] + $dados)->assertSessionHasNoErrors();
    expect(aliquotaDasLinhas($this->a))->toHaveCount(1)
        ->and(aliquotaDasLinhas($this->a)[0]->mercadoria)->toBe('9.0000')->and(aliquotaDasLinhas($this->a)[0]->servico)->toBe('12.0000')
        ->and($registros() - $antes)->toBe(2);
});

it('UC-FCFG-42 · recusa mês que não chegou, mês inexistente, linha vazia, zero e vírgula no lugar errado', function (array $dados, string $campo) {
    aliquotaDasComo($this->editor, $this->a);
    $this->post('/fiscal/config/aliquota-das', $dados)->assertSessionHasErrors($campo);
    expect(aliquotaDasLinhas($this->a))->toHaveCount(0);
})->with([
    'mês que não chegou' => [['competencia' => '2027-01', 'mercadoria' => '8'], 'competencia'],
    'mês 13' => [['competencia' => '2026-13', 'mercadoria' => '8'], 'competencia'],
    'sem nenhuma alíquota' => [['competencia' => '2026-11', 'mercadoria' => '', 'servico' => ''], 'competencia'],
    'zero' => [['competencia' => '2026-11', 'mercadoria' => '0'], 'competencia'],
    '800 no lugar de 8,00' => [['competencia' => '2026-11', 'mercadoria' => '800'], 'competencia'],
    'cinco casas' => [['competencia' => '2026-11', 'servico' => '8.12345'], 'servico'],
]);

it('UC-FCFG-42 · sem permissão não grava, e uma empresa não vê nem muda a da outra', function () {
    $dados = ['competencia' => '2026-11', 'mercadoria' => '8'];
    aliquotaDasComo($this->usuarioComPermissoes(['fiscal.access']), $this->a);
    $this->post('/fiscal/config/aliquota-das', $dados)->assertForbidden();
    expect(aliquotaDasLinhas($this->a))->toHaveCount(0);

    aliquotaDasComo($this->editor, $this->a);
    $this->post('/fiscal/config/aliquota-das', $dados)->assertSessionHasNoErrors();

    aliquotaDasComo($this->usuarioComPermissoes(['fiscal.config.edit'], $this->seededSupportClientTenant()), $this->b);
    $this->get('/fiscal/config')->assertOk()->assertInertia(fn ($p) => $p->where('aliquotasDaDas.linhas', []));
    $this->post('/fiscal/config/aliquota-das', ['competencia' => '2026-11', 'mercadoria' => '5', 'business_id' => $this->a])->assertSessionHasNoErrors();
    expect(aliquotaDasLinhas($this->a)[0]->mercadoria)->toBe('8.0000')->and(aliquotaDasLinhas($this->b)[0]->mercadoria)->toBe('5.0000');
});

it('UC-FCFG-42 · avisa quando falta a DAS do mês passado, também na virada do ano', function () {
    aliquotaDasComo($this->editor, $this->a);
    $this->post('/fiscal/config/aliquota-das', ['competencia' => '2026-11', 'mercadoria' => '8'])->assertSessionHasNoErrors();
    Carbon::setTestNow('2027-01-31 10:00:00');
    $this->get('/fiscal/config')->assertInertia(fn ($p) => $p->where('aliquotasDaDas.esperada', '2026-12')->where('aliquotasDaDas.atrasada', true));
});

it('UC-FCFG-42 · fora do Simples o quadro não aparece; com histórico, continua à vista', function () {
    aliquotaDasRegime($this->a, 'lucro_presumido');
    aliquotaDasComo($this->editor, $this->a);
    $this->get('/fiscal/config')->assertInertia(fn ($p) => $p->where('aliquotasDaDas', null));

    DB::table('nfe_aliquotas_simples')->insert(['business_id' => $this->a, 'competencia' => '2026-09', 'mercadoria' => 8]);
    $this->get('/fiscal/config')->assertInertia(fn ($p) => $p->where('aliquotasDaDas.linhas.0.competencia', '2026-09'));
});

it('UC-FCFG-42 · a conferência usa o Anexo e a receita do contador e bate com a conta da lei', function () {
    FuncoesDoFiscal::definir($this->a, [], ['simples_anexo' => 'I', 'simples_rbt12' => 300000.0]);
    aliquotaDasComo($this->editor, $this->a);
    // LC 123/2006, art. 18 §1º-A, Anexo I, 2ª faixa: (300.000 × 7,3% − 5.940) ÷ 300.000 = 5,32%.
    $pelaLei = round((300000 * 0.073 - 5940) / 300000 * 100, 4);
    $peloServico = round(app(ApuracaoDasService::class)->calcular('I', 300000.0, 0.0, 2026)['aliquota_efetiva'] * 100, 4);
    expect($pelaLei)->toBe(5.32)->and($peloServico)->toBe($pelaLei);
    $this->get('/fiscal/config')->assertInertia(fn ($p) => $p->where('aliquotasDaDas.conferencia.anexo', 'I')->where('aliquotasDaDas.conferencia.aliquota', 5.32));
});
