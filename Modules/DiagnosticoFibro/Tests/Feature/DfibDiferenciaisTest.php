<?php

declare(strict_types=1);
// @covers-us US-DFIB-011
// Casos: Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.casos.md (UC-DFC-14..16)

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\DiagnosticoFibro\Entities\Registro;
use Modules\DiagnosticoFibro\Services\DfibModos;
use Modules\DiagnosticoFibro\Tests\Support\DfibCenario as C;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-DFIB-011 (ADR 0458 D2): antes de concluir, o médico registra a conclusão de cada diagnóstico
 * diferencial da lista `config('diagnosticofibro.diferenciais')`, com campo livre para outros; o
 * registro guarda o que foi considerado e com que conclusão. A assinatura é a US-DFIB-012: aqui a
 * "assinatura" é a conclusão registrada. Tenant 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
beforeEach(function () {
    if ($motivo = C::motivoDeSkip()) {
        $this->markTestSkipped($motivo);
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->modos = C::liberar([$this->b98, $this->b99]);
    C::pesquisa($this->modos, $this->b98);
    C::pesquisa($this->modos, $this->b99);
    $this->medico = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    C::crm($this->b98, $this->medico->id);
    $this->actingAs($this->medico);
    session(['user.business_id' => $this->b98]);
    $this->registrar = fn ($a, array $dados) => $this->post("/diagnostico-fibro/avaliacoes/{$a->id}/registro", $dados + ['itens' => C::itens(), 'decisao' => 'concorda']);
});

it('UC-DFC-14 · sem a lista marcada, com conclusão inválida ou faltando item acrescentado ao config, a conclusão é recusada', function () {
    $a = C::avaliacao($this->b98);
    ($this->registrar)($a, [])->assertSessionHasErrors('diferenciais');
    ($this->registrar)($a, ['diferenciais' => array_fill_keys(array_keys(C::diferenciais()), 'talvez')])->assertSessionHasErrors('diferenciais');

    // A lista é a do config: acrescentar um diferencial passa a exigi-lo, e a tela o oferece.
    config(['diagnosticofibro.diferenciais' => config('diagnosticofibro.diferenciais') + ['anemia' => 'Anemia']]);
    $this->get("/diagnostico-fibro/avaliacoes/{$a->id}/confirmacao")->assertOk()
        ->assertInertia(fn ($p) => $p->where('diferenciais', fn ($l) => collect($l)->contains(fn ($d) => $d['chave'] === 'anemia' && $d['rotulo'] === 'Anemia')));
    ($this->registrar)($a, ['diferenciais' => array_diff_key(C::diferenciais(), ['anemia' => 1])])->assertSessionHasErrors('diferenciais');

    expect(Registro::query()->where('business_id', $this->b98)->where('avaliacao_id', $a->id)->exists())->toBeFalse();
});

it('UC-DFC-15 · o registro guarda cada diferencial com a conclusão, o rótulo da época e os outros; chave fora da lista não entra', function () {
    $a = C::avaliacao($this->b98);
    $marcados = ['artrite_reumatoide' => 'excluido', 'lupus' => 'nao_excluido', 'hipotireoidismo' => 'excluido'];
    ($this->registrar)($a, ['diferenciais' => $marcados + ['inventado' => 'excluido'], 'outros' => '  Polimialgia reumática: VHS normal  '])
        ->assertSessionHasNoErrors();

    $r = Registro::query()->where('business_id', $this->b98)->where('avaliacao_id', $a->id)->firstOrFail();
    // JSON do MySQL reordena as chaves: compara por chave e valor.
    expect($r->diferenciais['considerados'])->toEqual($marcados)
        ->and($r->diferenciais['rotulos'])->toEqual(array_intersect_key((array) config('diagnosticofibro.diferenciais'), $marcados))
        ->and($r->diferenciais['outros'])->toBe('Polimialgia reumática: VHS normal')
        ->and($r->diferenciais['considerados'])->not->toHaveKey('inventado');

    // Mudar a lista depois não muda a leitura do registro: o rótulo gravado volta na tela.
    config(['diagnosticofibro.diferenciais' => ['outro' => 'Outro']]);
    $this->get("/diagnostico-fibro/avaliacoes/{$a->id}/confirmacao")->assertOk()
        ->assertInertia(fn ($p) => $p->where('registro.diferenciais.rotulos.lupus', 'Lúpus eritematoso sistêmico')
            ->where('registro.diferenciais.considerados.lupus', 'nao_excluido'));
});

it('UC-DFC-16 · outros acima do limite é recusado; o registro da 98 não aparece para a 99', function () {
    $a = C::avaliacao($this->b98);
    ($this->registrar)($a, ['diferenciais' => C::diferenciais(), 'outros' => str_repeat('x', 2001)])->assertSessionHasErrors('outros');
    expect(Registro::query()->where('business_id', $this->b98)->where('avaliacao_id', $a->id)->exists())->toBeFalse();

    ($this->registrar)($a, ['diferenciais' => C::diferenciais(), 'outros' => 'Hipovitaminose D'])->assertSessionHasNoErrors();
    expect(Registro::query()->where('business_id', $this->b98)->where('avaliacao_id', $a->id)->value('id'))->not->toBeNull();

    $medico99 = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededSupportClientTenant());
    C::crm($this->b99, $medico99->id);
    $this->actingAs($medico99);
    session(['user.business_id' => $this->b99]);
    $this->get("/diagnostico-fibro/avaliacoes/{$a->id}/confirmacao")->assertNotFound();
    expect(Registro::query()->where('business_id', $this->b99)->where('avaliacao_id', $a->id)->exists())->toBeFalse();
});
