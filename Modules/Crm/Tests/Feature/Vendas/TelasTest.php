<?php
// @covers-us US-CRM-099
// @covers-us US-CRM-100

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/_ajuda.php';
uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O que cada tela recebe é o que ela desenha. O teste do navegador (tests/js/crm-vendas-telas.test.tsx) desenha as telas com
 * `tests/js/apoio/crm-vendas.json`; aqui se confere que o servidor manda os mesmos campos. Mudou um campo de propósito?
 * Rode com VD_RETRATO=1 para refazer o arquivo e veja se a tela acompanha.
 */
const VD_RETRATO = 'tests/js/apoio/crm-vendas.json';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    vdEmpresas();
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    config(['constants.operator_business_id' => 98, 'officeimpresso.mensalidade_business_id' => 0]);
});

/** A página como o navegador vê: a primeira resposta e as partes que chegam depois. @return array{tela: string, props: array<string, mixed>} */
function vdTela(?User $u, string $url): array
{
    $v = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $t = $u !== null ? test()->actingAs($u) : test();
    $r = $t->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $v])->assertOk();
    $tela = $r->json('component');
    $props = $r->json('props');
    foreach ((array) $r->json('deferredProps') as $grupo) {
        $p = $t->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $v, 'X-Inertia-Partial-Component' => $tela, 'X-Inertia-Partial-Data' => implode(',', $grupo)])->assertOk();
        $props = array_merge($props, array_intersect_key($p->json('props'), array_flip($grupo)));
    }
    $casco = array_flip(array_keys(test()->actingAs(vdPessoa('ana'))->get('/crm/funil', ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $v])->json('props')));
    $funil = array_flip(['filtros', 'etapas', 'funis', 'completo', 'motivos', 'pode_gerir', 'pede_prometido', 'equipe', 'pode_editar']);

    return ['tela' => $tela, 'props' => array_diff_key($props, array_diff_key($casco, $funil))];
}

/** Só os nomes dos campos, para comparar formas sem comparar valores. Lista vale pelo primeiro item; dicionário de chave variável, pelo valor. */
function vdForma(mixed $v): mixed
{
    if (! is_array($v)) {
        return '';
    }
    if ($v === [] || array_is_list($v)) {
        return $v === [] ? '' : ['[]' => vdForma($v[0])];
    }
    ksort($v);

    return array_map(vdForma(...), $v);
}

/** Uma empresa de software inteira, com tudo ligado. Só dado fictício. @return array<string, array{tela: string, props: array<string, mixed>}> */
function vdTodasAsTelas(): array
{
    vdLigar(array_keys(\Modules\Crm\Services\Vendas\RecursosDeVendas::CATALOGO));
    $g = vdPessoa('gerente', ['crm.funil.ver', 'crm.funil.editar', 'crm.vendas.gerir', 'crm.implantacao.ver', 'crm.implantacao.editar', 'officeimpresso.access', 'superadmin', 'access_all_locations']);
    $ana = vdPessoa('ana');
    vdAjuste('metas', ['meses' => [now()->format('Y-m') => [$ana->id => 5000, $g->id => 3000]]]);
    vdAjuste('comissao', ['pct' => 5]);
    vdAjuste('equipes', ['equipes' => [['nome' => 'Vendas', 'gerente_id' => $g->id, 'membros' => [$ana->id]]]]);
    vdAjuste('rodizio', ['quem' => [['user_id' => $ana->id, 'ramos' => ['grafica'], 'regioes' => ['SC'], 'portes' => ['pequena']]]]);
    vdAjuste('perguntas', ['ramos' => [['ramo' => 'grafica', 'perguntas' => ['Quantas máquinas de impressão?', 'Usa outro sistema hoje?']]]]);
    vdAjuste('roteiros', ['ramos' => [['ramo' => 'grafica', 'mostrar' => ['Orçamento com o preço da tabela', 'Da ordem de serviço à entrega'], 'nao_prometer' => ['Data para função que ainda não existe']]]]);
    vdAjuste('regras', ['regras' => [['quando' => 'etapa', 'etapa' => 'proposta', 'fazer' => 'tarefa', 'titulo' => 'Ligar para tirar dúvida', 'dias' => 2]]]);
    vdAjuste('trilhas', ['trilhas' => [['funcao' => 'Balcão', 'aulas' => [['titulo' => 'Fazer uma venda', 'ajuda' => null]]]]]);
    vdAjuste('mensagens', ['por_etapa' => ['proposta' => 'Oi, {nome}! Conseguiu ver a proposta?']]);
    vdAjuste('capacidade', ['por_mes' => 6, 'custo_hora' => 80]);
    foreach ([['Plano Completo', 'mensal', 350, null], ['Implantação', 'unico', 1800, 20], ['Loja extra', 'mensal', 90, null]] as [$n, $t, $p, $h]) {
        DB::table('crm_tabela_precos')->insert(['business_id' => 98, 'nome' => $n, 'tipo' => $t, 'preco' => $p, 'horas' => $h, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    test()->actingAs($g)->post('/crm/vendas/ajustes/funis', ['nome' => 'Migração', 'uso' => 'migracao', 'etapas' => [['rotulo' => 'Conversa', 'chance' => 40, 'prazo_dias' => 5, 'obrigatorios' => ['valor_estimado']], ['rotulo' => 'Simulação', 'chance' => 80, 'prazo_dias' => 7]]])->assertSessionHasNoErrors();

    // Funil com vida: abertos em várias etapas, um ganho e um perdido.
    $clientes = ['Gráfica Horizonte', 'Oficina do Vale', 'Loja Bem Vestir', 'Clínica Bom Passo', 'Letreiros Aurora', 'Malharia Serra'];
    $etapas = ['lead', 'qualificacao', 'qualificacao', 'proposta', 'negociacao', 'lead'];
    $ids = [];
    foreach ($clientes as $k => $nome) {
        $c = vdContato(['name' => 'Joana Lima', 'supplier_business_name' => $nome, 'mobile' => '4899999000'.$k, 'email' => "contato{$k}@teste.local"]);
        $ids[] = vdNegocio($k % 2 ? $g : $ana, ['contact_id' => $c, 'titulo' => 'Sistema para '.$nome, 'stage' => $etapas[$k], 'valor_estimado' => 1200 + 350 * $k, 'data_fechamento_prevista' => today()->addDays(3 + $k)->toDateString(), 'etapa_desde' => now()->subDays(12 - $k), 'origem' => $k % 2 ? 'formulario' : 'manual', 'utm_source' => $k === 1 ? 'google' : null]);
    }
    $n = $ids[3];
    test()->actingAs($g)->patch("/crm/negocios/{$n}", ['versao' => 0, 'qualificacao' => ['ramo' => 'grafica', 'porte' => 'pequena', 'urgencia' => 'este_mes', 'p_usa_outro_sistema_hoje' => 'Planilha']])->assertSessionHasNoErrors();
    test()->actingAs($g)->put("/crm/negocios/{$n}/pessoas", ['versao' => (int) vdD($n)->versao, 'pessoas' => [['nome' => 'Joana Lima', 'papel' => 'decide', 'email' => 'joana@teste.local', 'telefone' => '48 99999-0003'], ['nome' => 'Rui Alves', 'papel' => 'usa']]])->assertSessionHasNoErrors();
    test()->actingAs($g)->post("/crm/negocios/{$n}/tarefas", ['tipo' => 'ligacao', 'titulo' => 'Tirar dúvida sobre o prazo', 'vence_em' => now()->subHour()->toDateTimeString()]);
    test()->actingAs($g)->post("/crm/negocios/{$n}/tarefas", ['tipo' => 'demonstracao', 'titulo' => 'Mostrar o orçamento na prática', 'vence_em' => now()->addDays(2)->toDateTimeString()]);
    test()->actingAs($g)->patch("/crm/negocios/{$n}/tarefas/".DB::table('crm_negocio_tarefas')->where('deal_id', $n)->min('id'), ['feita' => true, 'resultado' => 'Pediu a proposta por escrito']);
    test()->actingAs($g)->post("/crm/negocios/{$n}/tarefas", ['tipo' => 'retorno', 'titulo' => 'Confirmar quem assina', 'vence_em' => now()->subHour()->toDateTimeString()]);
    $of = app(\Modules\Crm\Services\Vendas\OfertaService::class);
    $tab = DB::table('crm_tabela_precos')->where('business_id', 98)->orderBy('id')->pluck('id');
    $dados = ['titulo' => 'Sistema para a gráfica', 'texto' => "Orçamento, produção e financeiro no mesmo lugar.\nA implantação começa na semana do aceite.", 'valida_ate' => today()->addDays(12)->toDateString(), 'comparativo' => [['item' => 'Orçamento', 'hoje' => 'Na planilha', 'depois' => 'No sistema, com o preço certo']],
        'opcoes' => [['nome' => 'Uma loja', 'itens' => [['tabela_id' => $tab[0], 'quantidade' => 1, 'desconto_pct' => 5], ['tabela_id' => $tab[1], 'quantidade' => 1]]], ['nome' => 'Duas lojas', 'itens' => [['tabela_id' => $tab[0], 'quantidade' => 1], ['tabela_id' => $tab[2], 'quantidade' => 1, 'loja' => 'Loja do Centro'], ['tabela_id' => $tab[1], 'quantidade' => 1]]]]];
    $o = $of->salvar(98, $n, null, $dados, (int) $g->id);
    $token = substr($of->link(98, $o, (int) $g->id)['url'], -48);
    $of->abriu($token, null, 'Mozilla/5.0');
    $tela['proposta'] = vdTela($g, "/crm/negocios/{$n}/proposta/{$o}");
    $tela['negocio_aberto'] = vdTela($g, "/crm/negocios/{$n}");
    $tela['proposta_publica'] = vdTela(null, "/proposta/{$token}");
    $of->decidir($token, true, ['opcao' => 2, 'nome' => 'Joana Lima'], null, null);
    test()->actingAs($g)->post("/crm/negocios/{$n}/etapa", ['etapa' => 'ganho', 'prometido' => 'Treinar a equipe num sábado e manter o preço por um ano.'])->assertSessionHasNoErrors();
    test()->actingAs($g)->post("/crm/negocios/{$ids[5]}/etapa", ['etapa' => 'perdido', 'motivo' => 'preco'])->assertSessionHasNoErrors();
    $tela['negocio_ganho'] = vdTela($g, "/crm/negocios/{$n}");
    $tela['funil'] = vdTela($g, '/crm/funil');
    $tela['vendas'] = vdTela($g, '/crm/vendas');

    $i = (int) DB::table('crm_implantacoes')->where('deal_id', $n)->value('id');
    $s = app(\Modules\Crm\Services\Vendas\ImplantacaoService::class);
    $s->mudarInicio(98, $i, today()->subDays(20), (int) $g->id);
    foreach (DB::table('crm_implantacao_tarefas')->where('implantacao_id', $i)->whereIn('chave', ['conversa', 'dados_empresa', 'cadastro'])->orderBy('ordem')->pluck('id') as $t) {
        $s->concluirTarefa(98, $i, (int) $t, (int) $g->id);
    }
    foreach ([['hora', 'Cadastro da empresa', ['minutos' => 210]], ['risco', 'Cliente ainda não mandou as listas', ['responsavel_id' => $g->id, 'data' => today()->addDays(2)->toDateString()]], ['treino', 'Treino: Balcão', ['responsavel_id' => $ana->id, 'data' => today()->toDateString(), 'dados' => ['funcao' => 'Balcão']]], ['satisfacao', 'Primeira semana', ['nota' => 9, 'texto' => 'Gostou do orçamento.']]] as [$t, $titulo, $x]) {
        $s->registrar(98, $i, $t, $titulo, $x, (int) $g->id);
    }
    $s->comecouAUsar(98, $i, today()->subDays(6), (int) $g->id);
    $s->criar(98, ['contact_id' => DB::table('crm_deals')->where('id', $ids[1])->value('contact_id'), 'titulo' => 'Oficina do Vale', 'ramo' => 'oficina', 'inicio' => today()->toDateString(), 'responsavel_id' => $ana->id], (int) $g->id);
    $p = $s->criar(98, ['contact_id' => DB::table('crm_deals')->where('id', $ids[2])->value('contact_id'), 'titulo' => 'Loja Bem Vestir', 'ramo' => 'loja_de_roupa', 'inicio' => today()->subDays(5)->toDateString(), 'responsavel_id' => $g->id], (int) $g->id);
    $s->pausar(98, $p, 'cliente', 'Reforma da loja', (int) $g->id);
    $tela['implantacoes'] = vdTela($g, '/crm/implantacoes');
    $tela['implantacao'] = vdTela($g, "/crm/implantacoes/{$i}");
    $tela['implantacao_publica'] = vdTela(null, '/implantacao/'.substr($s->link(98, $i, (int) $g->id), -48));

    $lote = app(\Modules\Crm\Services\Vendas\ImportacaoDeLista::class);
    $l = $lote->receber(98, 'contatos', 'Feira de março', "nome;telefone;email\nLia Rocha;48 98888-1111;lia@teste.local\n;;\n", (int) $g->id);
    (new \Modules\Crm\Jobs\ImportarListaJob(98, $l))->handle($lote);
    $tela['ajustes'] = vdTela($g, '/crm/vendas/ajustes');

    DB::table('crm_migracoes')->insert(['business_id' => 98, 'empresa_id' => 99, 'situacao' => 'virada', 'onda' => 1, 'prioridade' => 5, 'virada_em' => today()->subDays(4)->toDateString(), 'juntos_ate' => today()->addDays(20)->toDateString(), 'responsavel_id' => $g->id,
        'conferencia' => json_encode(['totais' => ['Clientes' => ['antigo' => 812, 'novo' => 812]], 'em' => now()->toIso8601String()]), 'historico' => json_encode([['de' => 'marcada', 'para' => 'virada', 'nota' => null, 'user_id' => $g->id, 'em' => now()->toIso8601String()]]), 'created_at' => now(), 'updated_at' => now()]);
    $tela['migracao'] = vdTela($g, '/crm/migracao');

    return $tela;
}

it('UC-VDAJU-05 · toda tela nova existe e recebe do servidor os campos que ela desenha', function () {
    $telas = vdTodasAsTelas();
    if (getenv('VD_RETRATO')) {
        // uma tela por linha: o diff mostra qual mudou
        $linhas = array_map(fn ($n) => json_encode($n).':'.preg_replace('/"token":"[^"]+"/', '"token":"exemplo"', (string) json_encode($telas[$n], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), array_keys($telas));
        file_put_contents(base_path(VD_RETRATO), "{\n".implode(",\n", $linhas)."\n}\n");
    }
    $retrato = json_decode((string) file_get_contents(base_path(VD_RETRATO)), true);
    expect(array_keys($telas))->toBe(array_keys($retrato));
    foreach ($telas as $nome => $t) {
        expect(is_file(base_path('Modules/Crm/Resources/js/Pages/'.$t['tela'].'.tsx')))->toBeTrue($t['tela'])->and($t['tela'])->toBe($retrato[$nome]['tela']);
        // chaves com o número da pessoa ou da etapa mudam de uma base para outra
        $limpa = function (array $p): array {
            unset($p['ajustes']['metas'], $p['equipe'], $p['responsaveis'], $p['fila'], $p['lotes']);

            return $p;
        };
        expect(vdForma($limpa($t['props'])))->toBe(vdForma($limpa($retrato[$nome]['props'])), $nome);
    }
});
