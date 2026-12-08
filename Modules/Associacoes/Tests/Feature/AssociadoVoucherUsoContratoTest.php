<?php

declare(strict_types=1);
// @covers-us US-ASSOC-049
// Cobre UC-AMB-69/70 (Public/Membro.casos.md), UC-AMEXT-04 (Public/DaAssociacao.casos.md) e
// UC-PARAAS-06 (ParaOAssociado.casos.md), em Modules/Associacoes/Resources/js/Pages/Associacoes/.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ParceiroExame;
use Modules\Associacoes\Entities\Voucher;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\VouchersDosParceiros;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O parceiro marca o voucher como usado (US-ASSOC-049), sem login, com o código de uso de 6 números
 * que só o associado tem. Voucher usado não vale de novo; o associado vê "Usado"; a associação conta
 * os usados por parceiro. Tenant 98 × 99 (ADR 0358), nomes fictícios; nunca biz=4.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_vouchers', 'codigo_uso')) {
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

    $this->editor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t99);
    $this->a98 = usoAssociada($this->b98, (int) $this->editor98->id, 'Maria Fictícia da Silva');
    $this->a99 = usoAssociada($this->b99, (int) $this->editor99->id);
});

function usoAssociada(int $biz, int $userId, ?string $nome = null): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = (int) Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Uso '.uniqid(), 'cidade' => 'Cidade Fixture'])->id;
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $nome ?? 'Associada Uso '.uniqid(),
        'mobile' => '4899'.random_int(1000000, 9999999), 'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: idem.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ])->refresh();
}

function usoVoucher(Associada $a, array $extra = []): Voucher
{
    // SUPERADMIN: fixture direto no banco.
    $p = ParceiroExame::withoutGlobalScopes()->create($extra + [
        'business_id' => (int) $a->business_id, 'associacao_id' => (int) $a->associacao_id,
        'parceiro' => 'Clínica Fixture Uso', 'tipo' => 'consulta', 'exame' => 'Clínica médica',
        'preco_particular' => 500, 'preco_desconto' => 400,
    ]);

    return app(VouchersDosParceiros::class)->pedir($a, (int) $p->id);
}

function usoUrl(Voucher $v): string
{
    return '/associacoes/voucher/'.VouchersDosParceiros::formatar($v->codigo);
}

function usoOutroCodigo(string $certo): string
{
    return $certo === '000000' ? '111111' : '000000';
}

it('UC-AMB-69 · o associado vê o código de uso no voucher liberado e, depois do atendimento, vê "usado"', function () {
    $v = usoVoucher($this->a98);
    expect($v->codigo_uso)->toMatch('/^\d{6}$/');

    $antes = app(VouchersDosParceiros::class)->doAssociado($this->a98)[0];
    expect($antes['situacao'])->toBe('liberado')->and($antes['codigo_uso'])->toBe($v->codigo_uso);

    $this->post(usoUrl($v).'/usar', ['codigo_uso' => $v->codigo_uso])->assertOk();

    $depois = app(VouchersDosParceiros::class)->doAssociado($this->a98)[0];
    expect($depois['situacao'])->toBe('usado')
        ->and($depois['usado_em'])->toBe(now()->toDateString())
        ->and($depois['codigo_uso'])->toBeNull();

    // Pedir de novo depois do uso gera outro voucher (o usado não é devolvido como "em aberto").
    $novo = app(VouchersDosParceiros::class)->pedir($this->a98, (int) $v->parceiro_exame_id);
    expect((int) $novo->id)->not->toBe((int) $v->id)->and($novo->status)->toBe(Voucher::LIBERADO);
});

it('UC-AMB-70 · o parceiro marca o uso pelo QR: código errado não usa, certo usa uma vez só, e 10 erros travam', function () {
    $v = usoVoucher($this->a98);

    $html = $this->get(usoUrl($v))->assertOk()->getContent();
    expect($html)->toContain('Marcar como usado')->and($html)->not->toContain($v->codigo_uso);

    $errado = $this->post(usoUrl($v).'/usar', ['codigo_uso' => usoOutroCodigo($v->codigo_uso)])->assertStatus(422)->getContent();
    expect($errado)->toContain('Código de uso não confere')
        ->and($v->refresh()->status)->toBe(Voucher::LIBERADO)
        ->and($v->tentativas_uso)->toBe(1);

    $certo = $this->post(usoUrl($v).'/usar', ['codigo_uso' => $v->codigo_uso])->assertOk()->getContent();
    expect($certo)->toContain('Uso registrado')->and($certo)->toContain('Voucher já usado em '.now()->format('d/m/Y'))
        ->and($certo)->not->toContain('Marcar como usado')
        ->and($v->refresh()->status)->toBe(Voucher::USADO);

    // De novo, mesmo com o código certo: não usa outra vez.
    expect($this->post(usoUrl($v).'/usar', ['codigo_uso' => $v->codigo_uso])->assertStatus(422)->getContent())
        ->toContain('já foi usado');

    // Outro voucher: 10 códigos errados travam, e aí nem o certo marca pela página.
    $w = usoVoucher($this->a98, ['parceiro' => 'Laboratório Fixture Uso', 'tipo' => 'exame', 'exame' => 'Hemograma']);
    $svc = app(VouchersDosParceiros::class);
    for ($i = 0; $i < VouchersDosParceiros::MAX_TENTATIVAS; $i++) {
        try {
            $svc->marcarUsado($w->codigo, usoOutroCodigo($w->codigo_uso));
        } catch (InvalidArgumentException) {
        }
    }
    expect(fn () => $svc->marcarUsado($w->codigo, $w->codigo_uso))->toThrow(InvalidArgumentException::class, 'Muitas tentativas')
        ->and($w->refresh()->status)->toBe(Voucher::LIBERADO)
        ->and($this->get(usoUrl($w))->getContent())->not->toContain('Marcar como usado');
});

it('UC-AMEXT-04 · o código de uso de um voucher da 99 não marca o voucher da 98, e marcar na 98 não toca a 99 [T0]', function () {
    $v98 = usoVoucher($this->a98);
    $v99 = usoVoucher($this->a99);

    if ($v99->codigo_uso !== $v98->codigo_uso) {
        $this->post(usoUrl($v98).'/usar', ['codigo_uso' => $v99->codigo_uso])->assertStatus(422);
        expect($v98->refresh()->status)->toBe(Voucher::LIBERADO);
    }

    $this->post(usoUrl($v98).'/usar', ['codigo_uso' => $v98->codigo_uso])->assertOk();
    expect($v98->refresh()->status)->toBe(Voucher::USADO)
        ->and($v99->refresh()->status)->toBe(Voucher::LIBERADO)
        ->and($v99->tentativas_uso)->toBe(0);
});

it('UC-PARAAS-06 · a associação conta liberados e usados por parceiro, e a 99 não conta os da 98 [T0]', function () {
    $v = usoVoucher($this->a98);
    $svc = app(VouchersDosParceiros::class);
    $p = (int) $v->parceiro_exame_id;
    expect($svc->usadosPorParceiro($this->b98, [$p]))->toBe([]);

    $svc->marcarUsado($v->codigo, (string) $v->codigo_uso);

    expect($svc->usadosPorParceiro($this->b98, [$p]))->toBe([$p => 1])
        ->and($svc->liberadosPorParceiro($this->b98, [$p]))->toBe([$p => 1])
        ->and($svc->usadosPorParceiro($this->b99, [$p]))->toBe([]);
});
