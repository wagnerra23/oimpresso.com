<?php
// @covers-us US-COMVIS-078

declare(strict_types=1);

use App\Contracts\Ia\LimiteDeIa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Transcription;
use Modules\ComunicacaoVisual\Ai\LeitorDePedidoAgent;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;
use Modules\Jana\Ai\Agents\LeitorDaRuaAgent;

/**
 * As leituras com IA da comunicação visual, com respostas simuladas: nenhum teste chama a IA de verdade.
 * Contrato: `Atencao.casos.md` UC-CVIA-01..11. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('comvis_campanhas', ['ia_da_rua', 'rede_de_lojas', 'visitas']);
    config(['copiloto.limite_ia.respostas_sem_pro' => 3, 'copiloto.limite_ia.gasto_maximo_brl' => null]);
    config(['inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
    $this->ia = fn (array ...$respostas) => LeitorDaRuaAgent::fake($respostas)->preventStrayPrompts();
    $this->usos = fn () => DB::table('ai_usage_log')->where('business_id', $this->biz->id)->where('feature', 'like', 'comvis.%')->pluck('feature')->all();
    $this->pedirMedida = fn () => $this->api('POST', 'ia/medida', ['foto' => $this->imagem(), 'area' => 'a testeira', 'referencia' => 'porta', 'tamanho_m' => 2.1]);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVIA-01 desligada não existe; ligada, a foto vira medida estimada, com a confiança e o jeito', function () {
    ($this->ia)(['largura_m' => 4.2, 'altura_m' => 1.1, 'confianca' => 'media', 'como' => 'Usei a porta como régua.'], ['largura_m' => null, 'altura_m' => 1, 'confianca' => 'baixa', 'como' => '']);
    ($this->pedirMedida)()->assertOk()->assertJson(['largura_m' => 4.2, 'altura_m' => 1.1, 'area_m2' => 4.62, 'confianca' => 'media']);
    ($this->pedirMedida)()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Não deu para estimar'));
    $this->api('POST', 'ia/medida', ['foto' => $this->imagem(), 'area' => 'a testeira'])->assertStatus(422); // sem régua não há estimativa
    $this->desligar('ia_da_rua');
    ($this->pedirMedida)()->assertNotFound();
});

it('UC-CVIA-02 [V0] medida estimada entra no orçamento marcada, e só vira produção depois de conferida no local', function () {
    $mat = $this->material('Lona T', 50);
    $payload = fn (array $x) => ['contato_id' => $this->cliente(), 'data_emissao' => '2026-10-20', 'itens' => [$x + ['material_id' => $mat, 'descricao' => 'Testeira', 'largura_m' => 4, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 50]]];
    $id = (int) $this->api('POST', 'orcamentos', $payload(['medida_estimada' => true]))->assertSuccessful()->json('id');
    expect((bool) DB::table('comvis_orcamento_itens')->where('orcamento_id', $id)->value('medida_estimada'))->toBeTrue()->and((float) DB::table('comvis_orcamentos')->where('id', $id)->value('total'))->toBe(200.0);
    expect(fn () => app(OrcamentoViraOs::class)->aprovar($this->biz->id, $id))->toThrow(DomainException::class, 'precisa ser conferida no local');
    $v = (int) $this->api('POST', 'visitas', ['orcamento_id' => $id, 'tipo' => 'fachada', 'tecnico_id' => $this->user->id, 'inicio' => '2026-10-21 09:00', 'fim' => '2026-10-21 10:00', 'endereco' => 'Rua T, 1'])->assertCreated()->json('id');
    $item = (int) DB::table('comvis_orcamento_itens')->where('orcamento_id', $id)->value('id');
    $this->api('POST', "visitas/{$v}/medidas", ['orcamento_item_id' => $item, 'descricao' => 'Testeira', 'largura_m' => 4.1, 'altura_m' => 1])->assertCreated();
    DB::table('comvis_visitas')->where('id', $v)->update(['status' => 'feita', 'feita_em' => now()]);
    $this->api('POST', "visitas/{$v}/orcamento")->assertOk()->assertJsonPath('total', '205.00');
    expect(DB::table('comvis_orcamento_itens')->where('orcamento_id', $id)->pluck('medida_estimada')->map(fn ($x) => (bool) $x)->all())->toBe([false])
        ->and(app(OrcamentoViraOs::class)->aprovar($this->biz->id, $id)[1])->toBeTrue();
});

it('UC-CVIA-03 a arte com telefone, nome ou endereço diferente do cadastro é avisada; a comparação é do sistema, não da IA', function () {
    $cli = $this->por('contacts', ['type' => 'customer', 'name' => 'Padaria Central', 'mobile' => '48 91234-5678', 'address_line_1' => 'Rua das Flores, 120', 'city' => 'Cidade A', 'created_by' => $this->user->id]);
    $os = $this->novaOs('arte', $cli);
    ($this->ia)(['textos' => ['Padaria Central', '(48) 91234-5678', 'Rua das Flores, 120']], ['textos' => ['Padraia Central', '(48) 91234-5687', 'Rua das Flores, 210']]);
    $this->api('POST', "ia/arte/{$os}", ['arte' => $this->imagem('arte.png')])->assertOk()->assertJsonPath('avisos', [])->assertJsonCount(3, 'certos');
    $a = $this->api('POST', "ia/arte/{$os}", ['arte' => $this->imagem('arte.png')])->assertOk()->json('avisos');
    expect($a)->toBe(['O telefone (48) 91234-5687 não é o do cadastro (48 91234-5678).', 'Está escrito "Padraia Central", e o cadastro diz "Padaria Central".',
        'O endereço "Rua das Flores, 210" não bate com o cadastro ("Rua das Flores, 120, Cidade A"): confira 210.']);
    $this->api('POST', "ia/arte/{$os}")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'não tem a arte em imagem'));
});

it('UC-CVIA-04 o áudio ou o texto do técnico vira relatório para ele conferir, sem gravar nada', function () {
    Transcription::fake(['A testeira tem quatro metros por um e vinte. Falta ponto de energia.'])->preventStrayTranscriptions();
    ($this->ia)(['resumo' => 'Testeira medida. Falta energia.', 'medidas' => [['descricao' => 'Testeira', 'largura_m' => 4, 'altura_m' => 1.2, 'quantidade' => null], ['descricao' => 'Lateral', 'largura_m' => null, 'altura_m' => 2]], 'pendencias' => ['Ponto de energia']]);
    $r = $this->api('POST', 'ia/relatorio', ['audio' => UploadedFile::fake()->createWithContent('fala.mp3', str_repeat('ID3', 20))])->assertOk()->json();
    expect($r['transcricao'])->toContain('quatro metros')->and($r['medidas'])->toBe([['descricao' => 'Testeira', 'largura_m' => 4, 'altura_m' => 1.2, 'quantidade' => 1]])->and($r['pendencias'])->toBe(['Ponto de energia'])
        ->and(DB::table('comvis_visita_medidas')->where('business_id', $this->biz->id)->exists())->toBeFalse()->and(($this->usos)())->toBe(['comvis.audio', 'comvis.relatorio']);
    $this->api('POST', 'ia/relatorio')->assertStatus(422);
});

it('UC-CVIA-11 o orçamento falado vira texto para conferir e depois peças na calculadora, sem gravar nada', function () {
    $this->ligar('ia_pedido');
    $mat = $this->material('Lona T', 50);
    Transcription::fake(['Quero duas faixas de três metros por setenta centímetros em lona.', ''])->preventStrayTranscriptions();
    LeitorDePedidoAgent::fake([['pecas' => [['descricao' => 'Faixa', 'largura_m' => 3, 'altura_m' => 0.7, 'quantidade' => 2, 'material_id' => $mat]], 'prazo' => null]])->preventStrayPrompts();
    $audio = fn () => ['audio' => UploadedFile::fake()->createWithContent('pedido.mp3', str_repeat('ID3', 20))];
    $texto = $this->api('POST', 'ia/ouvir', $audio())->assertOk()->json('texto');
    expect($texto)->toContain('duas faixas');
    $this->api('POST', 'orcamentos/ler-pedido', ['texto' => $texto])->assertOk()->assertJsonPath('pecas.0', ['descricao' => 'Faixa', 'largura_m' => 3, 'altura_m' => 0.7, 'quantidade' => 2, 'material_id' => $mat]);
    LeitorDePedidoAgent::assertPrompted(fn ($p) => str_contains($p->prompt, 'duas faixas'));
    expect(DB::table('comvis_orcamentos')->where('business_id', $this->biz->id)->exists())->toBeFalse();
    $this->api('POST', 'ia/ouvir')->assertStatus(422);
    $this->api('POST', 'ia/ouvir', $audio())->assertStatus(422)->assertJsonPath('message', 'Não ouvi fala no áudio. Grave de novo ou escreva.');
    $this->desligar('ia_da_rua');
    $this->api('POST', 'ia/ouvir', $audio())->assertNotFound();
});

it('UC-CVIA-05 a foto da instalação é comparada com a arte, e a dúvida é dita como dúvida', function () {
    $i = $this->novaInstalacao($this->novaOs(), [$this->user->id]);
    $this->api('POST', "ia/instalacao/{$i}", ['arte' => $this->imagem('a.png')])->assertStatus(422); // ainda sem foto depois
    $this->api('POST', "instalacoes/{$i}/fotos", ['tipo' => 'foto_depois', 'arquivo' => $this->imagem()])->assertSuccessful();
    ($this->ia)(['resultado' => 'diferente', 'diferencas' => ['Falta o telefone']], ['resultado' => 'diferente', 'diferencas' => []]);
    $this->api('POST', "ia/instalacao/{$i}", ['arte' => $this->imagem('a.png')])->assertOk()->assertExactJson(['resultado' => 'diferente', 'diferencas' => ['Falta o telefone']]);
    $this->api('POST', "ia/instalacao/{$i}", ['arte' => $this->imagem('a.png')])->assertJsonPath('resultado', 'nao_sei'); // diz que difere e não diz no quê
});

it('UC-CVIA-06 a foto de cada loja é conferida com o padrão da campanha, e o parecer fica na loja', function () {
    $c = (int) $this->api('POST', 'campanhas', ['contato_id' => $this->cliente(), 'nome' => 'Campanha T'])->assertCreated()->json('id');
    $mat = $this->material('Lona T', 50);
    $this->api('POST', "campanhas/{$c}/importar", ['linhas' => [['Loja A', 'Faixa', DB::table('comvis_materiais')->where('id', $mat)->value('nome'), '3', '1']], 'mapa' => ['loja' => 0, 'item' => 1, 'material' => 2, 'largura' => 3, 'altura' => 4], 'gravar' => true])->assertOk();
    $loja = (int) DB::table('comvis_campanha_lojas')->where('campanha_id', $c)->value('id');
    $this->api('POST', "ia/conferir-loja/{$loja}")->assertStatus(422)->assertJsonPath('message', 'Ponha antes a foto padrão da campanha.');
    foreach (['campanha' => $c, 'loja' => $loja] as $dono => $id) {
        $this->api('POST', 'fotos', ['dono' => $dono, 'dono_id' => $id, 'arquivo' => $this->imagem()])->assertCreated();
    }
    ($this->ia)(['resultado' => 'diferente', 'diferencas' => ['Faixa torta']]);
    $this->api('POST', "ia/conferir-loja/{$loja}")->assertOk()->assertJsonPath('resultado', 'diferente');
    expect(DB::table('comvis_campanha_lojas')->where('id', $loja)->value('ia_parecer'))->toBe('Parece diferente: Faixa torta.')->and(($this->usos)())->toBe(["comvis.foto:c{$c}"]);
});

it('UC-CVIA-07 a IA acha as colunas da planilha, e o que ela inventa é descartado antes de a pessoa ver', function () {
    ($this->ia)(['colunas' => [['campo' => 'loja', 'coluna' => 1], ['campo' => 'largura', 'coluna' => 9], ['campo' => 'preco', 'coluna' => 0], ['campo' => 'altura', 'coluna' => 1], ['campo' => 'item', 'coluna' => 2]]], ['colunas' => []]);
    $p = ['titulos' => ['X1', 'Ponto', 'O que vai'], 'amostra' => [['1', 'Centro', 'Banner']]];
    $this->api('POST', 'ia/colunas', $p)->assertOk()->assertExactJson(['mapa' => ['loja' => 1, 'item' => 2]]);
    $this->api('POST', 'ia/colunas', $p)->assertStatus(422);
});

it('UC-CVIA-08 a lista de placas sai do edital para conferir, sem criar ponto', function () {
    ($this->ia)(['placas' => [['codigo' => 'P1', 'descricao' => 'Placa de porta', 'texto' => 'Sala 1', 'largura_m' => 0.3, 'altura_m' => 0.1, 'quantidade' => 12, 'material' => 'Acrílico', 'onde' => 'item 3.2'], ['descricao' => ' ']]]);
    $r = $this->api('POST', 'ia/edital', ['arquivo' => UploadedFile::fake()->createWithContent('edital.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF")])->assertOk()->json('placas');
    expect($r)->toHaveCount(1)->and($r[0])->toMatchArray(['codigo' => 'P1', 'quantidade' => 12, 'onde' => 'item 3.2'])->and(DB::table('comvis_pontos')->where('business_id', $this->biz->id)->exists())->toBeFalse();
    $this->api('POST', 'ia/edital')->assertStatus(422);
});

it('UC-CVIA-12 a falha diz se é para esperar ou trocar o arquivo, com o código para o suporte', function (int $status, string $frase) {
    config(['ai.providers.openai.key' => 'teste']);
    Http::fake(['*' => Http::response(['error' => ['code' => 'codigo_x', 'type' => 'erro', 'message' => 'texto do provedor']], $status)]);
    ($this->pedirMedida)()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, $frase) && str_contains($m, "(código {$status})") && ! str_contains($m, 'provedor'));
    expect(($this->usos)())->toBe([]);
})->with([[400, 'A IA não conseguiu fazer esta leitura'], [429, 'A IA está sem responder agora'], [401, 'A IA está sem responder agora'], [503, 'A IA está sem responder agora']]);

it('UC-CVIA-09 no limite da empresa, ou sem limite definido, a IA nem é chamada; e se ela falha, nada muda e não conta', function () {
    LeitorDaRuaAgent::fake(fn () => throw new RuntimeException('fora do ar'));
    ($this->pedirMedida)()->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'A IA não conseguiu fazer esta leitura'));
    expect(($this->usos)())->toBe([]);
    ($this->ia)(...array_fill(0, 3, ['largura_m' => 1, 'altura_m' => 1, 'confianca' => 'alta', 'como' => 'x']));
    foreach ([1, 2, 3] as $_) {
        ($this->pedirMedida)()->assertOk();
    }
    ($this->pedirMedida)()->assertStatus(429)->assertJsonPath('limite_ia.parada', true); // a quarta não tem resposta simulada: se chamasse, falharia
    config(['copiloto.limite_ia.respostas_sem_pro' => null]);
    ($this->pedirMedida)()->assertStatus(429)->assertJsonPath('message', fn ($m) => str_contains($m, 'ainda não tem limite de IA definido'));
    expect(app(LimiteDeIa::class)->estado($this->biz->id)['respostas'])->toBe(3);
});

it('UC-CVIA-10 o gasto aparece por pessoa e por campanha; Tier 0: OS, loja e campanha da vizinha não existem', function () {
    $this->ligar('atencao_do_dia');
    $c = (int) $this->api('POST', 'campanhas', ['contato_id' => $this->cliente(), 'nome' => 'Campanha T'])->json('id');
    ($this->ia)(['colunas' => [['campo' => 'loja', 'coluna' => 0]]], ['largura_m' => 1, 'altura_m' => 1, 'confianca' => 'alta', 'como' => 'x']);
    $this->api('POST', 'ia/colunas', ['titulos' => ['Loja'], 'campanha_id' => $c])->assertOk();
    ($this->pedirMedida)()->assertOk();
    DB::table('ai_usage_log')->insert(['business_id' => $this->outra->id, 'feature' => 'comvis.medida', 'provider' => 'x', 'model' => 'x', 'operation' => 'uso', 'status' => 'ok', 'created_at' => now(), 'updated_at' => now()]);
    $g = $this->como($this->user, 'GET', 'atencao')->assertOk()->viewData('page')['props']['gastos'];
    expect($g['total'])->toBe(2)->and($g['campanhas'])->toBe([['id' => $c, 'nome' => 'Campanha T', 'usos' => 1]])->and($g['pessoas'][0]['usos'])->toBe(2);
    $osDelas = $this->novaOs('arte', null, [], $this->outra->id);
    $campanhaDelas = $this->por('comvis_campanhas', ['business_id' => $this->outra->id, 'contato_id' => $this->cliente($this->outra->id), 'nome' => 'V', 'arte_versao' => 1]);
    $this->api('POST', "ia/arte/{$osDelas}", ['arte' => $this->imagem('a.png')])->assertNotFound();
    $this->api('POST', 'ia/colunas', ['titulos' => ['Loja'], 'campanha_id' => $campanhaDelas])->assertNotFound();
});
