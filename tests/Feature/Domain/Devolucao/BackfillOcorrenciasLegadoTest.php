<?php

declare(strict_types=1);

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Domain\Devolucao\Services\BackfillOcorrenciasLegado;
use App\Scopes\ScopeByBusiness;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * ADR 0465, onda 1, passo 1 — backfill das devoluções antigas para ocorrências `legado`.
 *
 * O backfill SÓ INSERE em `devolucao_ocorrencias` e `devolucao_ocorrencia_itens`. Nenhum valor,
 * nenhuma quantidade devolvida e nenhum estoque pode mudar (REGRA MESTRE, memory/proibicoes.md).
 * Tenants: 98 (dono) × 99 (vítima). Nunca biz=4.
 *
 * CONTA À MÃO (independente do código; o banco tem de bater com ela):
 *
 *   tenant 98 · local L · estoque P = 10, Q = 7
 *   venda A (02/11): P 5 un × 10,00 · Q 2 un × 25,00
 *     devolução A (05/11): P 3 un, Q 1 un · desconto FIXO 5,00 · sem imposto
 *       antes do imposto = 3 × 10,00 + 1 × 25,00 = 55,00
 *       total            = 55,00 − 5,00           = 50,00
 *   venda B (03/11): P 4 un × 12,50
 *     devolução B (06/11): P 2 un · desconto 10 % · sem imposto
 *       antes do imposto = 2 × 12,50   = 25,00
 *       desconto         = 10 % × 25,00 =  2,50
 *       total            = 25,00 − 2,50 = 22,50
 *   venda C: P 1 un × 10,00, sem devolução (controle: não ganha ocorrência)
 *
 *   esperado em 98: 2 ocorrências, 3 itens
 *     DV-0001 → devolução A (a mais antiga): itens P 3 × 10,00 = 30,00 · Q 1 × 25,00 = 25,00
 *               total 50,00 · desconto 5,00 · antes do imposto 55,00
 *     DV-0002 → devolução B: item P 2 × 12,50 = 25,00 · total 22,50 · desconto 2,50
 *     Σ quantidade = 3 + 1 + 2 = 6 · Σ antes do imposto = 80,00 · Σ desconto = 7,50 · Σ total = 72,50
 *
 *   tenant 99 · venda V: R 3 un × 40,00 · devolução V: R 1 un, sem desconto → total 40,00
 *     esperado em 99 (só quando rodar para 99): 1 ocorrência DV-0001, 1 item
 *
 *   depois de gravar, NADA muda em: quantity_returned (A: 3 e 1 · B: 2 · C: 0 · V: 1),
 *   final_total (50,00 · 22,50 · 40,00), estoque (P 10 · Q 7 · R 9), pagamentos.
 *
 * Contagens são DELTAS contra o retrato tirado antes do fixture: a lane MySQL pode já ter
 * devoluções de outro teste no tenant 98.
 *
 * Não roda local (proibicoes.md: Pest só no CI). Lane: domain-pest.yml (MySQL, descobre a pasta).
 */
uses(DatabaseTransactions::class);

function bfoServico(): BackfillOcorrenciasLegado
{
    return app(BackfillOcorrenciasLegado::class);
}

/** Linha extra numa venda já criada pelo EstoqueFixture. */
function bfoLinha(int $vendaId, \Tests\Support\EstoqueProduto $p, float $qtd, float $preco): int
{
    return (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $vendaId,
        'product_id' => $p->productId,
        'variation_id' => $p->variations[0]['variation_id'],
        'quantity' => $qtd,
        'quantity_returned' => 0,
        'unit_price' => $preco,
        'unit_price_inc_tax' => $preco,
        'item_tax' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * Devolução antiga, gravada como o addSellReturn deixava: um sell_return por venda e o
 * quantity_returned acumulado nas linhas. Direto no banco: é o "dado que já existe".
 *
 * @param  array<int, float>  $devolvido  sell_line_id => quantidade devolvida
 */
function bfoDevolucao(int $bizId, int $locId, int $vendaId, string $data, array $devolvido, float $antes, ?string $descTipo, float $descValor, float $total): int
{
    foreach ($devolvido as $linhaId => $qtd) {
        DB::table('transaction_sell_lines')->where('id', $linhaId)->update(['quantity_returned' => $qtd]);
    }

    return (int) DB::table('transactions')->insertGetId([
        'business_id' => $bizId,
        'location_id' => $locId,
        'type' => 'sell_return',
        'status' => 'final',
        'payment_status' => 'due',
        'return_parent_id' => $vendaId,
        'invoice_no' => 'BFO-' . uniqid(),
        'transaction_date' => $data,
        'total_before_tax' => $antes,
        'tax_amount' => 0,
        'discount_type' => $descTipo,
        'discount_amount' => $descValor,
        'final_total' => $total,
        'created_by' => EstoqueFixture::userId($bizId),
        'essentials_duration' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/** Retrato de tudo que o backfill NÃO pode mexer (valor, quantidade devolvida, estoque, pagamentos). */
function bfoRetrato(object $t): array
{
    $tx = array_merge($t->vendas, $t->devolucoes);
    $linhas = $t->linhas;
    $produtos = [$t->p->productId, $t->q->productId, $t->r->productId];

    return [
        'transactions' => DB::table('transactions')->whereIn('id', $tx)->orderBy('id')
            ->get(['id', 'type', 'final_total', 'total_before_tax', 'tax_amount', 'discount_type', 'discount_amount', 'payment_status', 'status'])
            ->map(fn ($r) => (array) $r)->all(),
        'linhas' => DB::table('transaction_sell_lines')->whereIn('id', $linhas)->orderBy('id')
            ->get(['id', 'quantity', 'quantity_returned', 'unit_price_inc_tax'])
            ->map(fn ($r) => (array) $r)->all(),
        'vld' => DB::table('variation_location_details')->whereIn('product_id', $produtos)->orderBy('id')
            ->get(['id', 'product_id', 'location_id', 'qty_available'])
            ->map(fn ($r) => (array) $r)->all(),
        'pagamentos' => DB::table('transaction_payments')->whereIn('transaction_id', $tx)->count(),
        'n_transactions' => DB::table('transactions')->whereIn('business_id', [$t->bizId, $t->outroBizId])->count(),
        'n_sell_lines' => DB::table('transaction_sell_lines')->whereIn('transaction_id', $tx)->count(),
    ];
}

/**
 * Roda o comando de gravação para uma empresa. O código de saída tem de ser o da própria
 * conferência R2/R3 (0 = tudo bate). Não exige 0 fixo: a lane MySQL pode ter dado de outro teste
 * na empresa; o que este teste cria é conferido à parte, filtrado pelos ids dele.
 */
function bfoGravarPeloComando(int $bizId): void
{
    $saida = Artisan::call('devolucao:backfill-ocorrencias', ['--business' => $bizId]);
    expect($saida)->toBe(bfoServico()->verificar($bizId) === [] ? 0 : 1);
}

/** Ocorrências do backfill, sem o escopo de sessão (o teste confere o business_id à mão). */
function bfoOcorrencias(int $bizId)
{
    return DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $bizId);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente — roda na lane MySQL (domain-pest).');
    }
    foreach (['transactions', 'transaction_sell_lines', 'devolucao_ocorrencias', 'devolucao_ocorrencia_itens'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — roda na lane MySQL com as migrations.");
        }
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBizId = (int) $this->seededSupportClientTenant()->id;
    // PRÉ-CONDIÇÃO: duas empresas DISTINTAS (senão o isolamento é tautológico).
    expect($this->outroBizId)->not->toBe($this->bizId);

    // Retrato ANTES do fixture: o que já existia nas duas empresas.
    $this->base = bfoServico()->resumo($this->bizId);
    $this->baseOutro = bfoServico()->resumo($this->outroBizId);
    $this->baseOcorrencias = bfoOcorrencias($this->bizId)->count();
    $this->baseOcorrenciasOutro = bfoOcorrencias($this->outroBizId)->count();
    $this->baseSequencial = (int) bfoOcorrencias($this->bizId)->where('area', 'venda')->max('sequencial');

    // ── tenant 98 ──
    $this->loc = EstoqueFixture::locationId($this->bizId);
    $this->p = EstoqueFixture::singleProduct($this->bizId);
    $this->q = EstoqueFixture::singleProduct($this->bizId);
    EstoqueFixture::setStock($this->p, 0, $this->loc, 10.0);
    EstoqueFixture::setStock($this->q, 0, $this->loc, 7.0);

    $a = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 5.0, 10.00);
    $aQ = bfoLinha($a['transaction_id'], $this->q, 2.0, 25.00);
    $b = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 4.0, 12.50);
    $c = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 1.0, 10.00);

    // Datas no passado distante: a ordem DV-xxxx segue a data da devolução (A antes de B).
    $this->devA = bfoDevolucao($this->bizId, $this->loc, $a['transaction_id'], '2001-11-05 10:00:00',
        [$a['sell_line_id'] => 3.0, $aQ => 1.0], 55.00, 'fixed', 5.00, 50.00);
    $this->devB = bfoDevolucao($this->bizId, $this->loc, $b['transaction_id'], '2001-11-06 10:00:00',
        [$b['sell_line_id'] => 2.0], 25.00, 'percentage', 10.00, 22.50);

    // ── tenant 99 (vítima) ──
    $this->locOutro = EstoqueFixture::locationId($this->outroBizId);
    $this->r = EstoqueFixture::singleProduct($this->outroBizId);
    EstoqueFixture::setStock($this->r, 0, $this->locOutro, 9.0);
    $v = EstoqueFixture::saleWithLine($this->r, 0, $this->locOutro, 3.0, 40.00);
    $this->devV = bfoDevolucao($this->outroBizId, $this->locOutro, $v['transaction_id'], '2001-11-07 10:00:00',
        [$v['sell_line_id'] => 1.0], 40.00, null, 0.0, 40.00);

    $this->a = $a;
    $this->aQ = $aQ;
    $this->b = $b;
    $this->c = $c;
    $this->v = $v;
    $this->vendas = [$a['transaction_id'], $b['transaction_id'], $c['transaction_id'], $v['transaction_id']];
    $this->devolucoes = [$this->devA, $this->devB, $this->devV];
    $this->linhas = [$a['sell_line_id'], $aQ, $b['sell_line_id'], $c['sell_line_id'], $v['sell_line_id']];
});

it('[T0] o dry-run mostra a conta à mão por empresa e não grava nada', function () {
    $antes = bfoRetrato($this);

    $r = bfoServico()->resumo($this->bizId);

    // Delta contra o retrato anterior ao fixture = só o que este teste criou.
    expect($r['devolucoes'] - $this->base['devolucoes'])->toBe(2);
    expect($r['a_criar'] - $this->base['a_criar'])->toBe(2);
    expect($r['itens'] - $this->base['itens'])->toBe(3);
    expect(round($r['soma_quantidade'] - $this->base['soma_quantidade'], 4))->toBe(6.0);
    expect(round($r['soma_total_antes_imposto'] - $this->base['soma_total_antes_imposto'], 4))->toBe(80.0);
    expect(round($r['soma_imposto'] - $this->base['soma_imposto'], 4))->toBe(0.0);
    expect(round($r['soma_desconto'] - $this->base['soma_desconto'], 4))->toBe(7.5);
    expect(round($r['soma_total'] - $this->base['soma_total'], 4))->toBe(72.5);

    // A empresa 99 enxerga só a dela: 1 devolução de 40,00.
    $o = bfoServico()->resumo($this->outroBizId);
    expect($o['a_criar'] - $this->baseOutro['a_criar'])->toBe(1);
    expect(round($o['soma_total'] - $this->baseOutro['soma_total'], 4))->toBe(40.0);

    // O comando em dry-run termina bem e não grava.
    expect(Artisan::call('devolucao:backfill-ocorrencias', ['--dry-run' => true, '--business' => $this->bizId]))->toBe(0);

    expect(bfoOcorrencias($this->bizId)->count())->toBe($this->baseOcorrencias);
    expect(bfoOcorrencias($this->outroBizId)->count())->toBe($this->baseOcorrenciasOutro);
    expect(bfoRetrato($this))->toBe($antes);
});

it('[V0][E0] grava exatamente uma ocorrência por devolução, copia os totais e não muda valor nem estoque', function () {
    $antes = bfoRetrato($this);

    // ANTES — medido, não assumido (caminho do banco da dupla prova).
    expect(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe(10.0);
    expect(EstoqueFixture::currentStock($this->q, 0, $this->loc))->toBe(7.0);
    expect((float) DB::table('transactions')->where('id', $this->devA)->value('final_total'))->toBe(50.0);
    expect((float) DB::table('transactions')->where('id', $this->devB)->value('final_total'))->toBe(22.5);

    bfoGravarPeloComando($this->bizId);

    // Uma ocorrência por devolução — nem zero, nem duas.
    expect(bfoOcorrencias($this->bizId)->where('acumulador_transaction_id', $this->devA)->count())->toBe(1);
    expect(bfoOcorrencias($this->bizId)->where('acumulador_transaction_id', $this->devB)->count())->toBe(1);
    expect(bfoOcorrencias($this->bizId)->where('origem_transaction_id', $this->c['transaction_id'])->count())->toBe(0);
    expect(bfoOcorrencias($this->bizId)->count())->toBe($this->baseOcorrencias + $this->base['a_criar'] + 2);

    $ocA = bfoOcorrencias($this->bizId)->where('acumulador_transaction_id', $this->devA)->firstOrFail();
    $ocB = bfoOcorrencias($this->bizId)->where('acumulador_transaction_id', $this->devB)->firstOrFail();

    // Conta à mão × banco: totais COPIADOS do sell_return.
    $cabecalho = fn (DevolucaoOcorrencia $o) => [
        'origem' => (int) $o->origem_transaction_id,
        'area' => $o->area,
        'estado' => $o->estado,
        'canal' => $o->canal,
        'modo' => $o->modo,
        'antes' => (float) $o->total_antes_imposto,
        'imposto' => (float) $o->imposto,
        'desconto' => (float) $o->desconto_valor,
        'total' => (float) $o->total,
        'efetivada_em' => $o->efetivada_em?->format('Y-m-d H:i:s'),
        'cancelada_em' => $o->cancelada_em,
    ];
    expect($cabecalho($ocA))->toBe([
        'origem' => $this->a['transaction_id'], 'area' => 'venda', 'estado' => 'concluida', 'canal' => 'legado',
        'modo' => 'sem_nota', 'antes' => 55.0, 'imposto' => 0.0, 'desconto' => 5.0, 'total' => 50.0,
        'efetivada_em' => '2001-11-05 10:00:00', 'cancelada_em' => null,
    ]);
    expect($cabecalho($ocB))->toBe([
        'origem' => $this->b['transaction_id'], 'area' => 'venda', 'estado' => 'concluida', 'canal' => 'legado',
        'modo' => 'sem_nota', 'antes' => 25.0, 'imposto' => 0.0, 'desconto' => 2.5, 'total' => 22.5,
        'efetivada_em' => '2001-11-06 10:00:00', 'cancelada_em' => null,
    ]);
    // Numeração própria, depois da última da empresa e na ordem da data da devolução (A antes de B).
    expect($ocA->sequencial)->toBeGreaterThan($this->baseSequencial);
    expect($ocB->sequencial)->toBe($ocA->sequencial + 1);
    expect($ocA->numero)->toBe(sprintf('DV-%04d', $ocA->sequencial));
    expect($ocB->numero)->toBe(sprintf('DV-%04d', $ocB->sequencial));

    // Itens = linhas com quantity_returned > 0, na unidade base, com o preço da linha.
    $itens = fn (DevolucaoOcorrencia $o) => DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
        ->where('business_id', $this->bizId)->where('ocorrencia_id', $o->id)->orderBy('transaction_sell_line_id')->get()
        ->map(fn ($i) => [
            'linha' => (int) $i->transaction_sell_line_id,
            'qtd' => (float) $i->quantidade,
            'preco' => (float) $i->preco_unitario,
            'total' => (float) $i->total,
            'resolucao' => $i->resolucao,
            'destino' => $i->destino_tipo,
        ])->all();
    expect($itens($ocA))->toBe([
        ['linha' => $this->a['sell_line_id'], 'qtd' => 3.0, 'preco' => 10.0, 'total' => 30.0, 'resolucao' => 'devolver', 'destino' => 'estoque'],
        ['linha' => $this->aQ, 'qtd' => 1.0, 'preco' => 25.0, 'total' => 25.0, 'resolucao' => 'devolver', 'destino' => 'estoque'],
    ]);
    expect($itens($ocB))->toBe([
        ['linha' => $this->b['sell_line_id'], 'qtd' => 2.0, 'preco' => 12.5, 'total' => 25.0, 'resolucao' => 'devolver', 'destino' => 'estoque'],
    ]);

    // NADA do que existia mudou: valores, quantity_returned, estoque, pagamentos, contagens.
    expect(bfoRetrato($this))->toBe($antes);
    expect(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe(10.0);
    expect(EstoqueFixture::currentStock($this->q, 0, $this->loc))->toBe(7.0);
    expect((float) DB::table('transaction_sell_lines')->where('id', $this->a['sell_line_id'])->value('quantity_returned'))->toBe(3.0);
    expect((float) DB::table('transaction_sell_lines')->where('id', $this->c['sell_line_id'])->value('quantity_returned'))->toBe(0.0);

    // R2 e R3 batem linha a linha para a empresa.
    expect(bfoServico()->verificar($this->bizId))->toBe([]);
});

it('[T0] rodar para a empresa 98 não toca a 99, e cada empresa numera a sua', function () {
    bfoGravarPeloComando($this->bizId);

    // A vítima continua sem ocorrência nova.
    expect(bfoOcorrencias($this->outroBizId)->count())->toBe($this->baseOcorrenciasOutro);
    expect(DevolucaoOcorrencia::withoutGlobalScope(ScopeByBusiness::class)->where('acumulador_transaction_id', $this->devV)->exists())->toBeFalse();
    // Nenhuma ocorrência do 98 aponta para venda ou devolução do 99, e vice-versa.
    expect(bfoOcorrencias($this->bizId)->whereIn('origem_transaction_id', [$this->v['transaction_id']])->exists())->toBeFalse();

    // Agora a 99: ganha a sua, com numeração própria (independente da 98).
    bfoGravarPeloComando($this->outroBizId);
    $ocV = bfoOcorrencias($this->outroBizId)->where('acumulador_transaction_id', $this->devV)->firstOrFail();
    expect((int) $ocV->business_id)->toBe($this->outroBizId);
    expect((float) $ocV->total)->toBe(40.0);
    $itensV = DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)->where('ocorrencia_id', $ocV->id)->get();
    expect($itensV)->toHaveCount(1);
    expect((int) $itensV[0]->business_id)->toBe($this->outroBizId);
    expect((float) $itensV[0]->quantidade)->toBe(1.0);
    // Estoque da vítima intacto.
    expect(EstoqueFixture::currentStock($this->r, 0, $this->locOutro))->toBe(9.0);

    // Escopo de empresa do model: o usuário do 98 só enxerga as ocorrências do 98.
    $usuario = \App\User::findOrFail(EstoqueFixture::userId($this->bizId));
    $this->actingAs($usuario)->withSession(['user' => ['id' => $usuario->id, 'business_id' => $this->bizId]]);
    $vistos = DevolucaoOcorrencia::query()->pluck('business_id')->map(fn ($b) => (int) $b)->unique()->values()->all();
    expect($vistos)->toBe([$this->bizId]);
    expect(DevolucaoOcorrencia::query()->where('id', $ocV->id)->exists())->toBeFalse();
    expect(DevolucaoOcorrenciaItem::query()->where('ocorrencia_id', $ocV->id)->exists())->toBeFalse();
});

it('é idempotente: rodar duas vezes não duplica nem muda nada', function () {
    $antes = bfoRetrato($this);

    $primeira = bfoServico()->gravar($this->bizId);
    expect($primeira['criadas'])->toBe($this->base['a_criar'] + 2);
    expect($primeira['itens'])->toBe($this->base['itens'] + 3);

    $depoisDaPrimeira = [
        'ocorrencias' => bfoOcorrencias($this->bizId)->orderBy('id')->get(['id', 'numero', 'acumulador_transaction_id', 'total'])->toArray(),
        'itens' => DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $this->bizId)->count(),
    ];

    $segunda = bfoServico()->gravar($this->bizId);
    expect($segunda['criadas'])->toBe(0);
    expect($segunda['itens'])->toBe(0);
    expect($segunda['ja_com_ocorrencia'])->toBe($this->base['ja_com_ocorrencia'] + $this->base['a_criar'] + 2);

    // Pelo comando também: terceira vez, nada novo.
    bfoGravarPeloComando($this->bizId);

    expect([
        'ocorrencias' => bfoOcorrencias($this->bizId)->orderBy('id')->get(['id', 'numero', 'acumulador_transaction_id', 'total'])->toArray(),
        'itens' => DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)->where('business_id', $this->bizId)->count(),
    ])->toBe($depoisDaPrimeira);
    expect(bfoOcorrencias($this->bizId)->where('acumulador_transaction_id', $this->devA)->count())->toBe(1);
    expect(bfoRetrato($this))->toBe($antes);
});

it('--verificar acusa devolução sem ocorrência e divergência de R2 e R3', function () {
    $regras = fn (array $div, int $sr = 0, int $linha = 0) => collect($div)
        ->filter(fn ($d) => ($sr && $d['sell_return_id'] === $sr) || ($linha && $d['sell_line_id'] === $linha))
        ->pluck('regra')->sort()->values()->all();

    // Antes do backfill: a devolução A não tem ocorrência → R3 (e R2 nas duas linhas dela).
    $div = bfoServico()->verificar($this->bizId);
    expect($regras($div, $this->devA))->toBe(['R3']);
    expect($regras($div, 0, $this->a['sell_line_id']))->toBe(['R2']);
    expect(Artisan::call('devolucao:backfill-ocorrencias', ['--verificar' => true, '--business' => $this->bizId]))->toBe(1);

    bfoServico()->gravar($this->bizId);
    expect($regras(bfoServico()->verificar($this->bizId), $this->devA))->toBe([]);

    // Estraga SÓ a tabela nova (nunca o acumulado): item de P na A com 2 em vez de 3 → R2.
    $ocA = bfoOcorrencias($this->bizId)->where('acumulador_transaction_id', $this->devA)->firstOrFail();
    DB::table('devolucao_ocorrencia_itens')->where('ocorrencia_id', $ocA->id)
        ->where('transaction_sell_line_id', $this->a['sell_line_id'])->update(['quantidade' => 2]);
    $r2 = collect(bfoServico()->verificar($this->bizId))->firstWhere('sell_line_id', $this->a['sell_line_id']);
    expect($r2)->toMatchArray(['regra' => 'R2', 'esperado' => 3.0, 'encontrado' => 2.0]);

    // Total da ocorrência B com 20,00 em vez de 22,50 → R3.
    DB::table('devolucao_ocorrencias')->where('acumulador_transaction_id', $this->devB)->update(['total' => 20]);
    $r3 = collect(bfoServico()->verificar($this->bizId))->firstWhere('sell_return_id', $this->devB);
    expect($r3)->toMatchArray(['regra' => 'R3', 'esperado' => 22.5, 'encontrado' => 20.0]);

    // Ocorrência cancelada sai da soma: R3 da A passa a acusar 0 contra 50,00.
    DB::table('devolucao_ocorrencias')->where('id', $ocA->id)->update(['estado' => 'cancelada', 'cancelada_em' => now()]);
    $r3a = collect(bfoServico()->verificar($this->bizId))->firstWhere('sell_return_id', $this->devA);
    expect($r3a)->toMatchArray(['regra' => 'R3', 'esperado' => 50.0, 'encontrado' => 0.0]);
});

it('venda com mais de uma devolução fica fora e aparece como anomalia', function () {
    // Venda D com DUAS devoluções antigas (dado que o desenho de hoje não deveria ter gerado).
    $d = EstoqueFixture::saleWithLine($this->p, 0, $this->loc, 6.0, 10.00);
    $d1 = bfoDevolucao($this->bizId, $this->loc, $d['transaction_id'], '2001-11-08 10:00:00', [$d['sell_line_id'] => 2.0], 20.00, 'fixed', 0, 20.00);
    $d2 = bfoDevolucao($this->bizId, $this->loc, $d['transaction_id'], '2001-11-09 10:00:00', [$d['sell_line_id'] => 3.0], 30.00, 'fixed', 0, 30.00);

    $r = bfoServico()->resumo($this->bizId);
    $daVendaD = collect($r['detalhe_anomalias'])->where('venda_id', $d['transaction_id'])->pluck('sell_return_id')->sort()->values()->all();
    expect($daVendaD)->toBe([$d1, $d2]);
    expect($r['anomalias'][BackfillOcorrenciasLegado::ANOMALIA_VARIAS_DEVOLUCOES] ?? 0)
        ->toBe(($this->base['anomalias'][BackfillOcorrenciasLegado::ANOMALIA_VARIAS_DEVOLUCOES] ?? 0) + 2);

    bfoServico()->gravar($this->bizId);

    // Não adivinha: nenhuma das duas vira ocorrência, e o resto segue normal.
    expect(bfoOcorrencias($this->bizId)->whereIn('acumulador_transaction_id', [$d1, $d2])->exists())->toBeFalse();
    expect(bfoOcorrencias($this->bizId)->where('acumulador_transaction_id', $this->devA)->count())->toBe(1);
    expect((float) DB::table('transaction_sell_lines')->where('id', $d['sell_line_id'])->value('quantity_returned'))->toBe(3.0);
});
