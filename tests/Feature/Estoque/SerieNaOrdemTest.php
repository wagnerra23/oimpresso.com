<?php

declare(strict_types=1);

use App\Services\Loja\LojaException;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Services\Suprimentos\SeriesDaVenda;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Services\VendaDaOs;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\FabricacaoFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;

/**
 * A peça com número de série aplicada na OS da assistência (US-ESTOQUE-060).
 *
 * Os esperados são conta à mão: 10 baterias numeradas, uma aplicada, sobram 9 livres; a venda da OS soma a peça de 90 e o
 * serviço de 60. Empresa 98, adversária 99 (ADR 0358).
 *
 * @covers-us US-ESTOQUE-060
 */
uses(DatabaseTransactions::class);

const SNO = 'assistencia/series-na-os';

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo ?? 'Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->quem = S::entrar($this, ['job_sheet.edit', 'job_sheet.view_all', 'purchase.view', 'purchase.update', 'view_purchase_price']);
    $this->local = S::local();
    $this->cliente = Fx::cliente(S::BIZ, (int) $this->quem->id);
    $this->status = Fx::status(S::BIZ, 'Aberto SNO');
    $this->bateria = S::produtoComSaldo($this->local, 10);
    DB::table('variations')->where('id', $this->bateria->variationId())->update(['default_sell_price' => 90, 'sell_price_inc_tax' => 90]);
});

/** As dez baterias, B1 a B10. */
function snoSeries(object $t, int $quantas = 10): void
{
    foreach (range(1, $quantas) as $n) {
        snoSerie($t->bateria, "B{$n}", $t->local);
    }
}

function snoSerie(EstoqueProduto $p, string $numero, int $local): int
{
    return (int) DB::table('estoque_series')->insertGetId(['business_id' => $p->businessId, 'variation_id' => $p->variationId(), 'numero' => $numero, 'location_id' => $local, 'created_at' => now(), 'updated_at' => now()]);
}

function snoOs(object $t, float $qtd = 1, array $extra = []): JobSheet
{
    $id = Fx::os(S::BIZ, $t->cliente, $t->status, (int) $t->quem->id, $extra + ['location_id' => $t->local, 'estimated_cost' => 60, 'parts' => json_encode([(string) $t->bateria->variationId() => ['quantity' => $qtd]])]);

    return JobSheet::query()->findOrFail($id);
}

function snoPeca(string $numero): object
{
    return DB::table('estoque_series')->where('business_id', S::BIZ)->where('numero', $numero)->first();
}

function snoBipar(object $t, JobSheet $os, string $numero): Illuminate\Testing\TestResponse
{
    return Painel::gravar($t, SNO, ['os' => $os->job_sheet_no, 'numero' => $numero]);
}

it('UC-SUPRI-180 · a bateria bipada fica na OS, sai vendida na venda dela, e volta para a OS se a venda é cancelada', function () {
    Painel::ligar('numero_de_serie', 'serie_na_ordem');
    snoSeries($this);
    $os = snoOs($this);
    $livres = fn () => Painel::pagina($this, SNO)['numeros'][0]['valor'];
    expect($livres())->toBe(10);

    snoBipar($this, $os, 'B1')->assertOk();
    expect($livres())->toBe(9)->and((int) snoPeca('B1')->job_sheet_id)->toBe($os->id)->and(S::saldo($this->bateria, $this->local))->toBe(10.0);

    $venda = app(VendaDaOs::class)->criar($os);
    $item = DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->sole();
    expect((float) $venda->final_total)->toBe(150.0) // 90 + 60
        ->and((int) snoPeca('B1')->sell_line_id)->toBe((int) $item->id)
        ->and((string) DB::table('transaction_sell_lines')->where('id', $item->id)->value('sell_line_note'))->toBe('B1')
        ->and(S::saldo($this->bateria, $this->local))->toBe(9.0)
        ->and(FabricacaoFixture::valorEmEstoque(S::BIZ, $this->local))->toBe(90.0); // segundo caminho: os lotes, 9 × 10

    app(CancelamentoDaVenda::class)->aplicar(S::BIZ, (int) $venda->id, 'cliente desistiu');
    app(CancelamentoDaVenda::class)->aplicar(S::BIZ, (int) $venda->id, 'cliente desistiu');
    expect(snoPeca('B1')->sell_line_id)->toBeNull()->and((int) snoPeca('B1')->job_sheet_id)->toBe($os->id)->and(S::saldo($this->bateria, $this->local))->toBe(10.0);

    // Bipar com a venda já feita liga na hora.
    $nova = app(VendaDaOs::class)->criar($outra = snoOs($this));
    snoBipar($this, $outra, 'B2')->assertOk();
    expect((int) snoPeca('B2')->sell_line_id)->toBe((int) DB::table('transaction_sell_lines')->where('transaction_id', $nova->id)->value('id'));
});

it('UC-SUPRI-181 · a mesma peça não entra em duas OS nem em outra venda, e a OS não leva mais números do que peças', function () {
    Painel::ligar('numero_de_serie', 'serie_na_ordem');
    snoSeries($this);
    [$os, $outra] = [snoOs($this), snoOs($this)];
    snoBipar($this, $os, 'B1')->assertOk();

    snoBipar($this, $os, 'B1')->assertStatus(422); // clique repetido
    snoBipar($this, $os, 'B2')->assertStatus(422); // a OS usa uma só
    expect(snoBipar($this, $outra, 'B1')->assertStatus(422)->json('message'))->toContain($os->job_sheet_no);
    snoBipar($this, $outra, 'NÃO-EXISTE')->assertStatus(422);
    expect(DB::table('estoque_series')->where('business_id', S::BIZ)->whereNotNull('job_sheet_id')->count())->toBe(1);

    // Vendida no balcão com o número da peça que está na OS: recusada.
    $balcao = EstoqueFixture::saleWithLine($this->bateria, 0, $this->local, 1);
    DB::table('transaction_sell_lines')->where('id', $balcao['sell_line_id'])->update(['sell_line_note' => 'B1']);
    expect(fn () => app(SeriesDaVenda::class)->acertar($balcao['transaction_id']))->toThrow(LojaException::class);
    expect(snoPeca('B1')->sell_line_id)->toBeNull();
    $id = snoPeca('B1')->id;
    expect(Painel::linhas($this, 'deposito/series')[$id])->toMatchArray(['situacao' => ['Na OS', 'warning'], 'acoes' => []]);

    // Tirar da OS, tirar a peça da OS, ou excluir a OS: cada um solta, uma vez.
    Painel::agir($this, SNO, $id, 'tirar')->assertOk();
    Painel::agir($this, SNO, $id, 'tirar')->assertStatus(422);
    snoBipar($this, $outra, 'B1')->assertOk();
    $outra->update(['parts' => []]);
    expect(snoPeca('B1')->job_sheet_id)->toBeNull();
    snoBipar($this, $os, 'B1')->assertOk();
    $os->delete();
    expect(snoPeca('B1')->job_sheet_id)->toBeNull()->and(S::saldo($this->bateria, $this->local))->toBe(10.0);
});

it('UC-SUPRI-182 · desligado nada muda; outra empresa, OS de outro técnico e quem não edita OS são recusados na rota', function () {
    snoSeries($this);
    $os = snoOs($this);
    snoBipar($this, $os, 'B1')->assertNotFound();
    Painel::ligar('serie_na_ordem'); // sozinha, sem Números de série, não vale
    snoBipar($this, $os, 'B1')->assertNotFound();
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'serie_na_ordem', null);
    $venda = app(VendaDaOs::class)->criar($os);
    expect($venda)->toBeInstanceOf(Transaction::class)->and((string) DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->value('sell_line_note'))->toBe('')
        ->and(DB::table('estoque_series')->where('business_id', S::BIZ)->whereNotNull('sell_line_id')->count())->toBe(0);

    Painel::ligar('numero_de_serie', 'serie_na_ordem');
    $os = snoOs($this);
    $vizinho = EstoqueFixture::singleProduct(S::VIZINHA);
    $delaPeca = snoSerie($vizinho, 'V1', S::local(S::VIZINHA));
    snoBipar($this, $os, 'V1')->assertStatus(422);
    $dela = Fx::os(S::VIZINHA, Fx::cliente(S::VIZINHA, EstoqueFixture::userId(S::VIZINHA)), Fx::status(S::VIZINHA), EstoqueFixture::userId(S::VIZINHA));
    Painel::gravar($this, SNO, ['os' => DB::table('repair_job_sheets')->where('id', $dela)->value('job_sheet_no'), 'numero' => 'B1'])->assertStatus(422);
    DB::table('estoque_series')->where('id', $delaPeca)->update(['job_sheet_id' => $dela]);
    Painel::agir($this, SNO, $delaPeca, 'tirar')->assertStatus(422);
    expect((int) DB::table('estoque_series')->where('id', $delaPeca)->value('job_sheet_id'))->toBe($dela);

    S::entrar($this, ['job_sheet.edit']); // outro técnico, que só vê as OS dele
    snoBipar($this, $os, 'B1')->assertStatus(422);
    S::entrar($this, ['purchase.view', 'purchase.update']);
    snoBipar($this, $os, 'B1')->assertNotFound();
    expect(snoPeca('B1')->job_sheet_id)->toBeNull();
});
