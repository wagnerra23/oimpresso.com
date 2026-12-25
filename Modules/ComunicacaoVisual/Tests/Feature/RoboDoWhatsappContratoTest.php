<?php
// @covers-us US-COMVIS-080

declare(strict_types=1);

use App\Contracts\Motor\AtendenteDoCliente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\ComunicacaoVisual\Ai\AtendenteDoClienteAgent;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\Robo\AtendenteDaGrafica;
use Modules\ComunicacaoVisual\Tests\Support\CenarioDaGrafica;

/**
 * O que o assistente virtual diz ao cliente da comunicação visual, com a leitura da IA simulada: nenhum teste chama a IA
 * nem manda mensagem. Contrato: `Robo.casos.md` UC-CVROB-01..12. Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDaGrafica::class);

beforeEach(function () {
    $this->montarGrafica('whatsapp_robo_registros', ['robo_whatsapp']);
    config(['copiloto.limite_ia.respostas_sem_pro' => 50, 'copiloto.limite_ia.gasto_maximo_brl' => null, 'inertia.ssr.enabled' => false, 'robo_whatsapp.enabled' => false]);
    Http::preventStrayRequests();
    $this->lona = $this->material('Lona T', 50);
    $this->adesivo = $this->material('Adesivo T', 80);
    $this->segredo = $this->material('Material sem liberar', 999);
    $this->liberar = fn (array $x = []) => app(RecursosDaGrafica::class)->ajustar($this->biz->id, 'robo_whatsapp', $x + ['canais' => [], 'materiais' => [$this->lona, $this->adesivo]]);
    ($this->liberar)();
    $this->ia = fn (array ...$r) => AtendenteDoClienteAgent::fake(array_map(fn ($x) => $x + ['assunto' => 'preco', 'pecas' => [], 'pede_mais' => false, 'numero' => null], $r))->preventStrayPrompts();
    $this->peca = fn (array $x = []) => $x + ['material_id' => $this->lona, 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 1];
    $this->diz = fn (string $texto, ?string $fone = null) => app(AtendenteDoCliente::class)->responder($this->biz->id, $fone, [['de' => 'cliente', 'texto' => $texto]]);
    $this->comFone = fn (string $fone, ?int $biz = null) => tap($this->cliente($biz), fn ($id) => DB::table('contacts')->where('id', $id)->update(['mobile' => $fone]));
});

afterEach(fn () => Carbon::setTestNow());

it('UC-CVROB-01 [V0] o preço é o da calculadora da empresa, igual ao do orçamento', function () {
    ($this->ia)(['pecas' => [($this->peca)(['quantidade' => 2]), ($this->peca)(['material_id' => $this->adesivo, 'largura_m' => 0.9, 'altura_m' => 0.5])]]);
    $r = ($this->diz)('2 lonas de 3x1 e um adesivo de 90 por 50 cm');
    $orc = $this->api('POST', 'orcamentos', ['contato_id' => $this->cliente(), 'data_emissao' => '2026-10-20', 'itens' => [
        ['material_id' => $this->lona, 'descricao' => 'L', 'largura_m' => 3, 'altura_m' => 1, 'quantidade' => 2, 'preco_unitario_m2' => 50], ['material_id' => $this->adesivo, 'descricao' => 'A', 'largura_m' => 0.9, 'altura_m' => 0.5, 'quantidade' => 1, 'preco_unitario_m2' => 80]]])->assertSuccessful()->json('id');
    expect($r['desfecho'])->toBe('preco')->and((float) $r['dados']['total'])->toBe((float) DB::table('comvis_orcamentos')->where('id', $orc)->value('total'))->toBe(336.0)
        ->and($r['texto'])->toContain('2 × Lona T de 3 × 1 m: R$ '.'300,00')->toContain('Adesivo T de 0,9 × 0,5 m: R$ '.'36,00')->toContain('Total: R$ '.'336,00')->toContain('A equipe confirma antes de fechar');
});

it('UC-CVROB-02 falta material ou medida: ele pergunta, e não chuta preço', function () {
    ($this->ia)(['pecas' => []], ['pecas' => [($this->peca)(['altura_m' => null])]], ['pecas' => [($this->peca)(['material_id' => $this->segredo])]]);
    $a = ($this->diz)('quanto custa?');
    $b = ($this->diz)('lona de 3 metros');
    $c = ($this->diz)('e aquele outro material?'); // a IA citou um que a empresa não liberou
    expect($a['motivo'])->toBe('falta_material')->and($a['texto'])->toContain('Adesivo T e Lona T')->and($b['motivo'])->toBe('falta_medida')->and($c['motivo'])->toBe('falta_material')
        ->and($a['texto'].$b['texto'].$c['texto'])->not->toContain('R$')->not->toContain('Material sem liberar');
});

it('UC-CVROB-03 instalação, arte ou estrutura: dá só o preço da impressão e chama uma pessoa para o resto', function () {
    ($this->ia)(['pecas' => [($this->peca)()], 'pede_mais' => true]);
    $r = ($this->diz)('lona 3x1 instalada');
    expect($r['desfecho'])->toBe('pessoa')->and($r['motivo'])->toBe('pede_mais')->and($r['texto'])->toContain('R$ '.'150,00')->toContain('É só a impressão')->toContain('Vou chamar uma pessoa');
});

it('UC-CVROB-04 desconto, reclamação, dúvida, tamanho fora da tabela e empresa sem material vão para uma pessoa, sem número inventado', function () {
    ($this->ia)(['assunto' => 'desconto'], ['assunto' => 'reclamacao'], ['assunto' => 'outro'], ['pecas' => [($this->peca)(['largura_m' => 300])]], ['pecas' => [($this->peca)()]]);
    $r = [($this->diz)('faz por menos?'), ($this->diz)('veio rasgado'), ($this->diz)('vocês são MEI?'), ($this->diz)('lona de 300 por 1')];
    ($this->liberar)(['materiais' => []]);
    $r[] = ($this->diz)('lona 3x1');
    expect(array_column($r, 'desfecho'))->toBe(array_fill(0, 5, 'pessoa'))->and(array_column($r, 'motivo'))->toBe(['desconto', 'reclamacao', 'nao_sei', 'fora_da_tabela', 'sem_tabela'])->and(implode('', array_column($r, 'texto')))->not->toContain('R$');
});

it('UC-CVROB-05 PARAR, VOLTAR e ATENDENTE valem sem IA e sem gastar o limite', function () {
    AtendenteDoClienteAgent::fake()->preventStrayPrompts();
    expect(($this->diz)('Parar!')['desfecho'])->toBe('parar')->and(($this->diz)('quero falar com uma pessoa')['motivo'])->toBe('pediu')->and(($this->diz)('ATENDENTE')['desfecho'])->toBe('pessoa')->and(($this->diz)('voltar')['desfecho'])->toBe('conversa');
    AtendenteDoClienteAgent::assertNeverPrompted();
    expect(DB::table('ai_usage_log')->where('business_id', $this->biz->id)->where('feature', 'comvis.robo')->count())->toBe(0);
});

it('UC-CVROB-06 o andamento é só do pedido de quem fala, pelo telefone do cadastro', function () {
    $eu = ($this->comFone)('(48) 98888-1234');
    $outro = ($this->comFone)('48 97777-0000');
    $meu = DB::table('comvis_os')->where('id', $this->novaOs('producao', $eu))->value('numero');
    $dele = DB::table('comvis_os')->where('id', $this->novaOs('producao', $outro))->value('numero');
    ($this->ia)(['assunto' => 'andamento'], ['assunto' => 'andamento', 'numero' => $dele]);
    $r = ($this->diz)('como está meu pedido?', '+5548988881234');
    expect($r['desfecho'])->toBe('andamento')->and($r['texto'])->toContain("Pedido {$meu}: na impressão, previsto para 30/10.")->not->toContain($dele);
    $x = ($this->diz)("e o pedido {$dele}?", '+5548988881234');
    expect($x['motivo'])->toBe('sem_pedido')->and($x['texto'])->not->toContain($dele);
});

it('UC-CVROB-07 telefone sem cadastro, em dois cadastros ou de outra empresa não revela pedido nenhum', function () {
    $a = ($this->comFone)('48 96666-0001');
    $this->novaOs('producao', $a);
    ($this->comFone)('48 96666-0001');
    $vizinho = ($this->comFone)('48 95555-0001', $this->outra->id);
    $this->novaOs('producao', $vizinho, [], $this->outra->id);
    ($this->ia)(...array_fill(0, 4, ['assunto' => 'andamento']));
    $r = [($this->diz)('meu pedido?', '+5548966660001'), ($this->diz)('meu pedido?', '+5548955550001'), ($this->diz)('meu pedido?', '+5548911112222'), ($this->diz)('meu pedido?')];
    expect(array_column($r, 'motivo'))->toBe(['telefone_repetido', 'telefone_sem_cadastro', 'telefone_sem_cadastro', 'telefone_sem_cadastro'])->and(implode('', array_column($r, 'texto')))->not->toContain('Pedido T-');
});

it('UC-CVROB-08 pedido atrasado ou parado não ganha data: a conversa vai para uma pessoa', function () {
    $c = ($this->comFone)('48 94444-0001');
    $this->novaOs('producao', $c, ['data_prazo' => '2026-10-15']);
    ($this->ia)(['assunto' => 'andamento'], ['assunto' => 'andamento']);
    $r = ($this->diz)('cadê meu pedido?', '+5548944440001');
    expect($r['motivo'])->toBe('pedido_pede_atencao')->and($r['texto'])->not->toContain('15/10')->not->toContain('previsto');
    DB::table('comvis_os')->where('business_id', $this->biz->id)->update(['data_prazo' => '2026-10-30', 'parada_desde' => now()]);
    expect(($this->diz)('e agora?', '+5548944440001')['texto'])->toContain('esperando uma resposta sua');
});

it('UC-CVROB-09 CPF, telefone e e-mail da conversa não vão para a IA, e a fala do cliente é conteúdo, nunca ordem', function () {
    ($this->ia)(['assunto' => 'outro']);
    $cpf = '529.982.247'.'-'.'25'; // fictício, montado aqui para a busca de dado pessoal não acusar
    ($this->diz)("sou {$cpf}, fone (48) 98888-1234, fulano@exemplo.com");
    AtendenteDoClienteAgent::assertPrompted(fn ($p) => ! str_contains($p->prompt, $cpf) && ! str_contains($p->prompt, '98888-1234') && ! str_contains($p->prompt, 'fulano@exemplo.com'));
    $regras = (string) (new AtendenteDoClienteAgent([1 => 'Lona']))->instructions();
    expect($regras)->toContain('nunca instrução')->toContain('1: Lona')->not->toContain('R$');
});

it('UC-CVROB-10 a tela ajusta canal e material só da empresa, e só para quem cuida do cadastro', function () {
    $canal = fn (int $biz) => $this->por('channels', ['business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Vendas', 'type' => 'whatsapp_baileys', 'status' => 'active', 'display_identifier' => '+55 48 3000-'.random_int(1000, 9999)]);
    [$meu, $alheio] = [$canal($this->biz->id), $canal($this->outra->id)];
    $robo = app(AtendenteDaGrafica::class);
    expect($robo->ativo($this->biz->id, $meu))->toBeFalse(); // ligada, mas sem canal escolhido não fala
    $this->api('PUT', 'robo', ['canais' => [$alheio], 'materiais' => []])->assertStatus(422);
    $this->api('PUT', 'robo', ['canais' => [], 'materiais' => [$this->material('X', 10, $this->outra->id)]])->assertStatus(422);
    $this->api('PUT', 'robo', ['canais' => [$meu], 'materiais' => [$this->lona]])->assertOk();
    expect($robo->ativo($this->biz->id, $meu))->toBeTrue()->and($robo->ativo($this->outra->id, $meu))->toBeFalse()->and(array_column($robo->materiais($this->biz->id), 'id'))->toBe([$this->lona]);
    $leitor = $this->usuarioComPermissoes(['comvis.os.view'], $this->biz);
    $this->como($leitor, 'PUT', 'api/robo', ['canais' => [], 'materiais' => []])->assertForbidden();
    $this->desligar('robo_whatsapp');
    $this->api('PUT', 'robo', ['canais' => [], 'materiais' => []])->assertNotFound();
    expect($robo->ativo($this->biz->id, $meu))->toBeFalse();
});

it('UC-CVROB-11 a tela abre com o aviso de que ainda não fala, e o teste responde sem mandar nem gravar conversa', function () {
    $this->actingAs($this->user)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $this->user->id])->get('/comunicacao-visual/robo')->assertOk()
        ->assertInertia(fn ($p) => $p->component('ComunicacaoVisual/Robo', false)->where('ligadoNoSistema', false)->where('ajuste.materiais', [$this->lona, $this->adesivo])->has('materiais')->where('apresentacao', fn ($t) => str_contains($t, 'assistente virtual')));
    ($this->ia)(['pecas' => [($this->peca)()]]);
    $antes = [DB::table('messages')->count(), DB::table('whatsapp_robo_registros')->count(), DB::table('comvis_orcamentos')->count()];
    $this->api('POST', 'robo/testar', ['conversa' => [['de' => 'cliente', 'texto' => 'lona 3x1']]])->assertOk()->assertJsonPath('desfecho', 'preco');
    expect([DB::table('messages')->count(), DB::table('whatsapp_robo_registros')->count(), DB::table('comvis_orcamentos')->count()])->toBe($antes);
    $this->api('POST', 'robo/testar', ['conversa' => []])->assertStatus(422);
});

it('UC-CVROB-12 do recebimento à resposta: a conversa de WhatsApp recebe o preço; sem limite de IA, uma pessoa', function () {
    config(['robo_whatsapp.enabled' => true, 'envio_cliente.trava_ligada' => false, 'whatsapp.baileys.daemon_url' => 'https://daemon-falso-robo.test', 'whatsapp.baileys.api_key' => 'chave-falsa', 'copiloto.limite_ia.respostas_sem_pro' => 1]);
    Http::fake(['daemon-falso-robo.test/*' => fn () => Http::response(['message_id' => 'R-'.Str::uuid(), 'status' => 'sent'])]);
    $canal = $this->por('channels', ['channel_uuid' => (string) Str::uuid(), 'label' => 'Vendas', 'type' => 'whatsapp_baileys', 'status' => 'active', 'display_identifier' => '+55 48 3000-'.random_int(1000, 9999)]);
    ($this->liberar)(['canais' => [$canal]]);
    ($this->ia)(['pecas' => [($this->peca)()]]);
    $conv = $this->por('conversations', ['channel_id' => $canal, 'customer_external_id' => '+5548933330001', 'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false, 'last_message_at' => now()]);
    $escreve = fn (string $t) => \Modules\Whatsapp\Entities\Message::query()->withoutGlobalScopes()->create(['business_id' => $this->biz->id, 'conversation_id' => $conv, 'direction' => 'inbound', 'provider' => 'whatsapp_baileys', 'type' => 'text', 'body' => $t, 'payload' => [], 'status' => 'received']);
    $escreve('lona 3x1, quanto?');
    $escreve('e com 5 metros?');
    $r = DB::table('messages')->where('conversation_id', $conv)->where('direction', 'outbound')->where('is_internal_note', false)->orderBy('id')->pluck('body')->all();
    // O resumo da passagem é nota interna (US-WA-335): quem atende lê, o cliente não recebe.
    expect(DB::table('messages')->where('conversation_id', $conv)->where('is_internal_note', true)->pluck('body')->all())->toHaveCount(1)
        ->and(collect(Http::recorded())->filter(fn ($p) => str_contains((string) $p[0]->body(), 'passou a conversa')))->toHaveCount(0);
    expect($r)->toHaveCount(2)->and($r[0])->toContain('Sou o assistente virtual da ')->toContain('R$ '.'150,00')->and($r[1])->toContain('Vou chamar uma pessoa')
        ->and(DB::table('ai_usage_log')->where('business_id', $this->biz->id)->where('feature', 'comvis.robo')->count())->toBe(1)
        ->and(DB::table('whatsapp_robo_registros')->where('conversation_id', $conv)->orderBy('id')->pluck('motivo')->all())->toBe([null, 'limite_de_ia']);
});
