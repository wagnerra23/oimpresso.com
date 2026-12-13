<?php

declare(strict_types=1);

use App\Contracts\Motor\ConversaDoMotor;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\Peso;
use Modules\Forja\Entities\Motor\RegraCliente;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Http\Controllers\Motor\MemoriaController;
use Modules\Forja\Services\Motor\CicloDoMotor;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\ConversaDoMotorParaJana;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\EstadoDoCartao;
use Modules\Forja\Services\Motor\Memoria\CedoDemais;
use Modules\Forja\Services\Motor\Memoria\MemoriaDoDono;
use Modules\Forja\Services\Motor\Memoria\MemoriaPelaConversa;
use Modules\Forja\Services\Motor\Memoria\MotivoDoNao;
use Modules\Forja\Services\Motor\Regras;
use Modules\Forja\Services\Motor\RegrasDoDono;
use Modules\Forja\Services\Motor\ResumoDaManha;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

require_once __DIR__.'/../../Support/gerente-do-motor.php';

/**
 * Memória única do dono e motivo do não (US-FORJA-015, onda C).
 *
 * - Memória: uma por empresa (regras, pessoas, pendências, preferências), com a origem de cada
 *   item (o dono disse / palpite do gerente). "Não cobrar", tom e degraus continuam onde estavam
 *   e aparecem na mesma visão. Palpite não muda o motor até o dono confirmar.
 * - "Já falei com ele": nada que mande algo à pessoa (cobrança, lembrete, recado) por N dias
 *   (padrão 7, o dono escolhe), com o cartão segurado anotado no item.
 * - Conversa: "lembra que", "esquece", "o que você sabe de mim?", "já falei com o João". Só o
 *   dono escreve; a Jana só lê.
 * - Motivo do não: já pagou e valor errado → conferência; já falei → memória; não cobrar → a
 *   regra de sempre; cedo demais → o cartão espera a próxima faixa e a chance do tipo cai, com
 *   piso, fora dos pesos medidos. Recusa sem motivo segue como antes.
 *
 * Duas empresas (1 e 2, nunca a 4). Donos: 7 na empresa 1 e 8 na 2. Só roda no sqlite :memory:
 * (tabelas de origem sintéticas). Relógio: segunda, 14/12/2026, 10h em Brasília. Nenhuma
 * mensagem sai: o envio fica desligado e nada aqui chama canal.
 * Casos em Resources/js/Pages/Forja/Motor/Index.casos.md (UC-MOTOR-230 a 249).
 *
 * @covers-us US-FORJA-015
 */
function memMigrations(): array
{
    $dir = base_path('Modules/Forja/Database/Migrations/');

    return array_map(static fn (string $arq): object => require $dir.$arq, [
        '2026_12_13_100000_forja_motor_desfazer_aprovacao.php',
        '2026_12_13_110000_forja_motor_degraus_de_confianca.php',
        '2026_12_13_300000_motor_envio_por_tipo_de_destinatario.php',
        '2026_12_14_100000_forja_motor_memoria_do_dono.php',
    ]);
}

function memHoje(string $dia = '2026-12-14'): CarbonImmutable
{
    return CarbonImmutable::parse($dia, 'America/Sao_Paulo')->startOfDay();
}

/** Roda na empresa (contexto do tenant), como a tela e o agendador. */
function memNa(int $biz, Closure $f): mixed
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, $f);
}

function memMemoria(): MemoriaDoDono
{
    return app(MemoriaDoDono::class);
}

/** @return array{resposta: string, fontes: list<array{tipo: string, id: int|string}>, redigido_por: string, acoes: list<array<string, int|string>>} */
function memConversa(int $biz, ?int $userId, string $frase, bool $criaParaODono = true): array
{
    return memNa($biz, fn () => app(ConversaComDono::class)->responder($biz, $frase, memHoje(), $userId, $criaParaODono));
}

function memRecusar(int $biz, Tarefa $t, ?string $motivoTipo, ?string $nota = null, int $userId = 7): Tarefa
{
    return memNa($biz, fn () => app(DecisaoDoDono::class)->decidir($biz, (int) $t->id, DecisaoDoDono::RECUSAR, $userId, $nota, null, null, $motivoTipo));
}

/** Cartão de cobrança de um cliente da empresa, com os títulos dele. */
function memCobranca(int $biz, int $cliente, string $nome, array $titulos = [], string $acao = 'cobrar_cliente', string $sufixo = ''): Tarefa
{
    return gerenteCartao($biz, $acao, 'Cobrar '.$nome.$sufixo, [
        'chave'      => 'cliente:'.$cliente.$sufixo,
        'explicacao' => ['cliente' => $nome, 'cliente_id' => $cliente, 'titulos' => $titulos],
    ]);
}

function memFornecedor(int $biz, string $nome): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'supplier', 'name' => $nome, 'mobile' => '48977776666']);
}

/** @return array<string, mixed> */
function memCiclo(int $biz, string $dia): array
{
    return memNa($biz, fn () => app(CicloDoMotor::class)->rodar($biz, memHoje($dia), ['cobrar_cliente']));
}

/** @return list<string> chaves das cobranças propostas pelo motor na empresa */
function memPropostas(int $biz, string $dia): array
{
    return Tarefa::query()->where('business_id', $biz)->where('acao_tipo', 'cobrar_cliente')
        ->where('status', Tarefa::PROPOSTA)->whereDate('ciclo_data', $dia)->orderBy('chave')->pluck('chave')->all();
}

function memLinha(int $id): ?object
{
    return DB::table(MemoriaDoDono::TABELA)->where('business_id', '>', 0)->where('id', $id)->first();
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-14 10:00', 'America/Sao_Paulo'));
    config([
        'projectmgmt.motor.conversa_ia'      => false,
        'projectmgmt.motor.resumo_ia'        => false,
        'projectmgmt.motor.controle_percent' => 0,
        'projectmgmt.motor.envio_cliente'    => false,
    ]);
    gerenteMontar();
    foreach (memMigrations() as $m) {
        $m->up();
    }
    // O faturamento do ciclo lê a venda final (colunas que o cenário do gerente não tem).
    Schema::table('transactions', function ($t) {
        $t->string('type')->default('sell');
        $t->string('status')->default('final');
        $t->decimal('final_total', 14, 2)->default(0);
        $t->unsignedInteger('contact_id')->nullable();
    });
    foreach ([7, 8, 99] as $userId) {
        RateLimiter::clear(ConversaComDono::chaveDoLimite($userId));
    }
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        foreach (array_reverse(memMigrations()) as $m) {
            $m->down();
        }
        gerenteDerrubar();
    }
});

// ── memória única ───────────────────────────────────────────────────────────────

it('UC-MOTOR-230 · a memória junta regras do cliente, degraus e itens novos; pendência vencida vem primeiro', function () {
    $alfa = gerenteCliente(1, 'Gráfica Alfa');
    $regra = app(RegrasDoDono::class)->salvar(1, $alfa, RegraCliente::NAO_COBRAR, null, 7);
    Degrau::query()->create(['business_id' => 1, 'acao' => 'cobrar_cliente', 'degrau' => Degrau::LOTE, 'mudado_por' => 7]);
    $m = memMemoria();
    $futura = $m->lembrar(1, 7, MemoriaDoDono::PENDENCIA, 'Renovar o alvará', null, '2026-12-20');
    $vencida = $m->lembrar(1, 7, MemoriaDoDono::PENDENCIA, 'Mandar o orçamento da feira', null, '2026-12-10');
    $hoje = $m->lembrar(1, 7, MemoriaDoDono::PENDENCIA, 'Ligar para o contador', null, '2026-12-14');
    $pessoa = $m->lembrar(1, 7, MemoriaDoDono::PESSOA, 'A Ana é a contadora');
    $pref = $m->lembrar(1, 7, MemoriaDoDono::PREFERENCIA, 'Gosto de mensagem curta');
    $livre = $m->lembrar(1, 7, MemoriaDoDono::REGRA, 'Nunca cobrar antes das 9h');

    $tela = memNa(1, fn () => $m->paraTela(1, memHoje()));

    expect($tela['instalada'])->toBeTrue()
        ->and($tela['ja_falei_dias'])->toBe(7)
        ->and(array_column($tela['pendencias'], 'id'))->toBe(['m'.$vencida['id'], 'm'.$hoje['id'], 'm'.$futura['id']])
        ->and($tela['pendencias'][0]['vencida'])->toBeTrue()
        ->and($tela['pendencias'][1]['hoje'])->toBeTrue()
        // "Não cobrar" é a regra do cliente de sempre: o dono disse, o motor aplica.
        ->and($tela['regras'][0])->toMatchArray(['id' => 'rc'.$regra->id, 'origem' => 'dono', 'texto' => 'Não cobrar Gráfica Alfa.', 'vale_no_motor' => true])
        // Regra em texto livre fica anotada: o motor ainda não aplica.
        ->and(collect($tela['regras'])->firstWhere('id', 'm'.$livre['id'])['vale_no_motor'])->toBeFalse()
        ->and(array_column($tela['pessoas'], 'id'))->toBe(['m'.$pessoa['id']])
        ->and(array_column($tela['preferencias'], 'id'))->toContain('dgcobrar_cliente', 'm'.$pref['id'])
        ->and(collect($tela['preferencias'])->firstWhere('id', 'dgcobrar_cliente')['apagavel'])->toBeFalse()
        ->and($tela['palpites'])->toBe([])
        ->and($tela['total'])->toBe(8);
});

it('UC-MOTOR-231 · cada item diz a origem; palpite nunca muda o motor e só vira regra quando o dono confirma', function () {
    $alfa = gerenteCliente(1, 'Gráfica Alfa');
    memRecusar(1, memCobranca(1, $alfa, 'Gráfica Alfa', [], 'cobrar_cliente', ':a'), DecisaoDoDono::MOTIVO_BOM_PAGADOR);
    memRecusar(1, memCobranca(1, $alfa, 'Gráfica Alfa', [], 'cobrar_cliente', ':b'), DecisaoDoDono::MOTIVO_BOM_PAGADOR);
    $palpite = memMemoria()->paraTela(1, memHoje())['palpites'][0];

    expect($palpite['origem'])->toBe(MemoriaDoDono::PALPITE)
        ->and($palpite['vale_no_motor'])->toBeFalse()
        ->and($palpite['texto'])->toContain('Não cobrar este cliente?')
        // Palpite não segura nada: o motor segue podendo cobrar.
        ->and(RegrasDoDono::naoCobrar(1, $alfa))->toBeFalse()
        ->and(app(RegrasDoDono::class)->silenciado(1, 'cobrar_cliente', $alfa, memHoje()))->toBeFalse();

    // Quem não é o dono não confirma; o dono de outra empresa nem acha.
    expect(memMemoria()->confirmar(1, $palpite['id'], 99)['ok'])->toBeFalse()
        ->and(memMemoria()->confirmar(2, $palpite['id'], 8)['ok'])->toBeFalse()
        ->and(RegrasDoDono::naoCobrar(1, $alfa))->toBeFalse();

    $r = memMemoria()->confirmar(1, $palpite['id'], 7);
    $tela = memNa(1, fn () => memMemoria()->paraTela(1, memHoje()));
    expect($r['ok'])->toBeTrue()
        ->and(RegrasDoDono::naoCobrar(1, $alfa))->toBeTrue()
        ->and($tela['palpites'])->toBe([])
        ->and(collect($tela['regras'])->firstWhere('chave', RegraCliente::NAO_COBRAR))->toMatchArray(['origem' => 'dono', 'vale_no_motor' => true]);
});

it('UC-MOTOR-232 · palpite descartado sai da tela e não volta tão cedo', function () {
    $alfa = gerenteCliente(1, 'Gráfica Alfa');
    foreach ([':a', ':b'] as $s) {
        memRecusar(1, memCobranca(1, $alfa, 'Gráfica Alfa', [], 'cobrar_cliente', $s), DecisaoDoDono::MOTIVO_BOM_PAGADOR);
    }
    $id = memMemoria()->paraTela(1, memHoje())['palpites'][0]['id'];

    expect(memMemoria()->descartar(1, $id, 99)['ok'])->toBeFalse();
    $r = memMemoria()->descartar(1, $id, 7);
    expect($r['ok'])->toBeTrue()
        ->and(memMemoria()->paraTela(1, memHoje())['palpites'])->toBe([])
        ->and(memLinha((int) substr($id, 1))->descartado_em)->not->toBeNull();

    // Mais uma recusa igual: o gerente não sugere de novo.
    $t = memRecusar(1, memCobranca(1, $alfa, 'Gráfica Alfa', [], 'cobrar_cliente', ':c'), DecisaoDoDono::MOTIVO_BOM_PAGADOR);
    expect($t->explicacao['recusa'])->not->toHaveKey('palpite_id')
        ->and(memMemoria()->paraTela(1, memHoje())['palpites'])->toBe([])
        ->and(RegrasDoDono::naoCobrar(1, $alfa))->toBeFalse();
});

// ── já falei com ele ────────────────────────────────────────────────────────────

it('UC-MOTOR-233 · "já falei com ele": o ciclo não propõe cobrança à pessoa e anota o cartão segurado', function () {
    $joao = gerenteCliente(1, 'João Silva');
    $maria = gerenteCliente(1, 'Maria Souza');
    gerenteTitulo(1, $joao, 900, 40, '2026-12-14');
    gerenteTitulo(1, $maria, 700, 45, '2026-12-14');

    $r = memConversa(1, 7, 'já falei com o João Silva');
    $resumo = memCiclo(1, '2026-12-14');

    $item = DB::table(MemoriaDoDono::TABELA)->where('business_id', 1)->where('chave', MemoriaDoDono::JA_FALEI)->sole();
    $dados = json_decode((string) $item->dados, true);
    expect($r['resposta'])->toContain('não proponho nada para João Silva até 21/12')
        ->and($resumo['erros'])->toBe([])
        ->and(memPropostas(1, '2026-12-14'))->toBe(['cliente:'.$maria])
        ->and((int) $item->pessoa_id)->toBe($joao)
        ->and($item->vence_em)->toStartWith('2026-12-21')
        // O motivo fica visível: o item da memória diz que cartão deixou de aparecer.
        ->and($dados['segurados'][0]['acao'])->toBe('cobrar_cliente')
        ->and($dados['segurados'][0]['titulo'])->toContain('João Silva')
        ->and(memMemoria()->paraTela(1, memHoje())['regras'][0]['segurados_total'])->toBe(1);

    // Rodar de novo não anota o mesmo cartão duas vezes.
    memCiclo(1, '2026-12-15');
    $dados = json_decode((string) DB::table(MemoriaDoDono::TABELA)->where('id', $item->id)->value('dados'), true);
    expect($dados['segurados'])->toHaveCount(1);
});

it('UC-MOTOR-234 · "já falei" vale para tudo que manda algo à pessoa: lembrete, tarefa do gerente e recado', function () {
    $joao = gerenteCliente(1, 'João Silva');
    $beta = gerenteCliente(1, 'Loja Beta');
    $lona = memFornecedor(1, 'Lonas Sul');
    gerenteTitulo(1, $joao, 900, 40, '2026-12-14');
    gerenteTitulo(1, $beta, 300, 50, '2026-12-14');
    memMemoria()->jaFalei(1, 7, ['tipo' => 'cliente', 'id' => $joao], null, memHoje());
    memMemoria()->jaFalei(1, 7, ['tipo' => 'fornecedor', 'id' => $lona], null, memHoje());
    $regras = app(RegrasDoDono::class);

    // Cobrança, lembrete antes do vencimento e lembrete de orçamento: tudo que chega ao cliente.
    expect($regras->silenciado(1, 'cobrar_cliente', $joao, memHoje()))->toBeTrue()
        ->and($regras->silenciado(1, 'lembrar_antes_vencimento', $joao, memHoje()))->toBeTrue()
        ->and($regras->silenciado(1, 'lembrar_orcamento', $joao, memHoje()))->toBeTrue()
        // Ação interna (rascunho de compra do estoque) não manda nada a ninguém: o "já falei" não vale.
        ->and(MemoriaDoDono::falaComPessoa('repor_estoque'))->toBeFalse()
        ->and($regras->silenciado(1, 'cobrar_cliente', $beta, memHoje()))->toBeFalse();

    // Recado ao fornecedor: a pessoa do cartão está em silêncio.
    $recado = MemoriaDoDono::pessoaDoCartao('mensagem_a_pessoa', ['destinatario' => ['tipo' => 'fornecedor', 'id' => $lona, 'nome' => 'Lonas Sul']]);
    expect(MemoriaDoDono::falaComPessoa('mensagem_a_pessoa'))->toBeTrue()
        ->and(memMemoria()->emSilencio(1, $recado['tipo'], $recado['id'], memHoje()))->not->toBeNull();

    // A tarefa do gerente "cobra todos os vencidos" deixa o João de fora e diz por quê.
    memConversa(1, 7, 'cobra todos os vencidos acima de 30 dias');
    $trabalho = Trabalho::query()->where('business_id', 1)->sole();
    expect(Tarefa::query()->where('business_id', 1)->pluck('chave')->all())->toBe(['cliente:'.$beta])
        ->and($trabalho->dados['fora']['ja_falei'])->toBe(1);
});

it('UC-MOTOR-235 · o "já falei" segura 7 dias por padrão, o dono escolhe outro, e o cartão recusado diz até quando', function () {
    $joao = gerenteCliente(1, 'João Silva');
    $ana = gerenteCliente(1, 'Ana Lima');

    $t = memRecusar(1, memCobranca(1, $joao, 'João Silva', [1 => 100.0]), DecisaoDoDono::MOTIVO_JA_FALEI);
    $estado = app(EstadoDoCartao::class)->estados(1, [$t])[$t->id];
    expect($t->explicacao['recusa']['silencia_ate'])->toBe('2026-12-21')
        ->and($t->explicacao['recusa']['pessoa'])->toBe(['tipo' => 'cliente', 'id' => $joao])
        ->and($t->explicacao['recusa']['efeitos'][0])->toContain('21/12/2026')
        ->and($estado['proximo'])->toContain('21/12/2026')->toContain('já falei')
        ->and(MotivoDoNao::textoDaRecusa($t))->toContain('21/12/2026')
        ->and(memMemoria()->emSilencio(1, 'cliente', $joao, memHoje('2026-12-21')))->not->toBeNull()
        ->and(memMemoria()->emSilencio(1, 'cliente', $joao, memHoje('2026-12-22')))->toBeNull();

    // O dono escolhe 14 dias: o próximo "já falei" usa a escolha dele; fora de 1 a 90 não vale.
    expect(memMemoria()->mudarDiasJaFalei(1, 0, 7)['ok'])->toBeFalse()
        ->and(memMemoria()->mudarDiasJaFalei(1, 91, 7)['ok'])->toBeFalse()
        ->and(memMemoria()->mudarDiasJaFalei(1, 14, 99)['ok'])->toBeFalse()
        ->and(memMemoria()->mudarDiasJaFalei(1, 14, 7)['ok'])->toBeTrue()
        ->and(memMemoria()->diasJaFalei(1))->toBe(14)
        ->and(memMemoria()->diasJaFalei(2))->toBe(7);
    $r = memMemoria()->jaFalei(1, 7, ['tipo' => 'cliente', 'id' => $ana], null, memHoje());
    expect($r['ate'])->toBe('2026-12-28');
});

// ── conversa ────────────────────────────────────────────────────────────────────

it('UC-MOTOR-236 · "lembra que ..." anota pendência, regra, pessoa ou preferência, pelo jeito da frase', function () {
    $joao = gerenteCliente(1, 'João Silva');
    $conv = app(ConversaComDono::class);
    expect($conv->intencao('lembra que preciso renovar o alvará dia 20'))->toBe(MemoriaPelaConversa::LEMBRAR)
        ->and($conv->intencao('me lembra sexta de ligar pro fornecedor'))->toBe('lembrete');

    $pend = memConversa(1, 7, 'lembra que preciso renovar o alvará dia 20');
    $semData = memConversa(1, 7, 'lembra que tenho que pagar o contador');
    $regra = memConversa(1, 7, 'lembra que nunca cobrar antes das 9h');
    $pessoa = memConversa(1, 7, 'lembra que o João Silva é o sócio da Gráfica Alfa');
    $ana = memConversa(1, 7, 'lembra que a Ana Souza é a contadora');
    $pref = memConversa(1, 7, 'anota que gosto de mensagem curta');
    $naoCobrar = memConversa(1, 7, 'lembra que não é para cobrar o João Silva');
    $deNovo = memConversa(1, 7, 'lembra que preciso renovar o alvará dia 20');

    $linhas = DB::table(MemoriaDoDono::TABELA)->where('business_id', 1)->orderBy('id')->get();
    expect($pend['resposta'])->toContain('Anotado como pendência: Preciso renovar o alvará dia 20.')->toContain('20/12')
        ->and($semData['resposta'])->toContain('Você não disse a data: deixei para 21/12')
        ->and($regra['resposta'])->toContain('Anotado como regra')->toContain('o motor ainda não aplica')
        ->and($pessoa['resposta'])->toContain('Ligado a João Silva no cadastro')
        ->and($ana['resposta'])->toContain('Anotado como pessoa')
        ->and($pref['resposta'])->toContain('Anotado como preferência: Gosto de mensagem curta.')
        ->and($naoCobrar['resposta'])->toContain('o motor não propõe nem manda cobrança para João Silva')
        ->and($deNovo['resposta'])->toContain('Isso eu já sabia')
        ->and($linhas->pluck('tipo')->all())->toBe(['pendencia', 'pendencia', 'regra', 'pessoa', 'pessoa', 'preferencia'])
        ->and($linhas[0]->vence_em)->toStartWith('2026-12-20')
        ->and($linhas[1]->vence_em)->toStartWith('2026-12-21')
        ->and((int) $linhas[3]->pessoa_id)->toBe($joao)
        ->and($linhas->every(fn ($l) => $l->origem === 'dono' && (int) $l->criado_por === 7))->toBeTrue()
        // "Não é para cobrar o João Silva" virou a regra de sempre, não uma anotação.
        ->and(RegrasDoDono::naoCobrar(1, $joao))->toBeTrue();
});

it('UC-MOTOR-237 · "esquece ..." apaga o item que bate; mais de um, pergunta qual', function () {
    $joao = gerenteCliente(1, 'João Silva');
    memConversa(1, 7, 'lembra que preciso renovar o alvará dia 20');
    memConversa(1, 7, 'lembra que gosto de mensagem curta');
    memConversa(1, 7, 'lembra que gosto de mensagem com bom dia');
    app(RegrasDoDono::class)->salvar(1, $joao, RegraCliente::NAO_COBRAR, null, 7);

    $alvara = memConversa(1, 7, 'esquece o alvará');
    $ambiguo = memConversa(1, 7, 'esquece gosto de mensagem');
    $nada = memConversa(1, 7, 'esquece a viagem para Curitiba');
    $regra = memConversa(1, 7, 'esquece o não cobrar do João Silva');

    expect($alvara['resposta'])->toStartWith('Esquecido: Preciso renovar o alvará dia 20.')
        ->and($ambiguo['resposta'])->toContain('Achei mais de um item')
        ->and($nada['resposta'])->toContain('Não achei nada anotado')
        ->and($regra['resposta'])->toContain('O motor volta a propor')
        ->and(RegrasDoDono::naoCobrar(1, $joao))->toBeFalse()
        ->and(DB::table(MemoriaDoDono::TABELA)->where('business_id', 1)->pluck('tipo')->all())->toBe(['preferencia', 'preferencia']);
});

it('UC-MOTOR-238 · "o que você sabe de mim?" lista a memória; a Jana lê, mas não escreve', function () {
    expect(memConversa(1, 7, 'o que você sabe de mim?')['resposta'])->toContain('Ainda não sei nada de você');

    memMemoria()->lembrar(1, 7, MemoriaDoDono::PENDENCIA, 'Mandar o orçamento da feira', null, '2026-12-10');
    memMemoria()->lembrar(1, 7, MemoriaDoDono::PREFERENCIA, 'Gosto de mensagem curta');
    $r = memConversa(1, 7, 'o que você sabe de mim?', false);
    expect($r['resposta'])->toContain('O que eu sei de você')
        ->and($r['resposta'])->toContain('Mandar o orçamento da feira (vencida)')
        ->and($r['resposta'])->toContain('Gosto de mensagem curta');

    // Pela Jana (contrato do núcleo): ler pode; anotar, esquecer e "já falei" não.
    $jana = app(ConversaDoMotorParaJana::class);
    $le = $jana->perguntar(1, 7, 'o que você sabe de mim?');
    $anota = $jana->perguntar(1, 7, 'lembra que gosto de café');
    $esquece = $jana->perguntar(1, 7, 'esquece a mensagem curta');
    expect($le['atendida'])->toBeTrue()
        ->and($le['resposta'])->toContain('Gosto de mensagem curta')
        ->and($anota['atendida'])->toBeFalse()
        ->and($anota['resposta'])->toContain('memória do gerente')
        ->and($esquece['atendida'])->toBeFalse()
        ->and(ConversaDoMotor::INTENCOES_QUE_CRIAM)->toContain('memoria_lembrar', 'memoria_esquecer', 'ja_falei')
        ->and(ConversaDoMotor::INTENCOES_QUE_CRIAM)->not->toContain('memoria_ver')
        ->and(DB::table(MemoriaDoDono::TABELA)->where('business_id', 1)->count())->toBe(2);
});

it('UC-MOTOR-239 · "já falei com o João" acha a pessoa no cadastro, aceita os dias e pergunta quando é ambíguo', function () {
    $joao = gerenteCliente(1, 'João Silva');
    gerenteCliente(1, 'Pedro Alves');
    gerenteCliente(1, 'Pedro Alves Neto');
    $lona = memFornecedor(1, 'Lonas Sul');

    $dez = memConversa(1, 7, 'já falei com o João Silva por 10 dias');
    $forn = memConversa(1, 7, 'já conversei com a Lonas Sul');
    $ninguem = memConversa(1, 7, 'já falei com o Zé das Couves');
    $demais = memConversa(1, 7, 'já falei com o João Silva por 120 dias');

    expect($dez['resposta'])->toContain('João Silva até 24/12')
        ->and(memMemoria()->emSilencio(1, 'cliente', $joao, memHoje('2026-12-24')))->not->toBeNull()
        ->and($forn['resposta'])->toContain('Lonas Sul')
        ->and(memMemoria()->emSilencio(1, 'fornecedor', $lona, memHoje()))->not->toBeNull()
        ->and($ninguem['resposta'])->toContain('Não achei ninguém')
        ->and($demais['resposta'])->toContain('de 1 a 90 dias');

    // Dois "Pedro" parecidos sem nome exato: pergunta qual, sem marcar ninguém.
    $antes = DB::table(MemoriaDoDono::TABELA)->count();
    $pedro = memConversa(1, 7, 'já falei com o Pedro');
    expect($pedro['resposta'])->toContain('Achei mais de uma pessoa')
        ->and(DB::table(MemoriaDoDono::TABELA)->count())->toBe($antes);

    // Dizer de novo estica o prazo do mesmo item (um "já falei" por pessoa).
    memConversa(1, 7, 'já falei com o João Silva por 20 dias');
    expect(DB::table(MemoriaDoDono::TABELA)->where('business_id', 1)->where('chave', 'ja_falei')->where('pessoa_id', $joao)->count())->toBe(1)
        ->and(memMemoria()->emSilencio(1, 'cliente', $joao, memHoje())['ate'])->toBe('2027-01-03');
});

// ── só o dono, cada empresa a sua ───────────────────────────────────────────────

it('UC-MOTOR-240 · só o dono escreve na memória: conversa, serviço e tela recusam os outros', function () {
    gerenteCliente(1, 'João Silva');

    $estranho = memConversa(1, 99, 'lembra que gosto de mensagem curta');
    $outroDono = memConversa(1, 8, 'já falei com o João Silva');
    $leitura = memConversa(1, 7, 'lembra que gosto de mensagem curta', false);
    expect($estranho['resposta'])->toContain('Só o dono')
        ->and($outroDono['resposta'])->toContain('Só o dono')
        ->and($leitura['resposta'])->toContain('só leio')
        ->and(memMemoria()->lembrar(1, 99, MemoriaDoDono::PREFERENCIA, 'Gosto de mensagem curta')['ok'])->toBeFalse()
        ->and(DB::table(MemoriaDoDono::TABELA)->count())->toBe(0);

    $controller = app(MemoriaController::class);
    expect(fn () => $controller->lembrar(gerenteRequest(1, gerenteUsuario(99, false), ['tipo' => 'preferencia', 'texto' => 'Gosto de café']), memMemoria()))
        ->toThrow(HttpException::class)
        // Superadmin ou funcionário com papel não é o dono da empresa.
        ->and(fn () => $controller->diasJaFalei(gerenteRequest(1, gerenteUsuario(8, true), ['dias' => 14]), memMemoria()))
        ->toThrow(HttpException::class);
    expect(DB::table(MemoriaDoDono::TABELA)->count())->toBe(0);
});

it('UC-MOTOR-241 · cada empresa só vê e mexe na própria memória, e só marca pessoa do próprio cadastro', function () {
    $joao = gerenteCliente(1, 'João Silva');
    $daOutra = gerenteCliente(2, 'Cliente da Outra');
    $item = memMemoria()->lembrar(1, 7, MemoriaDoDono::PREFERENCIA, 'Gosto de mensagem curta');

    expect(memMemoria()->paraTela(2, memHoje())['total'])->toBe(0)
        ->and(memMemoria()->apagar(2, 'm'.$item['id'], 8)['ok'])->toBeFalse()
        ->and(memMemoria()->editar(2, 'm'.$item['id'], 8, 'Mudado pela outra', null)['ok'])->toBeFalse()
        ->and(memLinha($item['id'])->texto)->toBe('Gosto de mensagem curta')
        // A empresa 2 não marca "já falei" com cliente da empresa 1, nem o contrário.
        ->and(memMemoria()->jaFalei(2, 8, ['tipo' => 'cliente', 'id' => $joao], null, memHoje())['ok'])->toBeFalse()
        ->and(memMemoria()->jaFalei(1, 7, ['tipo' => 'cliente', 'id' => $daOutra], null, memHoje())['ok'])->toBeFalse()
        ->and(memMemoria()->gravarJaFalei(2, 'cliente', $joao, null, null, 8, memHoje()))->toBeNull()
        ->and(memConversa(2, 8, 'o que você sabe de mim?')['resposta'])->toContain('Ainda não sei nada');

    // O "já falei" da empresa 1 não segura nada na empresa 2.
    memMemoria()->jaFalei(1, 7, ['tipo' => 'cliente', 'id' => $joao], null, memHoje());
    expect(memMemoria()->pessoasEmSilencio(2, memHoje()))->toBe([])
        ->and(memMemoria()->pessoasEmSilencio(1, memHoje()))->toHaveKey('contato:'.$joao);
});

it('UC-MOTOR-242 · na tela o dono anota, muda, apaga, escolhe os dias do "já falei" e decide o palpite', function () {
    $alfa = gerenteCliente(1, 'Gráfica Alfa');
    $controller = app(MemoriaController::class);
    $dono = gerenteUsuario(7, true);

    $controller->lembrar(gerenteRequest(1, $dono, ['tipo' => 'pendencia', 'texto' => 'Renovar o alvará', 'vence_em' => '2026-12-20']), memMemoria());
    $id = (int) DB::table(MemoriaDoDono::TABELA)->where('business_id', 1)->value('id');

    // Mudar o texto da pendência não apaga a data.
    $controller->editar(gerenteRequest(1, $dono, ['texto' => 'Renovar o alvará da loja']), 'm'.$id, memMemoria());
    expect(memLinha($id)->texto)->toBe('Renovar o alvará da loja')
        ->and(memLinha($id)->vence_em)->toStartWith('2026-12-20');
    $controller->editar(gerenteRequest(1, $dono, ['vence_em' => '2026-12-22']), 'm'.$id, memMemoria());
    expect(memLinha($id)->vence_em)->toStartWith('2026-12-22');

    $controller->diasJaFalei(gerenteRequest(1, $dono, ['dias' => 30]), memMemoria());
    expect(memMemoria()->diasJaFalei(1))->toBe(30);

    foreach ([':a', ':b'] as $s) {
        memRecusar(1, memCobranca(1, $alfa, 'Gráfica Alfa', [], 'cobrar_cliente', $s), DecisaoDoDono::MOTIVO_BOM_PAGADOR);
    }
    $palpite = memMemoria()->paraTela(1, memHoje())['palpites'][0]['id'];
    $controller->confirmar(gerenteRequest(1, $dono), $palpite, memMemoria());
    expect(RegrasDoDono::naoCobrar(1, $alfa))->toBeTrue();

    $controller->apagar(gerenteRequest(1, $dono), 'm'.$id, memMemoria());
    expect(memLinha($id))->toBeNull();

    // A regra do cliente também sai daqui (mesmo efeito de "Suas regras por cliente").
    $rc = (int) RegraCliente::query()->where('business_id', 1)->value('id');
    $controller->apagar(gerenteRequest(1, $dono), 'rc'.$rc, memMemoria());
    expect(RegrasDoDono::naoCobrar(1, $alfa))->toBeFalse();
});

it('UC-MOTOR-243 · o resumo da manhã cita numa linha as pendências que vencem hoje', function () {
    memMemoria()->lembrar(1, 7, MemoriaDoDono::PENDENCIA, 'Ligar para o contador', null, '2026-12-15');
    memMemoria()->lembrar(1, 7, MemoriaDoDono::PENDENCIA, 'Pagar o aluguel', null, '2026-12-15');
    memMemoria()->lembrar(1, 7, MemoriaDoDono::PENDENCIA, 'Renovar o alvará', null, '2026-12-20');
    memMemoria()->lembrar(2, 8, MemoriaDoDono::PENDENCIA, 'Coisa da outra empresa', null, '2026-12-15');

    expect(memMemoria()->pendenciasDeHoje(1, memHoje('2026-12-15')))->toBe(['Ligar para o contador', 'Pagar o aluguel'])
        ->and(ResumoDaManha::linhaDePendencias(['A', 'B', 'C', 'D']))->toBe('Vence hoje: A; B; C e mais 1.');

    Carbon::setTestNow(CarbonImmutable::parse('2026-12-15 07:30', 'America/Sao_Paulo'));
    $resumo = memNa(1, fn () => app(ResumoDaManha::class)->montar(1, memHoje('2026-12-15')));
    expect($resumo->texto)->toContain('Vence hoje: Ligar para o contador; Pagar o aluguel.')
        ->and($resumo->texto)->not->toContain('alvará')
        ->and($resumo->texto)->not->toContain('outra empresa')
        ->and((float) $resumo->numeros['pendencias_hoje'])->toBe(2.0);
});

// ── motivo do não ───────────────────────────────────────────────────────────────

it('UC-MOTOR-244 · "já pagou" e "valor errado" mandam os títulos para a conferência, que segura a cobrança', function () {
    $joao = gerenteCliente(1, 'João Silva');
    $ana = gerenteCliente(1, 'Ana Lima');
    $tj = gerenteTitulo(1, $joao, 900, 40, '2026-12-14');
    $ta = gerenteTitulo(1, $ana, 300, 35, '2026-12-14');

    $pago = memRecusar(1, memCobranca(1, $joao, 'João Silva', [$tj => 900.0]), DecisaoDoDono::MOTIVO_JA_PAGOU);
    $errado = memRecusar(1, memCobranca(1, $ana, 'Ana Lima', [$ta => 300.0]), DecisaoDoDono::MOTIVO_VALOR_ERRADO);

    $conf = new ConferenciaDeCobrancas;
    expect($pago->explicacao['recusa']['conferencia'][0])->toMatchArray(['business_id' => 1, 'titulo_id' => $tj, 'motivo' => 'ja_pagou', 'pedido_por' => 7])
        ->and($pago->explicacao['recusa']['efeitos'][0])->toContain('conferência')
        ->and($pago->motivo)->toBe('Cliente já pagou')
        ->and($errado->explicacao['recusa']['conferencia'][0]['motivo'])->toBe('valor_errado')
        ->and($conf->idsBloqueados(1, memHoje()))->toHaveKeys([$tj, $ta])
        ->and(array_column($conf->motivosDoTitulo(1, $tj, memHoje()), 'motivo'))->toContain(ConferenciaDeCobrancas::JA_PAGO_PELO_DONO)
        ->and(array_column($conf->motivosDoTitulo(1, $ta, memHoje()), 'motivo'))->toContain(ConferenciaDeCobrancas::VALOR_ERRADO_PELO_DONO)
        ->and($conf->idsBloqueados(2, memHoje()))->toBe([]);

    // Conferido pelo dono: o título volta a poder ser cobrado.
    $conf->marcar(1, $tj, ConferenciaDeCobrancas::JA_PAGO_PELO_DONO, 7, 'o pagamento não entrou', memHoje());
    expect(array_column($conf->motivosDoTitulo(1, $tj, memHoje()), 'motivo'))->not->toContain(ConferenciaDeCobrancas::JA_PAGO_PELO_DONO);
});

it('UC-MOTOR-245 · "não cobrar este cliente" vira a regra de sempre, com origem "o dono disse"', function () {
    $joao = gerenteCliente(1, 'João Silva');
    $outraAberta = memCobranca(1, $joao, 'João Silva', [], 'lembrar_antes_vencimento');

    $t = memRecusar(1, memCobranca(1, $joao, 'João Silva', [1 => 100.0]), DecisaoDoDono::MOTIVO_NAO_COBRAR);
    expect($t->status)->toBe(Tarefa::RECUSADA)
        ->and($t->explicacao['recusa']['regra'])->toMatchArray(['tipo' => RegraCliente::NAO_COBRAR, 'contato_id' => $joao, 'origem' => 'dono'])
        ->and(RegrasDoDono::naoCobrar(1, $joao))->toBeTrue()
        ->and(RegrasDoDono::naoCobrar(2, $joao))->toBeFalse()
        ->and($outraAberta->fresh()->status)->toBe(Tarefa::EXPIRADA);

    // Cartão sem cliente (recado ao fornecedor): o motivo não cabe e nada muda.
    $lona = memFornecedor(1, 'Lonas Sul');
    $recado = gerenteCartao(1, 'mensagem_a_pessoa', 'Recado à Lonas Sul', ['explicacao' => ['destinatario' => ['tipo' => 'fornecedor', 'id' => $lona, 'nome' => 'Lonas Sul']]]);
    expect(fn () => memRecusar(1, $recado, DecisaoDoDono::MOTIVO_NAO_COBRAR))->toThrow(DomainException::class)
        ->and($recado->fresh()->status)->toBe(Tarefa::PROPOSTA);
});

it('UC-MOTOR-246 · "cedo demais": o cartão espera a próxima faixa e a chance do tipo cai, com piso, fora dos pesos e do controle', function () {
    $joao = gerenteCliente(1, 'João Silva');
    gerenteTitulo(1, $joao, 900, 40, '2026-12-14');
    memCiclo(1, '2026-12-14');
    $cartao = Tarefa::query()->where('business_id', 1)->where('chave', 'cliente:'.$joao)->sole();
    $pesosAntes = Peso::query()->count();

    $t = memRecusar(1, $cartao, DecisaoDoDono::MOTIVO_CEDO_DEMAIS);
    expect($t->acao_chave)->toBe('cobrar_cliente:31-60')
        ->and($t->explicacao['recusa']['peso'])->toMatchArray(['acao_chave' => 'cobrar_cliente:31-60', 'recusas' => 1, 'fator_antes' => 1.0, 'fator_depois' => 0.85, 'piso' => 0.5])
        ->and($t->explicacao['recusa']['adiado_na_faixa'])->toBe('cobrar_cliente:31-60')
        ->and(CicloDoMotor::contaParaPeso($t))->toBeFalse()
        ->and(Peso::query()->count())->toBe($pesosAntes);

    // Outro cliente na mesma faixa entra com a chance cortada; o do João espera a próxima faixa.
    $maria = gerenteCliente(1, 'Maria Souza');
    gerenteTitulo(1, $maria, 700, 45, '2026-12-15');
    $resumo = memCiclo(1, '2026-12-15');
    $nova = Tarefa::query()->where('business_id', 1)->where('chave', 'cliente:'.$maria)->sole();
    $cedo = $nova->explicacao['cedo_demais'];
    expect($resumo['erros'])->toBe([])
        ->and(memPropostas(1, '2026-12-15'))->toBe(['cliente:'.$maria])
        ->and($cedo['recusas'])->toBe(1)
        ->and((float) $cedo['fator'])->toBe(0.85)
        ->and(round((float) $nova->chance, 4))->toBe(round((float) $cedo['chance_medida'] * 0.85, 4))
        // O grupo de controle é sorteado pela chave, sem olhar a chance: continua igual.
        ->and($nova->grupo)->toBe(Regras::grupo(1, $nova->chave, 0))
        ->and(Peso::query()->count())->toBe($pesosAntes);

    // Muitas recusas assim: a chance cai até o piso e nunca zera.
    expect(CedoDemais::fator(0))->toBe(1.0)
        ->and(CedoDemais::fator(2))->toBe(0.7225)
        ->and(CedoDemais::fator(50))->toBe(0.5);

    // Quando a dívida passa para a próxima faixa, o João volta a ser proposto.
    DB::table('fin_titulos')->where('cliente_id', $joao)->update(['vencimento' => '2026-10-01', 'emissao' => '2026-09-01']);
    memCiclo(1, '2026-12-16');
    expect(Tarefa::query()->where('business_id', 1)->where('chave', 'cliente:'.$joao)->whereDate('ciclo_data', '2026-12-16')->value('acao_chave'))->toBe('cobrar_cliente:61-90');
});

it('UC-MOTOR-247 · recusa sem motivo segue como antes; "Outro motivo" pede o texto e só guarda', function () {
    $joao = gerenteCliente(1, 'João Silva');
    $pesosAntes = Peso::query()->count();

    $livre = memRecusar(1, memCobranca(1, $joao, 'João Silva', [], 'cobrar_cliente', ':a'), null, 'cliente pediu prazo');
    expect($livre->status)->toBe(Tarefa::RECUSADA)
        ->and($livre->motivo)->toBe('cliente pediu prazo')
        ->and($livre->explicacao['recusa']['tipo'])->toBe('outro')
        ->and($livre->explicacao['recusa']['efeitos'])->toBe(['O motivo fica guardado.'])
        ->and(MotivoDoNao::textoDaRecusa($livre))->toBe('Recusada. O motivo fica guardado para o motor aprender.')
        ->and(CicloDoMotor::contaParaPeso($livre))->toBeFalse();

    $semNada = memCobranca(1, $joao, 'João Silva', [], 'cobrar_cliente', ':b');
    expect(fn () => memRecusar(1, $semNada, null, null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => memRecusar(1, $semNada, DecisaoDoDono::MOTIVO_OUTRO, 'ab'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => memRecusar(1, $semNada, 'inventado', 'qualquer coisa'))->toThrow(InvalidArgumentException::class);
    $outro = memRecusar(1, $semNada, DecisaoDoDono::MOTIVO_OUTRO, 'vou passar lá amanhã');
    expect($outro->motivo)->toBe('vou passar lá amanhã')
        ->and(DecisaoDoDono::MOTIVOS[DecisaoDoDono::MOTIVO_OUTRO])->toBe('Outro motivo')
        ->and(DecisaoDoDono::MOTIVOS_DA_TELA)->toBe(['ja_pagou', 'ja_falei', 'valor_errado', 'cedo_demais', 'nao_cobrar', 'outro'])
        // Nada na memória, nenhuma regra, nenhum peso: só guardado.
        ->and(DB::table(MemoriaDoDono::TABELA)->count())->toBe(0)
        ->and(RegrasDoDono::naoCobrar(1, $joao))->toBeFalse()
        ->and(Peso::query()->count())->toBe($pesosAntes);
});

it('UC-MOTOR-248 · recusas repetidas do mesmo cliente viram palpite "não cobrar", que espera o dono', function () {
    $alfa = gerenteCliente(1, 'Gráfica Alfa');
    $beta = gerenteCliente(1, 'Loja Beta');

    $primeira = memRecusar(1, memCobranca(1, $alfa, 'Gráfica Alfa', [], 'cobrar_cliente', ':a'), DecisaoDoDono::MOTIVO_BOM_PAGADOR);
    expect($primeira->explicacao['recusa'])->not->toHaveKey('palpite_id')
        ->and(memMemoria()->paraTela(1, memHoje())['palpites'])->toBe([]);

    // Recusa de outro cliente não soma; "outro motivo" também não.
    memRecusar(1, memCobranca(1, $beta, 'Loja Beta', [], 'cobrar_cliente', ':a'), DecisaoDoDono::MOTIVO_BOM_PAGADOR);
    memRecusar(1, memCobranca(1, $alfa, 'Gráfica Alfa', [], 'cobrar_cliente', ':o'), DecisaoDoDono::MOTIVO_OUTRO, 'outra coisa');
    expect(memMemoria()->paraTela(1, memHoje())['palpites'])->toBe([]);

    $segunda = memRecusar(1, memCobranca(1, $alfa, 'Gráfica Alfa', [], 'cobrar_cliente', ':b'), DecisaoDoDono::MOTIVO_BOM_PAGADOR);
    $palpites = memMemoria()->paraTela(1, memHoje())['palpites'];
    expect($segunda->explicacao['recusa']['palpite_id'])->toBeInt()
        ->and(collect($segunda->explicacao['recusa']['efeitos'])->last())->toContain('palpite')
        ->and($palpites)->toHaveCount(1)
        ->and($palpites[0]['pessoa'])->toMatchArray(['tipo' => 'cliente', 'id' => $alfa])
        ->and(memMemoria()->paraTela(2, memHoje())['palpites'])->toBe([])
        // Terceira recusa: o palpite que já está lá não se repete.
        ->and(memRecusar(1, memCobranca(1, $alfa, 'Gráfica Alfa', [], 'cobrar_cliente', ':c'), DecisaoDoDono::MOTIVO_BOM_PAGADOR)->explicacao['recusa'])->not->toHaveKey('palpite_id');

    // Quem já tem a regra "não cobrar" não ganha palpite.
    app(RegrasDoDono::class)->salvar(1, $beta, RegraCliente::NAO_COBRAR, null, 7);
    $b = memRecusar(1, memCobranca(1, $beta, 'Loja Beta', [], 'cobrar_cliente', ':b'), DecisaoDoDono::MOTIVO_BOM_PAGADOR);
    expect($b->explicacao['recusa'])->not->toHaveKey('palpite_id');
});

it('UC-MOTOR-249 · arquitetura: sem modelo novo, tabela com business_id, nada envia, tela com a seção e os chips', function () {
    $base = base_path('Modules/Forja/');
    $migracao = (string) file_get_contents($base.'Database/Migrations/2026_12_14_100000_forja_motor_memoria_do_dono.php');
    $servicos = '';
    foreach (glob($base.'Services/Motor/Memoria/*.php') ?: [] as $arq) {
        $servicos .= (string) file_get_contents($arq);
    }
    $index = (string) file_get_contents($base.'Resources/js/Pages/Forja/Motor/Index.tsx');
    $chips = (string) file_get_contents($base.'Resources/js/Pages/Forja/Motor/_components/MotivoDoNao.tsx');
    $controller = (string) file_get_contents($base.'Http/Controllers/Motor/MemoriaController.php');

    expect($migracao)->toContain("'business_id'")
        ->and(glob($base.'Entities/Motor/Memoria*.php') ?: [])->toBe([])
        ->and($servicos)->not->toContain('->enviar(')
        ->and($servicos)->not->toContain('Whatsapp\\')
        ->and($servicos)->not->toContain('Mail::to')
        ->and($servicos)->not->toContain('Notification::send')
        // Toda escrita confere o dono; a tabela é sempre lida com a empresa.
        ->and($servicos)->toContain('DonoDaEmpresa::class)->confere')
        ->and(substr_count($servicos, "where('business_id'"))->toBeGreaterThan(15)
        ->and($controller)->toContain('DonoDaEmpresa::class)->confere')
        ->and($index)->toContain("import MemoriaDoDono from './_components/MemoriaDoDono'")
        ->and($index)->toContain('<MemoriaDoDono />');
    foreach (DecisaoDoDono::MOTIVOS_DA_TELA as $chave) {
        expect($chips)->toContain("'".$chave."'");
    }
});
