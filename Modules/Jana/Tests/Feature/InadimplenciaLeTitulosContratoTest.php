<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Ai\Tools\BriefDiario\InadimplenciaTool;

/**
 * US-FIN-098 — quando perguntam por atraso, a Jana vê os títulos do Financeiro, e a venda que já virou
 * título conta uma vez só.
 *
 * Empresa 98 (própria) e 99 (vizinha), fictícias. Os números são a diferença para o que a base já tinha.
 *
 * @covers-us US-FIN-098
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer MySQL (transactions + fin_titulos).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    $this->autor = (int) DB::table('users')->where('business_id', $this->biz)->value('id');
    $this->ler = fn (): array => json_decode((string) (new InadimplenciaTool($this->biz, null))->handle(new Request([])), true);
});

function iltContato(object $t, string $nome): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $t->biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '0', 'created_by' => $t->autor]);
}

function iltTitulo(object $t, float $aberto, int $diasAtraso, array $extra = []): void
{
    $vence = now()->subDays($diasAtraso)->toDateString();
    DB::table('fin_titulos')->insert($extra + ['business_id' => $t->biz, 'numero' => 'ILT-'.substr(uniqid(), -8), 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_descricao' => 'ILT', 'valor_total' => max($aberto, 1), 'valor_aberto' => $aberto, 'emissao' => $vence, 'vencimento' => $vence,
        'competencia_mes' => substr($vence, 0, 7), 'origem' => 'manual', 'created_by' => $t->autor]);
}

function iltVenda(object $t, int $contato, float $total, int $diasAtraso): int
{
    return (int) DB::table('transactions')->insertGetId(['business_id' => $t->biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'contact_id' => $contato,
        'location_id' => \Tests\Support\EstoqueFixture::locationId($t->biz, '-ILT-'.uniqid()), 'final_total' => $total, 'total_before_tax' => $total,
        'transaction_date' => now()->subDays($diasAtraso), 'due_date' => now()->subDays($diasAtraso)->toDateString(), 'created_by' => $t->autor]);
}

it('US-FIN-098 · título vencido do Financeiro entra no atraso, uma vez só, e só o da empresa', function () {
    $antes = ($this->ler)();
    $ana = iltContato($this, 'ILT Ana');
    $bia = iltContato($this, 'ILT Bia');

    iltTitulo($this, 1500, 40, ['cliente_id' => $ana]);                       // manual, 40 dias: 1.500,00
    $comTitulo = iltVenda($this, $ana, 1000, 40);                             // a venda virou título: 1.000,00 na venda,
    iltTitulo($this, 600, 10, ['cliente_id' => $ana, 'origem' => 'venda', 'origem_id' => $comTitulo]); // 600,00 em aberto no título
    iltVenda($this, $ana, 250, 100);                                          // venda sem título: 250,00
    iltTitulo($this, 5000, -10, ['cliente_id' => $bia]);                      // a vencer: não é atraso
    iltTitulo($this, 0, 40, ['status' => 'quitado']);
    iltTitulo($this, 70, 40, ['status' => 'cancelado']);
    iltTitulo($this, 80, 40, ['tipo' => 'pagar']);
    iltTitulo($this, 90, 40, ['business_id' => $this->vizinha]);

    $d = ($this->ler)();
    $dif = fn (string $balde) => round($d['buckets'][$balde]['total'] - $antes['buckets'][$balde]['total'], 2);
    // 1.500,00 + 600,00 + 250,00 = 2.350,00, tudo da Ana. A Bia só tem conta a vencer: não é inadimplente.
    expect($d['ok'])->toBeTrue()
        ->and(round($d['total_devido_atrasado'] - $antes['total_devido_atrasado'], 2))->toBe(2350.0)
        ->and([$dif('0_30'), $dif('30_60'), $dif('mais_90'), $dif('em_dia')])->toBe([600.0, 1500.0, 250.0, 5000.0])
        ->and($d['clientes_inadimplentes_count'] - $antes['clientes_inadimplentes_count'])->toBe(1)
        ->and(collect($d['top_5_devedores'])->pluck('devido', 'name')->all())->toMatchArray(['ILT Ana' => 2350])
        ->and(collect($d['top_5_devedores'])->pluck('name'))->not->toContain('ILT Bia');
});
