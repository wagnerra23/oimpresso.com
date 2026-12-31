<?php

declare(strict_types=1);

use App\Services\Loja\PedidosDaLoja;
use App\Services\Loja\RegrasDaLoja;
use App\Services\Suprimentos\Assuntos\EsperaDoTamanho;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;
use Tests\Support\VendaPelaTela as V;

/**
 * Quem espera o tamanho (US-ESTOQUE-090, UC-SUPRI-252 a 255). Empresa 98, vizinha 99 (ADR 0358).
 *
 * CONTA À MÃO: três esperam o M, de 120,00. Chegam 5: 3 ficam guardadas e 2 livres. As três compram: 360,00 de venda recuperada.
 *
 * @covers-us US-ESTOQUE-090
 */
uses(DatabaseTransactions::class);

const ETM_ONDE = 'vendas/espera';

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    config(['sells.consignacao.ligada' => false]);
    V::preparar($this, [...V::PODE, 'access_default_selling_price']);
    $this->peca = CaixaDaLoja::peca(S::BIZ, ['M'], 120.0, [$this->loja => 0.0]);
    app(RegrasDaLoja::class)->definir(S::BIZ, 'reserva_com_sinal', true);
    Painel::ligar(EsperaDoTamanho::REGRA);
});

/** Anota as pessoas na ordem dada. @return list<int> os registros da fila */
function etmAnotar(object $t, string ...$nomes): array
{
    return array_map(function (string $nome) use ($t) {
        Painel::gravar($t, ETM_ONDE, ['cliente' => V::cliente($nome), 'produto' => $t->peca->variationId(), 'local' => $t->loja, 'quantidade' => 1])->assertOk();

        return (int) DB::table('loja_espera_tamanho')->where('business_id', S::BIZ)->max('id');
    }, $nomes);
}

function etmChegam(object $t, int $qtd): void
{
    S::comprar($t, $t->loja, S::fornecedor(), [S::item($t->peca, (string) $qtd)], (string) ($qtd * 10));
}

/** @param list<int> $ids @return list<string> a situação de cada um, na ordem da fila */
function etmSituacoes(object $t, array $ids): array
{
    $l = Painel::linhas($t, ETM_ONDE);

    return array_map(fn (int $id) => $l[$id]['situacao'][0], $ids);
}

/** @return array<string, mixed> os números do topo */
function etmNumeros(object $t): array
{
    return array_column(Painel::pagina($t, ETM_ONDE)['numeros'], 'valor', 'rotulo');
}

it('UC-SUPRI-252 · três esperam o M, chegam 5: 3 guardadas, 2 livres, e a venda recuperada é de 360,00', function () {
    $fila = etmAnotar($this, 'Ana Fictícia', 'Bia Fictícia', 'Caio Fictício');
    expect(etmSituacoes($this, $fila))->toBe(['Esperando', 'Esperando', 'Esperando']);
    Painel::agir($this, ETM_ONDE, $fila[0], 'guardar')->assertStatus(422);

    etmChegam($this, 5);
    $linhas = Painel::linhas($this, ETM_ONDE);
    expect(etmSituacoes($this, $fila))->toBe(['Chegou, avisar', 'Chegou, avisar', 'Chegou, avisar'])->and((float) $linhas[$fila[0]]['livre'])->toBe(2.0)
        ->and($linhas[$fila[0]]['conversa'][0])->toBe('48900000000')->and($linhas[$fila[0]]['conversa'][1])->toStartWith('Oi, Ana!')->toContain('chegou');

    foreach ($fila as $id) {
        Painel::agir($this, ETM_ONDE, $id, 'guardar')->assertOk();
        Painel::agir($this, ETM_ONDE, $id, 'guardar')->assertStatus(422); // clique duplo não guarda duas
    }
    // Dois caminhos: o saldo de venda da loja e as peças que as reservas seguram. 5 − 3 = 2.
    $reservas = DB::table('loja_espera_tamanho')->whereIn('id', $fila)->pluck('remessa_id')->all();
    expect(S::saldo($this->peca, $this->loja))->toBe(2.0)->and((float) DB::table('consignacao_remessa_itens')->whereIn('remessa_id', $reservas)->sum('quantidade'))->toBe(3.0)
        ->and((float) etmNumeros($this)['Peças guardadas'])->toBe(3.0)->and(etmSituacoes($this, $fila))->toBe(['Guardada', 'Guardada', 'Guardada']);

    foreach ($reservas as $r) {
        app(PedidosDaLoja::class)->concluir(S::BIZ, (int) $r, 'pix', null, null, (int) $this->quem->id);
    }
    expect((float) etmNumeros($this)['Venda recuperada'])->toBe(360.0)->and(S::saldo($this->peca, $this->loja))->toBe(2.0)
        ->and((float) DB::table('transactions')->whereIn('id', DB::table('loja_pedidos')->whereIn('remessa_id', $reservas)->pluck('venda_id'))->sum('final_total'))->toBe(360.0);
    // Só o desenho da tela no próprio servidor (SSR do Inertia); nenhuma mensagem sai para o cliente.
    expect(Http::recorded()->map(fn (array $par) => $par[0]->url())->reject(fn (string $u) => str_starts_with($u, 'http://127.0.0.1:13714/'))->values()->all())->toBe([]);
});

it('UC-SUPRI-253 · chega 1 para dois: só o primeiro da fila; passou o prazo, a peça volta e vai para o próximo', function () {
    $fila = etmAnotar($this, 'Ana Fictícia', 'Bia Fictícia');
    etmChegam($this, 1);
    expect(etmSituacoes($this, $fila))->toBe(['Chegou, avisar', 'Esperando']);
    Painel::agir($this, ETM_ONDE, $fila[1], 'guardar')->assertStatus(422);
    Painel::agir($this, ETM_ONDE, $fila[1], 'avisei')->assertStatus(422);

    Painel::agir($this, ETM_ONDE, $fila[0], 'guardar')->assertOk();
    expect(S::saldo($this->peca, $this->loja))->toBe(0.0);
    Painel::agir($this, ETM_ONDE, $fila[0], 'tirar')->assertStatus(422); // a reserva se cancela na tela dela
    $reserva = (int) DB::table('loja_espera_tamanho')->where('id', $fila[0])->value('remessa_id');
    DB::table('consignacao_remessas')->where('id', $reserva)->update(['devolver_ate' => now()->subDay()->toDateString()]);
    app(PedidosDaLoja::class)->vencer(S::BIZ);
    app(PedidosDaLoja::class)->vencer(S::BIZ); // a peça volta uma vez só
    expect(S::saldo($this->peca, $this->loja))->toBe(1.0)->and(etmSituacoes($this, $fila))->toBe(['Passou o prazo', 'Chegou, avisar']);
});

it('UC-SUPRI-254 · sem a reserva ligada, "Avisei" conta 3 dias e depois a vez passa', function () {
    app(RegrasDaLoja::class)->definir(S::BIZ, 'reserva_com_sinal', null);
    $fila = etmAnotar($this, 'Ana Fictícia', 'Bia Fictícia');
    etmChegam($this, 1);
    expect(Painel::linhas($this, ETM_ONDE)[$fila[0]]['acoes'])->toBe(['avisei', 'tirar']);
    Painel::agir($this, ETM_ONDE, $fila[0], 'guardar')->assertStatus(422);
    Painel::agir($this, ETM_ONDE, $fila[0], 'avisei')->assertOk();
    expect(etmSituacoes($this, $fila))->toBe(['Avisada', 'Esperando'])->and(S::saldo($this->peca, $this->loja))->toBe(1.0);

    DB::table('loja_espera_tamanho')->where('id', $fila[0])->update(['avisado_em' => now()->subDays(4)]);
    expect(etmSituacoes($this, $fila))->toBe(['Passou o prazo', 'Chegou, avisar']);
    Painel::agir($this, ETM_ONDE, $fila[1], 'tirar')->assertOk();
    expect(Painel::linhas($this, ETM_ONDE))->not->toHaveKey($fila[1]);
});

it('UC-SUPRI-255 · repetido, de outra empresa, de outra loja e sem permissão não grava; desligada, a tela não existe', function () {
    $ana = V::cliente('Ana Fictícia');
    $pedido = ['cliente' => $ana, 'produto' => $this->peca->variationId(), 'local' => $this->loja, 'quantidade' => 1];
    Painel::gravar($this, ETM_ONDE, $pedido)->assertOk();
    Painel::gravar($this, ETM_ONDE, $pedido)->assertStatus(422);
    Painel::gravar($this, ETM_ONDE, ['cliente' => V::cliente('Cliente da vizinha', S::VIZINHA)] + $pedido)->assertStatus(422);
    Painel::gravar($this, ETM_ONDE, ['local' => S::local(S::VIZINHA)] + $pedido)->assertStatus(422);
    Painel::gravar($this, ETM_ONDE, ['produto' => EstoqueFixture::singleProduct(S::VIZINHA)->variationId()] + $pedido)->assertStatus(422);
    Painel::gravar($this, ETM_ONDE, ['produto' => EstoqueFixture::singleProduct(S::BIZ, false)->variationId()] + $pedido)->assertStatus(422); // não controla estoque
    $alheia = (int) DB::table('loja_espera_tamanho')->insertGetId(['business_id' => S::VIZINHA, 'location_id' => S::local(S::VIZINHA), 'contact_id' => V::cliente('Outra da vizinha', S::VIZINHA),
        'variation_id' => EstoqueFixture::singleProduct(S::VIZINHA)->variationId(), 'quantidade' => 1, 'created_by' => EstoqueFixture::userId(S::VIZINHA), 'created_at' => now()]);
    Painel::agir($this, ETM_ONDE, $alheia, 'tirar')->assertStatus(422);
    expect(DB::table('loja_espera_tamanho')->where('business_id', S::BIZ)->count())->toBe(1)->and(array_keys(Painel::linhas($this, ETM_ONDE)))->not->toContain($alheia)
        ->and(DB::table('loja_espera_tamanho')->where('id', $alheia)->value('encerrado_em'))->toBeNull();

    // Quem cuida de outra loja não vê nem mexe.
    $minha = (int) DB::table('loja_espera_tamanho')->where('business_id', S::BIZ)->value('id');
    S::entrar($this, V::PODE, [S::local()]);
    expect(Painel::linhas($this, ETM_ONDE))->toBe([]);
    Painel::agir($this, ETM_ONDE, $minha, 'tirar')->assertStatus(422);
    S::entrar($this, ['purchase.view', 'purchase.update']);
    Painel::agir($this, ETM_ONDE, $minha, 'tirar')->assertNotFound();

    S::entrar($this, V::PODE);
    app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->definir(S::BIZ, EsperaDoTamanho::REGRA, null);
    $this->get('/suprimentos/'.ETM_ONDE)->assertNotFound();
    Painel::gravar($this, ETM_ONDE, $pedido)->assertNotFound();
});
