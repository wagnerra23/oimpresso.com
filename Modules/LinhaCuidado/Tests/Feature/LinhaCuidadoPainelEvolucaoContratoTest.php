<?php

declare(strict_types=1);
// @covers-us US-LC-005
// Cobre UC-LCP-12 (resources/js/Pages/LinhaCuidado/Plano.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Consentimento;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\Evolucao\PublicacaoNaLinha;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as A;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Painel de evolução: gráfico único dos instrumentos por marco e linha do tempo só com o que foi
 * publicado (US-LC-005 · ADR 0461 D2/D4/D8). ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('lc_evolucoes') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/LinhaCuidado e do Modules/Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === A::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);
    config(['linhacuidado.instrumentos.fiqr.licenca' => true]);

    $this->medico = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_EDITAR, A::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());
    $pac = F::paciente($this->b98, (int) $this->medico->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(9)->toDateString(),
    ]);
    // SUPERADMIN: idem.
    Membro::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => 'medico', 'user_id' => $this->medico->id,
        'conselho' => 'CRM', 'registro' => '12345', 'uf' => 'SC', 'coordenador' => false, 'entrou_em' => now()->toDateString(),
    ]);
    $this->url = "/linha-cuidado/planos/{$this->plano->id}";
});

it('UC-LCP-12 · gráfico único com FIQR, PGIC e EVA por marco na mesma escala de 0 a 100%; a linha do tempo só tem o que foi publicado', function () {
    $this->actingAs($this->medico);
    session(['user.business_id' => $this->b98]);
    // Registrado fora de ordem de propósito: a série sai na ordem dos marcos.
    foreach ([['eva', 's8', ['valor' => 4]], ['eva', 'basal', ['valor' => 8]], ['pgic', 's4', ['valor' => 6]], ['fiqr', 'basal', ['itens' => array_fill(0, 21, 5)]]] as [$i, $m, $r]) {
        $this->from($this->url)->post("{$this->url}/respostas", ['instrumento' => $i, 'marco' => $m, 'respostas' => $r])->assertSessionHasNoErrors();
    }
    // SUPERADMIN: fixture grava o consentimento na empresa 98.
    Consentimento::withoutGlobalScopes()->create(['business_id' => $this->b98, 'plano_id' => $this->plano->id, 'versao' => Consentimento::VERSAO, 'canal' => 'presencial', 'concedido_em' => now()]);
    app(PublicacaoNaLinha::class)->publicar($this->plano, $this->medico, 'medicina', 'Consulta', 'Resumo liberado');

    $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('instrumentos.serie', fn ($s) => collect($s)->pluck('codigo')->all() === ['fiqr', 'pgic', 'eva'])
        // A página viaja em JSON, que tem um tipo numérico só: sem JSON_PRESERVE_ZERO_FRACTION o
        // 50.0 do serviço chega como 50 (int). Compara o valor como número, não o tipo do PHP.
        // FIQR 50 na escala 0–100 → 50%.
        ->where('instrumentos.serie.0.pontos.0.marco', 'basal')
        ->where('instrumentos.serie.0.pontos.0.percentual', fn ($v) => (float) $v === 50.0)
        // PGIC 6 na escala 1–7 → (6-1)/6 = 83,3%.
        ->where('instrumentos.serie.1.pontos.0.percentual', 83.3)
        // EVA: basal 8 (80%) antes do marco de 8 semanas 4 (40%).
        ->where('instrumentos.serie.2.pontos.0.marco', 'basal')
        ->where('instrumentos.serie.2.pontos.0.percentual', fn ($v) => (float) $v === 80.0)
        ->where('instrumentos.serie.2.pontos.1.marco', 's8')
        ->where('instrumentos.serie.2.pontos.1.escore', fn ($v) => (float) $v === 4.0)
        // Linha do tempo: 1 publicação; registrar instrumento e abrir o plano não entram nela.
        ->has('compartilhar.evolucoes', 1)
        ->where('compartilhar.evolucoes.0.origem', 'medicina'));

    $this->actingAs($this->u99);
    session(['user.business_id' => $this->b99]);
    $this->get($this->url)->assertNotFound();
});
