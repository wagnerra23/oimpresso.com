<?php

declare(strict_types=1);
// @covers-us US-NUT-013
// Cobre UC-NUTC-01..03: tabela de alimentos da clínica e cálculo do plano. Valores fictícios.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\Nutricao\Entities\PlanoAlimentar;
use Modules\Nutricao\Services\CalculoDoPlano;
use Modules\Nutricao\Services\NutricaoAcesso as N;
use Modules\Nutricao\Tests\Support\NutricaoFixtures as X;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('nut_alimentos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Nutricao e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    X::pacotes([N::PACOTE, LC::PACOTE], [$this->b98, $this->b99]);
    $this->nutri = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $this->plano = X::plano($this->b98, (int) F::paciente($this->b98, (int) $this->nutri->id)->id);
    X::membro($this->plano, $this->nutri, 'nutricionista', 'CRN', '12345', 'SC');
    X::como($this, $this->nutri);
    $this->enviar = fn (string $csv, string $fonte = 'Tabela Fixture') => $this->post('/nutricao/alimentos', ['fonte' => $fonte, 'arquivo' => UploadedFile::fake()->createWithContent('t.csv', $csv)]);
});

it('UC-NUTC-01 · o plano é somado pela tabela da clínica e o que falta é dito, não escondido', function () {
    ($this->enviar)("Alimento;Energia (kcal);Proteína (g);Fibra (g)\nArroz Fixture;130,0;2,5;Tr\nFeijão Fixture;80;5;8,5\nÓleo Fixture;884;;\n")->assertSessionHasNoErrors();
    $this->post("/nutricao/planos/{$this->plano->id}/planos-alimentares", ['vigente_desde' => now()->toDateString(), 'refeicoes' => [['refeicao' => 'Almoço', 'itens' => [
        ['alimento' => 'arroz fixture', 'porcao' => '150 g'], ['alimento' => 'Feijao Fixture', 'porcao' => '1 concha (100g)'], ['alimento' => 'Óleo Fixture', 'porcao' => '10 g'],
        ['alimento' => 'Arroz Fixture', 'porcao' => '2 colheres'], ['alimento' => 'Fruta da época', 'porcao' => '100 g']]]]])->assertSessionHasNoErrors();
    $c = app(CalculoDoPlano::class)->doPlano(PlanoAlimentar::vigenteDoPlano((int) $this->plano->id), 'Tabela Fixture');
    expect($c['total']['kcal'])->toBe(363.4)->and($c['total']['proteina'])->toBe(8.8)->and($c['total']['fibra'])->toBe(8.5)
        ->and(implode(' ', $c['sem_calculo']))->toContain('Fruta da época')->toContain('2 colheres')->toContain('não informa proteína');
    $this->get("/nutricao/planos/{$this->plano->id}/calculo")->assertOk();
});

it('UC-NUTC-02 · repetir a tabela atualiza e não duplica; sem nome ou kcal, recusa', function () {
    ($this->enviar)("nome,kcal\nArroz Fixture,130\n");
    ($this->enviar)("nome,kcal\nArroz Fixture,131\n")->assertSessionHasNoErrors();
    expect(DB::table('nut_alimentos')->where('business_id', $this->b98)->pluck('kcal')->all())->toBe(['131.000']);
    ($this->enviar)("produto;valor\nx;1\n")->assertSessionHasErrors();
});

it('UC-NUTC-03 · a 99 não vê a tabela nem o cálculo da 98', function () {
    ($this->enviar)("nome,kcal\nArroz Fixture,130\n");
    X::como($this, $this->usuarioComPermissoes([N::PERMISSAO], $this->seededSupportClientTenant()));
    $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    expect(collect($this->get('/nutricao/alimentos', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $v])->json('props.tela.blocos'))->firstWhere('id', 'alimentos')['linhas'])->toBe([]);
    $this->get("/nutricao/planos/{$this->plano->id}/calculo")->assertNotFound();
});
