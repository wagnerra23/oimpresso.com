<?php

declare(strict_types=1);

use App\Services\Loja\ConsignadoDoFornecedor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Compras\Services\ComprasService;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * UC-CMP-21: a lista diz por que uma compra não pode ser editada, e diz o mesmo que a rota de edição faz.
 *
 * Cada compra é conferida pelos dois lados: o `edicao_bloqueada` da lista e a resposta de
 * `GET /purchases/{id}/edit`. Se a rota ganhar ou perder um bloqueio que a lista não conhece, a comparação reprova.
 * Empresa fictícia 98 (ADR 0358), com prazo de 30 dias na sessão (SuprimentosFixture).
 *
 * @see resources/js/Pages/Compras/Index.casos.md — UC-CMP-21
 * @covers-uc UC-CMP-21
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Exige o schema MySQL do UltimatePOS (lane compras-pest).');
    }
    app()->setLocale('pt'); // o motivo do prazo vem da tradução, e a suíte roda em inglês
    S::entrar($this, ['compras.view', 'purchase.view', 'purchase.update', 'view_purchase_price']);
    $this->local = S::local();
    $this->fornecedor = S::fornecedor();
    $this->ref = 'BLOQ'.uniqid();

    $this->compra = fn (int $diasAtras, array $extra = []): int => (int) DB::table('transactions')->insertGetId($extra + [
        'business_id' => S::BIZ, 'location_id' => $this->local, 'contact_id' => $this->fornecedor, 'type' => 'purchase',
        'status' => 'received', 'payment_status' => 'due', 'transaction_date' => today()->subDays($diasAtras), 'ref_no' => $this->ref,
        'total_before_tax' => 10, 'final_total' => 10, 'created_by' => auth()->id(), 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // id da compra => motivo, como a lista manda.
    $this->motivos = function (int $dias = 30): array {
        $svc = app(ComprasService::class);
        $linhas = $svc->listarCompras(S::BIZ, ['q' => $this->ref])->get();
        $svc->comMotivoDoBloqueio($linhas, $dias);

        return $linhas->mapWithKeys(fn ($l) => [(int) $l->id => $l->edicao_bloqueada])->all();
    };
});

it('UC-CMP-21 · o motivo da lista bate com o que a rota de edição faz', function () {
    $noPrazo = ($this->compra)(30); // último dia ainda vale
    $vencida = ($this->compra)(31);
    $devolvida = ($this->compra)(1);
    ($this->compra)(0, ['type' => 'purchase_return', 'return_parent_id' => $devolvida, 'status' => 'final']);
    $consignada = ($this->compra)(1, ['sub_type' => ConsignadoDoFornecedor::ENTRADA]);

    $motivos = ($this->motivos)();
    expect($motivos)->toHaveCount(4)
        ->and($motivos[$noPrazo])->toBeNull()
        ->and($motivos[$vencida])->toBe('Não dá mais para editar: passou do prazo de 30 dias.')
        ->and($motivos[$devolvida])->toBe('Não dá para editar: esta compra já tem devolução ao fornecedor.')
        ->and($motivos[$consignada])->toContain('consignada');

    foreach ($motivos as $id => $motivo) {
        $resposta = $this->from('/compras')->get("/purchases/{$id}/edit");
        if ($motivo === null) {
            $resposta->assertOk();
        } else {
            $resposta->assertRedirect('/compras')->assertSessionHas('status.success', 0);
        }
    }
});

it('UC-CMP-21 · o prazo é o da empresa, e dizer o motivo não consulta o banco por linha', function () {
    $compra = ($this->compra)(31);
    ($this->compra)(1, ['sub_type' => ConsignadoDoFornecedor::ENTRADA]);
    expect(($this->motivos)(150)[$compra])->toBeNull();

    $svc = app(ComprasService::class);
    $linhas = $svc->listarCompras(S::BIZ, ['q' => $this->ref])->get();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $svc->comMotivoDoBloqueio($linhas, 30);
    $consultas = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($linhas)->toHaveCount(2)->and($consultas)->toBe(0);
});
