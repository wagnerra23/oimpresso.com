<?php

declare(strict_types=1);

use App\Services\FeatureFlagService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Ai\Tools\Abrir\AbrirAoLadoTool;
use Tests\Support\WithSeededTenant;

/**
 * Pedir no chat abre o orçamento da gráfica ao lado (RUNBOOK-tela-unica §8 · UC-JUNICA-31).
 *
 * A pessoa pede pelo número ou pelo nome do cliente; um orçamento só abre sozinho, vários viram a lista
 * curta, nenhum = "Não encontrei." (sem dizer por quê). Quem só vê OS não acha orçamento, como na ficha.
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

    // Um sufixo que nenhum orçamento usa, para o "orçamento 123" casar só com os deste teste.
    do {
        $this->sufixo = str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT);
    } while (DB::table('comvis_orcamentos')->where('numero', 'like', 'ORC-%-'.$this->sufixo)->exists());

    $agora = now();
    $this->vendedor = $this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz);
    $this->soOs = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    $this->cliente = 'Cliente Orcamento '.$this->sufixo;

    $contato = fn (int $biz) => DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $this->cliente, 'mobile' => '',
        'contact_status' => 'active', 'created_by' => $this->vendedor->id, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $novo = fn (int $biz, string $numero, ?int $contatoId) => DB::table('comvis_orcamentos')->insertGetId([
        'business_id' => $biz, 'numero' => $numero, 'status' => 'enviado', 'contato_id' => $contatoId,
        'data_emissao' => $agora->toDateString(), 'created_at' => $agora, 'updated_at' => $agora,
    ]);

    // Na 98: o de 1999 (do cliente) e o de 1998 com o mesmo número no ano. Na 99: um do cliente de mesmo nome.
    $this->orc = $novo($this->biz->id, 'ORC-1999-'.$this->sufixo, $contato($this->biz->id));
    $this->orcAnoPassado = $novo($this->biz->id, 'ORC-1998-'.$this->sufixo, null);
    $this->orcLa = $novo($this->outra->id, 'ORC-1997-'.$this->sufixo, $contato($this->outra->id));
    $this->antes = DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->orderBy('id')->get(['id', 'status', 'updated_at'])->toArray();
});

afterEach(function () {
    app()->forgetInstance(FeatureFlagService::class);
    app()->forgetInstance(\App\Utils\ModuleUtil::class);
});

function aorAbrir(\App\User $user, string $pedido, ?int $biz = null): array
{
    return (new AbrirAoLadoTool($biz ?? (int) $user->business_id, $user->id))->abrir('orcamento_grafica', $pedido);
}

it('UC-JUNICA-31: o número completo abre o orçamento sozinho, com o título da ficha', function () {
    $r = aorAbrir($this->vendedor, 'orc-1999-'.$this->sufixo);

    expect($r['ok'])->toBeTrue()
        ->and($r['abrir'])->toBe(['tipo' => 'orcamento_grafica', 'id' => $this->orc])
        ->and($r['aberto'])->toBe('Orçamento 1999-'.$this->sufixo)
        ->and($r)->not->toHaveKey('varios');
});

it('UC-JUNICA-31: "orçamento 123" com o mesmo número em dois anos devolve os dois para a pessoa dizer qual', function () {
    $r = aorAbrir($this->vendedor, 'orçamento '.ltrim($this->sufixo, '0'));

    expect($r['ok'])->toBeTrue()
        ->and($r)->not->toHaveKey('abrir')
        ->and($r['registros'])->toBe([
            ['tipo' => 'orcamento_grafica', 'id' => $this->orcAnoPassado],
            ['tipo' => 'orcamento_grafica', 'id' => $this->orc],
        ])
        ->and($r['varios'])->toBe(['Orçamento 1998-'.$this->sufixo, 'Orçamento 1999-'.$this->sufixo]);
});

it('UC-JUNICA-31: pelo nome do cliente acha só o orçamento desta empresa', function () {
    expect(aorAbrir($this->vendedor, 'o orçamento do '.$this->cliente)['abrir'] ?? null)
        ->toBe(['tipo' => 'orcamento_grafica', 'id' => $this->orc]);
});

it('UC-JUNICA-31 [T0]: outra empresa, quem só vê OS ou pedido que não casa = "Não encontrei.", sem o motivo', function () {
    $nada = ['ok' => false, 'erro' => 'Não encontrei.'];

    expect(aorAbrir($this->vendedor, 'ORC-1997-'.$this->sufixo))->toBe($nada)
        ->and(aorAbrir($this->soOs, 'ORC-1999-'.$this->sufixo))->toBe($nada)
        ->and(aorAbrir($this->vendedor, 'ORC-1999-'.$this->sufixo, $this->outra->id))->toBe($nada)
        ->and(aorAbrir($this->vendedor, 'cliente que não existe '.$this->sufixo))->toBe($nada);
});

it('UC-JUNICA-31: abrir não muda nenhum orçamento', function () {
    aorAbrir($this->vendedor, 'orçamento '.$this->sufixo);
    aorAbrir($this->vendedor, 'ORC-1999-'.$this->sufixo);

    expect(DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->orderBy('id')->get(['id', 'status', 'updated_at'])->toArray())
        ->toEqual($this->antes);
});
