<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Contracts\Atendimento\CanalDoUsuarioWhatsapp;
use App\Contracts\Atendimento\RecebeMensagemDoDono;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\User as Autenticavel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\MotorController;
use Modules\Forja\Jobs\Motor\RespostaDaJanaAoDonoJob;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular;
use Modules\Forja\Services\Motor\Celular\CodigoDoCartao;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Celular\RespostaDoDonoNoWhatsapp;

uses(Tests\TestCase::class);

/**
 * US-FORJA-014 — o dono recebe os avisos do motor no WhatsApp dele e abre os cartões de lá.
 *
 * - Resumo da manhã na hora que o dono escolheu (`hora_resumo`), no fuso da empresa, uma vez por dia.
 * - Check-in de 3 em 3 horas (09h–22h) só com cartão urgente que ainda não foi ao WhatsApp.
 * - Chave da empresa desligada por padrão; a do sistema é só de emergência.
 * - Mensagem do dono sem código, resumo nem pergunta devolve um link novo e não decide nada (o código do
 *   cartão é coberto em MotorCodigoDoCartaoTest.php, UC-MOTOR-378 a 389).
 *
 * O canal é FALSO em todos os casos (dublê de `AvisaUsuarioWhatsapp`): nenhuma mensagem sai.
 * Duas empresas (1 e 2, nunca a 4). Donos: usuário 7 na empresa 1 e 8 na empresa 2 (dublê de
 * DonoDaEmpresa: a lane sqlite não tem as tabelas de papéis). Era-sqlite: tabelas sintéticas.
 * Casos em Resources/js/Pages/Forja/Motor/Index.casos.md (UC-MOTOR-170..175 e 178).
 *
 * @covers-us US-FORJA-014
 */
function waDonoMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_510000_motor_fase4_aviso_dono_celular.php',
        require $dir.'2026_12_12_600000_motor_avisos_whatsapp_do_dono.php',
    ];
}

function waDonoDerrubar(): void
{
    foreach (array_reverse(waDonoMigrations()) as $m) {
        $m->down();
    }
    Schema::dropIfExists('business');
}

function waDonoMontar(): void
{
    waDonoDerrubar();
    foreach (waDonoMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
        $t->unsignedInteger('owner_id')->nullable();
        $t->string('time_zone')->nullable();
    });
}

function waDonoDonos(): DonoDaEmpresa
{
    return new class extends DonoDaEmpresa {
        public function confere(int $businessId, int $userId): bool
        {
            return ([1 => 7, 2 => 8, 98 => 7, 99 => 8][$businessId] ?? null) === $userId;
        }

        public function doNegocio(int $businessId): ?int
        {
            return [1 => 7, 2 => 8, 98 => 7, 99 => 8][$businessId] ?? null;
        }
    };
}

/** Canal falso: guarda o que seria mandado e devolve o resultado pedido. */
function waDonoCanal(bool $enviado = true, ?string $motivo = null): object
{
    return new class($enviado, $motivo) implements AvisaUsuarioWhatsapp {
        /** @var list<array{business_id: int, user_id: int, texto: string, gravado: string}> */
        public array $chamadas = [];

        public function __construct(private bool $enviado, private ?string $motivo) {}

        public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array
        {
            $this->chamadas[] = ['business_id' => $businessId, 'user_id' => $userId, 'texto' => $texto, 'gravado' => $gravado];

            return ['enviado' => $this->enviado, 'motivo' => $this->motivo];
        }
    };
}

/** @param  array<string, mixed>  $extra */
function waDonoTarefa(int $biz, string $titulo, float $valor, array $extra = []): Tarefa
{
    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-14',
        'objetivo'     => 'caixa',
        'acao_tipo'    => 'cobrar_cliente',
        'acao_chave'   => 'cobrar_cliente:teste',
        'chave'        => 'cliente:'.md5($titulo),
        'titulo'       => $titulo,
        'explicacao'   => ['cliente' => $titulo],
        'rs_em_jogo'   => $valor,
        'chance'       => 0.5,
        'urgencia'     => 1.0,
        'minutos_dono' => 3,
        'risco'        => 0.1,
        'pontuacao'    => 150.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ], $extra));
}

function waDonoLigar(int $biz, string $hora = '07:30'): void
{
    Politica::query()->updateOrCreate(['business_id' => $biz], ['ligado' => true, 'resumo_whatsapp' => true, 'hora_resumo' => $hora]);
}

/** Hora de parede em Brasília. */
function waDonoEm(string $quando): CarbonImmutable
{
    return CarbonImmutable::parse($quando, 'America/Sao_Paulo');
}

function waDonoResumo(int $biz, string $quando): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(AvisoAoDonoNoCelular::class)->resumoDaManha($biz, waDonoEm($quando)));
}

function waDonoCheckIn(int $biz, string $quando): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(AvisoAoDonoNoCelular::class)->checkIn($biz, waDonoEm($quando)));
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    // Segunda-feira, 2026-12-14.
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'UTC'));
    config([
        'projectmgmt.motor.aviso_dono_celular'          => true,
        'projectmgmt.motor.aviso_dono_horario'          => ['dias' => [1, 2, 3, 4, 5, 6, 7], 'de' => '09:00', 'ate' => '22:00'],
        'projectmgmt.motor.aviso_dono_checkin_horas'    => 3,
        'projectmgmt.motor.aviso_dono_resumo_janela_horas' => 3,
        'projectmgmt.motor.aviso_dono_resposta_minutos' => 2,
        'projectmgmt.motor.celular_link_horas'          => 12,
    ]);
    waDonoMontar();
    app()->instance(DonoDaEmpresa::class, waDonoDonos());
    DB::table('business')->insert([
        ['id' => 1, 'name' => 'Gráfica Um', 'owner_id' => 7, 'time_zone' => 'America/Sao_Paulo'],
        ['id' => 2, 'name' => 'Gráfica Dois', 'owner_id' => 8, 'time_zone' => 'America/Manaus'],
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    waDonoDerrubar();
});

it('UC-MOTOR-170 · resumo da manhã sai na hora escolhida, uma vez por dia, com o que precisa do dono primeiro, os totais e um link novo', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    waDonoLigar(1, '07:30');
    $urgente = waDonoTarefa(1, 'Cobrar Ana Souza', 3500.0, ['aviso' => 'imediato', 'pontuacao' => 90.0]);
    waDonoTarefa(1, 'Cobrar Carla Dias', 200.0, ['pontuacao' => 300.0]);
    waDonoTarefa(1, 'Repor papel couché', 900.0, ['acao_tipo' => 'repor_estoque', 'acao_chave' => 'repor_estoque:teste']);
    waDonoTarefa(1, 'Cobrar controle', 5000.0, ['grupo' => Tarefa::GRUPO_CONTROLE]);

    expect(waDonoResumo(1, '2026-12-14 07:29')['status'])->toBe('fora_do_horario')
        ->and(waDonoResumo(1, '2026-12-14 10:30')['status'])->toBe('fora_do_horario') // passou da janela de 3 h
        ->and($canal->chamadas)->toBe([]);

    $r = waDonoResumo(1, '2026-12-14 07:30');
    expect($r['status'])->toBe('avisado')->and($r['quantidade'])->toBe(3)->and($r['total'])->toBe(3700.0);
    expect($canal->chamadas)->toHaveCount(1);
    $c = $canal->chamadas[0];
    expect($c['business_id'])->toBe(1)->and($c['user_id'])->toBe(7)
        ->and($c['texto'])->toStartWith('Bom dia!')
        // O urgente vem primeiro, mesmo com nota menor.
        ->and($c['texto'])->toContain('Primeiro: Cobrar Ana Souza (R$ 3.500,00).')
        ->and($c['texto'])->toContain('Você tem 2 cobranças para aprovar hoje, total R$ 3.700,00, e mais 1 decisão.')
        ->and($c['texto'])->toContain('/forja/motor/celular/entrar/1/7', 'signature=', AvisoAoDonoNoCelular::NAO_APROVA)
        ->and($c['texto'])->not->toContain('Cobrar controle')
        ->and($c['gravado'])->not->toContain('signature=')
        ->and($c['gravado'])->toContain(AvisoAoDonoNoCelular::MARCA_LINK);

    // Uma vez por dia; o urgente que foi no resumo fica marcado.
    expect(waDonoResumo(1, '2026-12-14 08:15')['status'])->toBe('ja_avisado')
        ->and($canal->chamadas)->toHaveCount(1)
        ->and($urgente->refresh()->avisada_dono_em)->not->toBeNull();
    $linha = DB::table('forja_motor_avisos_dono')->where('business_id', 1)->first();
    expect($linha->tipo)->toBe('resumo')->and($linha->resultado)->toBe('enviado');

    // No dia seguinte, outro resumo.
    expect(waDonoResumo(1, '2026-12-15 07:45')['status'])->toBe('avisado');
});

it('UC-MOTOR-170 · a hora do resumo é a do fuso da empresa e só aceita as horas que a tela oferece', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    waDonoLigar(2, '07:30'); // empresa 2 em Manaus (1 h atrás de Brasília)
    waDonoTarefa(2, 'Cobrar cliente da Dois', 700.0);

    expect(waDonoResumo(2, '2026-12-14 07:30')['status'])->toBe('fora_do_horario') // 06:30 em Manaus
        ->and(waDonoResumo(2, '2026-12-14 08:30')['status'])->toBe('avisado');      // 07:30 em Manaus
    expect($canal->chamadas[0]['user_id'])->toBe(8)->and($canal->chamadas[0]['business_id'])->toBe(2);

    expect(AvisoAoDonoNoCelular::horariosDoResumo())->toContain('06:00', '07:30', '11:30')
        ->and(AvisoAoDonoNoCelular::horariosDoResumo())->not->toContain('05:30')
        ->and(AvisoAoDonoNoCelular::horariosDoResumo())->not->toContain('12:00')
        ->and(AvisoAoDonoNoCelular::horaDoResumo('03:00'))->toBe('06:00')
        ->and(AvisoAoDonoNoCelular::fusoDaEmpresa(2))->toBe('America/Manaus');
    DB::table('business')->where('id', 1)->update(['time_zone' => 'Lugar/Inventado']);
    expect(AvisoAoDonoNoCelular::fusoDaEmpresa(1))->toBe('America/Sao_Paulo');
});

it('UC-MOTOR-171 · com o aviso desligado na empresa (padrão) nada sai, e a chave geral desliga todas', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    waDonoTarefa(1, 'Cobrar Ana Souza', 3500.0, ['aviso' => 'imediato']);

    // Padrão: a empresa nunca ligou.
    expect(waDonoResumo(1, '2026-12-14 07:30')['status'])->toBe('desligado_empresa')
        ->and(waDonoCheckIn(1, '2026-12-14 09:30')['status'])->toBe('desligado_empresa');
    Politica::query()->updateOrCreate(['business_id' => 1], ['ligado' => true]);
    expect(waDonoResumo(1, '2026-12-14 07:30')['status'])->toBe('desligado_empresa');
    // Ligar na empresa 2 não liga na 1.
    waDonoLigar(2);
    expect(waDonoCheckIn(1, '2026-12-14 09:30')['status'])->toBe('desligado_empresa');
    // O comando não passa pela empresa desligada.
    $this->artisan('forja:motor:aviso-celular', ['--business' => 'all'])->assertExitCode(0);
    expect(collect($canal->chamadas)->pluck('business_id')->all())->not->toContain(1);

    // Com a empresa ligada mas o motor dela desligado, nada.
    waDonoLigar(1);
    Politica::query()->where('business_id', 1)->update(['ligado' => false]);
    expect(waDonoResumo(1, '2026-12-14 07:30')['status'])->toBe('motor_desligado');

    // Chave geral de emergência desliga todo mundo.
    Politica::query()->where('business_id', 1)->update(['ligado' => true]);
    config(['projectmgmt.motor.aviso_dono_celular' => false]);
    expect(waDonoResumo(1, '2026-12-14 07:30')['status'])->toBe('desligado_sistema')
        ->and(waDonoCheckIn(1, '2026-12-14 09:30')['status'])->toBe('desligado_sistema');

    expect(collect($canal->chamadas)->where('business_id', 1)->count())->toBe(0)
        // Só os avisos do WhatsApp: o aviso no app (app_resumo/app_urgente) vale com o motor ligado e tem chave própria.
        ->and(DB::table('forja_motor_avisos_dono')->where('business_id', 1)->where('tipo', 'not like', 'app_%')->count())->toBe(0);

    // O padrão do módulo: chave geral ligada, quem decide é a empresa.
    $cfg = require base_path('Modules/Forja/Config/config.php');
    expect($cfg['motor']['aviso_dono_celular'])->toBeTrue();
});

it('UC-MOTOR-172 · check-in de 3 em 3 horas só com cartão urgente novo, sem repetir o mesmo cartão', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    waDonoLigar(1, '07:30');
    waDonoTarefa(1, 'Cobrar comum', 300.0); // não urgente: nunca puxa check-in
    expect(waDonoCheckIn(1, '2026-12-14 09:10')['status'])->toBe('nada_novo');

    $a = waDonoTarefa(1, 'NF-e 123 rejeitada', 0.0, ['aviso' => 'imediato', 'acao_tipo' => 'corrigir_nfe_rejeitada', 'acao_chave' => 'corrigir_nfe_rejeitada:teste']);
    expect(waDonoCheckIn(1, '2026-12-14 08:59')['status'])->toBe('fora_do_horario');
    $r = waDonoCheckIn(1, '2026-12-14 09:40');
    expect($r['status'])->toBe('avisado')->and($r['janela'])->toBe('09:00')->and($r['quantidade'])->toBe(1);
    expect($canal->chamadas[0]['texto'])->toStartWith('Novo e urgente no motor: NF-e 123 rejeitada.')
        ->and($canal->chamadas[0]['texto'])->toContain('signature=', AvisoAoDonoNoCelular::NAO_APROVA)
        ->and($a->refresh()->avisada_dono_em)->not->toBeNull();

    // Mesmo bloco de 3 h: não manda outro, nem com cartão novo.
    $b = waDonoTarefa(1, 'Título grande vence hoje', 9000.0, ['aviso' => 'imediato', 'acao_tipo' => 'lembrar_titulo_grande', 'acao_chave' => 'lembrar_titulo_grande:teste']);
    expect(waDonoCheckIn(1, '2026-12-14 11:55')['status'])->toBe('ja_avisado')->and($canal->chamadas)->toHaveCount(1);

    // Próximo bloco: só o B, o A não se repete.
    $r = waDonoCheckIn(1, '2026-12-14 12:00');
    expect($r['status'])->toBe('avisado')->and($r['janela'])->toBe('12:00')->and($r['quantidade'])->toBe(1)
        ->and($canal->chamadas[1]['texto'])->toContain('Título grande vence hoje (R$ 9.000,00)')
        ->and($canal->chamadas[1]['texto'])->not->toContain('NF-e 123')
        ->and($b->refresh()->avisada_dono_em)->not->toBeNull();

    // Nada novo depois: não manda; às 22h já está fora da faixa.
    expect(waDonoCheckIn(1, '2026-12-14 15:05')['status'])->toBe('nada_novo')
        ->and(waDonoCheckIn(1, '2026-12-14 22:00')['status'])->toBe('fora_do_horario')
        ->and($canal->chamadas)->toHaveCount(2);

    // O urgente que foi no resumo da manhã não volta no check-in.
    $c = waDonoTarefa(1, 'OS 55 atrasada', 0.0, ['aviso' => 'imediato', 'acao_tipo' => 'avisar_atraso_os', 'acao_chave' => 'avisar_atraso_os:teste']);
    expect(waDonoResumo(1, '2026-12-15 07:30')['status'])->toBe('avisado')
        ->and($c->refresh()->avisada_dono_em)->not->toBeNull()
        ->and(waDonoCheckIn(1, '2026-12-15 09:05')['status'])->toBe('nada_novo');

    // Canal falhou: o cartão não fica marcado e volta no próximo bloco.
    app()->instance(AvisaUsuarioWhatsapp::class, waDonoCanal(false, 'sem_canal'));
    $d = waDonoTarefa(1, 'Certificado vence amanhã', 0.0, ['aviso' => 'imediato', 'acao_tipo' => 'renovar_certificado', 'acao_chave' => 'renovar_certificado:teste']);
    expect(waDonoCheckIn(1, '2026-12-15 12:10')['resultado'])->toBe('sem_canal')
        ->and($d->refresh()->avisada_dono_em)->toBeNull();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    expect(waDonoCheckIn(1, '2026-12-15 15:10')['status'])->toBe('avisado')
        ->and($d->refresh()->avisada_dono_em)->not->toBeNull();
});

it('UC-MOTOR-173 · celular do dono igual ao número do canal: nada sai e a tela diz que o celular precisa ser diferente', function () {
    // O canal de verdade recusa (Modules/Whatsapp/Tests/Feature/AvisoAoDonoWhatsappTest.php); aqui, a resposta dele.
    $canal = waDonoCanal(false, 'mesmo_numero_do_canal');
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    app()->instance(CanalDoUsuarioWhatsapp::class, new class implements CanalDoUsuarioWhatsapp {
        public function situacao(int $businessId, int $userId): array
        {
            return ['pronto' => false, 'motivo' => 'mesmo_numero_do_canal'];
        }

        public function reservar(int $businessId, int $userId): array
        {
            return $this->situacao($businessId, $userId);
        }

        public function celularSugerido(int $businessId, int $userId): ?string
        {
            return null;
        }

        public function confirmarCelular(int $businessId, int $userId, string $celular): array
        {
            return $this->situacao($businessId, $userId);
        }
    });
    waDonoLigar(1, '07:30');
    $t = waDonoTarefa(1, 'Cobrar Ana Souza', 3500.0, ['aviso' => 'imediato']);

    $r = waDonoResumo(1, '2026-12-14 07:30');
    expect($r['resultado'])->toBe('mesmo_numero_do_canal')
        ->and($t->refresh()->avisada_dono_em)->toBeNull()
        ->and(AvisoAoDonoNoCelular::ultimoResultado(1))->toBe('mesmo_numero_do_canal')
        ->and(AvisoAoDonoNoCelular::ultimoResultado(2))->toBeNull();

    // Ligar na tela: grava a escolha e mostra o que falta, com a frase do dono.
    $dono = new class extends Autenticavel {
        public function hasRole(string $papel): bool
        {
            return $papel === 'Admin#1';
        }

        public function can($abilities, $arguments = []): bool
        {
            return false;
        }
    };
    $dono->setAttribute('id', 7);
    $req = Request::create('/forja/motor/aviso-celular', 'POST', ['ligado' => true, 'hora' => '08:00']);
    $sessao = app('session')->driver();
    $sessao->put('user.business_id', 1);
    $req->setLaravelSession($sessao);
    $req->setUserResolver(fn () => $dono);
    app(MotorController::class)->avisoCelular($req);

    $erros = session('errors');
    expect($erros)->not->toBeNull()
        ->and((string) $erros->first('aviso_celular'))->toContain('o celular do dono precisa ser diferente do número do canal');
    $p = Politica::query()->where('business_id', 1)->first();
    expect($p->resumo_whatsapp)->toBeTrue()->and($p->hora_resumo)->toBe('08:00');
    expect(MotorController::motivoDoCanal('mesmo_numero_do_canal'))->toBe('o celular do dono precisa ser diferente do número do canal');

    // Hora fora da lista é recusada.
    $ruim = Request::create('/forja/motor/aviso-celular', 'POST', ['ligado' => true, 'hora' => '03:00']);
    $ruim->setLaravelSession($sessao);
    $ruim->setUserResolver(fn () => $dono);
    expect(fn () => app(MotorController::class)->avisoCelular($ruim))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('UC-MOTOR-174 · o dono responde no WhatsApp sem código e recebe um link novo; a resposta não decide nada', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    waDonoLigar(1);
    $t = waDonoTarefa(1, 'Cobrar Ana Souza', 3500.0);

    // O Whatsapp chama pelo contrato, agora com o texto (vazio = sem texto: só o link).
    expect(app(RecebeMensagemDoDono::class))->toBeInstanceOf(RespostaDoDonoNoWhatsapp::class);
    $m = new \ReflectionMethod(RecebeMensagemDoDono::class, 'mensagemDoDono');
    expect(array_map(fn ($p) => $p->getName(), $m->getParameters()))->toBe(['businessId', 'userId', 'texto', 'mensagemId']);

    app(RecebeMensagemDoDono::class)->mensagemDoDono(1, 7);
    expect($canal->chamadas)->toHaveCount(1)
        ->and($canal->chamadas[0]['user_id'])->toBe(7)
        ->and($canal->chamadas[0]['texto'])->toStartWith('Aqui está o link novo para os seus cartões: 1 esperando por você.')
        ->and($canal->chamadas[0]['texto'])->toContain('signature=', AvisoAoDonoNoCelular::NAO_APROVA);
    $t->refresh();
    expect($t->status)->toBe(Tarefa::PROPOSTA)->and($t->decidida_por)->toBeNull()->and($t->aprovacao_id)->toBeNull();

    // Dentro de 2 min não manda outro; depois, sim.
    $responder = fn (int $biz, int $user, CarbonImmutable $quando) => app(ContextoEmpresa::class)
        ->comEmpresa($biz, fn () => app(AvisoAoDonoNoCelular::class)->responderAoDono($biz, $user, $quando));
    $agora = CarbonImmutable::now();
    expect($responder(1, 7, $agora->addSeconds(30))['status'])->toBe('muito_cedo')
        ->and($responder(1, 7, $agora->addMinutes(3))['status'])->toBe('avisado');

    // Quem não é o dono, ou o dono de outra empresa, não recebe.
    waDonoLigar(2);
    expect($responder(1, 8, $agora->addMinutes(6))['status'])->toBe('nao_e_o_dono')
        ->and($responder(2, 7, $agora->addMinutes(6))['status'])->toBe('nao_e_o_dono');
    // Empresa com o aviso desligado não responde.
    Politica::query()->where('business_id', 2)->update(['resumo_whatsapp' => false]);
    expect($responder(2, 8, $agora->addMinutes(6))['status'])->toBe('desligado_empresa');
    expect(collect($canal->chamadas)->pluck('user_id')->unique()->all())->toBe([7]);
});

it('UC-MOTOR-175 · isolamento: cartões e avisos de uma empresa nunca vão ao dono de outra', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    waDonoLigar(1, '07:30');
    waDonoLigar(2, '06:30'); // 06:30 em Manaus = 07:30 em Brasília
    waDonoTarefa(1, 'Cobrar cliente da Um', 1000.0, ['aviso' => 'imediato']);
    $daDois = waDonoTarefa(2, 'Cobrar cliente da Dois', 2000.0, ['aviso' => 'imediato']);

    $r = app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(AvisoAoDonoNoCelular::class)->rodada(1, waDonoEm('2026-12-14 07:30')));
    expect($r['resumo']['status'])->toBe('avisado')->and($r['checkin']['status'])->toBe('resumo_no_lugar');
    expect($canal->chamadas)->toHaveCount(1)
        ->and($canal->chamadas[0]['business_id'])->toBe(1)->and($canal->chamadas[0]['user_id'])->toBe(7)
        ->and($canal->chamadas[0]['texto'])->toContain('Cobrar cliente da Um')
        ->and($canal->chamadas[0]['texto'])->not->toContain('Cobrar cliente da Dois')
        ->and($canal->chamadas[0]['texto'])->toContain('/entrar/1/7');
    // O aviso da empresa 1 não marca nem conta o cartão da 2.
    expect($daDois->refresh()->avisada_dono_em)->toBeNull()
        ->and(DB::table('forja_motor_avisos_dono')->where('business_id', 2)->count())->toBe(0);

    // O comando, com as duas ligadas, avisa cada dono só com o que é da empresa dele.
    Carbon::setTestNow(Carbon::parse('2026-12-14 10:30:00', 'UTC')); // 07:30 em Brasília
    $this->artisan('forja:motor:aviso-celular', ['--business' => 'all'])->assertExitCode(0);
    $da2 = collect($canal->chamadas)->firstWhere('business_id', 2);
    expect($da2)->not->toBeNull()
        ->and($da2['user_id'])->toBe(8)
        ->and($da2['texto'])->toContain('Cobrar cliente da Dois', '/entrar/2/8')
        ->and($da2['texto'])->not->toContain('Cobrar cliente da Um');
});

it('UC-MOTOR-178 · sem celular, a tela traz o número que o sistema conhece e só o dono confirma, sem formulário', function () {
    $canal = new class implements CanalDoUsuarioWhatsapp {
        /** @var list<array{int, int, string}> */
        public array $confirmados = [];

        public bool $temCelular = false;

        public function situacao(int $businessId, int $userId): array
        {
            return $this->temCelular ? ['pronto' => true, 'motivo' => null] : ['pronto' => false, 'motivo' => 'sem_celular'];
        }

        public function reservar(int $businessId, int $userId): array
        {
            return $this->situacao($businessId, $userId);
        }

        public function celularSugerido(int $businessId, int $userId): ?string
        {
            return $businessId === 1 && $userId === 7 ? '5548997775555' : null;
        }

        public function confirmarCelular(int $businessId, int $userId, string $celular): array
        {
            $this->confirmados[] = [$businessId, $userId, $celular];
            $this->temCelular = true;

            return $this->situacao($businessId, $userId);
        }
    };
    app()->instance(CanalDoUsuarioWhatsapp::class, $canal);
    waDonoLigar(1, '07:30');

    // A tela: o número pronto, formatado, e o Confirmar só para o dono.
    $tela = new ReflectionMethod(MotorController::class, 'avisoParaTela');
    $doDono = $tela->invoke(app(MotorController::class), 1, 7);
    expect($doDono['problema'])->toBe('confirme o seu celular aqui embaixo')
        ->and($doDono['celular'])->toBe(['valor' => '5548997775555', 'tela' => '(48) 99777-5555', 'confirma' => true])
        ->and($tela->invoke(app(MotorController::class), 1, 99)['celular']['confirma'])->toBeFalse();
    expect(MotorController::celularParaTela('48 3222-1111'))->toBe('48 3222-1111');

    $pedido = function (int $quem) {
        $u = new class extends Autenticavel {
            public function hasRole(string $papel): bool
            {
                return $papel === 'Admin#1';
            }

            public function can($abilities, $arguments = []): bool
            {
                return false;
            }
        };
        $u->setAttribute('id', $quem);
        $req = Request::create('/forja/motor/aviso-celular/celular', 'POST', ['celular' => '5548997775555']);
        $sessao = app('session')->driver();
        $sessao->put('user.business_id', 1);
        $req->setLaravelSession($sessao);
        $req->setUserResolver(fn () => $u);

        return $req;
    };

    // Outro administrador da empresa não confirma o celular do dono.
    app(MotorController::class)->confirmarCelular($pedido(99));
    expect($canal->confirmados)->toBe([])
        ->and((string) session('errors')->first('aviso_celular'))->toContain('Só o dono cadastrado');

    // O dono confirma com um toque: o canal recebe o número da tela.
    session()->forget('errors');
    app(MotorController::class)->confirmarCelular($pedido(7));
    expect($canal->confirmados)->toBe([[1, 7, '5548997775555']])
        ->and(session('status')['msg'] ?? null)->toContain('Celular confirmado')
        ->and($tela->invoke(app(MotorController::class), 1, 7)['celular'])->toBeNull();
});

/**
 * UC-MOTOR-474: as tabelas que a Jana usa no WhatsApp do dono (conversa da tela única e pessoas) e um
 * dublê do contrato do chat, que guarda as chamadas e devolve a resposta pedida (ou falha).
 */
function waDonoJana(?string $resposta = 'Resposta da Jana', bool $falha = false): object
{
    config(['activitylog.enabled' => false]);
    foreach (['jana_conversas', 'users'] as $t) {
        Schema::dropIfExists($t);
    }
    Schema::create('jana_conversas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('titulo')->nullable();
        $t->string('status')->default('ativa');
        $t->timestamp('iniciada_em')->nullable();
        $t->timestamps();
    });
    Schema::create('users', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id')->nullable();
        $t->string('first_name');
        $t->timestamp('deleted_at')->nullable();
    });
    DB::table('users')->insert([['id' => 7, 'business_id' => 98, 'first_name' => 'Dono Um'], ['id' => 8, 'business_id' => 99, 'first_name' => 'Dono Dois']]);
    // Empresas fictícias de teste (ADR 0358): 98 e 99.
    DB::table('business')->insertOrIgnore([
        ['id' => 98, 'name' => 'Empresa Teste 98', 'owner_id' => 7, 'time_zone' => 'America/Sao_Paulo'],
        ['id' => 99, 'name' => 'Empresa Teste 99', 'owner_id' => 8, 'time_zone' => 'America/Sao_Paulo'],
    ]);

    $chat = new class($resposta, $falha) implements \App\Contracts\Chat\ChatAssistente {
        /** @var list<array{user_id: int, business_id: int, texto: string, conversa_id: ?string}> */
        public array $chamadas = [];

        public function __construct(private ?string $resposta, private bool $falha) {}

        public function enviar(\App\User $user, int $businessId, string $texto, ?string $conversaId): ?array
        {
            $this->chamadas[] = ['user_id' => (int) $user->id, 'business_id' => $businessId, 'texto' => $texto, 'conversa_id' => $conversaId];
            if ($this->falha) {
                throw new \RuntimeException('Jana fora do ar');
            }

            return $this->resposta === null ? null : ['conversa_id' => (string) $conversaId, 'texto' => $this->resposta, 'criada_em' => null];
        }

        public function historico(\App\User $user, int $businessId, string $conversaId): ?array
        {
            return [];
        }
    };
    app()->instance(\App\Contracts\Chat\ChatAssistente::class, $chat);

    return $chat;
}

function waDonoJanaDerrubar(): void
{
    foreach (['jana_conversas', 'users', CodigoDoCartao::TABELA] as $t) {
        Schema::dropIfExists($t);
    }
}

it('UC-MOTOR-474 · texto livre do dono vai para a Jana e a resposta volta só para ele, na conversa aberta', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $chat = waDonoJana();
    waDonoLigar(98);
    waDonoLigar(99);
    $t = waDonoTarefa(98, 'Cobrar Ana Souza', 3500.0);
    // A conversa aberta do dono na tela única, e uma de outra empresa, mais nova, que não pode ser usada.
    $aberta = DB::table('jana_conversas')->insertGetId(['business_id' => 98, 'user_id' => 7, 'titulo' => 'Conversa da tela', 'status' => 'ativa', 'iniciada_em' => '2026-12-14 08:00:00']);
    DB::table('jana_conversas')->insert(['business_id' => 99, 'user_id' => 8, 'titulo' => 'Da Dois', 'status' => 'ativa', 'iniciada_em' => '2026-12-14 09:00:00']);

    expect(RespostaDoDonoNoWhatsapp::janaLigada(98))->toBeTrue()
        ->and(RespostaDoDonoNoWhatsapp::janaLigada(0))->toBeFalse();

    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'quanto vendi hoje?');
    expect($chat->chamadas)->toBe([['user_id' => 7, 'business_id' => 98, 'texto' => 'quanto vendi hoje?', 'conversa_id' => (string) $aberta]])
        ->and($canal->chamadas)->toHaveCount(1)
        ->and($canal->chamadas[0]['business_id'])->toBe(98)
        ->and($canal->chamadas[0]['user_id'])->toBe(7)
        ->and($canal->chamadas[0]['texto'])->toBe('Resposta da Jana');

    // "oi" também vai para a Jana (antes ia o link).
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'oi');
    expect($chat->chamadas)->toHaveCount(2)->and($canal->chamadas[1]['texto'])->toBe('Resposta da Jana');

    // Sem conversa aberta, abre uma da empresa e do dono, como a tela faz.
    DB::table('jana_conversas')->where('id', $aberta)->update(['status' => 'arquivada']);
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'e os boletos?');
    $nova = DB::table('jana_conversas')->where('business_id', 98)->where('user_id', 7)->where('status', 'ativa')->first();
    expect($nova)->not->toBeNull()
        ->and($nova->titulo)->toBe('Nova conversa')
        ->and($chat->chamadas[2]['conversa_id'])->toBe((string) $nova->id);

    // A resposta da Jana não decide nada, e nada sai para outra pessoa.
    $t->refresh();
    expect($t->status)->toBe(Tarefa::PROPOSTA)->and($t->decidida_por)->toBeNull()->and($t->aprovacao_id)->toBeNull()
        ->and(collect($canal->chamadas)->pluck('user_id')->unique()->all())->toBe([7])
        ->and(DB::table('forja_motor_avisos_dono')->where('business_id', 98)->where('tipo', AvisoAoDonoNoCelular::TIPO_CONVERSA)->count())->toBe(3);
    waDonoJanaDerrubar();
});

it('UC-MOTOR-474 · código de cartão, "resumo" e "link" seguem como antes, e a Jana não é chamada', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $chat = waDonoJana();
    (require base_path('Modules/Forja/Database/Migrations/2026_12_14_200000_create_forja_motor_codigos_cartao_table.php'))->up();
    waDonoLigar(98);
    waDonoTarefa(98, 'Cobrar Ana Souza', 3500.0);

    // Código de cartão: a regra do código responde (aqui, código que não existe).
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'aprova ABC4');
    expect($canal->chamadas)->toHaveCount(1)
        ->and($canal->chamadas[0]['texto'])->toStartWith('Não achei o código ABC4.');

    // "resumo": o resumo do dia.
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'manda o resumo');
    expect($canal->chamadas)->toHaveCount(2)
        ->and($canal->chamadas[1]['texto'])->toStartWith('Resumo do motor de hoje.');

    // "link": o link novo, como sempre.
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'Manda o link');
    expect($canal->chamadas)->toHaveCount(3)
        ->and($canal->chamadas[2]['texto'])->toStartWith('Aqui está o link novo para os seus cartões')
        ->and($canal->chamadas[2]['texto'])->toContain('signature=');

    expect($chat->chamadas)->toBe([]);
    waDonoJanaDerrubar();
});

it('UC-MOTOR-474 · [T0] vale para toda empresa, sem chave (decisão [W] 2026-12-17); e quem não é o dono não aciona a Jana', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $chat = waDonoJana();
    config(['feature-flags.forced_on' => '']);
    waDonoLigar(98);
    waDonoTarefa(98, 'Cobrar Ana Souza', 3500.0);

    // Sem nenhuma chave ligada, a Jana atende toda empresa válida.
    expect(RespostaDoDonoNoWhatsapp::janaLigada(98))->toBeTrue()
        ->and(RespostaDoDonoNoWhatsapp::janaLigada(99))->toBeTrue()
        ->and(RespostaDoDonoNoWhatsapp::janaLigada(0))->toBeFalse();

    // Quem não é o dono, o dono de outra empresa e a empresa com o aviso desligado não acionam a Jana.
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 8, 'quanto vendi hoje?');
    app(RecebeMensagemDoDono::class)->mensagemDoDono(99, 7, 'quanto vendi hoje?');
    app(RecebeMensagemDoDono::class)->mensagemDoDono(99, 8, 'quanto vendi hoje?'); // empresa 99 sem o aviso ligado

    expect($chat->chamadas)->toBe([])
        ->and($canal->chamadas)->toBe([])
        ->and(DB::table('jana_conversas')->count())->toBe(0);
    waDonoJanaDerrubar();
});

it('UC-MOTOR-474 · a Jana falhar devolve a frase de falha ao dono', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    waDonoLigar(98);
    $falha = 'Não consegui responder agora. Abra os cartões pelo link ou tente de novo daqui a pouco.';

    // Exceção na Jana.
    $chat = waDonoJana(falha: true);
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'quanto vendi hoje?');
    expect($chat->chamadas)->toHaveCount(1)
        ->and($canal->chamadas)->toHaveCount(1)
        ->and($canal->chamadas[0]['user_id'])->toBe(7)
        ->and($canal->chamadas[0]['texto'])->toBe($falha);

    // A Jana não devolve nada (conversa não achada).
    $chat = waDonoJana(resposta: null);
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'e amanhã?');
    expect($chat->chamadas)->toHaveCount(1)
        ->and($canal->chamadas)->toHaveCount(2)
        ->and($canal->chamadas[1]['texto'])->toBe($falha);
    waDonoJanaDerrubar();
});

it('UC-MOTOR-475 · [T0] a pergunta à Jana vai para a fila com a empresa e o dono da mensagem, e a repetida não vai de novo', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $chat = waDonoJana();
    waDonoLigar(98);
    waDonoLigar(99);

    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'quanto vendi hoje?', 'wamid.A1');
    app(RecebeMensagemDoDono::class)->mensagemDoDono(99, 8, 'e os boletos?', 'wamid.B1');

    // A mensagem recebida não espera a Jana: nada foi perguntado nem respondido ainda.
    expect($chat->chamadas)->toBe([])->and($canal->chamadas)->toBe([]);
    \Illuminate\Support\Facades\Queue::assertPushedOn('forja-motor', RespostaDaJanaAoDonoJob::class);
    \Illuminate\Support\Facades\Queue::assertPushed(RespostaDaJanaAoDonoJob::class, 2);
    \Illuminate\Support\Facades\Queue::assertPushed(RespostaDaJanaAoDonoJob::class, fn ($j) => $j->businessId === 98 && $j->userId === 7 && $j->texto === 'quanto vendi hoje?');
    \Illuminate\Support\Facades\Queue::assertPushed(RespostaDaJanaAoDonoJob::class, fn ($j) => $j->businessId === 99 && $j->userId === 8 && $j->texto === 'e os boletos?');

    // A mesma mensagem entregue de novo (mesmo id) não vai à fila; outra mensagem com o mesmo texto vai.
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'quanto vendi hoje?', 'wamid.A1');
    \Illuminate\Support\Facades\Queue::assertPushed(RespostaDaJanaAoDonoJob::class, 2);
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'quanto vendi hoje?', 'wamid.A2');
    \Illuminate\Support\Facades\Queue::assertPushed(RespostaDaJanaAoDonoJob::class, 3);

    // Sem id da mensagem, o mesmo texto logo em seguida é a mesma mensagem.
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'e amanhã?');
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'e amanhã?');
    \Illuminate\Support\Facades\Queue::assertPushed(RespostaDaJanaAoDonoJob::class, 4);

    // Código, "resumo" e "link" seguem respondendo na hora, sem fila.
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'manda o resumo', 'wamid.R1');
    expect($canal->chamadas)->toHaveCount(1)->and($canal->chamadas[0]['texto'])->toStartWith('Resumo do motor de hoje');
    \Illuminate\Support\Facades\Queue::assertPushed(RespostaDaJanaAoDonoJob::class, 4);

    // Quem não é o dono não põe nada na fila.
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 8, 'quanto vendi hoje?', 'wamid.X9');
    \Illuminate\Support\Facades\Queue::assertPushed(RespostaDaJanaAoDonoJob::class, 4);
    waDonoJanaDerrubar();
});

it('UC-MOTOR-475 · [T0] o job, rodado, pergunta à Jana na conversa do dono e responde só a ele', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $chat = waDonoJana();
    waDonoLigar(98);
    waDonoLigar(99);
    $aberta = DB::table('jana_conversas')->insertGetId(['business_id' => 98, 'user_id' => 7, 'titulo' => 'Conversa da tela', 'status' => 'ativa', 'iniciada_em' => '2026-12-14 08:00:00']);
    DB::table('jana_conversas')->insert(['business_id' => 99, 'user_id' => 8, 'titulo' => 'Da Dois', 'status' => 'ativa', 'iniciada_em' => '2026-12-14 09:00:00']);

    app()->call([new RespostaDaJanaAoDonoJob(98, 7, 'quanto vendi hoje?'), 'handle']);
    expect($chat->chamadas)->toBe([['user_id' => 7, 'business_id' => 98, 'texto' => 'quanto vendi hoje?', 'conversa_id' => (string) $aberta]])
        ->and($canal->chamadas)->toHaveCount(1)
        ->and($canal->chamadas[0]['business_id'])->toBe(98)
        ->and($canal->chamadas[0]['user_id'])->toBe(7)
        ->and($canal->chamadas[0]['texto'])->toBe('Resposta da Jana');

    // Job com um usuário que não é o dono da empresa: a Jana pode até ser chamada, mas nada sai.
    app()->call([new RespostaDaJanaAoDonoJob(98, 8, 'oi'), 'handle']);
    expect($canal->chamadas)->toHaveCount(1)
        ->and(collect($canal->chamadas)->pluck('user_id')->unique()->all())->toBe([7]);

    // A Jana falhar dentro do job devolve a frase de falha ao dono.
    $chat = waDonoJana(falha: true);
    app()->call([new RespostaDaJanaAoDonoJob(98, 7, 'e amanhã?'), 'handle']);
    expect($canal->chamadas)->toHaveCount(2)
        ->and($canal->chamadas[1]['user_id'])->toBe(7)
        ->and($canal->chamadas[1]['texto'])->toBe(RespostaDoDonoNoWhatsapp::FALHA);

    expect((new \ReflectionClass(RespostaDaJanaAoDonoJob::class))->implementsInterface(\Illuminate\Contracts\Queue\ShouldQueue::class))->toBeTrue()
        ->and((new RespostaDaJanaAoDonoJob(98, 7, 'x'))->tries)->toBe(1);
    waDonoJanaDerrubar();
});

/** Preenche as respostas de conversa do dia do dono (no fuso da empresa), até `$quantas`. */
function waDonoConversasDoDia(int $biz, int $dono, int $quantas): void
{
    $data = CarbonImmutable::now()->setTimezone(AvisoAoDonoNoCelular::fusoDaEmpresa($biz))->toDateString();
    $linhas = [];
    for ($i = 0; $i < $quantas; $i++) {
        $linhas[] = ['business_id' => $biz, 'user_id' => $dono, 'data' => $data, 'tipo' => AvisoAoDonoNoCelular::TIPO_CONVERSA,
            'janela' => sprintf('T%04d', $i), 'quantidade' => 0, 'total' => 0, 'resultado' => 'enviado', 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table(AvisoAoDonoNoCelular::TABELA)->insert($linhas);
}

it('UC-MOTOR-474 · com o limite de respostas do dia já usado, a Jana não é chamada e nada sai', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $chat = waDonoJana();
    waDonoLigar(98);
    waDonoConversasDoDia(98, 7, AvisoAoDonoNoCelular::CONVERSAS_POR_DIA);

    expect(app(AvisoAoDonoNoCelular::class)->conversaNoLimiteDoDia(98, 7))->toBeTrue();
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'quanto vendi hoje?');

    // Zero chamadas à Jana, nenhuma conversa aberta e nenhuma mensagem: o mesmo `limite_do_dia` do aviso.
    expect($chat->chamadas)->toBe([])
        ->and($canal->chamadas)->toBe([])
        ->and(DB::table('jana_conversas')->count())->toBe(0)
        ->and(DB::table(AvisoAoDonoNoCelular::TABELA)->where('business_id', 98)->where('tipo', AvisoAoDonoNoCelular::TIPO_CONVERSA)->count())
        ->toBe(AvisoAoDonoNoCelular::CONVERSAS_POR_DIA)
        ->and(app(AvisoAoDonoNoCelular::class)->responderTextoAoDono(98, 7, 'x')['status'])->toBe('limite_do_dia');
    waDonoJanaDerrubar();
});

it('UC-MOTOR-474 · abaixo do limite do dia a Jana segue sendo chamada, e o limite de um dono não trava o de outra empresa', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $chat = waDonoJana();
    waDonoLigar(98);
    waDonoLigar(99);
    waDonoConversasDoDia(98, 7, AvisoAoDonoNoCelular::CONVERSAS_POR_DIA - 1);
    waDonoConversasDoDia(99, 8, AvisoAoDonoNoCelular::CONVERSAS_POR_DIA);

    expect(app(AvisoAoDonoNoCelular::class)->conversaNoLimiteDoDia(98, 7))->toBeFalse();
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'quanto vendi hoje?');
    expect($chat->chamadas)->toHaveCount(1)
        ->and($chat->chamadas[0]['business_id'])->toBe(98)
        ->and($canal->chamadas)->toHaveCount(1)
        ->and($canal->chamadas[0]['texto'])->toBe('Resposta da Jana');

    // A última do dia foi usada: a próxima não chama mais a Jana.
    app(RecebeMensagemDoDono::class)->mensagemDoDono(98, 7, 'e amanhã?');
    expect($chat->chamadas)->toHaveCount(1)->and($canal->chamadas)->toHaveCount(1);
    waDonoJanaDerrubar();
});

it('UC-MOTOR-474 · o job na fila também confere o limite: esgotado enquanto esperava, não chama a Jana', function () {
    $canal = waDonoCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $chat = waDonoJana();
    waDonoLigar(98);
    waDonoConversasDoDia(98, 7, AvisoAoDonoNoCelular::CONVERSAS_POR_DIA);

    app()->call([new RespostaDaJanaAoDonoJob(98, 7, 'quanto vendi hoje?'), 'handle']);
    expect($chat->chamadas)->toBe([])
        ->and($canal->chamadas)->toBe([])
        ->and(DB::table('jana_conversas')->count())->toBe(0);
    waDonoJanaDerrubar();
});
