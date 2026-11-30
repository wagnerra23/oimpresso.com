<?php

declare(strict_types=1);

// @covers-us US-FIN-085

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\Financeiro\Events\TituloCriado;
use Modules\Financeiro\Models\Titulo;

uses(Tests\TestCase::class);

/**
 * US-FIN-085 — porta pública para outro módulo lançar conta a receber.
 *
 * Contrato: o módulo pede pelo CriaTituloAReceber e recebe o título; a mesma origem nunca vira
 * dois títulos; nada atravessa empresa (98 é o tenant, 99 o vizinho, ADR 0358); o TituloCriado
 * sai uma vez, depois do commit. Transação desfeita no fim (`fin_titulos` não aceita delete).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Usa o schema MySQL do Financeiro.');
    }
    if (! Schema::hasColumn('fin_titulos', 'origem_chave')) {
        $this->markTestSkipped('fin_titulos.origem_chave ausente — rode migrate.');
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinho = (int) $this->seededSupportClientTenant()->id;
    $this->porta = app(CriaTituloAReceber::class);
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function ctrContato(int $biz): int
{
    $autor = (int) DB::table('users')->where('business_id', $biz)->orderBy('id')->value('id');

    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Paciente '.uniqid(), 'mobile' => '',
        'contact_id' => 'CTR-'.uniqid(), 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function ctrPedido(int $biz, ?int $contato, array $sobre = []): NovoTituloAReceber
{
    $a = $sobre + [
        'businessId' => $biz, 'contatoId' => $contato, 'valor' => '480.00', 'vencimento' => '2031-05-10',
        'descricao' => 'Pacote 10 sessões', 'origemTipo' => 'fisio_pacote', 'origemId' => 9001,
    ];

    return new NovoTituloAReceber(...$a);
}

it('cria o título a receber aberto com contato, valor, vencimento, descrição e origem', function () {
    $contato = ctrContato($this->biz);

    $t = $this->porta->criarAReceber(ctrPedido($this->biz, $contato, ['metadata' => ['pacote' => 'P10']]));

    expect($t->wasRecentlyCreated)->toBeTrue()
        ->and((int) $t->business_id)->toBe($this->biz)
        ->and($t->tipo)->toBe('receber')
        ->and($t->status)->toBe('aberto')
        ->and(str_starts_with((string) $t->numero, 'R-'))->toBeTrue()
        ->and((int) $t->cliente_id)->toBe($contato)
        ->and($t->cliente_descricao)->toBe('Pacote 10 sessões')
        ->and((float) $t->valor_total)->toBe(480.0)
        ->and((float) $t->valor_aberto)->toBe(480.0)
        ->and($t->vencimento->toDateString())->toBe('2031-05-10')
        ->and($t->origem)->toBe('manual')
        ->and($t->origem_id)->toBeNull()
        ->and($t->origem_chave)->toBe('fisio_pacote:9001')
        ->and($t->metadata['origem_tipo'] ?? null)->toBe('fisio_pacote')
        ->and($t->metadata['pacote'] ?? null)->toBe('P10')
        ->and((int) $t->created_by)->toBeGreaterThan(0);
});

it('a mesma origem pedida duas vezes devolve o mesmo título, sem duplicar', function () {
    $contato = ctrContato($this->biz);

    $primeiro = $this->porta->criarAReceber(ctrPedido($this->biz, $contato));
    $segundo = $this->porta->criarAReceber(ctrPedido($this->biz, $contato, ['valor' => '999.99']));

    expect($segundo->id)->toBe($primeiro->id)
        ->and($segundo->wasRecentlyCreated)->toBeFalse()
        ->and((float) $segundo->valor_total)->toBe(480.0)
        ->and(Titulo::withoutGlobalScopes()->where('business_id', $this->biz)
            ->where('origem_chave', 'fisio_pacote:9001')->count())->toBe(1);
});

it('parcelas da mesma origem são títulos distintos e cada uma é idempotente', function () {
    $p1 = $this->porta->criarAReceber(ctrPedido($this->biz, null, ['parcelaNumero' => 1, 'parcelaTotal' => 2]));
    $p2 = $this->porta->criarAReceber(ctrPedido($this->biz, null, ['parcelaNumero' => 2, 'parcelaTotal' => 2]));
    $p2bis = $this->porta->criarAReceber(ctrPedido($this->biz, null, ['parcelaNumero' => 2, 'parcelaTotal' => 2]));

    expect($p1->id)->not->toBe($p2->id)
        ->and($p2bis->id)->toBe($p2->id)
        ->and($p1->origem_chave)->toBe('fisio_pacote:9001:p1')
        ->and((int) $p2->parcela_total)->toBe(2);
});

it('Tier 0: a mesma origem em outra empresa é outro título, e a busca não cruza empresa', function () {
    $nosso = $this->porta->criarAReceber(ctrPedido($this->biz, null));
    $deles = $this->porta->criarAReceber(ctrPedido($this->vizinho, null));

    expect($deles->id)->not->toBe($nosso->id)
        ->and((int) $deles->business_id)->toBe($this->vizinho)
        ->and($this->porta->tituloDaOrigem($this->biz, 'fisio_pacote', 9001)?->id)->toBe($nosso->id)
        ->and($this->porta->tituloDaOrigem($this->vizinho, 'fisio_pacote', 9001)?->id)->toBe($deles->id);
});

it('Tier 0: contato de outra empresa é recusado e nada é gravado', function () {
    $contatoDeles = ctrContato($this->vizinho);

    expect(fn () => $this->porta->criarAReceber(ctrPedido($this->biz, $contatoDeles)))
        ->toThrow(DomainException::class);
    expect($this->porta->tituloDaOrigem($this->biz, 'fisio_pacote', 9001))->toBeNull();
});

it('a sequência R- é a da empresa: o título nasce no MAX+1 dela, ignorando o vizinho', function () {
    $autor = (int) DB::table('users')->where('business_id', $this->biz)->orderBy('id')->value('id');
    foreach ([[$this->biz, 'R-931000'], [$this->vizinho, 'R-939000']] as [$b, $n]) {
        DB::table('fin_titulos')->insert([
            'business_id' => $b, 'numero' => $n, 'tipo' => 'receber', 'status' => 'aberto', 'valor_total' => 1,
            'valor_aberto' => 1, 'moeda' => 'BRL', 'emissao' => '2026-01-01', 'vencimento' => '2026-01-01',
            'competencia_mes' => '2026-01', 'origem' => 'manual', 'created_by' => $autor,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    expect($this->porta->criarAReceber(ctrPedido($this->biz, null))->numero)->toBe('R-931001');
});

it('origem recurring ocupa o enum da tabela (origem=recurring, origem_id=fatura)', function () {
    $t = $this->porta->criarAReceber(ctrPedido($this->biz, null, ['origemTipo' => 'recurring', 'origemId' => 4242]));

    expect($t->origem)->toBe('recurring')
        ->and((int) $t->origem_id)->toBe(4242)
        ->and($t->origem_chave)->toBe('recurring:4242');
});

it('TituloCriado espera o commit: dentro da transação não sai, e desfeita não sai nunca', function () {
    Event::fake([TituloCriado::class]);

    $this->porta->criarAReceber(ctrPedido($this->biz, null));
    $this->porta->criarAReceber(ctrPedido($this->biz, null));
    Event::assertNotDispatched(TituloCriado::class);

    DB::rollBack();
    Event::assertNotDispatched(TituloCriado::class);
});
