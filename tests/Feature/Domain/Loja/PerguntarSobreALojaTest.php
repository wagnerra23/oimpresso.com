<?php

declare(strict_types=1);
// Cobre UC-VLOJ-577 e 578 (caso IA-P05: a conversa da Jana responde sobre venda e estoque por tamanho).

use App\Services\Loja\PerguntasDeVenda;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Ai\Tools\Loja\PecasDaLojaTool;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Services\Cache\RegraDaRespostaGuardada;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;
use Tests\Support\VendaDaLoja;

/**
 * O agente é falso (nenhuma chamada sai daqui); a ferramenta que ele recebe é a de verdade, com venda e estoque no banco.
 *
 * CONTA À MÃO, quinta 24/12/2026: o fim de semana é 19 e 20/12.
 *   Calça 40: 3 no sábado, 1 devolvida = 2 (200,00); Calça 42: 4 no domingo (400,00); Blusa 42: 1 (50,00).
 *   Por tamanho: 42 = 5 peças e 450,00; 40 = 2 e 200,00. Total 7 e 650,00. A venda de segunda fica fora.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->travelTo('2026-12-24 10:00:00');
    config(['copiloto.chat_tools.enabled' => false, 'copiloto.chat_motor.enabled' => false]);
    ChatCopilotoAgent::fake()->preventStrayPrompts();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    app(RegrasDaLoja::class)->definir($this->biz, 'mais_vendidas_por_tamanho', true);
    $this->loja = EstoqueFixture::locationId($this->biz, '-IA5-'.uniqid());
    $this->outra = EstoqueFixture::locationId($this->biz, '-IA5-O-'.uniqid());
    $this->dona = Lojas::daLoja($this->usuarioComPermissoes(['stock_report.view'], $this->empresa), [$this->loja]);
    $this->sufixo = uniqid();
    $this->calca = Colecao::peca($this->biz, 'Calça '.$this->sufixo, 'Verão '.$this->sufixo, ['40', '42']);
    $this->blusa = Colecao::peca($this->biz, 'Blusa '.$this->sufixo, null, ['42']);
    $v = fn ($p, int $i) => (int) $p->variations[$i]['variation_id'];
    Colecao::receber($this->calca, 1, $this->loja, 6);
    $cliente = CaixaDaLoja::cliente($this->biz);
    VendaDaLoja::criar($this->biz, $this->loja, '2026-12-19 11:00:00', [[$v($this->calca, 0), 3, 100, 1], [$v($this->blusa, 0), 1, 50]], $cliente);
    VendaDaLoja::criar($this->biz, $this->loja, '2026-12-20 23:30:00', [[$v($this->calca, 1), 4, 100]], $cliente);
    VendaDaLoja::criar($this->biz, $this->loja, '2026-12-21 09:00:00', [[$v($this->calca, 0), 9, 100]], $cliente);
    VendaDaLoja::criar($this->biz, $this->outra, '2026-12-19 11:00:00', [[$v($this->calca, 0), 50, 100]], $cliente);
    /** A ferramenta que o agente desta conversa recebe, ou nulo. */
    $this->ferramenta = fn (int $biz, int $user) => collect((new ChatCopilotoAgent((new Conversa)->forceFill(['id' => 1, 'business_id' => $biz, 'user_id' => $user])))->tools())->first(fn ($t) => $t instanceof PecasDaLojaTool);
    $this->perguntar = fn (array $p, $quem = null): array => json_decode((string) ($this->ferramenta)($this->biz, (int) ($quem ?? $this->dona)->id)->handle(new Request($p)), true);
});

it('UC-VLOJ-577 · "o que mais vendeu no fim de semana, por tamanho" responde com a venda e o estoque de verdade, só das lojas da pessoa', function () {
    $r = ($this->perguntar)(['periodo' => 'fim_de_semana', 'agrupar_por' => 'tamanho']);
    expect($r['periodo'])->toBe('19/12/2026 a 20/12/2026')
        ->and(array_map(fn ($l) => [$l['nome'], (float) $l['vendidas'], (float) $l['valor'], (float) $l['saldo']], $r['linhas']))->toBe([['42', 5.0, 450.0, 6.0], ['40', 2.0, 200.0, 0.0]])
        ->and([(float) $r['total']['vendidas'], (float) $r['total']['valor']])->toBe([7.0, 650.0]);
    // Segundo caminho: a tela Mais vendidas, no mesmo período, dá o mesmo total.
    Lojas::entrar($this, $this->dona);
    $tela = app(App\Services\Loja\MaisVendidas::class)->montar($this->biz, [$this->loja], now()->parse('2026-12-19'), now()->parse('2026-12-20'), null, false);
    expect([$tela['totais']['pecas'], $tela['totais']['valor']])->toBe([7.0, 650.0]);

    $r = ($this->perguntar)(['periodo' => 'fim_de_semana', 'agrupar_por' => 'peca', 'colecao' => 'verão '.$this->sufixo]);
    expect(array_map(fn ($l) => [$l['nome'], (float) $l['vendidas']], $r['linhas']))->toBe([['Calça '.$this->sufixo, 6.0]]);
    // "Tem calça 42?": o saldo de agora, mesmo sem venda no período.
    $r = ($this->perguntar)(['periodo' => 'hoje', 'agrupar_por' => 'peca_e_tamanho', 'peca' => 'calça', 'tamanho' => '42']);
    expect([(float) $r['linhas'][0]['vendidas'], (float) $r['linhas'][0]['saldo']])->toBe([0.0, 6.0]);
    expect(app(RegraDaRespostaGuardada::class)->podeGuardar('o que mais vendeu?', [new ToolCall('1', 'PecasDaLojaTool', [])]))->toBeFalse(); // estoque é o de agora
});

it('UC-VLOJ-578 · [T0] sem permissão, de outra loja ou com a chave desligada a Jana não vê; a empresa não vem do pedido', function () {
    $semPapel = Lojas::daLoja($this->usuarioComPermissoes(['sell.create'], $this->empresa), [$this->loja]);
    expect(($this->perguntar)(['agrupar_por' => 'peca'], $semPapel))->toBe(['ok' => false, 'erro' => 'Não consigo ver as vendas por peça por aqui.']);
    $nome = (string) DB::table('business_locations')->where('id', $this->outra)->value('name');
    expect(($this->perguntar)(['loja' => $nome.' que não existe'])['ok'])->toBeFalse();

    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'mais_vendidas_por_tamanho', true);
    $daVizinha = $this->usuarioComPermissoes(['stock_report.view', 'access_all_locations'], $vizinha);
    $r = json_decode((string) ($this->ferramenta)((int) $vizinha->id, (int) $daVizinha->id)->handle(new Request(['periodo' => 'fim_de_semana', 'peca' => $this->sufixo, 'business_id' => $this->biz])), true);
    expect($r['linhas'])->toBe([]);
    // Usuário de uma empresa numa conversa da outra: nada.
    expect(json_decode((string) ($this->ferramenta)($this->biz, (int) $daVizinha->id)->handle(new Request([])), true)['ok'])->toBeFalse();
    app(RegrasDaLoja::class)->definir($this->biz, 'mais_vendidas_por_tamanho', false);
    expect(($this->ferramenta)($this->biz, (int) $this->dona->id))->toBeNull();
});

it('UC-VLOJ-577 · o fim de semana é o que já começou', function (string $hoje, array $esperado) {
    $this->travelTo($hoje.' 10:00:00');
    expect(array_map(fn ($d) => $d->toDateString(), PerguntasDeVenda::periodo('fim_de_semana')))->toBe($esperado);
})->with([['2026-12-19', ['2026-12-19', '2026-12-19']], ['2026-12-20', ['2026-12-19', '2026-12-20']], ['2026-12-21', ['2026-12-19', '2026-12-20']], ['2026-12-25', ['2026-12-19', '2026-12-20']]]);
