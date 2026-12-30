<?php

declare(strict_types=1);

// @covers-us US-ESTOQUE-097

use App\Notifications\AvisoDaLojaNotification;
use App\User;
use App\Utils\Util;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

/** As duas conferências de estoque avisam a equipe da plataforma, uma vez por dia, e só leem o estoque. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('mcp_alertas_eventos')->where('tipo', 'conferencia_estoque')->delete();

    /** Compra com duas devoluções iguais no mesmo segundo; devolve o número da compra. */
    $this->emDobro = function (int $biz, int $diasAtras = 0): int {
        $local = S::local($biz);
        $compra = (int) DB::table('purchase_lines')->where('id', S::lote(EstoqueFixture::singleProduct($biz), $local, 10))->value('transaction_id');
        $quando = now()->subDays($diasAtras);
        $devolucao = ['business_id' => $biz, 'location_id' => $local, 'type' => 'purchase_return', 'status' => 'final', 'return_parent_id' => $compra, 'transaction_date' => $quando,
            'total_before_tax' => 80, 'final_total' => 80, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0, 'created_at' => $quando, 'updated_at' => $quando];
        DB::table('transactions')->insert([$devolucao, $devolucao]);

        return $compra;
    };
    $this->avisos = fn (string $chave, int $biz) => DB::table('mcp_alertas_eventos')->where('chave_idempotencia', "conferencia_estoque:{$chave}:{$biz}:".now()->format('Y-m-d'))->get();
    $this->documentos = fn (int $biz): array => json_decode((string) ($this->avisos)('dobro', $biz)->sole()->metadata, true)['achados']['Devolução gravada duas vezes']['registros'] ?? [];
});

it('sem nada errado, as duas saem com 0 e não avisam', function () {
    // Tira do caminho, só nesta transação, o que outro teste tenha deixado na 98.
    DB::table('transactions')->where('business_id', $this->biz)->update(['type' => 'fora_do_teste']);
    DB::table('variation_location_details')->whereIn('product_id', DB::table('products')->where('business_id', $this->biz)->select('id'))->update(['qty_available' => 0]);

    expect(Artisan::call('estoque:conferir-filiais', ['--business' => $this->biz, '--avisar' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('Nada fora do lugar')
        ->and(Artisan::call('estoque:conferir-dobro', ['--business' => $this->biz, '--avisar' => true, '--desde' => '2099-01-01']))->toBe(0)
        ->and(Artisan::output())->toContain('Nenhum documento com sinal')
        ->and(DB::table('mcp_alertas_eventos')->where('tipo', 'conferencia_estoque')->count())->toBe(0);
});

it('documento em dobro avisa uma vez por dia, na lista e no sino só da equipe, e o caso antigo fica fora', function () {
    $equipe = User::factory()->create(['business_id' => $this->biz, 'status' => 'active']);
    $cliente = User::factory()->create(['business_id' => $this->vizinha, 'status' => 'active']);
    config(['constants.operator_business_id' => $this->biz, 'constants.administrator_usernames' => "{$equipe->username},{$cliente->username}"]);
    $sino = fn (User $u) => $u->notifications()->where('type', AvisoDaLojaNotification::class)->get();
    $antiga = ($this->emDobro)($this->biz, 10);
    $compra = ($this->emDobro)($this->biz);

    foreach ([1, 2] as $_) {
        expect(Artisan::call('estoque:conferir-dobro', ['--business' => $this->biz, '--avisar' => true]))->toBe(0);
    }

    $aviso = ($this->avisos)('dobro', $this->biz);
    expect($aviso)->toHaveCount(1)->and($aviso[0]->business_id)->toBeNull()
        ->and(($this->documentos)($this->biz))->toContain($compra)->not->toContain($antiga)
        ->and($sino($equipe))->toHaveCount(1)->and($sino($cliente))->toHaveCount(0)
        ->and(app(Util::class)->parseNotifications($sino($equipe))[0]['msg'])->toContain("mpresa {$this->biz} (");
});

it('o aviso de uma empresa não traz documento da outra', function () {
    $minha = ($this->emDobro)($this->biz);
    $dela = ($this->emDobro)($this->vizinha);

    expect(Artisan::call('estoque:conferir-dobro', ['--avisar' => true]))->toBe(0)
        ->and(($this->documentos)($this->biz))->toContain($minha)->not->toContain($dela)
        ->and(($this->documentos)($this->vizinha))->toContain($dela)->not->toContain($minha);
});

it('registro em filial de outra empresa avisa uma vez por dia', function () {
    S::produtoComSaldo(S::local($this->vizinha), 5);

    foreach ([1, 2] as $_) {
        expect(Artisan::call('estoque:conferir-filiais', ['--business' => $this->biz, '--avisar' => true]))->toBe(0);
    }
    $aviso = ($this->avisos)('filiais', $this->biz);
    expect($aviso)->toHaveCount(1)->and($aviso[0]->descricao)->toContain('documento em filial de outra empresa (purchase)');
});

it('as duas estão agendadas de madrugada e só rodam com a chave ligada', function (string $comando, string $hora) {
    $evento = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, "{$comando} --avisar"));

    expect($evento)->not->toBeNull()->and($evento->expression)->toBe($hora)->and($evento->runsInEnvironment('live'))->toBeTrue()
        ->and(config('estoque.conferencia_diaria.enabled'))->toBeFalse('a chave tem de nascer desligada');
    expect($evento->filtersPass(app()))->toBeFalse();
    config(['estoque.conferencia_diaria.enabled' => true]);
    expect($evento->filtersPass(app()))->toBeTrue();
})->with([['estoque:conferir-filiais', '45 4 * * *'], ['estoque:conferir-dobro', '50 4 * * *']]);

it('sem --avisar, a saída é a de antes e nada é gravado', function () {
    $compra = ($this->emDobro)($this->biz, 10); // sem a opção não há janela: o caso antigo aparece
    S::produtoComSaldo(S::local($this->vizinha), 5);
    $escritas = [];
    DB::listen(function ($q) use (&$escritas): void {
        if (! preg_match('/^\s*(select|show)\b/i', $q->sql)) {
            $escritas[] = $q->sql;
        }
    });

    expect(Artisan::call('estoque:conferir-dobro', ['--business' => $this->biz]))->toBe(1)
        ->and(Artisan::output())->toMatch('/Devolução gravada duas vezes\s+\|.*\b'.$compra.'\b/u')->toContain('Nada foi alterado')
        ->and(Artisan::call('estoque:conferir-filiais', ['--business' => $this->biz]))->toBe(1)
        ->and(Artisan::output())->toContain('saldo em filial de outra empresa')->toContain('Nada foi alterado')
        ->and($escritas)->toBe([]);
});
