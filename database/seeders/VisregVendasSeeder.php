<?php

namespace Database\Seeders;

use App\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Modules\Crm\Services\Vendas\AjustesDeVendas;
use Modules\Crm\Services\Vendas\FunilDaEmpresa;
use Modules\Crm\Services\Vendas\ImplantacaoService;
use Modules\Crm\Services\Vendas\NegocioService;
use Modules\Crm\Services\Vendas\OfertaService;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Crm\Services\Vendas\TarefasDoNegocio;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Empresa fictícia 90 com venda e implantação ligadas, para e2e/vendas-telas.spec.ts: funil com negócios em
 * várias etapas, proposta com o cliente, um contrato e três implantações. Empresa própria, para não mudar a
 * lista dos outros testes.
 *
 * Só na lane e2e-gate, nunca em produção. Nomes, preços e telefones inventados. Idempotente pela empresa.
 */
class VisregVendasSeeder extends Seeder
{
    public const BIZ = 90;

    public const USER = 90001;

    /** Links do cliente: fixos para o teste abrir. */
    public const LINK_PROPOSTA = 'visregpropostavisregpropostavisregpropostavisreg';

    public const LINK_IMPLANTACAO = 'visregimplantavisregimplantavisregimplantavisreg';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': seeder de fixture NAO roda em producao.');
        }
        $dona = DB::table('business')->where('id', self::BIZ)->value('name');
        if (! Schema::hasTable('crm_implantacoes') || $dona === 'Software Modelo (fictícia)') {
            return;
        }
        if ($dona !== null) { // calado, o teste de tela abriria a empresa de outro
            throw new RuntimeException(static::class.': a empresa '.self::BIZ.' já é de outro seeder.');
        }
        $this->empresa();
        [$eu, $ana] = [self::USER, self::USER + 1];
        foreach (array_diff(array_keys(RecursosDeVendas::CATALOGO), ['fila_de_migracao']) as $r) { // a fila é só da empresa que opera o sistema
            app(RecursosDeVendas::class)->definir(self::BIZ, $r, true, $eu);
        }
        $tab = $this->ajustes($eu, $ana);
        $ids = $this->negocios($eu, $ana);
        [$negocios, $ofertas, $tarefas] = [app(NegocioService::class), app(OfertaService::class), app(TarefasDoNegocio::class)];

        $aberto = $ids[2];
        DB::table('crm_deals')->where('id', $aberto)->update(['qualificacao' => json_encode(['ramo' => 'grafica', 'porte' => 'pequena', 'urgencia' => 'este_mes'])]);
        $negocios->definirPessoas(self::BIZ, $aberto, [['nome' => 'Joana Lima', 'papel' => 'decide', 'email' => 'joana@example.test'], ['nome' => 'Rui Alves', 'papel' => 'usa']], 0, $eu);
        $t = $tarefas->criar(self::BIZ, $aberto, 'ligacao', 'Tirar dúvida sobre o prazo', now()->subDay(), $eu);
        $tarefas->concluir(self::BIZ, $aberto, $t, 'Pediu a proposta por escrito', $eu);
        $tarefas->criar(self::BIZ, $aberto, 'demonstracao', 'Mostrar o orçamento na prática', now()->addDays(2), $eu, null, 'https://sala.example.test/demo');
        $tarefas->criar(self::BIZ, $aberto, 'retorno', 'Confirmar quem assina', now()->subHours(3), $eu);

        foreach ([$aberto, $ids[4]] as $k => $n) {
            $o = $ofertas->salvar(self::BIZ, $n, null, ['titulo' => 'Sistema para a gráfica', 'texto' => "Orçamento, produção e financeiro no mesmo lugar.\nA implantação começa na semana do aceite.", 'valida_ate' => today()->addDays(12)->toDateString(),
                'comparativo' => [['item' => 'Orçamento', 'hoje' => 'Na planilha', 'depois' => 'No sistema, com o preço certo']],
                'opcoes' => [['nome' => 'Uma loja', 'itens' => [['tabela_id' => $tab[0], 'quantidade' => 1, 'desconto_pct' => 5], ['tabela_id' => $tab[1], 'quantidade' => 1]]], ['nome' => 'Duas lojas', 'itens' => [['tabela_id' => $tab[0], 'quantidade' => 1], ['tabela_id' => $tab[2], 'quantidade' => 1, 'loja' => 'Loja do Centro'], ['tabela_id' => $tab[1], 'quantidade' => 1]]]]], $eu);
            $link = substr($ofertas->link(self::BIZ, $o, $eu)['url'], -48);
            if ($k === 0) {
                DB::table('crm_ofertas')->where('id', $o)->update(['token_hash' => hash('sha256', self::LINK_PROPOSTA)]);

                continue;
            }
            $ofertas->decidir($link, true, ['opcao' => 2, 'nome' => 'Marta Souza'], null, null);
            $negocios->mover(self::BIZ, $n, 'ganho', ['prometido' => 'Treinar a equipe num sábado e manter o preço por um ano.'], $eu);
        }
        $negocios->mover(self::BIZ, $ids[5], 'perdido', ['motivo' => 'preco'], $eu);
        $this->implantacoes($ids, $eu, $ana);
    }

    /** @return list<int> a tabela de preços */
    private function ajustes(int $eu, int $ana): array
    {
        $a = app(AjustesDeVendas::class);
        foreach ([
            'metas' => ['meses' => [now()->format('Y-m') => [$ana => 5000, $eu => 3000]]], 'comissao' => ['pct' => 5], 'capacidade' => ['por_mes' => 6, 'custo_hora' => 80, 'suporte_id' => $ana],
            'equipes' => ['equipes' => [['nome' => 'Vendas', 'gerente_id' => $eu, 'membros' => [$ana]]]], 'rodizio' => ['quem' => [['user_id' => $ana, 'ramos' => ['grafica'], 'regioes' => ['SC'], 'portes' => ['pequena']]]],
            'perguntas' => ['ramos' => [['ramo' => 'grafica', 'perguntas' => ['Quantas máquinas de impressão?', 'Usa outro sistema hoje?']]]],
            'roteiros' => ['ramos' => [['ramo' => 'grafica', 'mostrar' => ['Orçamento com o preço da tabela', 'Da ordem de serviço à entrega'], 'nao_prometer' => ['Data para função que ainda não existe']]]],
            'trilhas' => ['trilhas' => [['funcao' => 'Balcão', 'aulas' => [['titulo' => 'Fazer uma venda', 'ajuda' => 'https://aulas.example.test/venda', 'perguntas' => [['pergunta' => 'Como estorno uma venda?', 'resposta' => 'Abra a venda e toque em Devolver.']]]]]]],
            'mensagens' => ['por_etapa' => ['proposta' => 'Oi, {nome}! Conseguiu ver a proposta?']],
        ] as $chave => $valor) {
            $a->gravar(self::BIZ, $chave, $valor, $eu);
        }
        app(FunilDaEmpresa::class)->salvar(self::BIZ, null, 'Migração', 'migracao', [['rotulo' => 'Conversa', 'chance' => 40, 'prazo_dias' => 5], ['rotulo' => 'Simulação', 'chance' => 80, 'prazo_dias' => 7]]);

        return array_map(fn ($p) => (int) DB::table('crm_tabela_precos')->insertGetId(['business_id' => self::BIZ, 'nome' => $p[0], 'tipo' => $p[1], 'preco' => $p[2], 'horas' => $p[3], 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]),
            [['Plano Completo', 'mensal', 350, null], ['Implantação', 'unico', 1800, 20], ['Loja extra', 'mensal', 90, null]]);
    }

    /** @return list<int> */
    private function negocios(int $eu, int $ana): array
    {
        $etapas = ['lead', 'qualificacao', 'proposta', 'qualificacao', 'negociacao', 'lead'];
        $ids = [];
        foreach (['Letreiros Amostra', 'Oficina Amostra', 'Gráfica Modelo Fictícia Comunicação Visual Ltda', 'Loja Exemplo', 'Clínica Fictícia', 'Malharia Exemplo'] as $k => $nome) {
            $c = DB::table('contacts')->insertGetId(['business_id' => self::BIZ, 'type' => 'customer', 'name' => 'Joana Lima', 'supplier_business_name' => $nome, 'mobile' => '0000-000'.$k, 'email' => "contato{$k}@example.test", 'contact_id' => 'VV'.$k, 'created_by' => $eu, 'created_at' => now(), 'updated_at' => now()]);
            $ids[] = self::USER + 100 + $k;
            DB::table('crm_deals')->insert(['id' => self::USER + 100 + $k, 'business_id' => self::BIZ, 'contact_id' => $c, 'titulo' => 'Sistema para '.$nome, 'stage' => $etapas[$k], 'valor_estimado' => 1200 + 350 * $k, 'owner_user_id' => $k % 2 ? $ana : $eu,
                'data_fechamento_prevista' => today()->addDays(3 + $k)->toDateString(), 'etapa_desde' => now()->subDays(12 - $k), 'origem' => $k % 2 ? 'formulario' : 'manual', 'created_at' => now()->subDays(20 - $k), 'updated_at' => now()]);
        }

        return $ids;
    }

    /** @param list<int> $ids */
    private function implantacoes(array $ids, int $eu, int $ana): void
    {
        $s = app(ImplantacaoService::class);
        $i = (int) DB::table('crm_implantacoes')->where('deal_id', $ids[4])->value('id');
        $s->mudarInicio(self::BIZ, $i, today()->subDays(20), $eu);
        foreach (DB::table('crm_implantacao_tarefas')->where('implantacao_id', $i)->whereIn('chave', ['conversa', 'dados_empresa', 'cadastro'])->orderBy('ordem')->pluck('id') as $t) {
            $s->concluirTarefa(self::BIZ, $i, (int) $t, $eu);
        }
        $s->registrar(self::BIZ, $i, 'hora', 'Cadastro da empresa', ['minutos' => 210], $eu);
        $s->registrar(self::BIZ, $i, 'risco', 'Cliente ainda não mandou as listas', ['responsavel_id' => $eu, 'data' => today()->addDays(2)->toDateString()], $eu);
        $s->registrar(self::BIZ, $i, 'treino', 'Treino: Balcão', ['responsavel_id' => $ana, 'data' => today()->addDays(3)->toDateString(), 'dados' => ['funcao' => 'Balcão']], $eu);
        $s->comecouAUsar(self::BIZ, $i, today()->subDays(6), $eu);
        $s->link(self::BIZ, $i, $eu);
        DB::table('crm_implantacoes')->where('id', $i)->update(['token_hash' => hash('sha256', self::LINK_IMPLANTACAO)]);
        foreach ([[1, 'Oficina Amostra', 'oficina', $ana], [3, 'Loja Exemplo', 'loja_de_roupa', $eu]] as [$k, $titulo, $ramo, $quem]) {
            $p = $s->criar(self::BIZ, ['contact_id' => DB::table('crm_deals')->where('id', $ids[$k])->value('contact_id'), 'titulo' => $titulo, 'ramo' => $ramo, 'inicio' => today()->subDays(5)->toDateString(), 'responsavel_id' => $quem], $eu);
        }
        $s->pausar(self::BIZ, $p, 'cliente', 'Reforma da loja', $eu);
    }

    /** Empresa, dono e vendedora; a trava de FK sai só porque empresa e dono apontam um para o outro. */
    private function empresa(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            DB::table('business')->insert(['id' => self::BIZ, 'name' => 'Software Modelo (fictícia)', 'currency_id' => DB::table('currencies')->min('id') ?: 1, 'owner_id' => self::USER, 'time_zone' => 'America/Sao_Paulo']);
            foreach (['Dono', 'Ana'] as $k => $nome) {
                DB::table('users')->insert(['id' => self::USER + $k, 'user_type' => 'user', 'surname' => '', 'first_name' => $nome, 'last_name' => 'Modelo', 'username' => 'visreg_vendas_'.$k, 'email' => "visreg-vendas-{$k}@example.test",
                    'password' => Hash::make(bin2hex(random_bytes(12))), 'language' => 'pt', 'business_id' => self::BIZ, 'status' => 'active', 'allow_login' => 1]);
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1');
        }
        \Tests\Support\EstoqueFixture::locationId(self::BIZ);
        $papel = Role::firstOrCreate(['name' => 'Admin#'.self::BIZ, 'guard_name' => 'web'], ['business_id' => self::BIZ]);
        User::findOrFail(self::USER)->assignRole($papel);
    }
}
