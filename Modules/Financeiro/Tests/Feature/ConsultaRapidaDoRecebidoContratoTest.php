<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use App\Services\Acesso\Alcance;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\Recursos\ContasDaLoja;
use Modules\Financeiro\Services\Recursos\MesDoRecebido;
use Modules\Financeiro\Services\Recursos\SoDinheiro;
use Tests\Support\CenarioDoDinheiro;

/**
 * UC-FUNI-50 — Recebido e Pago mais rápidos, com o mesmo número. Três caminhos têm que dar igual: a tela, a consulta de
 * antes (guardada aqui) e a soma em PHP, linha a linha. Empresa 98, fictícia; a vizinha é a 99.
 *
 * @covers-us US-FIN-102
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

const CRR_DE = '2031-04-01';
const CRR_ATE = '2031-04-30';

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->viz = (int) $this->seededSupportClientTenant()->id;
});
afterEach(fn () => $this->travelBack());

/** Uma baixa; `$de` é a baixa que ela desfaz. */
function crrBaixa(object $t, int $titulo, float $v, array $extra = [], ?int $de = null): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId($extra + ['business_id' => $t->biz, 'titulo_id' => $titulo, 'valor_baixa' => $v, 'juros' => 0, 'multa' => 0,
        'desconto' => 0, 'data_baixa' => '2031-04-12', 'meio_pagamento' => 'pix', 'idempotency_key' => uniqid('crr', true), 'estorno_de_id' => $de, 'created_by' => $t->eu->id, 'created_at' => now()]);
}

/**
 * Cada situação × vence dentro ou fora do período × viva ou excluída × a receber ou a pagar, com baixa comum (com juros, multa
 * e desconto), baixa paga em outro mês, baixa desfeita, perda e compensação. Com `$guardadas`, a mesma grade se repete com a
 * baixa contando num vencimento que não é o de hoje. Cada valor é único: trocar uma linha por outra muda a soma.
 */
function crrGrade(object $t, bool $guardadas): void
{
    $n = $conta = 0;
    foreach (['receber', 'pagar'] as $tipo) {
        foreach (['aberto', 'parcial', 'quitado', 'cancelado'] as $status) {
            foreach (['2031-04-01', '2031-04-30', '2031-03-31', '2031-05-01'] as $venc) {
                foreach ([null, now()] as $excluida) {
                    foreach ($guardadas ? [null, '2031-04-20', '2031-05-20'] : [null] as $vencia) {
                        $v = function () use (&$n): float {
                            return 1 + (++$n) * 0.37;
                        };
                        $conta++;
                        $id = rfTitulo($t, $tipo, 9000, ['status' => $status, 'vencimento' => $venc, 'deleted_at' => $excluida, 'emissao' => $conta % 5 ? '2031-04-02' : '2031-03-02', 'competencia_mes' => $conta % 7 ? '2031-04' : '2031-03']);
                        $a = crrBaixa($t, $id, $v(), ['juros' => 0.11, 'multa' => 0.07, 'desconto' => 0.05]);
                        crrBaixa($t, $id, $v(), ['data_baixa' => '2031-03-12']); // nas contas guardadas, esta segue o vencimento de hoje
                        $valor = $v();
                        crrBaixa($t, $id, -$valor, [], crrBaixa($t, $id, $valor));
                        crrBaixa($t, $id, $v(), ['meio_pagamento' => 'perda']);
                        crrBaixa($t, $id, $v(), ['meio_pagamento' => 'compensacao']);
                        $vencia && DB::table('fin_titulos')->where('id', $id)->update(['metadata' => json_encode(['recebido_vencia' => [$a => $vencia]])]);
                    }
                }
            }
        }
    }
    // A vizinha tem conta igual, e nada dela pode entrar.
    $outra = (int) DB::table('fin_titulos')->insertGetId(['business_id' => $t->viz, 'numero' => 'CRR-'.uniqid(), 'tipo' => 'receber', 'status' => 'quitado', 'valor_total' => 7777, 'valor_aberto' => 0,
        'emissao' => '2031-04-01', 'vencimento' => '2031-04-10', 'competencia_mes' => '2031-04', 'origem' => 'manual', 'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $b = crrBaixa($t, $outra, 7777, ['business_id' => $t->viz]);
    DB::table('fin_titulos')->where('id', $outra)->update(['metadata' => json_encode(['recebido_vencia' => [$b => '2031-04-20']])]);
}

/** A consulta como era: uma subconsulta do título para cada condição. */
function crrAntiga(object $t, string $tipo, string $campo, array $mudaram, User $quem): array
{
    $periodo = fn ($q) => match ($campo) {
        'emissao' => $q->whereBetween('emissao', [CRR_DE, CRR_ATE]),
        'competencia' => $q->whereBetween('competencia_mes', [substr(CRR_DE, 0, 7), substr(CRR_ATE, 0, 7)]),
        default => $q->whereBetween('vencimento', [CRR_DE, CRR_ATE]),
    };
    $q = TituloBaixa::where('business_id', $t->biz)->whereHas('titulo', fn ($c) => app(ContasDaLoja::class)->limitar($c, $t->biz, $quem));
    SoDinheiro::recebidas(TituloBaixa::semEstornadas($q), $t->biz);
    $q->whereHas('titulo', fn ($c) => $c->where('tipo', $tipo)->where('status', '!=', 'cancelado'));
    if ($campo === 'pagamento') {
        $q->whereBetween('data_baixa', [CRR_DE, CRR_ATE]);
    } elseif ($mudaram === [] || $campo !== 'vencimento') {
        $q->whereHas('titulo', $periodo);
    } else {
        $dentro = array_keys(array_filter($mudaram, fn (string $d) => $d >= CRR_DE && $d <= CRR_ATE));
        $q->where(fn ($w) => $w->where(fn ($a) => $a->whereNotIn('fin_titulo_baixas.id', array_keys($mudaram))->whereHas('titulo', $periodo))
            ->orWhereIn('fin_titulo_baixas.id', $dentro));
    }
    $r = $q->selectRaw('COALESCE(SUM(valor_baixa + juros + multa - desconto), 0) AS total, COUNT(*) AS qtd')->toBase()->first();

    return [number_format((float) $r->total, 2, '.', ''), (int) $r->qtd];
}

/** A mesma regra sem banco nenhum decidindo: lê as linhas cruas e soma em PHP, em décimos de milésimo. */
function crrNaMao(object $t, string $tipo, string $campo, ?array $soEstas = null): array
{
    $contas = DB::table('fin_titulos')->where('business_id', $t->biz)->get()->keyBy('id');
    $baixas = DB::table('fin_titulo_baixas')->where('business_id', $t->biz)->get();
    $desfeitas = $baixas->pluck('estorno_de_id')->filter()->flip();
    $soma = $qtd = 0;
    foreach ($baixas as $b) {
        $c = $contas[$b->titulo_id];
        if ($c->deleted_at !== null || $c->tipo !== $tipo || $c->status === 'cancelado' || ($soEstas !== null && ! in_array((int) $c->id, $soEstas, true))
            || $b->estorno_de_id !== null || isset($desfeitas[$b->id]) || in_array($b->meio_pagamento, ['perda', 'desconto', 'vale'], true)) {
            continue;
        }
        $guardado = json_decode((string) $c->metadata, true)['recebido_vencia'][$b->id] ?? null;
        $dia = match ($campo) {
            'pagamento' => $b->data_baixa, 'emissao' => $c->emissao, 'competencia' => $c->competencia_mes.'-15', default => $guardado ?? $c->vencimento,
        };
        if ($dia < CRR_DE || $dia > CRR_ATE) {
            continue;
        }
        foreach (['valor_baixa' => 1, 'juros' => 1, 'multa' => 1, 'desconto' => -1] as $coluna => $sinal) {
            $soma += $sinal * (int) round((float) $b->{$coluna} * 10000);
        }
        $qtd++;
    }

    return [number_format($soma / 10000, 2, '.', ''), $qtd];
}

function crrTela(object $t, string $campo, ?User $quem = null): array
{
    $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $k = $t->como($quem)->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $v, 'X-Requested-With' => 'XMLHttpRequest'])
        ->get('/financeiro/unificado?data_campo='.$campo.'&data_inicio='.CRR_DE.'&data_fim='.CRR_ATE)->assertOk()->json('props.kpis');
    $t->flushHeaders();

    return array_map(fn (string $c) => [number_format((float) $k[$c]['valor'], 2, '.', ''), (int) $k[$c]['qtd']], ['receber' => 'recebido', 'pagar' => 'pago']);
}

it('UC-FUNI-50 · Recebido e Pago: a tela, a consulta de antes e a soma linha a linha dão o mesmo', function (bool $guardadas, string $campo) {
    crrGrade($this, $guardadas);
    $mudaram = MesDoRecebido::mudaram($this->biz);
    expect(count($mudaram))->toBe($guardadas ? 64 : 0); // a conta excluída não entra na relação
    $tela = crrTela($this, $campo);
    foreach (['receber', 'pagar'] as $tipo) {
        $naMao = crrNaMao($this, $tipo, $campo);
        expect($naMao[1])->toBeGreaterThan(10)
            ->and($tela[$tipo])->toBe($naMao)
            ->and(crrAntiga($this, $tipo, $campo, $mudaram, $this->eu))->toBe($naMao);
        fwrite(STDERR, sprintf("\n[UC-FUNI-50] %-11s %-7s guardadas=%s: tela %s/%d, antiga e PHP iguais", $campo, $tipo, $guardadas ? 'sim' : 'nao', ...$naMao));
    }
})->with(['ninguém mudou o prazo' => [false], 'com prazo mudado' => [true]])->with(['vencimento', 'pagamento', 'emissao', 'competencia']);

it('UC-FUNI-50 · quem só vê o próprio centro de custo continua somando só as contas dele', function (bool $guardadas) {
    crrGrade($this, $guardadas);
    $quem = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_pagar.view', 'access_all_locations'], $this->seededTenant());
    $centro = (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => $this->biz, 'codigo' => 'CRR', 'nome' => 'Centro CRR', 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    app(Alcance::class)->salvar($quem, [], [$centro]);
    $dele = DB::table('fin_titulos')->where('business_id', $this->biz)->pluck('id')->filter(fn ($id) => $id % 3 === 0)->map(fn ($id) => (int) $id)->values()->all();
    DB::table('fin_titulo_rateios')->insert(array_map(fn (int $id) => ['business_id' => $this->biz, 'titulo_id' => $id, 'centro_custo_id' => $centro, 'valor' => 1, 'percentual' => 100, 'created_at' => now(), 'updated_at' => now()], $dele));
    $tela = crrTela($this, 'vencimento', $quem->fresh());
    foreach (['receber', 'pagar'] as $tipo) {
        $naMao = crrNaMao($this, $tipo, 'vencimento', $dele);
        expect($naMao[1])->toBeGreaterThan(0)->toBeLessThan(crrNaMao($this, $tipo, 'vencimento')[1])
            ->and($tela[$tipo])->toBe($naMao)
            ->and(crrAntiga($this, $tipo, 'vencimento', MesDoRecebido::mudaram($this->biz), $quem->fresh()))->toBe($naMao);
    }
})->with(['ninguém mudou o prazo' => [false], 'com prazo mudado' => [true]]);

it('UC-FUNI-50 · a relação das que mudaram de prazo é a mesma, sem se enganar com o texto em outro campo', function () {
    $casos = [null, '{}', '{"outra": 1}', '{"nota": "recebido_vencia"}', '{"dentro": {"recebido_vencia": {"1": "2031-04-01"}}}', '{"recebido_vencia": null}', '{"recebido_vencia": {"900000001": "2031-04-20", "900000002": "2031-05-20"}}',
        json_encode(['nota' => 'ação "x" \\ é', 'recebido_vencia' => [900000003 => '2031-06-20']])];
    foreach ($casos as $m) {
        rfTitulo($this, 'receber', 10, ['metadata' => $m]);
    }
    $antes = Titulo::where('business_id', $this->biz)->whereNotNull('metadata->recebido_vencia')->pluck('metadata')->reduce(fn (array $tudo, $m) => $tudo + (array) ($m['recebido_vencia'] ?? []), []);
    $agora = MesDoRecebido::mudaram($this->biz);
    ksort($agora);
    ksort($antes);
    expect($agora)->toBe($antes)->toBe([900000001 => '2031-04-20', 900000002 => '2031-05-20', 900000003 => '2031-06-20']);
});

it('UC-FUNI-50 · tipo, situação e vencimento vão juntos, para o banco usar o índice', function (bool $guardadas) {
    crrGrade($this, $guardadas);
    $somas = $chaves = [];
    DB::listen(function ($q) use (&$somas, &$chaves): void {
        str_contains($q->sql, 'SUM(valor_baixa + juros + multa - desconto), 0)') && $somas[] = $q->sql;
        str_contains($q->sql, 'recebido_vencia') && $chaves[] = $q->sql;
    });
    crrTela($this, 'vencimento');
    expect(count($somas))->toBe(4)->and(count($chaves))->toBe(1); // recebido e pago, deste período e do anterior
    foreach ($somas as $sql) {
        expect($sql)->toMatch('/`tipo` = \? and `status` in \(\?, \?, \?\) and \(?\(?`vencimento` between \? and \?/');
        $guardadas || expect(substr_count($sql, 'from `fin_titulos`'))->toBe(1);
    }
    // O texto é procurado antes de abrir o JSON; na ordem contrária o ganho some.
    expect(strpos($chaves[0], 'INSTR(metadata'))->toBeLessThan((int) strpos($chaves[0], 'json_extract'));
    // "Não cancelado" foi escrito por extenso. Situação nova na tabela tem que ser decidida também lá.
    $c = collect(DB::select('SHOW COLUMNS FROM fin_titulos'))->keyBy('Field');
    expect($c['status']->Type)->toBe("enum('aberto','parcial','quitado','cancelado')")->and($c['status']->Null)->toBe('NO')->and($c['vencimento']->Null)->toBe('NO');
})->with(['ninguém mudou o prazo' => [false], 'com prazo mudado' => [true]]);
