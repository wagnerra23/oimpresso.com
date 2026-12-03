<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-018
// Cobre UC-ESQUE-05..06 (resources/js/Pages/Juridico/EscritorioQuesitos.casos.md).

use App\Contact;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Entities\ProvaQuesito;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Services\Lacunas\LacunasDoCaso;
use Modules\Juridico\Services\Lacunas\PedidoDaLacuna;
use Modules\Juridico\Services\PainelDoCaso;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lacunas e próximas ações (AdvPerícia · US-JURIDICO-018 · ADR 0468): calculadas para o benefício pretendido, com
 * modelo de solicitação que não promete resultado; pedido é registro (nada é enviado) e a ação some quando a prova
 * forte chega. Isolamento 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_pedidos_lacuna') || ! Schema::hasTable('jr_quesitos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico do lote J2, incluindo j2_matriz_lacunas (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE_ESCRITORIO]);

    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    $perfil = J::advogado($this->adv, '32001');

    $cliente = new Contact();
    $cliente->business_id = $this->b98;
    $cliente->type = 'customer';
    $cliente->name = 'Cliente Lacunas 98';
    $cliente->contact_status = 'active';
    $cliente->created_by = (int) $this->adv->id;
    $cliente->save();
    // SUPERADMIN: fixture do caso da 98; o escopo é provado nos asserts.
    $this->caso = Caso::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $perfil->id, 'contact_id' => (int) $cliente->id,
        'tipo' => 'aposentadoria_pcd', 'beneficio_alvo' => 'aposentadoria_pcd', 'situacao' => 'novo',
    ]);
    $this->pcd = app(PainelDoCaso::class)->quesitosDoBeneficio('aposentadoria_pcd')->keyBy('codigo');
    $this->laudo = Prova::query()->create(['business_id' => $this->b98, 'caso_id' => $this->caso->id, 'tipo' => 'laudo', 'titulo' => 'Laudo reumato', 'origem' => 'escritorio']);
    $this->ligar = fn (string $codigo, string $forca) => ProvaQuesito::query()->create([
        'business_id' => $this->b98, 'prova_id' => $this->laudo->id, 'quesito_id' => $this->pcd[$codigo]->id, 'forca' => $forca, 'registrado_por' => (int) $this->adv->id,
    ]);
});

it('UC-ESQUE-05 · lacunas do benefício pretendido com o modelo de solicitação, sem prometer resultado', function () {
    ($this->ligar)('D06', 'forte');
    ($this->ligar)('D01', 'parcial');
    J::como($this, $this->adv);

    $calc = app(LacunasDoCaso::class)->calcular($this->caso, 'Cliente Lacunas 98');
    $lacunas = collect($calc['lacunas'])->keyBy('codigo');
    expect($calc['quesitos'])->toBe(10)
        ->and($calc['completude'])->toBe(10)
        ->and($lacunas)->toHaveCount(9)
        ->and($lacunas->has('D06'))->toBeFalse()
        ->and($lacunas['D01']['situacao'])->toBe('parcial')
        ->and($lacunas['D01']['provas_parciais'])->toBe(['Laudo reumato'])
        ->and($lacunas['D02']['situacao'])->toBe('lacuna');

    $textos = $lacunas->flatMap(fn ($l) => collect($l['acoes'])->pluck('texto'))->implode("\n");
    expect($lacunas['D06'] ?? null)->toBeNull()
        ->and(collect($lacunas['D07']['acoes'])->pluck('destinatario')->all())->toContain('fisioterapeuta')
        ->and(mb_strtolower($textos))->not->toContain('garant')
        ->and(mb_strtolower($textos))->not->toContain('com certeza')
        ->and(mb_strtolower($textos))->not->toContain('vai ganhar')
        ->and($textos)->toContain('inteiramente seus');
});

it('UC-ESQUE-06 · pedido é registro e a ação some quando a prova forte chega', function () {
    ($this->ligar)('D06', 'forte');
    $url = '/juridico/escritorio/casos/'.$this->caso->id.'/lacunas/pedidos';
    $incap = app(PainelDoCaso::class)->quesitosDoBeneficio('auxilio_incapacidade')->first();

    J::como($this, $this->adv99);
    $this->post($url, ['quesito_id' => $this->pcd['D07']->id, 'destinatario' => 'paciente'])->assertNotFound();

    J::como($this, $this->adv);
    $this->post($url, ['quesito_id' => $this->pcd['D06']->id, 'destinatario' => 'paciente'])->assertSessionHasErrors('quesito_id');
    $this->post($url, ['quesito_id' => $incap->id, 'destinatario' => 'paciente'])->assertSessionHasErrors('quesito_id');
    $this->post($url, ['quesito_id' => $this->pcd['D07']->id, 'destinatario' => 'vizinho'])->assertSessionHasErrors('destinatario');
    expect(PedidoDaLacuna::query()->withoutGlobalScopes()->where('caso_id', $this->caso->id)->count())->toBe(0); // SUPERADMIN: conferência cross-tenant

    $antes = app(LacunasDoCaso::class)->calcular($this->caso, 'Cliente');
    $this->post($url, ['quesito_id' => $this->pcd['D07']->id, 'destinatario' => 'paciente'])->assertSessionHasNoErrors();
    $pedido = PedidoDaLacuna::query()->where('caso_id', $this->caso->id)->sole();
    expect($pedido->registrado_por)->toBe((int) $this->adv->id)
        ->and($pedido->texto)->toContain('D07')
        ->and(DB::table('jr_pedidos_lacuna')->where('id', $pedido->id)->value('texto'))->not->toContain('D07'); // cifrado no banco

    $depois = app(LacunasDoCaso::class)->calcular($this->caso, 'Cliente');
    expect($depois['completude_com_pedidos'])->toBeGreaterThan($antes['completude_com_pedidos'])
        ->and($depois['pedidos'][0]['atendido'])->toBeFalse()
        ->and(collect($depois['lacunas'])->firstWhere('codigo', 'D07')['pedidos'])->toBe(1);

    // A prova nova chega e é ligada forte: a ação some das lacunas e o pedido fica atendido.
    ($this->ligar)('D07', 'forte');
    $fechado = app(LacunasDoCaso::class)->calcular($this->caso, 'Cliente');
    expect(collect($fechado['lacunas'])->pluck('codigo')->all())->not->toContain('D07')
        ->and($fechado['pedidos'][0]['atendido'])->toBeTrue();
    expect(fn () => $pedido->delete())->toThrow(LogicException::class);
});
