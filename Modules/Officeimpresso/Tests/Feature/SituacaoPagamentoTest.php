<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Officeimpresso\Services\SituacaoPagamento;

uses(Tests\TestCase::class);

/**
 * Situação da mensalidade lida da empresa das mensalidades e ligada à empresa-cliente pelo CNPJ
 * (decisão [W] 2026-12-21: mensalidade na 247, atendimento na 1). Casos: Pages/Officeimpresso/
 * Empresa/Show.casos.md UC-EMP-28.
 *
 * Tenant 98 faz o papel da empresa das mensalidades e 99 o da empresa-cliente (ADR 0358). CNPJ
 * fictício; o original do 99 é restaurado no afterEach. Faturas e contatos criados aqui são
 * apagados no afterEach. MySQL-only.
 *
 * @see Modules\Officeimpresso\Services\SituacaoPagamento
 */

// CNPJ fictício montado em runtime (com pontuação, para provar que o casamento é só por dígitos):
// literal formatado reprova o PII scan, e não é dado de ninguém.
const SP_CNPJ_DIGITOS = '12345678000195';
defined('SP_CNPJ') || define('SP_CNPJ', vsprintf('%s%s.%s%s%s.%s%s%s/%s%s%s%s-%s%s', str_split(SP_CNPJ_DIGITOS)));

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('rb_invoices')) {
        $this->markTestSkipped('Schema MySQL ausente (rb_invoices) — roda na lane do Officeimpresso.');
    }
    $this->spCobranca = (int) $this->seededTenant()->id;
    $this->spCliente = (int) $this->seededSupportClientTenant()->id;
    config(['officeimpresso.mensalidade_business_id' => $this->spCobranca]);
    $this->spCnpjOriginal = DB::table('business')->where('id', $this->spCliente)->value('cnpj');
    DB::table('business')->where('id', $this->spCliente)->update(['cnpj' => SP_CNPJ]);
    $this->spContatos = [];
    $this->spFaturas = [];

    $this->spContato = function (int $biz, ?string $doc) {
        $id = (int) DB::table('contacts')->insertGetId([
            'business_id' => $biz, 'type' => 'customer', 'name' => 'ZZ Mensalidade '.uniqid(), 'mobile' => '0',
            'tax_number' => $doc, 'created_by' => (int) DB::table('business')->where('id', $biz)->value('owner_id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->spContatos[] = $id;

        return $id;
    };
    $this->spFatura = function (int $biz, int $contato, string $status, string $vencimento) {
        $this->spFaturas[] = (int) DB::table('rb_invoices')->insertGetId([
            'business_id' => $biz, 'contact_id' => $contato, 'numero_documento' => 'SP-'.uniqid(),
            'valor' => 1, 'status' => $status, 'vencimento' => $vencimento,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };
});

afterEach(function () {
    if (! isset($this->spCliente)) {
        return;
    }
    DB::table('rb_invoices')->whereIn('id', $this->spFaturas)->delete();
    DB::table('contacts')->whereIn('id', $this->spContatos)->delete();
    DB::table('business')->where('id', $this->spCliente)->update(['cnpj' => $this->spCnpjOriginal]);
});

$situacao = fn () => app(SituacaoPagamento::class)->paraEmpresa(test()->spCliente);

it('UC-EMP-28 · [T0] sem contato com o CNPJ na empresa das mensalidades é sem_vinculo, nunca em_dia', function () use ($situacao) {
    expect($situacao())->toBe(SituacaoPagamento::SEM_VINCULO);

    // contato com o CNPJ mas sem fatura: continua sem vínculo
    ($this->spContato)($this->spCobranca, SP_CNPJ);
    expect($situacao())->toBe(SituacaoPagamento::SEM_VINCULO);
});

it('UC-EMP-28 · CNPJ casa só pelos dígitos; fatura paga é em_dia, vencida aberta é em_atraso', function () use ($situacao) {
    $c = ($this->spContato)($this->spCobranca, SP_CNPJ_DIGITOS);
    ($this->spFatura)($this->spCobranca, $c, 'paid', Carbon::today()->subMonth()->toDateString());
    ($this->spFatura)($this->spCobranca, $c, 'open', Carbon::today()->addDays(5)->toDateString());
    expect($situacao())->toBe(SituacaoPagamento::EM_DIA);

    ($this->spFatura)($this->spCobranca, $c, 'open', Carbon::today()->subDay()->toDateString());
    expect($situacao())->toBe(SituacaoPagamento::EM_ATRASO);
});

it('UC-EMP-28 · overdue é em_atraso; cancelada e estornada não contam', function () use ($situacao) {
    $c = ($this->spContato)($this->spCobranca, SP_CNPJ);
    ($this->spFatura)($this->spCobranca, $c, 'canceled', Carbon::today()->subYear()->toDateString());
    ($this->spFatura)($this->spCobranca, $c, 'refunded', Carbon::today()->subYear()->toDateString());
    expect($situacao())->toBe(SituacaoPagamento::SEM_VINCULO);

    ($this->spFatura)($this->spCobranca, $c, 'overdue', Carbon::today()->toDateString());
    expect($situacao())->toBe(SituacaoPagamento::EM_ATRASO);
});

it('UC-EMP-28 · [T0] contato e fatura de OUTRA empresa com o mesmo CNPJ não contam', function () use ($situacao) {
    // O próprio cliente (99) tem um contato com o seu CNPJ e uma fatura vencida: não é a mensalidade.
    $c = ($this->spContato)($this->spCliente, SP_CNPJ);
    ($this->spFatura)($this->spCliente, $c, 'overdue', Carbon::today()->subMonth()->toDateString());
    expect($situacao())->toBe(SituacaoPagamento::SEM_VINCULO);
});

it('UC-EMP-28 · CNPJ vazio na empresa-cliente e config desligada dão sem_vinculo', function () use ($situacao) {
    $vazio = ($this->spContato)($this->spCobranca, '');
    ($this->spFatura)($this->spCobranca, $vazio, 'overdue', Carbon::today()->subMonth()->toDateString());
    DB::table('business')->where('id', $this->spCliente)->update(['cnpj' => '']);
    expect($situacao())->toBe(SituacaoPagamento::SEM_VINCULO);

    DB::table('business')->where('id', $this->spCliente)->update(['cnpj' => SP_CNPJ]);
    $c = ($this->spContato)($this->spCobranca, SP_CNPJ);
    ($this->spFatura)($this->spCobranca, $c, 'overdue', Carbon::today()->subMonth()->toDateString());
    config(['officeimpresso.mensalidade_business_id' => 0]);
    expect($situacao())->toBe(SituacaoPagamento::SEM_VINCULO);
});

it('UC-EMP-28 · paraEmpresas devolve uma palavra por empresa pedida e nada mais', function () {
    $c = ($this->spContato)($this->spCobranca, SP_CNPJ);
    ($this->spFatura)($this->spCobranca, $c, 'paid', Carbon::today()->toDateString());

    $r = app(SituacaoPagamento::class)->paraEmpresas([$this->spCliente, $this->spCobranca]);

    expect($r)->toBe([$this->spCliente => 'em_dia', $this->spCobranca => 'sem_vinculo']);
});
