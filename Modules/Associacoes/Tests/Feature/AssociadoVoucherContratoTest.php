<?php

declare(strict_types=1);
// @covers-us US-ASSOC-048
// Cobre UC-AMB-65..68 (Public/Membro.casos.md), UC-AMEXT-03 (Public/DaAssociacao.casos.md) e
// UC-PARAAS-04/05 (ParaOAssociado.casos.md), em Modules/Associacoes/Resources/js/Pages/Associacoes/.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ParceiroExame;
use Modules\Associacoes\Entities\Voucher;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\Associacoes\Services\VouchersDosParceiros;
use Modules\Financeiro\Contracts\CriaTituloAReceber;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Voucher dos parceiros da associação (US-ASSOC-048). Desconto sai liberado na hora; parceiro que exige
 * aprovação espera a associação; mensalidade atrasada não pede; o parceiro confere pelo QR vendo só as
 * iniciais. Tenant 98 × 99 (ADR 0358), nomes fictícios; nunca biz=4.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_vouchers')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->editor98 = $this->usuarioComPermissoes($perms, $this->t98);
    $this->leitor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes($perms, $this->t99);
    $this->a98 = voucherAssociada($this->b98, (int) $this->editor98->id, 'Maria Fictícia da Silva');
    $this->a99 = voucherAssociada($this->b99, (int) $this->editor99->id);
});

function voucherAssociada(int $biz, int $userId, ?string $nome = null, ?int $associacaoId = null): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = $associacaoId ?? (int) Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Voucher '.uniqid(), 'cidade' => 'Cidade Fixture'])->id;
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $nome ?? 'Associada Voucher '.uniqid(),
        'mobile' => '4899'.random_int(1000000, 9999999), 'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: idem.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ])->refresh();
}

function voucherParceiro(Associada $a, array $extra = []): ParceiroExame
{
    // SUPERADMIN: fixture direto no banco.
    return ParceiroExame::withoutGlobalScopes()->create($extra + [
        'business_id' => (int) $a->business_id, 'associacao_id' => (int) $a->associacao_id,
        'parceiro' => 'Clínica Fixture', 'tipo' => 'consulta', 'exame' => 'Clínica médica',
        'preco_particular' => 500, 'preco_desconto' => 400,
    ]);
}

function voucherEntrar($t, Associada $a): string
{
    $g = app(LinkDoAppDaAssociada::class)->emitir($a);
    $t->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();

    return (string) $g['token'];
}

function voucherComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user' => ['business_id' => (int) $user->business_id, 'id' => $user->id]]);
}

function voucherContar(int $biz): int
{
    // SUPERADMIN: leitura de conferência.
    return Voucher::withoutGlobalScopes()->where('business_id', $biz)->count();
}

it('UC-AMB-65 · desconto: o voucher sai liberado na hora, vale 30 dias, abre para imprimir com QR e não duplica', function () {
    $p = voucherParceiro($this->a98);
    $token = voucherEntrar($this, $this->a98);

    $r = $this->postJson("/associacoes/m/{$token}/descontos/{$p->id}/voucher")->assertOk();
    expect($r->json('voucher.situacao'))->toBe('liberado')
        ->and($r->json('voucher.valido_ate'))->toBe(now()->addDays(VouchersDosParceiros::VALIDADE_DIAS)->toDateString())
        ->and($r->json('vouchers'))->toHaveCount(1);

    // Pedir de novo devolve o mesmo, sem criar outro.
    $this->postJson("/associacoes/m/{$token}/descontos/{$p->id}/voucher")->assertOk()->assertJsonPath('voucher.id', $r->json('voucher.id'));
    expect(voucherContar($this->b98))->toBe(1);

    // SUPERADMIN: leitura de conferência.
    $v = Voucher::withoutGlobalScopes()->where('business_id', $this->b98)->firstOrFail();
    $html = $this->get("/associacoes/m/{$token}/vouchers/{$v->id}")->assertOk()->getContent();
    expect($html)->toContain(VouchersDosParceiros::formatar($v->codigo))
        ->and($html)->toContain('Clínica médica')
        ->and($html)->toContain('R$ 400,00')
        ->and($html)->toContain('/associacoes/voucher/')
        ->and(mb_strtolower($html))->not->toContain('plano de saúde')
        ->and(mb_strtolower($html))->not->toContain('cobertura');
});

it('UC-AMB-66 · parceiro que exige aprovação: o pedido espera a associação, não imprime antes, e a recusa mostra o motivo', function () {
    $p = voucherParceiro($this->a98, ['parceiro' => 'Parceiro Gratuito Fixture', 'exige_aprovacao' => true, 'preco_desconto' => 0]);
    $token = voucherEntrar($this, $this->a98);

    $r = $this->postJson("/associacoes/m/{$token}/descontos/{$p->id}/voucher")->assertOk();
    expect($r->json('voucher.situacao'))->toBe('pendente')->and($r->json('voucher.valido_ate'))->toBeNull();
    $id = (int) $r->json('voucher.id');
    $this->get("/associacoes/m/{$token}/vouchers/{$id}")->assertRedirect("/associacoes/m/{$token}/descontos");

    voucherComo($this, $this->editor98);
    $this->post("/associacoes/para-o-associado/vouchers/{$id}/recusar", [])->assertSessionHasErrors('motivo');
    $this->post("/associacoes/para-o-associado/vouchers/{$id}/recusar", ['motivo' => 'Vagas do mês esgotadas'])->assertSessionHasNoErrors();
    // Já decidido: não aprova depois.
    $this->post("/associacoes/para-o-associado/vouchers/{$id}/aprovar")->assertSessionHasErrors('voucher');

    $lista = app(VouchersDosParceiros::class)->doAssociado($this->a98);
    expect($lista[0]['situacao'])->toBe('recusado')->and($lista[0]['motivo_recusa'])->toBe('Vagas do mês esgotadas');
});

it('UC-AMB-67 · mensalidade atrasada: o voucher não sai e nada é gravado', function () {
    if (! app()->bound(CriaTituloAReceber::class)) {
        $this->markTestSkipped('Exige o Financeiro ativo (porta CriaTituloAReceber).');
    }
    // SUPERADMIN: a associação desta associada passa a cobrar mensalidade.
    Associacao::withoutGlobalScopes()->whereKey($this->a98->associacao_id)->update(['mensalidade_valor' => 30, 'mensalidade_dia' => 10]);
    voucherComo($this, $this->editor98);
    app(MensalidadesDaAssociada::class)->gerar($this->a98);
    DB::table('fin_titulos')->where('business_id', $this->b98)->where('cliente_id', $this->a98->contact_id)
        ->where('origem_chave', 'like', 'recurring:%')->update(['vencimento' => now()->subDays(40)->toDateString()]);
    expect(app(MensalidadesDaAssociada::class)->situacao($this->a98)['situacao'])->toBe('atrasada');

    $p = voucherParceiro($this->a98);
    $token = voucherEntrar($this, $this->a98);
    $r = $this->postJson("/associacoes/m/{$token}/descontos/{$p->id}/voucher")->assertStatus(422);
    expect($r->json('message'))->toContain('mensalidade está atrasada')
        ->and(voucherContar($this->b98))->toBe(0);
});

it('UC-AMB-68 · o parceiro confere pelo QR: válido, só as iniciais; código errado ou associado desligado não confere', function () {
    $p = voucherParceiro($this->a98);
    $v = app(VouchersDosParceiros::class)->pedir($this->a98, (int) $p->id);
    $url = '/associacoes/voucher/'.VouchersDosParceiros::formatar($v->codigo);

    $html = $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->getContent();
    expect($html)->toContain('Voucher válido.')
        ->and($html)->toContain('M. F. D. S.')
        ->and($html)->not->toContain('Maria Fictícia');

    $this->get('/associacoes/voucher/ZZZZZ-ZZZZZ')->assertNotFound();

    // SUPERADMIN: o associado sai da associação.
    Associada::withoutGlobalScopes()->whereKey($this->a98->id)->update(['situacao' => 'desligada']);
    $this->get($url)->assertNotFound();
});

it('UC-AMEXT-03 · o associado da 99 não pede voucher de parceiro da 98 nem abre voucher da 98 [T0]', function () {
    $p98 = voucherParceiro($this->a98);
    $v98 = app(VouchersDosParceiros::class)->pedir($this->a98, (int) $p98->id);
    $token99 = voucherEntrar($this, $this->a99);

    $this->postJson("/associacoes/m/{$token99}/descontos/{$p98->id}/voucher")->assertNotFound();
    $this->get("/associacoes/m/{$token99}/vouchers/{$v98->id}")->assertNotFound();
    expect(voucherContar($this->b99))->toBe(0)->and(voucherContar($this->b98))->toBe(1);

    // Sem o PIN, o pedido dá 403 e nada é gravado.
    $g = app(LinkDoAppDaAssociada::class)->emitir($this->a98);
    $this->postJson('/associacoes/m/'.$g['token']."/descontos/{$p98->id}/voucher")->assertStatus(403);
    expect(voucherContar($this->b98))->toBe(1);
});

it('UC-PARAAS-04 · a associação vê os pedidos pendentes e aprova; a 99 não vê nem decide o pedido da 98 [T0]', function () {
    $p = voucherParceiro($this->a98, ['exige_aprovacao' => true]);
    $v = app(VouchersDosParceiros::class)->pedir($this->a98, (int) $p->id);

    voucherComo($this, $this->editor99);
    $this->post("/associacoes/para-o-associado/vouchers/{$v->id}/aprovar")->assertNotFound();
    expect(app(VouchersDosParceiros::class)->pendentes($this->b99, [(int) $this->a99->associacao_id]))->toBe([]);

    voucherComo($this, $this->editor98);
    $pend = app(VouchersDosParceiros::class)->pendentes($this->b98, [(int) $this->a98->associacao_id]);
    expect($pend)->toHaveCount(1)->and($pend[0]['associado'])->toBe('Maria Fictícia da Silva');
    $this->post("/associacoes/para-o-associado/vouchers/{$v->id}/aprovar")->assertSessionHasNoErrors();
    $v->refresh();
    expect($v->status)->toBe(Voucher::LIBERADO)
        ->and($v->valido_ate?->toDateString())->toBe(now()->addDays(VouchersDosParceiros::VALIDADE_DIAS)->toDateString())
        ->and((int) $v->decidido_por)->toBe((int) $this->editor98->id)
        ->and(app(VouchersDosParceiros::class)->liberadosPorParceiro($this->b98, [(int) $p->id]))->toBe([(int) $p->id => 1]);
});

it('UC-PARAAS-05 · aprovar ou recusar exige associacoes.editar; o parceiro grava consulta e preço particular', function () {
    $p = voucherParceiro($this->a98, ['exige_aprovacao' => true]);
    $v = app(VouchersDosParceiros::class)->pedir($this->a98, (int) $p->id);

    voucherComo($this, $this->leitor98);
    $this->post("/associacoes/para-o-associado/vouchers/{$v->id}/aprovar")->assertForbidden();
    $this->post("/associacoes/para-o-associado/vouchers/{$v->id}/recusar", ['motivo' => 'x'])->assertForbidden();
    expect($v->refresh()->status)->toBe(Voucher::PENDENTE);

    voucherComo($this, $this->editor98);
    $this->post('/associacoes/para-o-associado/parceiros', [
        'associacao_id' => (int) $this->a98->associacao_id,
        'parceiro' => 'Complexo Fixture', 'tipo' => 'consulta', 'exame' => 'Reumatologia',
        'preco_particular' => 550, 'preco_desconto' => 450, 'exige_aprovacao' => false,
    ])->assertSessionHasNoErrors();
    $novo = ParceiroExame::query()->where('parceiro', 'Complexo Fixture')->firstOrFail();
    expect($novo->tipo)->toBe('consulta')
        ->and((float) $novo->preco_particular)->toBe(550.0)
        ->and((float) $novo->preco_desconto)->toBe(450.0)
        ->and($novo->exige_aprovacao)->toBeFalse();
    $this->post('/associacoes/para-o-associado/parceiros', ['parceiro' => 'X', 'exame' => 'Y', 'tipo' => 'plano'])->assertSessionHasErrors('tipo');
});
