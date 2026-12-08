<?php

declare(strict_types=1);
// @covers-us US-ASSOC-050
// Cobre UC-PARAAS-07..09 (ParaOAssociado.casos.md), em Modules/Associacoes/Resources/js/Pages/Associacoes/.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\ParceiroExame;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\TabelaDoParceiro;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tabela do parceiro colada de uma vez (US-ASSOC-050). Preço é valor: o teste prova a leitura pt-BR
 * linha a linha, a prévia com o preço de antes e o de depois, e que uma linha errada não grava nada.
 * Tenant 98 × 99 (ADR 0358), nomes fictícios; nunca biz=4.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_parceiros_exame', 'preco_particular')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->editor98 = $this->usuarioComPermissoes($perms, $this->t98);
    $this->leitor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes($perms, $this->t99);
    // SUPERADMIN: fixture grava a associação de cada empresa do teste.
    $this->assoc98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Tabela 98', 'cidade' => 'Cidade Fixture']);
    $this->assoc99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Associação Tabela 99', 'cidade' => 'Cidade Fixture']);
});

function tabelaComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id, 'user' => ['business_id' => (int) $user->business_id, 'id' => $user->id]]);
}

function tabelaLinhas(int $biz, string $parceiro): array
{
    // SUPERADMIN: leitura de conferência.
    return ParceiroExame::withoutGlobalScopes()->where('business_id', $biz)->where('parceiro', $parceiro)->orderBy('exame')->get()
        ->map(fn ($p) => [$p->exame, (float) $p->preco_desconto, $p->preco_particular !== null ? (float) $p->preco_particular : null, $p->tipo])->all();
}

it('UC-PARAAS-07 · a prévia lê o preço em pt-BR, mostra o que cria e o que atualiza (antes → depois) e não grava', function () {
    // Leitura do preço, caso a caso (regra mestre de valor: o número que entra é o número que se lê).
    expect(TabelaDoParceiro::preco('400,00'))->toBe(400.0)
        ->and(TabelaDoParceiro::preco(sprintf('%s 1.234,56', 'R$')))->toBe(1234.56)
        ->and(TabelaDoParceiro::preco('1.200'))->toBe(1200.0)
        ->and(TabelaDoParceiro::preco('400.5'))->toBe(400.5)
        ->and(TabelaDoParceiro::preco('12,5'))->toBe(12.5)
        ->and(TabelaDoParceiro::preco(''))->toBeNull()
        ->and(TabelaDoParceiro::preco('1,234.56'))->toBeFalse()
        ->and(TabelaDoParceiro::preco('-10'))->toBeFalse()
        ->and(TabelaDoParceiro::preco('abc'))->toBeFalse();

    // SUPERADMIN: um procedimento já cadastrado no parceiro.
    ParceiroExame::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $this->assoc98->id, 'parceiro' => 'Complexo Fixture', 'tipo' => 'consulta', 'exame' => 'Reumatologia', 'preco_desconto' => 350, 'preco_particular' => 500]);

    tabelaComo($this, $this->editor98);
    $r = $this->postJson('/associacoes/para-o-associado/parceiros/tabela/previa', [
        'associacao_id' => $this->assoc98->id, 'parceiro' => 'Complexo Fixture', 'tipo' => 'consulta',
        'tabela' => "Procedimento\tPreço associação\tPreço particular\nreumatologia\t400,00\t550,00\nClínica médica;120;150\n",
    ])->assertOk();

    expect($r->json('erros'))->toBe([])
        ->and($r->json('criar'))->toBe(1)->and($r->json('atualizar'))->toBe(1)
        ->and($r->json('linhas.0.acao'))->toBe('atualizar')
        ->and((float) $r->json('linhas.0.antes_desconto'))->toBe(350.0)
        ->and((float) $r->json('linhas.0.preco_desconto'))->toBe(400.0)
        ->and((float) $r->json('linhas.0.antes_particular'))->toBe(500.0)
        ->and((float) $r->json('linhas.0.preco_particular'))->toBe(550.0)
        ->and($r->json('linhas.1.acao'))->toBe('criar')
        ->and(tabelaLinhas($this->b98, 'Complexo Fixture'))->toBe([['Reumatologia', 350.0, 500.0, 'consulta']]);
});

it('UC-PARAAS-08 · gravar cria os novos, atualiza o preço do que existe sem duplicar, e uma linha errada não grava nada', function () {
    tabelaComo($this, $this->editor98);
    $url = '/associacoes/para-o-associado/parceiros/tabela';

    $this->post($url, ['associacao_id' => $this->assoc98->id, 'parceiro' => 'Laboratório Fixture', 'tipo' => 'exame', 'tabela' => "Hemograma\t30,00\t45,00\nVitamina D;1.234,56;\nPCR;abc;10"])
        ->assertSessionHasErrors('tabela');
    expect(tabelaLinhas($this->b98, 'Laboratório Fixture'))->toBe([]);

    $this->post($url, ['associacao_id' => $this->assoc98->id, 'parceiro' => 'Laboratório Fixture', 'tipo' => 'exame', 'tabela' => "Hemograma\t30,00\t45,00\nVitamina D;1.234,56;"])
        ->assertSessionHasNoErrors();
    expect(tabelaLinhas($this->b98, 'Laboratório Fixture'))->toBe([['Hemograma', 30.0, 45.0, 'exame'], ['Vitamina D', 1234.56, null, 'exame']]);

    // De novo, com preço novo no hemograma: atualiza, não cria outro.
    $this->post($url, ['associacao_id' => $this->assoc98->id, 'parceiro' => 'Laboratório Fixture', 'tipo' => 'exame', 'exige_aprovacao' => true, 'tabela' => "HEMOGRAMA\t32,50\t45,00"])->assertSessionHasNoErrors();
    expect(tabelaLinhas($this->b98, 'Laboratório Fixture'))->toBe([['Hemograma', 32.5, 45.0, 'exame'], ['Vitamina D', 1234.56, null, 'exame']])
        // SUPERADMIN: leitura de conferência.
        ->and((bool) ParceiroExame::withoutGlobalScopes()->where('business_id', $this->b98)->where('exame', 'Hemograma')->value('exige_aprovacao'))->toBeTrue();
});

it('UC-PARAAS-09 · a 99 não atualiza o parceiro da 98 com o mesmo nome, e quem só lê não cola tabela [T0]', function () {
    // SUPERADMIN: fixture da 98.
    ParceiroExame::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $this->assoc98->id, 'parceiro' => 'Clínica Mesmo Nome', 'tipo' => 'consulta', 'exame' => 'Reumatologia', 'preco_desconto' => 350]);

    tabelaComo($this, $this->leitor98);
    $this->post('/associacoes/para-o-associado/parceiros/tabela', ['associacao_id' => $this->assoc98->id, 'parceiro' => 'Clínica Mesmo Nome', 'tabela' => "Reumatologia\t1,00"])->assertForbidden();
    $this->postJson('/associacoes/para-o-associado/parceiros/tabela/previa', ['associacao_id' => $this->assoc98->id, 'parceiro' => 'Clínica Mesmo Nome', 'tabela' => "Reumatologia\t1,00"])->assertForbidden();

    tabelaComo($this, $this->editor99);
    $r = $this->postJson('/associacoes/para-o-associado/parceiros/tabela/previa', ['associacao_id' => $this->assoc99->id, 'parceiro' => 'Clínica Mesmo Nome', 'tabela' => "Reumatologia\t1,00"])->assertOk();
    expect($r->json('linhas.0.acao'))->toBe('criar');
    // Pedido com a associação da 98: nunca grava na 98 (a associação vem da empresa da sessão).
    $this->post('/associacoes/para-o-associado/parceiros/tabela', ['associacao_id' => $this->assoc98->id, 'parceiro' => 'Clínica Mesmo Nome', 'tabela' => "Reumatologia\t2,00"]);
    expect(tabelaLinhas($this->b98, 'Clínica Mesmo Nome'))->toBe([['Reumatologia', 350.0, null, 'consulta']]);
    $this->post('/associacoes/para-o-associado/parceiros/tabela', ['associacao_id' => $this->assoc99->id, 'parceiro' => 'Clínica Mesmo Nome', 'tabela' => "Reumatologia\t1,00"])->assertSessionHasNoErrors();

    expect(tabelaLinhas($this->b98, 'Clínica Mesmo Nome'))->toBe([['Reumatologia', 350.0, null, 'consulta']])
        ->and(tabelaLinhas($this->b99, 'Clínica Mesmo Nome'))->toBe([['Reumatologia', 1.0, null, 'consulta']]);
});
