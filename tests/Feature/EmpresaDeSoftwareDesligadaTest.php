<?php

declare(strict_types=1);

use App\Services\Gestao\FuncoesDaGestao;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

/**
 * As funções da empresa de software (vendas, atendimento, desenvolvimento e gestão) nascem desligadas,
 * e desligadas não mandam mensagem nem gravam nada, mesmo com as rotinas da agenda rodando.
 *
 * Empresas fictícias 98 e 99 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    $this->seededSupportClientTenant();
    DB::table('business')->whereIn('id', [98, 99])->update(['common_settings' => null]);
    DB::table('crm_recursos')->whereIn('business_id', [98, 99])->delete();
    DB::table('system')->whereIn('key', ['desenvolvimento_recursos', 'desenvolvimento_ajustes'])->delete();
});

it('empresa sem ajuste nenhum começa com as quatro áreas inteiras desligadas', function () {
    expect(array_filter(app(RecursosDeVendas::class)->daEmpresa(98)))->toBe([])
        ->and(app(RecursosDoAtendimento::class)->ligados(98))->toBe([])
        ->and(RecursosDoDesenvolvimento::todos())->toBe([])
        ->and(array_filter(app(FuncoesDaGestao::class)->todas(98)))->toBe([])
        ->and(config('superadmin.teste_com_modulos'))->toBeFalse();
});

it('com tudo desligado, as rotinas da agenda não mandam mensagem nem mudam dado, mesmo com conversa parada, negócio parado e cliente em implantação', function () {
    $dono = EstoqueFixture::userId(98);
    $velho = now()->subDays(10);
    $carimbo = ['business_id' => 98, 'created_at' => $velho, 'updated_at' => $velho];
    $contato = (int) DB::table('contacts')->insertGetId($carimbo + ['type' => 'lead', 'name' => 'Cliente Fictício', 'mobile' => '', 'contact_id' => 'DES'.uniqid(), 'created_by' => $dono]);
    conversaVencida($contato, $velho);
    DB::table('crm_deals')->insert($carimbo + ['contact_id' => $contato, 'titulo' => 'Parado', 'stage' => 'proposta', 'valor_estimado' => 100, 'owner_user_id' => $dono]);
    DB::table('crm_implantacoes')->insert($carimbo + ['contact_id' => $contato, 'titulo' => 'Atrasada', 'ramo' => 'geral', 'responsavel_id' => $dono, 'situacao' => 'andamento', 'inicio' => $velho->toDateString(), 'prazo' => $velho->toDateString()]);

    [Http::fake(), Mail::fake(), Notification::fake(), Queue::fake(), Bus::fake()];
    $foto = function (): array {
        $nomes = array_map(fn ($t) => '`'.$t->n.'`', DB::select("select table_name as n from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE' and engine = 'InnoDB'"));

        return array_column(DB::select('checksum table '.implode(',', $nomes)), 'Checksum', 'Table');
    };
    $antes = $foto();
    foreach (['ponto:apurar-dias', 'gestao:diario', 'desenvolvimento:cuidar', 'whatsapp:atendimento-rotina', 'crm:cuidar-dos-clientes'] as $comando) {
        $this->artisan($comando)->assertSuccessful();
    }

    expect(array_keys(array_diff_assoc($foto(), $antes)))->toBe([]);
    Http::assertNothingSent();
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
    Bus::assertNothingDispatched();
});

it('controle: a mesma conversa é marcada como fora do prazo quando a empresa liga a função, então o teste de cima enxerga mudança', function () {
    Http::fake();
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => 98, 'type' => 'lead', 'name' => 'Cliente Fictício', 'mobile' => '', 'contact_id' => 'DES'.uniqid(), 'created_by' => EstoqueFixture::userId(98), 'created_at' => now(), 'updated_at' => now()]);
    $a = conversaVencida($contato, now()->subDays(10));
    app(RecursosDoAtendimento::class)->definir(98, ['prazos']);
    $this->artisan('whatsapp:atendimento-rotina')->assertSuccessful();
    expect(DB::table('whatsapp_atendimentos')->where('id', $a)->value('estourou_em'))->not->toBeNull();
});

/** Conversa aberta há dias, com o prazo de resposta vencido. */
function conversaVencida(int $contato, \Carbon\CarbonInterface $velho): int
{
    $carimbo = ['business_id' => 98, 'created_at' => $velho, 'updated_at' => $velho];
    $canal = Channel::query()->withoutGlobalScopes()->forceCreate(['business_id' => 98, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Suporte', 'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active',
        'display_identifier' => '+55 47 3000-0000', 'config_json' => ['whatsmeow_user_token' => 'token-falso']]);
    $c = (int) DB::table('conversations')->insertGetId($carimbo + ['channel_id' => $canal->id, 'contact_id' => $contato, 'customer_external_id' => '990000000000@lid', 'contact_name' => 'Cliente Fictício', 'status' => 'open', 'is_blocked' => false,
        'last_message_at' => $velho, 'last_inbound_at' => $velho, 'last_message_direction' => 'outbound', 'last_message_preview' => 'x']);

    return (int) DB::table('whatsapp_atendimentos')->insertGetId($carimbo + ['conversation_id' => $c, 'contact_id' => $contato, 'channel_id' => $canal->id, 'fila' => 'suporte', 'aberto_em' => $velho, 'responder_ate' => $velho->copy()->addHour()]);
}
