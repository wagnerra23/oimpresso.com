<?php

declare(strict_types=1);

use App\Contracts\Producao\Nulo\SemProducaoDaVenda;
use App\Contracts\Producao\ProducaoDaVenda;
use App\Http\Controllers\Sells\ProducaoDaVendaController;
use Illuminate\Foundation\Auth\User as Autenticavel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Producao\Services\ProducaoDaVendaService;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Painel da produção na gaveta da venda (US-SELL-083 · UC-SH-01..05, Sells/Index.casos.md):
 * `GET /sells/{id}/producao` (`App\Http\Controllers\Sells\ProducaoDaVendaController`) chama o
 * contrato `App\Contracts\Producao\ProducaoDaVenda`, que a Produção implementa
 * (`ProducaoDaVendaService`, reusando `OsDaVenda::placar/guardar`).
 *
 * Empresas 1 e 2 apenas (nunca a 4, que é produção). Tabelas sintéticas com as colunas lidas; a
 * empresa 2 tem uma OS que aponta para o MESMO número de venda da empresa 1, de propósito (ADR 0093
 * Tier 0). Só roda no sqlite :memory: (lista .github/ci-sqlite-pest.list). Segunda, 14/12/2026.
 *
 * @covers-us US-SELL-083
 */
/** @return list<string> */
function pdvTabelas(): array
{
    return ['transactions', 'sale_processes', 'sale_process_stages', 'pcp_ordens', 'pcp_programacoes',
        'pcp_aprovacoes_arte', 'pcp_consumos', 'variations', 'products', 'units'];
}

function pdvDerrubar(): void
{
    foreach (pdvTabelas() as $t) {
        Schema::dropIfExists($t);
    }
}

function pdvMontar(): void
{
    pdvDerrubar();
    Schema::create('transactions', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('type', 20);
        $t->unsignedInteger('created_by')->nullable();
        $t->unsignedInteger('commission_agent')->nullable();
        $t->unsignedBigInteger('current_stage_id')->nullable();
        $t->string('invoice_no', 20)->nullable();
    });
    Schema::create('sale_processes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('key', 80);
        $t->string('dominio', 20)->nullable();
        $t->string('modelo', 40)->nullable();
    });
    Schema::create('sale_process_stages', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedBigInteger('process_id');
        $t->string('key', 80);
        $t->string('name', 150);
    });
    Schema::create('pcp_ordens', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('transaction_id');
        $t->unsignedInteger('product_id');
        $t->decimal('quantidade', 22, 4);
        $t->unsignedBigInteger('current_stage_id')->nullable();
        $t->date('prazo_prometido')->nullable();
        $t->timestamps();
    });
    Schema::create('pcp_programacoes', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->string('os_tipo', 30);
        $t->unsignedBigInteger('os_id');
        $t->unsignedInteger('bloco')->nullable();
        $t->unsignedTinyInteger('trilha')->default(0);
        $t->unsignedInteger('ordem')->default(0);
        $t->string('nome')->nullable();
        $t->string('status', 20)->default('pendente');
    });
    Schema::create('pcp_aprovacoes_arte', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('ordem_id');
        $t->unsignedInteger('versao')->default(1);
        $t->string('arquivo', 500);
        $t->string('decisao', 20)->nullable();
        $t->text('comentario')->nullable();
        $t->dateTime('expira_em');
        $t->dateTime('decidido_em')->nullable();
    });
    Schema::create('pcp_consumos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedBigInteger('ordem_id');
        $t->unsignedInteger('variation_id');
        $t->decimal('quantidade', 22, 4);
        $t->decimal('custo', 22, 4)->default(0);
    });
    Schema::create('variations', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('product_id');
        $t->string('name');
    });
    Schema::create('products', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->unsignedInteger('unit_id')->nullable();
    });
    Schema::create('units', function ($t) {
        $t->increments('id');
        $t->string('short_name', 20);
    });

    // Processo de venda de MODELO (a guarda de Entregue vale) e o legado (não vale), mais o da OS.
    DB::table('sale_processes')->insert([
        ['id' => 1, 'business_id' => 1, 'key' => 'venda_grafica', 'dominio' => 'venda', 'modelo' => 'grafica'],
        ['id' => 2, 'business_id' => 1, 'key' => 'venda_com_producao', 'dominio' => 'venda', 'modelo' => 'legado'],
        ['id' => 3, 'business_id' => 1, 'key' => 'os_item', 'dominio' => 'producao', 'modelo' => 'grafica'],
    ]);
    DB::table('sale_process_stages')->insert([
        ['id' => 11, 'process_id' => 1, 'key' => 'aprovado', 'name' => 'Aprovado'],
        ['id' => 12, 'process_id' => 1, 'key' => 'entregue', 'name' => 'Entregue'],
        ['id' => 21, 'process_id' => 2, 'key' => 'aprovado', 'name' => 'Aprovado'],
        ['id' => 22, 'process_id' => 2, 'key' => 'entregue', 'name' => 'Entregue'],
        ['id' => 31, 'process_id' => 3, 'key' => 'em_execucao', 'name' => 'Em execução'],
        ['id' => 32, 'process_id' => 3, 'key' => 'concluida', 'name' => 'Concluída'],
        ['id' => 33, 'process_id' => 3, 'key' => 'cancelada', 'name' => 'Cancelada'],
    ]);
    // Venda 900 (empresa 1, vendedor 7, processo de modelo), 901 (empresa 2), 902 (empresa 1, legado),
    // 903 (empresa 1, sem OS) e 904 (empresa 1, de outro vendedor).
    DB::table('transactions')->insert([
        ['id' => 900, 'business_id' => 1, 'type' => 'sell', 'created_by' => 7, 'commission_agent' => null, 'current_stage_id' => 11, 'invoice_no' => 'V-900'],
        ['id' => 901, 'business_id' => 2, 'type' => 'sell', 'created_by' => 7, 'commission_agent' => null, 'current_stage_id' => null, 'invoice_no' => 'V-901'],
        ['id' => 902, 'business_id' => 1, 'type' => 'sell', 'created_by' => 7, 'commission_agent' => null, 'current_stage_id' => 21, 'invoice_no' => 'V-902'],
        ['id' => 903, 'business_id' => 1, 'type' => 'sell', 'created_by' => 7, 'commission_agent' => null, 'current_stage_id' => 11, 'invoice_no' => 'V-903'],
        ['id' => 904, 'business_id' => 1, 'type' => 'sell', 'created_by' => 8, 'commission_agent' => 7, 'current_stage_id' => 11, 'invoice_no' => 'V-904'],
    ]);
    DB::table('units')->insert([['id' => 1, 'short_name' => 'm²']]);
    DB::table('products')->insert([
        ['id' => 40, 'business_id' => 1, 'name' => 'Banner lona', 'unit_id' => null],
        ['id' => 41, 'business_id' => 1, 'name' => 'Adesivo recortado', 'unit_id' => null],
        ['id' => 50, 'business_id' => 1, 'name' => 'Lona 440g', 'unit_id' => 1],
        ['id' => 51, 'business_id' => 2, 'name' => 'Lona da outra empresa', 'unit_id' => 1],
    ]);
    DB::table('variations')->insert([
        ['id' => 30, 'product_id' => 50, 'name' => 'DUMMY'],
        ['id' => 31, 'product_id' => 51, 'name' => 'DUMMY'],
    ]);
    // OP 5 pronta, OP 6 em execução (venda 900); OP 9 é da empresa 2 com o mesmo número de venda;
    // OP 7 na venda legado 902, em execução.
    DB::table('pcp_ordens')->insert([
        ['id' => 5, 'business_id' => 1, 'transaction_id' => 900, 'product_id' => 40, 'quantidade' => '2.0000', 'current_stage_id' => 32, 'prazo_prometido' => '2026-12-18'],
        ['id' => 6, 'business_id' => 1, 'transaction_id' => 900, 'product_id' => 41, 'quantidade' => '10.0000', 'current_stage_id' => 31, 'prazo_prometido' => null],
        ['id' => 9, 'business_id' => 2, 'transaction_id' => 900, 'product_id' => 51, 'quantidade' => '1.0000', 'current_stage_id' => 31, 'prazo_prometido' => null],
        ['id' => 7, 'business_id' => 1, 'transaction_id' => 902, 'product_id' => 40, 'quantidade' => '1.0000', 'current_stage_id' => 31, 'prazo_prometido' => null],
    ]);
    $etapa = fn (int $id, int $biz, int $os, int $bloco, string $nome, string $status) => ['id' => $id, 'business_id' => $biz,
        'os_tipo' => 'pcp_ordem', 'os_id' => $os, 'bloco' => $bloco, 'trilha' => 0, 'ordem' => 0, 'nome' => $nome, 'status' => $status];
    DB::table('pcp_programacoes')->insert([
        $etapa(51, 1, 5, 1, 'Arte', 'concluida'),
        $etapa(52, 1, 5, 2, 'Aprovação do cliente', 'concluida'),
        $etapa(53, 1, 5, 3, 'Impressão', 'concluida'),
        $etapa(61, 1, 6, 1, 'Arte', 'concluida'),
        $etapa(62, 1, 6, 2, 'Aprovação do cliente', 'pendente'),
        $etapa(63, 1, 6, 3, 'Recorte', 'pendente'),
        $etapa(64, 1, 6, 4, 'Recorte antigo', 'cancelada'),
        $etapa(91, 2, 9, 1, 'Etapa da outra empresa', 'iniciada'),
    ]);
    DB::table('pcp_aprovacoes_arte')->insert([
        ['business_id' => 1, 'ordem_id' => 5, 'versao' => 1, 'arquivo' => 'https://arquivos.exemplo.test/v1.pdf', 'decisao' => 'recusada', 'comentario' => 'Trocar a cor', 'expira_em' => '2026-12-10 10:00:00', 'decidido_em' => '2026-12-05 10:00:00'],
        ['business_id' => 1, 'ordem_id' => 5, 'versao' => 2, 'arquivo' => 'https://arquivos.exemplo.test/v2.pdf', 'decisao' => 'aprovada', 'comentario' => null, 'expira_em' => '2026-12-15 10:00:00', 'decidido_em' => '2026-12-08 10:00:00'],
        // pedido da empresa 2 apontando para a OS 6: não pode aparecer
        ['business_id' => 2, 'ordem_id' => 6, 'versao' => 1, 'arquivo' => 'https://arquivos.exemplo.test/x.pdf', 'decisao' => null, 'comentario' => null, 'expira_em' => '2026-12-20 10:00:00', 'decidido_em' => null],
    ]);
    DB::table('pcp_consumos')->insert([
        ['business_id' => 1, 'ordem_id' => 5, 'variation_id' => 30, 'quantidade' => '2.5000'],
        ['business_id' => 1, 'ordem_id' => 5, 'variation_id' => 30, 'quantidade' => '1.2500'],
        ['business_id' => 2, 'ordem_id' => 5, 'variation_id' => 31, 'quantidade' => '9.0000'],
    ]);
}

/**
 * Usuário de mentira (o Spatie não existe no sqlite deste teste): permissões de venda e de produção.
 *
 * @param  list<string>  $permissoes
 */
function pdvUsuario(array $permissoes = ['direct_sell.view'], int $id = 7): Autenticavel
{
    $u = new class extends Autenticavel
    {
        /** @var list<string> */
        public array $permissoes = [];

        public function can($abilities, $arguments = []): bool
        {
            return in_array($abilities, $this->permissoes, true);
        }
    };
    $u->permissoes = $permissoes;
    $u->setAttribute('id', $id);

    return $u;
}

function pdvPedir(int $biz, Autenticavel $user, int $venda): JsonResponse
{
    $req = Request::create('/sells/'.$venda.'/producao', 'GET');
    $sessao = app('session')->driver();
    $sessao->put('user.business_id', $biz);
    $req->setLaravelSession($sessao);
    $req->setUserResolver(fn () => $user);

    return app(ProducaoDaVendaController::class)->producao($req, $venda, app(ProducaoDaVenda::class));
}

/** @return array<string, mixed> */
function pdvPainel(int $biz, int $venda, ?Autenticavel $user = null): array
{
    $r = pdvPedir($biz, $user ?? pdvUsuario(), $venda);
    expect($r->getStatusCode())->toBe(200);

    return (array) $r->getData(true);
}

function pdvStatus(int $biz, int $venda, Autenticavel $user): int
{
    try {
        return pdvPedir($biz, $user, $venda)->getStatusCode();
    } catch (HttpExceptionInterface $e) {
        return $e->getStatusCode();
    }
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas sintéticas só no sqlite :memory:');
    }
    Carbon::setTestNow(Carbon::parse('2026-12-14 13:00:00', 'UTC'));
    pdvMontar();
});

afterEach(function () {
    Carbon::setTestNow();
    if (config('database.default') === 'sqlite') {
        pdvDerrubar();
    }
});

it('UC-SH-01 · a gaveta mostra cada OS da venda com a etapa, a prova da arte e o material baixado', function () {
    expect(app(ProducaoDaVenda::class))->toBeInstanceOf(ProducaoDaVendaService::class);

    $p = pdvPainel(1, 900);

    expect($p['disponivel'])->toBeTrue()
        ->and(array_column($p['ordens'], 'id'))->toBe([5, 6]);

    [$op5, $op6] = $p['ordens'];
    expect($op5['numero'])->toBe('OP 5')
        ->and($op5['produto'])->toBe('Banner lona')
        ->and($op5['situacao'])->toBe('concluida')
        ->and($op5['situacao_nome'])->toBe('Concluída')
        ->and($op5['etapa_atual'])->toBeNull()
        ->and([$op5['etapas_feitas'], $op5['etapas_total']])->toBe([3, 3])
        ->and($op5['prazo'])->toBe('2026-12-18')
        // a prova que vale é a mais recente: a v2 aprovada, não a v1 recusada
        ->and($op5['arte']['estado'])->toBe('aprovada')
        ->and($op5['arte']['versao'])->toBe(2)
        ->and($op5['arte']['acao'])->toBeNull()
        // 2,5 + 1,25 de lona, somados; o consumo da empresa 2 com o mesmo número de OS não entra
        ->and($op5['material'])->toBe([['variation_id' => 30, 'nome' => 'Lona 440g', 'unidade' => 'm²', 'quantidade' => '3,75']]);

    expect($op6['etapa_atual'])->toBe('Aprovação do cliente')
        ->and([$op6['etapas_feitas'], $op6['etapas_total']])->toBe([1, 3]) // a etapa cancelada não conta
        ->and($op6['material'])->toBe([]);
});

it('UC-SH-02 · "Entregue" fica travado enquanto uma OS não está pronta, pela mesma guarda da venda', function () {
    $p = pdvPainel(1, 900);
    expect($p['entregue']['bloqueado'])->toBeTrue()
        ->and($p['entregue']['total'])->toBe(2)
        ->and($p['entregue']['prontas'])->toBe(1)
        ->and($p['entregue']['motivo'])->toBe('A venda só passa para Entregue com as OS prontas: 1 de 2 prontas.');

    // OS cancelada não segura: com a OP 6 cancelada, a venda passa
    DB::table('pcp_ordens')->where('id', 6)->update(['current_stage_id' => 33]);
    $p = pdvPainel(1, 900);
    expect($p['entregue'])->toBe(['bloqueado' => false, 'total' => 1, 'prontas' => 1, 'motivo' => null]);

    // venda no processo legado: a guarda não vale, o painel só conta
    $legado = pdvPainel(1, 902);
    expect($legado['entregue'])->toBe(['bloqueado' => false, 'total' => 1, 'prontas' => 0, 'motivo' => null]);

    // ver o painel não muda nada
    expect(DB::table('pcp_ordens')->where('id', 7)->value('current_stage_id'))->toBe(31)
        ->and(DB::table('transactions')->where('id', 902)->value('current_stage_id'))->toBe(21);
});

it('UC-SH-03 · "Gerar link da prova" diz a ação de cada estado e usa o endpoint da Produção; nada sai sozinho', function () {
    // sem prova e com a Aprovação do cliente pendente: primeiro link, com a etapa certa
    $op6 = pdvPainel(1, 900)['ordens'][1];
    expect($op6['arte'])->toBe(['estado' => 'sem_prova', 'versao' => null, 'expira_em' => null, 'comentario' => null,
        'acao' => 'solicitar', 'programacao_id' => 62]);

    // esperando o cliente: link novo do mesmo arquivo
    DB::table('pcp_aprovacoes_arte')->insert(['business_id' => 1, 'ordem_id' => 6, 'versao' => 1, 'arquivo' => 'https://arquivos.exemplo.test/a.pdf',
        'decisao' => null, 'comentario' => null, 'expira_em' => '2026-12-20 10:00:00', 'decidido_em' => null]);
    $arte = pdvPainel(1, 900)['ordens'][1]['arte'];
    expect([$arte['estado'], $arte['acao'], $arte['expira_em']])->toBe(['aguardando', 'reenviar', '2026-12-20 10:00']);

    // venceu sem resposta: ainda é reenviar, mas a gaveta diz que venceu
    DB::table('pcp_aprovacoes_arte')->where('ordem_id', 6)->where('business_id', 1)->update(['expira_em' => '2026-12-13 10:00:00']);
    expect(pdvPainel(1, 900)['ordens'][1]['arte']['estado'])->toBe('vencida');

    // cliente pediu ajuste: vai a nova prova, com o comentário dele
    DB::table('pcp_aprovacoes_arte')->where('ordem_id', 6)->where('business_id', 1)->update(['decisao' => 'recusada', 'comentario' => 'Aumentar o logo']);
    $arte = pdvPainel(1, 900)['ordens'][1]['arte'];
    expect([$arte['estado'], $arte['acao'], $arte['comentario']])->toBe(['ajuste', 'nova_prova', 'Aumentar o logo']);

    // OS encerrada não pede prova
    DB::table('pcp_ordens')->where('id', 6)->update(['current_stage_id' => 33]);
    expect(pdvPainel(1, 900)['ordens'][1]['arte']['acao'])->toBeNull();

    // o botão só para quem a Produção deixaria gerar o link
    expect(pdvPainel(1, 900)['pode_gerar_prova'])->toBeFalse()
        ->and(pdvPainel(1, 900, pdvUsuario(['direct_sell.view', 'producao.access']))['pode_gerar_prova'])->toBeTrue();

    // A tela chama o endpoint da Produção (sem duplicar o serviço) e o envio por WhatsApp segue a
    // flag da Produção, que nasce desligada; o bloco de rotas da frente só tem leitura.
    $tela = (string) file_get_contents(base_path('resources/js/Pages/Sells/_components/sale-sheet/ProducaoDaVenda.tsx'));
    expect($tela)->toContain('/producao/ordens/${os.id}/aprovacao-arte')
        ->toContain('/producao/ordens/${os.id}/aprovacao-arte/reenviar')
        ->toContain('https://wa.me/');
    expect(config('producao.aprovacao_arte.whatsapp'))->toBeFalse();
    $rotas = (string) file_get_contents(base_path('routes/web.php'));
    $inicio = (int) strpos($rotas, '// Núcleo da gráfica V3: painel da produção');
    $bloco = substr($rotas, $inicio, (int) strpos($rotas, "\n\n", $inicio) - $inicio);
    expect($bloco)->toContain("Route::get('/sells/{id}/producao'")
        ->toContain("Route::get('/sells/{id}/cartoes-do-gerente'")
        ->not->toContain('Route::post(')
        ->not->toContain('Route::put(');
});

it('UC-SH-04 [T0] · cada empresa só vê a produção das próprias vendas, e só quem vê a venda', function () {
    // a OP 9 da empresa 2 aponta para a venda 900, mas não entra no painel da empresa 1
    expect(array_column(pdvPainel(1, 900)['ordens'], 'id'))->toBe([5, 6]);

    // venda de outra empresa ou inexistente: 404, sem dizer se existe
    expect(pdvStatus(1, 901, pdvUsuario()))->toBe(404)
        ->and(pdvStatus(1, 999, pdvUsuario()))->toBe(404)
        ->and(pdvStatus(2, 900, pdvUsuario()))->toBe(404);

    // sem permissão de ver venda: 403
    expect(pdvStatus(1, 900, pdvUsuario([])))->toBe(403)
        ->and(pdvStatus(1, 900, pdvUsuario(['producao.access'])))->toBe(403);

    // quem só vê as próprias: a dele abre, a de outro vendedor é 404; comissionado vê a venda em que comissiona
    expect(pdvStatus(1, 900, pdvUsuario(['view_own_sell_only'])))->toBe(200)
        ->and(pdvStatus(1, 904, pdvUsuario(['view_own_sell_only'])))->toBe(404)
        ->and(pdvStatus(1, 904, pdvUsuario(['view_commission_agent_sell'])))->toBe(200)
        ->and(pdvStatus(1, 900, pdvUsuario(['view_commission_agent_sell'])))->toBe(404);

    // o contrato direto também filtra a empresa
    $servico = app(ProducaoDaVendaService::class);
    expect($servico->ordens(1, 900))->toBe([5, 6])
        ->and($servico->ordens(2, 900))->toBe([9])
        ->and($servico->ordens(0, 900))->toBe([]);
});

it('UC-SH-05 · venda sem OS ou sem a Produção instalada: a gaveta não mostra o painel', function () {
    $semOs = pdvPainel(1, 903);
    expect($semOs['disponivel'])->toBeTrue()
        ->and($semOs['ordens'])->toBe([])
        ->and($semOs['entregue']['bloqueado'])->toBeFalse();

    // sem a Produção vale o padrão vazio do núcleo (bindIf no AppServiceProvider)
    expect((string) file_get_contents(base_path('app/Providers/AppServiceProvider.php')))
        ->toContain('bindIf(\App\Contracts\Producao\ProducaoDaVenda::class, \App\Contracts\Producao\Nulo\SemProducaoDaVenda::class)');
    app()->instance(ProducaoDaVenda::class, new SemProducaoDaVenda());
    $p = pdvPainel(1, 900);
    expect($p['disponivel'])->toBeFalse()
        ->and($p['ordens'])->toBe([])
        ->and($p['entregue'])->toBe(['bloqueado' => false, 'total' => 0, 'prontas' => 0, 'motivo' => null])
        ->and((new SemProducaoDaVenda())->ordens(1, 900))->toBe([]);
});
