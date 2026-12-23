<?php

declare(strict_types=1);

use Carbon\Carbon as CarbonBase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Services\ApuracaoService;
use Modules\Ponto\Services\BancoHorasService;
use Modules\Ponto\Services\EssentialsDisponivel;
use Modules\Ponto\Tests\Feature\PontoTestCase;

uses(PontoTestCase::class);

/**
 * Robustez de duas integrações do Ponto (auditoria Ponto 2026-12-22, eixo 4, P3).
 *
 * 1. Lembrete por push: o comando grava `ponto_push_envios` antes de mandar. Se o FCM
 *    falha, a linha não pode ficar dizendo "enviado", e com a fila `sync` a falha de um
 *    colaborador não pode abortar o laço dos outros. O comando sai com falha para o
 *    `onFailure` do Kernel registrar.
 * 2. Essentials: sem as tabelas `essentials_*`, a apuração não pode consultá-las (quebrava
 *    o dia inteiro com QueryException). Sem elas, apura sem feriado e sem licença.
 *
 * @covers-us US-PONTO-001
 *
 * Tier 0 (ADR 0358): tenant fictício 98. NUNCA biz=4, nunca biz=1. Transação revertida por
 * caso; o FCM é falso (`Http::fake`), a assinatura do JWT é real com chave gerada aqui.
 */

const PER_BIZ = 98;

/** Colaborador com turno de HOJE às 08:00 e aparelho ativo com o token dado. */
function perColaborador(string $token): int
{
    $userId = DB::table('users')->insertGetId([
        'first_name' => 'PER teste', 'username' => 'per_' . uniqid(), 'password' => 'x',
        'business_id' => PER_BIZ, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $escalaId = DB::table('ponto_escalas')->insertGetId([
        'business_id' => PER_BIZ, 'nome' => 'PER ' . uniqid(), 'tipo' => 'FIXA',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('ponto_escala_turnos')->insert([
        'escala_id' => $escalaId, 'dia_semana' => now()->dayOfWeek, 'hora_entrada' => '08:00:00', 'hora_saida' => '17:00:00',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('ponto_colaborador_config')->insert([
        'business_id' => PER_BIZ, 'user_id' => $userId, 'matricula' => 'PER-' . uniqid(),
        'controla_ponto' => true, 'admissao' => '2020-01-01', 'escala_atual_id' => $escalaId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('ponto_push_dispositivos')->insert([
        'business_id' => PER_BIZ, 'user_id' => $userId, 'token' => $token, 'plataforma' => 'android',
        'ativo' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) $userId;
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Schema UltimatePOS + FK exigem MySQL (ADR 0358).');
    }
    if (! Schema::hasTable('ponto_push_envios') || ! DB::table('business')->where('id', PER_BIZ)->exists()) {
        $this->markTestSkipped('Tabelas de push ou tenant 98 ausentes nesta lane.');
    }
    DB::beginTransaction();
});

afterEach(function () {
    Carbon::setTestNow();
    if (isset($this->credenciais) && is_file($this->credenciais)) {
        unlink($this->credenciais);
    }
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('lembrete que o FCM recusa não fica registrado como enviado, e o laço segue para o próximo', function () {
    $chave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($chave, $pem);
    $this->credenciais = tempnam(sys_get_temp_dir(), 'fcm');
    file_put_contents($this->credenciais, json_encode(['client_email' => 'ci@teste.iam.gserviceaccount.com', 'private_key' => $pem]));
    config()->set('ponto_push.enabled', true);
    config()->set('ponto_push.fcm_project_id', 'oimpresso-ci');
    config()->set('ponto_push.fcm_credentials', $this->credenciais);
    config()->set('queue.default', 'sync'); // o caso do Hostinger: o Job roda dentro do comando
    Cache::forget('ponto:push:fcm_access_token');
    Carbon::setTestNow(now()->setTime(7, 52));

    $falha = 'tok-falha-' . uniqid();
    $bom = 'tok-bom-' . uniqid();
    $userFalha = perColaborador($falha);
    $userBom = perColaborador($bom);

    Http::fake(function ($request) use ($falha) {
        if (str_contains($request->url(), 'oauth2.googleapis.com')) {
            return Http::response(['access_token' => 'ya29.ci', 'expires_in' => 3600]);
        }
        if (($request->data()['message']['token'] ?? null) === $falha) {
            return Http::response(['error' => ['status' => 'INTERNAL']], 500);
        }

        return Http::response(['name' => 'projects/oimpresso-ci/messages/1']);
    });

    $this->artisan('ponto:lembretes-push')->assertFailed();

    // O que falhou não ficou como "enviado"; o outro saiu e ficou registrado.
    expect(DB::table('ponto_push_envios')->where('user_id', $userFalha)->count())->toBe(0);
    expect(DB::table('ponto_push_envios')->where('user_id', $userBom)->count())->toBe(1);
    Http::assertSent(fn ($r) => ($r->data()['message']['token'] ?? null) === $bom);
});

/** Conta as queries que tocam `essentials_*` enquanto roda a ação. */
function perQueriesEssentials(callable $acao): int
{
    $n = 0;
    DB::listen(function ($q) use (&$n) {
        if (str_contains($q->sql, 'essentials_')) {
            $n++;
        }
    });
    $acao();

    return $n;
}

function perApuracaoComGuarda(bool $tem): ApuracaoService
{
    app()->instance(EssentialsDisponivel::class, new class ($tem) extends EssentialsDisponivel {
        public function __construct(private bool $resposta)
        {
        }

        public function tem(string ...$tabelas): bool
        {
            return $this->resposta;
        }
    });

    // Instância nova: a do container é singleton e pode ter memorizado a guarda real.
    return new ApuracaoService(app(BancoHorasService::class));
}

it('sem as tabelas do Essentials a apuração não as consulta e o dia segue sem feriado nem licença', function () {
    $svc = perApuracaoComGuarda(false);
    $c = new Colaborador();
    $c->business_id = PER_BIZ;
    $c->user_id = 123456789;
    $a = new ApuracaoDia();
    $a->business_id = PER_BIZ;
    $a->divergencias = [['chave' => 'falta']];

    $n = perQueriesEssentials(function () use ($svc, $a, $c) {
        $svc->aplicarFeriado($a, $c, CarbonBase::parse('2099-01-05'));
        $svc->aplicarLicencas($a, $c, CarbonBase::parse('2099-01-05'));
    });

    expect($n)->toBe(0);
    expect($a->feriado_id)->toBeNull();
    expect($a->divergencias)->toBe([['chave' => 'falta']]); // nada abonado
});

it('controle: com as tabelas presentes a apuração consulta o Essentials (a guarda não é sempre-falso)', function () {
    if (! Schema::hasTable('essentials_holidays') || ! Schema::hasTable('essentials_leaves')) {
        $this->markTestSkipped('Tabelas do Essentials ausentes nesta lane: o controle não tem o que medir.');
    }
    $svc = perApuracaoComGuarda(true);
    $c = new Colaborador();
    $c->business_id = PER_BIZ;
    $c->user_id = 123456789;
    $a = new ApuracaoDia();
    $a->business_id = PER_BIZ;

    $n = perQueriesEssentials(function () use ($svc, $a, $c) {
        $svc->aplicarFeriado($a, $c, CarbonBase::parse('2099-01-05'));
        $svc->aplicarLicencas($a, $c, CarbonBase::parse('2099-01-05'));
    });

    expect($n)->toBeGreaterThanOrEqual(2);
});

it('a guarda real responde pelo schema: tabela inexistente é falso', function () {
    $g = new EssentialsDisponivel();

    expect($g->tem('essentials_tabela_que_nao_existe_' . uniqid()))->toBeFalse();
    expect($g->tem('ponto_push_envios'))->toBeTrue();
});
