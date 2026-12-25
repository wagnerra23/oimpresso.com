<?php

declare(strict_types=1);

use App\Support\Privacy\PiiRedactor;

uses(Tests\TestCase::class);

/**
 * COPI-43 — PII redactor BR (LGPD-blocker).
 *
 * Cobre 5 tipos canônicos: CPF, CNPJ, EMAIL, CEP, PHONE BR.
 * Cobre 3 modos: placeholder (default), hash (cross-reference), remove.
 *
 * Test puro — não toca DB nem rede.
 */

beforeEach(function () {
    $this->redactor = new PiiRedactor();
});

// -------------------------------------------------------------------------
// CPF
// -------------------------------------------------------------------------

test('redaciona CPF formatado', function () {
    $input = 'Cliente Larissa CPF 123.456.789-09';  // pii-allowlist (sintético, fixture do teste do redactor)
    $output = $this->redactor->redact($input);
    expect($output)->toBe('Cliente Larissa CPF [REDACTED:CPF]');
});

test('redaciona CPF sem máscara', function () {
    $input = 'CPF 12345678909 do cliente';
    $output = $this->redactor->redact($input);
    expect($output)->toBe('CPF [REDACTED:CPF] do cliente');
});

test('redaciona múltiplos CPFs', function () {
    $input = '111.222.333-44 e 555.666.777-88';  // pii-allowlist (sintético, fixture do teste do redactor)
    $output = $this->redactor->redact($input);
    expect($output)->toBe('[REDACTED:CPF] e [REDACTED:CPF]');
});

// -------------------------------------------------------------------------
// CNPJ
// -------------------------------------------------------------------------

test('redaciona CNPJ formatado', function () {
    $input = 'CNPJ 12.345.678/0001-90 da empresa';  // pii-allowlist (sintético, fixture do teste do redactor)
    $output = $this->redactor->redact($input);
    expect($output)->toBe('CNPJ [REDACTED:CNPJ] da empresa');
});

test('redaciona CNPJ sem máscara', function () {
    // DV VÁLIDO obrigatório desde a emenda de 2026-08-03: cru sem máscara,
    // `\d{14}` colide com LID do WhatsApp e id de artigo em URL, então o
    // desempate passou a ser o dígito verificador. O valor anterior
    // (`12345678000190`) tem DV inválido — não era CNPJ, era placeholder.
    $input = '11222333000181 inscrição'; // pii-allowlist (sintético, DV válido, fixture)
    $output = $this->redactor->redact($input);
    expect($output)->toBe('[REDACTED:CNPJ] inscrição');
});

// -------------------------------------------------------------------------
// EMAIL
// -------------------------------------------------------------------------

test('redaciona email simples', function () {
    $input = 'contato larissa@rotalivre.com.br';
    $output = $this->redactor->redact($input);
    expect($output)->toBe('contato [REDACTED:EMAIL]');
});

test('redaciona email com símbolos', function () {
    $input = 'enviar pra wagner.ra+tag@gmail.com hoje';
    $output = $this->redactor->redact($input);
    expect($output)->toBe('enviar pra [REDACTED:EMAIL] hoje');
});

// -------------------------------------------------------------------------
// CEP
// -------------------------------------------------------------------------

test('redaciona CEP formatado', function () {
    $input = 'Endereço CEP 01310-100 SP';
    $output = $this->redactor->redact($input);
    expect($output)->toBe('Endereço CEP [REDACTED:CEP] SP');
});

test('redaciona CEP sem hífen', function () {
    $input = 'CEP 01310100';
    $output = $this->redactor->redact($input);
    expect($output)->toBe('CEP [REDACTED:CEP]');
});

// -------------------------------------------------------------------------
// PHONE BR
// -------------------------------------------------------------------------

test('redaciona telefone com DDD e 9 dígitos', function () {
    $input = 'Tel (11) 98765-4321 do cliente';
    $output = $this->redactor->redact($input);
    expect($output)->toBe('Tel [REDACTED:PHONE] do cliente');
});

test('redaciona telefone com +55', function () {
    $input = 'WhatsApp +55 11 98765-4321 hoje';
    $output = $this->redactor->redact($input);
    expect($output)->toBe('WhatsApp [REDACTED:PHONE] hoje');
});

// -------------------------------------------------------------------------
// Combinado real-world
// -------------------------------------------------------------------------

test('redaciona mensagem real do Copiloto chat', function () {
    $input = 'Cliente Larissa (CPF 123.456.789-09, email larissa@rotalivre.com.br, '  // pii-allowlist (sintético, fixture do teste do redactor)
           . 'tel (11) 98765-4321) pediu boleto pro CEP 01310-100 da empresa CNPJ 12.345.678/0001-90.';  // pii-allowlist (sintético, fixture do teste do redactor)
    $output = $this->redactor->redact($input);

    expect($output)
        ->toContain('[REDACTED:CPF]')
        ->toContain('[REDACTED:EMAIL]')
        ->toContain('[REDACTED:PHONE]')
        ->toContain('[REDACTED:CEP]')
        ->toContain('[REDACTED:CNPJ]')
        ->not->toContain('123.456.789-09')  // pii-allowlist (sintético, fixture do teste do redactor)
        ->not->toContain('larissa@rotalivre.com.br')
        ->not->toContain('12.345.678/0001-90');  // pii-allowlist (sintético, fixture do teste do redactor)
});

// -------------------------------------------------------------------------
// Modos
// -------------------------------------------------------------------------

test('modo hash gera identificador determinístico', function () {
    $input1 = 'CPF 123.456.789-09 hoje';  // pii-allowlist (sintético, fixture do teste do redactor)
    $input2 = 'CPF 123.456.789-09 amanhã';  // pii-allowlist (sintético, fixture do teste do redactor)

    $r1 = $this->redactor->redact($input1, 'hash');
    $r2 = $this->redactor->redact($input2, 'hash');

    // Mesmo CPF deve gerar mesmo hash → cross-reference sem expor PII
    expect($r1)->toContain('[REDACTED:CPF:');
    expect($r2)->toContain('[REDACTED:CPF:');

    preg_match('/\[REDACTED:CPF:([a-f0-9]+)\]/', $r1, $m1);
    preg_match('/\[REDACTED:CPF:([a-f0-9]+)\]/', $r2, $m2);

    expect($m1[1])->toBe($m2[1]);
});

test('modo remove apaga sem placeholder', function () {
    $input = 'Email contato@x.com.br pra teste';
    $output = $this->redactor->redact($input, 'remove');
    expect($output)
        ->not->toContain('contato@x.com.br')
        ->not->toContain('[REDACTED');
});

// -------------------------------------------------------------------------
// Detect
// -------------------------------------------------------------------------

test('detecta PII sem redactar', function () {
    $input = 'CPF 123.456.789-09 + email a@b.com.br';  // pii-allowlist (sintético, fixture do teste do redactor)
    $detected = $this->redactor->detect($input);

    expect($detected)
        ->toHaveKey('CPF')
        ->toHaveKey('EMAIL');
    expect($detected['CPF'])->toBe(1);
    expect($detected['EMAIL'])->toBe(1);
});

// -------------------------------------------------------------------------
// redactArray
// -------------------------------------------------------------------------

test('redactArray funciona recursivamente', function () {
    $input = [
        'message' => 'CPF 123.456.789-09',  // pii-allowlist (sintético, fixture do teste do redactor)
        'meta' => [
            'phone' => '(11) 98765-4321',
            'count' => 42,
        ],
    ];

    $output = $this->redactor->redactArray($input);

    expect($output['message'])->toBe('CPF [REDACTED:CPF]');
    expect($output['meta']['phone'])->toBe('[REDACTED:PHONE]');
    expect($output['meta']['count'])->toBe(42); // não-string preservado
});

// -------------------------------------------------------------------------
// Edge cases
// -------------------------------------------------------------------------

test('string vazia retorna vazia', function () {
    expect($this->redactor->redact(''))->toBe('');
});

test('string sem PII retorna idêntica', function () {
    $input = 'Faturamento de abril foi 30k bruto';
    expect($this->redactor->redact($input))->toBe($input);
});

test('detect em string vazia retorna array vazio', function () {
    expect($this->redactor->detect(''))->toBe([]);
});

it('UC-CXU-71 · telefone e CPF escritos com espaços também não vão para a IA', function (string $texto, string $tipo) {
    expect(app(PiiRedactor::class)->redact("liga no {$texto} por favor"))->toBe("liga no [REDACTED:{$tipo}] por favor");
})->with([
    ['(47) 98888 7777', 'PHONE'], ['47 98888 7777', 'PHONE'], ['47 9 8888 7777', 'PHONE'], ['55 47 98888 7777', 'PHONE'],
    ['529 982 247 25', 'CPF'], ['11 222 333 0001 81', 'CNPJ'], // pii-allowlist (números de exemplo, dígito verificador público)
]);

it('números separados por espaço que não são telefone nem CPF ficam como estão', function (string $texto) {
    expect(app(PiiRedactor::class)->redact($texto))->toBe($texto);
})->with(['medidas 100 200 300 40', 'pedido 30 1234 5678', 'cartela 2024 1234 5678 9012']);
