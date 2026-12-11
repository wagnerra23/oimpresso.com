<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\BoletoPdfDosTitulos;
use Tests\Support\WithSeededTenant;

/**
 * UC-FBT-16 — Visão Unificada: o boleto do título diz se tem PDF para baixar/reimprimir (2ª via).
 *
 * Pedido [W] 2026-12-11 ("Sim, coloque"), depois do botão da Cobrança (UC-COB-12). O drawer do
 * título mostra "PDF / 2ª via" quando `boleto.tem_pdf` é verdadeiro; o link é a rota da Cobrança,
 * coberta por CobrancaBoletoPdfContratoTest.
 *
 * Tenant 98 (ADR 0358); adversário 99. Nunca biz=4, nunca biz=1. Títulos em memória (o service
 * só lê `metadata`); as cobranças são gravadas e revertidas (DatabaseTransactions).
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

    $this->cobranca = fn (int $biz, array $extra = []) => (int) DB::table('cobrancas')->insertGetId(array_merge([
        'business_id' => $biz, 'gateway_external_id' => 'ext-' . uniqid(), 'tipo' => 'boleto', 'status' => 'emitida',
        'valor_centavos' => 15000, 'vencimento' => '2026-12-20', 'payer_name' => 'Pagador teste PDF',
        'origem_type' => 'fin_titulo', 'origem_id' => 0, 'idempotency_key' => 'tpdf-' . uniqid('', true),
        'created_at' => now(), 'updated_at' => now(),
    ], $extra));

    $this->titulo = function (?int $cobrancaId): Titulo {
        $t = new Titulo();
        $t->metadata = $cobrancaId === null ? [] : ['boleto' => [
            'linha_digitavel' => '00190000090123456789012345678901234567890123',
            'nosso_numero' => '0001234', 'cobranca_id' => $cobrancaId, 'gateway' => 'inter',
        ]];

        return $t;
    };
});

it('UC-FBT-16 · boleto com PDF do banco ou do CNAB liga o botão; sem PDF não liga', function () {
    $gateway = ($this->cobranca)($this->biz, ['boleto_pdf_url' => 'https://banco.exemplo/boleto/abc.pdf']);
    $cnab = ($this->cobranca)($this->biz, ['payload_gateway' => json_encode(['boleto_pdf_path' => "cnab-boletos/biz-{$this->biz}/x.pdf"])]);
    $semPdf = ($this->cobranca)($this->biz);

    $titulos = [($this->titulo)($gateway), ($this->titulo)($cnab), ($this->titulo)($semPdf), ($this->titulo)(null)];
    $comPdf = app(BoletoPdfDosTitulos::class)->comPdf($this->biz, $titulos);

    expect(array_keys($comPdf))->toEqualCanonicalizing([$gateway, $cnab])
        ->and(BoletoPdfDosTitulos::boletoDoTitulo($titulos[0]->metadata, $comPdf)['tem_pdf'])->toBeTrue()
        ->and(BoletoPdfDosTitulos::boletoDoTitulo($titulos[1]->metadata, $comPdf)['tem_pdf'])->toBeTrue()
        ->and(BoletoPdfDosTitulos::boletoDoTitulo($titulos[2]->metadata, $comPdf)['tem_pdf'])->toBeFalse()
        ->and(BoletoPdfDosTitulos::boletoDoTitulo($titulos[3]->metadata, $comPdf))->toBeNull();
});

it('UC-FBT-16 [T0] · cobrança de outra empresa no metadata não liga o botão', function () {
    $alheia = ($this->cobranca)($this->outra, ['boleto_pdf_url' => 'https://banco.exemplo/boleto/alheia.pdf']);
    $t = ($this->titulo)($alheia);

    $comPdf = app(BoletoPdfDosTitulos::class)->comPdf($this->biz, [$t]);

    expect($comPdf)->toBe([])
        ->and(BoletoPdfDosTitulos::boletoDoTitulo($t->metadata, $comPdf)['tem_pdf'])->toBeFalse();
});

it('UC-FBT-16 · PIX com URL não liga o botão de boleto', function () {
    $pix = ($this->cobranca)($this->biz, ['tipo' => 'pix_cob', 'boleto_pdf_url' => 'https://banco.exemplo/x.pdf']);

    expect(app(BoletoPdfDosTitulos::class)->comPdf($this->biz, [($this->titulo)($pix)]))->toBe([]);
});

it('UC-FBT-16 · o boleto do título não carrega a URL do banco nem o caminho do arquivo', function () {
    $gateway = ($this->cobranca)($this->biz, ['boleto_pdf_url' => 'https://banco.exemplo/boleto/abc.pdf']);
    $t = ($this->titulo)($gateway);

    $boleto = BoletoPdfDosTitulos::boletoDoTitulo($t->metadata, app(BoletoPdfDosTitulos::class)->comPdf($this->biz, [$t]));

    expect(json_encode($boleto))->not->toContain('banco.exemplo')
        ->and($boleto['cobranca_id'])->toBe($gateway)
        ->and($boleto['tem_pdf'])->toBeTrue();
});
