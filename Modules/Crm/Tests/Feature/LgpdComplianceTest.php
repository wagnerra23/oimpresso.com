<?php

declare(strict_types=1);

use App\Support\Privacy\PiiRedactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Crm\Entities\Campaign;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * LGPD do Crm (D7), medido por comportamento.
 *
 * - D7.b trilha de auditoria: criar e alterar campanha escreve no `activity_log`, sem o corpo
 *   da mensagem.
 * - D7.a PiiRedactor: redige CPF, e-mail e telefone e não mexe em texto sem PII.
 *
 * ⚠️ Medido no CT 100 em 2026-12-22: criar um `Schedule` NÃO grava nada no `activity_log`.
 * Ele usa `logFillable()` com `$guarded = ['id']` e sem `$fillable`, então a lista do que
 * logar é vazia e o `dontSubmitEmptyLogs()` descarta o registro. Outros 9 models do Crm têm
 * a mesma configuração (CrmCallLog, CrmContact, CrmContactPersonCommission, CrmMarketplace,
 * Leaduser, Proposal, ProposalTemplate, ScheduleLog, ScheduleUser). Só a Campaign, com
 * `logOnly([...])`, deixa trilha. O conserto muda o que entra na trilha (PII de contato),
 * por isso fica fora deste arquivo. Quando vier, o caso de trilha desses models entra aqui.
 *
 * Saíram em 2026-12-22 (auditoria Crm, T-02):
 * - "arquivo X importa PiiRedactor" e a varredura de `Log::emergency`: só conferiam texto no
 *   arquivo (§5 LC-11, presence-gate).
 * - `retention.php` e `module.json`: defendiam uma declaração sem consumidor. A purga automática
 *   foi descartada por [W] (§5 2026-07-27, `jana:retention-purge`).
 *
 * Tenant 98 (ADR 0358). NUNCA biz=4. Transação revertida.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
const LGPD_BIZ = 98;

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: o Crm requer o schema MySQL UltimatePOS.');
    }
    foreach (['business', 'activity_log', 'crm_campaigns'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente.");
        }
    }
    if (! \App\Business::whereKey(LGPD_BIZ)->exists()) {
        (new \App\Business)->forceFill(['id' => LGPD_BIZ, 'name' => 'Tenant fictício crm 98', 'currency_id' => 1,
            'owner_id' => (int) DB::table('users')->min('id')])->save();
    }
    config(['activitylog.enabled' => true]);
    $this->autor = EstoqueFixture::userId(LGPD_BIZ);
});

function lgpdTrilha(object $model): \Illuminate\Support\Collection
{
    return DB::table('activity_log')->where('subject_type', $model->getMorphClass())
        ->where('subject_id', $model->getKey())->orderBy('id')->get();
}

it('D7.b · criar e alterar campanha escreve a trilha sem o corpo da mensagem', function () {
    $campanha = Campaign::create([
        'business_id' => LGPD_BIZ, 'name' => 'Campanha LGPD', 'campaign_type' => 'email',
        'subject' => 'Assunto', 'email_body' => '<p>Corpo com contato@exemplo.com.br</p>',
        'contact_ids' => '[]', 'created_by' => $this->autor,
    ]);
    $campanha->update(['name' => 'Campanha LGPD renomeada']);

    $trilha = lgpdTrilha($campanha);
    expect($trilha->pluck('event')->all())->toBe(['created', 'updated']);
    expect($trilha->pluck('log_name')->unique()->all())->toBe(['crm.campaign']);

    $alterado = json_decode((string) $trilha->last()->properties, true);
    expect($alterado['attributes'])->toBe(['name' => 'Campanha LGPD renomeada']);
    foreach ($trilha as $linha) {
        expect((string) $linha->properties)->not->toContain('contato@exemplo.com.br');
    }
});

it('D7.a · PiiRedactor redige CPF brasileiro', function () {
    $output = app(PiiRedactor::class)->redact('erro processando contato CPF 123.456.789-09 inválido'); # pii-allowlist

    expect($output)->toContain('[REDACTED:CPF]')->and($output)->not->toContain('123.456.789-09'); # pii-allowlist
});

it('D7.a · PiiRedactor redige e-mail e telefone BR juntos', function () {
    $output = app(PiiRedactor::class)->redact('falha enviar pra cliente@exemplo.com.br (11) 98765-4321');

    expect($output)
        ->toContain('[REDACTED:EMAIL]')
        ->toContain('[REDACTED:PHONE]')
        ->and($output)
        ->not->toContain('cliente@exemplo.com.br')
        ->not->toContain('98765-4321');
});

it('D7.a · PiiRedactor preserva texto sem PII', function () {
    $input = 'Campaign sent successfully to 42 contacts';

    expect(app(PiiRedactor::class)->redact($input))->toBe($input);
});
