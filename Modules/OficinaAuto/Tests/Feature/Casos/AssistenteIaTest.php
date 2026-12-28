<?php

declare(strict_types=1);

/** UC-OSH-36, UC-OGE-12, UC-OGE-13. @covers-us US-OFICINA-051 */

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Transcription;
use Modules\OficinaAuto\Ai\Agents\LeitorDaOficinaAgent;
use Modules\OficinaAuto\Ai\Agents\RedatorDaOficinaAgent;
use Modules\OficinaAuto\Jobs\EnviarLinkAprovacaoWhatsappJob;
use Tests\Support\OficinaFixture;
use Tests\Support\WithSeededTenant;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! OficinaFixture::pronto()) {
        $this->markTestSkipped('Precisa do MySQL com o schema do UltimatePOS (lane oficinaauto-pest).');
    }
    Bus::fake([EnviarLinkAprovacaoWhatsappJob::class]);
    $this->f = new OficinaFixture($this);
    limiteDeIa(1000);
});

/** Limite de IA da empresa de teste, com ou sem Jana Pro. Nulo = sem limite definido. */
function limiteDeIa(?int $respostas): void
{
    config(['copiloto.limite_ia.respostas_sem_pro' => $respostas, 'copiloto.pro_franquia.respostas' => $respostas]);
}

/** Assistente com IA (função `ia`). A resposta da IA é simulada: nenhuma chamada paga sai daqui. */
function servicoDaCasa($t, string $nome, float $valor = 100): int
{
    return (int) $t->postJson('/oficina-auto/servicos', ['nome' => $nome, 'itens' => [['tipo' => 'mao_obra', 'descricao' => $nome, 'quantidade' => 1, 'valor_unitario' => $valor]]])->assertOk()->json('id');
}

it('I00 · desligada, nenhuma rota responde e a IA não é chamada', function () {
    LeitorDaOficinaAgent::fake()->preventStrayPrompts();
    $os = $this->f->os();
    foreach (["ordens-servico/{$os}/assistente/causas", "ordens-servico/{$os}/assistente/servicos", 'assistente/perguntar'] as $r) {
        $this->postJson("/oficina-auto/{$r}", ['pergunta' => 'x'])->assertNotFound();
    }
    LeitorDaOficinaAgent::assertNeverPrompted();
});

it('I01 · ditar devolve o texto e não grava nada', function () {
    $this->f->ligar('ia');
    Transcription::fake(['Barulho no freio dianteiro']);
    $os = $this->f->os();
    $antes = $this->f->linha($os);
    $this->post('/oficina-auto/assistente/ditar', ['audio' => UploadedFile::fake()->createWithContent('a.webm', 'audio de teste')->mimeType('audio/webm')], ['Accept' => 'application/json'])->assertOk()->assertJson(['texto' => 'Barulho no freio dianteiro']);
    $this->post('/oficina-auto/assistente/ditar', ['audio' => UploadedFile::fake()->create('a.exe', 40, 'application/x-msdownload')], ['Accept' => 'application/json'])->assertStatus(422);
    expect($this->f->linha($os))->toEqual($antes);
});

it('I02 · texto para o cliente sai sem nome, placa nem telefone, e número inventado vem apontado', function () {
    $this->f->ligar('ia');
    RedatorDaOficinaAgent::fake(['A pastilha está com 2 mm e o conserto fica em 350 reais.']);
    $v = $this->f->veiculo(null, ['plate' => 'TST1A23']);
    $os = $this->f->os($v);
    $nome = DB::table('contacts')->where('id', $this->f->cliente)->value('name');
    $r = $this->f->fazer('post', $os, 'assistente/escrever', ['tarefa' => 'texto_cliente', 'texto' => "Pastilha com 2 mm no TST-1A23 e TST1A23 do {$nome}, ligar (48) 99999-1234"])->assertOk();
    expect($r->json('conferir'))->toBe(['350'])->and($r->json('texto'))->toContain('2 mm');
    RedatorDaOficinaAgent::assertPrompted(fn ($p) => str_contains($p->prompt, 'Pastilha com 2 mm') && ! str_contains($p->prompt, 'TST1A23') && ! str_contains($p->prompt, 'TST-1A23') && ! str_contains($p->prompt, $nome) && ! str_contains($p->prompt, '99999-1234'));
});

it('I03 · serviço sugerido só passa se for da casa, com o preço da casa', function () {
    $this->f->ligar('ia', 'orcamento');
    $id = servicoDaCasa($this, 'Troca de pastilhas', 220);
    LeitorDaOficinaAgent::fake([['servicos' => [['id' => $id, 'motivo' => 'Barulho no freio'], ['id' => 999999, 'motivo' => 'Inventado'], ['id' => $id, 'motivo' => 'Repetido']], 'faltando' => ['Retífica do disco']]]);
    $os = $this->f->os();
    $r = $this->f->fazer('post', $os, 'assistente/servicos')->assertOk()->json();
    expect($r['servicos'])->toHaveCount(1)->and($r['servicos'][0])->toMatchArray(['id' => $id, 'nome' => 'Troca de pastilhas', 'total' => 220])->and($r['faltando'])->toBe(['Retífica do disco'])
        ->and(DB::table('oficina_service_order_items')->where('service_order_id', $os)->count())->toBe(0);
});

it('I04 · causas possíveis vêm com o que conferir, e sem queixa não gasta chamada', function () {
    $this->f->ligar('ia');
    LeitorDaOficinaAgent::fake([['causas' => [['causa' => 'Pastilha gasta', 'conferir' => 'Medir a espessura'], ['causa' => 'Sem conferência']]]])->preventStrayPrompts();
    $os = $this->f->os();
    expect($this->f->fazer('post', $os, 'assistente/causas')->assertOk()->json('causas'))->toBe([['causa' => 'Pastilha gasta', 'conferir' => 'Medir a espessura']]);
    DB::table('service_orders')->where('id', $os)->update(['notes' => null]);
    $this->f->fazer('post', $os, 'assistente/causas')->assertStatus(422);
});

it('I05 · resumo do carro usa só o histórico dele, e carro novo não gasta chamada', function () {
    $this->f->ligar('ia');
    RedatorDaOficinaAgent::fake(['Trocou as pastilhas.']);
    $v = $this->f->veiculo();
    [$antiga] = $this->f->osOrcada('entregue', $v);
    $nova = $this->f->os($v);
    expect($this->f->fazer('post', $nova, 'assistente/escrever', ['tarefa' => 'resumo'])->assertOk()->json('texto'))->toBe('Trocou as pastilhas.');
    RedatorDaOficinaAgent::assertPrompted(fn ($p) => str_contains($p->prompt, 'Pastilha de freio') && str_contains($p->prompt, 'Troca das pastilhas'));
    $this->f->fazer('post', $this->f->os(), 'assistente/escrever', ['tarefa' => 'resumo'])->assertStatus(422);
});

it('I06 · fala da vistoria vira itens para confirmar, sem categoria inventada', function () {
    $this->f->ligar('ia');
    LeitorDaOficinaAgent::fake([['itens' => [['categoria' => 'freios', 'descricao' => 'Pastilha no fim', 'situacao' => 'critico'], ['categoria' => 'nave', 'descricao' => 'x', 'situacao' => 'ok'], ['categoria' => 'pneus', 'descricao' => 'Pneus bons', 'situacao' => 'ok']]]]);
    $os = $this->f->os();
    expect($this->f->fazer('post', $os, 'assistente/vistoria', ['texto' => 'Pastilha no fim, pneus bons'])->assertOk()->json('itens'))
        ->toBe([['categoria' => 'freios', 'descricao' => 'Pastilha no fim', 'severity' => 'critico'], ['categoria' => 'pneus', 'descricao' => 'Pneus bons', 'severity' => 'ok']]);
});

it('I07 · foto da peça sugere a situação e o serviço; foto ruim pede outra', function () {
    $this->f->ligar('ia', 'orcamento');
    $id = servicoDaCasa($this, 'Troca de correia');
    LeitorDaOficinaAgent::fake([['da_para_ver' => true, 'descricao' => 'Correia trincada', 'situacao' => 'critico', 'servicos' => [['id' => $id, 'motivo' => 'Trinca']]], ['da_para_ver' => false, 'descricao' => '', 'situacao' => 'ok', 'servicos' => []]]);
    $os = $this->f->os();
    $foto = fn () => $this->post("/oficina-auto/ordens-servico/{$os}/assistente/foto", ['foto' => UploadedFile::fake()->image('p.jpg', 40, 40)], ['Accept' => 'application/json']);
    $foto()->assertOk()->assertJsonPath('severity', 'critico')->assertJsonPath('servicos.0.id', $id);
    $foto()->assertStatus(422);
});

it('I08 · resposta sugerida para o cliente leva a situação da OS e não envia nada', function () {
    $this->f->ligar('ia');
    \Illuminate\Support\Facades\Queue::fake();
    RedatorDaOficinaAgent::fake(['Seu carro está em diagnóstico.']);
    [$os] = $this->f->osOrcada('em_diagnostico');
    $this->f->fazer('post', $os, 'assistente/escrever', ['tarefa' => 'resposta'])->assertStatus(422);
    $this->f->fazer('post', $os, 'assistente/escrever', ['tarefa' => 'resposta', 'texto' => 'Meu carro fica pronto hoje?'])->assertOk()->assertJsonPath('texto', 'Seu carro está em diagnóstico.');
    RedatorDaOficinaAgent::assertPrompted(fn ($p) => str_contains($p->prompt, 'Previsão de entrega') && str_contains($p->prompt, 'fica pronto hoje'));
    \Illuminate\Support\Facades\Queue::assertNothingPushed();
});

it('I09 · pergunta em linguagem comum vira consulta da própria empresa', function () {
    $this->f->ligar('ia');
    [$velha] = $this->f->osOrcada('pronto_retirada');
    [$nova] = $this->f->osOrcada('pronto_retirada');
    DB::table('service_orders')->where('id', $velha)->update(['completed_at' => now()->subDays(6)]);
    LeitorDaOficinaAgent::fake([
        ['entendi' => true, 'situacao' => 'prontas', 'dias' => 3, 'termo' => null], ['entendi' => true, 'situacao' => 'prontas', 'dias' => null, 'termo' => 'pastilha'],
        ['entendi' => true, 'situacao' => 'prontas', 'dias' => null, 'termo' => 'motor de foguete'], ['entendi' => false, 'situacao' => 'abertas', 'dias' => null, 'termo' => null],
    ]);
    $p = fn () => $this->postJson('/oficina-auto/assistente/perguntar', ['pergunta' => 'Quais carros estão prontos?']);
    expect(array_column($p()->assertOk()->json('ordens'), 'os'))->toBe([$velha])->and(array_column($p()->json('ordens'), 'os'))->toBe([$velha, $nova])->and($p()->json('ordens'))->toBe([]);
    $p()->assertStatus(422);
});

it('I10 · relatório da frota sai sem placa para a IA e volta com ela', function () {
    $this->f->ligar('ia', 'frota');
    $this->putJson("/oficina-auto/frotas/{$this->f->cliente}", ['limite_aprovacao' => 9999])->assertOk();
    $rota = "/oficina-auto/frotas/{$this->f->cliente}/relatorio";
    RedatorDaOficinaAgent::fake(['O Carro 1 concentrou o gasto de 480,00.'])->preventStrayPrompts();
    $this->postJson($rota, ['mes' => now()->format('Y-m')])->assertStatus(422);
    [$os] = $this->f->osOrcada('pronto_retirada', $this->f->veiculo(null, ['plate' => 'TST1A23']));
    $r = $this->postJson($rota, ['mes' => now()->format('Y-m')])->assertOk()->json();
    expect($r['texto'])->toContain('TST1A23')->and($r['carros'])->toHaveCount(1);
    RedatorDaOficinaAgent::assertPrompted(fn ($p) => ! str_contains($p->prompt, 'TST1A23'));
});

it('I11 · IA fora do ar avisa e a OS segue igual', function () {
    $this->f->ligar('ia');
    LeitorDaOficinaAgent::fake(fn () => throw new RuntimeException('fora do ar'));
    $os = $this->f->os();
    $antes = $this->f->linha($os);
    $this->f->fazer('post', $os, 'assistente/causas')->assertStatus(422);
    expect($this->f->linha($os))->toEqual($antes);
});

it('I12 · cada uso conta no limite da empresa; no limite, ou sem limite definido, a IA não é chamada e a OS segue', function () {
    $this->f->ligar('ia');
    $os = $this->f->os();
    $pedir = fn () => $this->f->fazer('post', $os, 'assistente/escrever', ['tarefa' => 'texto_cliente', 'texto' => 'Pastilha no fim']);
    $usos = fn () => DB::table('ai_usage_log')->where('business_id', $this->f->biz)->where('operation', 'uso');
    $usos()->delete();
    $estado = fn () => app(LimiteDeIa::class)->estado($this->f->biz);

    limiteDeIa($estado()['respostas'] + 1);
    RedatorDaOficinaAgent::fake(['A pastilha está no fim.']);
    $pedir()->assertOk();
    expect($usos()->pluck('feature')->all())->toBe(['oficina.texto_cliente']);

    RedatorDaOficinaAgent::fake()->preventStrayPrompts();
    $pedir()->assertStatus(429)->assertJson(['message' => LimiteDeIaAtingido::mensagem($estado())]);
    limiteDeIa(null);
    $pedir()->assertStatus(429); // se a IA fosse chamada, o preventStrayPrompts daria 422
    expect($usos()->count())->toBe(1);
});
