<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Contracts\Atendimento\RecebeMensagemDoDono;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular;
use Modules\Forja\Services\Motor\Celular\CodigoDoCartao;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Celular\RespostaDoDonoNoWhatsapp;

uses(Tests\TestCase::class);

/**
 * US-FORJA-014 — o dono aprova ou desfaz um cartão do motor respondendo, do WhatsApp dele, o código
 * curto que o cartão mostra.
 *
 * - Só o número do dono conta (o Whatsapp confere o número; aqui, o usuário tem de ser o dono).
 * - O código vale para um cartão, uma vez, por pouco tempo, e só com o texto que ele mostrou.
 * - Cobrança e pagamento nunca se aprovam por código: volta o link assinado.
 * - "desfaz ABC4" desfaz na janela de desfazer; fora dela, recusa clara.
 * - "resumo" e pergunta também são respondidos; o resto devolve um link novo.
 * - Código errado várias vezes seguidas bloqueia os códigos por alguns minutos; o log não leva telefone.
 *
 * O canal é FALSO (dublê de `AvisaUsuarioWhatsapp`): nenhuma mensagem sai, nenhum número real, nenhuma
 * chamada HTTP. Empresas fictícias 98 e 99 (ADR 0358; nunca a 1 nem a 4). Donos: usuário 7 na 98 e 8
 * na 99 (dublê de DonoDaEmpresa: a lane sqlite não tem as tabelas de papéis). Era-sqlite: tabelas sintéticas.
 * Casos em Resources/js/Pages/Forja/Motor/Index.casos.md (UC-MOTOR-378 a 389).
 *
 * @covers-us US-FORJA-014
 */
function codMotorMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_330000_motor_fase4_regras_do_dono.php',
        require $dir.'2026_12_12_510000_motor_fase4_aviso_dono_celular.php',
        require $dir.'2026_12_12_600000_motor_avisos_whatsapp_do_dono.php',
        require $dir.'2026_12_13_100000_forja_motor_desfazer_aprovacao.php',
        require $dir.'2026_12_14_200000_create_forja_motor_codigos_cartao_table.php',
    ];
}

function codMotorDerrubar(): void
{
    foreach (array_reverse(codMotorMigrations()) as $m) {
        $m->down();
    }
    foreach (['business', 'contacts', 'transactions', 'jana_acao_aprovacoes'] as $t) {
        Schema::dropIfExists($t);
    }
}

function codMotorMontar(): void
{
    codMotorDerrubar();
    foreach (codMotorMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
        $t->unsignedInteger('owner_id')->nullable();
        $t->string('time_zone')->nullable();
    });
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->string('mobile')->nullable();
        $t->boolean('whatsapp_consent')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('contact_id')->nullable();
        $t->string('type');
        $t->string('status');
        $t->decimal('final_total', 14, 2)->default(0);
        $t->dateTime('transaction_date')->nullable();
    });
    Schema::create('jana_acao_aprovacoes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->string('acao_key', 64);
        $t->string('status', 16)->default('aprovada');
        $t->text('previa');
        $t->json('contexto')->nullable();
        $t->timestamp('aprovada_em')->nullable();
        $t->timestamps();
    });
}

function codMotorDonos(): DonoDaEmpresa
{
    return new class extends DonoDaEmpresa {
        public function confere(int $businessId, int $userId): bool
        {
            return ([98 => 7, 99 => 8][$businessId] ?? null) === $userId;
        }

        public function doNegocio(int $businessId): ?int
        {
            return [98 => 7, 99 => 8][$businessId] ?? null;
        }
    };
}

/** Canal falso: guarda o que seria mandado ao dono. */
function codMotorCanal(): object
{
    return new class implements AvisaUsuarioWhatsapp {
        /** @var list<array{business_id: int, user_id: int, texto: string, gravado: string}> */
        public array $chamadas = [];

        public function avisarUsuario(int $businessId, int $userId, string $texto, string $gravado): array
        {
            $this->chamadas[] = ['business_id' => $businessId, 'user_id' => $userId, 'texto' => $texto, 'gravado' => $gravado];

            return ['enviado' => true, 'motivo' => null];
        }

        public function ultima(): string
        {
            return $this->chamadas === [] ? '' : $this->chamadas[count($this->chamadas) - 1]['texto'];
        }
    };
}

/** @param  array<string, mixed>  $extra */
function codMotorTarefa(int $biz, string $acao, string $titulo, float $valor, array $extra = []): Tarefa
{
    return Tarefa::query()->create(array_merge([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-14',
        'objetivo'     => $acao === 'repor_estoque' ? 'entrega' : ($acao === 'reativar_cliente' ? 'vendas' : 'caixa'),
        'acao_tipo'    => $acao,
        'acao_chave'   => $acao.':teste',
        'chave'        => 'teste:'.md5($titulo),
        'titulo'       => $titulo,
        'explicacao'   => [],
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

/** Cartão de reativar cliente (manda mensagem, tem janela de desfazer), com o cliente e a última compra. */
function codMotorReativar(int $biz, int $cliente, string $nome): Tarefa
{
    DB::table('contacts')->insert(['id' => $cliente, 'business_id' => $biz, 'name' => $nome, 'mobile' => '(00) 90000-'.str_pad((string) $cliente, 4, '0', STR_PAD_LEFT), 'whatsapp_consent' => null]);
    DB::table('transactions')->insert(['business_id' => $biz, 'contact_id' => $cliente, 'type' => 'sell', 'status' => 'final', 'final_total' => 100, 'transaction_date' => '2026-09-01 10:00:00']);

    return codMotorTarefa($biz, 'reativar_cliente', 'Reativar '.$nome, 0.0, [
        'explicacao' => ['cliente' => $nome, 'cliente_id' => $cliente, 'ultima_compra' => '2026-09-01'],
    ]);
}

function codMotorLigar(int $biz): void
{
    Politica::query()->updateOrCreate(['business_id' => $biz], ['ligado' => true, 'resumo_whatsapp' => true, 'hora_resumo' => '07:30']);
}

/** O código que o cartão mostra agora (o mesmo do aviso e da tela). */
function codMotorCodigo(int $biz, Tarefa $t): string
{
    $c = app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(CodigoDoCartao::class)->paraCartaoAgora($biz, $t));
    expect($c)->not->toBeNull();

    return (string) $c['codigo'];
}

/** O dono (ou quem o Whatsapp mandar) escreveu do celular dele. */
function codMotorEscreve(int $biz, int $user, string $texto): void
{
    app(RecebeMensagemDoDono::class)->mensagemDoDono($biz, $user, $texto);
}

function codMotorRelogio(string $utc): void
{
    // No fuso do app, como o sistema roda (Carbon::now() da DecisaoDoDono) e como o MotorEnvioTest
    // fixa o relógio: um instante em UTC gravado sem fuso volta 3 horas deslocado na leitura.
    $tz = (string) config('app.timezone');
    Carbon::setTestNow(Carbon::parse($utc, 'UTC')->setTimezone($tz));
    CarbonImmutable::setTestNow(CarbonImmutable::parse($utc, 'UTC')->setTimezone($tz));
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('roda na lane sqlite (ci-sqlite-pest.list): tabelas sintéticas só no sqlite :memory:');
    }
    // Segunda-feira, 2026-12-14, 10:00 em Brasília.
    codMotorRelogio('2026-12-14 13:00:00');
    config([
        'projectmgmt.motor.aviso_dono_celular'               => true,
        'projectmgmt.motor.aviso_dono_horario'               => ['dias' => [1, 2, 3, 4, 5, 6, 7], 'de' => '09:00', 'ate' => '22:00'],
        'projectmgmt.motor.aviso_dono_checkin_horas'         => 3,
        'projectmgmt.motor.aviso_dono_resposta_minutos'      => 2,
        'projectmgmt.motor.celular_link_horas'               => 12,
        'projectmgmt.motor.desfazer_minutos'                 => 5,
        'projectmgmt.motor.conversa_ia'                      => false,
        'projectmgmt.motor.codigo_whatsapp'                  => true,
        'projectmgmt.motor.codigo_whatsapp_minutos'          => 30,
        'projectmgmt.motor.codigo_whatsapp_erros'            => 5,
        'projectmgmt.motor.codigo_whatsapp_bloqueio_minutos' => 15,
    ]);
    codMotorMontar();
    app()->instance(DonoDaEmpresa::class, codMotorDonos());
    DB::table('business')->insert([
        ['id' => 98, 'name' => 'Gráfica Teste 98', 'owner_id' => 7, 'time_zone' => 'America/Sao_Paulo'],
        ['id' => 99, 'name' => 'Gráfica Teste 99', 'owner_id' => 8, 'time_zone' => 'America/Sao_Paulo'],
    ]);
    codMotorLigar(98);
    codMotorLigar(99);
    foreach ([[98, 7], [99, 8], [98, 8], [99, 7]] as [$b, $u]) {
        RateLimiter::clear(CodigoDoCartao::chaveDoBloqueio($b, $u));
    }
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    codMotorDerrubar();
});

it('UC-MOTOR-378 · o check-in traz o código do cartão e responder o código aprova pelo mesmo caminho da tela, com recibo de origem whatsapp', function () {
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $t = codMotorTarefa(98, 'repor_estoque', 'Repor papel couché', 900.0, ['aviso' => 'imediato']);

    $r = app(ContextoEmpresa::class)->comEmpresa(98, fn () => app(AvisoAoDonoNoCelular::class)->checkIn(98));
    expect($r['status'])->toBe('avisado');
    $codigo = (string) DB::table(CodigoDoCartao::TABELA)->where('business_id', 98)->where('tarefa_id', $t->id)->value('codigo');
    expect(CodigoDoCartao::pareceCodigo($codigo))->toBeTrue()
        ->and($codigo)->not->toMatch('/[01OI]/')
        ->and($canal->ultima())->toContain('Responda o código para aprovar:', $codigo.': '.AvisoAoDonoNoCelular::rotulo($t), AvisoAoDonoNoCelular::RODAPE);

    // Minúscula, com "aprova" na frente: aprova.
    codMotorEscreve(98, 7, 'aprova '.strtolower($codigo));

    $t->refresh();
    expect($t->status)->toBe(Tarefa::APROVADA)
        ->and($t->decidida_por)->toBe(7)
        ->and($t->aprovacao_id)->not->toBeNull();
    $recibo = DB::table('jana_acao_aprovacoes')->where('id', $t->aprovacao_id)->first();
    expect((int) $recibo->business_id)->toBe(98)
        ->and($recibo->acao_key)->toBe('forja_motor.repor_estoque')
        ->and(json_decode((string) $recibo->contexto, true)['origem'])->toBe('whatsapp');
    $linha = DB::table(CodigoDoCartao::TABELA)->where('business_id', 98)->where('codigo', $codigo)->first();
    expect($linha->usado_para)->toBe('aprovar')->and($linha->usado_em)->not->toBeNull();
    // A resposta vai só ao dono, sem link (não precisa).
    expect($canal->chamadas)->toHaveCount(2)
        ->and($canal->chamadas[1]['business_id'])->toBe(98)
        ->and($canal->chamadas[1]['user_id'])->toBe(7)
        ->and($canal->ultima())->toStartWith('Aprovado: Repor papel couché')
        ->and($canal->ultima())->not->toContain('signature=');
});

it('UC-MOTOR-379 · mensagem de quem não é o dono é ignorada: nada é aprovado e nada é respondido', function () {
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $t = codMotorTarefa(98, 'repor_estoque', 'Repor tinta preta', 300.0);
    $codigo = codMotorCodigo(98, $t);

    // O usuário 8 é dono da 99, não da 98 (o Whatsapp só chama com o número reservado ao dono).
    codMotorEscreve(98, 8, $codigo);
    codMotorEscreve(98, 8, 'o que faço hoje?');

    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($t->aprovacao_id)->toBeNull()
        ->and(DB::table(CodigoDoCartao::TABELA)->where('business_id', 98)->where('codigo', $codigo)->value('usado_em'))->toBeNull()
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(0)
        ->and($canal->chamadas)->toBe([]);
});

it('UC-MOTOR-380 · código de outra empresa é recusado e o cartão da empresa 98 não muda', function () {
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $da98 = codMotorTarefa(98, 'repor_estoque', 'Repor lona da 98', 500.0);
    $da99 = codMotorTarefa(99, 'repor_estoque', 'Repor lona da 99', 700.0);
    $codigo98 = codMotorCodigo(98, $da98);
    $codigo99 = codMotorCodigo(99, $da99);

    // O dono da 99 manda o código da 98, e o da 98 manda o da 99.
    codMotorEscreve(99, 8, $codigo98);
    codMotorEscreve(98, 7, $codigo99);

    expect($da98->refresh()->status)->toBe(Tarefa::PROPOSTA)->and($da98->aprovacao_id)->toBeNull()
        ->and($da99->refresh()->status)->toBe(Tarefa::PROPOSTA)->and($da99->aprovacao_id)->toBeNull()
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(0);
    expect($canal->chamadas)->toHaveCount(2)
        ->and($canal->chamadas[0]['business_id'])->toBe(99)->and($canal->chamadas[0]['user_id'])->toBe(8)
        ->and($canal->chamadas[0]['texto'])->toContain('Não achei o código '.$codigo98)
        ->and($canal->chamadas[0]['texto'])->not->toContain('Repor lona da 98')
        ->and($canal->chamadas[1]['business_id'])->toBe(98)->and($canal->chamadas[1]['user_id'])->toBe(7)
        ->and($canal->chamadas[1]['texto'])->toContain('Não achei o código '.$codigo99);
});

it('UC-MOTOR-381 · o código vale uma vez: mandar de novo é recusado e não há segundo recibo', function () {
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $t = codMotorTarefa(98, 'repor_estoque', 'Repor grampos', 80.0);
    $codigo = codMotorCodigo(98, $t);

    codMotorEscreve(98, 7, $codigo);
    expect($t->refresh()->status)->toBe(Tarefa::APROVADA);
    $recibo = (int) $t->aprovacao_id;

    codMotorEscreve(98, 7, $codigo);
    expect($canal->ultima())->toBe('O código '.$codigo.' já foi usado.')
        ->and($t->refresh()->aprovacao_id)->toBe($recibo)
        ->and(DB::table('jana_acao_aprovacoes')->where('business_id', 98)->count())->toBe(1);
});

it('UC-MOTOR-382 · código vencido é recusado e o cartão continua esperando', function () {
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $t = codMotorTarefa(98, 'repor_estoque', 'Repor envelopes', 120.0);
    $codigo = codMotorCodigo(98, $t);
    $expira = Carbon::parse((string) DB::table(CodigoDoCartao::TABELA)->where('codigo', $codigo)->value('expira_em'));
    expect((int) round(Carbon::now()->diffInMinutes($expira)))->toBe(30);

    codMotorRelogio('2026-12-14 13:31:00'); // 31 minutos depois
    codMotorEscreve(98, 7, $codigo);

    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($t->aprovacao_id)->toBeNull()
        ->and($canal->ultima())->toContain('O código '.$codigo.' venceu');
    // A validade tem teto: configuração exagerada não passa de 120 minutos.
    config(['projectmgmt.motor.codigo_whatsapp_minutos' => 999]);
    expect(CodigoDoCartao::minutosDeValidade())->toBe(CodigoDoCartao::VALIDADE_MAXIMA);
});

it('UC-MOTOR-383 · texto do cartão mudou depois do código: recusado, nada aprovado, e o código morre', function () {
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $t = codMotorTarefa(98, 'repor_estoque', 'Repor papel A4', 400.0);
    $codigo = codMotorCodigo(98, $t);

    $t->update(['titulo' => 'Repor papel A3', 'rs_em_jogo' => 950.0]);
    codMotorEscreve(98, 7, $codigo);

    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($t->aprovacao_id)->toBeNull()
        ->and($canal->ultima())->toContain('O cartão mudou desde que o código foi mostrado')
        ->and(DB::table(CodigoDoCartao::TABELA)->where('codigo', $codigo)->value('usado_para'))->toBe('texto_mudou');

    // A mensagem do cliente também prende o código: o nome do cliente mudou, a mensagem mudou.
    $msg = codMotorReativar(98, 601, 'Ana Teste');
    $codigoMsg = codMotorCodigo(98, $msg);
    DB::table('contacts')->where('id', 601)->update(['name' => 'Beatriz Teste']);
    codMotorEscreve(98, 7, $codigoMsg);
    expect($msg->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($canal->ultima())->toContain('O cartão mudou desde que o código foi mostrado');
});

it('UC-MOTOR-384 · cobrança e pagamento nunca se aprovam por código: a resposta manda o link assinado', function () {
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $cobranca = codMotorTarefa(98, 'cobrar_cliente', 'Cobrar cliente 10', 1500.0, ['explicacao' => ['cliente' => 'Cliente 10', 'cliente_id' => 10, 'titulos' => [5 => 1500.0]]]);
    $pagamento = codMotorTarefa(98, 'revisar_furo_caixa', 'Pedir prorrogação ao fornecedor', 2000.0);

    codMotorEscreve(98, 7, codMotorCodigo(98, $cobranca));
    expect($cobranca->refresh()->status)->toBe(Tarefa::PROPOSTA)->and($cobranca->aprovacao_id)->toBeNull()
        ->and($canal->ultima())->toContain('só se aprova pelo link', 'Cobrar cliente 10', 'Nada foi aprovado', '/forja/motor/celular/entrar/98/7', 'signature=')
        ->and(DB::table(AvisoAoDonoNoCelular::TABELA)->where('business_id', 98)->where('tipo', AvisoAoDonoNoCelular::TIPO_RESPOSTA)->count())->toBe(1);

    codMotorRelogio('2026-12-14 13:03:00'); // passou o intervalo do link
    codMotorEscreve(98, 7, codMotorCodigo(98, $pagamento));
    expect($pagamento->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($canal->ultima())->toContain('só se aprova pelo link', 'signature=')
        ->and(DB::table('jana_acao_aprovacoes')->count())->toBe(0);

    // A regra, por tipo de ação.
    $codigos = app(CodigoDoCartao::class);
    foreach (['cobrar_cliente', 'lembrar_antes_vencimento', 'lembrar_titulo_grande', 'revisar_furo_caixa', 'acao_que_nao_existe'] as $tipo) {
        expect($codigos->soPeloLink($tipo))->toBeTrue();
    }
    foreach (['repor_estoque', 'reativar_cliente', 'lembrar_orcamento', 'avisar_atraso_os'] as $tipo) {
        expect($codigos->soPeloLink($tipo))->toBeFalse();
    }
});

it('UC-MOTOR-385 · "desfaz" com o código desfaz dentro da janela; fora dela é recusado com mensagem clara', function () {
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $dentro = codMotorReativar(98, 611, 'Carla Teste');
    $codigo = codMotorCodigo(98, $dentro);

    codMotorEscreve(98, 7, $codigo);
    $dentro->refresh();
    expect($dentro->status)->toBe(Tarefa::APROVADA)
        ->and($dentro->desfazer_ate)->not->toBeNull()
        ->and($canal->ultima())->toContain('Se mudar de ideia, responda desfaz '.$codigo.' até 10:05');
    $recibo = (int) $dentro->aprovacao_id;

    codMotorRelogio('2026-12-14 13:02:00');
    codMotorEscreve(98, 7, 'Desfaça '.strtolower($codigo));
    $dentro->refresh();
    expect($dentro->status)->toBe(Tarefa::PROPOSTA)
        ->and($dentro->aprovacao_id)->toBeNull()
        ->and($dentro->desfazer_ate)->toBeNull()
        ->and(DB::table('jana_acao_aprovacoes')->where('id', $recibo)->value('status'))->toBe('desfeita')
        ->and(((array) $dentro->explicacao)['desfeitas'][0]['origem'])->toBe('whatsapp')
        ->and($canal->ultima())->toStartWith('Desfeito: Reativar Carla Teste')
        ->and(DB::table(CodigoDoCartao::TABELA)->where('codigo', $codigo)->value('usado_para'))->toBe('desfazer');
    // Depois de desfazer, o código não aprova de novo.
    codMotorEscreve(98, 7, $codigo);
    expect($dentro->refresh()->status)->toBe(Tarefa::PROPOSTA);

    // Fora da janela: aprovado às 10:02, desfazer às 10:08 é recusado.
    $fora = codMotorReativar(98, 612, 'Diego Teste');
    $codigoFora = codMotorCodigo(98, $fora);
    codMotorEscreve(98, 7, $codigoFora);
    expect($fora->refresh()->status)->toBe(Tarefa::APROVADA);
    codMotorRelogio('2026-12-14 13:08:00');
    codMotorEscreve(98, 7, 'desfaz '.$codigoFora);
    expect($fora->refresh()->status)->toBe(Tarefa::APROVADA)
        ->and($fora->aprovacao_id)->not->toBeNull()
        ->and($canal->ultima())->toContain('Não dá para desfazer Reativar Diego Teste', 'O tempo para desfazer acabou');
});

it('UC-MOTOR-386 · o código aparece no cartão só com os avisos no WhatsApp ligados, e o mesmo texto reaproveita o mesmo código', function () {
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $t = codMotorTarefa(98, 'repor_estoque', 'Repor bobina', 650.0);
    $cobranca = codMotorTarefa(98, 'cobrar_cliente', 'Cobrar cliente 20', 900.0);

    $codigos = app(CodigoDoCartao::class);
    $a = app(ContextoEmpresa::class)->comEmpresa(98, fn () => $codigos->paraCartao(98, $t, null));
    $b = app(ContextoEmpresa::class)->comEmpresa(98, fn () => $codigos->paraCartao(98, $t, null));
    $c = app(ContextoEmpresa::class)->comEmpresa(98, fn () => $codigos->paraCartao(98, $cobranca, 'qualquer-hash'));
    expect($a['codigo'])->toBe($b['codigo'])
        ->and($a['so_link'])->toBeFalse()
        ->and($c['so_link'])->toBeTrue()
        ->and($c['codigo'])->not->toBe($a['codigo'])
        ->and(DB::table(CodigoDoCartao::TABELA)->where('business_id', 98)->where('tarefa_id', $t->id)->count())->toBe(1);
    // Cartão de outra empresa não ganha código pela 98.
    $da99 = codMotorTarefa(99, 'repor_estoque', 'Repor da 99', 10.0);
    expect($codigos->paraCartao(98, $da99, null))->toBeNull();

    // Avisos desligados na empresa: sem código na tela, e um código antigo também não vale.
    Politica::query()->where('business_id', 98)->update(['resumo_whatsapp' => false]);
    $outra = codMotorTarefa(98, 'repor_estoque', 'Repor cola', 40.0);
    expect($codigos->paraCartao(98, $outra, null))->toBeNull();
    codMotorEscreve(98, 7, $a['codigo']);
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)->and($canal->chamadas)->toBe([]);
});

it('UC-MOTOR-387 · "resumo" devolve o resumo do dia com os códigos e "link" devolve um link novo', function () {
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $t = codMotorTarefa(98, 'repor_estoque', 'Repor papel kraft', 300.0, ['pontuacao' => 200.0]);
    codMotorTarefa(99, 'repor_estoque', 'Cartão só da 99', 999.0);

    codMotorEscreve(98, 7, 'Resumo');
    $codigo = (string) DB::table(CodigoDoCartao::TABELA)->where('business_id', 98)->where('tarefa_id', $t->id)->value('codigo');
    expect($canal->ultima())->toStartWith('Resumo do motor de hoje.')
        ->and($canal->ultima())->toContain('Primeiro: '.AvisoAoDonoNoCelular::rotulo($t), 'Você tem 1 decisão para tomar hoje', $codigo.': ')
        ->and($canal->ultima())->not->toContain('Cartão só da 99')
        ->and($canal->ultima())->not->toContain('signature=');

    // O texto livre vai para a Jana desde 2026-12-17 (UC-MOTOR-474, sem chave); "link" segue devolvendo o link.
    codMotorEscreve(98, 7, 'manda o link');
    expect($canal->ultima())->toStartWith('Aqui está o link novo para os seus cartões: 1 esperando por você.')
        ->and($canal->ultima())->toContain('signature=');

    // Nenhuma dessas respostas decidiu nada, e todas foram só ao dono da 98.
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and(collect($canal->chamadas)->pluck('user_id')->unique()->values()->all())->toBe([7])
        ->and(collect($canal->chamadas)->pluck('business_id')->unique()->values()->all())->toBe([98]);
});

it('UC-MOTOR-388 · código errado várias vezes seguidas bloqueia os códigos por alguns minutos, e o log não leva telefone nem código', function () {
    config(['projectmgmt.motor.codigo_whatsapp_erros' => 3]);
    Log::spy();
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    $t = codMotorTarefa(98, 'repor_estoque', 'Repor fita', 60.0);
    $codigo = codMotorCodigo(98, $t);

    foreach (['ZZ99', 'ZZ98', 'ZZ97'] as $errado) {
        codMotorEscreve(98, 7, $errado);
    }
    // O código certo, agora, também é recusado.
    codMotorEscreve(98, 7, $codigo);
    expect($t->refresh()->status)->toBe(Tarefa::PROPOSTA)
        ->and($canal->ultima())->toContain('Muitos códigos errados seguidos', '15 minutos');

    Log::shouldHaveReceived('info')->withArgs(fn ($msg, $ctx = []) => $msg === 'forja.motor.codigo_whatsapp'
        && ($ctx['resultado'] ?? null) === 'bloqueado' && ($ctx['business_id'] ?? null) === 98 && ($ctx['user_id'] ?? null) === 7
        && array_keys($ctx) === ['business_id', 'user_id', 'acao', 'resultado']);
    Log::shouldHaveReceived('info')->withArgs(fn ($msg, $ctx = []) => $msg === 'forja.motor.codigo_whatsapp' && ($ctx['resultado'] ?? null) === 'nao_encontrado');

    // O bloqueio é do dono da 98: o da 99 segue usando os códigos dele.
    $da99 = codMotorTarefa(99, 'repor_estoque', 'Repor da 99', 10.0);
    codMotorEscreve(99, 8, codMotorCodigo(99, $da99));
    expect($da99->refresh()->status)->toBe(Tarefa::APROVADA);

    // Passado o bloqueio (e ainda no prazo do código), o código certo aprova.
    codMotorRelogio('2026-12-14 13:16:00');
    codMotorEscreve(98, 7, $codigo);
    expect($t->refresh()->status)->toBe(Tarefa::APROVADA);
});

it('UC-MOTOR-389 · o pedido aceita formas naturais, sem ligar para maiúscula ou acento, e palavra comum nunca é código', function () {
    expect(CodigoDoCartao::lerPedido('X7K9'))->toBe(['acao' => 'aprovar', 'codigo' => 'X7K9'])
        ->and(CodigoDoCartao::lerPedido(' aprova  x7k9! '))->toBe(['acao' => 'aprovar', 'codigo' => 'X7K9'])
        ->and(CodigoDoCartao::lerPedido('ok X7K9'))->toBe(['acao' => 'aprovar', 'codigo' => 'X7K9'])
        ->and(CodigoDoCartao::lerPedido('desfaz X7K9'))->toBe(['acao' => 'desfazer', 'codigo' => 'X7K9'])
        ->and(CodigoDoCartao::lerPedido('Desfaça x7k9'))->toBe(['acao' => 'desfazer', 'codigo' => 'X7K9'])
        ->and(CodigoDoCartao::lerPedido('DESFAZER o código x7k9 por favor'))->toBe(['acao' => 'desfazer', 'codigo' => 'X7K9'])
        ->and(CodigoDoCartao::lerPedido('cancela X7K9'))->toBe(['acao' => 'desfazer', 'codigo' => 'X7K9'])
        ->and(CodigoDoCartao::lerPedido('tudo'))->toBeNull()
        ->and(CodigoDoCartao::lerPedido('obra'))->toBeNull()
        ->and(CodigoDoCartao::lerPedido('2026'))->toBeNull()
        ->and(CodigoDoCartao::lerPedido('desfaz tudo'))->toBeNull()
        ->and(CodigoDoCartao::lerPedido('aprova tudo X7K9 e o resto'))->toBeNull()
        ->and(CodigoDoCartao::lerPedido(''))->toBeNull();

    // "tudo" do dono não é tentativa de código: vai para a Jana (UC-MOTOR-474), e não conta erro.
    $canal = codMotorCanal();
    app()->instance(AvisaUsuarioWhatsapp::class, $canal);
    // A Jana de mentira: nada sai para a rede no teste.
    app()->instance(\App\Contracts\Chat\ChatAssistente::class, new class implements \App\Contracts\Chat\ChatAssistente {
        public function enviar(\App\User $user, int $businessId, string $texto, ?string $conversaId): ?array
        {
            return null;
        }

        public function historico(\App\User $user, int $businessId, string $conversaId): ?array
        {
            return null;
        }
    });
    expect(app(RecebeMensagemDoDono::class))->toBeInstanceOf(RespostaDoDonoNoWhatsapp::class);
    codMotorEscreve(98, 7, 'tudo');
    expect(RateLimiter::attempts(CodigoDoCartao::chaveDoBloqueio(98, 7)))->toBe(0)
        ->and($canal->chamadas)->toHaveCount(1)
        ->and($canal->ultima())->not->toStartWith('Não achei o código');
});
