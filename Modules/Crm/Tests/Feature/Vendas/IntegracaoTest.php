<?php
// @covers-us US-CRM-113

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

require_once __DIR__.'/_ajuda.php';
uses(Tests\TestCase::class, DatabaseTransactions::class);

/** O que as telas fazem, por integração: mesma permissão, mesma função ligada, mesma empresa. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Precisa do MySQL.');
    }
    vdEmpresas();
    vdLigar('negocio_completo');
});

function vdToken(User $u): void
{
    Passport::actingAs($u, [], 'api');
}

it('UC-VDINT-01 · outro sistema cria, lê, corrige e move o negócio, com as mesmas regras da tela', function () {
    vdToken(vdPessoa('ana'));
    $r = $this->postJson('/connector/api/crm/negocios', ['titulo' => 'Pedido do site', 'contact_id' => vdContato(), 'valor_estimado' => 1234.565])->assertCreated();
    $n = $r->json('data.id');
    expect($r->json('data.origem'))->toBe('integracao')->and($r->json('data.valor_estimado'))->toBe(1234.57)->and(DB::table('crm_negocio_tarefas')->where('deal_id', $n)->count())->toBe(1);
    $this->patchJson("/connector/api/crm/negocios/{$n}", ['versao' => $r->json('data.versao'), 'titulo' => 'Pedido corrigido'])->assertOk()->assertJsonPath('data.titulo', 'Pedido corrigido');
    $this->patchJson("/connector/api/crm/negocios/{$n}", ['versao' => $r->json('data.versao'), 'titulo' => 'Por cima'])->assertStatus(422);
    $this->postJson("/connector/api/crm/negocios/{$n}/etapa", ['etapa' => 'perdido'])->assertStatus(422);
    $this->postJson("/connector/api/crm/negocios/{$n}/etapa", ['etapa' => 'perdido', 'motivo' => 'preco'])->assertOk()->assertJsonPath('data.motivo_perda', 'preco');
    $this->getJson('/connector/api/crm/negocios?etapa=perdido')->assertOk()->assertJsonFragment(['titulo' => 'Pedido corrigido']);
    expect($this->getJson("/connector/api/crm/negocios/{$n}")->assertOk()->json('data'))->toHaveKeys(['pessoas', 'propostas', 'versao']);
});

it('UC-VDINT-02 · sem permissão 403, função desligada 404, e o vendedor só alcança os seus', function () {
    vdLigar('visao_por_vendedor');
    $n = vdNegocio(vdPessoa('ana'));
    vdToken(vdPessoa('zeca', []));
    $this->getJson('/connector/api/crm/negocios')->assertForbidden();
    vdToken(vdPessoa('rui'));
    $this->getJson("/connector/api/crm/negocios/{$n}")->assertNotFound();
    expect($this->getJson('/connector/api/crm/negocios')->assertOk()->json('total'))->toBe(0);
    $this->getJson('/connector/api/crm/implantacoes')->assertForbidden();
    vdToken(vdGerente());
    $this->getJson('/connector/api/crm/implantacoes')->assertNotFound();
});

it('UC-VDINT-03 · o token de uma empresa não lê, não muda e não usa cliente da outra [T0]', function () {
    $n = vdNegocio(vdPessoa('ana'));
    vdLigar('negocio_completo', 99);
    vdToken(vdPessoa('bia', ['crm.funil.ver', 'crm.funil.editar'], 99));
    $this->getJson("/connector/api/crm/negocios/{$n}")->assertNotFound();
    $this->patchJson("/connector/api/crm/negocios/{$n}", ['versao' => 0, 'titulo' => 'x'])->assertNotFound();
    $this->postJson("/connector/api/crm/negocios/{$n}/etapa", ['etapa' => 'proposta'])->assertNotFound();
    $this->postJson('/connector/api/crm/negocios', ['titulo' => 'x', 'contact_id' => vdContato()])->assertStatus(422);
    expect(vdD($n)->titulo)->toBe('Sistema para a loja');
});

it('UC-VDINT-04 · tarefas do negócio e da implantação por integração', function () {
    vdLigar('implantacao');
    $g = vdGerente();
    vdToken($g);
    $n = vdNegocio($g);
    $t = $this->postJson("/connector/api/crm/negocios/{$n}/tarefas", ['tipo' => 'ligacao', 'titulo' => 'Ligar', 'vence_em' => '2027-01-05 10:00'])->assertCreated()->json('data.id');
    $this->postJson("/connector/api/crm/negocios/{$n}/tarefas/{$t}/feita", ['resultado' => 'Atendeu'])->assertOk();
    expect(DB::table('crm_negocio_tarefas')->where('id', $t)->value('resultado'))->toBe('Atendeu');
    $i = app(\Modules\Crm\Services\Vendas\ImplantacaoService::class)->criar(98, ['contact_id' => vdContato(), 'titulo' => 'Loja', 'ramo' => 'geral', 'inicio' => '2027-01-04', 'responsavel_id' => $g->id], (int) $g->id);
    $tarefas = $this->getJson("/connector/api/crm/implantacoes/{$i}")->assertOk()->json('data.tarefas');
    $this->postJson("/connector/api/crm/implantacoes/{$i}/tarefas/{$tarefas[1]['id']}/feita")->assertStatus(422);
    $this->postJson("/connector/api/crm/implantacoes/{$i}/tarefas/{$tarefas[0]['id']}/feita")->assertOk();
    expect($this->getJson('/connector/api/crm/implantacoes')->assertOk()->json('data.0.feitas'))->toBe(1);
});

it('UC-VDINT-05 · proposta, contrato e ficha da implantação por integração, com as recusas da tela', function () {
    vdLigar(['proposta_com_itens', 'fechamento', 'implantacao']);
    $u = vdPessoa('ana');
    vdToken($u);
    $n = vdNegocio($u);
    $corpo = ['titulo' => 'Plano', 'valida_ate' => now()->addDays(10)->toDateString(), 'opcoes' => [['nome' => 'Única', 'itens' => [['tipo' => 'mensal', 'descricao' => 'Sistema', 'quantidade' => 1, 'preco' => 100, 'desconto_pct' => 0]]]]];
    $this->postJson("/connector/api/crm/negocios/{$n}/proposta", $corpo)->assertOk()->assertJsonStructure(['message']);
    $o = $this->getJson("/connector/api/crm/negocios/{$n}")->json('data.propostas.0.id');
    $this->postJson("/connector/api/crm/ofertas/{$o}/link")->assertOk();
    $this->postJson("/connector/api/crm/negocios/{$n}/reabrir", ['etapa' => 'proposta', 'motivo' => 'x y z'])->assertStatus(422)->assertJsonStructure(['message']);
    $this->getJson("/connector/api/crm/negocios/{$n}/contrato/pdf")->assertNotFound();
    $this->postJson('/connector/api/crm/implantacoes', ['titulo' => 'x'])->assertForbidden();
    $this->postJson('/connector/api/crm/negocios/transferir', ['de' => 1, 'para' => 2])->assertForbidden();
});

it('UC-VDINT-06 · o que a tela faz a integração faz: painel, história, anotação, conversas, planilha, ajustes e migração, sempre em JSON', function () {
    config(['constants.operator_business_id' => 98, 'officeimpresso.mensalidade_business_id' => 0]);
    vdLigar(['negocio_completo', 'metas_e_relatorios', 'implantacao', 'fila_de_migracao', 'proposta_com_itens', 'formulario_do_site', 'funis_proprios']);
    $g = vdPessoa('operador', ['crm.funil.ver', 'crm.funil.editar', 'crm.vendas.gerir', 'crm.implantacao.ver', 'crm.implantacao.editar', 'officeimpresso.access', 'superadmin']);
    Passport::actingAs($g, [], 'api');
    $n = vdNegocio($g);
    $b = '/connector/api/crm';
    $this->getJson("{$b}/painel")->assertOk()->assertJsonStructure(['hoje' => ['tarefas', 'parados'], 'metas' => ['pessoas'], 'relatorio' => ['ganhos', 'origens']]);
    $this->postJson("{$b}/negocios/{$n}/anotacoes", ['texto' => 'Pela integração'])->assertOk()->assertJson(['message' => 'Anotado.']);
    expect($this->getJson("{$b}/negocios/{$n}/historia")->assertOk()->json('data.0.texto'))->toBe('Pela integração');
    $novo = vdContato(['name' => 'Cliente Trocado']);
    expect($this->patchJson("{$b}/negocios/{$n}", ['versao' => 0, 'contact_id' => $novo])->assertOk()->json('data.contact_id'))->toBe($novo);
    $this->patchJson("{$b}/negocios/{$n}", ['versao' => 1, 'contact_id' => vdContato([], 99)])->assertStatus(422);
    $this->putJson("{$b}/negocios/{$n}/pessoas", ['versao' => 1, 'pessoas' => [['nome' => 'Rosa', 'papel' => 'decide']]])->assertOk()->assertJsonStructure(['message']);
    $this->postJson("{$b}/negocios/em-massa", ['ids' => [$n], 'etapa' => 'proposta'])->assertOk()->assertJson(['feitos' => 1]);
    $this->postJson("{$b}/negocios/em-massa", ['ids' => [$n], 'etapa' => 'perdido'])->assertStatus(422)->assertJsonStructure(['message', 'recusados']);
    $this->getJson("{$b}/conversas")->assertOk()->assertJsonStructure(['conversas']);
    expect($this->get("{$b}/funil/exportar")->assertOk()->streamedContent())->toContain('Cliente Trocado');
    $this->getJson("{$b}/ajustes")->assertOk()->assertJsonPath('funcoes.negocio_completo', true);
    $this->putJson("{$b}/ajustes/valor/comissao", ['valor' => ['pct' => 7]])->assertOk();
    $this->putJson("{$b}/ajustes/valor/comissao", ['valor' => ['pct' => 700]])->assertStatus(422);
    $this->postJson("{$b}/ajustes/precos", ['nome' => 'Plano', 'tipo' => 'mensal', 'preco' => 10])->assertOk();
    $this->postJson("{$b}/ajustes/funcao", ['recurso' => 'importar_contatos', 'ligado' => true])->assertOk();
    // o que faltava para montar tudo por fora: número do item da tabela, endereço do formulário e a lista importada
    $item = $this->getJson("{$b}/ajustes/precos")->assertOk()->json('data.0');
    expect($item['nome'])->toBe('Plano')->and($item['id'])->toBeInt();
    vdLigar('tabela_de_precos');
    $this->postJson("{$b}/negocios/{$n}/proposta", ['titulo' => 'Pela tabela', 'valida_ate' => now()->addDays(5)->toDateString(), 'opcoes' => [['nome' => 'Única', 'itens' => [['descricao' => 'Plano', 'tipo' => 'mensal', 'quantidade' => 1, 'preco' => 10, 'tabela_id' => $item['id']]]]]])->assertOk();
    $this->postJson("{$b}/ajustes/formularios", ['nome' => 'Site', 'owner_user_id' => $g->id, 'ativo' => true])->assertOk();
    expect($this->getJson("{$b}/ajustes")->json('formularios.0.endereco'))->toContain('/api/crm/captura/');
    $this->post("{$b}/importacoes", ['tipo' => 'contatos', 'origem' => 'Feira', 'arquivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('l.csv', "nome;telefone\nVisitante;48955551111\n")], ['Accept' => 'application/json'])->assertOk();
    $lote = $this->getJson("{$b}/importacoes")->assertOk()->json('data.0.id');
    $this->deleteJson("{$b}/importacoes/{$lote}")->assertOk()->assertJsonStructure(['message']);
    $this->getJson("{$b}/negocios/{$n}/contrato/assinado")->assertNotFound();
    $this->getJson("{$b}/painel?de[]=2026-01-01&ate=2026-02-01")->assertStatus(422);
    vdAjuste('capacidade', ['por_mes' => 1]);
    $imp = ['contact_id' => $novo, 'titulo' => 'Loja', 'ramo' => 'geral', 'inicio' => '2027-03-01', 'responsavel_id' => $g->id];
    $i = $this->postJson("{$b}/implantacoes", $imp)->assertOk()->json('id');
    expect($i)->toBeInt();
    $this->postJson("{$b}/implantacoes", ['titulo' => 'Outra'] + $imp)->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['capacidade']]);
    DB::table('business')->where('id', 99)->update(['is_officeimpresso' => 1, 'is_active' => 1]);
    $this->postJson("{$b}/migracao/preencher")->assertOk()->assertJsonStructure(['message']);
    $m = collect($this->getJson("{$b}/migracao")->assertOk()->json('data'))->firstWhere('empresa_id', 99)['id'];
    $this->postJson("{$b}/migracao/{$m}/situacao", ['para' => 'preparando'])->assertOk();
    $this->getJson("{$b}/migracao/{$m}/totais")->assertOk()->assertJsonStructure(['totais' => ['Clientes', 'Vendas']]);
    $this->postJson("{$b}/migracao/liberar")->assertOk();
});

it('UC-VDINT-07 · chamada repetida com nao_repetir devolve o contato e o negócio que já existem', function () {
    vdLigar('negocio_completo');
    Passport::actingAs(vdPessoa('ana', ['crm.funil.ver', 'crm.funil.editar', 'customer.create', 'customer.view']), [], 'api');
    $c = ['type' => 'customer', 'first_name' => 'Lia', 'mobile' => '48977776666', 'nao_repetir' => true];
    $um = $this->postJson('/connector/api/contactapi', $c)->assertSuccessful()->json('data.id');
    expect($this->postJson('/connector/api/contactapi', ['mobile' => '(48) 97777-6666'] + $c)->assertSuccessful()->json('data.id'))->toBe($um);
    $n = ['titulo' => 'Pedido 12', 'contact_id' => $um, 'nao_repetir' => true];
    $d = $this->postJson('/connector/api/crm/negocios', $n)->assertCreated()->json('data.id');
    expect($this->postJson('/connector/api/crm/negocios', $n)->assertOk()->json('data.id'))->toBe($d);
});
