<?php

declare(strict_types=1);

use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Http\Controllers\Motor\JeitoDeEscreverController;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;
use Modules\Forja\Services\Motor\AgenteRedatorDaConversa;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\Escrita\JeitoDoDono;
use Modules\Forja\Services\Motor\Escrita\TracosDeEstilo;
use Modules\Forja\Services\Motor\Recados\RedacaoDoRecado;
use Modules\Forja\Services\Motor\RedatorDaConversa;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../../Support/gerente-do-motor.php';

uses(Tests\TestCase::class);

/**
 * Onda C · o gerente escreve do jeito do dono (US-FORJA-016, UC-MOTOR-250 a 259).
 *
 * Cada mensagem aprovada pelo dono vira uma linha em `forja_motor_edicoes` (com o par rascunho e texto
 * aprovado quando ele editou); os traços de estilo saem POR REGRA desses pares, com no mínimo 3 edições
 * que concordam; o texto montado por regra já sai com eles e a IA do recado os recebe como instrução.
 * Número, valor e data nunca mudam; o texto aprovado (hash) nunca muda depois; só o dono vê e mexe.
 *
 * Duas empresas (1 e 2, nunca a 4, que é produção). Donos: usuário 7 na empresa 1 e 8 na 2 (dublê de
 * DonoDaEmpresa). Valores de teste óbvios (101,00, 102,00...). Os canais de WhatsApp são dublês.
 * Era-sqlite: tabelas de origem sintéticas, as do motor pelas migrations; só no sqlite.
 *
 * @covers-us US-FORJA-016
 */
function jeitoMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return [
        require $dir.'2026_12_12_100000_create_forja_motor_tables.php',
        require $dir.'2026_12_12_200000_motor_fase2_objetivos_e_resumo.php',
        require $dir.'2026_12_12_300000_motor_fase3_execucao.php',
        require $dir.'2026_12_12_330000_motor_fase4_regras_do_dono.php',
        require $dir.'2026_12_13_100000_forja_motor_desfazer_aprovacao.php',
        require $dir.'2026_12_13_110000_forja_motor_degraus_de_confianca.php',
        require $dir.'2026_12_13_300000_motor_envio_por_tipo_de_destinatario.php',
        require $dir.'2026_12_14_110000_forja_motor_jeito_de_escrever.php',
    ];
}

function jeitoOrigem(): array
{
    return ['fin_titulos', 'fin_titulo_baixas', 'fin_titulo_lembretes', 'contacts', 'business', 'transactions', 'jana_acao_aprovacoes', 'users', 'products', 'purchase_lines'];
}

function jeitoDerrubar(): void
{
    foreach (array_reverse(jeitoMigrations()) as $m) {
        $m->down();
    }
    foreach (jeitoOrigem() as $t) {
        Schema::dropIfExists($t);
    }
}

function jeitoMontar(): void
{
    jeitoDerrubar();
    foreach (jeitoMigrations() as $m) {
        $m->up();
    }
    Schema::create('business', function ($t) {
        $t->increments('id');
        $t->string('name');
    });
    Schema::create('contacts', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->string('mobile')->nullable();
        $t->boolean('whatsapp_consent')->nullable();
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20)->nullable();
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->string('cliente_descricao')->nullable();
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('vencimento');
        $t->timestamp('deleted_at')->nullable();
    });
    Schema::create('fin_titulo_baixas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('titulo_id');
        $t->decimal('valor_baixa', 14, 2);
        $t->date('data_baixa');
        $t->unsignedBigInteger('estorno_de_id')->nullable();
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

function jeitoCanal(): object
{
    return new class implements AvisaClienteWhatsapp, AvisaClienteCobrancaWhatsapp {
        /** @var list<array{business_id: int, contact_id: int, texto: string}> */
        public array $chamadas = [];

        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas[] = ['business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }

        public function avisarCobranca(int $businessId, int $contactId, string $texto): array
        {
            $this->chamadas[] = ['business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }
    };
}

/** Cliente com um título vencido de valor de teste. Devolve o id do cliente. */
function jeitoCliente(int $biz, int $id, string $nome, float $valor): int
{
    DB::table('contacts')->insert(['id' => $id, 'business_id' => $biz, 'name' => $nome, 'mobile' => '4899990'.$id, 'whatsapp_consent' => null, 'deleted_at' => null]);
    DB::table('fin_titulos')->insert(['id' => $id, 'business_id' => $biz, 'numero' => 'R-'.$id, 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => $id, 'valor_aberto' => $valor, 'vencimento' => '2026-11-28', 'deleted_at' => null]);

    return $id;
}

/** Cartão de cobrança para o cliente (o título dele tem o mesmo id). */
function jeitoCobranca(int $biz, int $cliente): Tarefa
{
    static $seq = 0;
    $seq++;
    $valor = (float) DB::table('fin_titulos')->where('id', $cliente)->value('valor_aberto');

    return Tarefa::query()->create([
        'business_id'  => $biz,
        'ciclo_data'   => '2026-12-14',
        'objetivo'     => 'caixa',
        'acao_tipo'    => 'cobrar_cliente',
        'acao_chave'   => 'cobrar_cliente:teste',
        'chave'        => 'cliente:'.$cliente.':'.$seq,
        'titulo'       => 'Cobrar cliente '.$cliente,
        'explicacao'   => ['cliente' => 'Cliente '.$cliente, 'cliente_id' => $cliente, 'titulos' => [$cliente => $valor]],
        'rs_em_jogo'   => $valor,
        'chance'       => 0.5,
        'urgencia'     => 1.0,
        'minutos_dono' => 3,
        'risco'        => 0.1,
        'pontuacao'    => 100.0,
        'grupo'        => Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => Tarefa::PROPOSTA,
    ]);
}

/** O que o cartão mostra agora. */
function jeitoCartao(int $biz, Tarefa $t): array
{
    return app(ExecutorDeAcoes::class)->acao((string) $t->acao_tipo)->preparar($biz, $t);
}

function jeitoAprovar(int $biz, Tarefa $t, string $hash, ?string $mensagem = null, int $dono = 7): Tarefa
{
    return app(DecisaoDoDono::class)->decidir($biz, (int) $t->id, 'aprovar', $dono, null, $hash, $mensagem);
}

/**
 * A edição de sempre do dono: "Oi, Fulano, tudo bem?" no lugar de "Olá, Fulano!" (ou "Olá, Fulano.", com a
 * exclamação já tirada pelo jeito) e "Abraço, Wagner." no lugar do fecho.
 */
function jeitoDoDonoEditando(string $mensagem, string $primeiroNome): string
{
    $pars = explode("\n\n", $mensagem);
    $pars[0] = (string) preg_replace('/^Olá, '.preg_quote($primeiroNome, '/').'[!.]/u', 'Oi, '.$primeiroNome.', tudo bem?', $pars[0]);
    $pars[count($pars) - 1] = 'Abraço, Wagner.';

    return implode("\n\n", $pars);
}

/** Aprova o cartão de cobrança do cliente com a edição de sempre. Devolve o cartão visto. */
function jeitoEnsinar(int $biz, int $cliente, string $primeiroNome, int $dono = 7): array
{
    $t = jeitoCobranca($biz, $cliente);
    $cartao = jeitoCartao($biz, $t);
    jeitoAprovar($biz, $t, (string) $cartao['hash'], jeitoDoDonoEditando((string) $cartao['mensagem'], $primeiroNome), $dono);

    return $cartao;
}

/** Os traços em vigor de um tipo, como "traco=valor". @return list<string> */
function jeitoTracos(int $biz, string $tipo = 'cobrar_cliente'): array
{
    return array_map(static fn (array $x): string => $x['traco'].'='.$x['valor'], app(JeitoDoDono::class)->tracos($biz, $tipo));
}

/** Um traço gravado direto (para testar a aplicação e a IA sem depender do aprendizado). */
function jeitoTraco(int $biz, string $tipo, string $traco, string $valor, ?string $chave = null): int
{
    $agora = Carbon::now()->subMinute();

    return (int) DB::table(JeitoDoDono::TRACOS)->insertGetId([
        'business_id' => $biz, 'tipo' => $tipo, 'traco' => $traco, 'chave' => $chave ?? $traco, 'valor' => $valor,
        'edicoes' => 3, 'observadas' => 3, 'confianca' => 1, 'vigente_de' => $agora, 'vigente_ate' => null,
        'created_at' => $agora, 'updated_at' => $agora,
    ]);
}

/** Uma tarefa de recado que não vai ao banco: o JeitoDoDono só lê o tipo dela. */
function jeitoRecado(int $biz): Tarefa
{
    $t = new Tarefa;
    $t->forceFill(['business_id' => $biz, 'acao_tipo' => MensagemAPessoaAcao::ACAO, 'status' => Tarefa::PROPOSTA]);

    return $t;
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('era-sqlite: tabelas sintéticas só no sqlite :memory:');
    }
    // Segunda-feira, 10h em Brasília: dentro do horário comercial.
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC')->setTimezone((string) config('app.timezone')));
    config([
        'projectmgmt.motor.envio_cliente'       => false,
        'projectmgmt.motor.envio_cliente_acoes' => ['cobrar_cliente', 'lembrar_antes_vencimento'],
        'projectmgmt.motor.envio_por_regra'     => false,
        'projectmgmt.motor.controle_percent'    => 0,
        'projectmgmt.motor.desfazer_minutos'    => 0,
        'projectmgmt.motor.conversa_ia'         => false,
        'financeiro.link_pagamento.enabled'     => false,
    ]);
    jeitoMontar();

    $this->canal = jeitoCanal();
    app()->instance(AvisaClienteWhatsapp::class, $this->canal);
    app()->instance(AvisaClienteCobrancaWhatsapp::class, $this->canal);
    app()->instance(DonoDaEmpresa::class, gerenteDonos());
    app()->instance(OsAtrasadaBloqueio::class, new class extends OsAtrasadaBloqueio {
        public function clientesBloqueados(int $businessId, CarbonImmutable $hoje): array
        {
            return [];
        }
    });

    DB::table('business')->insert([['id' => 1, 'name' => 'Gráfica Um'], ['id' => 2, 'name' => 'Gráfica Dois']]);
    jeitoCliente(1, 101, 'Ana Souza', 101.00);
    jeitoCliente(1, 102, 'Bia Lima', 102.00);
    jeitoCliente(1, 103, 'Caio Dias', 103.00);
    jeitoCliente(1, 104, 'Duda Reis', 104.00);
    jeitoCliente(1, 105, 'Eva Melo', 105.00);
    jeitoCliente(2, 201, 'Fábio Neto', 201.00);
    jeitoCliente(2, 202, 'Gil Rocha', 202.00);
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') !== 'sqlite') {
        return;
    }
    jeitoDerrubar();
});

// ── UC-MOTOR-250 · o par rascunho e texto aprovado fica guardado ──────────────

it('UC-MOTOR-250 · aprovar guarda a aprovação; o par rascunho e texto aprovado só quando o dono editou, com quanto mudou', function () {
    // Sem editar: conta para a medição, sem guardar texto.
    $t = jeitoCobranca(1, 101);
    $cartao = jeitoCartao(1, $t);
    jeitoAprovar(1, $t, (string) $cartao['hash']);

    // Editando: o par fica guardado, por empresa e tipo de mensagem.
    $visto = jeitoEnsinar(1, 102, 'Bia');

    // Recusar não ensina nada.
    $r = jeitoCobranca(1, 103);
    app(DecisaoDoDono::class)->decidir(1, (int) $r->id, 'recusar', 7, 'não é a hora de cobrar');

    $linhas = DB::table(JeitoDoDono::EDICOES)->orderBy('id')->get();
    expect($linhas)->toHaveCount(2);
    expect((int) $linhas[0]->business_id)->toBe(1)
        ->and((string) $linhas[0]->tipo)->toBe('cobrar_cliente')
        ->and((bool) $linhas[0]->editou)->toBeFalse()
        ->and((float) $linhas[0]->proporcao)->toBe(0.0)
        ->and($linhas[0]->rascunho)->toBeNull()
        ->and($linhas[0]->aprovado)->toBeNull()
        ->and((int) $linhas[0]->user_id)->toBe(7);
    expect((bool) $linhas[1]->editou)->toBeTrue()
        ->and((string) $linhas[1]->rascunho)->toBe(MensagemDoDono::normalizar((string) $visto['mensagem']))
        ->and((string) $linhas[1]->aprovado)->toBe(MensagemDoDono::normalizar(jeitoDoDonoEditando((string) $visto['mensagem'], 'Bia')))
        ->and((float) $linhas[1]->proporcao)->toBeGreaterThan(0.0)->toBeLessThan(1.0)
        ->and((string) $linhas[1]->nome)->toBe('Bia');
});

// ── UC-MOTOR-251 · menos de 3 edições não aprende ─────────────────────────────

it('UC-MOTOR-251 · com menos de 3 edições que concordam nada é aprendido; na terceira, aprende com a contagem e a confiança', function () {
    jeitoEnsinar(1, 101, 'Ana');
    jeitoEnsinar(1, 102, 'Bia');

    expect(jeitoTracos(1))->toBe([]);
    $cartao = jeitoCartao(1, jeitoCobranca(1, 104));
    expect($cartao['mensagem'])->toStartWith('Olá, Duda!')
        ->and($cartao['jeito'])->toBe([]);

    jeitoEnsinar(1, 103, 'Caio');

    expect(jeitoTracos(1))->toContain('saudacao=Oi, {nome}, tudo bem?')
        ->toContain('despedida=Abraço, Wagner.')
        ->toContain('exclamacao=sem')
        ->toContain('corta=Se já pagou, por favor desconsidere esta mensagem.');
    $saudacao = DB::table(JeitoDoDono::TRACOS)->where('business_id', 1)->where('traco', 'saudacao')->whereNull('vigente_ate')->first();
    expect((int) $saudacao->edicoes)->toBe(3)
        ->and((int) $saudacao->observadas)->toBe(3)
        ->and((float) $saudacao->confianca)->toBe(1.0);
});

// ── UC-MOTOR-252 · edições que discordam não aprendem ─────────────────────────

it('UC-MOTOR-252 · edições que discordam não ensinam: cada saudação diferente, ou a maioria abaixo de 70%', function () {
    $saudacoes = [101 => 'Oi, Ana.', 102 => 'Bom dia, Bia.', 103 => 'Prezada Caio,', 104 => 'Oi, Duda.'];
    foreach ($saudacoes as $cliente => $nova) {
        $t = jeitoCobranca(1, $cliente);
        $cartao = jeitoCartao(1, $t);
        // Da quarta em diante a exclamação (já aprendida) sai tirada: "Olá, Duda." também é trocado.
        $editado = (string) preg_replace('/^Olá, \p{L}+[!.]/u', $nova, (string) $cartao['mensagem']);
        jeitoAprovar(1, $t, (string) $cartao['hash'], $editado);
    }

    // "Oi" 2 de 4: nem 3 edições, nem 70%. A exclamação (tirada nas 4) concorda e é aprendida.
    expect(jeitoTracos(1))->not->toContain('saudacao=Oi, {nome}.')
        ->and(array_filter(jeitoTracos(1), static fn (string $x): bool => str_starts_with($x, 'saudacao=')))->toBe([])
        ->and(jeitoTracos(1))->toContain('exclamacao=sem');

    // Mais um "Oi": 3 de 5 = 60%, ainda abaixo de 70%.
    $t = jeitoCobranca(1, 105);
    $cartao = jeitoCartao(1, $t);
    jeitoAprovar(1, $t, (string) $cartao['hash'], (string) preg_replace('/^Olá, Eva\./u', 'Oi, Eva.', (string) $cartao['mensagem']));
    expect(array_filter(jeitoTracos(1), static fn (string $x): bool => str_starts_with($x, 'saudacao=')))->toBe([]);
});

// ── UC-MOTOR-253 · o texto por regra já sai do jeito do dono ──────────────────

it('UC-MOTOR-253 · aprendido o jeito, o próximo cartão já sai com ele, mostra o que foi ajustado e aprova pelo hash desse texto', function () {
    jeitoEnsinar(1, 101, 'Ana');
    jeitoEnsinar(1, 102, 'Bia');
    jeitoEnsinar(1, 103, 'Caio');

    $t = jeitoCobranca(1, 104);
    $cartao = jeitoCartao(1, $t);

    expect($cartao['status'])->toBe('pronto')
        ->and($cartao['mensagem'])->toStartWith('Oi, Duda, tudo bem? Aqui é da Gráfica Um.')
        ->and($cartao['mensagem'])->toEndWith("\n\nAbraço, Wagner.")
        ->and($cartao['mensagem'])->not->toContain('Se já pagou')
        ->and($cartao['mensagem'])->not->toContain('!')
        ->and($cartao['jeito'])->toContain('saudação')->toContain('despedida')->toContain('frases que você corta');

    // O texto continua o que o dono vê e aprova; o recibo guarda exatamente ele.
    $t = jeitoAprovar(1, $t, (string) $cartao['hash']);
    $recibo = DB::table('jana_acao_aprovacoes')->where('id', $t->refresh()->aprovacao_id)->first();
    expect((string) $recibo->previa)->toBe($cartao['mensagem']);
    $ultima = DB::table(JeitoDoDono::EDICOES)->orderByDesc('id')->first();
    expect((bool) $ultima->editou)->toBeFalse()
        ->and((bool) $ultima->ajustado)->toBeTrue();
});

// ── UC-MOTOR-254 · números, valores e datas nunca mudam ───────────────────────

it('UC-MOTOR-254 · o jeito nunca muda número, valor ou data; traço que mudaria fica de fora e vale o texto da regra', function () {
    jeitoEnsinar(1, 101, 'Ana');
    jeitoEnsinar(1, 102, 'Bia');
    jeitoEnsinar(1, 103, 'Caio');

    $cartao = jeitoCartao(1, jeitoCobranca(1, 105));
    expect(MensagemDoDono::valores((string) $cartao['mensagem']))->toBe(['105,00'])
        ->and($cartao['mensagem'])->toContain('- Título R-105, vencido em 28/11/2026: R$ 105,00')
        ->and($cartao['mensagem'])->toContain('Total em aberto: R$ 105,00.');

    // Um traço adulterado que poria número na saudação: a conferência barra e fica o texto da regra.
    DB::table(JeitoDoDono::TRACOS)->where('business_id', 1)->where('traco', 'saudacao')->update(['valor' => 'Oi, {nome}, 10% de desconto hoje']);
    $outro = jeitoCartao(1, jeitoCobranca(1, 104));
    expect($outro['mensagem'])->not->toContain('10%')
        ->and($outro['jeito'])->toBe([])
        ->and($outro['mensagem'])->toStartWith('Olá, Duda!')
        ->and($outro['mensagem'])->toContain('Total em aberto: R$ 104,00.');

    // Frase com número, valor ou data nunca é aprendida como corte nem como acréscimo.
    $obs = TracosDeEstilo::observar("Olá, Ana!\n\nVence em 20/12.\n\nObrigado.", "Olá, Ana!\n\nObrigado.\n\nPague até sexta 100,00.", 'Ana');
    expect(array_column($obs['frases'], 'frase'))->toBe([]);
    expect(TracosDeEstilo::conteudoIntacto('Total R$ 1,00 em 20/12', 'Total R$ 1,00 em 21/12'))->toBeFalse()
        ->and(TracosDeEstilo::conteudoIntacto('Total R$ 1,00 em 20/12', 'Oi. Total R$ 1,00 em 20/12'))->toBeTrue();
});

// ── UC-MOTOR-255 · o texto aprovado nunca muda depois ─────────────────────────

it('UC-MOTOR-255 · cartão aprovado sai com o texto aprovado, mesmo que o jeito seja aprendido depois (ou na própria aprovação)', function () {
    config(['projectmgmt.motor.envio_cliente' => true]);
    Politica::query()->updateOrCreate(['business_id' => 1], ['ligado' => true, 'envio_cliente' => true]);

    // Cartão aprovado sem editar, antes de haver jeito aprendido.
    $antes = jeitoCobranca(1, 104);
    $cartaoAntes = jeitoCartao(1, $antes);
    jeitoAprovar(1, $antes, (string) $cartaoAntes['hash']);
    expect($cartaoAntes['mensagem'])->toStartWith('Olá, Duda!');

    Carbon::setTestNow(Carbon::now()->addMinutes(5));
    jeitoEnsinar(1, 101, 'Ana');
    jeitoEnsinar(1, 102, 'Bia');
    // A terceira edição ensina na própria aprovação: o texto dela não pode mudar por isso.
    $ensina = jeitoCobranca(1, 103);
    $cartaoEnsina = jeitoCartao(1, $ensina);
    $editado = MensagemDoDono::normalizar(jeitoDoDonoEditando((string) $cartaoEnsina['mensagem'], 'Caio'));
    jeitoAprovar(1, $ensina, (string) $cartaoEnsina['hash'], $editado);
    expect(jeitoTracos(1))->toContain('saudacao=Oi, {nome}, tudo bem?');

    Carbon::setTestNow(Carbon::now()->addMinutes(5));
    $exec = app(ExecutorDeAcoes::class);
    $r1 = app(ContextoEmpresa::class)->comEmpresa(1, fn () => $exec->executar(1, $antes->refresh(), 7));
    $r2 = app(ContextoEmpresa::class)->comEmpresa(1, fn () => $exec->executar(1, $ensina->refresh(), 7));

    expect($r1['status'])->toBe('enviada')
        ->and($r2['status'])->toBe('enviada');
    $textos = array_column($this->canal->chamadas, 'texto', 'contact_id');
    expect($textos[104])->toBe($cartaoAntes['mensagem'])
        ->and($textos[103])->toBe($editado);

    // Um cartão novo, ainda a decidir, já mostra o jeito de agora.
    expect(jeitoCartao(1, jeitoCobranca(1, 105))['mensagem'])->toStartWith('Oi, Eva, tudo bem?');
});

// ── UC-MOTOR-256 · a IA recebe o jeito como instrução; a checagem de números fica ──

it('UC-MOTOR-256 · a IA do recado recebe o jeito como instrução de estilo e a checagem de números continua', function () {
    config(['projectmgmt.motor.conversa_ia' => true]);
    jeitoTraco(1, 'mensagem_a_pessoa:fornecedor', 'tratamento', 'o senhor');
    jeitoTraco(1, 'mensagem_a_pessoa:fornecedor', 'exclamacao', 'sem');
    jeitoTraco(1, 'mensagem_a_pessoa:fornecedor', 'corta', 'Qualquer coisa me avise.', 'corta:x');

    $redator = new class extends RedatorDaConversa {
        /** @var list<?string> */
        public array $estilos = [];

        public string $resposta = '';

        public function reescreverMensagem(int $businessId, string $tipoDestinatario, string $textoDaRegra, ?string $estilo = null): ?string
        {
            $this->estilos[] = $estilo;

            return $this->resposta;
        }
    };
    $redacao = new RedacaoDoRecado($redator);

    $redator->resposta = 'O senhor pode mandar a cotação de 30 lonas até 20/12?';
    $ok = $redacao->talvezReescrever(1, 'fornecedor', 'Você pode mandar a cotação de 30 lonas até 20/12?');
    expect($ok)->toBe(['texto' => 'O senhor pode mandar a cotação de 30 lonas até 20/12?', 'redigido_por' => RedacaoDoRecado::IA])
        ->and($redator->estilos[0])->toContain('- Trate a pessoa por "o senhor".')
        ->and($redator->estilos[0])->toContain('- Não use ponto de exclamação.')
        ->and($redator->estilos[0])->toContain('"Qualquer coisa me avise."');

    // A IA mudou um número: fica o texto da regra, com ou sem jeito.
    $redator->resposta = 'O senhor pode mandar a cotação de 40 lonas até 20/12?';
    $barrado = $redacao->talvezReescrever(1, 'fornecedor', 'Você pode mandar a cotação de 30 lonas até 20/12?');
    expect($barrado)->toBe(['texto' => 'Você pode mandar a cotação de 30 lonas até 20/12?', 'redigido_por' => RedacaoDoRecado::REGRA]);

    // Outro tipo de pessoa (funcionário) e outra empresa: sem instrução de estilo.
    $redator->resposta = 'Pode mandar a cotação de 30 lonas até 20/12?';
    $redacao->talvezReescrever(1, 'funcionario', 'Você pode mandar a cotação de 30 lonas até 20/12?');
    $redacao->talvezReescrever(2, 'fornecedor', 'Você pode mandar a cotação de 30 lonas até 20/12?');
    expect($redator->estilos[2])->toBeNull()
        ->and($redator->estilos[3])->toBeNull();

    // O agente põe o jeito antes das regras obrigatórias (que vencem); sem jeito, nada muda no prompt.
    $com = (string) (new AgenteRedatorDaConversa(1, 'mensagem ao fornecedor', 'fornecedor', "- Não use emoji."))->instructions();
    $sem = (string) (new AgenteRedatorDaConversa(1, 'mensagem ao fornecedor', 'fornecedor'))->instructions();
    expect($com)->toContain("O dono costuma escrever assim")->toContain('- Não use emoji.')
        ->and(mb_strpos($com, '- Não use emoji.'))->toBeLessThan(mb_strpos($com, 'Regras obrigatórias'))
        ->and($sem)->not->toContain('O dono costuma escrever assim');
});

it('UC-MOTOR-256 · no recado montado por regra o jeito também vale, separado por tipo de pessoa', function () {
    $jeito = app(JeitoDoDono::class);
    $tipo = JeitoDoDono::tipoDaMensagem(MensagemAPessoaAcao::ACAO, 'fornecedor');
    expect($tipo)->toBe('mensagem_a_pessoa:fornecedor');

    $rascunho = "Olá! Tudo bem? Aqui é da Gráfica Um.\n\nVocê pode mandar a cotação da lona?\n\nObrigado!";
    $aprovado = "Bom dia! Aqui é da Gráfica Um.\n\nVocê pode mandar a cotação da lona?\n\nObrigado, Wagner";
    for ($i = 0; $i < 3; $i++) {
        $jeito->registrar(1, jeitoRecado(1), ['status' => 'pronto', 'mensagem' => $rascunho, 'destinatario' => ['tipo' => 'fornecedor', 'nome' => 'Lonas Sul Ltda'], 'campos' => ['saudacao' => '']], $aprovado, 7);
    }

    expect(jeitoTracos(1, $tipo))->toContain('saudacao=Bom dia!')->toContain('despedida=Obrigado, Wagner');
    $r = $jeito->noJeito(1, $tipo, jeitoRecado(1), "Olá! Tudo bem? Aqui é da Gráfica Um.\n\nVocê pode mandar 12 rolos de lona?\n\nObrigado!", '');
    expect($r['texto'])->toBe("Bom dia! Aqui é da Gráfica Um.\n\nVocê pode mandar 12 rolos de lona?\n\nObrigado, Wagner")
        ->and($r['jeito'])->toContain('saudação')->toContain('despedida');

    // O recado a funcionário não pega o jeito do recado a fornecedor.
    $f = $jeito->noJeito(1, JeitoDoDono::tipoDaMensagem(MensagemAPessoaAcao::ACAO, 'funcionario'), jeitoRecado(1), 'Oi, João. A OS 123 atrasou.', 'João');
    expect($f)->toBe(['texto' => 'Oi, João. A OS 123 atrasou.', 'jeito' => []]);
});

// ── UC-MOTOR-257 · isolamento entre empresas ──────────────────────────────────

it('UC-MOTOR-257 · o jeito aprendido numa empresa não vale, não aparece e não se mexe na outra', function () {
    jeitoEnsinar(1, 101, 'Ana');
    jeitoEnsinar(1, 102, 'Bia');
    jeitoEnsinar(1, 103, 'Caio');
    // Uma edição na empresa 2 do mesmo jeito: somada às 3 da empresa 1 daria 4, mas cada empresa conta só as suas.
    jeitoEnsinar(2, 201, 'Fábio', 8);

    expect(jeitoTracos(1))->not->toBe([])
        ->and(jeitoTracos(2))->toBe([]);
    $cartao2 = jeitoCartao(2, jeitoCobranca(2, 202));
    expect($cartao2['mensagem'])->toStartWith('Olá, Gil!')
        ->and($cartao2['jeito'])->toBe([]);

    $tela2 = app(JeitoDoDono::class)->paraTela(2, 8);
    expect($tela2['tipos'])->toBe([])
        ->and($tela2['edicoes'])->toBe(1)
        ->and($tela2['aprovacoes'])->toBe(1);

    // O dono da empresa 2 não esquece um traço da empresa 1, nem pelo id.
    $id = (int) DB::table(JeitoDoDono::TRACOS)->where('business_id', 1)->whereNull('vigente_ate')->value('id');
    $r = app(JeitoDoDono::class)->esquecer(2, $id, 8);
    expect($r['ok'])->toBeFalse()
        ->and(DB::table(JeitoDoDono::TRACOS)->where('id', $id)->value('vigente_ate'))->toBeNull();

    // Recomeçar na empresa 2 não mexe na 1.
    app(JeitoDoDono::class)->recomecar(2, 8);
    expect(jeitoTracos(1))->not->toBe([]);
});

// ── UC-MOTOR-258 · só o dono vê e muda ────────────────────────────────────────

it('UC-MOTOR-258 · só o dono vê "Seu jeito de escrever" e só ele esquece ou recomeça; as rotas existem', function () {
    jeitoEnsinar(1, 101, 'Ana');
    jeitoEnsinar(1, 102, 'Bia');
    jeitoEnsinar(1, 103, 'Caio');
    $jeito = app(JeitoDoDono::class);

    $tela = $jeito->paraTela(1, 7);
    expect($tela)->not->toBeNull()
        ->and($tela['tipos'][0]['rotulo'])->toBe('Cobrança')
        ->and(array_column($tela['tipos'][0]['tracos'], 'texto'))->toContain('Você começa com "Oi, <nome>, tudo bem?"')
        ->and($tela['tipos'][0]['tracos'][0]['edicoes'])->toBe(3);
    // Funcionário da empresa (99) e o dono da outra empresa (8) não veem.
    expect($jeito->paraTela(1, 99))->toBeNull()
        ->and($jeito->paraTela(1, 8))->toBeNull();

    $controller = app(JeitoDeEscreverController::class);
    $id = (int) DB::table(JeitoDoDono::TRACOS)->where('business_id', 1)->where('traco', 'saudacao')->whereNull('vigente_ate')->value('id');
    expect(fn () => $controller->esquecer(gerenteRequest(1, gerenteUsuario(99, false)), $id, $jeito))->toThrow(HttpException::class);
    expect(fn () => $controller->recomecar(gerenteRequest(1, gerenteUsuario(8, true)), $jeito))->toThrow(HttpException::class);
    expect(jeitoTracos(1))->toContain('saudacao=Oi, {nome}, tudo bem?');

    $controller->esquecer(gerenteRequest(1, gerenteUsuario(7, true)), $id, $jeito);
    expect(jeitoTracos(1))->not->toContain('saudacao=Oi, {nome}, tudo bem?');
    $controller->recomecar(gerenteRequest(1, gerenteUsuario(7, true)), $jeito);
    expect(jeitoTracos(1))->toBe([]);

    expect(Route::has('forja.motor.jeito.esquecer'))->toBeTrue()
        ->and(Route::has('forja.motor.jeito.recomecar'))->toBeTrue();
});

// ── UC-MOTOR-259 · esquecer, recomeçar e a medição ────────────────────────────

it('UC-MOTOR-259 · esquecer e recomeçar param de aplicar na hora e as edições antigas não ensinam de novo', function () {
    jeitoEnsinar(1, 101, 'Ana');
    jeitoEnsinar(1, 102, 'Bia');
    jeitoEnsinar(1, 103, 'Caio');
    $jeito = app(JeitoDoDono::class);

    // Esquecer a saudação: o cartão pendente perde o "Oi" na hora, o resto fica.
    $pendente = jeitoCobranca(1, 104);
    expect(jeitoCartao(1, $pendente)['mensagem'])->toStartWith('Oi, Duda, tudo bem?');
    $id = (int) DB::table(JeitoDoDono::TRACOS)->where('business_id', 1)->where('traco', 'saudacao')->whereNull('vigente_ate')->value('id');
    $r = $jeito->esquecer(1, $id, 7);
    expect($r['ok'])->toBeTrue()
        ->and($r['mensagem'])->toContain('Você começa com "Oi, <nome>, tudo bem?"');
    $agora = jeitoCartao(1, $pendente);
    expect($agora['mensagem'])->toStartWith('Olá, Duda.')
        ->and($agora['mensagem'])->toEndWith('Abraço, Wagner.');
    expect((string) DB::table(JeitoDoDono::TRACOS)->where('id', $id)->value('fim'))->toBe(JeitoDoDono::ESQUECIDO);

    // Uma edição nova com a mesma saudação não basta: as 3 antigas não contam mais.
    jeitoEnsinar(1, 105, 'Eva');
    expect(array_filter(jeitoTracos(1), static fn (string $x): bool => str_starts_with($x, 'saudacao=')))->toBe([]);

    // Recomeçar: nada vale mais, e as edições de antes não voltam a ensinar.
    $jeito->recomecar(1, 7);
    expect(jeitoTracos(1))->toBe([])
        ->and(jeitoCartao(1, $pendente)['mensagem'])->toStartWith('Olá, Duda!');
    $jeito->reaprender(1, 'cobrar_cliente');
    expect(jeitoTracos(1))->toBe([]);
    // As aprovações continuam guardadas para a medição.
    expect(DB::table(JeitoDoDono::EDICOES)->where('business_id', 1)->count())->toBe(4);
});

it('UC-MOTOR-259 · a medição guarda quanto o dono mudou e mostra a tendência em uma linha', function () {
    $jeito = app(JeitoDoDono::class);
    expect($jeito->tendencia(1)['texto'])->toBe('Nenhuma mensagem aprovada ainda.');

    // 3 aprovações editadas e depois 3 sem editar (o texto já sai do jeito dele).
    jeitoEnsinar(1, 101, 'Ana');
    jeitoEnsinar(1, 102, 'Bia');
    $parcial = $jeito->tendencia(1);
    expect($parcial['suficiente'])->toBeFalse()
        ->and($parcial['texto'])->toContain('Ainda poucas aprovações');
    jeitoEnsinar(1, 103, 'Caio');
    foreach ([104, 105] as $cliente) {
        $t = jeitoCobranca(1, $cliente);
        jeitoAprovar(1, $t, (string) jeitoCartao(1, $t)['hash']);
    }
    $t = jeitoCobranca(1, 101);
    jeitoAprovar(1, $t, (string) jeitoCartao(1, $t)['hash']);

    $tendencia = $jeito->tendencia(1);
    expect($tendencia['suficiente'])->toBeTrue()
        ->and($tendencia['recente'])->toBe(0)
        ->and($tendencia['anterior'])->toBeGreaterThan(0)
        ->and($tendencia['texto'])->toStartWith('Nas últimas 3 aprovações você mudou em média 0% do texto')
        ->and($tendencia['texto'])->toEndWith('Você está editando menos.');
    expect($jeito->paraTela(1, 7)['tendencia']['texto'])->toBe($tendencia['texto']);
});
