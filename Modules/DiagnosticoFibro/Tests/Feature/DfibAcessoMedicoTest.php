<?php

declare(strict_types=1);
// @covers-us US-DFIB-005
// Casos: Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.casos.md (UC-DFC-02, UC-DFC-13)

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\DiagnosticoFibro\Entities\CrmDeclaracao;
use Modules\DiagnosticoFibro\Entities\Encerramento;
use Modules\DiagnosticoFibro\Entities\Registro;
use Modules\DiagnosticoFibro\Http\Controllers\MedicoController;
use Modules\DiagnosticoFibro\Services\DfibModos;
use Modules\DiagnosticoFibro\Tests\Support\DfibCenario as C;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-DFIB-005 (ADR 0458 D2/D12): só o médico com CRM ativo declarado na empresa da sessão usa o
 * módulo; o médico pode encerrar sem usar o cálculo. Tenant 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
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
    $this->u = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    $this->a = C::avaliacao($this->b98);
    $this->actingAs($this->u);
    session(['user.business_id' => $this->b98]);
    $this->tela = "/diagnostico-fibro/avaliacoes/{$this->a->id}/confirmacao";
});

it('US-DFIB-005 · sem CRM, com CRM inativo ou com CRM só de outra empresa: 403 nas rotas de uso', function () {
    $this->get('/diagnostico-fibro')->assertForbidden();
    $this->get($this->tela)->assertForbidden();

    C::crm($this->b98, $this->u->id);
    C::crm($this->b98, $this->u->id, 'inativo'); // a última declaração vale
    $this->get($this->tela)->assertForbidden();
    $this->post("/diagnostico-fibro/avaliacoes/{$this->a->id}/registro", ['itens' => C::itens()])->assertForbidden();

    $outro = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    C::crm($this->b99, $outro->id);
    $this->actingAs($outro)->get($this->tela)->assertForbidden();
});

it('US-DFIB-005 · médico com CRM ativo usa o módulo só na empresa da sessão', function () {
    C::crm($this->b98, $this->u->id);
    $this->get('/diagnostico-fibro')->assertOk()->assertJson(['modo' => 'pesquisa']);
    $this->get($this->tela)->assertOk();

    session(['user.business_id' => $this->b99]);
    $this->get('/diagnostico-fibro')->assertForbidden();
    expect(CrmDeclaracao::query()->where('user_id', $this->u->id)->count())->toBe(0); // escopo da 99
});

it('UC-DFC-13 · o médico encerra sem usar o cálculo: fica registrado e a avaliação não aceita mais conclusão', function () {
    C::crm($this->b98, $this->u->id);
    $this->post("/diagnostico-fibro/avaliacoes/{$this->a->id}/encerrar", ['motivo' => 'preferi não usar'])
        ->assertSessionHasNoErrors()->assertRedirect($this->tela);

    $e = Encerramento::query()->where('avaliacao_id', $this->a->id)->firstOrFail();
    expect($e->user_id)->toEqual($this->u->id)->and($e->motivo)->toBe('preferi não usar');
    $this->get($this->tela)->assertInertia(fn ($p) => $p->component('DiagnosticoFibro/Confirmacao', false)
        ->where('encerramento.motivo', 'preferi não usar')->where('registro', null));
    $this->post("/diagnostico-fibro/avaliacoes/{$this->a->id}/registro", ['itens' => C::itens(), 'diferenciais' => C::diferenciais(), 'decisao' => 'concorda'])
        ->assertSessionHasErrors('registro');
    $this->post("/diagnostico-fibro/avaliacoes/{$this->a->id}/encerrar")->assertSessionHasErrors('encerramento');
    expect(Registro::query()->count())->toBe(0)
        ->and(fn () => DB::table('dfib_encerramentos')->where('id', $e->id)->delete())->toThrow(QueryException::class);
});

it('US-DFIB-005 · declarar CRM exige dfib.credenciar e só aceita usuário da própria empresa', function () {
    $dados = ['user_id' => $this->u->id, 'crm_numero' => '123456', 'crm_uf' => 'SC', 'situacao' => 'ativo', 'conferido_em' => now()->toDateString()];
    $this->postJson('/diagnostico-fibro/medicos', $dados)->assertForbidden();

    $admin = $this->usuarioComPermissoes([DfibModos::PERMISSAO, MedicoController::PERMISSAO], $this->seededTenant());
    $de99 = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededSupportClientTenant());
    $this->actingAs($admin)->postJson('/diagnostico-fibro/medicos', ['user_id' => $de99->id] + $dados)->assertJsonValidationErrors('user_id');
    $this->actingAs($admin)->postJson('/diagnostico-fibro/medicos', $dados)->assertCreated();

    $d = CrmDeclaracao::query()->where('user_id', $this->u->id)->firstOrFail();
    expect($d->declarado_por)->toEqual($admin->id)->and($d->fonte)->toBe('manual')->and($d->business_id)->toEqual($this->b98);
    $this->actingAs($this->u)->get($this->tela)->assertOk();
});
