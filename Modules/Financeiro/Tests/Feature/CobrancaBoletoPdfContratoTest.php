<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Repositories\CobrancaQuery;
use Tests\Support\WithSeededTenant;

/**
 * UC-COB-12 — baixar / reimprimir o PDF do boleto (2ª via) pelo painel da Cobrança.
 *
 * Pedido [W] 2026-12-11: "Consigo reimprimir boleto pelo financeiro?" → "Sim, faça o botão".
 * Até aqui o painel mostrava linha digitável e código de barras, mas o PDF só se alcançava por
 * fora (página pública do título, ou a URL de configurações do CNAB, que exige outra permissão).
 *
 * Contrato:
 *  - boleto de gateway (o banco devolveu `boleto_pdf_url`) → a rota redireciona para essa URL;
 *  - boleto por arquivo (CNAB: `payload_gateway.boleto_pdf_path`) → a rota entrega o PDF salvo;
 *  - sem PDF, PIX, ou cobrança de outra empresa → 404, sem dizer que existe (Tier 0, ADR 0093);
 *  - sem `financeiro.dashboard.view` → 403;
 *  - a listagem diz só SE há PDF (`tem_boleto_pdf`) — a URL do banco e o caminho do arquivo
 *    não vão para o navegador.
 *
 * Tenant 98 (ADR 0358); adversário 99. Nunca biz=4, nunca biz=1.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('cobrancas')) {
        $this->markTestSkipped('Schema MySQL ausente — roda na lane financeiro-pest.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outra = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());
    $this->sessao = ['user.business_id' => $this->biz, 'business.id' => $this->biz];

    $this->cobranca = fn (int $biz, array $extra = []) => (int) DB::table('cobrancas')->insertGetId(array_merge([
        'business_id' => $biz, 'gateway_external_id' => 'ext-' . uniqid(), 'tipo' => 'boleto', 'status' => 'emitida',
        'valor_centavos' => 15000, 'vencimento' => '2026-12-20', 'payer_name' => 'Pagador teste PDF',
        'origem_type' => 'avulsa', 'idempotency_key' => 'pdf-' . uniqid('', true),
        'created_at' => now(), 'updated_at' => now(),
    ], $extra));

    $this->get = fn (int $id) => $this->actingAs($this->user)->withSession($this->sessao)
        ->get("/financeiro/cobranca/{$id}/boleto");
});

it('UC-COB-12 · boleto de gateway: o botão leva ao PDF que o banco devolveu', function () {
    $id = ($this->cobranca)($this->biz, ['boleto_pdf_url' => 'https://banco.exemplo/boleto/abc.pdf']);

    ($this->get)($id)->assertRedirect('https://banco.exemplo/boleto/abc.pdf');
});

it('UC-COB-12 · boleto por arquivo (CNAB): a rota entrega o PDF salvo da própria empresa', function () {
    Storage::fake('local');
    $path = "cnab-boletos/biz-{$this->biz}/boleto-teste.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 conteudo-de-teste');
    $id = ($this->cobranca)($this->biz, ['nosso_numero' => '0001234', 'payload_gateway' => json_encode(['boleto_pdf_path' => $path])]);

    $r = ($this->get)($id)->assertOk();

    expect($r->headers->get('content-type'))->toContain('application/pdf')
        ->and($r->streamedContent())->toBe('%PDF-1.4 conteudo-de-teste')
        ->and((string) $r->headers->get('content-disposition'))->toContain('boleto-0001234.pdf');
});

it('UC-COB-12 [T0] · cobrança de outra empresa, sem PDF ou PIX → 404', function () {
    $alheia = ($this->cobranca)($this->outra, ['boleto_pdf_url' => 'https://banco.exemplo/boleto/alheia.pdf']);
    $semPdf = ($this->cobranca)($this->biz);
    $pix = ($this->cobranca)($this->biz, ['tipo' => 'pix_cob', 'boleto_pdf_url' => 'https://banco.exemplo/x.pdf']);
    // URL que não é https não vira redirect aberto.
    $insegura = ($this->cobranca)($this->biz, ['boleto_pdf_url' => 'javascript:alert(1)']);

    ($this->get)($alheia)->assertNotFound();
    ($this->get)($semPdf)->assertNotFound();
    ($this->get)($pix)->assertNotFound();
    ($this->get)($insegura)->assertNotFound();
});

it('UC-COB-12 [T0] · arquivo CNAB fora da pasta da empresa não é servido', function () {
    Storage::fake('local');
    $pathAlheio = "cnab-boletos/biz-{$this->outra}/boleto-da-99.pdf";
    Storage::disk('local')->put($pathAlheio, '%PDF-1.4 da-99');
    $id = ($this->cobranca)($this->biz, ['payload_gateway' => json_encode(['boleto_pdf_path' => $pathAlheio])]);

    ($this->get)($id)->assertNotFound();
});

it('UC-COB-12 · sem a permissão da tela de Cobrança → 403', function () {
    $id = ($this->cobranca)($this->biz, ['boleto_pdf_url' => 'https://banco.exemplo/boleto/abc.pdf']);
    $semPermissao = $this->usuarioComPermissoes([], $this->seededTenant());

    $this->actingAs($semPermissao)->withSession($this->sessao)
        ->get("/financeiro/cobranca/{$id}/boleto")->assertForbidden();
});

it('UC-COB-12 · a lista diz SE há PDF, sem mandar a URL do banco nem o caminho do arquivo', function () {
    $gateway = ($this->cobranca)($this->biz, ['boleto_pdf_url' => 'https://banco.exemplo/boleto/abc.pdf']);
    $cnab = ($this->cobranca)($this->biz, ['payload_gateway' => json_encode(['boleto_pdf_path' => "cnab-boletos/biz-{$this->biz}/x.pdf"])]);
    $semPdf = ($this->cobranca)($this->biz);
    $pix = ($this->cobranca)($this->biz, ['tipo' => 'pix_cob', 'boleto_pdf_url' => 'https://banco.exemplo/x.pdf']);

    $linhas = collect(app(CobrancaQuery::class)->listar($this->biz, [], CarbonImmutable::parse('2026-12-11')))->keyBy('id');

    expect($linhas[$gateway]['tem_boleto_pdf'])->toBeTrue()
        ->and($linhas[$cnab]['tem_boleto_pdf'])->toBeTrue()
        ->and($linhas[$semPdf]['tem_boleto_pdf'])->toBeFalse()
        ->and($linhas[$pix]['tem_boleto_pdf'])->toBeFalse()
        ->and(json_encode($linhas->all()))->not->toContain('banco.exemplo')
        ->and(json_encode($linhas->all()))->not->toContain('cnab-boletos');
});
