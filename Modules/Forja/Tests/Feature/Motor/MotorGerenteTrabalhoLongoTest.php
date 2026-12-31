<?php

declare(strict_types=1);

use App\Contracts\Motor\ConversaDoMotor;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Http\Controllers\Motor\TrabalhoLongoController;
use Modules\Forja\Jobs\Motor\TrabalhoLongoJob;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\ConversaDoMotorParaJana;
use Modules\Forja\Services\Motor\Gerente\InterpretadorDePedidos;
use Modules\Forja\Services\Motor\Gerente\PaginaDasTarefas;
use Modules\Forja\Services\Motor\Gerente\Passos;
use Modules\Forja\Services\Motor\Gerente\RodadaDoGerente;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\CaixaDeFerramentas;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\GastoDeIa;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\IaDoTrabalhador;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\RelatorioDoTrabalho;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhadorLongo;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhosLongos;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class);

require_once __DIR__.'/../../Support/gerente-do-motor.php';

/**
 * Trabalho longo em segundo plano (US-FORJA-017, onda C): o dono pede algo que leva tempo ("levanta
 * os clientes que pararam de comprar há 90 dias e prepara a reativação"), o gerente faz sozinho num
 * job na fila, só com ferramentas de leitura da própria empresa, e volta com o resultado no cartão
 * da tarefa. Ação sugerida vira cartão de proposta normal do motor: nada roda sozinho.
 *
 * O modelo de IA é simulado ({@see lonIa}): a mesma entrada dá sempre o mesmo trabalho. Sem o
 * simulado, a IA real não tem chave no teste e o trabalhador segue pela regra.
 *
 * Duas empresas (1 e 2, nunca a 4). Donos: 7 na empresa 1 e 8 na 2. Só roda no sqlite :memory:
 * (tabelas de origem sintéticas). Relógio: segunda, 14/12/2026, 10h em Brasília. Valores de teste.
 * Casos em Resources/js/Pages/Forja/Motor/Tarefas.casos.md (UC-MOTOR-260 a 269).
 *
 * @covers-us US-FORJA-017
 */
function lonAgora(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-14 10:00', 'America/Sao_Paulo');
}

/** Valor de teste no formato da tela, montado pelo mesmo formatador do gerente (sem R$ literal no git). */
function lonRs(float $valor): string
{
    return Passos::rs($valor);
}

function lonMigracao(): object
{
    return require base_path('Modules/Forja/Database/Migrations/2026_12_14_120000_create_forja_motor_gastos_ia_table.php');
}

/** @return array{resposta: string, fontes: list<array{tipo: string, id: int|string}>, redigido_por: string, acoes: list<array<string, int|string>>} */
function lonPedir(int $biz, ?int $userId, string $frase, bool $criaParaODono = true): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(ConversaComDono::class)->responder($biz, $frase, null, $userId, $criaParaODono));
}

function lonTrabalho(int $biz): Trabalho
{
    return Trabalho::query()->where('business_id', $biz)->where('tipo', 'trabalho_longo')->sole();
}

/** @return list<string> */
function lonChaves(Trabalho $t): array
{
    return array_map(static fn (array $p): string => (string) $p['chave'], (array) $t->fresh()->passos);
}

/**
 * Modelo de IA simulado: devolve os planos e as frases na ordem, com o custo dado por chamada, e
 * guarda o que recebeu (para conferir que só chegam dados da empresa).
 *
 * @param  list<list<array<string, mixed>>>  $planos
 * @param  list<string>  $frases
 */
function lonIa(array $planos = [], array $frases = [], float $custo = 0.01): IaDoTrabalhador
{
    $ia = new class($planos, $frases, $custo) extends IaDoTrabalhador {
        /** @var list<array<string, mixed>> */
        public array $chamadas = [];

        public function __construct(public array $planos, public array $frases, public float $custo) {}

        public function disponivel(): bool
        {
            return true;
        }

        public function planejar(int $businessId, string $pedido, array $catalogo, int $maxPassos): ?array
        {
            $this->chamadas[] = ['modo' => 'planejar', 'business_id' => $businessId, 'catalogo' => array_column($catalogo, 'nome')];

            return ['passos' => array_shift($this->planos) ?? [], 'custo' => $this->custo];
        }

        public function escrever(int $businessId, string $pedido, array $coletas): ?array
        {
            $this->chamadas[] = ['modo' => 'escrever', 'business_id' => $businessId, 'coletas' => $coletas];

            return ['frase' => array_shift($this->frases) ?? '', 'tabela_de' => null, 'custo' => $this->custo];
        }
    };
    app()->instance(IaDoTrabalhador::class, $ia);

    return $ia;
}

function lonVenda(int $biz, int $cliente, float $total, int $diasAtras): void
{
    DB::table('transactions')->insert([
        'business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'contact_id' => $cliente, 'final_total' => $total,
        'transaction_date' => lonAgora()->subDays($diasAtras)->setTime(11, 0)->format('Y-m-d H:i:s'),
    ]);
}

function lonFornecedor(int $biz, string $nome): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'supplier', 'name' => $nome]);
}

function lonCompra(int $biz, int $fornecedor, int $produto, float $qtd, float $preco, int $diasAtras): void
{
    $id = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'type' => 'purchase', 'status' => 'received', 'contact_id' => $fornecedor, 'final_total' => $qtd * $preco,
        'transaction_date' => lonAgora()->subDays($diasAtras)->setTime(9, 0)->format('Y-m-d H:i:s'),
    ]);
    DB::table('purchase_lines')->insert(['transaction_id' => $id, 'product_id' => $produto, 'quantity' => $qtd, 'purchase_price_inc_tax' => $preco, 'quantity_returned' => 0]);
}

/** Empresa 1: lona da Lonas Sul (2 compras de 10 a 50 cada) e da Distribuidora Norte (5 a 60); tinta e compra velha fora. Empresa 2: lona da Fornecedor da Outra. */
function lonCompras(): void
{
    $sul = lonFornecedor(1, 'Lonas Sul');
    $norte = lonFornecedor(1, 'Distribuidora Norte');
    $lona = gerenteProduto(1, 'Lona 440g 3m', 0)['produto'];
    $tinta = gerenteProduto(1, 'Tinta azul', 0)['produto'];
    lonCompra(1, $sul, $lona, 10, 50, 20);
    lonCompra(1, $sul, $lona, 10, 50, 60);
    lonCompra(1, $norte, $lona, 5, 60, 90);
    lonCompra(1, $norte, $tinta, 3, 40, 30);   // outro produto
    lonCompra(1, $norte, $lona, 50, 10, 250);  // fora dos 6 meses

    $outra = lonFornecedor(2, 'Fornecedor da Outra');
    $lona2 = gerenteProduto(2, 'Lona 440g 3m', 0)['produto'];
    lonCompra(2, $outra, $lona2, 7, 70, 15);
}

/** Empresa 1: Bruno parado há 200 dias (ticket 1000), Ana há 120 dias (ticket 400), Carla comprou há 10 dias. Empresa 2: Cliente da Outra parada. */
function lonClientes(): array
{
    $ana = gerenteCliente(1, 'Ana Souza');
    $bruno = gerenteCliente(1, 'Bruno Lima');
    $carla = gerenteCliente(1, 'Carla Dias');
    $outra = gerenteCliente(2, 'Cliente da Outra');
    lonVenda(1, $ana, 500, 120);
    lonVenda(1, $ana, 300, 150);
    lonVenda(1, $bruno, 1000, 200);
    lonVenda(1, $carla, 200, 10);
    lonVenda(2, $outra, 800, 300);

    return compact('ana', 'bruno', 'carla', 'outra');
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(lonAgora());
    config([
        'projectmgmt.motor.conversa_ia'                 => false,
        'projectmgmt.motor.trabalho_longo_ia'           => true,
        'projectmgmt.motor.trabalho_longo_teto_dia_usd' => 0.5,
        'projectmgmt.motor.trabalho_longo_max_passos'   => 6,
        'projectmgmt.motor.trabalho_longo_max_minutos'  => 10,
        'ai.providers.openai.key'                       => '', // a IA real nunca é chamada no teste
    ]);
    gerenteMontar();
    lonMigracao()->down();
    lonMigracao()->up();
    Schema::table('transactions', function ($t) {
        $t->string('type')->default('sell');
        $t->string('status')->default('final');
        $t->unsignedInteger('contact_id')->nullable();
        $t->decimal('final_total', 14, 2)->default(0);
    });
    Schema::dropIfExists('purchase_lines');
    Schema::create('purchase_lines', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('transaction_id');
        $t->unsignedInteger('product_id');
        $t->decimal('quantity', 14, 4);
        $t->decimal('purchase_price_inc_tax', 14, 4);
        $t->decimal('quantity_returned', 14, 4)->default(0);
    });
    // Quadro da Produção falso: cartões por empresa, como o real devolve.
    $this->quadro = new class {
        /** @var array<int, list<array<string, mixed>>> */
        public array $cartoes = [];

        public function cartoes(int $businessId, $hoje): array
        {
            return $this->cartoes[$businessId] ?? [];
        }
    };
    app()->instance(\Modules\Producao\Services\QuadroDaProducao::class, $this->quadro);
    foreach ([7, 8, 99] as $userId) {
        RateLimiter::clear(ConversaComDono::chaveDoLimite($userId));
    }
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        Schema::dropIfExists('purchase_lines');
        lonMigracao()->down();
        gerenteDerrubar();
    }
});

it('UC-MOTOR-260 · o pedido de trabalho longo na conversa vira tarefa na fila, e a resposta diz numa linha o que o gerente faz primeiro', function () {
    Queue::fake();

    $r = lonPedir(1, 7, 'Levanta os clientes que pararam de comprar há 90 dias e prepara a reativação');

    $t = lonTrabalho(1);
    expect($r['resposta'])->toBe('Combinado: primeiro vou levantar os clientes sem comprar há mais de 90 dias. O resultado fica no cartão da tarefa “Clientes sem comprar há mais de 90 dias e a reativação”; só te chamo se houver algo para você decidir.')
        ->and(substr_count($r['resposta'], "\n"))->toBe(0)
        ->and($r['fontes'][0])->toBe(['tipo' => 'trabalho', 'id' => (int) $t->id])
        ->and($t->origem)->toBe(Trabalho::ORIGEM_CONVERSA)
        ->and($t->user_id)->toBe(7)
        ->and($t->estado)->toBe(Trabalho::TRABALHANDO)
        ->and($t->dados['leitura']['acoes_pedidas'])->toBe(['reativar']);
    Queue::assertPushedOn('forja-motor', TrabalhoLongoJob::class, fn (TrabalhoLongoJob $j): bool => $j->businessId === 1 && $j->trabalhoId === (int) $t->id);

    // O mesmo pedido de novo não abre outro trabalho.
    expect(lonPedir(1, 7, 'levanta os clientes que pararam de comprar há 90 dias e prepara a reativação')['resposta'])->toStartWith('Já estou nesse trabalho')
        ->and(Trabalho::query()->where('business_id', 1)->count())->toBe(1);

    // Os quatro pedidos de exemplo são lidos por regra; as perguntas de sempre continuam como antes.
    $leitura = fn (string $f): ?string => InterpretadorDePedidos::ler($f, lonAgora())['assunto'] ?? null;
    expect($leitura('compara o que paguei de lona nos últimos 6 meses por fornecedor'))->toBe('compras_por_fornecedor')
        ->and($leitura('prepara a lista do que cobrar esta semana com o motivo de cada um'))->toBe('cobrar_semana')
        ->and($leitura('vê quais OS estão atrasadas e por quê'))->toBe('os_atrasadas')
        ->and(app(ConversaComDono::class)->intencao('compara o que paguei de lona nos últimos 6 meses por fornecedor'))->toBe('trabalho_longo')
        ->and(app(ConversaComDono::class)->intencao('cobra a Ana Souza'))->toBe('cobrar')
        ->and(app(ConversaComDono::class)->intencao('O que faço hoje?'))->toBe('prioridades')
        ->and(app(ConversaComDono::class)->intencao('pede pro fornecedor da lona mandar a cotação'))->toBe('recado')
        ->and(app(ConversaComDono::class)->intencao('cobra todos os vencidos acima de 30 dias'))->toBe('tarefa');
});

it('UC-MOTOR-261 · o job toca os passos e a tarefa mostra ✓ ✱ ○: trabalhando enquanto lê, feito no fim', function () {
    lonCompras();
    Queue::fake();
    lonPedir(1, 7, 'compara o que paguei de lona nos últimos 6 meses por fornecedor');
    $t = lonTrabalho(1);

    $antes = app(PaginaDasTarefas::class)->tarefa($t->fresh());
    expect($antes['estado'])->toBe(Trabalho::TRABALHANDO)
        ->and(array_column($antes['passos'], 'marca'))->toBe(['✱'])
        ->and($antes['passos'][0]['texto'])->toBe('Planejar o levantamento')
        ->and($antes['projeto'])->toBe(['chave' => 'trabalho_longo', 'rotulo' => 'Trabalhos longos']);

    // O worker da fila pega o job.
    (new TrabalhoLongoJob(1, (int) $t->id))->handle(app(TrabalhadorLongo::class), app(ContextoEmpresa::class));

    $t->refresh();
    $depois = app(PaginaDasTarefas::class)->tarefa($t);
    expect(lonChaves($t))->toBe(['planejar', 'ler:0', 'escrever'])
        ->and($t->estado)->toBe(Trabalho::FEITO)
        ->and(array_column($depois['passos'], 'marca'))->toBe(['✓', '✓', '✓'])
        ->and($depois['passos'][1]['texto'])->toBe('Somar as compras de lona dos últimos 6 meses, por fornecedor')
        ->and($t->resultado)->toBe(lonRs(1300.00).' pagos em lona nos últimos 6 meses, a 2 fornecedores. Quem mais recebeu: Lonas Sul, com '.lonRs(1000.00).' em 2 compras; preço médio de '.lonRs(50.00).'.')
        ->and($t->concluido_em)->not->toBeNull()
        ->and($t->dados)->not->toHaveKey('na_fila_em');
});

it('UC-MOTOR-262 · o trabalhador só lê dados da própria empresa, e nada de uma empresa aparece na outra', function () {
    lonCompras();
    $ia = lonIa(frases: ['']);

    lonPedir(2, 8, 'compara o que paguei de lona nos últimos 6 meses por fornecedor');
    lonPedir(1, 7, 'compara o que paguei de lona nos últimos 6 meses por fornecedor');

    $um = lonTrabalho(1);
    $dois = lonTrabalho(2);
    expect($dois->dados['relatorio']['tabelas'][0]['linhas'])->toBe([['Fornecedor da Outra', lonRs(490.00), '7', '1', lonRs(70.00)]])
        ->and(collect($um->dados['relatorio']['tabelas'][0]['linhas'])->pluck(0)->all())->toBe(['Lonas Sul', 'Distribuidora Norte'])
        ->and(json_encode($um->dados))->not->toContain('Fornecedor da Outra')
        ->and(json_encode($dois->dados))->not->toContain('Lonas Sul');

    // O que chega ao modelo de IA é só da empresa do trabalho.
    $escritas = collect($ia->chamadas)->where('modo', 'escrever')->values();
    expect($escritas[0]['business_id'])->toBe(2)
        ->and(json_encode($escritas[0]['coletas']))->not->toContain('Lonas Sul')
        ->and(json_encode($escritas[1]['coletas']))->not->toContain('Fornecedor da Outra');

    // Ferramenta sem empresa não roda; trabalho de outra empresa não se cancela.
    expect(fn () => app(CaixaDeFerramentas::class)->ler(0, 'caixa_da_empresa', [], lonAgora()))->toThrow(InvalidArgumentException::class)
        ->and(app(TrabalhosLongos::class)->cancelar(2, (int) $um->id, 8, lonAgora())['ok'])->toBeFalse();

    // O catálogo da IA só tem as ferramentas de leitura da empresa (nada de internet).
    expect(array_column(app(CaixaDeFerramentas::class)->catalogo(), 'nome'))->toBe(['clientes_parados', 'titulos_vencidos', 'titulos_a_vencer', 'os_atrasadas', 'compras_por_fornecedor', 'cartoes_do_motor', 'caixa_da_empresa']);
});

it('UC-MOTOR-263 · o resultado fica no cartão da tarefa: a frase primeiro, depois a tabela, depois de onde veio cada número', function () {
    lonCompras();
    lonIa(frases: ['Você pagou '.lonRs(1300.00).' em lona nos últimos 6 meses; a Lonas Sul levou '.lonRs(1000.00).'.'], custo: 0.01);

    lonPedir(1, 7, 'compara o que paguei de lona nos últimos 6 meses por fornecedor');

    $t = lonTrabalho(1);
    $tela = app(PaginaDasTarefas::class)->tarefa($t);
    $r = $tela['trabalho_longo']['relatorio'];
    expect($t->estado)->toBe(Trabalho::FEITO)
        ->and($r['frase'])->toBe('Você pagou '.lonRs(1300.00).' em lona nos últimos 6 meses; a Lonas Sul levou '.lonRs(1000.00).'.')
        ->and($t->resultado)->toBe($r['frase'])
        ->and($r['redigido_por'])->toBe('ia')
        ->and($r['barrado'])->toBeFalse()
        ->and($r['tabelas'][0]['colunas'])->toBe(['Fornecedor', 'Total pago', 'Quantidade', 'Compras', 'Preço médio'])
        ->and($r['tabelas'][0]['linhas'][0])->toBe(['Lonas Sul', lonRs(1000.00), '20', '2', lonRs(50.00)])
        ->and(array_column($r['numeros'], 'numero'))->toBe(['1.300,00', '6', '1.000,00'])
        ->and($r['numeros'][0]['de'])->toBe('Somar as compras de lona dos últimos 6 meses, por fornecedor')
        ->and($r['origens'][0]['de_onde'])->toContain('Compras recebidas da empresa')
        ->and($r['origens'][0]['parametros'])->toBe('produto: lona, meses: 6, limite: 20')
        ->and($tela['trabalho_longo']['pode_cancelar'])->toBeFalse()
        // O custo da IA fica na conta do dia da empresa.
        ->and(app(GastoDeIa::class)->doDia(1, lonAgora()))->toBe(0.01)
        ->and(app(GastoDeIa::class)->doDia(2, lonAgora()))->toBe(0.0);
});

it('UC-MOTOR-264 · número que a IA inventou é barrado: fica a frase da regra, com os números das ferramentas', function () {
    lonCompras();
    lonIa(frases: ['Você pagou '.lonRs(9999.00).' em lona nos últimos 6 meses.']);

    lonPedir(1, 7, 'compara o que paguei de lona nos últimos 6 meses por fornecedor');

    $r = lonTrabalho(1)->dados['relatorio'];
    expect($r['barrado'])->toBeTrue()
        ->and($r['redigido_por'])->toBe('regra')
        ->and($r['frase'])->toBe(lonRs(1300.00).' pagos em lona nos últimos 6 meses, a 2 fornecedores. Quem mais recebeu: Lonas Sul, com '.lonRs(1000.00).' em 2 compras; preço médio de '.lonRs(50.00).'.')
        ->and($r['frase'])->not->toContain('9.999');

    // A conferência: todo número citado veio de uma ferramenta.
    $coletas = [['passo' => 'x', 'resumo' => lonRs(1300.00).' em 2 compras.', 'linhas' => [['Lonas Sul', lonRs(1000.00)]]]];
    expect(RelatorioDoTrabalho::numerosConferem('Foram '.lonRs(1300.00).', '.lonRs(1000.00).' da Lonas Sul.', $coletas))->toBeTrue()
        ->and(RelatorioDoTrabalho::numerosConferem('Foram '.lonRs(1300.00).' em 3 compras.', $coletas))->toBeFalse()
        ->and(RelatorioDoTrabalho::numerosConferem('Foram 1.300 no total.', $coletas))->toBeFalse();
});

it('UC-MOTOR-265 · bateu no limite de passos ou de tempo: a tarefa fica parada com o motivo e o que já conseguiu', function () {
    $hoje = '2026-12-14';
    $alfa = gerenteCliente(1, 'Gráfica Alfa');
    gerenteTitulo(1, $alfa, 900, 45, $hoje);
    config(['projectmgmt.motor.trabalho_longo_max_passos' => 1]);

    lonPedir(1, 7, 'prepara a lista do que cobrar esta semana com o motivo de cada um');

    $t = lonTrabalho(1);
    expect(lonChaves($t))->toBe(['planejar', 'ler:0', 'limite', 'escrever', 'propor'])
        ->and($t->estado)->toBe(Trabalho::PARADO)
        ->and($t->motivo)->toStartWith('Bati no limite de 1 leitura por trabalho.')
        ->and($t->dados['relatorio']['parcial'])->toBeTrue()
        ->and($t->dados['relatorio']['frase'])->toBe(lonRs(900.00).' em contas vencidas, de 1 cliente (1 título).')
        // Parou antes de propor: nenhum cartão.
        ->and(Tarefa::query()->where('business_id', 1)->count())->toBe(0);

    // Tempo: o trabalho que passou de 10 minutos para na rodada do gerente, com o motivo.
    config(['projectmgmt.motor.trabalho_longo_max_passos' => 6]);
    Queue::fake();
    lonPedir(1, 7, 'levanta os clientes que pararam de comprar há 90 dias');
    $lento = Trabalho::query()->where('business_id', 1)->where('estado', Trabalho::TRABALHANDO)->sole();
    $lento->dados = array_merge((array) $lento->dados, ['iniciado_em' => lonAgora()->subMinutes(20)->toIso8601String(), 'na_fila_em' => null]);
    $lento->save();
    app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(RodadaDoGerente::class)->rodar(1, lonAgora()));

    $lento->refresh();
    expect($lento->estado)->toBe(Trabalho::PARADO)
        ->and($lento->motivo)->toStartWith('Passei do tempo máximo de 10 minutos por trabalho.')
        ->and($lento->dados['relatorio']['parcial'])->toBeTrue();
});

it('UC-MOTOR-266 · bateu no teto de custo de IA da empresa no dia: a tarefa para com o motivo, e a outra empresa segue', function () {
    config(['projectmgmt.motor.trabalho_longo_teto_dia_usd' => 0.03, 'projectmgmt.motor.trabalho_longo_custo_estimado_usd' => 0.02]);
    lonIa(planos: [[['ferramenta' => 'caixa_da_empresa', 'argumentos' => []]], [['ferramenta' => 'caixa_da_empresa', 'argumentos' => []]]], frases: ['O caixa está bem.'], custo: 0.02);

    lonPedir(1, 7, 'analisa por que as vendas caíram');

    // Planejar coube (0 + 0,02 ≤ 0,03); escrever não coube mais (0,02 + 0,02 > 0,03).
    $t = lonTrabalho(1);
    expect(lonChaves($t))->toBe(['planejar', 'ler:0', 'escrever'])
        ->and($t->estado)->toBe(Trabalho::PARADO)
        ->and($t->motivo)->toStartWith('Bati no teto de gasto com IA desta empresa hoje (US$ 0,03 por dia).')
        ->and($t->dados['relatorio']['parcial'])->toBeTrue()
        ->and($t->dados['relatorio']['frase'])->toBe('O motor ainda não mediu o caixa desta empresa.')
        ->and(app(GastoDeIa::class)->doDia(1, lonAgora()))->toBe(0.02);

    // Teto já gasto: o pedido seguinte para logo no planejar, sem chamar a IA.
    DB::table('forja_motor_gastos_ia')->where('business_id', 1)->update(['custo_usd' => 0.03]);
    lonPedir(1, 7, 'pesquisa o que mais vendeu este mês');
    $segundo = Trabalho::query()->where('business_id', 1)->where('tipo', 'trabalho_longo')->latest('id')->first();
    expect($segundo->estado)->toBe(Trabalho::PARADO)
        ->and($segundo->motivo)->toStartWith('Bati no teto de gasto com IA')
        ->and(app(GastoDeIa::class)->doDia(1, lonAgora()))->toBe(0.03);

    // O teto é por empresa: a empresa 2 ainda planeja.
    lonPedir(2, 8, 'analisa por que as vendas caíram');
    expect(lonChaves(lonTrabalho(2)))->toContain('ler:0')
        ->and(app(GastoDeIa::class)->doDia(2, lonAgora()))->toBe(0.02);
});

it('UC-MOTOR-267 · ação sugerida vira cartão de proposta normal: não roda sozinha e a tarefa espera o dono só quando há o que decidir', function () {
    $c = lonClientes();

    lonPedir(1, 7, 'levanta os clientes que pararam de comprar há 90 dias e prepara a reativação');

    $t = lonTrabalho(1);
    $cartoes = Tarefa::query()->where('business_id', 1)->orderByDesc('rs_em_jogo')->get();
    expect($t->estado)->toBe(Trabalho::PRECISA_DE_VOCE)
        ->and(lonChaves($t))->toBe(['planejar', 'ler:0', 'escrever', 'propor', 'decidir'])
        ->and($t->proxima_acao)->toContain('Aprovar ou recusar os cartões de proposta')
        ->and($cartoes->pluck('chave')->all())->toBe(['cliente:'.$c['bruno'], 'cliente:'.$c['ana']])
        ->and($cartoes->every(fn (Tarefa $x) => $x->acao_tipo === 'reativar_cliente' && $x->status === Tarefa::PROPOSTA && $x->grupo === Tarefa::GRUPO_TRATADO))->toBeTrue()
        // Nada executado: só proposta, esperando o sim do dono, degraus e chave de envio do jeito de sempre.
        ->and($cartoes->every(fn (Tarefa $x) => $x->executada_em === null && $x->execucao === null && $x->decidida_em === null))->toBeTrue()
        ->and($cartoes->every(fn (Tarefa $x) => (int) $x->explicacao['trabalho_id'] === (int) $t->id && $x->explicacao['pedido_do_dono'] === true))->toBeTrue()
        ->and($t->dados['relatorio']['propostas']['cartoes'])->toEqualCanonicalizing($cartoes->pluck('id')->all())
        ->and(Tarefa::query()->where('business_id', 2)->count())->toBe(0);

    // O dono decide nos cartões; a tarefa anda na hora e termina.
    [$um, $dois] = $cartoes->pluck('id')->all();
    Tarefa::query()->whereKey($um)->update(['status' => Tarefa::APROVADA, 'decidida_em' => now(), 'decidida_por' => 7]);
    Tarefa::query()->whereKey($dois)->update(['status' => Tarefa::RECUSADA, 'decidida_em' => now(), 'decidida_por' => 7, 'motivo' => 'já falei']);
    app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(TrabalhosDoGerente::class)->aposDecisao(1, [$um, $dois], lonAgora()));

    $t->refresh();
    expect($t->estado)->toBe(Trabalho::FEITO)
        ->and($t->resultado)->toEndWith('Cartões: 1 aprovado, 1 recusado, 0 deixados para depois.');

    // Sem pedir a ação, nada de cartão: vai direto para feito.
    lonPedir(2, 8, 'levanta os clientes que pararam de comprar há 90 dias');
    expect(lonTrabalho(2)->estado)->toBe(Trabalho::FEITO)
        ->and(lonChaves(lonTrabalho(2)))->toBe(['planejar', 'ler:0', 'escrever'])
        ->and(Tarefa::query()->where('business_id', 2)->count())->toBe(0);
});

it('UC-MOTOR-268 · só o dono cria trabalho longo: quem não é dono e o MCP de leitura são recusados, a Jana cria', function () {
    lonCompras();
    $frase = 'compara o que paguei de lona nos últimos 6 meses por fornecedor';

    expect(lonPedir(1, 99, $frase)['resposta'])->toStartWith('Só o dono da empresa')
        ->and(lonPedir(1, 8, $frase)['resposta'])->toStartWith('Só o dono da empresa')
        ->and(lonPedir(1, 7, $frase, false)['resposta'])->toStartWith('Por aqui eu só leio o motor')
        ->and(app(TrabalhosLongos::class)->criar(1, 99, $frase, InterpretadorDePedidos::ler($frase, lonAgora()), lonAgora())['status'])->toBe('nao_dono')
        ->and(Trabalho::query()->count())->toBe(0);

    // Pela Jana (contrato do núcleo): o dono cria.
    $jana = app(ConversaDoMotorParaJana::class);
    expect($jana)->toBeInstanceOf(ConversaDoMotor::class)
        ->and(ConversaDoMotor::INTENCOES_DE_TRABALHO_LONGO)->toBe(['trabalho_longo']);
    $r = $jana->perguntar(1, 7, $frase);
    expect($r['atendida'])->toBeTrue()
        ->and($r['resposta'])->toStartWith('Combinado: primeiro vou somar as compras de lona')
        ->and(lonTrabalho(1)->estado)->toBe(Trabalho::FEITO)
        ->and($jana->perguntar(1, 99, $frase)['atendida'])->toBeFalse();

    // Pedido livre sem IA: não cria, diz o que sabe fazer.
    expect(lonPedir(1, 7, 'analisa por que as vendas caíram')['resposta'])->toStartWith('Esse levantamento eu só faria com a IA')
        ->and(Trabalho::query()->where('business_id', 1)->count())->toBe(1);
});

it('UC-MOTOR-269 · o dono para, retoma ou cancela um trabalho em andamento; quem não é dono não cancela', function () {
    lonClientes();
    Queue::fake();
    lonPedir(1, 7, 'levanta os clientes que pararam de comprar há 90 dias e prepara a reativação');
    $t = lonTrabalho(1);
    $servico = app(TrabalhosDoGerente::class);

    // Parar: o job que estava na fila roda, vê que o dono parou e não mexe.
    expect($servico->parar(1, (int) $t->id, 7, lonAgora())['ok'])->toBeTrue();
    app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(TrabalhadorLongo::class)->executar(1, (int) $t->id));
    expect(lonChaves($t))->toBe(['planejar'])
        ->and($t->fresh()->estado)->toBe(Trabalho::PARADO)
        ->and($t->fresh()->dados)->not->toHaveKey('na_fila_em');

    // Retomar: volta para a fila (segundo job).
    expect($servico->retomar(1, (int) $t->id, lonAgora())['ok'])->toBeTrue();
    Queue::assertPushed(TrabalhoLongoJob::class, 2);

    // Quem não é dono não cancela (403 na tela; recusa no serviço).
    $controller = app(TrabalhoLongoController::class);
    expect(fn () => $controller->cancelar(gerenteRequest(1, gerenteUsuario(99, false)), (int) $t->id, app(TrabalhosLongos::class)))->toThrow(HttpException::class)
        ->and(app(TrabalhosLongos::class)->cancelar(1, (int) $t->id, 99, lonAgora())['ok'])->toBeFalse();

    // O dono cancela pela tela: o passo fica parado com o motivo e o worker não continua.
    $controller->cancelar(gerenteRequest(1, gerenteUsuario(7, true)), (int) $t->id, app(TrabalhosLongos::class));
    app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(TrabalhadorLongo::class)->executar(1, (int) $t->id));
    $t->refresh();
    $tela = $servico->paraTela($t);
    expect($t->estado)->toBe(Trabalho::PARADO)
        ->and($t->motivo)->toBe('Você cancelou este trabalho.')
        ->and(lonChaves($t))->toBe(['planejar'])
        ->and(Tarefa::query()->where('business_id', 1)->count())->toBe(0)
        ->and($tela['pode_parar'])->toBeFalse()
        ->and($tela['pode_retomar'])->toBeFalse()
        ->and($tela['trabalho_longo']['cancelado'])->toBeTrue()
        ->and($tela['trabalho_longo']['pode_cancelar'])->toBeFalse()
        ->and(app(TrabalhosLongos::class)->cancelar(1, (int) $t->id, 7, lonAgora())['ok'])->toBeFalse();

    // A rodada do gerente não repõe na fila um trabalho cancelado.
    app(ContextoEmpresa::class)->comEmpresa(1, fn () => app(RodadaDoGerente::class)->rodar(1, lonAgora()->addMinutes(15)));
    expect(lonChaves($t))->toBe(['planejar'])
        ->and($t->fresh()->estado)->toBe(Trabalho::PARADO);
    Queue::assertPushed(TrabalhoLongoJob::class, 2);
});

it('UC-JUNICA-72 · [T0] a Jana só sugere o que tem dado, da própria empresa, e cada sugestão é um pedido que a conversa vira tarefa', function () {
    $sug = app(\Modules\Forja\Services\Motor\Gerente\SugestoesDoGerente::class);

    // Sem cliente parado, sem essa sugestão.
    expect(array_column($sug->paraODono(1, 7, lonAgora()), 'chave'))->not->toContain('clientes_parados');

    lonClientes();
    $daUm = collect($sug->paraODono(1, 7, lonAgora()))->keyBy('chave');
    $doDois = collect($sug->paraODono(2, 8, lonAgora()))->keyBy('chave');

    expect($daUm['clientes_parados']['titulo'])->toBe('Ver os clientes que pararam de comprar')
        ->and($daUm['clientes_parados']['pedido'])->toBe('Levante os clientes que pararam de comprar há 90 dias')
        ->and(array_keys($daUm['clientes_parados']))->toBe(['chave', 'titulo', 'porque', 'pedido'])
        ->and($daUm['clientes_parados']['porque'])->toStartWith('2 clientes sem comprar há mais de 90 dias')
        ->and($daUm['clientes_parados']['porque'])->toContain('Bruno Lima')->not->toContain('Cliente da Outra')
        ->and($doDois['clientes_parados']['porque'])->toContain('Cliente da Outra')->not->toContain('Bruno Lima')
        ->and($sug->paraODono(0, 7, lonAgora()))->toBe([])
        ->and($sug->paraODono(1, 0, lonAgora()))->toBe([]);

    // Todo pedido do catálogo cai no trabalho longo do mesmo assunto, sem ação nenhuma pedida.
    foreach (\Modules\Forja\Services\Motor\Gerente\SugestoesDoGerente::CATALOGO as $chave => $s) {
        $lido = InterpretadorDePedidos::ler($s['pedido'], lonAgora());
        expect(app(ConversaComDono::class)->intencao($s['pedido']))->toBe('trabalho_longo')
            ->and($lido['assunto'] ?? null)->toBe($chave)
            ->and($lido['acoes_pedidas'] ?? null)->toBe([]);
    }
});

it('UC-JUNICA-72 · a sugestão some quando a tarefa já está aberta, e "Agora não" tira só para quem disse', function () {
    Queue::fake();
    lonClientes();
    $sug = app(\Modules\Forja\Services\Motor\Gerente\SugestoesDoGerente::class);
    $chaves = fn (int $biz, int $user): array => array_column($sug->paraODono($biz, $user, lonAgora()), 'chave');

    // "Pode fazer" manda o pedido para a conversa: a tarefa nasce e a sugestão sai, só na empresa 1.
    lonPedir(1, 7, \Modules\Forja\Services\Motor\Gerente\SugestoesDoGerente::CATALOGO['clientes_parados']['pedido']);
    expect(lonTrabalho(1)->dados['leitura']['assunto'])->toBe('clientes_parados')
        ->and($chaves(1, 7))->not->toContain('clientes_parados')
        ->and($chaves(2, 8))->toContain('clientes_parados');

    // "Agora não" vale para a pessoa, por uma semana.
    $sug->agoraNao(2, 8, 'clientes_parados');
    expect($chaves(2, 8))->not->toContain('clientes_parados')
        ->and($chaves(2, 99))->toContain('clientes_parados');
    Carbon::setTestNow(lonAgora()->addDays(8));
    expect($chaves(2, 8))->toContain('clientes_parados');

    expect(fn () => $sug->agoraNao(2, 8, 'inventada'))->toThrow(\InvalidArgumentException::class)
        ->and(app('router')->getRoutes()->getByName('forja.motor.sugestao.agora-nao')?->uri())->toBe('forja/motor/sugestoes/{chave}/agora-nao');
});
