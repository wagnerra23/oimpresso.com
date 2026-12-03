<?php

declare(strict_types=1);
// @covers-us US-CAPT-010
// Cobre E1-08 do PR E1 · ADR 0478 (Modules/Captacao/Resources/js/Pages/Captacao/Projeto.casos.md · UC-CAPTG-11..13).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Services\CobrancaVivaFibro;
use Modules\Captacao\Entities\PlanoItem;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Captacao\Services\RubricaDeTecnologia;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Modo "pago pelo edital" (E1-08 · ADR 0478): o plano de tecnologia entra no plano de trabalho do
 * projeto como rubrica, com valor só da tabela aprovada. Tenant 98 × 99 (ADR 0358). Dados fictícios.
 * ⚠️ SKIP em SQLite: lane verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('captacao_plano_itens') || ! class_exists(CobrancaVivaFibro::class)) {
        $this->markTestSkipped('Exige MySQL com as migrations do Captacao e do Associacoes (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === CaptacaoAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);
    $this->u98 = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO, CaptacaoAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    // SUPERADMIN: fixture na empresa 98.
    $this->projeto = Projeto::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'titulo' => 'Projeto fictício E1', 'proponente_nome' => 'Associação Fictícia', 'tipo' => 'edital_estadual', 'situacao' => 'elaboracao',
    ]);
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    $this->url = "/captacao/projetos/{$this->projeto->id}";
});

it('E1-08 · UC-CAPTG-11 · a rubrica de tecnologia entra no plano de trabalho com o valor da tabela aprovada × meses', function () {
    $previa = $this->getJson("{$this->url}/rubrica-tecnologia?plano=premium&meses=12")->assertOk()->json('orcamento');
    $esperado = CobrancaVivaFibro::valor('premium', 0, 'mensal') * 12;
    expect($previa['total'])->toEqual($esperado)->and($previa['fonte'])->toContain('aprovada');

    $this->from($this->url)->post("{$this->url}/rubrica-tecnologia", ['plano' => 'premium', 'meses' => 12])->assertSessionHasNoErrors();
    $item = PlanoItem::query()->where('projeto_id', $this->projeto->id)->firstOrFail();
    expect($item->descricao)->toStartWith('Rubrica de tecnologia')
        ->and((float) $item->valor_previsto)->toEqual($esperado);
    // A prévia passa a dizer que a rubrica já está no plano (a tela não oferece incluir de novo).
    expect($this->getJson("{$this->url}/rubrica-tecnologia?plano=premium&meses=12")->assertOk()->json('atual.valor'))->toEqual($esperado);

    $pdf = $this->get("{$this->url}/proposta-tecnologia.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with((string) $pdf->getContent(), '%PDF'))->toBeTrue();
});

it('E1-08 · UC-CAPTG-12 · nenhum valor fora da tabela: o corpo não manda no preço, plano inventado e duração fora da lista são recusados', function () {
    $this->from($this->url)->post("{$this->url}/rubrica-tecnologia", ['plano' => 'associacao', 'meses' => 24, 'valor' => 1, 'valor_previsto' => 1])->assertSessionHasNoErrors();
    $item = PlanoItem::query()->where('projeto_id', $this->projeto->id)->firstOrFail();
    expect((float) $item->valor_previsto)->toEqual(CobrancaVivaFibro::valor('associacao', 0, 'mensal') * 24);

    // Uma rubrica por projeto.
    $this->from($this->url)->post("{$this->url}/rubrica-tecnologia", ['plano' => 'premium', 'meses' => 12])->assertSessionHasErrors('plano');
    $this->getJson("{$this->url}/rubrica-tecnologia?plano=ouro&meses=12")->assertStatus(422)->assertJsonValidationErrors('plano');
    $this->getJson("{$this->url}/rubrica-tecnologia?plano=premium&meses=7")->assertStatus(422)->assertJsonValidationErrors('meses');
});

it('E1-08 · UC-CAPTG-12 · a rubrica é marcada por coluna própria: item comum não usa a descrição dela (422) e a proposta recalcula o valor adulterado', function () {
    // O item comum do plano de trabalho não se passa por rubrica, com qualquer caixa.
    $this->postJson("/captacao/prestacao/projetos/{$this->projeto->id}/plano", ['descricao' => 'rubrica de tecnologia — plano VivaFibro Premium, 12 meses', 'valor_previsto' => 1])
        ->assertStatus(422)->assertJsonValidationErrors('descricao');
    // Disfarces: dois espaços, NBSP, acento, largura zero, marcador, número, aspas, "а" cirílico, I/l trocados,
    // dígitos no lugar de letras, "ı" sem ponto, "օ" armênio e item que cita VivaFibro — todos 422.
    foreach (["Rubrica  de tecnologia, 12 meses", "Rubrica\u{00A0}de tecnologia", "Rúbrica de tecnologia", "Rub\u{200B}rica de tecnologia", "- Rubrica de tecnologia", "• Rubrica de tecnologia", "1. Rubrica de tecnologia", "\"Rubrica de tecnologia\"", "Rubric\u{0430} de tecnologia", "Rubrica de tecnoIogia", "RUBRlCA DE TECNOLOGlA", "Rubrica de tecn0logia", "Rubr1ca de tecnologia", "Rubr\u{0131}ca de tecnolog\u{0131}a", "Rubrica de tecn\u{0585}logia", "Licença VivaFibro 12 meses", "Licença V1vaFibro", "Plano VlvaFibro", "V|vaFibro 12 meses", "Rubrica de tecnologia assistiva"] as $disfarce) {
        $this->postJson("/captacao/prestacao/projetos/{$this->projeto->id}/plano", ['descricao' => $disfarce, 'valor_previsto' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('descricao');
    }
    // Prefixo reservado: a mensagem diz para usar outro nome.
    expect($this->postJson("/captacao/prestacao/projetos/{$this->projeto->id}/plano", ['descricao' => 'Rubrica de tecnologia assistiva', 'valor_previsto' => 1])->json('errors.descricao.0'))
        ->toBe(RubricaDeTecnologia::MENSAGEM_RESERVADO);
    expect(PlanoItem::query()->where('projeto_id', $this->projeto->id)->count())->toBe(0);

    $this->from($this->url)->post("{$this->url}/rubrica-tecnologia", ['plano' => 'premium', 'meses' => 12])->assertSessionHasNoErrors();
    $item = PlanoItem::query()->where('projeto_id', $this->projeto->id)->firstOrFail();
    $esperado = CobrancaVivaFibro::valor('premium', 0, 'mensal') * 12;
    expect($item->origem)->toBe(RubricaDeTecnologia::ORIGEM)->and($item->rubrica_plano)->toBe('premium')->and($item->rubrica_meses)->toBe(12);

    // Valor mexido fora do orçamento: a proposta usa o recalculado pela tabela e avisa.
    DB::table('captacao_plano_itens')->where('id', $item->id)->update(['valor_previsto' => 1]);
    $dados = app(RubricaDeTecnologia::class)->dadosDaProposta($this->projeto->fresh());
    expect($dados['total'])->toEqual($esperado)->and($dados['gravado'])->toEqual(1.0)->and($dados['divergente'])->toBeTrue();
    $this->get("{$this->url}/proposta-tecnologia.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // Item comum com descrição parecida não vira rubrica (a marca é a coluna, não o texto).
    DB::table('captacao_plano_itens')->where('id', $item->id)->update(['origem' => null]);
    expect(app(RubricaDeTecnologia::class)->rubricaAtual($this->projeto->fresh()))->toBeNull();
});

it('E1-08 · UC-CAPTG-13 · só quem edita inclui e vê a prévia; projeto de outra empresa não existe (404)', function () {
    $leitor = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO], $this->seededTenant());
    $this->actingAs($leitor);
    $this->post("{$this->url}/rubrica-tecnologia", ['plano' => 'premium', 'meses' => 12])->assertForbidden();
    $this->getJson("{$this->url}/rubrica-tecnologia?plano=premium&meses=12")->assertForbidden();

    $u99 = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO, CaptacaoAcesso::PERMISSAO_EDITAR], $this->seededSupportClientTenant());
    $this->actingAs($u99);
    session(['user.business_id' => $this->b99]);
    $this->post("{$this->url}/rubrica-tecnologia", ['plano' => 'premium', 'meses' => 12])->assertNotFound();
    $this->getJson("{$this->url}/rubrica-tecnologia?plano=premium&meses=12")->assertNotFound();
    $this->get("{$this->url}/proposta-tecnologia.pdf")->assertNotFound();
    // Prefixo reservado: a mensagem diz para usar outro nome.
    expect($this->postJson("/captacao/prestacao/projetos/{$this->projeto->id}/plano", ['descricao' => 'Rubrica de tecnologia assistiva', 'valor_previsto' => 1])->json('errors.descricao.0'))
        ->toBe(RubricaDeTecnologia::MENSAGEM_RESERVADO);
    expect(PlanoItem::query()->where('projeto_id', $this->projeto->id)->count())->toBe(0);
});
