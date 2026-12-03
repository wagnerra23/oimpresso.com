<?php

declare(strict_types=1);
// @covers-us US-DIREITOS-006
// @covers-us US-DIREITOS-007
// Cobre UC-DRD-03..06 (resources/js/Pages/Direitos/Dossie.casos.md) e UC-DR-03 (Index.casos.md).

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Direitos\Entities\Evento;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\DireitosAcesso as DR;
use Modules\Direitos\Tests\Support\DireitosFixtures as D;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Pedidos, prazos e avisos pelo WhatsApp (US-DIREITOS-006/007). O envio é do Modules/Whatsapp pelo contrato
 * AvisaClienteWhatsapp; aqui ele é SEMPRE um dublê que grava as chamadas — nenhum envio real em teste.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('dr_pedidos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Direitos, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    D::pacotes($this, [DR::PACOTE, LC::PACOTE]);
    $this->as = $this->usuarioComPermissoes([DR::PERMISSAO], $this->seededTenant());
    $this->as99 = $this->usuarioComPermissoes([DR::PERMISSAO], $this->seededSupportClientTenant());
    $this->pac = F::paciente($this->b98, (int) $this->as->id);
    $this->pac99 = F::paciente($this->b99, (int) $this->as99->id);
    $this->plano = D::plano($this->b98, (int) $this->pac->id);
    $this->plano99 = D::plano($this->b99, (int) $this->pac99->id);
    D::membro($this->plano, $this->as, 'assistente_social');
    D::membro($this->plano99, $this->as99, 'assistente_social');

    // Dublê do contrato: grava (business, contato, texto) e responde "aceito para envio".
    $this->enviados = new ArrayObject();
    $enviados = $this->enviados;
    app()->instance(AvisaClienteWhatsapp::class, new class($enviados) implements AvisaClienteWhatsapp {
        public function __construct(private ArrayObject $log) {}

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->log->append(compact('businessId', 'contactId', 'texto'));

            return ['enviado' => true, 'motivo' => null];
        }
    });
});

/** Abre um pedido pela tela e devolve o model. */
function drPAbrir($t, string $tipo, bool $avisar = true): Pedido
{
    $t->post("/meus-direitos/planos/{$t->plano->id}/pedidos", ['tipo' => $tipo, 'avisar_whatsapp' => $avisar])->assertRedirect()->assertSessionHasNoErrors();

    return Pedido::query()->latest('id')->firstOrFail();
}

function drPMudar($t, Pedido $p, array $dados)
{
    return $t->from("/meus-direitos/planos/{$t->plano->id}")->post("/meus-direitos/pedidos/{$p->id}/situacao", $dados);
}

it('UC-DRD-03 · abrir pedido grava "preparando" com o órgão do tipo e o evento; a situação só anda pelo caminho previsto', function () {
    D::como($this, $this->as);
    $p = drPAbrir($this, 'bpc');
    expect($p->situacao)->toBe('preparando')->and($p->orgao)->toBe('INSS')->and((int) $p->paciente_id)->toBe((int) $this->pac->id)
        ->and(Evento::query()->where('pedido_id', $p->id)->pluck('situacao')->all())->toBe(['preparando']);

    // Pular etapa: preparando → decidido é recusado.
    drPMudar($this, $p, ['situacao' => 'decidido', 'resultado' => 'deferido', 'decidido_em' => now()->toDateString()])->assertSessionHasErrors('situacao');
    // Protocolo é obrigatório para "protocolado"; data no futuro também é recusada.
    drPMudar($this, $p, ['situacao' => 'protocolado', 'protocolo' => '', 'protocolado_em' => now()->toDateString()])->assertSessionHasErrors('protocolo');
    drPMudar($this, $p, ['situacao' => 'protocolado', 'protocolo' => '123', 'protocolado_em' => now()->addDay()->toDateString()])->assertSessionHasErrors('protocolado_em');
    drPMudar($this, $p, ['situacao' => 'protocolado', 'protocolo' => '2026-000123', 'protocolado_em' => now()->toDateString()])->assertSessionHasNoErrors();
    expect($p->fresh()->situacao)->toBe('protocolado')->and($p->fresh()->protocolo)->toBe('2026-000123');
    // Tipo fora do catálogo.
    $this->from("/meus-direitos/planos/{$this->plano->id}")->post("/meus-direitos/planos/{$this->plano->id}/pedidos", ['tipo' => 'peticao'])->assertSessionHasErrors('tipo');
    expect($this->enviados)->toHaveCount(0);
});

it('UC-DRD-04 · perícia marcada avisa pelo WhatsApp com data, local e o que levar, para o contato do paciente', function () {
    D::como($this, $this->as);
    $p = drPAbrir($this, 'aposentadoria_pcd');
    drPMudar($this, $p, ['situacao' => 'protocolado', 'protocolo' => 'P1', 'protocolado_em' => now()->toDateString()]);
    $quando = now()->addDays(10)->setTime(9, 30);
    drPMudar($this, $p, ['situacao' => 'pericia_marcada', 'pericia_em' => $quando->format('Y-m-d H:i'), 'pericia_local' => 'APS Tubarão'])->assertSessionHasNoErrors();

    expect($this->enviados)->toHaveCount(1);
    $msg = $this->enviados[0];
    expect($msg['businessId'])->toBe($this->b98)
        ->and($msg['contactId'])->toBe((int) $this->pac->contact_id)
        ->and($msg['texto'])->toContain($quando->format('d/m/Y'))->toContain('09:30')->toContain('APS Tubarão')->toContain('Leve documento com foto')
        ->and($msg['texto'])->toContain('não substitui orientação jurídica')
        ->and($msg['texto'])->not->toMatch('/R\$\s?\d/');
    $aviso = Evento::query()->where('pedido_id', $p->id)->where('tipo', 'aviso')->firstOrFail();
    expect($aviso->detalhe['enviado'])->toBeTrue();

    // A lista mostra a perícia nos próximos prazos.
    $this->get('/meus-direitos')->assertInertia(fn (AssertableInertia $pg) => $pg->where('prazos.0.pedido_id', (int) $p->id)->where('prazos.0.o_que', 'Perícia'));
});

it('UC-DRD-05 · indeferido no INSS: prazo de recurso de 30 dias, aviso com advogado/Defensoria e recurso liberado; deferido não recorre', function () {
    D::como($this, $this->as);
    $p = drPAbrir($this, 'bpc');
    drPMudar($this, $p, ['situacao' => 'protocolado', 'protocolo' => 'P2', 'protocolado_em' => now()->subDays(20)->toDateString()]);
    $decisao = now()->subDays(2)->startOfDay();
    drPMudar($this, $p, ['situacao' => 'decidido', 'resultado' => 'indeferido', 'decidido_em' => $decisao->toDateString()])->assertSessionHasNoErrors();
    $p->refresh();
    expect($p->prazo_recurso_ate->toDateString())->toBe($decisao->copy()->addDays(30)->toDateString());
    $texto = $this->enviados[0]['texto'];
    expect($texto)->toContain('negado')->toContain($p->prazo_recurso_ate->format('d/m/Y'))->toContain('confira a data na carta')
        ->toContain('advogado')->toContain('Defensoria Pública');
    $this->get('/meus-direitos')->assertInertia(fn (AssertableInertia $pg) => $pg->where('prazos.0.o_que', 'Prazo de recurso'));

    drPMudar($this, $p, ['situacao' => 'recurso', 'protocolo' => 'R1'])->assertSessionHasNoErrors();
    expect($p->fresh()->situacao)->toBe('recurso')->and($p->fresh()->prazo_recurso_ate)->toBeNull();

    // Deferido: sem prazo e sem recurso.
    $q = drPAbrir($this, 'cipf');
    drPMudar($this, $q, ['situacao' => 'protocolado', 'protocolo' => 'F1', 'protocolado_em' => now()->toDateString()]);
    drPMudar($this, $q, ['situacao' => 'decidido', 'resultado' => 'deferido', 'decidido_em' => now()->toDateString()])->assertSessionHasNoErrors();
    expect($q->fresh()->prazo_recurso_ate)->toBeNull();
    drPMudar($this, $q, ['situacao' => 'recurso'])->assertSessionHasErrors('situacao');
    // Órgão sem prazo cadastrado (FCEE) não ganha data, mesmo indeferido.
    expect(app(\Modules\Direitos\Services\AcompanhamentoDePedido::class)->prazoRecurso('FCEE', now()))->toBeNull();
});

it('UC-DRD-06 · sem pedido de aviso nada sai; sem o Whatsapp ligado o evento registra o motivo', function () {
    D::como($this, $this->as);
    $p = drPAbrir($this, 'beneficio_incapacidade', false);
    drPMudar($this, $p, ['situacao' => 'protocolado', 'protocolo' => 'P3', 'protocolado_em' => now()->toDateString()]);
    drPMudar($this, $p, ['situacao' => 'pericia_marcada', 'pericia_em' => now()->addDays(5)->format('Y-m-d H:i')]);
    expect($this->enviados)->toHaveCount(0)
        ->and(Evento::query()->where('pedido_id', $p->id)->where('tipo', 'aviso')->count())->toBe(0);

    app()->forgetInstance(AvisaClienteWhatsapp::class);
    app()->offsetUnset(AvisaClienteWhatsapp::class);
    $q = drPAbrir($this, 'beneficio_incapacidade', true);
    drPMudar($this, $q, ['situacao' => 'protocolado', 'protocolo' => 'P4', 'protocolado_em' => now()->toDateString()]);
    drPMudar($this, $q, ['situacao' => 'pericia_marcada', 'pericia_em' => now()->addDays(5)->format('Y-m-d H:i')])->assertSessionHasNoErrors();
    $aviso = Evento::query()->where('pedido_id', $q->id)->where('tipo', 'aviso')->firstOrFail();
    expect($aviso->detalhe)->toMatchArray(['enviado' => false, 'motivo' => 'whatsapp_indisponivel'])
        ->and($this->enviados)->toHaveCount(0);
});

it('UC-DR-03 · pedido de outra empresa ou de plano fora do alcance → 404, nada muda', function () {
    // SUPERADMIN: pedido no plano da 99.
    $p99 = Pedido::withoutGlobalScopes()->create(['business_id' => $this->b99, 'plano_id' => $this->plano99->id, 'paciente_id' => $this->pac99->id, 'tipo' => 'bpc', 'created_by' => $this->as99->id]);
    D::como($this, $this->as);
    $this->post("/meus-direitos/pedidos/{$p99->id}/situacao", ['situacao' => 'protocolado', 'protocolo' => 'X', 'protocolado_em' => now()->toDateString()])->assertNotFound();
    $this->post("/meus-direitos/planos/{$this->plano99->id}/pedidos", ['tipo' => 'bpc'])->assertNotFound();
    expect(Pedido::withoutGlobalScopes()->find($p99->id)->situacao)->toBe('preparando'); // SUPERADMIN: confere que nada mudou.
});
