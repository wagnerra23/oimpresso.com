<?php

declare(strict_types=1);
// @covers-us US-DIREITOS-001
// @covers-us US-DIREITOS-002
// @covers-us US-DIREITOS-004
// Cobre UC-DRG-01..04 (resources/js/Pages/Direitos/Public/Guia.casos.md).

use Inertia\Testing\AssertableInertia;
use Modules\Direitos\Services\ChecklistDireitos;
use Modules\Direitos\Services\GuiaDireitos;
use Modules\Direitos\Services\ModelosDeDocumento;

uses(Tests\TestCase::class, \Illuminate\Foundation\Testing\DatabaseTransactions::class);

/**
 * Guia e checklist GRATUITOS e o catálogo do gerador (US-DIREITOS-001/002/004). Sem banco: roda em qualquer
 * driver, exceto UC-DRG-01 (a rota renderiza o layout raiz, que lê o banco do UltimatePOS: só MySQL).
 * A tela é pública; nenhum dado pessoal sai do navegador.
 */
it('UC-DRG-01 · o guia abre sem login e sem pacote, com seções, checklist e aviso educativo', function () {
    if (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('A página renderiza o layout raiz, que lê a tabela system do UltimatePOS (MySQL · ADR 0358).');
    }
    $this->get('/meus-direitos/guia')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Direitos/Public/Guia')
        ->has('secoes', count(GuiaDireitos::secoes()))
        ->has('perguntas', count(ChecklistDireitos::perguntas()))
        ->where('premium', false)
        ->where('aviso', config('direitos.aviso_educativo')));
});

it('UC-DRG-04 · quem entrou no sistema recebe o guia com a empresa e o menu; sem login e cliente do portal recebem a página pública', function () {
    if (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Exige MySQL com a pessoa e a empresa do teste (ADR 0358).');
    }
    $abrir = fn () => $this->get('/meus-direitos/guia')->assertOk()->original->getData()['page']['props'];
    expect($abrir()['no_sistema'])->toBeFalse();

    $pessoa = $this->usuarioComPermissoes([], $this->seededTenant());
    $this->actingAs($pessoa);
    $props = $abrir();
    expect($props['no_sistema'])->toBeTrue()
        ->and($props['shell']['menu'] ?? [])->not->toBe([])
        ->and((int) session('user.business_id'))->toBe((int) $pessoa->business_id);

    $pessoa->forceFill(['user_type' => 'user_customer'])->save();
    $this->actingAs($pessoa->fresh());
    expect($abrir()['no_sistema'])->toBeFalse();
});

it('UC-DRG-02 · o guia diz o que a lei exige: Leis 14.705 e 15.176, LC 142, BPC; IFBr-M sem decreto e CID isolado não basta (TJSC)', function () {
    $tudo = json_encode(GuiaDireitos::secoes(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    foreach (['Lei 14.705/2023', 'Lei 15.176/2025', 'LC 142/2013', 'Lei 8.742/1993', 'IFBr-M', 'decreto regulamentador', 'CID isolado não basta', 'TJSC'] as $trecho) {
        expect($tudo)->toContain($trecho);
    }
    // Nunca promete resultado nem traz valor em reais inventado.
    expect($tudo)->not->toMatch('/R\$\s?\d/')
        ->and(mb_strtolower($tudo))->not->toContain('garantido')
        ->and(mb_strtolower((string) config('direitos.aviso_educativo')))->toContain('não é parecer jurídico')->toContain('não garante resultado');
});

it('UC-DRG-03 · checklist: regra explícita (sim/não), pergunta sem resposta não satisfaz, chave desconhecida ignorada', function () {
    expect(ChecklistDireitos::avaliar([]))->toBe([]);

    // Diagnóstico sem avaliação → pedir a avaliação, e nada que dependa dela.
    expect(ChecklistDireitos::avaliar(['laudo' => true, 'avaliacao' => false, 'sc' => true, 'servidor' => true]))->toBe(['pedir_avaliacao']);
    // "avaliacao" não respondida: nem pedir avaliação (exige "não") nem os que exigem "sim".
    expect(ChecklistDireitos::avaliar(['laudo' => true, 'sc' => true]))->toBe([]);

    $tudoSim = array_fill_keys(array_column(ChecklistDireitos::perguntas(), 'chave'), true);
    expect(ChecklistDireitos::avaliar($tudoSim))->toBe(['cipf', 'prioridade', 'beneficio_incapacidade', 'aposentadoria_pcd', 'bpc', 'isencao_veiculo', 'horario_especial', 'passe_livre']);

    // BPC: limitação de longo prazo + renda; texto "sim" (string) não vale como resposta.
    expect(ChecklistDireitos::avaliar(['limitacao' => true, 'renda' => true]))->toBe(['bpc'])
        ->and(ChecklistDireitos::avaliar(['limitacao' => 'sim', 'renda' => true]))->toBe([])
        ->and(ChecklistDireitos::avaliar(['limitacao' => true, 'renda' => true, 'cpf' => '123']))->toBe(['bpc']);

    // Toda regra só cita perguntas do catálogo, e todo modelo citado existe no gerador.
    $perguntas = array_column(ChecklistDireitos::perguntas(), 'chave');
    foreach (ChecklistDireitos::direitos() as $d) {
        expect(array_diff([...$d['sim'], ...$d['nao']], $perguntas))->toBe([]);
        expect($d['documentos'])->not->toBeEmpty();
        if ($d['modelo'] !== null) {
            expect(ModelosDeDocumento::chaves())->toContain($d['modelo']);
        }
    }
});

it('US-DIREITOS-004 · todo campo de todo modelo tem instrução e exemplo CERTO × ERRADO; o texto termina com o aviso', function () {
    foreach (ModelosDeDocumento::todos() as $chave => $m) {
        expect($m['anexos'])->not->toBeEmpty()->and($m['onde_entregar'])->not->toBe('');
        foreach ($m['campos'] as $c) {
            expect($c['como_preencher'])->not->toBe('')
                ->and($c['certo'])->not->toBe('')
                ->and($c['errado'])->not->toBe('')
                ->and($c['certo'])->not->toBe($c['errado'])
                ->and($m['texto'])->toContain('{'.$c['chave'].'}');
        }
        $texto = ModelosDeDocumento::renderizar($chave, []);
        expect($texto)->toEndWith((string) config('direitos.aviso_educativo'))
            ->and($texto)->toContain('____________')
            ->and($texto)->not->toMatch('/\{[a-z_]+\}/')
            ->and($texto)->not->toMatch('/R\$\s?\d/');
    }
    // O exemplo do doc: "Tenho muita dor" é o ERRADO do campo de limitações.
    $lim = collect(ModelosDeDocumento::modelo('roteiro_pericia')['campos'])->firstWhere('chave', 'limitacoes');
    expect($lim['errado'])->toBe('Tenho muita dor.')->and($lim['como_preencher'])->toContain('TJSC');

    expect(fn () => ModelosDeDocumento::renderizar('peticao_inicial', []))->toThrow(InvalidArgumentException::class);
});
