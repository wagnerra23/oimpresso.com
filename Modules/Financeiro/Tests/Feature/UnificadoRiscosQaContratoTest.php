<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class);

/**
 * UC-FUNI-22..27 — seis riscos de dinheiro e autorização da Visão Unificada (QA de 2026-12-22).
 * Contrato: resources/js/Pages/Financeiro/Unificado/Index.casos.md.
 *
 * Cada caso tem um CONTROLE positivo: a mesma chamada, no cenário permitido, grava. Sem ele, um
 * 403 ou um redirect de erro qualquer faria "nada mudou" passar no vácuo.
 *
 * Tenant 98 (ADR 0358). Tudo em transação desfeita no fim. Valores são constantes de fixture.
 * ⚠️ Skip em SQLite: leia as assertions, não "0 failed" (LC-13).
 *
 * @covers-us US-FIN-003
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Visão Unificada usa o schema MySQL do Financeiro.');
    }
    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->conta = frqConta($this->biz);
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], Business::findOrFail($this->biz));
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function frqConta(int $biz): int
{
    $conta = DB::table('accounts')->insertGetId([
        'business_id' => $biz, 'name' => 'PEST-FRQ-'.uniqid(), 'account_number' => '999',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('fin_contas_bancarias')->insertGetId([
        'business_id' => $biz, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112',
        'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — CNPJ fixture de teste (nao-PII real)
        'beneficiario_razao_social' => 'Teste FRQ', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function frqTitulo(int $biz, string $tipo, float $valor, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + [
        'business_id' => $biz, 'numero' => 'FRQ'.substr(uniqid(), -9), 'tipo' => $tipo, 'status' => 'aberto',
        'cliente_descricao' => 'PEST FRQ', 'valor_total' => $valor, 'valor_aberto' => $valor,
        'moeda' => 'BRL', 'emissao' => '2031-06-12', 'vencimento' => '2031-06-12', 'competencia_mes' => '2031-06',
        'parcela_numero' => 1, 'parcela_total' => 1, 'origem' => 'manual',
        'created_by' => (int) DB::table('business')->where('id', $biz)->value('owner_id'),
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function frqLinha(int $id): object
{
    return DB::table('fin_titulos')->where('id', $id)->first();
}

/** Baixas do título e dos filhos que o pagamento parcial cria: [quantidade, soma]. */
function frqBaixas(int $id): array
{
    $q = DB::table('fin_titulo_baixas')->whereIn(
        'titulo_id',
        DB::table('fin_titulos')->where('id', $id)->orWhere('titulo_pai_id', $id)->pluck('id')
    );

    return [$q->count(), round((float) $q->sum('valor_baixa'), 2)];
}

function frqComo($test, User $user)
{
    return $test->actingAs($user)
        ->withSession(['user.business_id' => $test->biz, 'user.id' => $user->id, 'business.id' => $test->biz])
        ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
}

function frqBaixar($test, int $id, array $dados = [])
{
    return frqComo($test, $test->user)->post("/financeiro/unificado/{$id}/baixar", $dados + [
        'conta_bancaria_id' => $test->conta, 'meio_pagamento' => 'pix',
    ]);
}

/** Dono da empresa: papel Admin#{biz}, o mesmo que ValorDoTituloPeloDono confere. */
function frqDono($test): User
{
    $papel = Role::firstOrCreate(['name' => 'Admin#'.$test->biz, 'business_id' => $test->biz, 'guard_name' => 'web']);
    $test->user->assignRole($papel);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return User::findOrFail($test->user->id);
}

// ── UC-FUNI-22 · pagamento depende da aprovação ─────────────────────────────

it('UC-FUNI-22 · controle: título a pagar aprovado, ou sem aprovação pedida, é pago', function (?string $aprovacao) {
    $id = frqTitulo($this->biz, 'pagar', 300, ['aprovacao_status' => $aprovacao]);

    frqBaixar($this, $id)->assertRedirect();

    expect(frqBaixas($id))->toBe([1, 300.0]);
    expect(frqLinha($id)->status)->toBe('quitado');
})->with(['aprovado' => ['aprovado'], 'sem aprovação' => [null]]);

it('UC-FUNI-22 · título a pagar sem o sim não é pago pelo botão Paguei', function (string $aprovacao) {
    $id = frqTitulo($this->biz, 'pagar', 300, ['aprovacao_status' => $aprovacao]);

    frqBaixar($this, $id);

    expect(frqBaixas($id))->toBe([0, 0.0]);
    expect(frqLinha($id)->status)->toBe('aberto');
})->with(['rejeitado', 'pendente']);

it('UC-FUNI-22 · na baixa em lote, o rejeitado fica de fora e o livre é pago', function () {
    $livre = frqTitulo($this->biz, 'pagar', 100);
    $rejeitado = frqTitulo($this->biz, 'pagar', 300, ['aprovacao_status' => 'rejeitado']);

    frqComo($this, $this->user)->post('/financeiro/unificado/bulk', ['action' => 'baixar', 'ids' => [$livre, $rejeitado]]);

    expect(frqBaixas($livre))->toBe([1, 100.0]);
    expect(frqBaixas($rejeitado))->toBe([0, 0.0]);
});

it('UC-FUNI-22 · pagar pelo banco também exige o sim', function (string $aprovacao) {
    config(['financeiro.pagamento_banco.enabled' => true]);
    $id = frqTitulo($this->biz, 'pagar', 300, ['aprovacao_status' => $aprovacao]);

    expect(fn () => app(\Modules\Financeiro\Services\PagamentoBancoService::class)
        ->solicitar($this->biz, $id, (int) $this->user->id, 'pix', 'chave@exemplo.test', $this->conta, '300.00'))
        ->toThrow(DomainException::class, $aprovacao === 'pendente' ? 'espera aprovação' : 'foi rejeitado');
    expect(DB::table('fin_pagamentos_banco')->where('titulo_id', $id)->count())->toBe(0);
})->with(['rejeitado', 'pendente']);

it('UC-FUNI-22 · a parcela que espera aprovação não é quitada por agrupamento', function () {
    $cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->biz, 'type' => 'both', 'name' => 'PEST FRQ', 'mobile' => '0', 'created_by' => $this->user->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $livre = frqTitulo($this->biz, 'pagar', 100, ['cliente_id' => $cliente]);
    $pendente = frqTitulo($this->biz, 'pagar', 300, ['cliente_id' => $cliente, 'aprovacao_status' => 'pendente']);

    expect(fn () => app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)
        ->agrupar($this->biz, [$livre, $pendente], (int) $this->user->id))
        ->toThrow(InvalidArgumentException::class, 'não está aprovada');
    expect(frqBaixas($livre))->toBe([0, 0.0]);
});

// ── UC-FUNI-23 · o mesmo envio não baixa duas vezes (Financeiro tech/0001) ──

it('UC-FUNI-23 · o mesmo envio repetido grava uma baixa só', function () {
    $id = frqTitulo($this->biz, 'receber', 100);
    $envio = ['valor_baixa' => 40, 'idempotency_key' => (string) Str::uuid()];

    frqBaixar($this, $id, $envio);
    expect(frqBaixas($id))->toBe([1, 40.0]); // controle: o primeiro envio gravou
    frqBaixar($this, $id, $envio);

    expect(frqBaixas($id))->toBe([1, 40.0]);
    expect((float) frqLinha($id)->valor_aberto)->toBe(60.0);
});

it('UC-FUNI-23 · a chave já usada em outro título é recusada', function () {
    $a = frqTitulo($this->biz, 'receber', 100);
    $b = frqTitulo($this->biz, 'receber', 100);
    $chave = (string) Str::uuid();

    frqBaixar($this, $a, ['idempotency_key' => $chave]);
    frqBaixar($this, $b, ['idempotency_key' => $chave])->assertSessionHas('error');

    expect(frqBaixas($a))->toBe([1, 100.0]);
    expect(frqBaixas($b))->toBe([0, 0.0]);
});

it('UC-FUNI-23 · controle: dois recebimentos de verdade gravam duas baixas', function () {
    $id = frqTitulo($this->biz, 'receber', 100);

    frqBaixar($this, $id, ['valor_baixa' => 40, 'idempotency_key' => (string) Str::uuid()]);
    frqBaixar($this, $id, ['valor_baixa' => 40, 'idempotency_key' => (string) Str::uuid()]);

    expect(frqBaixas($id))->toBe([2, 80.0]);
    expect((float) frqLinha($id)->valor_aberto)->toBe(20.0);
});

// ── UC-FUNI-31 · forma não informada não vira transferência ─────────────────

it('UC-FUNI-31 · baixa com a forma em "Não informar" grava outro, não transferência', function (array $envio, string $gravado) {
    $id = frqTitulo($this->biz, 'receber', 100);

    // Direto na rota: o frqBaixar sempre manda pix.
    frqComo($this, $this->user)->post("/financeiro/unificado/{$id}/baixar", $envio + ['conta_bancaria_id' => $this->conta]);

    expect(DB::table('fin_titulo_baixas')->where('titulo_id', $id)->value('meio_pagamento'))->toBe($gravado);
})->with([
    'não informar' => [['meio_pagamento' => ''], 'outro'],
    'baixa rápida sem o campo' => [[], 'transferencia'],
    'pix escolhido' => [['meio_pagamento' => 'pix'], 'pix'],
]);

// ── UC-FUNI-24 · valor inválido é recusado, não corrigido ───────────────────

it('UC-FUNI-24 · baixa com valor inválido é recusada e nada é gravado', function (int|string $valor) {
    $id = frqTitulo($this->biz, 'receber', 100);

    frqBaixar($this, $id, ['valor_baixa' => $valor]);

    expect(session('errors')?->has('valor_baixa'))->toBeTrue();
    expect(frqBaixas($id))->toBe([0, 0.0]);
    expect((float) frqLinha($id)->valor_aberto)->toBe(100.0);
})->with(['zero' => [0], 'negativo' => [-50], 'texto' => ['abc']]);

it('UC-FUNI-24 · controle: 0,01 é o menor valor aceito', function () {
    $id = frqTitulo($this->biz, 'receber', 100);

    frqBaixar($this, $id, ['valor_baixa' => 0.01]);

    expect(frqBaixas($id))->toBe([1, 0.01]);
    expect((float) frqLinha($id)->valor_aberto)->toBe(99.99);
});

it('UC-FUNI-24 · acima do aberto entra só o aberto, e a mensagem conta que o resto ficou de fora', function () {
    $id = frqTitulo($this->biz, 'receber', 45);

    frqBaixar($this, $id, ['valor_baixa' => 450]);

    expect(frqBaixas($id))->toBe([1, 45.0]);
    expect((string) session('success'))->toContain('R$ 45,00')->toContain('R$ 405,00 a mais não foram lançados');
});

// ── UC-FUNI-25 · recebimento estornado sai do cartão Recebido ───────────────

it('UC-FUNI-25 · depois do estorno, o cartão Recebido volta ao valor de antes', function (string $campo) {
    $id = frqTitulo($this->biz, 'receber', 250);
    $recebido = function () use ($campo): array {
        $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $resp = frqComo($this, $this->user)
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest'])
            ->get('/financeiro/unificado?'.http_build_query([
                'data_campo' => $campo, 'data_inicio' => '2031-06-12', 'data_fim' => '2031-06-12',
            ]));
        $resp->assertOk();
        $k = $resp->json('props.kpis.recebido');

        return [round((float) $k['valor'], 2), (int) $k['qtd']];
    };
    $baixa = fn (float $valor, ?int $estornoDe) => (int) DB::table('fin_titulo_baixas')->insertGetId([
        'business_id' => $this->biz, 'titulo_id' => $id, 'conta_bancaria_id' => $this->conta, 'valor_baixa' => $valor,
        'data_baixa' => '2031-06-12', 'meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid(),
        'estorno_de_id' => $estornoDe, 'created_by' => $this->user->id, 'created_at' => now(),
    ]);

    [$valorAntes, $qtdAntes] = $recebido();
    $original = $baixa(250, null);
    expect($recebido())->toBe([round($valorAntes + 250, 2), $qtdAntes + 1]); // controle: a baixa entrou no cartão
    $baixa(-250, $original);

    expect($recebido())->toBe([$valorAntes, $qtdAntes]);
})->with(['vencimento', 'pagamento']);

// ── UC-FUNI-26 · mudou o valor, aprova de novo ──────────────────────────────

it('UC-FUNI-26 · aumentar o valor de um título aprovado derruba a aprovação', function () {
    $this->user = frqDono($this);
    $id = frqTitulo($this->biz, 'pagar', 1000, ['aprovacao_status' => 'aprovado', 'aprovado_by' => $this->user->id, 'aprovado_at' => now()]);

    frqComo($this, $this->user)->put("/financeiro/unificado/{$id}", [
        'cliente_descricao' => 'PEST FRQ', 'vencimento' => '2031-06-12', 'valor_total' => 5000,
    ])->assertRedirect();

    expect((float) frqLinha($id)->valor_total)->toBe(5000.0); // controle: o valor mudou mesmo
    expect(frqLinha($id)->aprovacao_status)->toBe('pendente');
    expect(frqLinha($id)->aprovado_by)->toBeNull();
});

it('UC-FUNI-26 · controle: mudar só a observação mantém a aprovação', function () {
    $id = frqTitulo($this->biz, 'pagar', 1000, ['aprovacao_status' => 'aprovado']);

    frqComo($this, $this->user)->put("/financeiro/unificado/{$id}", [
        'cliente_descricao' => 'PEST FRQ', 'vencimento' => '2031-06-12', 'observacoes' => 'nota nova',
    ])->assertRedirect();

    expect(frqLinha($id)->observacoes)->toBe('nota nova');
    expect(frqLinha($id)->aprovacao_status)->toBe('aprovado');
});

it('UC-FUNI-26 · o valor que o dono confirma depois também derruba a aprovação', function () {
    $dono = frqDono($this);
    $id = frqTitulo($this->biz, 'pagar', 1000, ['aprovacao_status' => 'aprovado', 'aprovado_by' => $dono->id]);
    $svc = app(\Modules\Financeiro\Services\ValorDoTituloPeloDono::class);
    $pedido = $svc->pedir(\Modules\Financeiro\Models\Titulo::withoutGlobalScopes()->findOrFail($id), 5000, $dono);
    expect(frqLinha($id)->aprovacao_status)->toBe('aprovado'); // só o pedido não muda nada

    frqComo($this, $dono); // sessão da empresa 98 para o escopo do título
    expect($svc->confirmar($this->biz, (int) $pedido->id, $dono)['ok'])->toBeTrue();

    expect((float) frqLinha($id)->valor_total)->toBe(5000.0);
    expect(frqLinha($id)->aprovacao_status)->toBe('pendente');
});

it('UC-FUNI-26 · pagar uma parte não derruba a aprovação do restante', function () {
    $id = frqTitulo($this->biz, 'pagar', 100, ['aprovacao_status' => 'aprovado']);

    frqBaixar($this, $id, ['valor_baixa' => 40]);

    expect(frqBaixas($id))->toBe([1, 40.0]);
    expect((float) frqLinha($id)->valor_aberto)->toBe(60.0);
    expect(frqLinha($id)->aprovacao_status)->toBe('aprovado');
});

// ── UC-FUNI-27 · quem só vê A receber não altera A pagar [T0] ───────────────

it('UC-FUNI-27 · quem só vê contas a receber não altera título a pagar', function (string $metodo, string $rota, array $dados, string $coluna, mixed $gravado) {
    $soReceber = $this->usuarioComPermissoes(
        ['financeiro.dashboard.view', 'financeiro.contas_receber.view'],
        Business::findOrFail($this->biz)
    );
    $enviar = function (int $id) use ($soReceber, $metodo, $rota, $dados): void {
        $corpo = $rota === 'bulk' ? $dados + ['ids' => [$id]] : $dados;
        frqComo($this, $soReceber)->{$metodo}('/financeiro/unificado/'.str_replace('{id}', (string) $id, $rota), $corpo);
    };
    $receber = frqTitulo($this->biz, 'receber', 100);
    $pagar = frqTitulo($this->biz, 'pagar', 100);
    $antes = frqLinha($pagar);

    $enviar($receber);
    // Controle: no tipo que a pessoa vê, a mesma chamada grava.
    expect(frqLinha($receber)->{$coluna})->toBe($gravado === 'USUARIO' ? $soReceber->id : $gravado);
    $enviar($pagar);

    expect(frqLinha($pagar))->toEqual($antes);
})->with([
    'editar' => ['put', '{id}', ['cliente_descricao' => 'TROCADO', 'vencimento' => '2031-06-12'], 'cliente_descricao', 'TROCADO'],
    'cancelar em lote' => ['post', 'bulk', ['action' => 'cancelar'], 'status', 'cancelado'],
    'baixar em lote' => ['post', 'bulk', ['action' => 'baixar'], 'status', 'quitado'],
    'conferir' => ['post', '{id}/conferir', [], 'conferido_by', 'USUARIO'],
]);

// ── UC-FUNI-29 · baixa parcial de título de outro módulo ────────────────────

it('UC-FUNI-29 · título com origem_chave (mensalidade, agrupamento, devolução) só aceita o valor inteiro', function () {
    $id = frqTitulo($this->biz, 'receber', 200, ['origem_chave' => 'agrupamento:987655']);

    frqBaixar($this, $id, ['valor_baixa' => 120])->assertRedirect()
        ->assertSessionHas('error', 'Este lançamento veio de outro cadastro (mensalidade, agrupamento ou devolução, por exemplo) e só aceita o valor inteiro.');
    expect(frqBaixas($id))->toBe([0, 0.0]);
    expect((float) frqLinha($id)->valor_aberto)->toBe(200.0);
    expect(DB::table('fin_titulos')->where('titulo_pai_id', $id)->count())->toBe(0);

    frqBaixar($this, $id, ['valor_baixa' => 200])->assertRedirect();
    expect(frqBaixas($id))->toBe([1, 200.0]);
});
