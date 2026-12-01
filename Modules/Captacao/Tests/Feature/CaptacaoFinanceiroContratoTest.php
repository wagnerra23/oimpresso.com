<?php

declare(strict_types=1);
// @covers-us US-CAPT-005
// Cobre UC-CAPTA-07..08 (Aportes.casos.md), em Modules/Captacao/Resources/js/Pages/Captacao/.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Captacao\Entities\Aporte;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Events\AporteLancado;
use Modules\Captacao\Listeners\AporteViraTitulo;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Financeiro\Contracts\CriaTituloAReceber;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Integração com o Financeiro (US-CAPT-005 · ADR 0452 D7, onda 5). O aporte em dinheiro vira
 * título a receber SÓ pela porta pública do dono (`CriaTituloAReceber`, US-FIN-085): este teste
 * também confere o título por ela (`tituloDaOrigem`), sem ler tabela do Financeiro. Valor
 * conferido por dois caminhos: o aporte gravado e o título criado. Tenant 98 contra o 99.
 *
 * ⚠️ SKIP em SQLite e sem o Financeiro: a lane é verticais-pest (MySQL).
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('captacao_aportes')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Captacao (ADR 0358).');
    }
    if (! app()->bound(CriaTituloAReceber::class) || ! Schema::hasColumn('fin_titulos', 'origem_chave')) {
        $this->markTestSkipped('Porta CriaTituloAReceber do Financeiro ausente — rode as migrations do Financeiro.');
    }
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === CaptacaoAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->editor98 = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO, CaptacaoAcesso::PERMISSAO_EDITAR], $this->t98);
    $this->porta = app(CriaTituloAReceber::class);
});

function capt5Lancar($t, array $dados): Aporte
{
    $t->actingAs($t->editor98);
    session(['user.business_id' => $t->b98]);
    // SUPERADMIN: fixture grava na empresa do teste.
    $p = Projeto::withoutGlobalScopes()->create([
        'business_id' => $t->b98, 'titulo' => 'Projeto Financeiro Fixture '.uniqid(), 'proponente_nome' => 'Proponente Fixture',
        'tipo' => 'outro', 'situacao' => 'captando', 'situacao_desde' => '2026-01-10',
    ]);
    $t->post('/captacao/aportes', $dados + ['projeto_id' => $p->id, 'recebido_em' => now()->subDays(2)->toDateString()])->assertSessionHasNoErrors();

    return Aporte::query()->where('projeto_id', $p->id)->firstOrFail();
}

it('UC-CAPTA-07 · ligado, o aporte em dinheiro vira um título a receber na empresa do aporte, uma vez só', function () {
    config(['captacao.titulo_no_financeiro' => true]);
    $a = capt5Lancar($this, ['natureza' => 'financeiro', 'valor' => 1875.4]);

    $titulo = $this->porta->tituloDaOrigem($this->b98, AporteViraTitulo::ORIGEM, (int) $a->id);
    expect($titulo)->not->toBeNull()
        ->and((int) $titulo->business_id)->toBe($this->b98)
        ->and($titulo->tipo)->toBe('receber')
        ->and(round((float) $a->valor, 2))->toBe(1875.4)            // caminho 1: o aporte
        ->and(round((float) $titulo->valor_total, 2))->toBe(1875.4)  // caminho 2: o título
        ->and(substr((string) $titulo->vencimento, 0, 10))->toBe($a->recebido_em->toDateString());

    // O mesmo evento de novo não cria um segundo título (idempotência pela origem).
    AporteLancado::dispatch($this->b98, (int) $a->id, (int) $this->editor98->id);
    expect($this->porta->tituloDaOrigem($this->b98, AporteViraTitulo::ORIGEM, (int) $a->id)?->getKey())->toBe($titulo->getKey())
        ->and($this->porta->tituloDaOrigem($this->b99, AporteViraTitulo::ORIGEM, (int) $a->id))->toBeNull();

    // Evento com a empresa errada não acha o aporte e não lança nada.
    AporteLancado::dispatch($this->b99, (int) $a->id, null);
    expect($this->porta->tituloDaOrigem($this->b99, AporteViraTitulo::ORIGEM, (int) $a->id))->toBeNull();
});

it('UC-CAPTA-08 · bens, serviços e horas não viram título; desligado (padrão), nem o dinheiro vira', function () {
    config(['captacao.titulo_no_financeiro' => true]);
    $bens = capt5Lancar($this, ['natureza' => 'bens', 'valor' => 300]);
    expect($this->porta->tituloDaOrigem($this->b98, AporteViraTitulo::ORIGEM, (int) $bens->id))->toBeNull();

    config(['captacao.titulo_no_financeiro' => false]);
    $dinheiro = capt5Lancar($this, ['natureza' => 'financeiro', 'valor' => 50]);
    expect(AporteViraTitulo::habilitado())->toBeFalse()
        ->and($this->porta->tituloDaOrigem($this->b98, AporteViraTitulo::ORIGEM, (int) $dinheiro->id))->toBeNull();
});