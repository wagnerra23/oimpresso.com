<?php

declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\FluxoRealizadoService;

/**
 * US-FIN-098 — Relatórios e Impostos: recebimento estornado não conta, período comprido soma inteiro,
 * a planilha abre em português, e a guia do DAS nasce uma vez e só é guia o que é guia.
 *
 * Tudo pelas rotas da tela. Empresa 98 (própria) e 99 (vizinha), fictícias; relógio parado em 20/03/2031.
 *
 * @covers-us US-FIN-098
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer MySQL (schema fin_*).');
    }
    Http::fake();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    Carbon::setTestNow('2031-03-20 10:00:00');
    CarbonImmutable::setTestNow('2031-03-20 10:00:00');
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    $this->eu = $this->usuarioComPermissoes(['financeiro.relatorios.view', 'financeiro.dashboard.view'], $this->seededTenant());
    $this->actingAs($this->eu);
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

function rsgTitulo(object $t, string $tipo, float $valor, string $vence, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + ['business_id' => $t->biz, 'numero' => 'RSG-'.substr(uniqid(), -8),
        'tipo' => $tipo, 'status' => 'aberto', 'cliente_descricao' => 'RSG', 'valor_total' => $valor, 'valor_aberto' => $valor,
        'emissao' => $vence, 'vencimento' => $vence, 'competencia_mes' => substr($vence, 0, 7), 'origem' => 'manual',
        'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function rsgBaixa(object $t, int $titulo, float $valor, string $dia, ?int $estornoDe = null): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId(['business_id' => $t->biz, 'titulo_id' => $titulo, 'valor_baixa' => $valor,
        'data_baixa' => $dia, 'meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid(), 'estorno_de_id' => $estornoDe,
        'created_by' => $t->eu->id, 'created_at' => now()]);
}

/** Props adiadas: o 2º pedido que o navegador faz. */
function rsgProps(object $t, string $url, string $tela, array $props): array
{
    $manifesto = public_path('build-inertia/manifest.json');
    $r = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
        'X-Inertia-Partial-Data' => implode(',', $props), 'X-Inertia-Partial-Component' => $tela])->get($url)->assertOk();
    $t->flushHeaders();

    return $r->json('props');
}

function rsgGuias(object $t): \Illuminate\Support\Collection
{
    return DB::table('fin_titulos')->where('business_id', $t->biz)->where('metadata->guia', 'das-2031-03')->orderBy('id')->get();
}

it('US-FIN-098 · recebimento e pagamento estornados saem dos Relatórios e da base do DAS', function () {
    // Vale: recebeu 300,00 e pagou 40,00. Estornados: recebeu 1.000,00 e pagou 500,00. DAS: 6% de 300,00 = 18,00.
    rsgBaixa($this, rsgTitulo($this, 'receber', 300, '2031-03-05'), 300, '2031-03-05');
    rsgBaixa($this, rsgTitulo($this, 'pagar', 40, '2031-03-05'), 40, '2031-03-05');
    foreach (['receber' => 1000, 'pagar' => 500] as $tipo => $valor) {
        $titulo = rsgTitulo($this, $tipo, $valor, '2031-03-05');
        rsgBaixa($this, $titulo, -$valor, '2031-03-06', rsgBaixa($this, $titulo, $valor, '2031-03-05'));
    }

    $r = rsgProps($this, '/financeiro/relatorios?data_de=2031-03-01&data_ate=2031-03-31', 'Financeiro/Relatorios/Index', ['resumo', 'fluxo']);
    $i = rsgProps($this, '/financeiro/impostos', 'Financeiro/Impostos/Index', ['receita_recebida', 'guias']);

    expect($r['resumo']['recebido_periodo'])->toEqual(['valor' => 300, 'qtd' => 1])
        ->and($r['resumo']['pago_periodo'])->toEqual(['valor' => 40, 'qtd' => 1])
        ->and($r['fluxo']['totais']['realizado_receber'])->toEqual(300)
        ->and($r['fluxo']['totais']['realizado_pagar'])->toEqual(40)
        ->and($i['receita_recebida'])->toEqual(300)
        ->and($i['guias'][0]['valor'])->toEqual(18)
        // Segundo caminho: o fluxo realizado, que já tirava o estornado por conta própria.
        ->and(app(FluxoRealizadoService::class)->realizadoNoPeriodo($this->biz, '2031-03-01', '2031-03-31', 'receber')['principal'])->toEqual(300);
});

it('US-FIN-098 · período de dois anos soma os dois anos, e cada semana aparece', function () {
    foreach (['2031-02-10', '2032-11-10'] as $dia) {
        rsgTitulo($this, 'receber', 100, $dia);
    }
    $f = rsgProps($this, '/financeiro/relatorios?data_de=2031-01-01&data_ate=2032-12-31', 'Financeiro/Relatorios/Index', ['fluxo', 'filters']);

    // 100,00 + 100,00; somar as semanas dá o mesmo total. 01/01/2031 a 31/12/2032 toca 105 semanas.
    expect($f['fluxo']['totais']['projetado_receber'])->toEqual(200)
        ->and(collect($f['fluxo']['semanas'])->sum('projetado_receber'))->toEqual(200)
        ->and($f['fluxo']['semanas'])->toHaveCount(105)
        ->and(collect($f['fluxo']['semanas'])->pluck('semana_label')->unique())->toHaveCount(105);

    // Além do limite de dez anos, o filtro devolvido diz o período que foi somado.
    $longo = rsgProps($this, '/financeiro/relatorios?data_de=1990-01-01&data_ate=2032-12-31', 'Financeiro/Relatorios/Index', ['fluxo', 'filters']);
    expect($longo['filters'])->toBe(['data_de' => '2022-12-31', 'data_ate' => '2032-12-31'])
        ->and($longo['fluxo']['totais']['projetado_receber'])->toEqual(200);
});

it('US-FIN-098 · a planilha dos Relatórios sai com vírgula decimal e uma coluna por campo', function () {
    // 0,10 + 0,20 + 1.234,50 = 1.234,80 a receber; 7,25 a pagar.
    foreach ([0.1, 0.2, 1234.5] as $v) {
        rsgTitulo($this, 'receber', $v, '2031-03-05');
    }
    rsgTitulo($this, 'pagar', 7.25, '2031-03-05');
    $csv = $this->get('/financeiro/relatorios/export-csv?tipo=fluxo&data_de=2031-03-01&data_ate=2031-03-31')->streamedContent();
    $linhas = array_map(fn (string $l) => str_getcsv($l, ';', '"', '\\'), explode("\n", trim($csv)));

    expect(end($linhas))->toBe(['TOTAL', '1234,80', '7,25', '0,00', '0,00'])
        ->and(collect($linhas)->firstWhere(0, '2031-03-03'))->toBe(['2031-03-03', '1234,80', '7,25', '0,00', '0,00']);

    $resumo = $this->get('/financeiro/relatorios/export-csv?tipo=resumo&data_de=2031-03-01&data_ate=2031-03-31')->streamedContent();
    expect($resumo)->toContain('"A receber (aberto)";3;1234,80')->toContain('"Saldo em aberto";;1227,55');
});

it('US-FIN-098 · lançar o DAS duas vezes deixa uma guia; cancelada, pode lançar de novo', function () {
    rsgBaixa($this, rsgTitulo($this, 'receber', 1000, '2031-03-05'), 1000, '2031-03-05');
    $lancar = fn () => $this->post('/financeiro/impostos/lancar', ['competencia' => '2031-03'])->assertRedirect();

    $lancar();
    $lancar();
    $guia = rsgGuias($this)->sole();
    expect((float) $guia->valor_total)->toBe(60.0) // 6% de 1.000,00
        ->and(session('success'))->toContain('já lançada como '.$guia->numero)
        // A guia segue aceitando pagamento em partes, como antes.
        ->and(Titulo::withoutGlobalScopes()->findOrFail($guia->id)->bloqueioDeBaixaParcial())->toBeNull();

    DB::table('fin_titulos')->where('id', $guia->id)->update(['status' => 'cancelado']);
    $lancar();
    $lancar();
    expect(rsgGuias($this)->pluck('status')->all())->toBe(['cancelado', 'aberto']);
});

it('US-FIN-098 · só guia de imposto entra em "A recolher"', function () {
    $aRecolher = fn (): float => (float) rsgProps($this, '/financeiro/impostos', 'Financeiro/Impostos/Index', ['kpis'])['kpis']['a_recolher']['valor'];
    $antes = $aRecolher();

    foreach (['Distribuidora de Bebidas Sul', 'CASA DAS TINTAS', 'Das Neves Papelaria', 'Compra das peças', 'Passinss Ltda'] as $nome) {
        rsgTitulo($this, 'pagar', 5000, '2031-03-25', ['cliente_descricao' => $nome]);
    }
    expect($aRecolher())->toBe($antes);

    // Guias: 1 + 2 + 4 + 8 + 16 + 32 + 64 = 127,00. Cada valor é único, então o total diz qual faltou.
    foreach (['DAS', 'Guia do DAS 02/2031', 'DAS - Simples', 'FGTS fevereiro', 'DCTFWeb', 'inss patronal', 'SIMPLES NACIONAL'] as $i => $nome) {
        rsgTitulo($this, 'pagar', 2 ** $i, '2031-03-25', ['cliente_descricao' => $nome]);
    }
    rsgTitulo($this, 'pagar', 128, '2031-03-25', ['cliente_descricao' => 'Imposto de fevereiro', 'metadata' => json_encode(['guia' => 'das-2031-02'])]);
    rsgTitulo((object) ['biz' => $this->vizinha, 'eu' => $this->eu], 'pagar', 9999, '2031-03-25', ['cliente_descricao' => 'DAS']);
    expect($aRecolher())->toBe($antes + 255.0);
});
