<?php

declare(strict_types=1);
// @covers-us US-NUT-006
// Cobre UC-NUTP-09 (resources/js/Pages/Nutricao/Prontuario.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\Assinatura\Drivers\AssinadorDeTeste;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\Nutricao\Entities\PrescricaoSuplemento;
use Modules\Nutricao\Entities\TermoTelenutricao;
use Modules\Nutricao\Services\NutricaoAcesso as N;
use Modules\Nutricao\Tests\Support\NutricaoFixtures as X;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Termo de telenutrição (Res. CFN 760/2023) e prescrição de suplementos (Res. CFN 656/2020)
 * assinada com ICP-Brasil (US-NUT-006). Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('nut_prescricoes_suplementos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Nutricao, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    config(['linhacuidado.conselho.driver' => 'teste', 'linhacuidado.assinatura.driver' => 'teste']);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    X::pacotes([N::PACOTE, LC::PACOTE], [$this->b98, $this->b99]);
    $this->nutri = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $this->colega = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $this->semCrn = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $this->nutri99 = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededSupportClientTenant());
    $this->plano = X::plano($this->b98, (int) F::paciente($this->b98, (int) $this->nutri->id)->id);
    X::membro($this->plano, $this->nutri, 'nutricionista', 'CRN', '12345', 'SC');
    X::membro($this->plano, $this->colega, 'nutricionista', 'CRN', '67890', 'SC');
    X::membro($this->plano, $this->semCrn, 'nutricionista', 'CRN', null, null);
    $this->url = "/nutricao/planos/{$this->plano->id}";
    $this->item = ['suplemento' => 'Vitamina D3', 'composicao' => 'colecalciferol', 'forma' => 'cápsula', 'dose' => '1 cápsula', 'frequencia' => '1x ao dia', 'duracao' => '60 dias'];
});

it('UC-NUTP-09 · termo de telenutrição por versão do texto e prescrição de suplementos assinada só pelo autor', function () {
    X::como($this, $this->nutri);

    // Termo: sem confirmação é recusado; aceito, vale para a versão atual; texto novo pede aceite novo.
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('termo_telenutricao.aceite', null)->where('termo_telenutricao.versao', '2026-12'));
    $this->post("{$this->url}/telenutricao/termo", ['aceito_em' => now()->toDateString(), 'forma' => 'papel'])->assertSessionHasErrors('confirmo');
    $this->post("{$this->url}/telenutricao/termo", ['aceito_em' => now()->toDateString(), 'forma' => 'fax', 'confirmo' => '1'])->assertSessionHasErrors('forma');
    $this->post("{$this->url}/telenutricao/termo", ['aceito_em' => now()->toDateString(), 'forma' => 'papel', 'confirmo' => '1'])->assertSessionHasNoErrors();
    expect(TermoTelenutricao::vigente((int) $this->plano->id))->not->toBeNull();
    config(['nutricao.termo_telenutricao.texto' => 'Texto do termo revisado.']);
    expect(TermoTelenutricao::vigente((int) $this->plano->id))->toBeNull();

    // Prescrição: cada item exige composição, forma, dose, frequência e duração.
    $sem = $this->item;
    unset($sem['duracao']);
    $this->post("{$this->url}/suplementos", ['prescrito_em' => now()->toDateString(), 'itens' => [$sem]])->assertSessionHasErrors('itens.0.duracao');
    $this->post("{$this->url}/suplementos", ['prescrito_em' => now()->toDateString(), 'itens' => [$this->item]])->assertSessionHasNoErrors();
    $p = PrescricaoSuplemento::query()->where('plano_id', $this->plano->id)->firstOrFail();
    expect($p->crn_registro)->toBe('12345')->and($p->itens[0]['dose'])->toBe('1 cápsula');
    expect(fn () => $p->delete())->toThrow(LogicException::class);
    expect(fn () => DB::table('nut_prescricoes_suplementos')->where('id', $p->id)->update(['orientacao' => 'x']))->toThrow(\Illuminate\Database\QueryException::class);

    // Assinatura ICP-Brasil pelo serviço único: documento com a norma e o CRN; só o autor assina.
    $assinar = "/assinaturas/nutricao-suplemento/{$p->id}";
    $doc = $this->get("{$assinar}/documento")->assertOk()->getContent();
    expect($doc)->toContain('Resolução CFN 656/2020')->toContain('"crn":{"registro":"12345","uf":"SC"}')->toContain('Vitamina D3');
    $this->from($this->url)->post($assinar, ['assinatura' => base64_encode(AssinadorDeTeste::assinar($doc))])->assertSessionHasNoErrors();
    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $q) => $q
        ->has('suplementos', 1)->where('suplementos.0.assinatura.situacao', 'valida'));

    X::como($this, $this->colega);
    $this->get("{$assinar}/documento")->assertForbidden();
    X::como($this, $this->semCrn);
    $this->post("{$this->url}/suplementos", ['prescrito_em' => now()->toDateString(), 'itens' => [$this->item]])->assertForbidden();
    $this->post("{$this->url}/telenutricao/termo", ['aceito_em' => now()->toDateString(), 'forma' => 'papel', 'confirmo' => '1'])->assertForbidden();
    X::como($this, $this->nutri99);
    $this->get("{$assinar}/documento")->assertNotFound();
    $this->post("{$this->url}/suplementos", ['prescrito_em' => now()->toDateString(), 'itens' => [$this->item]])->assertNotFound();
    expect(DB::table('nut_prescricoes_suplementos')->where('plano_id', $this->plano->id)->count())->toBe(1);
});
