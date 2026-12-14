<?php

declare(strict_types=1);
// @covers-us US-DIREITOS-008
// Cobre UC-DRD-07 e UC-DRD-08 (resources/js/Pages/Direitos/Dossie.casos.md).

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Direitos\Entities\Evento;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\AcompanhamentoDePedido;
use Modules\Direitos\Services\DireitosAcesso as DR;
use Modules\Direitos\Tests\Support\DireitosFixtures as D;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lembretes agendados de perícia e de prazo de recurso (US-DIREITOS-008), pelo comando `direitos:lembretes`.
 * O WhatsApp é SEMPRE um dublê que grava as chamadas — nenhum envio real em teste. O comando roda sem usuário
 * logado, como no cron. ⚠️ SKIP em SQLite: leia assertions.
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

/** Pedido com perícia marcada para o dia dado, pelo serviço (sem tela, como o cron enxerga). */
function drLPericia($t, $plano, $user, \Illuminate\Support\Carbon $quando, bool $avisar = true): Pedido
{
    $svc = app(AcompanhamentoDePedido::class);
    $p = $svc->criar($plano, $user, ['tipo' => 'beneficio_incapacidade', 'avisar_whatsapp' => $avisar]);
    $svc->mudar($p, $user, 'protocolado', ['protocolo' => 'L-'.$p->id, 'protocolado_em' => now()->subDays(30)->toDateString()]);
    $svc->mudar($p->fresh(), $user, 'pericia_marcada', ['pericia_em' => $quando->format('Y-m-d H:i'), 'pericia_local' => 'APS Tubarão']);

    // SUPERADMIN: relê na empresa do próprio pedido.
    return Pedido::withoutGlobalScopes()->findOrFail($p->id);
}

/** Avisos de lembrete (chave) registrados no pedido. @return list<string> */
function drLChaves(Pedido $p): array
{
    // SUPERADMIN: lê o histórico na empresa do próprio pedido.
    return Evento::withoutGlobalScopes()->where('business_id', $p->business_id)->where('pedido_id', $p->id)->where('tipo', 'aviso')->get()
        ->map(fn (Evento $e) => $e->detalhe['lembrete'] ?? null)->filter()->values()->all();
}

it('UC-DRD-07 · 2 dias antes da perícia sai um lembrete pelo WhatsApp, uma vez só; perícia em outro dia não', function () {
    $hoje = now()->startOfDay();
    $p = drLPericia($this, $this->plano, $this->as, $hoje->copy()->addDays(2)->setTime(9, 30));
    $longe = drLPericia($this, $this->plano, $this->as, $hoje->copy()->addDays(6)->setTime(9, 30));
    $antes = count($this->enviados);

    $this->artisan('direitos:lembretes', ['--data' => $hoje->toDateString()])->assertSuccessful();

    $novos = array_slice($this->enviados->getArrayCopy(), $antes);
    expect($novos)->toHaveCount(1)
        ->and($novos[0]['businessId'])->toBe($this->b98)
        ->and($novos[0]['contactId'])->toBe((int) $this->pac->contact_id)
        ->and($novos[0]['texto'])->toContain('Lembrete')->toContain('faltam 2 dias')->toContain($p->pericia_em->format('d/m/Y'))
        ->toContain('09:30')->toContain('APS Tubarão')->toContain('não substitui orientação jurídica')
        ->and(drLChaves($p))->toBe(['pericia:'.$p->pericia_em->toDateString()])
        ->and(drLChaves($longe))->toBe([]);

    // Rodar de novo no mesmo dia não repete.
    $this->artisan('direitos:lembretes', ['--data' => $hoje->toDateString()])->assertSuccessful();
    expect(count($this->enviados))->toBe($antes + 1)->and(drLChaves($p))->toHaveCount(1);
});

it('UC-DRD-08 · 5 dias antes do fim do prazo de recurso sai o lembrete com advogado/Defensoria; --simular não manda nem registra', function () {
    $svc = app(AcompanhamentoDePedido::class);
    $p = $svc->criar($this->plano, $this->as, ['tipo' => 'bpc', 'avisar_whatsapp' => true]);
    $svc->mudar($p, $this->as, 'protocolado', ['protocolo' => 'R-'.$p->id, 'protocolado_em' => now()->subDays(60)->toDateString()]);
    // INSS: prazo = decisão + 30 dias. Decidido há 25 dias → faltam 5.
    $svc->mudar($p->fresh(), $this->as, 'decidido', ['resultado' => 'indeferido', 'decidido_em' => now()->subDays(25)->toDateString()]);
    $p = Pedido::withoutGlobalScopes()->findOrFail($p->id); // SUPERADMIN: relê na empresa do pedido.
    expect($p->prazo_recurso_ate->toDateString())->toBe(now()->addDays(5)->toDateString());
    $antes = count($this->enviados);

    $this->artisan('direitos:lembretes', ['--simular' => true])->assertSuccessful();
    expect(count($this->enviados))->toBe($antes)->and(drLChaves($p))->toBe([]);

    $this->artisan('direitos:lembretes')->assertSuccessful();
    $novos = array_slice($this->enviados->getArrayCopy(), $antes);
    expect($novos)->toHaveCount(1)
        ->and($novos[0]['texto'])->toContain('faltam 5 dias')->toContain('prazo de recurso')->toContain($p->prazo_recurso_ate->format('d/m/Y'))
        ->toContain('confira a data na carta de decisão')->toContain('advogado')->toContain('Defensoria Pública')
        ->and($novos[0]['texto'])->not->toMatch('/R\$\s?\d/')
        ->and(drLChaves($p))->toBe(['recurso:'.$p->prazo_recurso_ate->toDateString()]);
});

it('UC-DRD-07 · sem pedido de aviso não há lembrete; cada empresa recebe só o seu; empresa sem o pacote fica de fora', function () {
    $hoje = now()->startOfDay();
    $calado = drLPericia($this, $this->plano, $this->as, $hoje->copy()->addDays(2)->setTime(8, 0), false);
    $p99 = drLPericia($this, $this->plano99, $this->as99, $hoje->copy()->addDays(2)->setTime(14, 0));
    $antes = count($this->enviados);

    $this->artisan('direitos:lembretes', ['--data' => $hoje->toDateString()])->assertSuccessful();
    $novos = array_slice($this->enviados->getArrayCopy(), $antes);
    expect(drLChaves($calado))->toBe([])
        ->and(collect($novos)->where('businessId', $this->b98)->count())->toBe(0)
        ->and(collect($novos)->where('businessId', $this->b99)->pluck('contactId')->all())->toBe([(int) $this->pac99->contact_id]);

    // Sem o pacote do Direitos na 99, o lembrete da 99 não sai.
    $outro = drLPericia($this, $this->plano99, $this->as99, $hoje->copy()->addDays(2)->setTime(15, 0));
    D::pacotes($this, [LC::PACOTE]);
    $antes = count($this->enviados);
    $this->artisan('direitos:lembretes', ['--data' => $hoje->toDateString()])->assertSuccessful();
    expect(count($this->enviados))->toBe($antes)->and(drLChaves($outro))->toBe([])->and(drLChaves($p99))->toHaveCount(1);
});
