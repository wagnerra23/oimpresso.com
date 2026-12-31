<?php

declare(strict_types=1);

use App\Domain\Fsm\Exceptions\InvalidActionForCurrentStageException;
use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\Transaction;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Modules\OficinaAuto\Services\Recursos\CicloDaOs;
use Tests\Support\DadosGravados;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, WithSeededTenant::class);

/**
 * P21: várias telas concluem a mesma OS no mesmo instante e nasce uma venda só.
 * M34 e P16: uma conclui enquanto a outra cancela, lança item, dá desconto ou separa a peça.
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

/**
 * Uma tela de cada lado, na ordem que falhava: a primeira faz a parte dela e segura a gravação por um instante; a
 * segunda abre a OS ainda como estava e grava. @return array{0:string,1:string} o que cada tela respondeu
 */
function umaLogoDepoisDaOutra(Closure $primeira, Closure $segunda): array
{
    $pasta = sys_get_temp_dir().'/duas'.uniqid();
    mkdir($pasta);
    DB::disconnect();
    $filhos = [];
    foreach ([$primeira, $segunda] as $n => $tela) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            try {
                DB::purge();
                if ($n === 0) {
                    $resposta = DB::transaction(function () use ($tela, $pasta): string {
                        $r = (string) $tela();
                        touch("{$pasta}/segurando");
                        // Só solta depois que a segunda leu a OS: com tempo fixo, em máquina lenta ela lia a OS já gravada e o teste
                        // media outra coisa. Quem só lê a OS com a trava não avisa; para esses vale o limite.
                        for ($i = 0; ! file_exists("{$pasta}/leu") && $i < 3000; $i++) {
                            usleep(1000);
                        }
                        usleep(600000);

                        return $r;
                    });
                } else {
                    for ($i = 0; ! file_exists("{$pasta}/segurando") && $i < 10000; $i++) {
                        usleep(1000);
                    }
                    ServiceOrder::retrieved(fn () => touch("{$pasta}/leu"));
                    $resposta = (string) $tela();
                }
            } catch (Throwable $e) {
                $resposta = $e::class.': '.$e->getMessage();
            }
            file_put_contents("{$pasta}/resposta{$n}", $resposta);
            posix_kill(getmypid(), SIGKILL);
        }
        $filhos[] = $pid;
    }
    foreach ($filhos as $pid) {
        pcntl_waitpid($pid, $situacao);
    }
    DB::reconnect();
    $respostas = [(string) @file_get_contents("{$pasta}/resposta0"), (string) @file_get_contents("{$pasta}/resposta1")];
    array_map('unlink', glob("{$pasta}/*"));
    rmdir($pasta);

    return $respostas;
}

function vendasEmPe(OficinaFixture $f, int $os): int
{
    return Transaction::query()->where('business_id', $f->biz)->where('os_ref', 'like', "SO-{$os}%")->where('status', '!=', 'cancelled')->count();
}

describe('UC-OSH-44 · M34 · duas pessoas na mesma OS', function () {
    beforeEach(function () {
        $this->f->ligar('controle', 'pecas', 'venda', 'orcamento');
        [$this->os, $this->itens] = $this->f->osOrcada('em_execucao');
        $l = $this->f->linha($this->os);
        // Como a tela faz: manda a versão que a pessoa abriu. Sem ela, um pedido que chega atrasado lê a OS já concluída, e
        // cancelar OS concluída é permitido com a função de controle: o teste mediria outra coisa.
        $versao = app(CicloDaOs::class)->versao(ServiceOrder::query()->findOrFail($this->os));
        $this->cancelar = fn (): string => (string) $this->put("/oficina-auto/ordens-servico/{$this->os}", ['vehicle_id' => $l->vehicle_id, 'status' => 'cancelada', 'versao' => $versao])->getSession()->get('status')['success'];
        $this->concluir = fn (): string => (string) $this->f->acao($this->os, 'concluir_servico')->status();
        $this->itemNovo = fn (): string => (string) $this->postJson("/oficina-auto/ordens-servico/{$this->os}/items", ['tipo' => 'mao_obra', 'descricao' => 'Alinhamento', 'quantidade' => 1, 'valor_unitario' => 90])->status();
    });

    it('cancelar pela edição e concluir juntos: a OS cancelada não fica com venda nem perde peça', function () {
        $antes = $this->f->saldo() + (float) $this->f->ficha($this->itens['peca'])?->reservado_qtd;

        $r = umaLogoDepoisDaOutra($this->cancelar, $this->concluir);

        expect($r)->toBe(['1', '422'])->and($this->f->linha($this->os)->status)->toBe('cancelada')
            ->and(vendasEmPe($this->f, $this->os))->toBe(0)->and($this->f->saldo())->toBe($antes);
    });

    it('concluir e cancelar pela edição juntos: quem cancelou é avisado, a venda fica de pé e a peça sai uma vez', function () {
        $antes = $this->f->saldo() + (float) $this->f->ficha($this->itens['peca'])?->reservado_qtd;

        $r = umaLogoDepoisDaOutra($this->concluir, $this->cancelar);

        expect($r)->toBe(['200', '0'])->and($this->f->linha($this->os)->status)->toBe('concluida')
            ->and(vendasEmPe($this->f, $this->os))->toBe(1)->and($this->f->saldo())->toBe($antes - 2.0);
    });

    it('concluir e lançar item juntos: o item não entra calado numa OS já cobrada', function () {
        $r = umaLogoDepoisDaOutra($this->concluir, $this->itemNovo);

        $total = (float) DB::table('oficina_service_order_items')->where('service_order_id', $this->os)->whereNull('deleted_at')->sum('valor_total');
        expect($r)->toBe(['200', '422'])->and((float) $this->f->venda($this->os)->final_total)->toBe($total);
    });

    it('lançar item e concluir juntos: o item entra e é cobrado', function () {
        $r = umaLogoDepoisDaOutra($this->itemNovo, $this->concluir);

        $total = (float) DB::table('oficina_service_order_items')->where('service_order_id', $this->os)->whereNull('deleted_at')->sum('valor_total');
        expect($r[0])->toBe('201')->and($r[1])->toBeIn(['200', '422'])
            ->and($r[1] === '422' ? $total : (float) $this->f->venda($this->os)->final_total)->toBe($total);
    });

    it('dois descontos juntos pela primeira vez: vale um deles, sem erro', function () {
        $desconto = fn (int $v) => fn (): string => (string) $this->f->fazer('post', $this->os, 'desconto', ['valor' => $v, 'motivo' => 'Cliente antigo'])->status();
        $cheio = (float) DB::table('oficina_service_order_items')->where('service_order_id', $this->os)->whereNull('deleted_at')->sum('valor_total');

        expect(umaLogoDepoisDaOutra($desconto(10), $desconto(20)))->toBe(['200', '200'])
            ->and((float) DB::table('oficina_service_order_items')->where('service_order_id', $this->os)->whereNull('deleted_at')->sum('valor_total'))->toBe($cheio - 20);
    });
});

describe('UC-OSH-44 · P16 · separar a peça em duas telas', function () {
    beforeEach(function () {
        $this->f->ligar('controle', 'pecas');
        $this->os = $this->f->os();
        $this->itens = $this->f->orcar($this->os);
        $this->separar = fn (): string => (string) $this->f->fazer('post', $this->os, 'separar')->status();
    });

    it('tira do saldo uma vez só, com ou sem ficha do item', function (bool $comFicha) {
        if ($comFicha) {
            app(Modules\OficinaAuto\Services\Recursos\FichaDaOs::class)->salvarItem(Modules\OficinaAuto\Entities\ServiceOrderItem::findOrFail($this->itens['peca']), ['garantia_dias' => 90]);
        }
        $antes = $this->f->saldo();

        expect(umaLogoDepoisDaOutra($this->separar, $this->separar))->toBe(['200', '200'])
            ->and($this->f->saldo())->toBe($antes - 2.0)->and((float) $this->f->ficha($this->itens['peca'])->reservado_qtd)->toBe(2.0);
    })->with(['com garantia no item' => [true], 'item sem ficha' => [false]]);

    it('separar e cancelar juntos não deixa peça presa na OS cancelada', function () {
        $antes = $this->f->saldo();
        $cancelar = fn (): string => (string) $this->f->acao($this->os, 'cancelar_os')->status();

        expect(umaLogoDepoisDaOutra($cancelar, $this->separar))->toBe(['200', '422'])
            ->and($this->f->saldo())->toBe($antes)->and((float) $this->f->ficha($this->itens['peca'])?->reservado_qtd)->toBe(0.0);
    });

    it('sem a função controle, separar logo depois de cancelar também não prende a peça', function () {
        $this->f->ligar('pecas');
        $antes = $this->f->saldo();
        $cancelar = fn (): string => (string) $this->f->acao($this->os, 'cancelar_os')->status();

        expect(umaLogoDepoisDaOutra($cancelar, $this->separar))->toBe(['200', '422'])
            ->and($this->f->saldo())->toBe($antes)->and((float) $this->f->ficha($this->itens['peca'])?->reservado_qtd)->toBe(0.0);
    });

    it('com a peça em dois locais, duas telas tiram de cada um uma vez só', function () {
        $segundo = Tests\Support\EstoqueFixture::locationId($this->f->biz, '-OFX2');
        Tests\Support\EstoqueFixture::setStock($this->f->peca, 0, $this->f->loc, 1);
        Tests\Support\EstoqueFixture::setStock($this->f->peca, 0, $segundo, 4);

        expect(umaLogoDepoisDaOutra($this->separar, $this->separar))->toBe(['200', '200'])
            ->and($this->f->saldo() + Tests\Support\EstoqueFixture::currentStock($this->f->peca, 0, $segundo))->toBe(3.0)
            ->and((float) $this->f->ficha($this->itens['peca'])->reservado_qtd)->toBe(2.0);
    });
});
