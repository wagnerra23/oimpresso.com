<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Financeiro\ClientesSemCobranca;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Jobs\ReguaCobrancaJob;
use Modules\Financeiro\Mail\LembreteCobrancaMail;
use Modules\Financeiro\Services\ReguaCobrancaConfig;

uses(Tests\TestCase::class);

/**
 * Régua de atraso de mensalidade por etapas declaradas (`financeiro_regua_etapas`).
 * Contrato: resources/js/Pages/Financeiro/Unificado/Index.casos.md (UC-CRREG-17..21).
 *
 * Tenants fictícios 98 e 99 (ADR 0358, nunca o 4). Vencimento fixo 2031-04-10; o relógio anda dia a
 * dia de D-10 a D+35 e o job roda DUAS vezes por dia. WhatsApp é dublê do contrato do núcleo; e-mail
 * pelo Mail::fake. Tudo em transação desfeita. A régua só comunica e registra: nenhum valor muda.
 */

const REGUA_ET_VENC = '2031-04-10';

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Régua usa schema MySQL do Financeiro.');
    }
    if (! Schema::hasTable('fin_titulo_lembretes') || ! Schema::hasColumn('contacts', 'canal_cobranca')
        || ! Schema::hasTable('crm_schedules') || ! Schema::hasTable('forja_motor_regras_cliente')) {
        $this->markTestSkipped('fin_titulo_lembretes/canal_cobranca/crm_schedules/forja_motor_regras_cliente ausentes — rode migrate.');
    }

    DB::beginTransaction();
    Mail::fake();

    $this->bizA = (int) $this->seededTenant()->id;
    $this->bizB = (int) $this->seededSupportClientTenant()->id;
    $this->ownerA = (int) DB::table('business')->where('id', $this->bizA)->value('owner_id');
    $this->ownerB = (int) DB::table('business')->where('id', $this->bizB)->value('owner_id');
    $this->ligadora = $this->usuarioComPermissoes([]); // quem liga em D+15 (no alvo real, a Eliana)

    $this->chamadasWa = new ArrayObject();
    app()->instance(AvisaClienteCobrancaWhatsapp::class, new class($this->chamadasWa) implements AvisaClienteCobrancaWhatsapp
    {
        public function __construct(private ArrayObject $chamadas) {}

        public function avisarCobranca(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas->append(['business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto]);

            return ['enviado' => true, 'motivo' => null];
        }
    });

    $cfg = app(ReguaCobrancaConfig::class);
    foreach ([$this->bizA => (int) $this->ligadora->id, $this->bizB => $this->ownerB] as $biz => $ligadora) {
        $cfg->definir($biz, true);
        $cfg->definirEtapas($biz, reguaEtEtapas($ligadora));
    }
});

afterEach(function () {
    Carbon::setTestNow();
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

/** A régua alvo: D-3 · D+1 · D+7 · D+15 ligar · D+30 caso do dono. */
function reguaEtEtapas(int $ligadora): array
{
    return [
        ['fase' => 'antes', 'dias' => 3, 'canais' => ['whatsapp', 'email'], 'modelo' => 'lembrete', 'acao' => 'aviso'],
        ['fase' => 'apos', 'dias' => 1, 'canais' => ['whatsapp'], 'modelo' => 'atraso', 'acao' => 'aviso'],
        ['fase' => 'apos', 'dias' => 7, 'canais' => ['whatsapp', 'email'], 'modelo' => 'conversar', 'acao' => 'aviso'],
        ['fase' => 'apos', 'dias' => 15, 'acao' => 'tarefa_ligar', 'responsavel_user_id' => $ligadora],
        ['fase' => 'apos', 'dias' => 30, 'acao' => 'caso_dono'],
    ];
}

function reguaEtContato(int $biz, int $owner): int
{
    return DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente atraso '.uniqid(),
        'mobile' => '47999990000', 'email' => 'atraso'.uniqid().'@example.test',
        'contact_id' => 'RE-'.uniqid(), 'created_by' => $owner, 'canal_cobranca' => null,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function reguaEtTitulo(int $biz, int $owner, int $clienteId, string $venc = REGUA_ET_VENC, array $over = []): int
{
    return DB::table('fin_titulos')->insertGetId(array_merge([
        'business_id' => $biz, 'numero' => 'RE'.substr(uniqid(), -10), 'tipo' => 'receber',
        'status' => 'aberto', 'cliente_id' => $clienteId, 'valor_total' => 100, 'valor_aberto' => 100,
        'moeda' => 'BRL', 'emissao' => $venc, 'vencimento' => $venc, 'competencia_mes' => substr($venc, 0, 7),
        'origem' => 'manual', 'created_by' => $owner, 'created_at' => now(), 'updated_at' => now(),
    ], $over));
}

/** Anda de D-10 a D+35 rodando o job 2× por dia. `$noDia` roda antes do job daquele dia. */
function reguaEtAndar(int $biz, ?callable $noDia = null): void
{
    $d = Carbon::parse(REGUA_ET_VENC)->subDays(10);
    $fim = Carbon::parse(REGUA_ET_VENC)->addDays(35);
    for (; $d->lte($fim); $d->addDay()) {
        Carbon::setTestNow($d->copy()->setTime(9, 0));
        if ($noDia) {
            $noDia($d->toDateString());
        }
        (new ReguaCobrancaJob($biz, $d->toDateString()))->handle(app(ReguaCobrancaConfig::class));
        (new ReguaCobrancaJob($biz, $d->toDateString()))->handle(app(ReguaCobrancaConfig::class));
    }
}

/** @return array<string, object> "fase:etapa:canal" => linha */
function reguaEtLinhas(int $tituloId): array
{
    $out = [];
    foreach (DB::table('fin_titulo_lembretes')->where('titulo_id', $tituloId)->get() as $l) {
        $out["{$l->fase}:{$l->etapa_dias}:{$l->canal}"] = $l;
    }
    ksort($out, SORT_NATURAL);

    return $out;
}

it('UC-CRREG-17 · a régua alvo, dia a dia: D-3 WhatsApp+e-mail, D+1 WhatsApp, D+7 os dois oferecendo o financeiro, D+15 ligar, D+30 caso do dono — e rodar 2× no dia não repete', function () {
    $contato = reguaEtContato($this->bizA, $this->ownerA);
    $titulo = reguaEtTitulo($this->bizA, $this->ownerA, $contato);
    $vizinho = reguaEtTitulo($this->bizB, $this->ownerB, reguaEtContato($this->bizB, $this->ownerB));

    $porDia = [];
    reguaEtAndar($this->bizA, function (string $dia) use (&$porDia) {
        $porDia[$dia] = [count($this->chamadasWa), Mail::sent(LembreteCobrancaMail::class)->count()];
    });

    $l = reguaEtLinhas($titulo);
    expect(array_keys($l))->toBe(['antes:3:email', 'antes:3:whatsapp', 'apos:1:whatsapp', 'apos:7:email',
        'apos:7:whatsapp', 'apos:15:tarefa', 'apos:30:tarefa']);
    foreach (['antes:3:email', 'antes:3:whatsapp', 'apos:1:whatsapp', 'apos:7:email', 'apos:7:whatsapp'] as $k) {
        expect($l[$k]->status)->toBe('enviado');
        expect($l[$k]->tarefa_id)->toBeNull();
    }

    // Mensagens: 3 WhatsApp + 2 e-mails no total, só nos dias das etapas (o contador muda só no dia seguinte a elas).
    expect($this->chamadasWa)->toHaveCount(3);
    Mail::assertSent(LembreteCobrancaMail::class, 2);
    $mudou = [];
    $ant = [0, 0];
    foreach ($porDia as $dia => $c) {
        if ($c !== $ant) {
            $mudou[] = Carbon::parse($dia)->subDay()->toDateString();
        }
        $ant = $c;
    }
    expect($mudou)->toBe(['2031-04-07', '2031-04-11', '2031-04-17']);
    expect($this->chamadasWa[0]['texto'])->toContain('vence em 10/04/2031');
    expect($this->chamadasWa[1]['texto'])->toContain('segue em aberto')->not->toContain('nosso financeiro');
    expect($this->chamadasWa[2]['texto'])->toContain('o nosso financeiro conversa com você');
    expect(collect($this->chamadasWa)->pluck('business_id')->unique()->all())->toBe([$this->bizA]);

    // D+15: uma tarefa para quem liga; D+30: um caso para o dono decidir.
    $ligar = DB::table('crm_schedules')->find($l['apos:15:tarefa']->tarefa_id);
    expect((int) $ligar->business_id)->toBe($this->bizA);
    expect((int) DB::table('crm_schedule_users')->where('schedule_id', $ligar->id)->value('user_id'))->toBe((int) $this->ligadora->id);
    expect($ligar->title)->toStartWith('Ligar para ');
    $caso = DB::table('crm_schedules')->find($l['apos:30:tarefa']->tarefa_id);
    expect((int) DB::table('crm_schedule_users')->where('schedule_id', $caso->id)->value('user_id'))->toBe($this->ownerA);
    expect($caso->title)->toStartWith('Decidir: ')->toContain('em atraso há 30 dias');

    // O vizinho 99 tem a mesma régua e o mesmo vencimento, e o job da 98 não toca nele.
    expect(reguaEtLinhas($vizinho))->toBe([]);
});

it('UC-CRREG-18 · pagou no meio (D+5): D+7, D+15 e D+30 não produzem nada', function () {
    $titulo = reguaEtTitulo($this->bizA, $this->ownerA, reguaEtContato($this->bizA, $this->ownerA));
    $antes = DB::table('crm_schedules')->where('business_id', $this->bizA)->count();

    reguaEtAndar($this->bizA, function (string $dia) use ($titulo) {
        if ($dia === '2031-04-15') {
            DB::table('fin_titulos')->where('id', $titulo)->update(['status' => 'quitado', 'valor_aberto' => 0]);
        }
    });

    expect(array_keys(reguaEtLinhas($titulo)))->toBe(['antes:3:email', 'antes:3:whatsapp', 'apos:1:whatsapp']);
    expect(DB::table('crm_schedules')->where('business_id', $this->bizA)->count())->toBe($antes);
    expect($this->chamadasWa)->toHaveCount(2);
    Mail::assertSent(LembreteCobrancaMail::class, 1);
});

it('UC-CRREG-19 · cliente com a regra do dono "não cobrar": nada sai, nenhuma tarefa, e cada etapa fica registrada como pulada', function () {
    expect(app()->bound(ClientesSemCobranca::class))->toBeTrue(); // a Forja liga o contrato
    $contato = reguaEtContato($this->bizA, $this->ownerA);
    DB::table('forja_motor_regras_cliente')->insert(['business_id' => $this->bizA, 'contato_id' => $contato,
        'tipo' => 'nao_cobrar', 'created_at' => now(), 'updated_at' => now()]);
    $titulo = reguaEtTitulo($this->bizA, $this->ownerA, $contato);
    $antes = DB::table('crm_schedules')->where('business_id', $this->bizA)->count();

    reguaEtAndar($this->bizA);

    $l = reguaEtLinhas($titulo);
    expect(array_keys($l))->toBe(['antes:3:regra_dono', 'apos:1:regra_dono', 'apos:7:regra_dono', 'apos:15:regra_dono', 'apos:30:regra_dono']);
    foreach ($l as $linha) {
        expect($linha->status)->toBe('nao_enviado');
        expect($linha->motivo)->toBe('nao_cobrar');
    }
    expect($this->chamadasWa)->toHaveCount(0);
    Mail::assertNothingSent();
    expect(DB::table('crm_schedules')->where('business_id', $this->bizA)->count())->toBe($antes);
});

it('UC-CRREG-20 · rodando só para a 99, a 98 fica intocada (e a régua da 99 trabalha igual)', function () {
    $daA = reguaEtTitulo($this->bizA, $this->ownerA, reguaEtContato($this->bizA, $this->ownerA));
    $daB = reguaEtTitulo($this->bizB, $this->ownerB, reguaEtContato($this->bizB, $this->ownerB));

    reguaEtAndar($this->bizB);

    expect(reguaEtLinhas($daA))->toBe([]);
    expect(reguaEtLinhas($daB))->toHaveCount(7);
    expect(collect($this->chamadasWa)->pluck('business_id')->unique()->all())->toBe([$this->bizB]);
});

it('UC-CRREG-21 · financeiro:regua-medir dá o % exato ainda em aberto em D+10 e D+30, sem gravar nada', function () {
    $c = reguaEtContato($this->bizA, $this->ownerA);
    $baixa = fn (int $t, string $data, array $extra = []) => (int) DB::table('fin_titulo_baixas')->insertGetId(array_merge([
        'business_id' => $this->bizA, 'titulo_id' => $t, 'conta_bancaria_id' => null, 'valor_baixa' => 100,
        'juros' => 0, 'multa' => 0, 'desconto' => 0, 'data_baixa' => $data, 'meio_pagamento' => 'pix',
        'idempotency_key' => (string) Str::uuid(), 'created_by' => $this->ownerA, 'created_at' => now()], $extra));
    $quitado = ['status' => 'quitado', 'valor_aberto' => 0];

    // Hoje 2031-06-30, janela 90. Vencidos em 01/05 entram em D+10 e D+30.
    $pagoD5 = reguaEtTitulo($this->bizA, $this->ownerA, $c, '2031-05-01', $quitado);
    $baixa($pagoD5, '2031-05-06');
    $pagoD20 = reguaEtTitulo($this->bizA, $this->ownerA, $c, '2031-05-01', $quitado);
    $baixa($pagoD20, '2031-05-21');
    reguaEtTitulo($this->bizA, $this->ownerA, $c, '2031-05-01');                     // nunca pago
    $estornado = reguaEtTitulo($this->bizA, $this->ownerA, $c, '2031-05-01');         // pago e estornado
    $b = $baixa($estornado, '2031-05-03');
    $baixa($estornado, '2031-05-04', ['valor_baixa' => -100, 'estorno_de_id' => $b]);
    reguaEtTitulo($this->bizA, $this->ownerA, $c, '2031-06-15');                     // só D+10, em aberto
    reguaEtTitulo($this->bizA, $this->ownerA, $c, '2031-06-25');                     // nem D+10
    reguaEtTitulo($this->bizA, $this->ownerA, $c, '2031-03-01');                     // fora da janela
    reguaEtTitulo($this->bizA, $this->ownerA, $c, '2031-05-01', ['status' => 'cancelado']);
    reguaEtTitulo($this->bizB, $this->ownerB, reguaEtContato($this->bizB, $this->ownerB), '2031-05-01'); // outra empresa

    $lembretes = DB::table('fin_titulo_lembretes')->count();
    Artisan::call('financeiro:regua-medir', ['business' => $this->bizA, '--hoje' => '2031-06-30', '--json' => true]);
    $r = json_decode(trim(Artisan::output()), true);

    expect($r)->toEqual([ // JSON devolve 80.0 como 80
        ['dias' => 10, 'titulos' => 5, 'em_aberto' => 4, 'percentual_em_aberto' => 80.0],
        ['dias' => 30, 'titulos' => 4, 'em_aberto' => 2, 'percentual_em_aberto' => 50.0],
    ]);
    expect(DB::table('fin_titulo_lembretes')->count())->toBe($lembretes);
});
