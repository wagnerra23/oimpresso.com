<?php

declare(strict_types=1);
// @covers-us US-ASSOC-018
// ADR 0485 D5 — a cobrança da mensalidade VivaFibro (Associacoes) deixou de abrir DB::table('rb_*') e pede
// ao dono das tabelas (RecurringBilling\Services\RegistrosDaCobrancaRecorrente). Regra mestre de valor:
// prova por DOIS caminhos que nada mudou — (a) mesmo resultado/mesma linha gravada, comparado com o valor
// esperado escrito à mão; (b) mesmo SQL e mesmos bindings, capturados por DB::pretend.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Services\RegistrosDaCobrancaRecorrente;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Cada caso compara a consulta ANTIGA (copiada do consumidor antes da troca, literal) com o método novo.
 * Tenant fictício 98 e adversário 99 (ADR 0358). Valores fictícios.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + FKs do RecurringBilling (LC-13). A lane é a de MySQL.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('rb_invoices') || ! Schema::hasTable('rb_plans')) {
        $this->markTestSkipped('Exige MySQL com as migrations do RecurringBilling (ADR 0358).');
    }
    // fixture nasce às 09:00; as escritas comparadas rodam às 10:00 (o updated_at muda e entra no delta)
    Carbon::setTestNow(Carbon::parse('2026-12-03 09:00:00'));
    $this->rb = app(RegistrosDaCobrancaRecorrente::class);
    $t98 = $this->seededTenant();
    $this->b98 = (int) $t98->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $autor = (int) $this->usuarioComPermissoes([], $t98)->id;

    $contato = fn (int $biz) => (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Equivalencia RB '.uniqid(),
        'mobile' => '', 'contact_status' => 'active', 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $plano = fn (int $biz, string $slug) => (int) DB::table('rb_plans')->insertGetId([
        'business_id' => $biz, 'name' => 'Plano '.$slug, 'slug' => $slug, 'valor' => 1, 'ciclo' => 'monthly',
        'trial_days' => 0, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $sub = fn (int $biz, int $planoId, int $contactId, string $status, ?array $meta = null, bool $apagada = false) => (int) DB::table('rb_subscriptions')->insertGetId([
        'business_id' => $biz, 'plan_id' => $planoId, 'contact_id' => $contactId, 'status' => $status,
        'start_date' => '2026-11-01', 'next_due_date' => '2026-12-10', 'billing_anchor_date' => '2026-11-10',
        'metadata' => $meta === null ? null : json_encode($meta),
        'created_at' => now(), 'updated_at' => now(), 'deleted_at' => $apagada ? now() : null,
    ]);
    $this->seq = 0;
    $fatura = function (int $biz, int $subId, int $contactId, string $status, ?array $meta = null, bool $apagada = false) {
        return (int) DB::table('rb_invoices')->insertGetId([
            'business_id' => $biz, 'subscription_id' => $subId, 'contact_id' => $contactId,
            'numero_documento' => 'EQ-'.uniqid().'-'.(++$this->seq), 'valor' => 1, 'status' => $status,
            'vencimento' => '2026-12-10', 'pago_em' => $status === 'paid' ? '2026-12-02 09:00:00' : null,
            'metadata' => $meta === null ? null : json_encode($meta),
            'created_at' => now(), 'updated_at' => now(), 'deleted_at' => $apagada ? now() : null,
        ]);
    };

    $this->prefixo = 'mensalidade-associacao-eq'.uniqid().'-';
    $this->c1 = $contato($this->b98);
    $this->c2 = $contato($this->b98);
    $this->c3 = $contato($this->b98);
    $this->c9 = $contato($this->b99);
    $this->p1 = $plano($this->b98, $this->prefixo.'a');
    $this->p2 = $plano($this->b98, 'outro-eq-'.uniqid());
    $this->p9 = $plano($this->b99, $this->prefixo.'z');

    $this->s1 = $sub($this->b98, $this->p1, $this->c1, 'active', ['origem' => 'vivafibro', 'associacao_id' => 7]);
    $this->s2 = $sub($this->b98, $this->p1, $this->c2, 'canceled');
    $this->s3 = $sub($this->b98, $this->p2, $this->c3, 'active');
    $this->s4 = $sub($this->b98, $this->p1, $this->c3, 'active', null, true);
    $this->s9 = $sub($this->b99, $this->p9, $this->c9, 'active', ['origem' => 'vivafibro', 'associacao_id' => 9]);

    $this->i1 = $fatura($this->b98, $this->s1, $this->c1, 'open');
    $this->i2 = $fatura($this->b98, $this->s1, $this->c1, 'paid');
    $this->i3 = $fatura($this->b98, $this->s1, $this->c1, 'paid', ['nfse_despachada_em' => '2026-12-02T09:00:00-03:00', 'nfse_idempotency' => 'k1']);
    $this->i4 = $fatura($this->b98, $this->s1, $this->c1, 'overdue', null, true);
    $this->i5 = $fatura($this->b98, $this->s3, $this->c3, 'paid');
    $this->i9 = $fatura($this->b99, $this->s9, $this->c9, 'paid');
});

afterEach(fn () => Carbon::setTestNow());

/** SQL + bindings que a closure emitiria, sem executar (caminho b). */
function rbeqSql(Closure $f): array
{
    // Datas viram texto: dois `now()` congelados são o mesmo instante, mas objetos Carbon
    // distintos, e o toBe compara identidade de objeto. O valor gravado é o texto.
    $norm = fn ($b) => $b instanceof DateTimeInterface ? $b->format('Y-m-d H:i:s.u') : $b;

    return array_map(fn ($q) => [$q['query'], array_map($norm, $q['bindings'])], DB::pretend($f));
}

/** Linha inteira, todas as colunas. */
function rbeqLinha(string $tabela, int $id): array
{
    return (array) DB::table($tabela)->where('id', $id)->first();
}

it('assinatura(): mesma linha e mesmo SQL que o DB::table antigo (CobrancaVivaFibro:96/151 · listener:105)', function () {
    foreach ([['id', 'status', 'next_due_date', 'plan_id'], ['id', 'status', 'start_date', 'next_due_date'], ['metadata']] as $cols) {
        $antigo = fn () => DB::table('rb_subscriptions')->where('business_id', $this->b98)->where('id', (int) $this->s1)->first($cols);
        $novo = fn () => $this->rb->assinatura($this->b98, (int) $this->s1, $cols);
        expect((array) $novo())->toBe((array) $antigo())
            ->and(rbeqSql($novo))->toBe(rbeqSql($antigo));
    }
    $s = $this->rb->assinatura($this->b98, $this->s1, ['id', 'status', 'next_due_date', 'plan_id']);
    expect([(int) $s->id, $s->status, (string) $s->next_due_date, (int) $s->plan_id])
        ->toBe([$this->s1, 'active', '2026-12-10', $this->p1])
        ->and($this->rb->assinatura($this->b98, $this->s9, ['id']))->toBeNull(); // 98 não lê assinatura da 99
});

it('nomeDoPlano(): mesmo valor e mesmo SQL (CobrancaVivaFibro:102)', function () {
    $antigo = fn () => DB::table('rb_plans')->where('id', $this->p1)->value('name');
    $novo = fn () => $this->rb->nomeDoPlano($this->p1);
    expect($novo())->toBe($antigo())->toBe('Plano '.$this->prefixo.'a')
        ->and(rbeqSql($novo))->toBe(rbeqSql($antigo));
});

it('temFaturaEmAberto(): mesmo booleano e mesmo SQL; fatura vencida APAGADA não conta (CobrancaVivaFibro:154)', function () {
    foreach ([$this->s1 => true, $this->s3 => false, $this->s9 => false] as $sub => $esperado) {
        $antigo = fn () => DB::table('rb_invoices')->where('business_id', $this->b98)->where('subscription_id', (int) $sub)
            ->whereIn('status', ['open', 'overdue'])->whereNull('deleted_at')->exists();
        $novo = fn () => $this->rb->temFaturaEmAberto($this->b98, (int) $sub);
        expect($novo())->toBe($antigo())->toBe($esperado)
            ->and(rbeqSql($novo))->toBe(rbeqSql($antigo));
    }
});

it('definirProximoVencimento(): grava as MESMAS colunas com os MESMOS valores que o update antigo (CobrancaVivaFibro:185)', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00'));
    $sql = rbeqSql(fn () => $this->rb->definirProximoVencimento($this->s1, '2027-01-10'));
    expect($sql)->toBe(rbeqSql(fn () => DB::table('rb_subscriptions')->where('id', $this->s1)->update(['next_due_date' => '2027-01-10', 'updated_at' => now()])));

    // caminho (a): o novo numa assinatura e o antigo na gêmea → o delta por coluna é o mesmo, e é o esperado à mão
    $antes1 = rbeqLinha('rb_subscriptions', $this->s1);
    $antes3 = rbeqLinha('rb_subscriptions', $this->s3);
    expect($this->rb->definirProximoVencimento($this->s1, '2027-01-10'))->toBe(1);
    DB::table('rb_subscriptions')->where('id', $this->s3)->update(['next_due_date' => '2027-01-10', 'updated_at' => now()]);
    $delta = fn (array $a, array $d) => array_diff_assoc($d, $a);
    $esperado = ['next_due_date' => '2027-01-10', 'updated_at' => '2026-12-03 10:00:00'];
    expect($delta($antes1, rbeqLinha('rb_subscriptions', $this->s1)))->toEqual($esperado)
        ->and($delta($antes3, rbeqLinha('rb_subscriptions', $this->s3)))->toEqual($esperado);
});

it('assinaturasDaEmpresa(): mesmas linhas e mesmo SQL; não traz a 99 (listener:49)', function () {
    $antigo = fn () => DB::table('rb_subscriptions')->where('business_id', $this->b98)->get(['id', 'metadata']);
    $novo = fn () => $this->rb->assinaturasDaEmpresa($this->b98, ['id', 'metadata']);
    expect($novo()->map(fn ($r) => (array) $r)->all())->toBe($antigo()->map(fn ($r) => (array) $r)->all())
        ->and(rbeqSql($novo))->toBe(rbeqSql($antigo))
        ->and($novo()->pluck('id')->map(fn ($id) => (int) $id)->all())->toContain($this->s1, $this->s2, $this->s3, $this->s4)
        ->not->toContain($this->s9); // a 99 não entra; a apagada (s4) entra, como na consulta antiga
});

it('faturas pagas sem/com a marca da NFS-e: mesmas linhas e mesmo SQL (listener:55/60)', function () {
    $subs = [$this->s1, $this->s3, $this->s9];
    $antigoSem = fn () => DB::table('rb_invoices')->where('business_id', $this->b98)->where('status', 'paid')
        ->whereIn('subscription_id', $subs)
        ->where(fn ($q) => $q->whereNull('metadata')->orWhere('metadata', 'not like', '%nfse_despachada_em%'))
        ->orderBy('id')->get(['numero_documento', 'valor', 'pago_em']);
    $novoSem = fn () => $this->rb->faturasPagasSemTermoNoMetadata($this->b98, $subs, 'nfse_despachada_em', ['numero_documento', 'valor', 'pago_em']);
    $antigoCom = fn () => DB::table('rb_invoices')->where('business_id', $this->b98)->where('status', 'paid')
        ->whereIn('subscription_id', $subs)->where('metadata', 'like', '%nfse_idempotency%')
        ->get(['id', 'numero_documento', 'valor', 'pago_em', 'metadata']);
    $novoCom = fn () => $this->rb->faturasPagasComTermoNoMetadata($this->b98, $subs, 'nfse_idempotency', ['id', 'numero_documento', 'valor', 'pago_em', 'metadata']);

    $arr = fn ($c) => $c->map(fn ($r) => (array) $r)->all();
    expect($arr($novoSem()))->toBe($arr($antigoSem()))
        ->and(rbeqSql($novoSem))->toBe(rbeqSql($antigoSem))
        ->and($arr($novoCom()))->toBe($arr($antigoCom()))
        ->and(rbeqSql($novoCom))->toBe(rbeqSql($antigoCom));
    // à mão: sem marca = i2 (s1) e i5 (s3), em ordem de id; com marca = só i3; i9 é da 99
    $num = fn (int $id) => DB::table('rb_invoices')->where('id', $id)->value('numero_documento');
    expect($novoSem()->pluck('numero_documento')->all())->toBe([$num($this->i2), $num($this->i5)])
        ->and($novoCom()->pluck('id')->map(fn ($id) => (int) $id)->all())->toBe([$this->i3]);
});

it('gravarMetadataDaFatura(): grava as MESMAS colunas com os MESMOS valores que o update antigo (listener:77/147)', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-03 10:00:00'));
    $json = json_encode(['nfse_despachada_em' => '2026-12-03T10:00:00-03:00', 'nfse_idempotency' => 'k2']);
    expect(rbeqSql(fn () => $this->rb->gravarMetadataDaFatura($this->i2, $json)))
        ->toBe(rbeqSql(fn () => DB::table('rb_invoices')->where('id', $this->i2)->update(['metadata' => $json, 'updated_at' => now()])));

    $antes2 = rbeqLinha('rb_invoices', $this->i2);
    $antes5 = rbeqLinha('rb_invoices', $this->i5);
    expect($this->rb->gravarMetadataDaFatura($this->i2, $json))->toBe(1);
    DB::table('rb_invoices')->where('id', $this->i5)->update(['metadata' => $json, 'updated_at' => now()]);
    $d2 = array_diff_assoc(rbeqLinha('rb_invoices', $this->i2), $antes2);
    $d5 = array_diff_assoc(rbeqLinha('rb_invoices', $this->i5), $antes5);
    expect($d2)->toEqual($d5)
        ->and(array_keys($d2))->toEqualCanonicalizing(['metadata', 'updated_at'])
        ->and(json_decode((string) $d2['metadata'], true))->toEqual(['nfse_despachada_em' => '2026-12-03T10:00:00-03:00', 'nfse_idempotency' => 'k2'])
        ->and($d2['updated_at'])->toBe('2026-12-03 10:00:00');
});

it('faturaPorNumeroComTrava(): mesma linha e mesmo SQL com FOR UPDATE; número da 99 não abre pela 98 (listener:96)', function () {
    $numero = (string) DB::table('rb_invoices')->where('id', $this->i2)->value('numero_documento');
    $antigo = fn () => DB::table('rb_invoices')->where('business_id', $this->b98)
        ->where('numero_documento', $numero)->lockForUpdate()->first();
    $novo = fn () => $this->rb->faturaPorNumeroComTrava($this->b98, $numero);
    expect((array) $novo())->toBe((array) $antigo())
        ->and((int) $novo()->id)->toBe($this->i2)
        ->and(rbeqSql($novo))->toBe(rbeqSql($antigo))
        ->and(strtolower(rbeqSql($novo)[0][0]))->toContain('for update');
    $num99 = (string) DB::table('rb_invoices')->where('id', $this->i9)->value('numero_documento');
    expect($this->rb->faturaPorNumeroComTrava($this->b98, $num99))->toBeNull();
});

it('faturas das assinaturas (pluck) e assinaturas por prefixo do plano: mesmo resultado e mesmo SQL (MensalidadesDaAssociada:136/284/359)', function () {
    $subs = [$this->s1, $this->s3];
    $antigoMapa = fn () => DB::table('rb_invoices')->where('business_id', $this->b98)
        ->whereIn('subscription_id', $subs)->whereNull('deleted_at')
        ->pluck('subscription_id', 'id')->all();
    $novoMapa = fn () => $this->rb->assinaturaPorFatura($this->b98, $subs);
    $antigoIds = fn () => DB::table('rb_invoices')->where('business_id', $this->b98)
        ->whereIn('subscription_id', $subs)->whereNull('deleted_at')
        ->pluck('id');
    $novoIds = fn () => $this->rb->idsDasFaturas($this->b98, $subs);
    $lote = [$this->c1, $this->c2, $this->c3, $this->c9];
    $antigoJoin = fn () => DB::table('rb_subscriptions as s')
        ->join('rb_plans as p', 'p.id', '=', 's.plan_id')
        ->where('s.business_id', $this->b98)->where('p.business_id', $this->b98)
        ->where('p.slug', 'like', $this->prefixo.'%')
        ->whereIn('s.contact_id', $lote)
        ->whereNull('s.deleted_at')
        ->where('s.status', '!=', 'canceled')
        ->get(['s.id', 's.contact_id']);
    $novoJoin = fn () => $this->rb->assinaturasAtivasPorPrefixoDePlano($this->b98, $this->prefixo, $lote);

    expect($novoMapa())->toBe($antigoMapa())
        ->and(rbeqSql($novoMapa))->toBe(rbeqSql($antigoMapa))
        ->and($novoIds()->all())->toBe($antigoIds()->all())
        ->and(rbeqSql($novoIds))->toBe(rbeqSql($antigoIds))
        ->and($novoJoin()->map(fn ($r) => (array) $r)->all())->toBe($antigoJoin()->map(fn ($r) => (array) $r)->all())
        ->and(rbeqSql($novoJoin))->toBe(rbeqSql($antigoJoin));
    // à mão: i4 (apagada) fora; s2 (cancelada), s3 (outro plano), s4 (apagada) e s9 (99) fora
    $mapa = $novoMapa();
    ksort($mapa);
    expect(array_map('intval', $mapa))->toBe([$this->i1 => $this->s1, $this->i2 => $this->s1, $this->i3 => $this->s1, $this->i5 => $this->s3])
        ->and($novoJoin()->map(fn ($r) => [(int) $r->id, (int) $r->contact_id])->all())->toBe([[$this->s1, $this->c1]]);
});
