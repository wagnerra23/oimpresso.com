<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Http\Controllers\Motor\ConferenciaController;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\AtrasoPrevistoFonte;
use Modules\Forja\Services\Motor\Fontes\CobrancaVencidosFonte;

uses(Tests\TestCase::class);

/**
 * Conferência das cobranças antes de cobrar (motor fase 4; ADR 0496 item 2, ADR 0497 item 2).
 *
 * Títulos a receber em aberto que parecem errados viram lista para o financeiro arrumar, e o
 * motor não cobra nenhum deles até o dono conferir. Empresas 1 e 2 apenas (nunca a 4, que é
 * produção), com o mesmo id de cliente nas duas de propósito (ADR 0093 Tier 0).
 * Tabelas de origem sintéticas com as colunas lidas; a do motor pela própria migration.
 * Só roda no sqlite :memory:. Hoje fixo: 2026-12-12.
 */
function cnfHoje(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-12');
}

function cnfMigration(): object
{
    return require base_path('Modules/Forja/Database/Migrations/2026_12_12_400000_motor_fase4_conferencia.php');
}

function cnfDerrubar(): void
{
    cnfMigration()->down();
    foreach (['fin_titulo_baixas', 'fin_titulos', 'contacts', 'transactions'] as $t) {
        Schema::dropIfExists($t);
    }
}

function cnfMontar(): void
{
    cnfDerrubar();
    Schema::create('fin_titulos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('numero', 20)->nullable();
        $t->string('tipo');
        $t->string('status');
        $t->unsignedInteger('cliente_id')->nullable();
        $t->string('cliente_descricao')->nullable();
        $t->decimal('valor_total', 14, 2)->default(0);
        $t->decimal('valor_aberto', 14, 2)->default(0);
        $t->date('emissao')->nullable();
        $t->date('vencimento');
        $t->string('origem')->default('manual');
        $t->unsignedInteger('origem_id')->nullable();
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
    Schema::create('contacts', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->string('mobile')->nullable();
    });
    Schema::create('transactions', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->dateTime('transaction_date');
    });
    cnfMigration()->up();

    // Clientes 10 e 11 com celular; 12 sem. Na empresa 2, o cliente 20 tem celular e o id 10 NÃO
    // existe lá (é da empresa 1): um título da 2 com cliente 10 não pode herdar o celular da 1.
    DB::table('contacts')->insert([
        ['id' => 10, 'business_id' => 1, 'name' => 'Gráfica Alfa', 'mobile' => '(48) 99999-1234'],
        ['id' => 11, 'business_id' => 1, 'name' => 'Loja Beta', 'mobile' => '48988887777'],
        ['id' => 12, 'business_id' => 1, 'name' => 'Papelaria Gama', 'mobile' => ''],
        ['id' => 20, 'business_id' => 2, 'name' => 'Cliente da Outra', 'mobile' => '48977776666'],
    ]);
}

/**
 * Título a receber aberto. Emissão padrão: 30 dias antes do vencimento. Número R-<id>.
 *
 * @param  array<string, mixed>  $extra
 */
function cnfTitulo(int $biz, ?int $cliente, float $valor, string $venc, array $extra = []): int
{
    $id = (int) DB::table('fin_titulos')->insertGetId(array_merge([
        'business_id' => $biz, 'tipo' => 'receber', 'status' => 'aberto', 'cliente_id' => $cliente,
        'valor_total' => $valor, 'valor_aberto' => $valor,
        'emissao' => CarbonImmutable::parse($venc)->subDays(30)->toDateString(), 'vencimento' => $venc,
    ], $extra));
    if (! array_key_exists('numero', $extra)) {
        DB::table('fin_titulos')->where('id', $id)->update(['numero' => 'R-'.$id]);
    }

    return $id;
}

function cnfBaixa(int $biz, int $titulo, float $valor, ?int $estornoDe = null): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId([
        'business_id' => $biz, 'titulo_id' => $titulo, 'valor_baixa' => $valor, 'data_baixa' => '2026-12-01', 'estorno_de_id' => $estornoDe,
    ]);
}

/** @return array<int, list<string>> id do título => códigos dos motivos ainda abertos */
function cnfMotivos(int $biz): array
{
    $saida = [];
    foreach ((new ConferenciaDeCobrancas)->conferir($biz, cnfHoje())['titulos'] as $t) {
        $saida[$t['id']] = array_column($t['motivos'], 'motivo');
    }

    return $saida;
}

function cnfExplicacao(int $biz, int $titulo, string $motivo): ?string
{
    foreach ((new ConferenciaDeCobrancas)->conferir($biz, cnfHoje())['titulos'] as $t) {
        foreach ($t['id'] === $titulo ? $t['motivos'] : [] as $m) {
            if ($m['motivo'] === $motivo) {
                return $m['explicacao'];
            }
        }
    }

    return null;
}

/** @param  array<string, mixed>  $cfg */
function cnfCtx(int $biz, array $cfg = []): ContextoDoCiclo
{
    return new ContextoDoCiclo($biz, cnfHoje(), array_merge((array) config('projectmgmt.motor', []), $cfg), null, 50000.0);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-12 05:30:00'));
    cnfMontar();
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        cnfDerrubar();
    }
});

it('UC-MOTOR-100 · título vencido há mais de um ano e ainda aberto entra na conferência', function () {
    $velho = cnfTitulo(1, 10, 100.0, cnfHoje()->subDays(400)->toDateString());
    $recente = cnfTitulo(1, 10, 120.0, cnfHoje()->subDays(30)->toDateString());
    cnfTitulo(1, 10, 130.0, cnfHoje()->subDays(500)->toDateString(), ['status' => 'quitado']);
    cnfTitulo(1, 10, 140.0, cnfHoje()->subDays(500)->toDateString(), ['tipo' => 'pagar']);
    cnfTitulo(1, 10, 150.0, cnfHoje()->subDays(500)->toDateString(), ['deleted_at' => '2026-12-01 10:00:00']);

    $motivos = cnfMotivos(1);
    expect($motivos)->toBe([$velho => ['vencido_ha_mais_de_um_ano']])
        ->and($motivos)->not->toHaveKey($recente)
        ->and(cnfExplicacao(1, $velho, 'vencido_ha_mais_de_um_ano'))->toContain('Venceu há 400 dias');
});

it('UC-MOTOR-101 · mesmo cliente, mesmo valor e vencimento a até 3 dias: os dois aparecem como repetidos', function () {
    $a = cnfTitulo(1, 11, 250.0, '2026-12-01');
    $b = cnfTitulo(1, 11, 250.0, '2026-12-03');
    $longe = cnfTitulo(1, 11, 250.0, '2026-12-20');   // 17 dias depois: não
    $outroValor = cnfTitulo(1, 11, 251.0, '2026-12-02');
    $outroCliente = cnfTitulo(1, 10, 250.0, '2026-12-02');
    // avulso: mesmo nome digitado conta como o mesmo cliente
    $av1 = cnfTitulo(1, null, 80.0, '2026-12-05', ['cliente_descricao' => 'João da Banca']);
    $av2 = cnfTitulo(1, null, 80.0, '2026-12-05', ['cliente_descricao' => 'joão da banca']);

    $motivos = cnfMotivos(1);
    expect($motivos[$a])->toBe(['possivel_duplicado'])
        ->and($motivos[$b])->toBe(['possivel_duplicado'])
        ->and($motivos)->not->toHaveKey($longe)
        ->and($motivos)->not->toHaveKey($outroValor)
        ->and($motivos)->not->toHaveKey($outroCliente)
        ->and($motivos[$av1])->toContain('possivel_duplicado')
        ->and($motivos[$av2])->toContain('possivel_duplicado')
        ->and(cnfExplicacao(1, $a, 'possivel_duplicado'))->toContain('nº R-'.$b)->toContain('R$ 250,00')
        ->and(cnfExplicacao(1, $b, 'possivel_duplicado'))->toContain('nº R-'.$a);
});

it('UC-MOTOR-102 · pagamentos que já cobrem o valor e pagamento maior que o título, sem contar estorno', function () {
    $coberto = cnfTitulo(1, 10, 300.0, '2026-11-20');
    cnfBaixa(1, $coberto, 200.0);
    cnfBaixa(1, $coberto, 100.0);

    $maior = cnfTitulo(1, 10, 100.0, '2026-11-21');
    cnfBaixa(1, $maior, 150.0);

    $estornado = cnfTitulo(1, 10, 500.0, '2026-11-22', ['status' => 'parcial', 'valor_aberto' => 400.0]);
    $original = cnfBaixa(1, $estornado, 600.0);
    cnfBaixa(1, $estornado, -600.0, $original);   // estorno: some da soma e da maior
    cnfBaixa(1, $estornado, 100.0);

    $parcial = cnfTitulo(1, 10, 1000.0, '2026-11-23', ['status' => 'parcial', 'valor_aberto' => 400.0]);
    cnfBaixa(1, $parcial, 600.0);

    $motivos = cnfMotivos(1);
    expect($motivos[$coberto])->toBe(['baixas_cobrem_valor'])
        ->and($motivos[$maior])->toBe(['baixas_cobrem_valor', 'baixa_maior_que_valor'])
        ->and($motivos)->not->toHaveKey($estornado)
        ->and($motivos)->not->toHaveKey($parcial)
        ->and(cnfExplicacao(1, $coberto, 'baixas_cobrem_valor'))->toContain('R$ 300,00')
        ->and(cnfExplicacao(1, $maior, 'baixa_maior_que_valor'))->toContain('R$ 150,00')->toContain('R$ 100,00');
});

it('UC-MOTOR-103 · cliente sem celular, ou título sem cliente cadastrado, não pode ser cobrado por mensagem', function () {
    $semCelular = cnfTitulo(1, 12, 90.0, '2026-12-01');
    $avulso = cnfTitulo(1, null, 95.0, '2026-12-01', ['cliente_descricao' => 'Balcão']);
    $sumido = cnfTitulo(1, 999, 97.0, '2026-12-01');
    $ok = cnfTitulo(1, 10, 99.0, '2026-12-01');

    $motivos = cnfMotivos(1);
    expect($motivos[$semCelular])->toBe(['sem_celular'])
        ->and($motivos[$avulso])->toBe(['sem_celular'])
        ->and($motivos[$sumido])->toBe(['sem_celular'])
        ->and($motivos)->not->toHaveKey($ok)
        ->and(cnfExplicacao(1, $semCelular, 'sem_celular'))->toContain('não tem celular')
        ->and(cnfExplicacao(1, $avulso, 'sem_celular'))->toContain('não está ligado a um cliente')
        ->and(ConferenciaDeCobrancas::celularValido('(48) 9999-1234'))->toBeTrue()
        ->and(ConferenciaDeCobrancas::celularValido('99991234'))->toBeFalse();
});

it('UC-MOTOR-104 · valor zero e vencimento fora do normal (longe demais, antes da emissão, antes da venda)', function () {
    $zero = cnfTitulo(1, 10, 0.0, '2026-12-05');
    $longe = cnfTitulo(1, 10, 110.0, '2029-12-20');
    $antesEmissao = cnfTitulo(1, 10, 120.0, '2026-11-10', ['emissao' => '2026-11-20']);
    $venda = (int) DB::table('transactions')->insertGetId(['business_id' => 1, 'transaction_date' => '2026-11-25 10:00:00']);
    $antesVenda = cnfTitulo(1, 10, 130.0, '2026-11-20', ['emissao' => '2026-11-01', 'origem' => 'venda', 'origem_id' => $venda]);
    // venda de outra empresa com o mesmo id não conta
    $vendaOutra = (int) DB::table('transactions')->insertGetId(['business_id' => 2, 'transaction_date' => '2026-12-30 10:00:00']);
    $vendaAlheia = cnfTitulo(1, 10, 140.0, '2026-12-10', ['emissao' => '2026-12-01', 'origem' => 'venda', 'origem_id' => $vendaOutra]);
    $normal = cnfTitulo(1, 10, 150.0, '2027-06-01');

    $motivos = cnfMotivos(1);
    expect($motivos[$zero])->toBe(['valor_zero_ou_negativo'])
        ->and($motivos[$longe])->toBe(['vencimento_fora_do_normal'])
        ->and($motivos[$antesEmissao])->toBe(['vencimento_fora_do_normal'])
        ->and($motivos[$antesVenda])->toBe(['vencimento_fora_do_normal'])
        ->and($motivos)->not->toHaveKey($vendaAlheia)
        ->and($motivos)->not->toHaveKey($normal)
        ->and(cnfExplicacao(1, $longe, 'vencimento_fora_do_normal'))->toContain('20/12/2029')
        ->and(cnfExplicacao(1, $antesEmissao, 'vencimento_fora_do_normal'))->toContain('emissão (20/11/2026)')
        ->and(cnfExplicacao(1, $antesVenda, 'vencimento_fora_do_normal'))->toContain('venda (25/11/2026)');
});

it('UC-MOTOR-105 · totais por motivo em quantidade e R$, e o total geral conta cada título uma vez', function () {
    $doisMotivos = cnfTitulo(1, 12, 300.0, cnfHoje()->subDays(400)->toDateString());
    $umMotivo = cnfTitulo(1, 10, 200.0, cnfHoje()->subDays(380)->toDateString());
    cnfTitulo(1, 10, 999.0, '2026-12-20'); // normal: fora

    $r = (new ConferenciaDeCobrancas)->conferir(1, cnfHoje());
    $totais = array_column($r['totais'], null, 'motivo');

    expect($r['totais'])->toHaveCount(count(ConferenciaDeCobrancas::MOTIVOS))
        ->and(array_column($r['totais'], 'motivo'))->toBe(array_keys(ConferenciaDeCobrancas::MOTIVOS))
        ->and($totais['vencido_ha_mais_de_um_ano'])->toMatchArray(['quantidade' => 2, 'valor' => 500.0])
        ->and($totais['sem_celular'])->toMatchArray(['quantidade' => 1, 'valor' => 300.0])
        ->and($totais['possivel_duplicado'])->toMatchArray(['quantidade' => 0, 'valor' => 0.0])
        ->and($r['geral'])->toBe(['quantidade' => 2, 'valor' => 500.0])
        ->and(array_column($r['titulos'], 'id'))->toBe([$doisMotivos, $umMotivo])
        // `lente=receber` (UC-MOTOR-392): o link cai na aba A receber da Visão Unificada.
        ->and($r['titulos'][0]['href'])->toBe('/financeiro/unificado?'.http_build_query([
            'lente' => 'receber', 'busca' => 'R-'.$doisMotivos, 'data_campo' => 'vencimento',
            'data_inicio' => cnfHoje()->subDays(400)->toDateString(), 'data_fim' => cnfHoje()->subDays(400)->toDateString(),
        ]));
});

it('UC-MOTOR-106 · "está certo" tira só aquele motivo daquele título e guarda quem conferiu e a nota', function () {
    $t = cnfTitulo(1, 12, 300.0, cnfHoje()->subDays(400)->toDateString());
    $servico = new ConferenciaDeCobrancas;
    expect(cnfMotivos(1)[$t])->toBe(['vencido_ha_mais_de_um_ano', 'sem_celular']);

    $servico->marcar(1, $t, 'vencido_ha_mais_de_um_ano', 7, '  Acordo de parcelamento com o cliente  ', cnfHoje());

    $r = $servico->conferir(1, cnfHoje());
    expect(cnfMotivos(1)[$t])->toBe(['sem_celular'])
        ->and($r['conferidos'])->toBe(1)
        ->and(DB::table('forja_motor_conferencias')->get()->map(fn ($l) => [
            'business_id' => (int) $l->business_id, 'titulo_id' => (int) $l->titulo_id, 'motivo' => $l->motivo,
            'conferido_por' => (int) $l->conferido_por, 'nota' => $l->nota,
        ])->all())
        ->toBe([['business_id' => 1, 'titulo_id' => $t, 'motivo' => 'vencido_ha_mais_de_um_ano', 'conferido_por' => 7, 'nota' => 'Acordo de parcelamento com o cliente']]);

    // motivo que não acende no título, motivo já conferido e motivo desconhecido são recusados
    expect(fn () => $servico->marcar(1, $t, 'possivel_duplicado', 7, null, cnfHoje()))->toThrow(DomainException::class)
        ->and(fn () => $servico->marcar(1, $t, 'vencido_ha_mais_de_um_ano', 7, null, cnfHoje()))->toThrow(DomainException::class)
        ->and(fn () => $servico->marcar(1, $t, 'inventado', 7, null, cnfHoje()))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $servico->marcar(1, $t, 'sem_celular', 7, str_repeat('a', 501), cnfHoje()))->toThrow(InvalidArgumentException::class)
        ->and(DB::table('forja_motor_conferencias')->count())->toBe(1);

    // o segundo motivo conferido: o título sai da lista
    $servico->marcar(1, $t, 'sem_celular', 7, null, cnfHoje());
    expect(cnfMotivos(1))->toBe([])
        ->and($servico->conferir(1, cnfHoje())['conferidos'])->toBe(2);
});

it('UC-MOTOR-107 · outra empresa nunca vê nem mexe na conferência', function () {
    $meu = cnfTitulo(1, 10, 250.0, cnfHoje()->subDays(400)->toDateString());
    // empresa 2: mesmo cliente id 10, mesmo valor e mesmo vencimento (não é duplicado do meu)
    $alheio = cnfTitulo(2, 10, 250.0, cnfHoje()->subDays(400)->toDateString());
    $alheioOk = cnfTitulo(2, 20, 70.0, '2026-12-01');
    // baixa da empresa 2 apontando para o meu título não cobre nada aqui
    cnfBaixa(2, $meu, 250.0);

    expect(cnfMotivos(1))->toBe([$meu => ['vencido_ha_mais_de_um_ano']])
        // na 2, o cliente 10 não existe: não herda o celular do cadastro da empresa 1
        ->and(cnfMotivos(2))->toBe([$alheio => ['vencido_ha_mais_de_um_ano', 'sem_celular']])
        ->and(cnfMotivos(2))->not->toHaveKey($alheioOk);

    $servico = new ConferenciaDeCobrancas;
    expect(fn () => $servico->marcar(1, $alheio, 'vencido_ha_mais_de_um_ano', 7, null, cnfHoje()))->toThrow(DomainException::class);

    // marcação da empresa 2 (mesmo para um id da 1) não esconde nada na empresa 1
    $servico->marcar(2, $alheio, 'vencido_ha_mais_de_um_ano', 8, null, cnfHoje());
    DB::table('forja_motor_conferencias')->insert([
        'business_id' => 2, 'titulo_id' => $meu, 'motivo' => 'vencido_ha_mais_de_um_ano', 'conferido_por' => 8,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(cnfMotivos(1))->toBe([$meu => ['vencido_ha_mais_de_um_ano']])
        ->and($servico->idsBloqueados(1, cnfHoje()))->toBe([$meu => true])
        ->and(cnfMotivos(2))->toBe([$alheio => ['sem_celular']]);
});

it('UC-MOTOR-108 · o motor não cobra título suspeito até o dono conferir', function () {
    $normal = cnfTitulo(1, 10, 400.0, '2026-12-01');
    $dupA = cnfTitulo(1, 10, 250.0, '2026-11-20');
    $dupB = cnfTitulo(1, 10, 250.0, '2026-11-21');
    $velho = cnfTitulo(1, 11, 900.0, cnfHoje()->subDays(400)->toDateString()); // único título do cliente 11

    $ctx = cnfCtx(1);
    $cobranca = app(CobrancaVencidosFonte::class)->candidatas($ctx);
    expect($cobranca)->toHaveCount(1)
        ->and($cobranca[0]->explicacao['cliente_id'])->toBe(10)
        ->and($cobranca[0]->explicacao['titulos'])->toBe([$normal => 400.0])
        ->and($cobranca[0]->explicacao['quantidade'])->toBe(1)
        ->and($cobranca[0]->explicacao['maior_atraso_dias'])->toBe(11)
        ->and($cobranca[0]->rsEmJogo)->toBe(400.0)
        ->and($ctx->contador('conferencia_suspeitos'))->toBe(3)
        // o sinal da empresa segue com o vencido bruto (comparação com as semanas anteriores)
        ->and($ctx->sinal('inadimplencia_total')['valor'])->toBe(1800.0);

    // o dono confere os dois repetidos: voltam para a cobrança, com a conta refeita
    $servico = new ConferenciaDeCobrancas;
    $servico->marcar(1, $dupA, 'possivel_duplicado', 7, 'São duas faixas diferentes', cnfHoje());
    $servico->marcar(1, $dupB, 'possivel_duplicado', 7, null, cnfHoje());
    $depois = app(CobrancaVencidosFonte::class)->candidatas(cnfCtx(1));
    expect($depois)->toHaveCount(1)
        ->and($depois[0]->explicacao['titulos'])->toBe([$normal => 400.0, $dupA => 250.0, $dupB => 250.0])
        ->and($depois[0]->explicacao['maior_atraso_dias'])->toBe(22)
        ->and($depois[0]->rsEmJogo)->toBe(900.0)
        ->and(array_keys($servico->idsBloqueados(1, cnfHoje())))->toBe([$velho]);
});

it('UC-MOTOR-108 · o lembrete antes do vencimento também pula o título suspeito', function () {
    // histórico: o cliente 10 pagou 4 títulos com 10 dias de atraso (chance alta de atrasar)
    for ($i = 1; $i <= 4; $i++) {
        $venc = cnfHoje()->subMonths($i)->startOfMonth()->addDays(9);
        $pago = cnfTitulo(1, 10, 100.0, $venc->toDateString(), ['status' => 'quitado', 'valor_aberto' => 0]);
        DB::table('fin_titulo_baixas')->insert([
            'business_id' => 1, 'titulo_id' => $pago, 'valor_baixa' => 100.0, 'data_baixa' => $venc->addDays(10)->toDateString(),
        ]);
    }
    $normal = cnfTitulo(1, 10, 1000.0, '2026-12-15');
    $dupA = cnfTitulo(1, 10, 300.0, '2026-12-13');
    cnfTitulo(1, 10, 300.0, '2026-12-14');

    $ctx = cnfCtx(1);
    $lembrete = app(AtrasoPrevistoFonte::class)->candidatas($ctx);
    expect($lembrete)->toHaveCount(1)
        ->and($lembrete[0]->explicacao['titulos'])->toBe([$normal => 1000.0])
        ->and($lembrete[0]->explicacao['valor_aberto'])->toBe(1000.0)
        ->and($lembrete[0]->explicacao['vence_em_dias'])->toBe(3)
        ->and($ctx->contador('conferencia_suspeitos'))->toBe(2);

    // só um dos repetidos conferido: o outro continua fora
    (new ConferenciaDeCobrancas)->marcar(1, $dupA, 'possivel_duplicado', 7, null, cnfHoje());
    $depois = app(AtrasoPrevistoFonte::class)->candidatas(cnfCtx(1));
    expect(array_keys($depois[0]->explicacao['titulos']))->toBe([$normal, $dupA])
        ->and($depois[0]->explicacao['vence_em_dias'])->toBe(1);
});

it('UC-MOTOR-109 · rotas da conferência no grupo do motor, com a empresa e o dono da sessão, e lista vazia sem suspeitos', function () {
    $tela = Route::getRoutes()->getByName('forja.motor.conferencia');
    $marcar = Route::getRoutes()->getByName('forja.motor.conferencia.marcar');

    expect($tela)->not->toBeNull()
        ->and($tela->uri())->toBe('forja/motor/conferencia')
        ->and($tela->methods())->toContain('GET')
        ->and($tela->getActionName())->toBe(ConferenciaController::class.'@index')
        ->and($tela->gatherMiddleware())->toContain('auth')->toContain('SetSessionData')
        ->and($marcar)->not->toBeNull()
        ->and($marcar->uri())->toBe('forja/motor/conferencia/{titulo}')
        ->and($marcar->methods())->toContain('POST')
        ->and($marcar->getActionName())->toBe(ConferenciaController::class.'@marcar');

    $src = (string) file_get_contents(base_path('Modules/Forja/Http/Controllers/Motor/ConferenciaController.php'));
    expect($src)->toContain("session()->get('user.business_id')")
        ->and($src)->toContain("hasRole('Admin#'.\$businessId)");

    // sem nada suspeito: estado vazio
    cnfTitulo(1, 10, 500.0, '2026-12-20');
    $r = (new ConferenciaDeCobrancas)->conferir(1, cnfHoje());
    expect($r['titulos'])->toBe([])
        ->and($r['geral'])->toBe(['quantidade' => 0, 'valor' => 0.0])
        ->and(array_sum(array_column($r['totais'], 'quantidade')))->toBe(0)
        ->and((new ConferenciaDeCobrancas)->idsBloqueados(1, cnfHoje()))->toBe([]);
});

it('UC-MOTOR-130 · recusa "valor errado" do dono põe o título na conferência, só na empresa dele', function () {
    Schema::dropIfExists('forja_motor_tarefas');
    Schema::create('forja_motor_tarefas', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('status', 12);
        $t->dateTime('decidida_em')->nullable();
        $t->text('explicacao')->nullable();
    });
    $errado = cnfTitulo(1, 10, 100.0, cnfHoje()->subDays(10)->toDateString());
    $outro = cnfTitulo(1, 11, 120.0, cnfHoje()->subDays(10)->toDateString());
    $daOutra = cnfTitulo(2, 20, 90.0, cnfHoje()->subDays(10)->toDateString());
    $recusa = static fn (int $biz, int $titulo, string $tipo, string $quando): array => [
        'business_id' => $biz, 'status' => 'recusada', 'decidida_em' => $quando,
        'explicacao' => json_encode(['recusa' => ['tipo' => $tipo, 'conferencia' => [
            ['business_id' => $biz, 'titulo_id' => $titulo, 'motivo' => 'valor_errado', 'nota' => null, 'pedido_por' => 7],
        ]]]),
    ];
    DB::table('forja_motor_tarefas')->insert([
        $recusa(1, $errado, 'valor_errado', '2026-12-11 10:00:00'),
        $recusa(1, $outro, 'ja_falei', '2026-12-11 10:00:00'),       // outro motivo: não marca
        $recusa(1, $daOutra, 'valor_errado', '2026-12-11 10:00:00'), // id da empresa 2 gravado na 1: ignora
        $recusa(1, $outro, 'valor_errado', '2026-01-01 10:00:00'),   // há mais de 180 dias: não marca
    ]);

    try {
        expect(cnfMotivos(1))->toBe([$errado => ['valor_errado_pelo_dono']])
            ->and(cnfMotivos(2))->toBe([])
            ->and(cnfExplicacao(1, $errado, 'valor_errado_pelo_dono'))->toContain('11/12/2026');

        (new ConferenciaDeCobrancas)->marcar(1, $errado, 'valor_errado_pelo_dono', 7, 'conferi, está certo', cnfHoje());
        expect(cnfMotivos(1))->toBe([]);
    } finally {
        Schema::dropIfExists('forja_motor_tarefas');
    }
});
