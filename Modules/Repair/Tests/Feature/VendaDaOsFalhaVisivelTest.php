<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Services\VendaDaOs;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\WithSeededTenant;

/**
 * Lote 3.3 do Repair — quando a venda da OS falha, o usuário fica sabendo.
 *
 * Antes a falha do `VendaDaOs::criar` virava só `Log::error`, com a mensagem crua da exceção, e a
 * OS ficava "pronta" sem venda. Agora: a mudança de status continua valendo, o aviso vai para a
 * sessão (`error`, que o toast global mostra) e o log passa pelo PiiRedactor.
 *
 * Tenant 98 (WithSeededTenant), transação revertida no fim. Dados de exemplo fictícios.
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null) {
        $this->markTestSkipped($motivo);
    }
    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->user = Fx::usuario($this->biz);
    Fx::sessao($this->biz, (int) $this->user->id);
    $this->contato = Fx::cliente($this->biz, (int) $this->user->id);
    $this->aberto = Fx::status($this->biz, 'Aberto FVV');
    $this->pronto = Fx::status($this->biz, 'Pronto FVV');
    DB::table('repair_statuses')->where('id', $this->pronto)->update(['is_completed_status' => 1]);
    $this->osId = Fx::os($this->biz, $this->contato, $this->aberto, (int) $this->user->id);
});

/** `VendaDaOs` é final: em vez de mock, o container entrega uma exceção ao ser resolvido. */
function vdfFalha(string $mensagem): void
{
    app()->bind(VendaDaOs::class, fn () => throw new RuntimeException($mensagem));
}

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('a falha da venda vira aviso na sessão e a OS muda de status mesmo assim', function () {
    vdfFalha('falhou');

    JobSheet::query()->findOrFail($this->osId)->update(['status_id' => $this->pronto]);

    expect((int) DB::table('repair_job_sheets')->where('id', $this->osId)->value('status_id'))->toBe($this->pronto)
        ->and((string) session('error'))->toContain("OS-{$this->osId}")
        ->and((string) session('error'))->toContain('a venda dela não foi criada');
});

it('o log da falha não grava e-mail nem telefone da mensagem da exceção', function () {
    vdfFalha('cliente ficticio@exemplo.com.br (48) 99876-5432 sem cadastro');
    $gravado = null;
    Log::listen(function ($evento) use (&$gravado) {
        if ($evento->level === 'error' && str_contains($evento->message, 'falha ao criar Transaction derivada')) {
            $gravado = (string) ($evento->context['error'] ?? '');
        }
    });

    JobSheet::query()->findOrFail($this->osId)->update(['status_id' => $this->pronto]);

    expect($gravado)->not->toBeNull()
        ->and($gravado)->not->toContain('ficticio@exemplo.com.br')
        ->and($gravado)->not->toContain('99876-5432')
        ->and($gravado)->toContain('[REDACTED:');
});

it('controle: mudar para um status que não conclui não chama a venda nem avisa', function () {
    vdfFalha('não deveria ser chamado');
    $outro = Fx::status($this->biz, 'Em bancada FVV');

    JobSheet::query()->findOrFail($this->osId)->update(['status_id' => $outro]);

    expect(session('error'))->toBeNull();
});
