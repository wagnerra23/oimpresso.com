<?php

declare(strict_types=1);

use App\Services\FeatureFlagService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Ai\Tools\Abrir\AbrirAoLadoTool;
use Tests\Support\WithSeededTenant;

/**
 * Pedir no chat abre a OS da gráfica ao lado (RUNBOOK-tela-unica §8 · UC-JUNICA-31).
 *
 * A pessoa pede pelo número ou pelo nome do cliente; uma OS só abre sozinha, várias viram a lista curta
 * para ela escolher, nenhuma = "Não encontrei." (sem dizer por quê). Abrir não muda nada na OS.
 *
 * Arranjo: empresa 98 contra 99 (ADR 0358). Chaves ligadas por stub; pacote da CV ligado por mock.
 * Nada envia mensagem a cliente. ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer MySQL com o schema da Comunicação Visual.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }

    app()->instance(FeatureFlagService::class, new class extends FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return true;
        }
    });
    $fake = \Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === 'comunicacao_visual_module');
    app()->instance(\App\Utils\ModuleUtil::class, $fake);

    // Um sufixo que nenhuma OS das duas empresas usa, para o "OS 123" casar só com as deste teste.
    do {
        $this->sufixo = str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT);
    } while (DB::table('comvis_os')->where('numero', 'like', 'OS-%-'.$this->sufixo)->exists());

    $agora = now();
    $this->operador = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    $this->semPermissao = $this->usuarioComPermissoes([], $this->biz);
    $this->cliente = 'Cliente Abrir '.$this->sufixo;

    $contato = fn (int $biz) => DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $this->cliente, 'mobile' => '',
        'contact_status' => 'active', 'created_by' => $this->operador->id, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $orcamento = fn (int $biz, int $contatoId, string $rotulo) => DB::table('comvis_orcamentos')->insertGetId([
        'business_id' => $biz, 'numero' => "ORA{$rotulo}-{$this->sufixo}", 'status' => 'aprovado', 'contato_id' => $contatoId,
        'data_emissao' => $agora->toDateString(), 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $novaOs = fn (int $biz, string $numero, ?int $orc = null) => DB::table('comvis_os')->insertGetId([
        'business_id' => $biz, 'orcamento_id' => $orc, 'numero' => $numero, 'status_etapa' => 'producao',
        'data_prazo' => $agora->copy()->addDays(3)->toDateString(), 'created_at' => $agora, 'updated_at' => $agora,
    ]);

    // Na 98: a OS de 1999 (do cliente) e a de 1998 com o mesmo número no ano. Na 99: uma OS com o número da 98.
    $this->os = $novaOs($this->biz->id, 'OS-1999-'.$this->sufixo, $orcamento($this->biz->id, $contato($this->biz->id), 'A'));
    $this->osAnoPassado = $novaOs($this->biz->id, 'OS-1998-'.$this->sufixo);
    $this->osLa = $novaOs($this->outra->id, 'OS-1997-'.$this->sufixo, $orcamento($this->outra->id, $contato($this->outra->id), 'B'));
    $this->etapaAntes = DB::table('comvis_os')->where('business_id', $this->biz->id)->pluck('status_etapa', 'id')->all();
});

afterEach(function () {
    app()->forgetInstance(FeatureFlagService::class);
    app()->forgetInstance(\App\Utils\ModuleUtil::class);
});

function aoAbrir($t, \App\User $user, string $pedido, ?int $biz = null): array
{
    return (new AbrirAoLadoTool($biz ?? (int) $user->business_id, $user->id))->abrir('os_grafica', $pedido);
}

it('UC-JUNICA-31: o número completo abre a OS sozinha, com o título da ficha', function () {
    $r = aoAbrir($this, $this->operador, 'os-1999-'.$this->sufixo);

    expect($r['ok'])->toBeTrue()
        ->and($r['abrir'])->toBe(['tipo' => 'os_grafica', 'id' => $this->os])
        ->and($r['aberto'])->toBe('OS 1999-'.$this->sufixo)
        ->and($r)->not->toHaveKey('varios');
});

it('UC-JUNICA-31: "OS 123" com o mesmo número em dois anos não escolhe: devolve as duas para a pessoa dizer qual', function () {
    $r = aoAbrir($this, $this->operador, 'OS '.ltrim($this->sufixo, '0'));

    expect($r['ok'])->toBeTrue()
        ->and($r)->not->toHaveKey('abrir')
        ->and($r['registros'])->toBe([
            ['tipo' => 'os_grafica', 'id' => $this->osAnoPassado],
            ['tipo' => 'os_grafica', 'id' => $this->os],
        ])
        ->and($r['varios'])->toBe(['OS 1998-'.$this->sufixo, 'OS 1999-'.$this->sufixo]);
});

it('UC-JUNICA-31: pelo nome do cliente acha a OS pelo orçamento de origem', function () {
    $r = aoAbrir($this, $this->operador, 'a OS do '.$this->cliente);

    expect($r['abrir'] ?? null)->toBe(['tipo' => 'os_grafica', 'id' => $this->os]);
});

it('UC-JUNICA-31 [T0]: outra empresa, sem permissão ou pedido que não casa = "Não encontrei.", sem o motivo', function () {
    $nada = ['ok' => false, 'erro' => 'Não encontrei.'];

    expect(aoAbrir($this, $this->operador, 'OS-1997-'.$this->sufixo))->toBe($nada)
        ->and(aoAbrir($this, $this->semPermissao, 'OS-1999-'.$this->sufixo))->toBe($nada)
        ->and(aoAbrir($this, $this->operador, 'OS-1999-'.$this->sufixo, $this->outra->id))->toBe($nada)
        ->and(aoAbrir($this, $this->operador, 'cliente que não existe '.$this->sufixo))->toBe($nada)
        // O nome do cliente da 99 não traz a OS da 99.
        ->and(aoAbrir($this, $this->operador, $this->cliente)['abrir'] ?? null)->toBe(['tipo' => 'os_grafica', 'id' => $this->os]);
});

it('UC-JUNICA-31: abrir não muda nenhuma OS', function () {
    aoAbrir($this, $this->operador, 'OS '.$this->sufixo);
    aoAbrir($this, $this->operador, 'OS-1999-'.$this->sufixo);

    expect(DB::table('comvis_os')->where('business_id', $this->biz->id)->pluck('status_etapa', 'id')->all())->toBe($this->etapaAntes);
});
