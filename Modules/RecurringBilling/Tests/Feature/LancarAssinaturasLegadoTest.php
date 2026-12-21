<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Services\CobradorPixAutomatico;
use Modules\RecurringBilling\Services\EmpresaDeCobranca;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/*
 * rb:lancar-assinaturas-legado — uma assinatura mensal por cliente importado do Delphi
 * ([W] 2026-12-21, "lance as assinaturas da 247 com simulação"). Tenant 98; o 99 é o adversário
 * e tem cliente com o MESMO documento, que não pode ganhar assinatura.
 * Documentos fictícios de teste (sequências inventadas, sem dígito verificador). # pii-allowlist
 */

const LAL_DOC_A = '11222333000181'; // pii-allowlist (CNPJ fictício de teste)
const LAL_DOC_B = '22333444000155'; // pii-allowlist (CNPJ fictício de teste)
const LAL_DOC_C = '33444555000166'; // pii-allowlist (CNPJ fictício de teste)
const LAL_DOC_D = '44555666000177'; // pii-allowlist (CNPJ fictício de teste)

function lalPacote(int $biz): void
{
    $pacote = DB::table('packages')->where('name', EmpresaDeCobranca::PACOTE_NOME)->value('id')
        ?? DB::table('packages')->insertGetId([
            'name' => EmpresaDeCobranca::PACOTE_NOME, 'description' => 'teste', 'location_count' => 0, 'user_count' => 0,
            'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years', 'interval_count' => 10, 'trial_days' => 0,
            'price' => 0, 'custom_permissions' => '{}', 'created_by' => 1, 'sort_order' => 0, 'is_active' => 1,
            'is_private' => 1, 'is_one_time' => 0, 'enable_custom_link' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    DB::table('subscriptions')->insert([
        'business_id' => $biz, 'package_id' => $pacote, 'start_date' => now()->toDateString(),
        'end_date' => now()->addYear()->toDateString(), 'package_price' => 0, 'package_details' => '{}',
        'created_id' => 1, 'paid_via' => 'offline', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function lalContato(int $biz, string $doc, string $status = 'active'): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer',
        'name' => 'Mensalista '.uniqid(), 'mobile' => '', 'contact_id' => 'LAL-'.uniqid(), 'legacy_id' => $doc,
        'contact_status' => $status, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
}

function lalArquivo(array $linhas): string
{
    $f = tempnam(sys_get_temp_dir(), 'lal');
    file_put_contents($f, json_encode($linhas));

    return $f;
}

function lalRodar(int $biz, string $arquivo, array $extra = []): int
{
    return Artisan::call('rb:lancar-assinaturas-legado', array_merge([
        'business' => $biz, 'arquivo' => $arquivo, '--inicio' => '2027-01', '--lote' => 'teste-lote',
    ], $extra));
}

function lalAssinaturas(int $biz)
{
    return DB::table('rb_subscriptions')->where('business_id', $biz)->whereNull('deleted_at')->orderBy('id')->get();
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do schema real (MySQL do CT 100).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->adv = (int) $this->seededSupportClientTenant()->id;
    DB::table('rb_subscriptions')->whereIn('business_id', [$this->biz, $this->adv])->delete();
    DB::table('contacts')->whereIn('business_id', [$this->biz, $this->adv])
        ->whereIn('legacy_id', [LAL_DOC_A, LAL_DOC_B, LAL_DOC_C, LAL_DOC_D])->delete();
    lalPacote($this->biz);

    $this->a = lalContato($this->biz, LAL_DOC_A);
    $this->b = lalContato($this->biz, LAL_DOC_B);
    $this->c = lalContato($this->biz, LAL_DOC_C, 'inactive');
    $this->advContato = lalContato($this->adv, LAL_DOC_D);
    $this->arquivo = lalArquivo([
        ['documento' => LAL_DOC_A, 'codigo' => '101-1', 'valor' => '150.5', 'dia' => 10, 'confere' => true],
        ['documento' => LAL_DOC_B, 'codigo' => '102-4', 'valor' => '89.90', 'dia' => 31, 'confere' => false],
        ['documento' => LAL_DOC_C, 'codigo' => '103-1', 'valor' => '50.00', 'dia' => 15],
        // Documento que só existe na empresa 99: não pode virar assinatura em lugar nenhum.
        ['documento' => LAL_DOC_D, 'codigo' => '104-1', 'valor' => '70.00', 'dia' => 20],
        ['documento' => LAL_DOC_A, 'codigo' => '101-1', 'valor' => '150.50', 'dia' => 10],
        ['documento' => '123', 'codigo' => '105-1', 'valor' => '10,00', 'dia' => 40],
    ]);
});

it('sem --apply só mostra: nada grava em nenhuma empresa', function () {
    expect(lalRodar($this->biz, $this->arquivo))->toBe(0);
    $saida = Artisan::output();

    expect(lalAssinaturas($this->biz))->toHaveCount(0)
        ->and(lalAssinaturas($this->adv))->toHaveCount(0)
        ->and($saida)->toContain('criar: 2')
        ->and($saida)->toContain('cliente_inativo: 1')
        ->and($saida)->toContain('cliente_nao_encontrado: 1')
        ->and($saida)->toContain('cliente_repetido_no_arquivo: 1')
        ->and($saida)->toContain('linha_invalida: 1')
        ->and($saida)->toContain('total mensal das que serão criadas: 240.40');
});

it('com --apply grava uma assinatura por cliente, como a tela grava, e rodar de novo não duplica', function () {
    expect(lalRodar($this->biz, $this->arquivo, ['--apply' => true]))->toBe(0);
    $subs = lalAssinaturas($this->biz);
    expect($subs)->toHaveCount(2);

    $a = $subs->first(fn ($s) => (int) $s->contact_id === $this->a);
    $metaA = json_decode((string) $a->metadata, true);
    expect($a->status)->toBe('paused')
        ->and($a->paused_at)->not->toBeNull()
        ->and($a->plan_id)->toBeNull()
        ->and($a->payment_method)->toBe('boleto')
        ->and($a->next_due_date)->toBe('2027-01-10')
        ->and($a->start_date)->toBe('2027-01-10')
        ->and($a->billing_anchor_date)->toBe('2027-01-10')
        ->and($metaA['valor'])->toBe('150.50')
        ->and($metaA['ciclo'])->toBe('mensal')
        ->and($metaA['origem'])->toBe(['fonte' => 'delphi:mensalidade', 'codigo' => '101-1', 'lote' => 'teste-lote'])
        ->and($metaA['nota'])->toBe(['tipo' => 'nfse', 'servico' => '1.05', 'descricao' => null]);

    // Dia 31 em janeiro fica 31; o gerador cuida dos meses curtos.
    $b = $subs->first(fn ($s) => (int) $s->contact_id === $this->b);
    expect($b->next_due_date)->toBe('2027-01-31')
        ->and(json_decode((string) $b->metadata, true)['valor'])->toBe('89.90');

    expect(lalAssinaturas($this->adv))->toHaveCount(0);

    expect(lalRodar($this->biz, $this->arquivo, ['--apply' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('ja_tem_assinatura: 2')
        ->and(lalAssinaturas($this->biz))->toHaveCount(2);
});

it('--pular deixa os códigos fora, e o mês de início de fevereiro respeita o fim do mês', function () {
    expect(lalRodar($this->biz, $this->arquivo, ['--apply' => true, '--pular' => '101-1', '--inicio' => '2027-02']))->toBe(0);
    $subs = lalAssinaturas($this->biz);

    expect($subs)->toHaveCount(1)
        ->and((int) $subs->first()->contact_id)->toBe($this->b)
        ->and($subs->first()->next_due_date)->toBe('2027-02-28');
});

it('empresa que não assina o pacote de cobrança é recusada sem gravar', function () {
    lalContato($this->adv, LAL_DOC_A);

    expect(lalRodar($this->adv, $this->arquivo, ['--apply' => true]))->toBe(1)
        ->and(lalAssinaturas($this->adv))->toHaveCount(0);
});

it('sem --inicio ou com serviço fora da LC 116 não grava', function () {
    expect(Artisan::call('rb:lancar-assinaturas-legado', ['business' => $this->biz, 'arquivo' => $this->arquivo, '--apply' => true]))->toBe(1)
        ->and(lalRodar($this->biz, $this->arquivo, ['--apply' => true, '--servico' => 'x']))->toBe(1)
        ->and(lalAssinaturas($this->biz))->toHaveCount(0);
});

it('--so-conferidos lança só quem tem o valor igual nas duas fontes do Delphi', function () {
    expect(lalRodar($this->biz, $this->arquivo, ['--apply' => true, '--so-conferidos' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('divergente_delphi: 4');
    $subs = lalAssinaturas($this->biz);

    // Só a linha com "confere": true. A divergente (false) e as sem o campo ficam fora.
    expect($subs)->toHaveCount(1)
        ->and((int) $subs->first()->contact_id)->toBe($this->a);
});

it('--apply sem --lote não grava', function () {
    expect(Artisan::call('rb:lancar-assinaturas-legado', ['business' => $this->biz, 'arquivo' => $this->arquivo,
        '--inicio' => '2027-01', '--apply' => true]))->toBe(1)
        ->and(lalAssinaturas($this->biz))->toHaveCount(0);
});

it('--desfazer apaga só o lote pedido, sem fatura, e só na empresa', function () {
    expect(lalRodar($this->biz, $this->arquivo, ['--apply' => true]))->toBe(0);
    $subs = lalAssinaturas($this->biz);
    expect($subs)->toHaveCount(2);
    $comFatura = $subs->first(fn ($s) => (int) $s->contact_id === $this->a);
    DB::table('rb_invoices')->insert(['business_id' => $this->biz, 'subscription_id' => $comFatura->id,
        'contact_id' => $this->a, 'numero_documento' => 'LAL-'.uniqid(), 'valor' => '150.50', 'status' => 'open',
        'vencimento' => '2027-01-10', 'created_at' => now(), 'updated_at' => now()]);
    // Assinatura de outro lote, na mesma empresa, e uma do mesmo lote em outra empresa: não saem.
    $outroLote = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $this->biz, 'contact_id' => $this->c,
        'status' => 'active', 'start_date' => '2027-01-15', 'next_due_date' => '2027-01-15', 'payment_method' => 'boleto',
        'metadata' => json_encode(['origem' => ['fonte' => 'delphi:mensalidade', 'codigo' => '103-1', 'lote' => 'outro']]),
        'created_at' => now(), 'updated_at' => now()]);
    $outraEmpresa = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $this->adv, 'contact_id' => $this->advContato,
        'status' => 'active', 'start_date' => '2027-01-20', 'next_due_date' => '2027-01-20', 'payment_method' => 'boleto',
        'metadata' => json_encode(['origem' => ['fonte' => 'delphi:mensalidade', 'codigo' => '104-1', 'lote' => 'teste-lote']]),
        'created_at' => now(), 'updated_at' => now()]);

    expect(lalRodar($this->biz, $this->arquivo, ['--desfazer' => 'teste-lote']))->toBe(0)
        ->and(lalAssinaturas($this->biz))->toHaveCount(3);

    expect(lalRodar($this->biz, $this->arquivo, ['--desfazer' => 'teste-lote', '--apply' => true]))->toBe(0);
    $vivas = lalAssinaturas($this->biz)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    expect($vivas)->toBe(collect([(int) $comFatura->id, $outroLote])->sort()->values()->all())
        ->and(lalAssinaturas($this->adv)->pluck('id')->map(fn ($id) => (int) $id)->all())->toBe([$outraEmpresa]);
});

it('pausada não é faturada pelo gerador nem pelo Pix Automático; despausar o lote volta a faturar', function () {
    expect(lalRodar($this->biz, $this->arquivo, ['--apply' => true]))->toBe(0);
    $subs = lalAssinaturas($this->biz);
    expect($subs)->toHaveCount(2)->and($subs->pluck('status')->unique()->values()->all())->toBe(['paused']);
    // Mandato Pix aprovado: se o status não barrasse, o Pix Automático pegaria estas assinaturas.
    DB::table('rb_subscriptions')->whereIn('id', $subs->pluck('id'))->update(['metadata' => DB::raw(
        "JSON_SET(metadata, '$.pix_automatico', JSON_OBJECT('status', 'APROVADA', 'id_rec', 'RR-LAL'))")]);

    $stats = app(InvoiceGeneratorService::class)->run($this->biz, '2027-03-31');
    expect($stats['generated'])->toBe(0)
        ->and(app(CobradorPixAutomatico::class)->cobrar($this->biz, '2027-01-02'))->toBe([])
        ->and(DB::table('rb_invoices')->whereIn('subscription_id', $subs->pluck('id'))->count())->toBe(0);

    // Despausar sem --apply não muda nada; com --apply, o lote volta a ativo e o gerador fatura.
    expect(lalRodar($this->biz, $this->arquivo, ['--despausar' => 'teste-lote']))->toBe(0)
        ->and(lalAssinaturas($this->biz)->pluck('status')->unique()->values()->all())->toBe(['paused']);
    expect(lalRodar($this->biz, $this->arquivo, ['--despausar' => 'teste-lote', '--apply' => true]))->toBe(0)
        ->and(lalAssinaturas($this->biz)->pluck('status')->unique()->values()->all())->toBe(['active']);

    $stats = app(InvoiceGeneratorService::class)->run($this->biz, '2027-01-31');
    expect($stats['generated'])->toBe(2)
        ->and(DB::table('rb_invoices')->whereIn('subscription_id', $subs->pluck('id'))->count())->toBe(2);
});

it('--status=active grava ativa; outro status é recusado', function () {
    expect(lalRodar($this->biz, $this->arquivo, ['--apply' => true, '--status' => 'active']))->toBe(0)
        ->and(lalAssinaturas($this->biz)->pluck('status')->unique()->values()->all())->toBe(['active']);
    expect(lalRodar($this->biz, $this->arquivo, ['--apply' => true, '--status' => 'canceled']))->toBe(1);
});

it('--pausar pausa só as ativas do lote sem fatura, só na empresa; sem --apply nada muda', function () {
    expect(lalRodar($this->biz, $this->arquivo, ['--apply' => true, '--status' => 'active']))->toBe(0);
    $subs = lalAssinaturas($this->biz);
    $comFatura = (int) $subs->first(fn ($s) => (int) $s->contact_id === $this->a)->id;
    $semFatura = (int) $subs->first(fn ($s) => (int) $s->contact_id === $this->b)->id;
    DB::table('rb_invoices')->insert(['business_id' => $this->biz, 'subscription_id' => $comFatura,
        'contact_id' => $this->a, 'numero_documento' => 'LAL-'.uniqid(), 'valor' => '150.50', 'status' => 'open',
        'vencimento' => '2027-01-10', 'created_at' => now(), 'updated_at' => now()]);
    $outroLote = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $this->biz, 'contact_id' => $this->c,
        'status' => 'active', 'start_date' => '2027-01-15', 'next_due_date' => '2027-01-15', 'payment_method' => 'boleto',
        'metadata' => json_encode(['origem' => ['fonte' => 'delphi:mensalidade', 'codigo' => '103-1', 'lote' => 'outro']]),
        'created_at' => now(), 'updated_at' => now()]);
    $outraEmpresa = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $this->adv, 'contact_id' => $this->advContato,
        'status' => 'active', 'start_date' => '2027-01-20', 'next_due_date' => '2027-01-20', 'payment_method' => 'boleto',
        'metadata' => json_encode(['origem' => ['fonte' => 'delphi:mensalidade', 'codigo' => '104-1', 'lote' => 'teste-lote']]),
        'created_at' => now(), 'updated_at' => now()]);
    $status = fn (int $id) => DB::table('rb_subscriptions')->where('id', $id)->value('status');

    expect(lalRodar($this->biz, $this->arquivo, ['--pausar' => 'teste-lote']))->toBe(0)
        ->and(Artisan::output())->toContain('2 assinatura(s) ativa(s); 1 sem fatura (pausam), 1 com fatura (ficam)')
        ->and(collect([$comFatura, $semFatura, $outroLote, $outraEmpresa])->map($status)->unique()->values()->all())
        ->toBe(['active']);

    expect(lalRodar($this->biz, $this->arquivo, ['--pausar' => 'teste-lote', '--apply' => true]))->toBe(0)
        ->and($status($semFatura))->toBe('paused')
        ->and(DB::table('rb_subscriptions')->where('id', $semFatura)->value('paused_at'))->not->toBeNull()
        ->and($status($comFatura))->toBe('active')
        ->and($status($outroLote))->toBe('active')
        ->and($status($outraEmpresa))->toBe('active');
});
