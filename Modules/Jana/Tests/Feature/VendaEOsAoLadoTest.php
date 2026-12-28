<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\FichasAoLado;

uses(Tests\TestCase::class);

/**
 * A venda e as OS ao lado da conversa da Jana (ADR 0501 · UC-JUNICA-18). Passa pela etiqueta, como a rota.
 * Empresas fictícias 98 e 99 (ADR 0358).
 */
const VOS_TABELAS = [
    'contacts' => ['business_id', 'name', 'supplier_business_name'],
    'products' => ['business_id', 'name'],
    'transactions' => ['business_id', 'contact_id', 'type', 'sub_type', 'status', 'invoice_no', 'final_total', 'payment_status', 'transaction_date', 'created_by', 'commission_agent', 'location_id', 'current_stage_id'],
    'transaction_sell_lines' => ['transaction_id', 'product_id', 'parent_sell_line_id'],
    'sale_process_stages' => ['key', 'name'],
    'users' => ['business_id', 'first_name', 'last_name', 'deleted_at'],
    'pcp_ordens' => ['business_id', 'transaction_id', 'product_id', 'quantidade', 'prazo_prometido', 'current_stage_id'],
    'pcp_postos' => ['business_id', 'nome', 'setor'],
    'pcp_programacoes' => ['business_id', 'os_tipo', 'os_id', 'nome', 'status', 'bloco', 'trilha', 'ordem', 'junta', 'posto_id', 'user_id', 'inicio_previsto', 'fim_previsto'],
    'pcp_apontamentos' => ['business_id', 'tipo', 'os_tipo', 'os_id', 'programacao_id', 'inicio_id', 'momento'],
    'comvis_os' => ['business_id', 'orcamento_id', 'transaction_id', 'numero', 'status_etapa', 'data_inicio', 'data_prazo', 'data_conclusao', 'observacoes', 'deleted_at'],
    'comvis_orcamentos' => ['business_id', 'numero', 'contato_id', 'custo_instalacao'],
    'comvis_os_itens' => ['business_id', 'os_id', 'orcamento_item_id', 'material_id', 'descricao', 'largura_m', 'altura_m', 'quantidade', 'area_m2', 'observacoes', 'ordem'],
    'comvis_materiais' => ['business_id', 'nome', 'categoria', 'largura_bobina_m', 'chapa_largura_m'],
    'comvis_orcamento_itens' => ['business_id', 'descricao', 'acabamentos_json'],
    'comvis_apontamentos' => ['business_id', 'os_id', 'operador_id', 'maquina', 'iniciado_em', 'finalizado_em', 'duracao_segundos', 'm2_produzido', 'm2_orcado', 'm2_refugo', 'refugo_motivo', 'lote', 'orcamento_item_id', 'observacoes'],
    'cv_instalacoes' => ['business_id', 'os_id', 'data_agendada', 'data_fim', 'veiculo', 'status', 'equipe_user_ids_json', 'parceiro_id', 'deleted_at'],
    'comvis_parceiros' => ['business_id', 'nome'],
    'comvis_os_mudancas' => ['business_id', 'os_id', 'instalacao_id', 'tipo', 'motivo'],
    'media' => ['business_id', 'model_type', 'model_id', 'file_name'],
];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    session()->flush();
    // A venda procura o rascunho aberto em toda empresa desde 2026-12-17 (sem chave): a tabela real dos rascunhos.
    Schema::dropIfExists('jana_rascunhos');
    (require base_path('database/migrations/2026_12_19_100000_create_jana_rascunhos_table.php'))->up();
    foreach (VOS_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function ($t) use ($colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                str_ends_with($c, '_id') || in_array($c, ['created_by', 'commission_agent', 'bloco', 'trilha', 'ordem'], true)
                    ? $t->unsignedInteger($c)->nullable()
                    : $t->string($c)->nullable();
            }
        });
    }
    $this->pacotes = ['producao_module', 'comunicacao_visual_module'];
    $this->partialMock(ModuleUtil::class, fn ($m) => $m->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $modulo) => in_array($modulo, $this->pacotes, true)));

    DB::table('contacts')->insert(['id' => 5, 'business_id' => 98, 'name' => 'Cliente Fictício']);
    DB::table('products')->insert([['id' => 1, 'business_id' => 98, 'name' => 'Banner'], ['id' => 2, 'business_id' => 98, 'name' => 'Adesivo']]);
    DB::table('sale_process_stages')->insert(['id' => 1, 'key' => 'em_execucao', 'name' => 'Em execução']);
    $venda = ['business_id' => 98, 'contact_id' => 5, 'type' => 'sell', 'status' => 'final', 'final_total' => '100.00', 'payment_status' => 'partial',
        'transaction_date' => '2026-12-02 10:00:00', 'created_by' => 10, 'commission_agent' => null, 'location_id' => 1, 'current_stage_id' => 1];
    foreach ([
        ['id' => 1, 'invoice_no' => '1164'],
        ['id' => 2, 'invoice_no' => '1165', 'business_id' => 99],
        ['id' => 3, 'invoice_no' => '1166', 'created_by' => 11],
        ['id' => 4, 'invoice_no' => '508', 'status' => 'draft', 'payment_status' => null, 'current_stage_id' => null],
        ['id' => 5, 'invoice_no' => 'C1', 'type' => 'purchase'],
        ['id' => 6, 'invoice_no' => '1167', 'location_id' => 2],
        ['id' => 7, 'invoice_no' => '1168', 'created_by' => 11, 'commission_agent' => 10],
    ] as $v) {
        DB::table('transactions')->insert($v + $venda);
    }
    DB::table('transaction_sell_lines')->insert([
        ['transaction_id' => 1, 'product_id' => 1, 'parent_sell_line_id' => null],
        ['transaction_id' => 1, 'product_id' => 2, 'parent_sell_line_id' => null],
        ['transaction_id' => 1, 'product_id' => 2, 'parent_sell_line_id' => 1],
    ]);
    DB::table('pcp_ordens')->insert([
        ['id' => 1, 'business_id' => 98, 'transaction_id' => 1, 'product_id' => 1, 'quantidade' => '1', 'prazo_prometido' => '2026-12-14', 'current_stage_id' => 1],
        ['id' => 2, 'business_id' => 99, 'transaction_id' => 2, 'product_id' => 1, 'quantidade' => '1', 'prazo_prometido' => '2026-12-14', 'current_stage_id' => 1],
    ]);
    foreach ([['Arte', 'concluida', 1], ['Impressão', 'iniciada', 2], ['Acabamento', 'pendente', 3]] as [$nome, $status, $bloco]) {
        DB::table('pcp_programacoes')->insert(['business_id' => 98, 'os_tipo' => 'pcp_ordem', 'os_id' => 1, 'nome' => $nome, 'status' => $status, 'bloco' => $bloco,
            'trilha' => 0, 'ordem' => 0, 'inicio_previsto' => '2026-12-14 08:00:00', 'fim_previsto' => '2026-12-14 10:00:00']);
    }
    DB::table('comvis_orcamentos')->insert(['id' => 1, 'business_id' => 98, 'numero' => 'ORC-1', 'contato_id' => 5]);
    $os = ['business_id' => 98, 'orcamento_id' => 1, 'transaction_id' => 1, 'status_etapa' => 'finalizando', 'data_prazo' => '2026-12-14', 'deleted_at' => null];
    DB::table('comvis_os')->insert([
        ['id' => 1, 'numero' => 'OS-1182'] + $os,
        ['id' => 2, 'numero' => 'OS-9', 'business_id' => 99] + $os,
        ['id' => 3, 'numero' => 'OS-10', 'deleted_at' => '2026-12-01 10:00:00'] + $os,
    ]);
    DB::table('comvis_os_itens')->insert(['business_id' => 98, 'os_id' => 1, 'descricao' => 'Adesivo das portas', 'quantidade' => '2', 'ordem' => 1]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(VOS_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
        Schema::dropIfExists('jana_rascunhos');
    }
});

/** Usuário 10 da empresa 98, só com as permissões dadas e o local 1. */
function vosUsuario(string ...$pode): User
{
    $u = new class extends User
    {
        /** @var list<string> */
        public array $pode = [];

        public function can($abilities, $arguments = [])
        {
            return in_array($abilities, $this->pode, true);
        }

        public function hasAnyPermission(...$permissions): bool
        {
            return array_intersect(\Illuminate\Support\Arr::flatten($permissions), $this->pode) !== [];
        }

        public function permitted_locations($business_id = null)
        {
            return [1];
        }
    };
    $u->forceFill(['id' => 10, 'business_id' => 98]);
    $u->pode = $pode;

    return $u;
}

function vosAbrir(string $tipo, int $id, User $u, int $empresa = 98): ?array
{
    return app(FichasAoLado::class)->abrir($u, $empresa, $tipo, $id)?->paraTela();
}

function vosCampos(?array $ficha): array
{
    return array_column($ficha['campos'] ?? [], 'valor', 'chave');
}

it('UC-JUNICA-18: a venda mostra cliente, itens, valor, etapa e pagamento; orçamento não fala em pagamento', function () {
    $venda = vosAbrir('venda', 1, vosUsuario('direct_sell.view'));
    $orcamento = vosAbrir('venda', 4, vosUsuario('direct_sell.view'));

    expect($venda['titulo'])->toBe('Venda 1164')
        ->and($venda['href'])->toBe('/sells?open=1')
        ->and(vosCampos($venda))->toBe(['cliente' => 'Cliente Fictício', 'item' => 'Banner e mais 1 item', 'valor' => 'R$ 100,00',
            'data' => '02/12/2026', 'etapa' => 'Em execução', 'pagamento' => 'Pago em parte'])
        ->and($orcamento['titulo'])->toBe('Orçamento 508')
        ->and(vosCampos($orcamento))->not->toHaveKey('pagamento');
});

it('UC-JUNICA-18 [T0]: venda de outra empresa, de outro local, compra ou sem permissão dão a mesma resposta', function () {
    $tudo = vosUsuario('direct_sell.view', 'superadmin');

    expect(vosAbrir('venda', 1, $tudo))->not->toBeNull()
        ->and(vosAbrir('venda', 2, $tudo))->toBeNull()
        ->and(vosAbrir('venda', 1, $tudo, 99))->toBeNull()
        ->and(vosAbrir('venda', 5, $tudo))->toBeNull()
        ->and(vosAbrir('venda', 6, $tudo))->toBeNull()
        ->and(vosAbrir('venda', 1, vosUsuario('customer.view')))->toBeNull();
});

it('UC-JUNICA-18 [T0]: quem só vê as próprias vendas, ou as de comissão, não abre a de outro vendedor', function () {
    expect(vosAbrir('venda', 1, vosUsuario('view_own_sell_only')))->not->toBeNull()
        ->and(vosAbrir('venda', 3, vosUsuario('view_own_sell_only')))->toBeNull()
        ->and(vosAbrir('venda', 7, vosUsuario('view_commission_agent_sell')))->not->toBeNull()
        ->and(vosAbrir('venda', 3, vosUsuario('view_commission_agent_sell')))->toBeNull();
});

it('UC-JUNICA-18: a OS da produção mostra o prazo e a etapa em andamento', function () {
    $f = vosAbrir('op', 1, vosUsuario('producao.access'));

    expect($f['titulo'])->toBe('OP 1')
        ->and($f['href'])->toBe('/producao/ordens/1')
        ->and(vosCampos($f))->toBe(['cliente' => 'Cliente Fictício', 'item' => 'Banner', 'prazo' => '14/12/2026',
            'situacao' => 'Em execução', 'etapa' => 'Impressão', 'venda' => '1164']);
});

it('UC-JUNICA-18: a OS da gráfica mostra o prazo e o nome da etapa', function () {
    $f = vosAbrir('os_grafica', 1, vosUsuario('comvis.os.view'));

    expect($f['titulo'])->toBe('OS 1182')
        ->and($f['href'])->toBe('/comunicacao-visual/ordens/1')
        ->and(vosCampos($f))->toBe(['cliente' => 'Cliente Fictício', 'item' => 'Adesivo das portas', 'prazo' => '14/12/2026',
            'etapa' => 'Acabamento', 'venda' => '1164']);
});

it('UC-JUNICA-18 [T0]: OS de outra empresa, apagada, sem permissão ou sem o pacote não abre', function () {
    $u = vosUsuario('producao.access', 'comvis.os.view');

    expect(vosAbrir('op', 1, $u))->not->toBeNull()
        ->and(vosAbrir('op', 2, $u))->toBeNull()
        ->and(vosAbrir('op', 1, $u, 99))->toBeNull()
        ->and(vosAbrir('op', 1, vosUsuario('comvis.os.view')))->toBeNull()
        ->and(vosAbrir('os_grafica', 1, $u))->not->toBeNull()
        ->and(vosAbrir('os_grafica', 2, $u))->toBeNull()
        ->and(vosAbrir('os_grafica', 1, $u, 99))->toBeNull()
        ->and(vosAbrir('os_grafica', 3, $u))->toBeNull()
        ->and(vosAbrir('os_grafica', 1, vosUsuario('producao.access')))->toBeNull();

    $this->pacotes = [];
    expect(vosAbrir('op', 1, $u))->toBeNull()
        ->and(vosAbrir('os_grafica', 1, $u))->toBeNull();
});
