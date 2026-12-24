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
