<?php

declare(strict_types=1);
// Cobre UC-VLOJ-569 a 571 (caso G19: contagem de pessoas e conversão por hora).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;
use Tests\Support\TokenPassport;
use Tests\Support\VendaDaLoja;

/**
 * CONTA À MÃO, dia 23/12: às 10h entraram 20 e houve 4 vendas (20%); às 11h, 30 e 3 (10%). Total 7 de 50 = 14%.
 * Às 15h houve 1 venda sem contagem: fica fora, e a tela diz. O pedido do site das 10h não entrou pela porta.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->travelTo('2026-12-24 12:30:00');
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    app(RegrasDaLoja::class)->definir($this->biz, 'entradas_na_loja', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-ENT-'.uniqid());
    $this->outra = EstoqueFixture::locationId($this->biz, '-ENT-O-'.uniqid());
    $this->gerente = Lojas::daLoja($this->usuarioComPermissoes(['sell.create'], $this->empresa), [$this->loja]);
    Lojas::entrar($this, $this->gerente);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->vender = function (int $n, string $hora, array $mais = [], ?int $loja = null): void {
        for ($i = 0; $i < $n; $i++) {
            VendaDaLoja::criar($this->biz, $loja ?? $this->loja, "2026-12-23 {$hora}:0{$i}:00", [[$this->v ??= (int) CaixaDaLoja::peca($this->biz, ['U'], 80, [])->variations[0]['variation_id'], 1, 100]], $this->cliente, $mais);
        }
    };
    $this->ver = function (): array {
        $p = [];
        $this->get("/loja/entradas?loja={$this->loja}&de=2026-12-23&ate=2026-12-23&dia=2026-12-23")->assertOk()->assertInertia(function ($x) use (&$p) {
            $p = $x->component('Loja/Entradas/Index')->toArray()['props'];
        });

        return $p;
    };
    $this->arquivo = fn (string $t) => $this->post('/loja/entradas/importar', ['loja' => $this->loja, 'arquivo' => UploadedFile::fake()->createWithContent('contador.csv', $t)], ['Accept' => 'application/json']);
});

it('UC-VLOJ-569 · digita as entradas por hora e vê a conversão de cada hora; venda sem contagem e pedido do site ficam fora', function () {
    ($this->vender)(4, '10');
    ($this->vender)(3, '11');
    ($this->vender)(1, '15');
    ($this->vender)(1, '10', ['woocommerce_order_id' => 991]);
    ($this->vender)(2, '10', ['status' => 'draft']);
    $this->postJson('/loja/entradas', ['loja' => $this->loja, 'dia' => '2026-12-23', 'horas' => [['hora' => 10, 'entradas' => 99], ['hora' => 12, 'entradas' => 5]]])->assertOk();
    // Gravar de novo troca o número; vazio apaga a hora.
    $this->postJson('/loja/entradas', ['loja' => $this->loja, 'dia' => '2026-12-23', 'horas' => [['hora' => 10, 'entradas' => 20], ['hora' => 11, 'entradas' => 30], ['hora' => 12, 'entradas' => null]]])->assertOk();
    $p = ($this->ver)()['painel'];
    expect(array_map(fn (array $h) => [$h['hora'], $h['entradas'], $h['vendas'], (float) $h['conversao'], (float) $h['valor']], $p['horas']))->toBe([[10, 20, 4, 20.0, 400.0], [11, 30, 3, 10.0, 300.0]])
        ->and([$p['total']['entradas'], $p['total']['vendas'], (float) $p['total']['conversao'], $p['vendas_sem_contagem']])->toBe([50, 7, 14.0, 1]);
    $this->postJson('/loja/entradas', ['loja' => $this->loja, 'dia' => '2026-12-25', 'horas' => [['hora' => 10, 'entradas' => 1]]])->assertStatus(422); // dia que não chegou
});

it('UC-VLOJ-570 · o arquivo do contador soma os quartos de hora, e enviado de novo não dobra', function () {
    $csv = "Contador porta 1;;\nData;Hora;Entradas\n23/12/2026;10:00;5\n23/12/2026;10:15;15\n23/12/2026;11:00;30\n23/12/2026;xx;9\n";
    ($this->arquivo)($csv)->assertOk()->assertExactJson(['horas' => 2, 'pessoas' => 50, 'recusadas' => 1]);
    ($this->arquivo)($csv)->assertOk();
    expect(DB::table('loja_entradas')->where('location_id', $this->loja)->orderBy('hora')->pluck('entradas', 'hora')->all())->toBe([10 => 20, 11 => 30]);
    ($this->arquivo)("data_hora,visitantes\n2026-12-23 14:05,3\n")->assertOk()->assertJsonPath('pessoas', 3); // data e hora juntas
    ($this->arquivo)("a;b\n1;2\n")->assertStatus(422);
});

it('UC-VLOJ-571 · [T0] o contador manda pela API com o token da empresa; loja de fora é recusada, e a chave desligada responde 404', function () {
    $token = TokenPassport::emitir($this->gerente);
    $corpo = ['location_id' => $this->loja, 'leituras' => [['quando' => '2026-12-23 10:00', 'entradas' => 8], ['quando' => '2026-12-23 10:30', 'entradas' => 12]]];
    $mandar = fn (array $c, ?string $t = null) => TokenPassport::json($this, $t ?? $token, 'POST', '/connector/api/entradas-na-loja', $c);
    $mandar($corpo)->assertOk()->assertExactJson(['horas' => 1]);
    $mandar($corpo)->assertOk(); // reenvio do contador
    expect(DB::table('loja_entradas')->where('location_id', $this->loja)->get(['entradas', 'origem', 'business_id'])->map(fn ($l) => (array) $l)->all())->toBe([['entradas' => 20, 'origem' => 'contador', 'business_id' => $this->biz]]);
    $mandar(['location_id' => $this->outra] + $corpo)->assertStatus(422);
    $mandar(['leituras' => [['quando' => '2026-12-26 10:00', 'entradas' => 1]]] + $corpo)->assertStatus(422);

    $vizinha = $this->seededSupportClientTenant();
    $daVizinha = $this->usuarioComPermissoes(['sell.create', 'access_all_locations'], $vizinha);
    $mandar($corpo, TokenPassport::emitir($daVizinha))->assertNotFound(); // chave dela desligada
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'entradas_na_loja', true);
    $mandar($corpo, TokenPassport::emitir($daVizinha))->assertStatus(422);

    app('auth')->forgetGuards();
    Lojas::entrar($this, $this->gerente);
    $this->postJson('/loja/entradas', ['loja' => $this->outra, 'dia' => '2026-12-23', 'horas' => [['hora' => 10, 'entradas' => 1]]])->assertStatus(422);
    app(RegrasDaLoja::class)->definir($this->biz, 'entradas_na_loja', false);
    $this->get('/loja/entradas')->assertNotFound();
});
