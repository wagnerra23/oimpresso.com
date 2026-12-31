<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Listeners\BaixarTituloDaFaturaRecorrente;
use Modules\Financeiro\Listeners\CancelarTituloDaFaturaRecorrente;
use Modules\RecurringBilling\Events\FaturaCancelada;
use Modules\RecurringBilling\Events\InvoicePaid;
use Tests\Support\CenarioDoDinheiro;

uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

/**
 * US-FIN-058 — financeiro:corrigir-ligacao-mensalidade: o título de mensalidade do sistema antigo, ligado por engano à
 * fatura cujo id é a linha dele no arquivo, volta para a própria fatura ou fica sem nenhuma.
 *
 * Empresa 98 (ADR 0358); adversária 99.
 *
 * @covers-us US-FIN-058
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Financeiro usa schema MySQL.');
    }
    $this->prepararDinheiro();
    $this->outroCliente = $this->novoContato('customer');
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    expect($this->viz)->not->toBe($this->biz);
});

/** Fatura; com `$titulo`, o número diz de que título ela é, como a carga gravou. */
function clmFatura(int $biz, int $cliente, ?int $titulo = null, string $vence = '2026-03-10'): int
{
    return (int) DB::table('rb_invoices')->insertGetId([
        'business_id' => $biz, 'contact_id' => $cliente, 'valor' => 100, 'status' => 'open', 'vencimento' => $vence,
        'numero_documento' => $titulo === null ? 'ZZ-CLM-'.Str::random(10) : 'RB-7-'.substr($vence, 0, 7).'-L'.$titulo,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function clmTitulo(int $biz, ?int $cliente, ?int $fatura, int $userId, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + [
        'business_id' => $biz, 'numero' => 'ZZ-CLM-'.Str::random(10), 'legacy_id' => 'ZZCLM'.Str::random(8), 'tipo' => 'receber', 'status' => 'aberto',
        'valor_total' => 100, 'valor_aberto' => 100, 'moeda' => 'BRL', 'emissao' => '2026-03-01', 'vencimento' => '2026-03-10', 'competencia_mes' => '2026-03',
        'cliente_id' => $cliente, 'origem' => 'recurring', 'origem_id' => $fatura, 'parcela_numero' => 1, 'created_by' => $userId,
        'metadata' => json_encode(['raw_csv_line' => $fatura]), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function clmLinha(int $id): array
{
    return (array) DB::table('fin_titulos')->find($id);
}

function clmRodar(int $biz, bool $aplicar = false, array $mais = []): int
{
    return Artisan::call('financeiro:corrigir-ligacao-mensalidade', ['--business' => $biz] + ($aplicar ? ['--apply' => true] : []) + $mais);
}

/** Dois títulos com as faturas trocadas entre si, e um sem fatura própria que aponta para a de outro cliente. */
function clmCenario(object $t): array
{
    $a = clmTitulo($t->biz, $t->contato, null, $t->eu->id);
    $b = clmTitulo($t->biz, $t->outroCliente, null, $t->eu->id);
    $fa = clmFatura($t->biz, $t->contato, $a);
    $fb = clmFatura($t->biz, $t->outroCliente, $b);
    DB::table('fin_titulos')->where('id', $a)->update(['origem_id' => $fb]);
    DB::table('fin_titulos')->where('id', $b)->update(['origem_id' => $fa]);
    $nova = clmFatura($t->biz, $t->contato);
    $antigo = clmTitulo($t->biz, $t->outroCliente, $nova, $t->eu->id, ['valor_total' => 77, 'valor_aberto' => 77]);

    return compact('a', 'b', 'fa', 'fb', 'nova', 'antigo');
}

it('sem --apply mostra o antes e o depois e não grava nada', function () {
    $c = clmCenario($this);
    $ids = [$c['a'], $c['b'], $c['antigo']];
    $antes = array_map('clmLinha', $ids);

    expect(clmRodar($this->biz, false, ['--lista' => true]))->toBe(0);
    $saida = Artisan::output();

    expect($saida)->toContain('SIMULAÇÃO')
        ->toMatch('/religar\s*\|\s*2\s*\|\s*2\s*\|\s*200,00/')
        ->toMatch('/soltar\s*\|\s*1\s*\|\s*1\s*\|\s*77,00/')
        ->toMatch('/antes\s*\|\s*0\s*\|\s*3\s*\|\s*3/')
        ->toMatch('/depois\s*\|\s*2\s*\|\s*0\s*\|\s*0/')
        ->toMatch("/{$c['a']}\s*\|\s*2026-03-10\s*\|\s*100,00\s*\|\s*{$c['fb']}\s*\|\s*{$c['fa']}/");
    expect(array_map('clmLinha', $ids))->toBe($antes);
});

it('com --apply cada título vai para a própria fatura, o sem fatura fica solto, e o resto da linha não muda', function () {
    $c = clmCenario($this);
    $antes = array_map('clmLinha', ['a' => $c['a'], 'b' => $c['b'], 'antigo' => $c['antigo']]);

    expect(clmRodar($this->biz, true))->toBe(0);

    $destino = ['a' => $c['fa'], 'b' => $c['fb'], 'antigo' => null];
    $mudam = array_flip(['origem_id', 'metadata', 'updated_at']);
    foreach ($destino as $qual => $fatura) {
        $depois = clmLinha($c[$qual]);
        expect($depois['origem_id'])->toBe($fatura)->and($depois['origem'])->toBe('recurring');
        expect(array_diff_key($depois, $mudam))->toBe(array_diff_key($antes[$qual], $mudam));
        $metadata = json_decode((string) $depois['metadata'], true);
        expect($metadata['ligacao_desfeita']['origem_id'])->toBe($antes[$qual]['origem_id'])
            ->and($metadata['ligacao_desfeita']['origem'])->toBe('recurring')
            ->and(array_key_exists('raw_csv_line', $metadata))->toBeTrue();
    }
});

it('antes, pagar ou cancelar a fatura de um cliente mexia na conta de outro; depois, só na dele', function () {
    $c = clmCenario($this);
    $pagar = fn (int $fatura) => app(BaixarTituloDaFaturaRecorrente::class)->baixar(new InvoicePaid(
        $this->biz, (string) DB::table('rb_invoices')->where('id', $fatura)->value('numero_documento'), 100.0, '2026-03-10'));
    $cancelar = fn (int $fatura) => app(CancelarTituloDaFaturaRecorrente::class)->cancelar(new FaturaCancelada($this->biz, $fatura, 'teste'));
    $conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    DB::table('rb_invoices')->whereIn('id', [$c['fa'], $c['fb'], $c['nova']])->update(['conta_bancaria_id' => $conta]);

    // O risco, provado e desfeito.
    DB::beginTransaction();
    expect($pagar($c['fa']))->toBe('baixado')->and(clmLinha($c['b'])['status'])->toBe('quitado')->and(clmLinha($c['a'])['status'])->toBe('aberto');
    expect($cancelar($c['nova']))->toBe('cancelado')->and(clmLinha($c['antigo'])['status'])->toBe('cancelado');
    DB::rollBack();

    expect(clmRodar($this->biz, true))->toBe(0);

    expect($pagar($c['fa']))->toBe('baixado')->and(clmLinha($c['a'])['status'])->toBe('quitado')->and(clmLinha($c['b'])['status'])->toBe('aberto');
    expect($cancelar($c['nova']))->toBe('sem_titulo')->and(clmLinha($c['antigo'])['status'])->toBe('aberto');
});

it('não toca na ligação certa, no título do próprio sistema nem na outra empresa', function () {
    $certo = clmTitulo($this->biz, $this->contato, null, $this->eu->id);
    DB::table('fin_titulos')->where('id', $certo)->update(['origem_id' => clmFatura($this->biz, $this->contato, $certo)]);
    $doSistema = clmTitulo($this->biz, $this->contato, clmFatura($this->biz, $this->outroCliente), $this->eu->id, ['legacy_id' => null]);
    $doCliente99 = (int) DB::table('contacts')->insertGetId(['business_id' => $this->viz, 'type' => 'customer', 'name' => 'Contato CLM', 'contact_id' => 'CLM-'.uniqid(),
        'mobile' => '0', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    // Na 99: um título errado dela, e uma fatura que diz ser de um título da 98.
    $da99 = clmTitulo($this->viz, $doCliente99, clmFatura($this->viz, $doCliente99, 4000000000), $this->eu->id);
    $alvo = clmTitulo($this->biz, $this->contato, 4000000001, $this->eu->id);
    $faturaDa99 = clmFatura($this->viz, $doCliente99, $alvo);

    $ids = [$certo, $doSistema, $da99];
    $antes = array_map('clmLinha', $ids);
    expect(clmRodar($this->biz, true))->toBe(0);

    expect(array_map('clmLinha', $ids))->toBe($antes);
    expect(clmLinha($alvo)['origem_id'])->toBeNull()->not->toBe($faturaDa99);
});

it('sem prova clara não muda, e sai na lista a conferir', function () {
    // A fatura própria é de outro cliente; a de outro vencimento; a do mesmo cliente que não diz de que título é;
    // o que uma fatura já baixou; e o que já perdeu a vaga para um título do sistema.
    $outroCliente = clmTitulo($this->biz, $this->contato, 4000000010, $this->eu->id);
    clmFatura($this->biz, $this->outroCliente, $outroCliente);
    $outroDia = clmTitulo($this->biz, $this->contato, 4000000011, $this->eu->id);
    clmFatura($this->biz, $this->contato, $outroDia, '2026-04-10');
    $mesmoCliente = clmTitulo($this->biz, $this->contato, clmFatura($this->biz, $this->contato), $this->eu->id);
    $jaMexido = clmTitulo($this->biz, $this->contato, 4000000012, $this->eu->id, ['metadata' => json_encode(['fatura_cancelada' => ['fatura_id' => 1]])]);
    $semVaga = clmTitulo($this->biz, $this->contato, 4000000013, $this->eu->id);
    clmTitulo($this->biz, $this->contato, clmFatura($this->biz, $this->contato, $semVaga), $this->eu->id, ['legacy_id' => null]);

    $ids = [$outroCliente, $outroDia, $mesmoCliente, $jaMexido, $semVaga];
    $antes = array_map('clmLinha', $ids);
    expect(clmRodar($this->biz, true))->toBe(0);
    $saida = Artisan::output();

    expect(array_map('clmLinha', $ids))->toBe($antes);
    foreach ($ids as $id) {
        expect($saida)->toContain("{$id} · ");
    }
});

it('se um valor mudar no meio da gravação, desfaz tudo', function () {
    $c = clmCenario($this);
    $ids = [$c['a'], $c['b'], $c['antigo']];
    $antes = array_map('clmLinha', $ids);
    $mexeu = false;
    DB::listen(function ($q) use (&$mexeu, $c): void {
        if (! $mexeu && str_starts_with($q->sql, 'update') && str_contains($q->sql, 'ligacao_desfeita')) {
            $mexeu = true;
            DB::table('fin_titulos')->where('id', $c['a'])->update(['valor_aberto' => 99.99]);
        }
    });

    expect(clmRodar($this->biz, true))->toBe(1);
    expect($mexeu)->toBeTrue()->and(Artisan::output())->toContain('Nada foi gravado: a soma dos valores mudou');
    expect(array_map('clmLinha', $ids))->toBe($antes);
});

it('rodar de novo não muda nada e --business é obrigatório', function () {
    $c = clmCenario($this);
    $ids = [$c['a'], $c['b'], $c['antigo']];
    expect(clmRodar($this->biz, true))->toBe(0);
    $depois = array_map('clmLinha', $ids);

    expect(clmRodar($this->biz, true))->toBe(0);
    expect(Artisan::output())->toContain('Nenhuma ligação a corrigir');
    expect(array_map('clmLinha', $ids))->toBe($depois);
    expect(Artisan::call('financeiro:corrigir-ligacao-mensalidade'))->toBe(1);
});
