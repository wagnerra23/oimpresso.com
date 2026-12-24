<?php

declare(strict_types=1);

use App\Domain\Fsm\Exceptions\InvalidActionForCurrentStageException;
use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\Transaction;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Tests\Support\DadosGravados;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, WithSeededTenant::class);

/**
 * P21: várias telas concluem a mesma OS no mesmo instante e nasce uma venda só.
 *
 * São processos de verdade, cada um com a sua conexão, então os dados precisam estar gravados: sem
 * DatabaseTransactions, e o `afterEach` apaga tudo o que o teste criou.
 *
 * @covers-us US-OFICINA-050
 */
beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Precisa da extensão pcntl para abrir as telas ao mesmo tempo.');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->gravados = new DadosGravados();
    $this->f = new OficinaFixture($this);
});

afterEach(function () {
    if (isset($this->gravados)) {
        $this->f->ligar();
        $this->gravados->apagar();
    }
});

/** Abre a OS em $telas processos, espera todos ficarem prontos e aperta o botão junto. @return list<string> o que cada um respondeu */
function telasAoMesmoTempo(int $telas, int $os, Closure $apertar): array
{
    $pasta = sys_get_temp_dir().'/telas'.uniqid();
    mkdir($pasta);
    DB::disconnect();
    $filhos = [];
    foreach (range(1, $telas) as $n) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            try {
                DB::purge();
                $tela = ServiceOrder::query()->findOrFail($os);
                touch("{$pasta}/pronta{$n}");
                for ($i = 0; count(glob("{$pasta}/pronta*")) < $telas && $i < 5000; $i++) {
                    usleep(1000);
                }
                $apertar($tela);
                $resposta = 'ok';
            } catch (Throwable $e) {
                $resposta = $e instanceof InvalidActionForCurrentStageException ? 'recusada' : $e::class.': '.$e->getMessage();
            }
            file_put_contents("{$pasta}/resposta{$n}", $resposta);
            posix_kill(getmypid(), SIGKILL); // sai sem rodar o encerramento do PHPUnit, que é do processo pai
        }
        $filhos[] = $pid;
    }
    foreach ($filhos as $pid) {
        pcntl_waitpid($pid, $situacao);
    }
    DB::reconnect();
    $respostas = array_map(fn (int $n) => (string) @file_get_contents("{$pasta}/resposta{$n}"), range(1, $telas));
    array_map('unlink', glob("{$pasta}/*"));
    rmdir($pasta);
    sort($respostas);

    return $respostas;
}

it('P21 · seis telas concluem a mesma OS ao mesmo tempo: uma venda, as outras avisadas', function (array $funcoes, bool $comPeca) {
    $this->f->ligar(...$funcoes);
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    if (! $comPeca) {
        $this->deleteJson("/oficina-auto/ordens-servico/{$os}/items/{$itens['peca']}")->assertSuccessful();
    }
    $this->f->ate($os, 'em_execucao');
    $antes = $this->f->saldo();

    $respostas = telasAoMesmoTempo(6, $os, fn (ServiceOrder $tela) => app(ExecuteStageActionService::class)->execute($tela, 'concluir_servico', $this->f->gerente));

    $vendas = Transaction::query()->where('business_id', $this->f->biz)->where('os_ref', 'like', "SO-{$os}%")->get();
    expect($vendas)->toHaveCount(1)
        ->and((float) $vendas[0]->final_total)->toBe($comPeca ? 480.0 : 180.0)
        ->and((int) $this->f->linha($os)->transaction_id)->toBe((int) $vendas[0]->id)
        ->and($this->f->saldo())->toBe($antes - ($comPeca ? 2.0 : 0.0))
        ->and($respostas)->toBe(['ok', ...array_fill(0, 5, 'recusada')])
        ->and(DB::table('sale_stage_history as h')->join('sale_stage_actions as a', 'a.id', '=', 'h.action_id')->where('h.business_id', $this->f->biz)
            ->where('h.transaction_id', $os)->where('a.key', 'concluir_servico')->count())->toBe(1);
})->with([
    'venda, só mão de obra' => [['venda'], false],
    'venda, com peça de estoque' => [['venda'], true],
    'cobrança dividida' => [['cobranca'], false],
    'sem função ligada' => [[], false],
]);

it('P21 · OS fora do fluxo de etapas, concluída pelo formulário em várias telas, também gera uma venda só', function () {
    $this->f->ligar('venda');
    $os = $this->f->os();
    $itens = $this->f->orcar($os);
    $this->deleteJson("/oficina-auto/ordens-servico/{$os}/items/{$itens['peca']}")->assertSuccessful();
    DB::table('service_orders')->where('id', $os)->update(['current_stage_id' => null]);

    $respostas = telasAoMesmoTempo(6, $os, fn (ServiceOrder $tela) => $tela->update(['status' => 'concluida']));

    expect(Transaction::query()->where('business_id', $this->f->biz)->where('os_ref', "SO-{$os}")->count())->toBe(1)
        ->and((float) $this->f->venda($os)->final_total)->toBe(180.0)
        ->and($respostas)->toBe(array_fill(0, 6, 'ok'));
});

it('P21 · tela aberta antes da conclusão recebe aviso claro, não erro', function () {
    $this->f->ligar('venda');
    [$os] = $this->f->osOrcada('em_execucao');
    $velha = ServiceOrder::query()->findOrFail($os);
    $this->f->acao($os, 'concluir_servico')->assertOk();

    expect(fn () => app(ExecuteStageActionService::class)->execute($velha, 'concluir_servico', $this->f->gerente))
        ->toThrow(InvalidActionForCurrentStageException::class, 'já mudou de etapa em outra tela');
});
