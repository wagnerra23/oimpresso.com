<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Financeiro\Jobs\ReguaCobrancaJob;
use Modules\Financeiro\Services\ReguaCobrancaConfig;

uses(Tests\TestCase::class);

/**
 * P-259 · parcela migrada vencida há mais de 30 dias no corte entra marcada para revisão do dono.
 * Contrato: resources/js/Pages/Financeiro/Unificado/Index.casos.md (pedido P-259); estudo
 * memory/research/clientes-legacy-officeimpresso/06-sabor-brasil/04-casos-de-uso.md §4.
 *
 * Tenant 98 (ADR 0358) e, como outra empresa, o cliente fictício 99 (nunca o 4). Corte fixo em
 * 2031-03-20; tudo dentro de transação desfeita no fim (`fin_titulos` não aceita delete).
 * A marca não muda valor, vencimento nem status: os asserts conferem isso também.
 */

const REVISAO_CORTE = '2031-03-20';

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Revisão de parcela migrada usa schema MySQL do Financeiro.');
    }
    if (! Schema::hasColumn('fin_titulos', 'revisar_migrado_at') || ! Schema::hasTable('fin_titulo_lembretes')) {
        $this->markTestSkipped('Colunas de revisão ou fin_titulo_lembretes ausentes — rode migrate.');
    }

    DB::beginTransaction();
    Mail::fake();

    $this->bizA = (int) $this->seededTenant()->id;
    $this->bizB = (int) $this->seededSupportClientTenant()->id;
    $this->ownerA = (int) DB::table('business')->where('id', $this->bizA)->value('owner_id');
    $this->ownerB = (int) DB::table('business')->where('id', $this->bizB)->value('owner_id');
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function revisaoTitulo(int $biz, int $owner, string $vencimento, array $over = []): int
{
    return DB::table('fin_titulos')->insertGetId(array_merge([
        'business_id' => $biz, 'numero' => 'RV'.substr(uniqid(), -10), 'tipo' => 'receber',
        'status' => 'aberto', 'valor_total' => 100, 'valor_aberto' => 100, 'moeda' => 'BRL',
        'emissao' => $vencimento, 'vencimento' => $vencimento, 'competencia_mes' => substr($vencimento, 0, 7),
        'origem' => 'manual', 'legacy_id' => 'LEG'.substr(uniqid(), -8),
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now(),
    ], $over));
}

function revisaoDiasAntes(int $dias): string
{
    return Carbon::parse(REVISAO_CORTE)->subDays($dias)->toDateString();
}

function revisaoMarcar(int $biz, bool $aplicar = true): void
{
    $args = ['--business' => $biz, '--corte' => REVISAO_CORTE, '--dias' => 30];
    if ($aplicar) {
        $args['--aplicar'] = true;
    }
    Artisan::call('financeiro:marcar-revisao-migrado', $args);
}

function revisaoMarcado(int $id): bool
{
    return DB::table('fin_titulos')->where('id', $id)->value('revisar_migrado_at') !== null;
}

it('P-259 · marca a vencida há 31 dias no corte; a de 30 e a de 29 não', function () {
    $v31 = revisaoTitulo($this->bizA, $this->ownerA, revisaoDiasAntes(31));
    $v30 = revisaoTitulo($this->bizA, $this->ownerA, revisaoDiasAntes(30));
    $v29 = revisaoTitulo($this->bizA, $this->ownerA, revisaoDiasAntes(29));

    revisaoMarcar($this->bizA);

    expect(revisaoMarcado($v31))->toBeTrue();
    expect(revisaoMarcado($v30))->toBeFalse();
    expect(revisaoMarcado($v29))->toBeFalse();

    $linha = DB::table('fin_titulos')->where('id', $v31)->first(['status', 'valor_aberto', 'vencimento']);
    expect($linha->status)->toBe('aberto');
    expect((float) $linha->valor_aberto)->toBe(100.0);
    expect((string) $linha->vencimento)->toStartWith(revisaoDiasAntes(31));
});

it('P-259 · só marca parcela a receber, em aberto e migrada; quitada, a pagar e lançamento novo ficam fora', function () {
    $antiga = revisaoDiasAntes(200);
    $quitada = revisaoTitulo($this->bizA, $this->ownerA, $antiga, ['status' => 'quitado', 'valor_aberto' => 0]);
    $pagar = revisaoTitulo($this->bizA, $this->ownerA, $antiga, ['tipo' => 'pagar']);
    $semLegado = revisaoTitulo($this->bizA, $this->ownerA, $antiga, ['legacy_id' => null]);
    $parcial = revisaoTitulo($this->bizA, $this->ownerA, $antiga, ['status' => 'parcial', 'valor_aberto' => 40]);

    revisaoMarcar($this->bizA);

    expect(revisaoMarcado($quitada))->toBeFalse();
    expect(revisaoMarcado($pagar))->toBeFalse();
    expect(revisaoMarcado($semLegado))->toBeFalse();
    expect(revisaoMarcado($parcial))->toBeTrue();
});

it('P-259 · sem --aplicar só conta, e o comando de uma empresa não marca a outra', function () {
    $a = revisaoTitulo($this->bizA, $this->ownerA, revisaoDiasAntes(120));
    $b = revisaoTitulo($this->bizB, $this->ownerB, revisaoDiasAntes(120));

    revisaoMarcar($this->bizA, aplicar: false);
    expect(revisaoMarcado($a))->toBeFalse();

    revisaoMarcar($this->bizA);
    expect(revisaoMarcado($a))->toBeTrue();
    expect(revisaoMarcado($b))->toBeFalse();
});

it('P-259 · a régua não cobra a marcada no dia da etapa; a sem marca na mesma data é cobrada', function () {
    app(ReguaCobrancaConfig::class)->definir($this->bizA, true);
    $hoje = Carbon::parse(REVISAO_CORTE)->addDays(30)->toDateString();
    $vencimento = Carbon::parse($hoje)->subDays(5)->toDateString(); // D+5 é etapa da régua padrão

    $marcada = revisaoTitulo($this->bizA, $this->ownerA, $vencimento, ['revisar_migrado_at' => now()]);
    $controle = revisaoTitulo($this->bizA, $this->ownerA, $vencimento);

    (new ReguaCobrancaJob($this->bizA, $hoje))->handle(app(ReguaCobrancaConfig::class));

    expect(DB::table('fin_titulo_lembretes')->where('titulo_id', $marcada)->count())->toBe(0);
    expect(DB::table('fin_titulo_lembretes')->where('titulo_id', $controle)->count())->toBe(1);
});

it('P-259 · o filtro "a revisar" lista só as marcadas sem decisão da própria empresa', function () {
    $user = $this->usuarioComPermissoes(['financeiro.dashboard.view']);
    $marcada = revisaoTitulo($this->bizA, $this->ownerA, revisaoDiasAntes(300), ['revisar_migrado_at' => now()]);
    $semMarca = revisaoTitulo($this->bizA, $this->ownerA, revisaoDiasAntes(300));
    $decidida = revisaoTitulo($this->bizA, $this->ownerA, revisaoDiasAntes(300),
        ['revisar_migrado_at' => now(), 'revisar_decidido_at' => now(), 'revisar_decidido_by' => $this->ownerA]);
    $outra = revisaoTitulo($this->bizB, $this->ownerB, revisaoDiasAntes(300), ['revisar_migrado_at' => now()]);

    $resposta = $this->actingAs($user)
        ->withSession(['user.business_id' => $this->bizA, 'business.id' => $this->bizA])
        ->get('/financeiro/unificado?revisar=1');

    $resposta->assertOk();
    $resposta->assertInertia(fn (AssertableInertia $page) => $page
        ->where('filters.revisar', true)
        ->where('lancamentos', function ($linhas) use ($marcada, $semMarca, $decidida, $outra) {
            $ids = collect($linhas)->pluck('id')->map(fn ($id) => (int) $id)->all();

            return in_array($marcada, $ids, true)
                && ! in_array($semMarca, $ids, true)
                && ! in_array($decidida, $ids, true)
                && ! in_array($outra, $ids, true);
        })
    );
});

it('P-259 · "segue em aberto" tira a marca, grava quem decidiu e devolve a parcela à régua', function () {
    $user = $this->usuarioComPermissoes(['financeiro.dashboard.view']);
    $id = revisaoTitulo($this->bizA, $this->ownerA, revisaoDiasAntes(300), ['revisar_migrado_at' => now()]);

    $this->actingAs($user)
        ->withSession(['user.business_id' => $this->bizA, 'business.id' => $this->bizA])
        ->post("/financeiro/unificado/{$id}/revisao/segue-aberto")
        ->assertRedirect();

    $linha = DB::table('fin_titulos')->where('id', $id)->first(['revisar_decidido_by', 'revisar_decidido_at', 'status', 'valor_aberto']);
    expect((int) $linha->revisar_decidido_by)->toBe((int) $user->id);
    expect($linha->revisar_decidido_at)->not->toBeNull();
    expect($linha->status)->toBe('aberto');
    expect((float) $linha->valor_aberto)->toBe(100.0);

    app(ReguaCobrancaConfig::class)->definir($this->bizA, true);
    $hoje = Carbon::parse(revisaoDiasAntes(300))->addDays(5)->toDateString();
    (new ReguaCobrancaJob($this->bizA, $hoje))->handle(app(ReguaCobrancaConfig::class));
    expect(DB::table('fin_titulo_lembretes')->where('titulo_id', $id)->count())->toBe(1);
});

it('P-259 · "segue em aberto" em parcela de outra empresa não acha o título', function () {
    $user = $this->usuarioComPermissoes(['financeiro.dashboard.view']);
    $outra = revisaoTitulo($this->bizB, $this->ownerB, revisaoDiasAntes(300), ['revisar_migrado_at' => now()]);

    $this->actingAs($user)
        ->withSession(['user.business_id' => $this->bizA, 'business.id' => $this->bizA])
        ->post("/financeiro/unificado/{$outra}/revisao/segue-aberto")
        ->assertNotFound();

    expect(DB::table('fin_titulos')->where('id', $outra)->value('revisar_decidido_at'))->toBeNull();
});
