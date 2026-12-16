<?php
// @covers-us US-WA-331

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Http\Controllers\Admin\ChannelsController;
use Modules\Whatsapp\Http\Requests\ChannelRequest;
use Modules\Whatsapp\Services\Notify\NotificadorClienteWhatsapp;
use Tests\Support\WithSeededTenant;

/**
 * Saída padrão por canal (US-WA-331) — decisão [W] 2026-12-15: nenhuma tela marcava o canal de saída
 * padrão, e sem ele o aviso da Jana ao dono não acha por onde sair.
 *
 * Âncora: SPEC US-WA-331, `Channels/Show.casos.md` UC-CNLD-08 e `Channels/Index.casos.md` UC-CNL-05.
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('channels', 'handles_outbound_default')) {
        $this->markTestSkipped('Requer MySQL com a tabela channels.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $user = \App\User::factory()->create(['business_id' => $this->biz->id]);
    $this->actingAs($user);
    session(['user.business_id' => $this->biz->id, 'user.id' => $user->id]);

    // Começa sem saída padrão nas duas empresas de teste (a transação desfaz no fim).
    DB::table('channels')->whereIn('business_id', [$this->biz->id, $this->outra->id])->update(['handles_outbound_default' => false]);

    $this->canal = fn (int $biz, string $rotulo, bool $padrao = false) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => $rotulo,
        'type' => Channel::TYPE_WHATSAPP_BAILEYS, 'status' => 'active', 'channel_health' => 'healthy',
        'handles_outbound_default' => $padrao,
        'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
    ]);
    $this->marcar = fn (int $canalId, bool $ligado) => app(ChannelsController::class)
        ->saidaPadrao(Request::create("/atendimento/canais/{$canalId}/saida-padrao", 'PATCH', ['ligado' => $ligado]), $canalId);
    $this->criar = function (array $dados) {
        $req = new class($dados) extends ChannelRequest {
            public function __construct(private array $dados)
            {
                parent::__construct();
            }

            public function validated($key = null, $default = null)
            {
                return $this->dados;
            }
        };
        app(ChannelsController::class)->store($req);

        return Channel::query()->withoutGlobalScopes()->where('business_id', $this->biz->id)
            ->where('label', $dados['label'])->firstOrFail();
    };
    $this->padroes = fn (int $biz) => DB::table('channels')->where('business_id', $biz)
        ->where('handles_outbound_default', true)->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
});

it('UC-CNLD-08 · US-WA-331 · marcar a saída padrão num canal desmarca os outros da mesma empresa, e o aviso sai por ele', function () {
    $a = ($this->canal)($this->biz->id, 'Comercial', true);
    $b = ($this->canal)($this->biz->id, 'Financeiro');
    $daOutra = ($this->canal)($this->outra->id, 'Comercial', true);

    expect(app(NotificadorClienteWhatsapp::class)->canalDeSaida($this->biz->id)?->id)->toBe($a->id);

    ($this->marcar)($b->id, true);
    expect(($this->padroes)($this->biz->id))->toBe([$b->id])
        ->and(app(NotificadorClienteWhatsapp::class)->canalDeSaida($this->biz->id)?->id)->toBe($b->id)
        // a outra empresa não muda
        ->and(($this->padroes)($this->outra->id))->toBe([$daOutra->id]);

    ($this->marcar)($b->id, false);
    expect(($this->padroes)($this->biz->id))->toBe([])
        ->and(app(NotificadorClienteWhatsapp::class)->canalDeSaida($this->biz->id))->toBeNull();
});

it('UC-CNLD-08 · US-WA-331 · canal de outra empresa não vira saída padrão', function () {
    $alheio = ($this->canal)($this->outra->id, 'Comercial');

    expect(fn () => ($this->marcar)($alheio->id, true))->toThrow(ModelNotFoundException::class);
    expect(($this->padroes)($this->outra->id))->toBe([]);
});

it('UC-CNL-05 · US-WA-331 · sem saída padrão na empresa, o canal criado já nasce saída padrão; o seguinte só se for marcado', function () {
    $primeiro = ($this->criar)(['label' => 'Primeiro', 'type' => Channel::TYPE_WHATSAPP_ZAPI, 'config' => ['zapi_instance_id' => 'inst-'.Str::random(8)]]);
    expect((bool) $primeiro->handles_outbound_default)->toBeTrue();

    $semMarcar = ($this->criar)(['label' => 'Segundo', 'type' => Channel::TYPE_WHATSAPP_ZAPI, 'config' => ['zapi_instance_id' => 'inst-'.Str::random(8)]]);
    expect((bool) $semMarcar->handles_outbound_default)->toBeFalse()
        ->and(($this->padroes)($this->biz->id))->toBe([$primeiro->id]);

    $marcado = ($this->criar)(['label' => 'Terceiro', 'type' => Channel::TYPE_WHATSAPP_ZAPI, 'handles_outbound_default' => true, 'config' => ['zapi_instance_id' => 'inst-'.Str::random(8)]]);
    expect(($this->padroes)($this->biz->id))->toBe([$marcado->id])
        ->and(($this->padroes)($this->outra->id))->toBe([]);

    $desmarcado = ($this->criar)(['label' => 'Quarto', 'type' => Channel::TYPE_WHATSAPP_ZAPI, 'handles_outbound_default' => false, 'config' => ['zapi_instance_id' => 'inst-'.Str::random(8)]]);
    expect((bool) $desmarcado->handles_outbound_default)->toBeFalse()
        ->and(($this->padroes)($this->biz->id))->toBe([$marcado->id]);
});
