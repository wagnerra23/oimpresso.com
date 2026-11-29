<?php

declare(strict_types=1);
// @covers-us US-DFIB-013
// Casos: Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.casos.md (UC-DFC-08..12)

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\DiagnosticoFibro\Entities\Avaliacao;
use Modules\DiagnosticoFibro\Entities\Registro;
use Modules\DiagnosticoFibro\Services\DfibConfirmacao;
use Modules\DiagnosticoFibro\Services\DfibModos;
use Modules\DiagnosticoFibro\Tests\Support\DfibCenario as C;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-DFIB-013 (ADR 0458 D8): cada uso grava entrada, saída, versão, commit, modo e decisão; só
 * inclusão; escopo 98×99; relatório de discordâncias sem dado do paciente. ⚠️ SKIP em SQLite (LC-13).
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
    $this->medico = $this->usuarioComPermissoes([DfibModos::PERMISSAO, DfibConfirmacao::PERMISSAO], $this->seededTenant());
    $this->actingAs($this->medico);
    session(['user.business_id' => $this->b98]);
    $this->registrar = function (Avaliacao $a, array $extra = []) {
        return $this->post("/diagnostico-fibro/avaliacoes/{$a->id}/registro", $extra + ['itens' => C::itens(), 'diferenciais' => C::diferenciais(), 'decisao' => 'concorda']);
    };
});

it('UC-DFC-08 · o registro grava hash da entrada, saída e versão do núcleo, commit, modo e o médico', function () {
    config(['diagnosticofibro.commit_sha' => str_repeat('a', 40)]);
    $a = C::avaliacao($this->b98);
    ($this->registrar)($a)->assertSessionHasNoErrors();

    $r = Registro::query()->where('avaliacao_id', $a->id)->firstOrFail();
    expect($r->only(['business_id', 'user_id', 'modo', 'versao_nucleo', 'commit_sha', 'decisao', 'motivo']))->toBe([
        'business_id' => $this->b98, 'user_id' => $this->medico->id, 'modo' => 'pesquisa',
        'versao_nucleo' => config('diagnosticofibro.versao_algoritmo'), 'commit_sha' => str_repeat('a', 40), 'decisao' => 'concorda', 'motivo' => null,
    ])->and($r->entrada_hash)->toBe(hash('sha256', json_encode(array_values(C::PACIENTE))))
        ->and($r->saida_nucleo)->toMatchArray(['wpi' => 7, 'sss' => 6, 'criterios_acr2016_atendidos' => true])
        // JSON do MySQL reordena as chaves: compara por chave e valor, sem ordem.
        ->and($r->diferenciais['considerados'])->toEqual(C::diferenciais());

    // Uma conclusão por avaliação: a segunda é recusada.
    ($this->registrar)($a)->assertSessionHasErrors('registro');
});

it('UC-DFC-09 · discordar sem motivo é recusado; com motivo, o motivo fica gravado', function () {
    $a = C::avaliacao($this->b98);
    ($this->registrar)($a, ['decisao' => 'discorda'])->assertSessionHasErrors(['motivo' => 'Ao discordar, o motivo é obrigatório.']);
    expect(Registro::query()->where('avaliacao_id', $a->id)->exists())->toBeFalse();

    ($this->registrar)($a, ['decisao' => 'discorda', 'motivo' => 'Sinovite ao exame.'])->assertSessionHasNoErrors();
    expect(Registro::query()->where('avaliacao_id', $a->id)->value('motivo'))->toBe('Sinovite ao exame.');
});

it('UC-DFC-10 · avaliação e registro só aceitam inclusão (model e banco)', function () {
    $a = C::avaliacao($this->b98);
    ($this->registrar)($a)->assertSessionHasNoErrors();
    $r = Registro::query()->where('avaliacao_id', $a->id)->firstOrFail();

    expect(fn () => $r->update(['decisao' => 'discorda']))->toThrow(LogicException::class)
        ->and(fn () => $r->delete())->toThrow(LogicException::class)
        ->and(fn () => $a->delete())->toThrow(LogicException::class);
    foreach (['dfib_registros' => $r->id, 'dfib_avaliacoes' => $a->id] as $tab => $id) {
        expect(fn () => DB::table($tab)->where('id', $id)->update(['created_at' => now()]))->toThrow(QueryException::class)
            ->and(fn () => DB::table($tab)->where('id', $id)->delete())->toThrow(QueryException::class);
    }
});

it('UC-DFC-11 · registro da 98 não aparece na sessão da 99, e o médico da 99 não registra avaliação da 98', function () {
    $a98 = C::avaliacao($this->b98);
    ($this->registrar)($a98)->assertSessionHasNoErrors();
    $r98 = Registro::query()->where('avaliacao_id', $a98->id)->firstOrFail();

    $medico99 = $this->usuarioComPermissoes([DfibModos::PERMISSAO, DfibConfirmacao::PERMISSAO], $this->seededSupportClientTenant());
    $this->actingAs($medico99);
    session(['user.business_id' => $this->b99]);
    expect(Registro::query()->pluck('id')->all())->not->toContain($r98->id);
    $this->post("/diagnostico-fibro/avaliacoes/{$a98->id}/registro", ['itens' => C::itens(), 'diferenciais' => C::diferenciais(), 'decisao' => 'discorda', 'motivo' => 'x'])
        ->assertNotFound();
});

it('UC-DFC-12 · discordâncias por versão só para o superadmin, sem dado do paciente', function () {
    $a = C::avaliacao($this->b98);
    ($this->registrar)($a, ['decisao' => 'discorda', 'motivo' => 'Sinovite ao exame.'])->assertSessionHasNoErrors();

    $this->get('/diagnostico-fibro/tecnovigilancia/discordancias')->assertForbidden();
    $resp = $this->actingAs($this->usuarioComPermissoes(['superadmin'], $this->seededTenant()))
        ->get('/diagnostico-fibro/tecnovigilancia/discordancias')->assertOk();
    $linha = collect($resp->json('por_versao'))->firstWhere('versao_nucleo', config('diagnosticofibro.versao_algoritmo'));
    expect(array_keys($linha))->toBe(['versao_nucleo', 'usos', 'discordancias'])
        ->and($linha['discordancias'])->toBeGreaterThanOrEqual(1)
        ->and($resp->getContent())->not->toContain('Sinovite')->not->toContain('contact_id');
});
