<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Database\Seeders\MaterialSeeder;
use RuntimeException;

/**
 * Dados das 6 tarefas reais do teste de usabilidade (e2e/usabilidade-tarefas.spec.ts).
 *
 * TENANT FICTÍCIO 98 (ADR 0358 — nunca biz=4). A empresa, o local e o admin (user 98, papel
 * `Admin#98`) vêm do VisregEmptyTenantSeeder, chamado aqui primeiro. Este seeder só acrescenta o
 * que as tarefas precisam e que não existe num tenant vazio:
 *
 *   T1 · venda de balcão  → consumidor final + 3 produtos de vestuário sem controle de estoque
 *   T2 · baixa de recebível → cliente fictício com 1 título a receber em aberto + 1 conta bancária
 *   T4 · orçamento de banner → catálogo de materiais (MaterialSeeder, inclui "Lona Front 280g")
 *   T3/T5/T6 · nascem pela própria tela (veículo, OS, cliente; T6 lê a venda que a T1 grava)
 *
 * SEMANA DA GRÁFICA (T8+ · simulação de uma semana de comunicação visual, mesmo tenant 98):
 *   T8  · orçamento de adesivo   → acabamentos do catálogo (Ilhós, Laminação fosca) em cv_acabamentos
 *   T9  · aprovação de arte      → 1 OP do PCP com a prova JÁ enviada e esperando o cliente
 *                                  (a 1ª solicitação não tem botão na tela — achado registrado no spec)
 *   T10 · apontamento            → a mesma OP: etapa "Impressão" do user 98, liberada quando a T9 aprova
 *   T11/T12 · OS e instalação    → a OS nasce na T8; equipe ganha 1 instalador fictício
 *   T13 · compra recebida        → fornecedor fictício + produto de gráfica (vinil em rolo)
 *   T15 · cobrança               → 2º título vencido (cliente da padaria fictícia)
 *   T16 · gerente no celular     → 2 orçamentos enviados e parados + 2 cartões do motor (lembrar
 *                                  orçamento) + o resumo da manhã montado pelo próprio comando
 *   T18 · decisões do dia (Jana) → mais 2 orçamentos parados + 2 cartões (ORC-UX-0003/0004), para o
 *                                  dono decidir na tela única da Jana depois que a T16 decidiu os dela
 *   T19 · reparo                 → 5 etapas de reparo (a última é a de entregue), marca, tipo de
 *                                  aparelho, modelo, 1 peça e 1 cliente de assistência técnica
 *   T20 · mensalidade            → 1 plano + 1 assinatura ativa vencendo hoje; a fatura e o título nascem
 *                                  pelo comando agendado `rb:generate-invoices` (não há botão que gere)
 *   T21 · orçamento por m² na V3   → produto em m² + material "Lona 440g UX98" ligado a ele (perda 5%)
 *   Isolamento                   → business 99 (VisregTenantBLeakSeeder) — o spec entra com o user 99
 *                                  e confere que os nomes "UX98" não aparecem
 *
 * Nomes, telefones e documentos são FICTÍCIOS. Os nomes levam o marcador "UX98" para o teste de
 * isolamento poder procurá-los na tela do outro tenant.
 *
 * Só roda na lane e2e-gate. NÃO entra no visual-regression: lá o biz=98 é o tenant VAZIO das
 * baselines de estado vazio, e estes dados mudariam as fotos.
 *
 * Datas: o vencimento é o 1º dia do mês corrente, porque a Visão Unificada do Financeiro abre no
 * mês corrente. Aqui não há baseline de pixel para apodrecer (é medição de tarefa, não foto).
 *
 * IDEMPOTENTE pelas chaves de negócio (sku, contact_id, numero do título, nome da conta).
 */
class VisregUsabilidadeTarefasSeeder extends Seeder
{
    public const BIZ = VisregEmptyTenantSeeder::BIZ_EMPTY;

    public const USER = VisregEmptyTenantSeeder::USER_EMPTY;

    /** Produtos de vestuário da loja fictícia (preço de venda em reais, valores fictícios). */
    private const PRODUTOS = [
        ['sku' => 'UX-0001', 'nome' => 'Camiseta Básica Algodão', 'preco' => 59.90],
        ['sku' => 'UX-0002', 'nome' => 'Calça Jeans Reta', 'preco' => 149.90],
        ['sku' => 'UX-0003', 'nome' => 'Jaqueta Corta-Vento', 'preco' => 199.90],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class . ': seeder de fixture NAO roda em producao (APP_ENV=production).');
        }

        $this->call(VisregEmptyTenantSeeder::class);

        $this->consumidorFinal();
        $unidade = $this->unidade();
        foreach (self::PRODUTOS as $p) {
            $this->produto($p['sku'], $p['nome'], $p['preco'], $unidade);
        }
        $clienteId = $this->clienteDevedor();
        $this->tituloAReceber($clienteId);
        $this->contaBancaria();

        if (class_exists(MaterialSeeder::class) && DB::getSchemaBuilder()->hasTable('comvis_materiais')) {
            (new MaterialSeeder())->run(self::BIZ);
        }

        $this->semanaDaGrafica($unidade);
    }

    // ── Semana da gráfica (T8+) ─────────────────────────────────────────────────────────────

    /** Cada bloco é independente: um que falhe avisa e não derruba os outros (o spec acusa o que faltar). */
    private function semanaDaGrafica(int $unidade): void
    {
        $blocos = [
            // Primeiro: o VisregTenantBLeakSeeder grava o user 99 com id FIXO. Qualquer insert de user
            // por auto-incremento antes dele poderia pegar o id 99 e o login do "tenant 99" cairia no 98.
            'tenant 99 (isolamento)' => fn () => $this->call(VisregTenantBLeakSeeder::class),
            'acabamentos (T8)' => fn () => $this->acabamentos(),
            'produto e fornecedor (T13)' => fn () => $this->compraDeVinil($unidade),
            'instalador (T12)' => fn () => $this->instalador(),
            'título vencido da padaria (T15)' => fn () => $this->tituloDaPadaria(),
            'financeiro que não é o dono (T17)' => fn () => $this->financeiroNaoDono(),
            'cartões do gerente (T16, T18)' => fn () => $this->cartoesDoGerente(),
            'pacote do Reparo e da Cobrança (T19, T20)' => fn () => $this->pacoteDasJornadas(),
            'assistência técnica (T19)' => fn () => $this->reparo($unidade),
            'lona por m² na Venda V3 (T21)' => fn () => $this->lonaPorM2(),
            'mensalidade recorrente (T20)' => fn () => $this->mensalidade(),
            'OP com prova de arte (T9/T10)' => fn () => $this->ordemComProva($unidade),
        ];
        foreach ($blocos as $nome => $bloco) {
            try {
                $bloco();
            } catch (\Throwable $e) {
                $this->command?->warn("VisregUsabilidadeTarefasSeeder: bloco \"{$nome}\" falhou: ".$e->getMessage());
            }
        }
        $this->jornadasEntreTelas();
    }

    /** T23–T28 (doc §11) e a loja da venda sem internet (UC-VLOJ-821): cada frente tem o seu seeder; um que falhe avisa e não derruba os outros. */
    private function jornadasEntreTelas(): void
    {
        foreach ([VisregJornadaVendasSeeder::class, VisregJornadaProducaoSeeder::class, VisregJornadaServicosSeeder::class, VisregVendaSemInternetSeeder::class] as $seeder) {
            try {
                $this->call($seeder);
            } catch (\Throwable $e) {
                $this->command?->warn("VisregUsabilidadeTarefasSeeder: {$seeder} falhou: ".$e->getMessage());
            }
        }
    }

    /** T8: acabamentos que o vendedor escolhe na peça (UC-CVACB-01). Ilhós também mantém a T4 como está. */
    private function acabamentos(): void
    {
        if (! Schema::hasTable('cv_acabamentos')) {
            return;
        }
        $itens = [
            ['nome' => 'Ilhós', 'tipo' => 'unitario', 'preco' => 1.50],
            ['nome' => 'Laminação fosca', 'tipo' => 'm2', 'preco' => 18.00],
        ];
        foreach ($itens as $a) {
            if (DB::table('cv_acabamentos')->where('business_id', self::BIZ)->where('nome', $a['nome'])->exists()) {
                continue;
            }
            DB::table('cv_acabamentos')->insert($a + [
                'business_id' => self::BIZ, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** T13: vinil em rolo (produto simples do cadastro) e o fornecedor de quem a gráfica compra. */
    private function compraDeVinil(int $unidade): void
    {
        // Material comprado controla estoque: a busca de produto da compra só lista quem tem
        // `enable_stock` (PurchaseController::getProducts, check_enable_stock padrão ligado).
        $this->produto('UX-0004', 'Vinil adesivo branco rolo UX98', 89.90, $unidade, true);
        $this->contato('UX-FO0001', 'Distribuidora de Vinil Fictícia UX98', 'supplier', '');
    }

    /** Id fixo e alto do instalador: fora da faixa dos ids fixos dos outros seeders (1, 93–99). */
    public const USER_INSTALADOR = 98001;

    /** T12: alguém da equipe para a instalação (a agenda lista os users da empresa). */
    private function instalador(): void
    {
        if (DB::table('users')->where('username', 'ux98_instalador')->exists()) {
            return;
        }
        DB::table('users')->insert([
            'id' => self::USER_INSTALADOR,
            'user_type' => 'user',
            'surname' => 'Sr.',
            'first_name' => 'Ícaro',
            'last_name' => 'Instalador UX98',
            'username' => 'ux98_instalador',
            'email' => 'ux98-instalador@example.test',
            'password' => bcrypt(bin2hex(random_bytes(12))),
            'language' => 'pt',
            'business_id' => self::BIZ,
            'status' => 'active',
            'allow_login' => 0,
        ]);
    }

    public const USER_FINANCEIRO = 98002;

    /** Permissões de quem cuida do financeiro (o mesmo conjunto do papel Financeiro das empresas). */
    private const PERMISSOES_FINANCEIRO = [
        'financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view',
        'financeiro.contas_receber.create', 'financeiro.contas_receber.baixar', 'financeiro.contas_pagar.view', 'access_all_locations',
    ];

    /**
     * T17: alguém do financeiro que NÃO é o dono (papel `Financeiro#98`, sem `Admin#98`). Muda o valor
     * de um título e o valor novo espera o dono confirmar no celular (decisão [W] 2026-12-14).
     */
    private function financeiroNaoDono(): void
    {
        if (! DB::table('users')->where('id', self::USER_FINANCEIRO)->exists()) {
            DB::table('users')->insert([
                'id' => self::USER_FINANCEIRO,
                'user_type' => 'user',
                'surname' => 'Sra.',
                'first_name' => 'Fernanda',
                'last_name' => 'Financeiro UX98',
                'username' => 'ux98_financeiro',
                'email' => 'ux98-financeiro@example.test',
                'password' => bcrypt(bin2hex(random_bytes(12))),
                'language' => 'pt',
                'business_id' => self::BIZ,
                'status' => 'active',
                'allow_login' => 1,
            ]);
        }

        $papel = 'Financeiro#' . self::BIZ;
        $roleId = DB::table('roles')->where('name', $papel)->where('guard_name', 'web')->value('id')
            ?: DB::table('roles')->insertGetId(['name' => $papel, 'guard_name' => 'web', 'business_id' => self::BIZ]);

        foreach (self::PERMISSOES_FINANCEIRO as $nome) {
            $permId = DB::table('permissions')->where('name', $nome)->where('guard_name', 'web')->value('id')
                ?: DB::table('permissions')->insertGetId(['name' => $nome, 'guard_name' => 'web']);
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permId, 'role_id' => $roleId]);
        }
        DB::table('model_has_roles')->insertOrIgnore([
            'role_id' => $roleId, 'model_type' => \App\User::class, 'model_id' => self::USER_FINANCEIRO,
        ]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** T15: segundo título vencido, de outro cliente, para a cobrança. */
    private function tituloDaPadaria(): void
    {
        $clienteId = $this->contato('UX-CO0003', 'Padaria Pão Quente Fictícia UX98', 'customer', '(48) 99999-0001');
        if (DB::table('fin_titulos')->where('business_id', self::BIZ)->where('numero', 'UX-REC-002')->exists()) {
            return;
        }
        $venc = now()->startOfMonth()->toDateString();
        DB::table('fin_titulos')->insert([
            'business_id' => self::BIZ,
            'numero' => 'UX-REC-002',
            'tipo' => 'receber',
            'status' => 'aberto',
            'cliente_id' => $clienteId,
            'cliente_descricao' => 'Padaria Pão Quente Fictícia UX98',
            'valor_total' => 480.00,
            'valor_aberto' => 480.00,
            'moeda' => 'BRL',
            'emissao' => $venc,
            'vencimento' => $venc,
            'competencia_mes' => substr($venc, 0, 7),
            'origem' => 'manual',
            'parcela_numero' => 1,
            'parcela_total' => 1,
            'created_by' => self::USER,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * T16: dois orçamentos da gráfica enviados e sem resposta, e os cartões que o motor faria deles
     * (mesmos campos do OrcamentoParadoFonte). Gravados à mão porque o ciclo do motor sorteia o grupo
     * de controle e o teste precisa dos dois no grupo tratado. O resumo sai do comando de verdade.
     * Envio desligado (padrão): aprovar não manda mensagem a ninguém.
     */
    private function cartoesDoGerente(): void
    {
        if (! Schema::hasTable('comvis_orcamentos') || ! Schema::hasTable('forja_motor_tarefas')) {
            return;
        }
        $hoje = now('America/Sao_Paulo')->toDateString();
        $orcamentos = [
            ['numero' => 'ORC-UX-0001', 'cliente' => 'Padaria Pão Quente Fictícia UX98', 'cod' => 'UX-CO0003', 'fone' => '(48) 99999-0001', 'total' => 480.00, 'dias' => 9],
            ['numero' => 'ORC-UX-0002', 'cliente' => 'Auto Escola Rota Fictícia UX98', 'cod' => 'UX-CO0004', 'fone' => '(48) 99999-0002', 'total' => 1250.00, 'dias' => 12],
            // T18: o dono decide estes dois na tela única da Jana (os dois de cima são da T16).
            ['numero' => 'ORC-UX-0003', 'cliente' => 'Floricultura Jardim Fictícia UX98', 'cod' => 'UX-CO0005', 'fone' => '(48) 99999-0003', 'total' => 360.00, 'dias' => 7],
            ['numero' => 'ORC-UX-0004', 'cliente' => 'Academia Forte Fictícia UX98', 'cod' => 'UX-CO0006', 'fone' => '(48) 99999-0004', 'total' => 920.00, 'dias' => 10],
        ];
        foreach ($orcamentos as $o) {
            $contatoId = $this->contato($o['cod'], $o['cliente'], 'customer', $o['fone']);
            $orcId = DB::table('comvis_orcamentos')->where('business_id', self::BIZ)->where('numero', $o['numero'])->value('id');
            if (! $orcId) {
                $orcId = DB::table('comvis_orcamentos')->insertGetId([
                    'business_id' => self::BIZ,
                    'numero' => $o['numero'],
                    'contato_id' => $contatoId,
                    'vendedor_id' => self::USER,
                    'data_emissao' => now()->subDays($o['dias'])->toDateString(),
                    'data_validade' => now()->addDays(20)->toDateString(),
                    'status' => 'enviado',
                    'subtotal' => $o['total'],
                    'total' => $o['total'],
                    'created_at' => now()->subDays($o['dias']),
                    'updated_at' => now()->subDays($o['dias']),
                ]);
            }
            $chave = 'orcamento:'.(int) $orcId;
            $existe = DB::table('forja_motor_tarefas')->where('business_id', self::BIZ)->where('acao_tipo', 'lembrar_orcamento')
                ->where('chave', $chave)->exists();
            if ($existe) {
                continue;
            }
            DB::table('forja_motor_tarefas')->insert([
                'business_id' => self::BIZ,
                'ciclo_data' => $hoje,
                'objetivo' => 'vendas',
                'acao_tipo' => 'lembrar_orcamento',
                'acao_chave' => 'lembrar_orcamento:8-14',
                'chave' => $chave,
                'titulo' => sprintf('Retomar orçamento %s de %s, parado há %d dias', $o['numero'], $o['cliente'], $o['dias']),
                'explicacao' => json_encode([
                    'origem' => 'grafica', 'orcamento_id' => (int) $orcId, 'numero' => $o['numero'],
                    'cliente' => $o['cliente'], 'cliente_id' => $contatoId, 'total' => $o['total'],
                    'parado_desde' => now()->subDays($o['dias'])->toDateString(), 'dias_parado' => $o['dias'],
                    'dias_minimo' => 3, 'validade' => now()->addDays(20)->toDateString(), 'expira_em_dias' => 20,
                    'aberturas_link' => null,
                ], JSON_UNESCAPED_UNICODE),
                'rs_em_jogo' => $o['total'],
                'chance' => 0.3000,
                'urgencia' => 1.200,
                'minutos_dono' => 3,
                'risco' => 0.1000,
                'pontuacao' => round($o['total'] * 0.3 * 1.2, 4),
                'grupo' => 'tratado',
                'aviso' => 'resumo',
                'status' => 'proposta',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // O resumo da manhã é montado pelo comando do motor (sem IA por padrão; não envia nada).
        Artisan::call('forja:motor:resumo', ['--business' => (string) self::BIZ]);
    }

    /**
     * T9/T10: OP do PCP com o roteiro Arte → Aprovação do cliente → Impressão, a arte feita e a prova
     * já mandada ao cliente (mesma montagem do ProducaoAprovacaoArteContratoTest). As três etapas são do
     * user 98: ele faz o papel do designer e do operador.
     */
    private function ordemComProva(int $unidade): void
    {
        $processo = 'Modules\\Producao\\Services\\ProcessoDaOrdem';
        if (! class_exists($processo) || ! Schema::hasTable('pcp_aprovacoes_arte')) {
            return;
        }
        if (DB::table('pcp_postos')->where('business_id', self::BIZ)->where('codigo', 'UX-ARTE')->exists()) {
            return;
        }
        $this->produto('UX-0005', 'Adesivo de vitrine UX98', 120.00, $unidade);
        $productId = (int) DB::table('products')->where('business_id', self::BIZ)->where('sku', 'UX-0005')->value('id');

        app($processo)->garantir(self::BIZ);
        /** @var \App\User $user */
        $user = \App\User::query()->findOrFail(self::USER);
        $user->assignRole('producao.liberar#'.self::BIZ);

        $posto = \Modules\Producao\Entities\Posto::class;
        $ordem = \Modules\Producao\Entities\Ordem::class;
        $prog = \Modules\Producao\Entities\Programacao::class;
        // SUPERADMIN: fixture do tenant 98, gravada fora de requisição (sem sessão para o escopo).
        $arte = $posto::withoutGlobalScopes()->create(['business_id' => self::BIZ, 'codigo' => 'UX-ARTE', 'nome' => 'Arte',
            'tipo_custo' => 'pessoa', 'custo_hora' => '30.00']);
        $impressao = $posto::withoutGlobalScopes()->create(['business_id' => self::BIZ, 'codigo' => 'UX-IMPR', 'nome' => 'Impressão',
            'tipo_custo' => 'pessoa', 'custo_hora' => '45.00']);
        $op = $ordem::withoutGlobalScopes()->create(['business_id' => self::BIZ, 'transaction_id' => 980001,
            'transaction_sell_line_id' => 980001, 'product_id' => $productId, 'quantidade' => '1.0000',
            'current_stage_id' => app($processo)->etapaInicial(self::BIZ)->id]);
        $etapa = fn (int $bloco, string $nome, int $postoId) => $prog::withoutGlobalScopes()->create(['business_id' => self::BIZ,
            'os_tipo' => $ordem::OS_TIPO, 'os_id' => $op->id, 'posto_id' => $postoId, 'bloco' => $bloco, 'trilha' => 0,
            'nome' => $nome, 'user_id' => self::USER, 'inicio_previsto' => now()->addMinutes($bloco), 'fim_previsto' => now()->addHour(),
            'status' => 'pendente', 'created_by' => self::USER]);
        $pArte = $etapa(1, 'Arte', (int) $arte->id);
        $pAprovacao = $etapa(2, 'Aprovação do cliente', (int) $arte->id);
        $etapa(3, 'Impressão', (int) $impressao->id);

        app('Modules\\Producao\\Services\\SituacaoDaOrdem')->liberar(self::BIZ, (int) $op->id, $user);
        $apontamento = app('Modules\\Producao\\Services\\ApontamentoOperadorService');
        $ap = $apontamento->iniciar(self::BIZ, self::USER, (int) $pArte->id, 'ux98-i-'.uniqid(), now());
        $apontamento->concluir(self::BIZ, self::USER, (int) $ap->id, 'ux98-c-'.uniqid(), now());
        app('Modules\\Producao\\Services\\AprovacaoArteService')->solicitar(self::BIZ, (int) $op->id, (int) $pAprovacao->id,
            'https://arquivos.exemplo.test/adesivo-vitrine-ux98.png', $user);
    }

    /**
     * T19: assistência técnica. Cinco etapas de reparo na ordem do quadro (as quatro primeiras caem
     * uma em cada coluna; a de entregue é a coluna Pronto, KanbanProductionService::mapStatusesToColumns),
     * a marca/aparelho/modelo que a Nova OS lista, a peça que o técnico lança e o cliente que traz o aparelho.
     * Com etapas cadastradas o quadro sai do modo de exemplo (`data_source: live`) só no tenant 98.
     */
    private function reparo(int $unidade): void
    {
        if (! Schema::hasTable('repair_statuses') || ! Schema::hasTable('repair_job_sheets')) {
            return;
        }
        $etapas = [
            ['Recebido UX98', 1, 0], ['Em diagnóstico UX98', 2, 0], ['Aguardando peças UX98', 3, 0],
            ['Em conserto UX98', 4, 0], ['Entregue ao cliente UX98', 5, 1],
        ];
        foreach ($etapas as [$nome, $ordem, $concluida]) {
            if (! DB::table('repair_statuses')->where('business_id', self::BIZ)->where('name', $nome)->exists()) {
                DB::table('repair_statuses')->insert([
                    'business_id' => self::BIZ, 'name' => $nome, 'sort_order' => $ordem,
                    'is_completed_status' => $concluida, 'color' => '#64748b',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        $marca = DB::table('brands')->where('business_id', self::BIZ)->where('name', 'Marca Fictícia UX98')->value('id')
            ?: DB::table('brands')->insertGetId(['business_id' => self::BIZ, 'name' => 'Marca Fictícia UX98', 'use_for_repair' => 1, 'created_by' => self::USER, 'created_at' => now(), 'updated_at' => now()]);
        $aparelho = DB::table('categories')->where('business_id', self::BIZ)->where('category_type', 'device')->where('name', 'Celular UX98')->value('id')
            ?: DB::table('categories')->insertGetId(['business_id' => self::BIZ, 'name' => 'Celular UX98', 'category_type' => 'device', 'parent_id' => 0, 'created_by' => self::USER, 'created_at' => now(), 'updated_at' => now()]);
        if (! DB::table('repair_device_models')->where('business_id', self::BIZ)->where('name', 'Modelo X1 UX98')->exists()) {
            DB::table('repair_device_models')->insert([
                'business_id' => self::BIZ, 'name' => 'Modelo X1 UX98', 'brand_id' => $marca, 'device_id' => $aparelho,
                'created_by' => self::USER, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->produto('UX-0006', 'Tela de reposição UX98', 180.00, $unidade);
        $this->contato('UX-CO0007', 'Cliente do Reparo Fictício UX98', 'customer', '(48) 99999-0007');
    }

    /**
     * T19/T20: o Reparo e a Cobrança Recorrente checam o pacote da empresa (o admin 98 não é superadmin:
     * o Gate::before só libera `superadmin` a ADMINISTRATOR_USERNAMES). Acrescenta as duas chaves à
     * assinatura aprovada do 98 ou cria uma, no padrão do VisregPontoSubscriptionSeeder.
     */
    private function pacoteDasJornadas(): void
    {
        if (! Schema::hasTable('packages') || ! Schema::hasTable('subscriptions')) {
            return;
        }
        $chaves = ['repair_module' => '1', 'recurringbilling_module' => '1', 'comunicacao_visual_module' => '1'];
        $assinatura = DB::table('subscriptions')->where('business_id', self::BIZ)->where('status', 'approved')
            ->whereNull('deleted_at')->orderByDesc('id')->first();
        if ($assinatura) {
            $detalhes = array_merge((array) json_decode((string) $assinatura->package_details, true), $chaves);
            DB::table('subscriptions')->where('id', $assinatura->id)->update(['package_details' => json_encode($detalhes)]);

            return;
        }
        $nome = 'Visreg Usabilidade Jornadas';
        $pacote = DB::table('packages')->where('name', $nome)->value('id') ?: DB::table('packages')->insertGetId([
            'name' => $nome, 'description' => 'Fixture do e2e-gate: Reparo e Cobrança Recorrente no tenant 98.',
            'location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0,
            'interval' => 'years', 'interval_count' => 10, 'trial_days' => 0, 'price' => 0,
            'custom_permissions' => json_encode($chaves), 'created_by' => 1, 'is_active' => 1, 'is_private' => 1,
        ]);
        DB::table('subscriptions')->insert([
            'business_id' => self::BIZ, 'package_id' => $pacote,
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addYears(10)->toDateString(),
            'package_price' => 0,
            'package_details' => json_encode(['location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'name' => $nome] + $chaves),
            'created_id' => self::USER, 'paid_via' => 'fixture', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** T21: o produto que a Venda V3 lança por medida e o material que dá o preço dele (Ilhós já vem da T8). */
    private function lonaPorM2(): void
    {
        if (! Schema::hasColumn('comvis_materiais', 'product_id')) {
            return;
        }
        $unidade = DB::table('units')->where('business_id', self::BIZ)->where('short_name', 'm2')->value('id')
            ?: DB::table('units')->insertGetId(['business_id' => self::BIZ, 'actual_name' => 'Metro quadrado', 'short_name' => 'm2',
                'allow_decimal' => 1, 'created_by' => self::USER]);
        $this->produto('UX-0021', 'Lona impressa UX98', 50.00, (int) $unidade);
        $produtoId = (int) DB::table('products')->where('business_id', self::BIZ)->where('sku', 'UX-0021')->value('id');
        DB::table('comvis_materiais')->updateOrInsert(
            ['business_id' => self::BIZ, 'nome' => 'Lona 440g UX98'],
            ['categoria' => 'lona', 'unidade' => 'm2', 'preco_custo_m2' => 21, 'preco_venda_m2' => 50, 'perda_pct' => 5,
                'product_id' => $produtoId, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    /**
     * T20: um mensalista com assinatura ativa vencendo hoje. A fatura e o título a receber nascem como
     * em produção: pelo comando agendado (InvoiceGeneratorService → TituloDaFatura::lancar), que é
     * idempotente por `RB-{assinatura}-{mês}`. A NFS-e automática da fatura paga fica DESLIGADA para o
     * 98 (`NFSE_FATURA_RECORRENTE_BIZ` vazio no e2e-gate): nada é transmitido.
     */
    private function mensalidade(): void
    {
        if (! Schema::hasTable('rb_plans') || ! Schema::hasTable('rb_subscriptions')) {
            return;
        }
        $hoje = now('America/Sao_Paulo')->toDateString();
        $contatoId = $this->contato('UX-CO0008', 'Cliente Mensalista Fictício UX98', 'customer', '(48) 99999-0008');
        $planoId = DB::table('rb_plans')->where('business_id', self::BIZ)->where('slug', 'mensalidade-ux98')->value('id')
            ?: DB::table('rb_plans')->insertGetId([
                'business_id' => self::BIZ, 'name' => 'Mensalidade de suporte UX98', 'slug' => 'mensalidade-ux98',
                'valor' => 150.00, 'ciclo' => 'monthly', 'fiscal_type' => 'nfse',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        if (! DB::table('rb_subscriptions')->where('business_id', self::BIZ)->where('contact_id', $contatoId)->exists()) {
            DB::table('rb_subscriptions')->insert([
                'business_id' => self::BIZ, 'plan_id' => $planoId, 'contact_id' => $contatoId, 'status' => 'active',
                'start_date' => now()->subMonths(2)->toDateString(), 'next_due_date' => $hoje,
                'billing_anchor_date' => $hoje, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Artisan::call('rb:generate-invoices', ['--business' => (string) self::BIZ]);
    }

    /** Contato fictício idempotente pelo código (contact_id). Devolve o id. */
    private function contato(string $codigo, string $nome, string $tipo, string $celular): int
    {
        $id = DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', $codigo)->value('id');
        if ($id) {
            return (int) $id;
        }

        return (int) DB::table('contacts')->insertGetId([
            'business_id' => self::BIZ,
            'type' => $tipo,
            'name' => $nome,
            'supplier_business_name' => $tipo === 'supplier' ? $nome : null,
            'contact_id' => $codigo,
            'mobile' => $celular,
            'created_by' => self::USER,
            'is_default' => 0,
            'is_customer' => $tipo === 'customer' ? 1 : 0,
        ]);
    }

    private function consumidorFinal(): void
    {
        if (DB::table('contacts')->where('business_id', self::BIZ)->where('is_default', 1)->exists()) {
            return;
        }
        DB::table('contacts')->insert([
            'business_id' => self::BIZ,
            'type' => 'customer',
            'name' => 'Walk-In Customer',
            'contact_id' => 'UX-CO0001',
            'mobile' => '',
            'created_by' => self::USER,
            'is_default' => 1,
            'is_customer' => 1,
        ]);
    }

    private function unidade(): int
    {
        $id = DB::table('units')->where('business_id', self::BIZ)->value('id');

        return (int) ($id ?: DB::table('units')->insertGetId([
            'business_id' => self::BIZ, 'actual_name' => 'Peça', 'short_name' => 'Pç',
            'allow_decimal' => 0, 'created_by' => self::USER,
        ]));
    }

    /** Mesma estrutura do VisregTenantSeeder::ensureProduct (single, sem estoque, com local). */
    private function produto(string $sku, string $nome, float $preco, int $unidade, bool $controlaEstoque = false): void
    {
        if (DB::table('products')->where('business_id', self::BIZ)->where('sku', $sku)->exists()) {
            DB::table('products')->where('business_id', self::BIZ)->where('sku', $sku)
                ->update(['enable_stock' => $controlaEstoque ? 1 : 0]);

            return;
        }
        $productId = DB::table('products')->insertGetId([
            'name' => $nome, 'business_id' => self::BIZ, 'type' => 'single',
            'unit_id' => $unidade, 'sku' => $sku, 'barcode_type' => 'C128',
            'enable_stock' => $controlaEstoque ? 1 : 0, 'not_for_selling' => 0, 'is_inactive' => 0,
            'tax_type' => 'exclusive', 'created_by' => self::USER,
        ]);
        $pvId = DB::table('product_variations')->insertGetId([
            'product_id' => $productId, 'name' => 'DUMMY', 'is_dummy' => 1,
        ]);
        DB::table('variations')->insert([
            'name' => 'DUMMY', 'product_id' => $productId, 'product_variation_id' => $pvId,
            'sub_sku' => $sku,
            'default_purchase_price' => round($preco / 2, 2), 'dpp_inc_tax' => round($preco / 2, 2),
            'profit_percent' => 100,
            'default_sell_price' => $preco, 'sell_price_inc_tax' => $preco,
        ]);
        DB::table('product_locations')->insert([
            'product_id' => $productId, 'location_id' => VisregEmptyTenantSeeder::BIZ_EMPTY,
        ]);
    }

    private function clienteDevedor(): int
    {
        $id = DB::table('contacts')->where('business_id', self::BIZ)->where('contact_id', 'UX-CO0002')->value('id');
        if ($id) {
            return (int) $id;
        }

        return (int) DB::table('contacts')->insertGetId([
            'business_id' => self::BIZ,
            'type' => 'customer',
            'name' => 'Marina Fictícia Devedora',
            'contact_id' => 'UX-CO0002',
            'mobile' => '',
            'created_by' => self::USER,
            'is_default' => 0,
            // Papel "Cliente" (ADR 0188): sem ele a aba Clientes não lista o contato.
            'is_customer' => 1,
        ]);
    }

    private function tituloAReceber(int $clienteId): void
    {
        if (DB::table('fin_titulos')->where('business_id', self::BIZ)->where('numero', 'UX-REC-001')->exists()) {
            return;
        }
        $venc = now()->startOfMonth()->toDateString();
        DB::table('fin_titulos')->insert([
            'business_id' => self::BIZ,
            'numero' => 'UX-REC-001',
            'tipo' => 'receber',
            'status' => 'aberto',
            'cliente_id' => $clienteId,
            'cliente_descricao' => 'Marina Fictícia Devedora',
            'valor_total' => 320.00,
            'valor_aberto' => 320.00,
            'moeda' => 'BRL',
            'emissao' => $venc,
            'vencimento' => $venc,
            'competencia_mes' => substr($venc, 0, 7),
            'origem' => 'manual',
            'parcela_numero' => 1,
            'parcela_total' => 1,
            'created_by' => self::USER,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A baixa (FinBaixaSheet) exige uma conta de destino: sem ela o botão Confirmar fica desligado. */
    private function contaBancaria(): void
    {
        if (DB::table('accounts')->where('business_id', self::BIZ)->where('name', 'Conta Loja UX')->exists()) {
            return;
        }
        $accountId = DB::table('accounts')->insertGetId([
            'business_id' => self::BIZ,
            'name' => 'Conta Loja UX',
            'account_number' => '0001-UX',
            'created_by' => self::USER,
            'is_closed' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('fin_contas_bancarias')->insert([
            'business_id' => self::BIZ,
            'account_id' => $accountId,
            'banco_codigo' => '999',
            'agencia' => '0001',
            'carteira' => '1',
            // Documento do beneficiário: zeros montados em runtime (fictício; nenhum literal de CNPJ no código).
            'beneficiario_documento' => str_repeat('0', 14),
            'beneficiario_razao_social' => 'Loja Fictícia UX',
            'ativo_para_boleto' => 0,
            'tipo_conta' => 'corrente',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
