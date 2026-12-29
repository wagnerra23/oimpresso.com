<?php

declare(strict_types=1);

use App\Tenancy\ContextoEmpresa;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Services\DreService;
use Modules\Financeiro\Services\RegrasDreDaEmpresa;
use Modules\Financeiro\Services\Simulacao\SimuladorRegrasDre;
use Tests\Support\EstoqueFixture;

/**
 * UC-DRE-11 · US-FIN-110 · ADR 0482 D9 — o ICMS-ST cobrado na venda não é receita, em toda empresa que não desligou a regra (ADR 0513).
 *
 * Conta à mão (tenant 98, mês 2099-08): venda a prazo de 1.132,00, sendo 1.000,00 de produtos e 132,00 de ST.
 *   desligada na empresa   → receita bruta 1.132,00 (como era antes da regra)
 *   padrão, ou religada    → receita bruta 1.000,00; o título continua 1.132,00, porque o cliente paga o ST
 *
 * A venda nasce pelo Eloquent, então o título vem do observer de verdade. Tudo em transação desfeita.
 *
 * @covers-us US-FIN-110
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

const IST_MES = '2099-08';

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasColumn('transactions', 'icms_st_valor')) {
        $this->markTestSkipped('Usa o schema MySQL do Financeiro e a coluna icms_st_valor.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    istSemEscolha($this->biz);
    istSemEscolha($this->outra);
});

/** Empresa que nunca escolheu, como todas as antigas: sem a chave das regras no common_settings. */
function istSemEscolha(int $biz): void
{
    $settings = json_decode((string) DB::table('business')->where('id', $biz)->value('common_settings'), true) ?: [];
    unset($settings[RegrasDreDaEmpresa::CHAVE]);
    DB::table('business')->where('id', $biz)->update(['common_settings' => $settings === [] ? null : json_encode($settings, JSON_UNESCAPED_UNICODE)]);
}

/** Venda final a prazo, com o ST já dentro do total, como o fechamento da venda grava. */
function istVenda(int $biz, float $total, float $st): Transaction
{
    return Transaction::create([
        'business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'contact_id' => null, 'invoice_no' => 'IST-'.Str::random(8),
        'transaction_date' => IST_MES.'-10 10:00:00', 'total_before_tax' => $total, 'final_total' => $total,
        'icms_st_valor' => $st, 'created_by' => EstoqueFixture::userId($biz),
    ]);
}

function istTitulo(Transaction $tx): object
{
    return DB::table('fin_titulos')->where('business_id', $tx->business_id)->where('origem', 'venda')
        ->where('origem_id', $tx->id)->whereNull('parcela_numero')->first();
}

function istDre(int $biz): array
{
    return app(ContextoEmpresa::class)->comEmpresa($biz, fn () => app(DreService::class)->montar($biz, 'mes', IST_MES));
}

/** Valor da linha da DRE pelo rótulo; null quando a linha não existe. */
function istLinha(array $dre, string $rotulo): ?float
{
    $l = collect($dre['linhas'])->firstWhere('label', $rotulo);

    return $l === null ? null : (float) $l['v'];
}

it('UC-DRE-11 · a empresa que nunca escolheu já tem o ST fora da receita, e a regra de venda paga segue desligada', function () {
    istVenda($this->biz, 1132, 132);

    expect(istLinha(istDre($this->biz), 'Receita operacional bruta'))->toBe(1000.0)
        ->and(RegrasDreDaEmpresa::ativa($this->biz, 'd9'))->toBeTrue()
        ->and(RegrasDreDaEmpresa::ativa($this->biz, 'd2'))->toBeFalse();

    // Mexer na outra regra não conta como escolha nesta.
    RegrasDreDaEmpresa::definir($this->biz, 'd2', false);
    expect(RegrasDreDaEmpresa::ativa($this->biz, 'd9'))->toBeTrue();
});

it('UC-DRE-11 · desligada na empresa, a DRE conta o ST; ligada, o ST sai da receita e o título não muda', function () {
    $tx = istVenda($this->biz, 1132, 132);
    RegrasDreDaEmpresa::definir($this->biz, 'd9', false);

    $antes = istDre($this->biz);
    expect(istLinha($antes, 'Receita operacional bruta'))->toBe(1132.0)
        ->and(istLinha($antes, DreService::ICMS_ST_NOME))->toBeNull();

    RegrasDreDaEmpresa::definir($this->biz, 'd9', true);
    $depois = istDre($this->biz);
    expect(istLinha($depois, 'Receita operacional bruta'))->toBe(1000.0)
        ->and(istLinha($depois, DreService::ICMS_ST_NOME))->toBe(-132.0)
        ->and(istLinha($depois, 'Receita líquida'))->toBe(1000.0)
        ->and(istLinha($depois, 'Resultado operacional'))->toBe(1000.0)
        ->and((float) istTitulo($tx)->valor_total)->toBe(1132.0)
        ->and((float) istTitulo($tx)->valor_aberto)->toBe(1132.0)
        ->and(array_column($depois['top_categorias_receita'], 'label'))->not->toContain(DreService::ICMS_ST_NOME);
});

it('UC-DRE-11 · venda em parcelas: o ST sai uma vez só, com o centavo certo', function () {
    RegrasDreDaEmpresa::definir($this->biz, 'd9', true);
    $pai = (array) istTitulo(istVenda($this->biz, 1132.01, 132.01));
    // 3 títulos vivos que somam a venda, como o plano de parcelas deixa.
    DB::table('fin_titulos')->where('id', $pai['id'])->update(['valor_total' => 377.33, 'valor_aberto' => 377.33]);
    foreach ([2 => 377.33, 3 => 377.35] as $n => $valor) {
        DB::table('fin_titulos')->insert(['numero' => 'IST-'.uniqid(), 'parcela_numero' => $n, 'parcela_total' => 3,
            'titulo_pai_id' => $pai['id'], 'valor_total' => $valor, 'valor_aberto' => $valor] + array_diff_key($pai, ['id' => 0]));
    }

    $dre = istDre($this->biz);
    expect(istLinha($dre, DreService::ICMS_ST_NOME))->toBe(-132.01)
        ->and(istLinha($dre, 'Receita operacional bruta'))->toBe(1000.0);
});

it('UC-DRE-11 · título cancelado ou conta fora da receita bruta não abate nada', function () {
    RegrasDreDaEmpresa::definir($this->biz, 'd9', true);
    $cancelado = istTitulo(istVenda($this->biz, 1132, 132));
    DB::table('fin_titulos')->where('id', $cancelado->id)->update(['status' => 'cancelado']);

    $fora = istTitulo(istVenda($this->biz, 565, 65));
    $conta = DB::table('fin_planos_conta')->insertGetId(['business_id' => $this->biz, 'codigo' => '3.1.01.'.substr(uniqid(), -6),
        'nome' => 'IST fora', 'tipo' => 'receita', 'nivel' => 4, 'natureza' => 'credito', 'aceita_lancamento' => true, 'protegido' => false,
        'ativo' => true, 'dre_linha' => 'fora', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_titulos')->where('id', $fora->id)->update(['plano_conta_id' => $conta]);

    $dre = istDre($this->biz);
    expect(istLinha($dre, DreService::ICMS_ST_NOME))->toBeNull()
        ->and(istLinha($dre, 'Receita operacional bruta'))->toBe(0.0);
});

it('UC-DRE-11 · Tier 0: a chave e o ST de uma empresa não chegam à outra', function () {
    istVenda($this->biz, 1132, 132);
    istVenda($this->outra, 5500, 500);
    RegrasDreDaEmpresa::definir($this->outra, 'd9', false);

    expect(istLinha(istDre($this->biz), 'Receita operacional bruta'))->toBe(1000.0)
        ->and(istLinha(istDre($this->outra), 'Receita operacional bruta'))->toBe(5500.0);
});

it('UC-DRE-11 · abrir a linha da receita soma o mesmo que a tela, e a simulação das outras regras confere', function () {
    istVenda($this->biz, 1132, 132);
    RegrasDreDaEmpresa::definir($this->biz, 'd9', true);

    [$itens, $mes] = app(ContextoEmpresa::class)->comEmpresa($this->biz, fn () => [
        app(DreService::class)->lancamentosDaLinha($this->biz, IST_MES, 'receita_bruta'),
        app(SimuladorRegrasDre::class)->simularMes($this->biz, IST_MES),
    ]);
    expect(array_sum(array_column($itens, 'centavos')))->toBe(100000)
        ->and($mes['hoje'])->toBe(1000.0)
        ->and($mes['confere'])->toBeTrue();
});

it('UC-DRE-11 · o comando mostra antes e depois sem gravar, liga com --apply e volta com --desligar', function () {
    istVenda($this->biz, 1132, 132);
    RegrasDreDaEmpresa::definir($this->biz, 'd9', false);
    RegrasDreDaEmpresa::definir($this->outra, 'd9', false);
    $rodar = fn (array $o) => Artisan::call('financeiro:aplicar-regra-d9', ['--business' => $this->biz] + $o);

    expect($rodar(['--de' => IST_MES]))->toBe(0);
    $saida = Artisan::output();
    foreach (['1.132,00', '1.000,00', '132,00'] as $valor) {
        $this->assertStringContainsString($valor, $saida, "a prévia não mostra {$valor}");
    }
    expect(RegrasDreDaEmpresa::ativa($this->biz, 'd9'))->toBeFalse();

    expect($rodar(['--de' => IST_MES, '--dry-run' => true, '--apply' => true]))->toBe(1)
        ->and($rodar(['--apply' => true]))->toBe(1)
        ->and(RegrasDreDaEmpresa::ativa($this->biz, 'd9'))->toBeFalse();

    expect($rodar(['--de' => IST_MES, '--apply' => true]))->toBe(0)
        ->and(RegrasDreDaEmpresa::ativa($this->biz, 'd9'))->toBeTrue()
        ->and(RegrasDreDaEmpresa::ativa($this->outra, 'd9'))->toBeFalse();

    expect($rodar(['--desligar' => true]))->toBe(0)
        ->and(RegrasDreDaEmpresa::ativa($this->biz, 'd9'))->toBeFalse()
        ->and(istLinha(istDre($this->biz), 'Receita operacional bruta'))->toBe(1132.0);
});

it('UC-DRE-11 · a prévia avisa do ST que a regra não alcança (venda sem título na receita)', function () {
    DB::table('fin_titulos')->where('id', istTitulo(istVenda($this->biz, 1132, 132))->id)->update(['status' => 'cancelado']);

    expect(Artisan::call('financeiro:aplicar-regra-d9', ['--business' => $this->biz, '--de' => IST_MES]))->toBe(0);
    $this->assertStringContainsString('A D9 não o alcança', Artisan::output());
});
