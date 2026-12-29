<?php

declare(strict_types=1);

use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * UC-SUPRI-69: conta as vendas e compras que o campo de data adiantou ao salvar, pelo registro de atividade, e não altera nada.
 *
 * @covers-us US-ESTOQUE-016
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    DB::table('business')->whereIn('id', [S::BIZ, S::VIZINHA])->update(['time_zone' => 'America/Sao_Paulo']);
    $this->documento = fn (string $tipo, string $data, array $extra = []): Transaction => Transaction::findOrFail((int) DB::table('transactions')->insertGetId($extra + [
        'business_id' => S::BIZ, 'location_id' => S::local(), 'type' => $tipo, 'status' => $tipo === 'sell' ? 'final' : 'received', 'payment_status' => 'due', 'contact_id' => S::fornecedor(),
        'transaction_date' => $data, 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => EstoqueFixture::userId(S::BIZ), 'created_at' => $data, 'updated_at' => $data]));
    /** Salva a edição como a tela: muda a data (ou não) e deixa o registro "edited". */
    $this->salvar = function (Transaction $t, mixed ...$datas): Transaction {
        foreach ($datas as $data) {
            $antes = Transaction::find($t->id);
            $data === null ?: $t->update(['transaction_date' => $data]);
            app(TransactionUtil::class)->activityLog($t, 'edited', $antes);
        }

        return $t;
    };
    $this->medir = function (int $empresa = S::BIZ): array {
        expect(Artisan::call('documentos:datas-deslocadas', ['--business' => [$empresa], '--json' => true]))->toBe(0);

        return json_decode(Artisan::output(), true)['empresas'][$empresa] ?? [];
    };
    /** Só o que este teste acrescentou à empresa fictícia. */
    $this->antes = ($this->medir)();
    $this->acrescentou = fn (string $tipo): array => collect(($this->medir)()[$tipo] ?? [])->map(fn (int $n, string $c) => $c === 'maior_em_horas' ? $n : $n - ($this->antes[$tipo][$c] ?? 0))->all();
});

it('UC-SUPRI-69 · conta a data adiantada uma ou mais vezes, a que mudou de dia e de mês, e deixa fora a que a pessoa escolheu', function () {
    $de = fn (string $tipo, string $data, mixed ...$edicoes) => ($this->salvar)(($this->documento)($tipo, $data), ...$edicoes);
    $de('sell', '2026-12-10 10:15:37', '2026-12-10 13:15:00');                                  // uma vez, mesmo dia (os segundos se perdem no campo)
    $de('sell', '2026-11-30 22:40:00', '2026-12-01 01:40:00', '2026-12-01 04:40:00');           // duas vezes: outro dia e outro mês
    $de('sell', '2026-12-20 22:40:00', '2026-12-21 01:40:00', '2026-12-20 22:40:00');           // a pessoa corrigiu: não conta
    $de('sell', '2026-12-20 09:00:00', '2026-12-18 14:20:00');                                  // data escolhida: não conta
    $de('sell', '2026-12-20 09:00:00', null);                                                   // editada sem mexer na data
    $de('sell', '2026-12-20 09:00:00', \Carbon\Carbon::parse('2026-12-20 09:00:00', 'America/Sao_Paulo')); // a mesma hora: nada mudou
    // Registro com a hora em UTC (`Z`), a mesma edição: 09h00 vira 12h00, que ali está escrito 15h00.
    $emUtc = $de('sell', '2026-12-20 09:00:00', '2026-12-20 12:00:00');
    DB::table('activity_log')->where('subject_id', $emUtc->id)->where('subject_type', Transaction::class)->where('description', 'updated')
        ->update(['properties' => json_encode(['attributes' => ['transaction_date' => '2026-12-20T15:00:00.000000Z'], 'old' => ['transaction_date' => '2026-12-20 09:00:00']])]);
    $fora = $de('sell', '2026-12-20 09:00:00', '2026-12-20 12:00:00');
    DB::table('transactions')->where('id', $fora->id)->update(['transaction_date' => '2026-12-20 09:00:00']); // acertada por fora do registro
    $de('purchase', '2026-12-05 23:00:00', '2026-12-06 02:00:00');
    ($this->salvar)(($this->documento)('purchase', '2026-12-05 12:50:00', ['created_at' => '2026-12-05 10:03:00']), null); // nasceu adiantada no formulário antigo
    ($this->documento)('sell', '2026-12-05 12:50:00', ['created_at' => '2026-12-05 10:03:00']);                             // nunca editada
    ($this->documento)('sell', '2026-12-05 12:50:00')->update(['payment_status' => 'paid']);                                 // só recebeu

    $fotografia = fn () => [DB::table('transactions')->where('business_id', S::BIZ)->orderBy('id')->get()->toJson(), DB::table('activity_log')->count()];
    $antes = $fotografia();
    expect(($this->acrescentou)('sell'))->toBe(['editadas' => 8, 'deslocadas' => 3, 'mais_de_uma_vez' => 1, 'mudaram_de_dia' => 1, 'mudaram_de_mes' => 1, 'maior_em_horas' => 6, 'suspeitas_sem_registro' => 0])
        ->and(($this->acrescentou)('purchase'))->toBe(['editadas' => 2, 'deslocadas' => 1, 'mais_de_uma_vez' => 0, 'mudaram_de_dia' => 1, 'mudaram_de_mes' => 0, 'maior_em_horas' => 3, 'suspeitas_sem_registro' => 1])
        ->and($fotografia())->toBe($antes);

    // A tabela traz só a empresa e contagens.
    expect(Artisan::call('documentos:datas-deslocadas', ['--business' => [S::BIZ]]))->toBe(0);
    expect(Artisan::output())->toMatch('/\| 98 +\| Vendas +\|/')->toContain('O registro de mudança de data começa em')->toContain('nada foi alterado');
});

it('UC-SUPRI-69 · a diferença é a do fuso de cada empresa: 4 horas em Manaus', function () {
    DB::table('business')->where('id', S::BIZ)->update(['time_zone' => 'America/Manaus']);
    $this->antes = ($this->medir)();
    ($this->salvar)(($this->documento)('sell', '2026-12-10 10:00:00'), '2026-12-10 14:00:00');
    ($this->salvar)(($this->documento)('sell', '2026-12-10 10:00:00'), '2026-12-10 13:00:00'); // três horas ali não é o defeito
    expect(($this->acrescentou)('sell'))->toMatchArray(['editadas' => 2, 'deslocadas' => 1, 'maior_em_horas' => 4]);
    // [T0] Medir uma empresa não traz a vizinha.
    expect(array_keys(json_decode((string) (Artisan::call('documentos:datas-deslocadas', ['--business' => [S::VIZINHA], '--json' => true]) === 0 ? Artisan::output() : ''), true)['empresas']))->not->toContain(S::BIZ);
});
