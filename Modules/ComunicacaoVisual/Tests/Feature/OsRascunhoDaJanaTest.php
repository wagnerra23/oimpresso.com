<?php

declare(strict_types=1);

use App\Services\FeatureFlagService;
use App\Services\Jana\RascunhosAoLado;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Http\Controllers\OrdemController;
use Modules\Jana\Ai\Tools\Rascunho\PreencherAoLadoTool;
use Modules\Jana\Http\Controllers\TelaUnicaController;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\WithSeededTenant;

/**
 * Etapa 2 da tela única na OS da gráfica (RUNBOOK-tela-unica §8 · UC-JUNICA-34/35).
 *
 * A Jana preenche a próxima etapa da OS e a pessoa salva na ficha ao lado. O rascunho fica no servidor
 * (`jana_rascunhos`); a OS só muda no Salvar, pelo mesmo `POST .../os/{id}/etapa` do botão da tela.
 *
 * Arranjo: empresa 98 contra 99 (ADR 0358). Chaves ligadas por stub; pacote da CV ligado por mock (o gate
 * de pacote é o PacoteRotasContratoTest). Nada envia mensagem a cliente.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer MySQL com o schema da Comunicação Visual.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }

    app()->instance(FeatureFlagService::class, new class extends FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return true;
        }
    });
    $fake = \Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === 'comunicacao_visual_module');
    app()->instance(\App\Utils\ModuleUtil::class, $fake);

    $agora = now();
    $novaOs = fn (int $biz, string $numero) => DB::table('comvis_os')->insertGetId([
        'business_id' => $biz, 'numero' => $numero, 'status_etapa' => 'producao',
        'data_prazo' => $agora->copy()->addDays(3)->toDateString(), 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $this->sufixo = str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT);
    $this->numero = 'OS-1999-'.$this->sufixo;
    $this->os = $novaOs($this->biz->id, $this->numero);
    // A OS da outra empresa tem outro final: o `achar` cai no final do número quando não acha o número
    // inteiro, e com o mesmo final acharia a OS da própria empresa (o que não seria vazamento, mas não
    // provaria nada sobre a outra empresa).
    $this->numeroLa = 'OS-1998-'.str_pad((string) (((int) $this->sufixo % 99999) + 1), 5, '0', STR_PAD_LEFT);
    $this->osLa = $novaOs($this->outra->id, $this->numeroLa);

    $this->operador = $this->usuarioComPermissoes(['comvis.os.update_status'], $this->biz);
    $this->soVer = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
});

afterEach(function () {
    app()->forgetInstance(FeatureFlagService::class);
    app()->forgetInstance(\App\Utils\ModuleUtil::class);
});

function cvrSessao($t, \App\User $user): void
{
    $t->actingAs($user);
    // Controllers que leem `$request->session()` (o Descartar) precisam da sessão no request.
    request()->setLaravelSession(app('session.store'));
    session(['user.business_id' => (int) $user->business_id, 'business.id' => (int) $user->business_id, 'user.id' => $user->id]);
}

function cvrEtapa(int $os): string
{
    return (string) DB::table('comvis_os')->where('id', $os)->value('status_etapa');
}

/** Abre a ficha como o Inertia abriria; devolve as props. */
function cvrFicha($t, \App\User $user, int $osId): array
{
    cvrSessao($t, $user);
    $request = Request::create("/comunicacao-visual/ordens/{$osId}", 'GET');
    $request->headers->set('X-Inertia', 'true');
    app()->instance('request', $request);
    $resposta = app()->call([app(OrdemController::class), 'show'], ['id' => $osId]);

    return json_decode($resposta->toResponse($request)->getContent(), true)['props'];
}

function cvrAvancar($t, \App\User $user, int $osId, array $dados)
{
    cvrSessao($t, $user);
    $request = Request::create("/comunicacao-visual/api/os/{$osId}/etapa", 'POST', $dados);
    app()->instance('request', $request);

    return app()->call([app(OrdemController::class), 'avancar'], ['request' => $request, 'os' => $osId]);
}

it('UC-JUNICA-34 [T0] · a Jana preenche a próxima etapa, guarda o rascunho e a OS não muda', function () {
    $tool = new PreencherAoLadoTool($this->biz->id, $this->operador->id);
    $r = $tool->preencher('os_grafica', 'OS '.(int) $this->sufixo, ['etapa' => 'finalizando'], 'pediu na conversa');

    expect($r['ok'])->toBeTrue()
        ->and($r['mudancas'])->toBe(['Etapa: Produção → Acabamento'])
        ->and($r['registros'])->toBe([['tipo' => 'os_grafica', 'id' => $this->os]])
        ->and(cvrEtapa($this->os))->toBe('producao');

    $aberto = app(RascunhosAoLado::class)->aberto($this->biz->id, $this->operador->id, 'os_grafica', $this->os);
    expect($aberto['id'])->toBe($r['rascunho'])
        ->and($aberto['campos'][0])->toMatchArray(['campo' => 'etapa', 'de' => 'producao', 'para' => 'finalizando']);

    // Uma segunda proposta para a mesma OS substitui a primeira: um rascunho aberto só.
    $r2 = $tool->preencher('os_grafica', $this->numero, ['etapa' => 'finalizando'], null);
    expect(DB::table('jana_rascunhos')->where('business_id', $this->biz->id)->where('registro_id', $this->os)->where('estado', 'aberto')->pluck('id')->all())
        ->toBe([$r2['rascunho']]);
});

it('UC-JUNICA-34 · a ficha traz o rascunho e o Salvar é o botão de sempre: a OS muda e o rascunho fecha', function () {
    $r = (new PreencherAoLadoTool($this->biz->id, $this->operador->id))->preencher('os_grafica', $this->numero, ['etapa' => 'finalizando'], null);

    $p = cvrFicha($this, $this->operador, $this->os);
    expect($p['rascunho']['id'])->toBe($r['rascunho'])
        ->and($p['rascunho']['vencido'])->toBeFalse()
        ->and($p['rascunho']['campos'][0]['para_rotulo'])->toBe('Acabamento');

    cvrAvancar($this, $this->operador, $this->os, ['etapa' => 'finalizando', 'rascunho' => $r['rascunho']]);

    expect(cvrEtapa($this->os))->toBe('finalizando')
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('salvo')
        ->and(cvrFicha($this, $this->operador, $this->os)['rascunho'])->toBeNull();
});

it('UC-JUNICA-34 · Descartar fecha o rascunho da própria pessoa e a OS fica como estava', function () {
    $r = (new PreencherAoLadoTool($this->biz->id, $this->operador->id))->preencher('os_grafica', $this->numero, ['etapa' => 'finalizando'], null);
    $descartar = function (\App\User $quem) use ($r) {
        cvrSessao($this, $quem);
        try {
            return app()->call([app(TelaUnicaController::class), 'descartarRascunho'], ['request' => request(), 'id' => $r['rascunho']])->getStatusCode();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
    };

    // Outra pessoa da mesma empresa não descarta o rascunho de quem pediu.
    expect($descartar($this->soVer))->toBe(404)
        ->and($descartar($this->operador))->toBe(200)
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('descartado')
        ->and(cvrEtapa($this->os))->toBe('producao')
        ->and($descartar($this->operador))->toBe(404);
});

it('UC-JUNICA-34 · se a OS mudou depois que a Jana preencheu, a ficha marca o rascunho como vencido', function () {
    (new PreencherAoLadoTool($this->biz->id, $this->operador->id))->preencher('os_grafica', $this->numero, ['etapa' => 'finalizando'], null);
    DB::table('comvis_os')->where('id', $this->os)->update(['status_etapa' => 'finalizando']);

    expect(cvrFicha($this, $this->operador, $this->os)['rascunho']['vencido'])->toBeTrue();
});

it('UC-JUNICA-37 [T0] · se um colega salvou a OS depois que a Jana preencheu, o Salvar não sobrescreve e diz o que mudou', function () {
    $r = (new PreencherAoLadoTool($this->biz->id, $this->operador->id))->preencher('os_grafica', $this->numero, ['etapa' => 'finalizando'], null);
    $colega = $this->usuarioComPermissoes(['comvis.os.update_status'], $this->biz);
    expect(cvrAvancar($this, $colega, $this->os, ['etapa' => 'finalizando'])->getStatusCode())->toBe(200);

    $resposta = cvrAvancar($this, $this->operador, $this->os, ['etapa' => 'finalizando', 'rascunho' => $r['rascunho']]);
    $corpo = $resposta->getData(true);

    expect($resposta->getStatusCode())->toBe(409)
        ->and($corpo['mudou'])->toBe([[
            'campo' => 'etapa', 'rotulo' => 'Etapa', 'era' => 'producao', 'agora' => 'finalizando',
            'era_rotulo' => 'Produção', 'agora_rotulo' => 'Acabamento',
        ]])
        ->and($corpo['message'])->toStartWith('A OS '.$this->numero.' mudou depois que a Jana preencheu')
        ->and(cvrEtapa($this->os))->toBe('finalizando')
        // O rascunho segue aberto e a ficha o mostra vencido: a pessoa descarta e pede de novo.
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('aberto')
        ->and(cvrFicha($this, $this->operador, $this->os)['rascunho']['vencido'])->toBeTrue();
});

it('UC-JUNICA-37 · o Salvar só vale com o rascunho aberto da própria pessoa e para a etapa que a Jana preencheu', function () {
    $colega = $this->usuarioComPermissoes(['comvis.os.update_status'], $this->biz);
    $doColega = (new PreencherAoLadoTool($this->biz->id, $colega->id))->preencher('os_grafica', $this->numero, ['etapa' => 'finalizando'], null);
    $meu = (new PreencherAoLadoTool($this->biz->id, $this->operador->id))->preencher('os_grafica', $this->numero, ['etapa' => 'finalizando'], null);

    $alheio = cvrAvancar($this, $this->operador, $this->os, ['etapa' => 'finalizando', 'rascunho' => $doColega['rascunho']]);
    $outraEtapa = cvrAvancar($this, $this->operador, $this->os, ['etapa' => 'entrega', 'rascunho' => $meu['rascunho']]);

    expect($alheio->getStatusCode())->toBe(409)
        ->and($outraEtapa->getStatusCode())->toBe(422)
        ->and(cvrEtapa($this->os))->toBe('producao')
        ->and(DB::table('jana_rascunhos')->whereIn('id', [$doColega['rascunho'], $meu['rascunho']])->pluck('estado')->all())
        ->toBe(['aberto', 'aberto']);
});

it('UC-JUNICA-38 · a OS só avança etapa: a Jana e a ficha dizem antes do Salvar que não tem volta', function () {
    $r = (new PreencherAoLadoTool($this->biz->id, $this->operador->id))->preencher('os_grafica', $this->numero, ['etapa' => 'finalizando'], null);
    $frase = 'Depois de salvar, a OS não volta para Produção: a tela só avança etapa.';

    expect($r['sem_volta'])->toBe([$frase])
        ->and(cvrFicha($this, $this->operador, $this->os)['rascunho']['campos'][0]['sem_volta'])->toBe($frase);

    // A frase é verdade: depois de salvo, a própria tela recusa voltar para a etapa de antes.
    cvrAvancar($this, $this->operador, $this->os, ['etapa' => 'finalizando', 'rascunho' => $r['rascunho']]);
    expect(cvrAvancar($this, $this->operador, $this->os, ['etapa' => 'producao'])->getStatusCode())->toBe(422)
        ->and(cvrEtapa($this->os))->toBe('finalizando');
});

it('UC-JUNICA-35 [T0] · só preenche o que a pessoa pode mudar, na própria empresa e pela regra da tela', function () {
    $semPermissao = (new PreencherAoLadoTool($this->biz->id, $this->soVer->id))->preencher('os_grafica', $this->numero, ['etapa' => 'finalizando'], null);
    $daOutra = (new PreencherAoLadoTool($this->biz->id, $this->operador->id))->preencher('os_grafica', $this->numeroLa, ['etapa' => 'finalizando'], null);
    $pulando = (new PreencherAoLadoTool($this->biz->id, $this->operador->id))->preencher('os_grafica', $this->numero, ['etapa' => 'instalacao'], null);
    $entregue = (new PreencherAoLadoTool($this->biz->id, $this->operador->id))->preencher('os_grafica', $this->numero, ['etapa' => 'concluida'], null);
    // Usuário de outra empresa numa conversa da 98: não acha a pessoa, não preenche.
    $intruso = (new PreencherAoLadoTool($this->biz->id, $this->usuarioComPermissoes(['comvis.os.update_status'], $this->outra)->id))
        ->preencher('os_grafica', $this->numero, ['etapa' => 'finalizando'], null);

    expect($semPermissao)->toBe(['ok' => false, 'erro' => 'Não encontrei essa OS para você mudar.'])
        ->and($daOutra['ok'])->toBeFalse()
        ->and($pulando)->toBe(['ok' => false, 'erro' => "A OS {$this->numero} está em Produção: o próximo passo é Acabamento."])
        ->and($entregue['ok'])->toBeFalse()
        ->and($entregue['erro'])->toContain('gera a venda')
        ->and($intruso['ok'])->toBeFalse()
        ->and(DB::table('jana_rascunhos')->whereIn('registro_id', [$this->os, $this->osLa])->count())->toBe(0)
        ->and(cvrEtapa($this->os))->toBe('producao')
        ->and(cvrEtapa($this->osLa))->toBe('producao');

    // A ficha de quem só vê não traz rascunho nenhum.
    expect(cvrFicha($this, $this->soVer, $this->os)['rascunho'])->toBeNull();
});
