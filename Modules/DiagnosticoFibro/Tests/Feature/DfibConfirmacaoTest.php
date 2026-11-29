<?php

declare(strict_types=1);
// @covers-us US-DFIB-010
// Casos: Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.casos.md (UC-DFC-01..07)

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\DiagnosticoFibro\Entities\Registro;
use Modules\DiagnosticoFibro\Services\DfibConfirmacao;
use Modules\DiagnosticoFibro\Services\DfibModos;
use Modules\DiagnosticoFibro\Tests\Support\DfibCenario as C;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-DFIB-010 (ADR 0458 D2): o questionário só pré-preenche; o núcleo só recebe itens que o médico
 * confirmou, e a conclusão só existe como registro com os diferenciais. ⚠️ SKIP em SQLite (LC-13).
 */
beforeEach(function () {
    if ($motivo = C::motivoDeSkip()) {
        $this->markTestSkipped($motivo);
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->modos = C::liberar([$this->b98, $this->b99]);
    $this->medico = $this->usuarioComPermissoes([DfibModos::PERMISSAO, DfibConfirmacao::PERMISSAO], $this->seededTenant());
    $this->a = C::avaliacao($this->b98);
    $this->actingAs($this->medico);
    session(['user.business_id' => $this->b98]);
    $this->url = fn (string $acao) => "/diagnostico-fibro/avaliacoes/{$this->a->id}/{$acao}";
});

it('UC-DFC-01 · com o modo desligado a tela e os envios respondem 404', function () {
    $this->get(($this->url)('confirmacao'))->assertNotFound();
    $this->post(($this->url)('conferir'), ['itens' => C::itens()])->assertNotFound();
});

it('UC-DFC-02 · sem dfib.confirmar responde 403; avaliação de outra empresa responde 404', function () {
    C::pesquisa($this->modos, $this->b98);
    $semMedico = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    $this->actingAs($semMedico)->get(($this->url)('confirmacao'))->assertForbidden();
    $this->actingAs($semMedico)->post(($this->url)('registro'), ['itens' => C::itens()])->assertForbidden();

    $a99 = C::avaliacao($this->b99);
    $this->actingAs($this->medico)->get("/diagnostico-fibro/avaliacoes/{$a99->id}/confirmacao")->assertNotFound();
});

it('UC-DFC-03 · a tela traz as respostas do paciente, a versão, a frase de apoio e a faixa do modo pesquisa', function () {
    C::pesquisa($this->modos, $this->b98);
    $this->get(($this->url)('confirmacao'))->assertOk()->assertInertia(fn ($p) => $p->component('DiagnosticoFibro/Confirmacao', false)
        ->where('itens_paciente.12', 1)->where('faixa', 'USO INVESTIGACIONAL')->where('versao', config('diagnosticofibro.versao_algoritmo'))
        ->where('frase_apoio', config('diagnosticofibro.frase_apoio'))->where('conta', null)->where('registro', null));
});

it('UC-DFC-04 · um item sem confirmação: o núcleo não calcula, a resposta diz qual falta e nada é gravado', function () {
    C::pesquisa($this->modos, $this->b98);
    $this->from(($this->url)('confirmacao'))->post(($this->url)('conferir'), ['itens' => C::itens(C::PACIENTE, [7])])
        ->assertSessionHasErrors(['itens' => 'Falta confirmar o item 7.'])->assertSessionMissing('dfib_conta');
    $this->post(($this->url)('registro'), ['itens' => C::itens(C::PACIENTE, [7]), 'diferenciais' => C::diferenciais(), 'decisao' => 'concorda'])
        ->assertSessionHasErrors('itens');
    expect(Registro::query()->count())->toBe(0);
});

it('UC-DFC-05 · com todos confirmados a conta é a do núcleo e volta à tela', function () {
    C::pesquisa($this->modos, $this->b98);
    $this->from(($this->url)('confirmacao'))->post(($this->url)('conferir'), ['itens' => C::itens()])->assertSessionHasNoErrors();
    $this->get(($this->url)('confirmacao'))->assertInertia(fn ($p) => $p->component('DiagnosticoFibro/Confirmacao', false)
        ->where('conta.wpi', 7)->where('conta.sss', 6)->where('conta.criterios_acr2016_atendidos', true));
});

it('UC-DFC-06 · item corrigido grava a resposta do paciente e o valor confirmado; a conta segue o confirmado', function () {
    C::pesquisa($this->modos, $this->b98);
    $corrigidos = [12 => 0] + C::PACIENTE;
    $this->post(($this->url)('registro'), ['itens' => C::itens($corrigidos), 'diferenciais' => C::diferenciais(), 'decisao' => 'concorda'])
        ->assertSessionHasNoErrors()->assertRedirect(($this->url)('confirmacao'));

    $r = Registro::query()->where('avaliacao_id', $this->a->id)->firstOrFail();
    // JSON do MySQL reordena as chaves (por tamanho); a comparação é por chave e valor, sem ordem.
    expect($r->itens[11])->toEqual(['n' => 12, 'paciente' => 1, 'confirmado' => 0, 'corrigido' => true])
        ->and($r->itens[1])->toEqual(['n' => 2, 'paciente' => 1, 'confirmado' => 1, 'corrigido' => false])
        ->and($r->saida_nucleo['wpi'])->toBe(6)
        ->and($r->saida_nucleo['criterios_acr2016_atendidos'])->toBeFalse();
});

it('UC-DFC-07 · sem a conclusão de cada diferencial, ou sem decisão, não existe conclusão', function () {
    C::pesquisa($this->modos, $this->b98);
    $faltaUm = array_slice(C::diferenciais(), 1, null, true);
    $this->post(($this->url)('registro'), ['itens' => C::itens(), 'diferenciais' => $faltaUm, 'decisao' => 'concorda'])->assertSessionHasErrors('diferenciais');
    $this->post(($this->url)('registro'), ['itens' => C::itens(), 'diferenciais' => C::diferenciais()])->assertSessionHasErrors('decisao');
    expect(Registro::query()->count())->toBe(0);
});
