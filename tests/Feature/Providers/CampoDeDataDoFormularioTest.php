<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O campo de data de um formulário traz a hora certa. `@format_datetime` soma 3 horas de propósito nas listas e nos recibos
 * (ADR 0066); no campo, a soma ia para o banco, e cada salvamento somava de novo. Empresa 98.
 *
 * @covers-us US-ESTOQUE-016
 */
uses(DatabaseTransactions::class);

/** O valor do campo no formulário. */
function campoDeData(string $html, string $nome): string
{
    expect(preg_match('/<input[^>]*name="'.$nome.'"[^>]*>/', $html, $m))->toBe(1, "sem o campo {$nome}");

    return preg_match('/value="([^"]*)"/', $m[0], $v) === 1 ? $v[1] : '';
}

afterEach(fn () => \Carbon\Carbon::setTestNow());

it('UC-SUPRI-68 · despesa, agenda do CRM e desconto no extrato abrem com a data gravada, e a nova com a de agora', function () {
    if (! Schema::hasTable('crm_schedules') || ! Schema::hasTable('transactions')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com CRM ausente.');
    }
    $this->withoutVite();
    $empresa = $this->seededTenant();
    $biz = (int) $empresa->id;
    $quem = $this->usuarioComPermissoes(['superadmin', 'expense.add', 'expense.edit', 'access_all_locations', 'crm.access_all_schedule'], $empresa);
    $quem->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => "Admin#{$biz}", 'business_id' => $biz, 'guard_name' => 'web']));
    $this->actingAs($quem);
    $dados = \App\Business::findOrFail($biz);
    $dados->date_format = 'd/m/Y';
    $dados->time_format = 24;
    session(['user.business_id' => $biz, 'user.id' => $quem->id, 'business' => $dados, 'business_timezone' => 'America/Sao_Paulo',
        'currency' => ['id' => (int) $dados->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => 'Contato S68', 'mobile' => '0', 'contact_id' => 'S68-'.uniqid(),
        'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
    $lancamento = fn (string $tipo): int => (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => $tipo, 'status' => 'final', 'payment_status' => 'due',
        'contact_id' => $contato, 'transaction_date' => '2026-12-20 22:40:00', 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
    $agenda = (int) DB::table('crm_schedules')->insertGetId(['business_id' => $biz, 'contact_id' => $contato, 'title' => 'Retorno S68', 'status' => 'scheduled', 'schedule_type' => 'call', 'notify_via' => json_encode(['mail' => 1, 'sms' => 0]), 'notify_type' => 'hour',
        'start_datetime' => '2026-12-20 22:40:00', 'end_datetime' => '2026-12-20 23:10:00', 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
    $abrir = fn (string $rota): string => (string) $this->get($rota)->assertOk()->getContent();

    expect(campoDeData($abrir('/expenses/'.$lancamento('expense').'/edit'), 'transaction_date'))->toBe('20/12/2026 22:40')
        ->and(campoDeData($abrir('/ledger-discount/'.$lancamento('ledger_discount').'/edit'), 'date'))->toBe('20/12/2026 22:40');
    $html = $abrir("/crm/follow-ups/{$agenda}/edit");
    expect([campoDeData($html, 'start_datetime'), campoDeData($html, 'end_datetime')])->toBe(['20/12/2026 22:40', '20/12/2026 23:10']);

    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-28 21:33:00', 'America/Sao_Paulo'));
    expect(campoDeData((string) $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/expenses/create')->assertOk()->getContent(), 'transaction_date'))->toBe('28/12/2026 21:33');
});

it('UC-SUPRI-68 · nenhum formulário volta a preencher data e hora com as 3 horas a mais', function () {
    // Ponto, turno e folha mexem na jornada de gente: ficam como estão até haver decisão.
    $esperam = ['attendance/edit.blade.php', 'attendance/shift_modal.blade.php', 'payroll/payment_row.blade.php', 'reminder/create.blade.php', 'report/product_sell_report.blade.php'];
    $achados = [];
    foreach ([...glob(base_path('Modules/*/Resources/views'), GLOB_ONLYDIR), resource_path('views')] as $raiz) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS)) as $arquivo) {
            $caminho = str_replace('\\', '/', (string) $arquivo);
            if (! str_ends_with($caminho, '.blade.php') || array_filter($esperam, fn (string $e) => str_ends_with($caminho, $e)) !== []) {
                continue;
            }
            if (preg_match('/(Form::(text|input|hidden)|<input)[^\n]*@format_(datetime|time)\(/', (string) file_get_contents($caminho)) === 1) {
                $achados[] = str_replace(str_replace('\\', '/', base_path()).'/', '', $caminho);
            }
        }
    }
    expect($achados)->toBe([]);
});
