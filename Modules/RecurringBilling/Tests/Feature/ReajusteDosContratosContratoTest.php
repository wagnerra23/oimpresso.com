<?php

declare(strict_types=1);

// @covers-us US-RB-072

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Services\MensagensDoContrato;
use Modules\RecurringBilling\Services\NumerosDosContratos;
use Modules\RecurringBilling\Services\ReajusteDosContratos;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;

uses(Tests\TestCase::class, DatabaseTransactions::class, ContratoFicticio::class);

/** UC-RBCTR-36..39 — reajuste pelo índice de cada contrato: prévia igual ao gravado, teto, queda, aprovação e desfazer. */
beforeEach(function () {
    $this->prepararCarteira();
    $this->ligar(['reajuste', 'valor_do_contrato']);
    $this->r = app(ReajusteDosContratos::class);
    foreach (['ipca' => 0.5, 'igpm' => -0.2] as $i => $p) {
        foreach (range(0, 11) as $m) {
            DB::table('rb_indices')->updateOrInsert(['indice' => $i, 'mes' => Carbon::parse('2030-01-01')->addMonths($m)->format('Y-m')], ['percentual' => $p, 'fonte' => 'teste']);
        }
    }
    $this->em = ['reajuste_indice' => 'ipca', 'reajuste_em' => '2031-01-15'];
    $this->valor = fn ($s) => $this->contratos()->mensalidade($s->fresh());
});
afterEach(fn () => Carbon::setTestNow());

it('UC-RBCTR-36 · a prévia é o que se grava: vale da próxima fatura, a que saiu não muda, e o próximo reajuste vai para o ano que vem', function () {
    $s = $this->contrato($this->em);
    $this->gerar('2031-01-20');
    $p = $this->r->previa($this->biz, [$s->id]);
    expect([$p[0]['percentual'], $p[0]['antes'], $p[0]['depois'], $p[0]['periodo']])->toBe([6.17, 10000, 10617, ['2030-01', '2030-12']]);
    expect(fn () => $this->r->aplicar($this->biz, [$s->id], 10616, false, $this->usuario))->toThrow(DomainException::class, 'mudaram depois da prévia')->and(($this->valor)($s))->toBe(10000);
    $r = $this->r->aplicar($this->biz, [$s->id], 10617, false, $this->usuario);
    expect([$r['contratos'], $r['espera'], $s->fresh()->reajuste_em->toDateString()])->toBe([1, false, '2032-01-15']);
    $this->gerar('2031-02-20');
    expect($this->faturas($s))->toBe([['2031-01-20', '100.00'], ['2031-02-20', '106.17']]);
    $trilha = DB::table('rb_subscription_events')->where('subscription_id', $s->id)->where('body', 'like', 'Reajuste de%')->first();
    expect($trilha->body)->toContain('6,17%')->toContain('IPCA, 2030-01 a 2030-12')->toContain('106,17')->and($trilha->by_actor)->not->toBe('sistema');
});

it('UC-RBCTR-37 · percentual próprio, teto, índice negativo, sem reajuste e preço do plano: cada um com o seu motivo', function () {
    $c = fn (array $x) => $this->contrato($x + $this->em)->id;
    $ids = [$c(['reajuste_indice' => 'fixo', 'reajuste_percentual' => 3]), $c(['reajuste_teto' => 5]), $c(['reajuste_indice' => 'igpm']), $c(['reajuste_indice' => 'nenhum']), $c(['reajuste_em' => null]),
        $c(['reajuste_em' => '2031-06-15'])];
    $ver = fn (bool $baixar = false) => array_map(fn ($l) => [$l['depois'], $l['motivo']], $this->r->previa($this->biz, $ids, $baixar));
    expect($ver())->toBe([[10300, null], [10500, null], [10000, 'índice negativo: o valor fica como está'], [10000, 'combinado sem reajuste'], [10000, 'sem data de reajuste'], [10000, 'falta o índice do mês']])
        ->and($ver(true)[2])->toBe([9763, null]);
    expect($this->r->aplicar($this->biz, $ids, 20800, false, $this->usuario)['contratos'])->toBe(2);
    app(\Modules\RecurringBilling\Services\FuncoesDaMensalidade::class)->definir($this->biz, ['valor_do_contrato' => false]);
    $p = $this->r->previa($this->biz, [$c([])])[0];
    expect([$p['motivo'], $p['percentual'], $p['depois']])->toBe(['a fatura sai pelo preço do plano', 6.17, 10000]);
});

it('UC-RBCTR-37 · contrato por licença reajusta o preço da licença', function () {
    $this->ligar(['licencas']);
    $s = $this->contrato($this->em + ['licencas_contratadas' => 3, 'preco_por_licenca_centavos' => 5000]);
    expect($this->r->previa($this->biz, [$s->id])[0]['depois'])->toBe(15927);
    $lote = $this->r->aplicar($this->biz, [$s->id], 15927, false, $this->usuario)['lote'];
    expect($s->fresh()->preco_por_licenca_centavos)->toBe(5309)->and($this->r->desfazer($this->biz, $lote))->toBe(['desfeitos' => 1, 'ficaram' => 0])->and($s->fresh()->preco_por_licenca_centavos)->toBe(5000);
});

it('UC-RBCTR-38 · desfazer volta o valor e a data até a próxima fatura sair; depois, fica', function () {
    [$a, $b] = [$this->contrato($this->em), $this->contrato($this->em)];
    $lote = $this->r->aplicar($this->biz, [$a->id, $b->id], 21234, false, $this->usuario)['lote'];
    app(\Modules\RecurringBilling\Services\InvoiceGeneratorService::class)->run($this->biz, '2031-01-20', false, 0, [$b->id]);
    expect($this->r->desfazer($this->biz, $lote, $this->usuario))->toBe(['desfeitos' => 1, 'ficaram' => 1])
        ->and([($this->valor)($a), ($this->valor)($b)])->toBe([10000, 10617])->and($a->fresh()->reajuste_em->toDateString())->toBe('2031-01-15');
});

it('UC-RBCTR-39 · com a segunda aprovação ligada, só vale depois que outra pessoa aprova; e nada cruza de empresa', function () {
    $this->ligar(['segunda_aprovacao']);
    $s = $this->contrato($this->em);
    $r = $this->r->aplicar($this->biz, [$s->id], 10617, false, $this->usuario);
    $outra = (int) $this->usuarioComPermissoes(['recurringbilling.access'], $this->seededTenant())->id;
    expect($r['espera'])->toBeTrue()->and(($this->valor)($s))->toBe(10000)
        ->and(fn () => $this->r->aplicar($this->biz, [$s->id], 10617, false, $this->usuario))->toThrow(DomainException::class, 'esperando aprovação')
        ->and(fn () => $this->r->aprovar($this->biz, $r['lote'], $this->usuario))->toThrow(DomainException::class, 'outra pessoa');
    $this->ligar(['reajuste'], [], $this->vizinho);
    expect(fn () => $this->r->aprovar($this->vizinho, $r['lote'], $outra))->toThrow(DomainException::class, 'não encontrado')
        ->and(fn () => $this->r->previa($this->vizinho, [$s->id]))->toThrow(DomainException::class, 'desta empresa');
    expect($this->r->aprovar($this->biz, $r['lote'], $outra))->toBe(1)->and(($this->valor)($s))->toBe(10617)->and($this->r->lotes($this->biz)[0]['situacao'])->toBe('aplicado');
    $t = $this->contrato($this->em);
    $lote = $this->r->aplicar($this->biz, [$t->id], 10617, false, $this->usuario)['lote'];
    expect($this->r->recusar($this->biz, $lote, $outra))->toBe(1)->and(($this->valor)($t))->toBe(10000);
});

it('UC-RBCTR-36 · a agenda mostra o reajuste atrasado, e a mensagem pronta diz o mesmo valor da prévia', function () {
    $s = $this->contrato($this->em + ['reajuste_teto' => 5]);
    $t = $this->contrato(['reajuste_indice' => 'ipca', 'reajuste_em' => '2030-12-15']);
    $a = app(NumerosDosContratos::class)->agenda($this->biz, Carbon::today())['reajustes'];
    expect(array_column($a, 'id'))->toBe([$t->id, $s->id])->and($a[1]['sugerido'])->toBe(10500);
    expect(app(MensagensDoContrato::class)->preparar($this->biz, $s, 'reajuste'))->toContain('5,00%, o teto combinado')->toContain('105,00');
});
