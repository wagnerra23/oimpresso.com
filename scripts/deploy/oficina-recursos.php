<?php

/**
 * Teste das funções da oficina por empresa (US-OFICINA-050) na empresa de demonstração.
 *
 *   php scripts/deploy/oficina-recursos.php testar 248
 *
 * Percorre uma OS com tudo ligado, com cadastro fictício criado aqui, dentro de uma transação desfeita no fim.
 * Fila, e-mail, aviso e internet ficam desligados neste processo: nada sai para ninguém.
 * Só aceita a empresa de demonstração (248) e a fictícia dos testes (98). Imprime passo e resultado.
 */

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Modules\OficinaAuto\Services\OficinaAutoAcesso;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;

$base = dirname(__DIR__, 2);
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$modo = $argv[1] ?? '';
$sai = function (array $d, int $rc = 0): never {
    echo json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
    exit($rc);
};

$biz = (int) ($argv[2] ?? 0);
if ($modo !== 'testar' || $biz !== 248 && $biz !== 98) {
    $sai(['erro' => 'Uso: testar 248'], 2); // o teste escreve (e desfaz): só na demonstração e na fictícia
}
$dono = User::query()->where('business_id', $biz)->orderBy('id')->get()->first(fn (User $u) => $u->hasRole('Admin#'.$biz)) ?? User::query()->where('business_id', $biz)->orderBy('id')->first();
if ($dono === null) {
    $sai(['erro' => "A empresa {$biz} não tem usuário."], 2);
}

config(['inertia.ssr.enabled' => false, 'cache.default' => 'array', 'broadcasting.default' => 'null']);
Queue::fake();
Mail::fake();
Notification::fake();
Http::preventStrayRequests();
$app->instance(App\Http\Middleware\VerifyCsrfToken::class, new class { public function handle($r, $n) { return $n($r); } });
Illuminate\Support\Facades\Gate::before(fn ($quem) => $quem instanceof User && $quem->id === $dono->id ? true : null); // só neste processo: aqui se testa a função, não a permissão
$http = $app->make(Illuminate\Contracts\Http\Kernel::class);
$passos = [];
$limiteDeIa = null;
$pedir = function (string $metodo, string $uri, array $corpo = [], bool $publico = false) use ($app, $http, $dono): array {
    $app['auth']->forgetGuards();
    $publico ?: Auth::guard('web')->setUser($dono);
    $r = Request::create(rtrim((string) config('app.url'), '/').$uri, $metodo, $corpo, [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    $r->setLaravelSession($app['session']->driver());
    try {
        $x = $http->handle($r);
    } catch (Throwable $e) {
        return [0, null, class_basename($e)];
    }
    $e = $x->exception ?? null;

    return [$x->getStatusCode(), json_decode((string) $x->getContent(), true), $e === null ? null : class_basename($e).' @ '.basename($e->getFile()).':'.$e->getLine().' '.mb_substr((string) $e->getMessage(), 0, 160)];
};
$passo = function (string $funcao, string $oque, bool $certo, mixed $veio = null) use (&$passos): bool {
    $passos[] = ['funcao' => $funcao, 'passo' => $oque, 'ok' => $certo] + ($certo ? [] : ['veio' => $veio]);

    return $certo;
};
$espera = function (string $funcao, string $oque, int $status, array $resposta) use ($passo): ?array {
    $passo($funcao, $oque, $resposta[0] === $status, ['status' => $resposta[0], 'erro' => $resposta[2], 'msg' => $resposta[1]['message'] ?? null]);

    return $resposta[1];
};
$os = fn (string $rota = '') => '/oficina-auto/ordens-servico'.$rota;

$pacote = app(OficinaAutoAcesso::class)->pacoteAtivo($biz);
$antes = app(RecursosDaOficina::class)->ligados($biz);
DB::beginTransaction();
try {
    if (! $pacote) { // sem o pacote as rotas respondem 403; no teste ele vale só neste processo
        $app->instance(OficinaAutoAcesso::class, new class extends OficinaAutoAcesso { public function pacoteAtivo($businessId): bool { return true; } });
    }
    (new Modules\OficinaAuto\Database\Seeders\OficinaAutoFsmSeeder)->runForBusiness($biz);
    $r = app(RecursosDaOficina::class);
    $r->definir($biz, []);
    $espera('todas', 'desligada, a rota responde 404', 404, $pedir('GET', '/oficina-auto/servicos'));
    $r->definir($biz, array_keys(RecursosDaOficina::RECURSOS));
    $r->ajustar($biz, ['boxes' => ['Box teste'], 'comissao_pct' => 5, 'custo_hora' => 30]);

    $novo = ['business_id' => $biz, 'created_at' => now(), 'updated_at' => now()];
    $cliente = (int) DB::table('contacts')->insertGetId($novo + ['type' => 'customer', 'name' => 'Cliente Teste', 'mobile' => '', 'contact_id' => 'TESTE-OFI', 'created_by' => $dono->id]);
    $fornecedor = (int) DB::table('contacts')->insertGetId($novo + ['type' => 'supplier', 'name' => 'Fornecedor Teste', 'mobile' => '', 'contact_id' => 'TESTE-FOR', 'created_by' => $dono->id]);
    $carro = fn (string $placa) => (int) DB::table('vehicles')->insertGetId($novo + ['contact_id' => $cliente, 'plate' => $placa, 'vehicle_type' => 'automovel']);
    $v = $carro('ZZZ9Z98');
    $abre = function (int $v) use ($pedir, $os, $cliente, $biz, $passo): int {
        $x = $pedir('POST', $os(), ['vehicle_id' => $v, 'contact_id' => $cliente, 'order_type' => 'mecanica', 'status' => 'aberta', 'notes' => 'Teste', 'mileage_at_service' => 1000]);
        $id = (int) DB::table('service_orders')->where('business_id', $biz)->where('vehicle_id', $v)->max('id');
        $passo('controle', 'abre a OS', $id > 0, ['status' => $x[0], 'erro' => $x[2]]);

        return $id ?: throw new RuntimeException('A OS não abriu.');
    };
    $acao = fn (int $id, string $a) => $pedir('POST', "/oficina-auto/service-orders/{$id}/fsm/execute", ['action_key' => $a, 'override' => true]);

    $id = $abre($v);
    $s = $espera('orcamento', 'cadastra um serviço pronto', 200, $pedir('POST', '/oficina-auto/servicos', ['nome' => 'Serviço teste', 'minutos' => 60, 'garantia_dias' => 90,
        'itens' => [['tipo' => 'mao_obra', 'descricao' => 'Mão de obra', 'quantidade' => 1, 'valor_unitario' => 100], ['tipo' => 'peca', 'descricao' => 'Peça teste', 'quantidade' => 2, 'valor_unitario' => 50]]]));
    $l = $espera('orcamento', 'lança o serviço pronto na OS', 200, $pedir('POST', $os("/{$id}/servico"), ['servico_id' => $s['id'] ?? 0]));
    [$mo, $peca] = ($l['itens'] ?? []) + [0, 0];
    $x = $pedir('POST', $os("/{$id}/items"), ['tipo' => 'peca', 'descricao' => 'Peça recusada', 'quantidade' => 1, 'valor_unitario' => 70]);
    $espera('pecas', 'encomenda com fornecedor, custo e prazo', 200, $pedir('PATCH', $os("/{$id}/items/{$peca}/ficha"), ['origem' => 'encomenda', 'fornecedor_id' => $fornecedor, 'custo_previsto' => 20, 'previsto_para' => now()->addDay()->format('Y-m-d')]));
    $espera('equipe', 'põe mecânico e tempo no serviço', 200, $pedir('PATCH', $os("/{$id}/items/{$mo}/ficha"), ['mecanico_id' => $dono->id, 'minutos_previstos' => 60]));
    $espera('entrega', 'anota quem deixou o carro', 200, $pedir('PATCH', $os("/{$id}/ficha"), ['deixado_por' => 'Pessoa Teste']));
    $espera('controle', 'começa o diagnóstico', 200, $acao($id, 'iniciar_diagnostico'));
    $espera('controle', 'manda para aprovação (nada sai: fila desligada)', 200, $acao($id, 'enviar_orcamento'));
    $espera('orcamento', 'cliente aprova parte', 200, $pedir('POST', $os("/{$id}/aprovacao"), ['nome' => 'Pessoa Teste', 'meio' => 'balcao', 'itens' => [$mo, $peca]]));
    $espera('controle', 'aprovada, espera a peça', 200, $acao($id, 'aprovar_pedir_pecas'));
    $espera('pecas', 'recebe a encomenda', 200, $pedir('POST', $os("/{$id}/items/{$peca}/receber"), ['custo' => 22]));
    $espera('controle', 'vai para a execução', 200, $acao($id, 'pecas_chegaram'));
    $espera('equipe', 'começa o serviço', 200, $pedir('POST', $os("/{$id}/items/{$mo}/iniciar")));
    $espera('equipe', 'para o serviço', 200, $pedir('POST', $os("/{$id}/items/{$mo}/parar")));
    $espera('entrega', 'registra a qualidade', 200, $pedir('POST', $os("/{$id}/qualidade"), ['aprovada' => true]));
    $d = $espera('todas', 'a tela da OS lê tudo', 200, $pedir('GET', $os("/{$id}/recursos")));
    $passo('pecas', 'lucro da OS calculado', isset($d['lucro']['lucro']), array_keys($d ?? []));
    $espera('venda', 'conclui e cobra', 200, $acao($id, 'concluir_servico'));
    $venda = DB::table('transactions')->where('business_id', $biz)->where('os_ref', "SO-{$id}")->where('status', 'final')->first();
    $passo('venda', 'a venda fecha com o aprovado', $venda !== null && round((float) $venda->final_total, 2) === 200.0, $venda === null ? 'sem venda' : 'total diferente');
    $x = $acao($id, 'entregar');
    $passo('entrega', 'sem receber, não entrega', $x[0] === 422, ['status' => $x[0]]);
    $espera('controle', 'reabre e desfaz a cobrança', 200, $pedir('POST', $os("/{$id}/reabrir"), ['motivo' => 'Teste']));
    $passo('controle', 'a cobrança saiu', DB::table('transactions')->where('business_id', $biz)->where('os_ref', "SO-{$id}")->where('status', 'final')->doesntExist());
    $espera('venda', 'conclui de novo', 200, $acao($id, 'concluir_servico'));
    $passo('venda', 'cobrou uma vez só', DB::table('transactions')->where('business_id', $biz)->where('os_ref', "SO-{$id}")->where('status', 'final')->count() === 1);
    $espera('entrega', 'gerente libera sem receber', 200, $pedir('POST', $os("/{$id}/liberar-entrega"), ['motivo' => 'Teste']));
    $espera('garantia', 'abre o retorno em garantia', 200, $pedir('POST', $os("/{$id}/retorno"), ['itens' => [$mo], 'tipo' => 'garantia', 'motivo' => 'Teste']));
    $u = $espera('acompanhamento', 'gera o link do cliente', 200, $pedir('GET', $os("/{$id}/link")));
    $espera('acompanhamento', 'o link abre sem login', 200, $pedir('GET', (string) parse_url($u['url'] ?? '/x', PHP_URL_PATH), [], true));

    $v2 = $carro('ZZZ9Z97');
    $outra = $abre($v2);
    $pedir('POST', $os("/{$outra}/items"), ['tipo' => 'mao_obra', 'descricao' => 'Etapa', 'quantidade' => 1, 'valor_unitario' => 80]);
    $espera('cobranca', 'liga a seguradora com franquia', 200, $pedir('PATCH', $os("/{$outra}/ficha"), ['seguradora_id' => $fornecedor, 'franquia' => 10]));
    $espera('frota', 'faz o contrato de frota', 200, $pedir('PUT', "/oficina-auto/frotas/{$cliente}", ['limite_aprovacao' => 500, 'prazo_dias' => 30]));
    $espera('frota', 'faz o plano de manutenção', 200, $pedir('POST', "/oficina-auto/veiculos/{$v2}/planos", ['descricao' => 'Óleo', 'a_cada_km' => 5000, 'ultimo_km' => 0]));
<<<<<<< HEAD
=======
    $espera('frota', 'recebe km da planilha', 200, $pedir('POST', "/oficina-auto/frotas/{$cliente}/leituras", ['planilha' => 'ZZZ9Z97;;6000;']));
    $passo('frota', 'o km novo vence o plano', in_array('Óleo', array_column($pedir('GET', '/oficina-auto/planos-vencidos')[1]['vencidos'] ?? [], 'descricao'), true));
>>>>>>> 4c95f0d6a167cfcd52f257cd127c6f4c2cc664f7
    $u = $espera('frota', 'gera o link da frota', 200, $pedir('GET', "/oficina-auto/frotas/{$cliente}/link"));
    $espera('frota', 'o link da frota abre sem login', 200, $pedir('GET', (string) parse_url($u['url'] ?? '/x', PHP_URL_PATH), [], true));
    $local = (int) DB::table('business_locations')->where('business_id', $biz)->whereNull('deleted_at')->value('id');
    $espera('unidades', 'põe a OS numa unidade', 200, $pedir('POST', $os("/{$outra}/unidade"), ['location_id' => $local]));
    foreach (['pecas' => 'encomendas', 'entrega' => 'carros-parados', 'garantia' => 'retornos', 'equipe' => 'lotacao', 'orcamento' => 'indicadores', 'frota' => 'planos-vencidos', 'unidades' => 'unidades', 'todas' => 'gestao'] as $f => $rota) {
        $espera($f, "abre a lista {$rota}", 200, $pedir('GET', "/oficina-auto/{$rota}"));
    }
    foreach (['dia', 'mensagens', 'fora-do-normal', 'previsoes', 'repetidos', 'horarios'] as $rota) {
        $espera('automacao', "abre {$rota}", 200, $pedir('GET', "/oficina-auto/automacao/{$rota}"));
    }
    $espera('automacao', 'monta o plano do ano', 200, $pedir('GET', "/oficina-auto/veiculos/{$v2}/plano-do-ano"));
    $u = $espera('automacao', 'gera o link de pedir horário', 200, $pedir('GET', '/oficina-auto/automacao/pedidos'));
    $dia = now()->addWeekday()->toDateString();
    $espera('automacao', 'o cliente pede horário sem login', 200, $pedir('POST', (string) parse_url($u['link'] ?? '/x', PHP_URL_PATH), ['nome' => 'Cliente Teste', 'celular' => '48900000000', 'placa' => 'ZZZ9Z97', 'dia' => $dia, 'periodo' => 'manha', 'motivo' => 'Teste'], true));
    $p = collect($pedir('GET', '/oficina-auto/automacao/pedidos')[1]['pedidos'] ?? [])->firstWhere('placa', 'ZZZ9Z97');
    $espera('automacao', 'a oficina aceita o pedido', 200, $pedir('POST', '/oficina-auto/automacao/pedidos/'.($p['id'] ?? 0).'/aceitar', ['inicio' => "{$dia}T09:00"]));

    // A IA é simulada: nenhuma chamada paga. O limite real da empresa sai no resultado, sem ser gasto.
    $limiteDeIa = app(App\Contracts\Ia\LimiteDeIa::class)->estado($biz);
    Modules\OficinaAuto\Ai\Agents\RedatorDaOficinaAgent::fake(['Texto de teste.'])->preventStrayPrompts();
    Modules\OficinaAuto\Ai\Agents\LeitorDaOficinaAgent::fake([['causas' => [['causa' => 'Teste', 'conferir' => 'Teste']]]])->preventStrayPrompts();
    config(['copiloto.limite_ia.respostas_sem_pro' => null, 'copiloto.pro_franquia.respostas' => 0]);
    $espera('ia', 'no limite, a IA não é chamada', 429, $pedir('POST', $os("/{$outra}/assistente/escrever"), ['tarefa' => 'texto_cliente', 'texto' => 'Teste']));
    config(['copiloto.limite_ia.respostas_sem_pro' => 1000000, 'copiloto.pro_franquia.respostas' => 1000000, 'copiloto.limite_ia.gasto_maximo_brl' => null]);
    $espera('ia', 'escreve o texto para o cliente', 200, $pedir('POST', $os("/{$outra}/assistente/escrever"), ['tarefa' => 'texto_cliente', 'texto' => 'Teste']));
    $espera('ia', 'lista as causas possíveis', 200, $pedir('POST', $os("/{$outra}/assistente/causas")));
    foreach (['/oficina-auto/ordens-servico', '/oficina-auto/agenda', $os("/{$id}"), $os('/create'), $os("/{$outra}/edit")] as $tela) {
        $espera('todas', 'abre a tela '.preg_replace('/\d+/', '{id}', $tela), 200, $pedir('GET', $tela));
    }
} catch (Throwable $e) {
    $passo('todas', 'chegou ao fim', false, class_basename($e).' @ '.basename($e->getFile()).':'.$e->getLine());
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
}
$app->forgetInstance(RecursosDaOficina::class);
$sobrou = DB::table('vehicles')->where('business_id', $biz)->whereIn('plate', ['ZZZ9Z98', 'ZZZ9Z97'])->count();
$ruins = array_values(array_filter($passos, fn (array $p) => ! $p['ok']));
$sai(['formato' => 'oficina-recursos/teste/v1', 'empresa' => $biz, 'pacote_da_oficina' => $pacote, 'ligadas_antes' => $antes, 'ligadas_depois' => app(RecursosDaOficina::class)->ligados($biz),
    'limite_de_ia' => $limiteDeIa === null ? null : ['franquia' => $limiteDeIa['franquia'], 'parada' => $limiteDeIa['parada']], 'passos' => count($passos), 'falhas' => $ruins, 'por_funcao' => collect($passos)->groupBy('funcao')->map(fn ($g) => $g->where('ok', true)->count().' de '.$g->count())->all(), 'sobrou_no_banco' => $sobrou], $ruins === [] && $sobrou === 0 ? 0 : 1);
