<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-007
// Cobre UC-JURC-10..14 (resources/js/Pages/Juridico/CasoDoAssociado.casos.md).

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\AvisoPrazo;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\Autorizacoes;
use Modules\Juridico\Services\AvisoDePrazo;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Aviso de prazo ao associado pelo WhatsApp (US-JURIDICO-007). O envio é do Modules/Whatsapp pelo contrato do
 * núcleo; aqui um dublê grava as chamadas. Só sai com o pedido do associado, a chave ligada e o prazo marcado pelo
 * advogado; a mensagem leva a data e o que levar, nunca a descrição do prazo. Isolamento 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
final class JrAvisoWhatsappDuble implements AvisaClienteWhatsapp
{
    /** @var list<array{biz: int, contato: int, texto: string}> */
    public array $chamadas = [];

    public function avisar(int $businessId, int $contactId, string $texto): array
    {
        $this->chamadas[] = ['biz' => $businessId, 'contato' => $contactId, 'texto' => $texto];

        return ['enviado' => true, 'motivo' => null];
    }
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_avisos_prazo') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->travelTo(now()->setDate(2026, 11, 30)->setTime(10, 0));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE, LC::PACOTE]);
    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->equipe = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededTenant());
    $this->equipe99 = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededSupportClientTenant());
    $this->perfil = J::advogado($this->adv, '70001');
    $this->pac = F::paciente($this->b98, (int) $this->equipe->id);
    $this->plano = J::plano($this->b98, (int) $this->pac->id);
    J::membro($this->plano, $this->equipe);

    $this->duble = new JrAvisoWhatsappDuble();
    app()->instance(AvisaClienteWhatsapp::class, $this->duble);
    config(['juridico.avisos.ligado' => true]);
});

/** Autoriza o advogado no plano (equipe) e devolve o caso, já como o advogado. */
function jrAvisoCaso($t, bool $pediu): Caso
{
    J::como($t, $t->equipe);
    $a = app(Autorizacoes::class)->conceder(Plano::query()->findOrFail($t->plano->id), $t->perfil, ['dossie'], 'termo_assinado', 'beneficio_incapacidade', $t->equipe);
    if ($pediu) {
        $t->from('/juridico/autorizacoes')->patch("/juridico/autorizacoes/{$a->id}/avisos", ['avisos_whatsapp' => true])->assertRedirect()->assertSessionHasNoErrors();
    }
    J::como($t, $t->adv);

    return Caso::query()->where('autorizacao_id', $a->id)->firstOrFail();
}

/** Prazo processual de 04/12/2026 com 15 dias úteis (vence 27/01/2027), descrição que NÃO pode sair na mensagem. */
function jrAvisoPrazo($t, Caso $caso, array $extra = []): Prazo
{
    $t->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/prazos", array_merge([
        'tipo' => 'processual', 'descricao' => 'Réplica à contestação do INSS no processo 0001234', 'inicio' => '2026-12-04', 'dias' => 15,
    ], $extra))->assertRedirect()->assertSessionHasNoErrors();

    return Prazo::query()->where('caso_id', $caso->id)->orderByDesc('id')->firstOrFail();
}

it('UC-JURC-10 · o advogado marca avisar o associado e o que levar; sem marcar, o que levar não grava; texto longo é recusado', function () {
    $caso = jrAvisoCaso($this, false);
    $p = jrAvisoPrazo($this, $caso, ['avisar_associado' => '1', 'o_que_levar' => 'Documento com foto e laudos originais']);
    $this->assertTrue($p->avisar_associado, 'o prazo marcado deve gravar avisar_associado');
    $this->assertSame('Documento com foto e laudos originais', $p->o_que_levar, 'o que levar deve gravar como digitado');
    $this->assertSame('2027-01-27', $p->vence_em->toDateString(), 'o vencimento segue o do servidor');

    $sem = jrAvisoPrazo($this, $caso, ['o_que_levar' => 'não deveria gravar']);
    $this->assertFalse($sem->avisar_associado, 'sem marcar, o prazo não avisa');
    $this->assertNull($sem->o_que_levar, 'sem marcar, o que levar não grava');

    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/prazos", [
        'tipo' => 'processual', 'descricao' => 'X', 'inicio' => '2026-12-04', 'dias' => 5, 'avisar_associado' => '1', 'o_que_levar' => str_repeat('a', 161),
    ])->assertSessionHasErrors('o_que_levar');
});

it('UC-JURC-11 · com o pedido do associado o aviso sai pela porta única, só com data e o que levar, uma vez por marco', function () {
    $caso = jrAvisoCaso($this, true);
    $aut = Autorizacao::query()->findOrFail($caso->autorizacao_id);
    $this->assertTrue($aut->avisos_whatsapp, 'o pedido do associado deve gravar na autorização');
    $this->assertSame(1, Acesso::query()->where('autorizacao_id', $aut->id)->where('acao', 'avisos_whatsapp_pedidos')->count(), 'o pedido fica no registro de acesso');

    $this->get("/juridico/casos/{$caso->id}")->assertOk()->assertInertia(fn (AssertableInertia $pg) => $pg
        ->where('aviso_whatsapp.pediu', true)
        ->where('aviso_whatsapp.pode_registrar', false)
        ->where('aviso_whatsapp.fecho', 'Dúvidas, fale com o seu advogado.'));

    $p = jrAvisoPrazo($this, $caso, ['avisar_associado' => '1', 'o_que_levar' => 'Documento com foto e laudos originais']);

    $this->assertCount(1, $this->duble->chamadas, 'o registro do prazo manda um aviso');
    $chamada = $this->duble->chamadas[0];
    $this->assertSame($this->b98, $chamada['biz'], 'a empresa vai explícita no contrato');
    $this->assertSame((int) $this->pac->contact_id, $chamada['contato'], 'o aviso vai ao contato do associado');
    // Texto exato do protótipo prototipos/associacoes/EmpJuridicoPrazo.dc.html.
    $primeiro = explode(' ', (string) DB::table('contacts')->where('id', $this->pac->contact_id)->value('name'))[0];
    $empresa = trim((string) DB::table('business')->where('id', $this->b98)->value('name'));
    $this->assertSame(
        "Olá, {$primeiro}. Aqui é a {$empresa}. Você tem um compromisso no dia 27/01/2027. Leve: Documento com foto e laudos originais. Dúvidas, fale com o seu advogado.",
        $chamada['texto'],
        'a mensagem é o texto fixo: primeiro nome, associação, data e o que levar',
    );
    $this->assertStringNotContainsString('Réplica', $chamada['texto'], 'a descrição do prazo não sai na mensagem');
    $this->assertStringNotContainsString('0001234', $chamada['texto'], 'número de processo não sai na mensagem');
    $this->assertStringNotContainsString('INSS', $chamada['texto'], 'nada jurídico na mensagem');
    $this->assertStringNotContainsString('processual', $chamada['texto'], 'o tipo do prazo não sai na mensagem');
    $this->assertSame(1, AvisoPrazo::query()->where('prazo_id', $p->id)->where('marco', 'registro')->count(), 'o envio fica registrado por prazo e marco');

    $r = app(AvisoDePrazo::class)->avisar($p->fresh(), 'registro');
    $this->assertSame(['enviado' => false, 'motivo' => 'ja_avisado'], $r, 'o mesmo marco não avisa duas vezes');
    $this->assertCount(1, $this->duble->chamadas, 'o contrato não é chamado de novo');

    // Cancelar o pedido: grava e fica no registro.
    J::como($this, $this->equipe);
    $this->from('/juridico/autorizacoes')->patch("/juridico/autorizacoes/{$aut->id}/avisos", ['avisos_whatsapp' => false])->assertRedirect();
    $this->assertFalse($aut->fresh()->avisos_whatsapp, 'o cancelamento do pedido deve gravar');
    $this->assertSame(1, Acesso::query()->where('autorizacao_id', $aut->id)->where('acao', 'avisos_whatsapp_cancelados')->count(), 'o cancelamento fica no registro de acesso');
});

it('UC-JURC-12 · sem pedido, desligado, prazo cumprido, autorização revogada ou sem contrato: nada sai e o contrato não é chamado', function () {
    $caso = jrAvisoCaso($this, false);
    $p = jrAvisoPrazo($this, $caso, ['avisar_associado' => '1', 'o_que_levar' => 'Laudos']);
    $this->assertSame([], $this->duble->chamadas, 'sem o pedido do associado, nada sai');
    $porta = app(AvisoDePrazo::class);
    $this->assertSame('sem_pedido', $porta->avisar($p, 'vespera')['motivo'], 'sem pedido o motivo é sem_pedido');

    $aut = Autorizacao::query()->findOrFail($caso->autorizacao_id);
    J::como($this, $this->equipe);
    app(Autorizacoes::class)->pedidoDeAvisos($aut, true, $this->equipe);

    config(['juridico.avisos.ligado' => false]);
    $this->assertSame('desligado', $porta->avisar($p->fresh(), 'vespera')['motivo'], 'com a chave desligada nada sai');
    config(['juridico.avisos.ligado' => true]);

    $semMarca = Prazo::query()->create([
        'business_id' => $this->b98, 'caso_id' => $caso->id, 'tipo' => 'administrativo', 'descricao' => 'Sem aviso', 'inicio' => '2026-12-02',
        'dias' => 30, 'contagem' => 'corridos', 'vence_em' => '2027-01-04', 'created_by' => (int) $this->adv->id,
    ]);
    $this->assertSame('prazo_sem_aviso', $porta->avisar($semMarca, 'vespera')['motivo'], 'prazo não marcado pelo advogado não avisa');

    app()->offsetUnset(AvisaClienteWhatsapp::class);
    $this->assertSame('whatsapp_indisponivel', $porta->avisar($p->fresh(), 'vespera')['motivo'], 'sem o contrato ligado nada sai');
    app()->instance(AvisaClienteWhatsapp::class, $this->duble);

    $p->forceFill(['cumprido_em' => now(), 'cumprido_por' => (int) $this->adv->id])->save();
    $this->assertSame('prazo_cumprido', $porta->avisar($p->fresh(), 'vespera')['motivo'], 'prazo cumprido não avisa');

    J::como($this, $this->adv);
    $outro = jrAvisoPrazo($this, $caso, ['avisar_associado' => '1']);
    $this->assertCount(1, $this->duble->chamadas, 'com pedido e chave, o registro do outro prazo avisou uma vez');
    $this->assertStringNotContainsString('Leve:', $this->duble->chamadas[0]['texto'], 'sem o que levar, a linha "Leve:" não entra');
    app(Autorizacoes::class)->revogar($aut->fresh(), $this->equipe, 'teste');
    $this->assertSame('sem_autorizacao', $porta->avisar($outro->fresh(), 'vespera')['motivo'], 'autorização revogada não avisa');
    $this->assertCount(1, $this->duble->chamadas, 'nenhum caminho barrado chamou o contrato');
});

it('UC-JURC-13 · a véspera sai pelo comando juridico:avisar-prazos, uma vez só, e só para o prazo de amanhã', function () {
    $caso = jrAvisoCaso($this, true);
    $p = jrAvisoPrazo($this, $caso, ['avisar_associado' => '1', 'o_que_levar' => 'Exames recentes']);
    jrAvisoPrazo($this, $caso, ['avisar_associado' => '1', 'inicio' => '2026-12-02', 'dias' => 3]); // vence em outra data
    $this->assertCount(2, $this->duble->chamadas, 'os dois registros avisaram');

    $this->artisan('juridico:avisar-prazos', ['--data' => '2027-01-26'])->assertExitCode(0);
    $this->assertCount(3, $this->duble->chamadas, 'na véspera sai um aviso, só do prazo de 27/01/2027');
    $vespera = $this->duble->chamadas[2];
    $this->assertStringContainsString('Você tem um compromisso no dia 27/01/2027.', $vespera['texto'], 'o lembrete da véspera traz a data');
    $this->assertStringContainsString('Leve: Exames recentes.', $vespera['texto'], 'o lembrete da véspera traz o que levar');
    $this->assertStringNotContainsString('Réplica', $vespera['texto'], 'a descrição do prazo não sai na véspera');
    $this->assertSame(1, AvisoPrazo::query()->where('prazo_id', $p->id)->where('marco', 'vespera')->count(), 'a véspera fica registrada');

    $this->artisan('juridico:avisar-prazos', ['--data' => '2027-01-26'])->assertExitCode(0);
    $this->assertCount(3, $this->duble->chamadas, 'rodar de novo não repete a véspera');
});

it('UC-JURC-14 · isolamento 98 × 99: a 99 não registra pedido na autorização da 98 e o comando por empresa não avisa a outra', function () {
    $caso = jrAvisoCaso($this, false);
    J::como($this, $this->equipe99);
    $this->patch("/juridico/autorizacoes/{$caso->autorizacao_id}/avisos", ['avisos_whatsapp' => true])->assertNotFound();
    // SUPERADMIN: prova de que nada mudou na 98.
    $this->assertFalse((bool) Autorizacao::withoutGlobalScopes()->whereKey($caso->autorizacao_id)->value('avisos_whatsapp'), 'a 99 não muda autorização da 98');

    J::como($this, $this->equipe);
    app(Autorizacoes::class)->pedidoDeAvisos(Autorizacao::query()->findOrFail($caso->autorizacao_id), true, $this->equipe);
    J::como($this, $this->adv);
    config(['juridico.avisos.ligado' => false]); // o registro não avisa; só a véspera pelo comando
    jrAvisoPrazo($this, $caso, ['avisar_associado' => '1']);
    config(['juridico.avisos.ligado' => true]);

    $this->artisan('juridico:avisar-prazos', ['--data' => '2027-01-26', '--business' => $this->b99])->assertExitCode(0);
    $this->assertSame([], $this->duble->chamadas, 'rodar para a 99 não avisa prazo da 98');

    $this->artisan('juridico:avisar-prazos', ['--data' => '2027-01-26', '--business' => $this->b98])->assertExitCode(0);
    $this->assertCount(1, $this->duble->chamadas, 'rodar para a 98 avisa o prazo dela');
    $this->assertSame($this->b98, $this->duble->chamadas[0]['biz'], 'o contrato recebe a empresa do prazo');
});
