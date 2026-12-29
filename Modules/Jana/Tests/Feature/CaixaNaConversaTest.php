<?php

declare(strict_types=1);

// @covers-uc UC-JUNICA-73 — "como está o caixa da semana?" é respondido na conversa, com os números da
// ficha do caixa (a conta de /financeiro/fluxo), e o caixa vira botão "Abrir ao lado", sem abrir sozinho.

use App\Services\FeatureFlagService;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Ai\Tools\Caixa\CaixaNaConversaTool;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Services\Ai\RegistrosCitados;
use Modules\Jana\Services\Modulos\FichasAoLado;

uses(Tests\TestCase::class);

/**
 * Empresas fictícias 98 e 99 (ADR 0358). Mesmo cenário do UC-JUNICA-20 em ProdutoECaixaAoLadoTest, com a
 * conta feita à mão lá: saldo 100; +30 hoje (14/12), −120 em 17/12, +50 em 21/12; o −500 de 22/12 fica fora
 * da semana e o título da empresa 99 nunca entra.
 */
const CNC_TABELAS = [
    'accounts' => ['business_id', 'name', 'deleted_at'],
    'fin_contas_bancarias' => ['business_id', 'account_id', 'saldo_cached', 'ativo_para_boleto', 'deleted_at'],
    'fin_categorias' => ['business_id', 'nome', 'deleted_at'],
    'fin_titulos' => ['business_id', 'numero', 'tipo', 'status', 'cliente_descricao', 'categoria_id', 'valor_aberto', 'vencimento', 'deleted_at'],
    'fin_titulo_baixas' => ['business_id', 'titulo_id', 'valor_baixa', 'data_baixa', 'meio_pagamento', 'estorno_de_id'],
];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    $this->travelTo('2026-12-14 10:00:00');
    session()->flush();
    foreach (CNC_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function ($t) use ($colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                match (true) {
                    str_ends_with($c, '_id') || $c === 'ativo_para_boleto' => $t->unsignedInteger($c)->nullable(),
                    (bool) preg_match('/saldo|valor/', $c) => $t->decimal($c, 22, 4)->nullable(),
                    default => $t->string($c)->nullable(),
                };
            }
        });
    }
    DB::table('accounts')->insert(['id' => 1, 'business_id' => 98, 'name' => 'Conta fictícia']);
    DB::table('fin_contas_bancarias')->insert(['business_id' => 98, 'account_id' => 1, 'saldo_cached' => 100, 'ativo_para_boleto' => 1]);
    foreach ([[98, 'receber', 30, '2026-12-14'], [98, 'pagar', 120, '2026-12-17'], [98, 'receber', 50, '2026-12-21'],
        [98, 'pagar', 500, '2026-12-22'], [99, 'pagar', 9999, '2026-12-15']] as [$empresa, $tipo, $valor, $vence]) {
        DB::table('fin_titulos')->insert(['business_id' => $empresa, 'tipo' => $tipo, 'status' => 'aberto', 'valor_aberto' => $valor, 'vencimento' => $vence]);
    }
});

afterEach(function () {
    app()->forgetInstance(FeatureFlagService::class);
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(CNC_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
    }
});

function caixaConversaUsuario(string ...$pode): User
{
    $u = new class extends User
    {
        /** @var list<string> */
        public array $pode = [];

        public function can($abilities, $arguments = [])
        {
            return in_array($abilities, $this->pode, true);
        }
    };
    $u->forceFill(['id' => 10, 'business_id' => 98]);
    $u->pode = $pode;

    return $u;
}

it('UC-JUNICA-73 [T0]: a semana vem com os números da ficha do caixa, iguais à conta feita à mão', function () {
    $r = (new CaixaNaConversaTool(98, 10))->ver(caixaConversaUsuario('financeiro.dashboard.view'), 7);
    $reais = fn (float $v) => \App\Contracts\Jana\Ficha::reais($v);

    // Caminho 1: a conta à mão do cenário.
    expect($r['ok'])->toBeTrue()
        ->and($r['titulo'])->toBe('Caixa da semana')
        ->and($r['numeros'])->toBe([
            'Saldo nas contas' => $reais(100),
            'Entra até 21/12' => $reais(80),
            'Sai até 21/12' => $reais(120),
            'Dia mais apertado' => '17/12, com '.$reais(10),
            'Saldo em 21/12' => $reais(60),
            'Total a receber em aberto' => $reais(80),   // 30 + 50
            'Total a pagar em aberto' => $reais(620),    // 120 + 500: também o que vence depois do prazo
        ])
        ->and($r['registros'])->toBe([['tipo' => 'caixa', 'id' => 7]])
        ->and($r)->not->toHaveKey('abrir');

    // Caminho 2: a ficha que a tela ao lado mostra (a conta de /financeiro/fluxo) dá os mesmos valores.
    $ficha = app(FichasAoLado::class)->abrir(caixaConversaUsuario('financeiro.dashboard.view'), 98, 'caixa', 7);
    expect(array_values($r['numeros']))->toBe(array_column($ficha->campos, 'valor'));
});

it('UC-JUNICA-73: o prazo fica entre 7 e 30 dias', function () {
    $tool = new CaixaNaConversaTool(98, 10);
    $u = caixaConversaUsuario('financeiro.dashboard.view');

    expect($tool->ver($u, 3)['titulo'])->toBe('Caixa da semana')
        ->and($tool->ver($u, 3)['registros'])->toBe([['tipo' => 'caixa', 'id' => 7]])
        ->and($tool->ver($u, 99)['titulo'])->toBe('Caixa dos próximos 30 dias')
        ->and($tool->ver($u, 15)['registros'])->toBe([['tipo' => 'caixa', 'id' => 15]]);
});

it('UC-JUNICA-73 [T0]: sem a permissão do fluxo de caixa, nenhum número', function () {
    $r = (new CaixaNaConversaTool(98, 10))->ver(caixaConversaUsuario('financeiro.contas_receber.view'), 7);

    expect($r)->toBe(['ok' => false, 'erro' => 'Não consigo ver o caixa por aqui.']);
});

it('UC-JUNICA-73 [T0]: a empresa é a da conversa; a 99 não vê o saldo nem os títulos da 98', function () {
    $r = (new CaixaNaConversaTool(99, 10))->ver(caixaConversaUsuario('financeiro.dashboard.view'), 7);
    $reais = fn (float $v) => \App\Contracts\Jana\Ficha::reais($v);

    expect($r['numeros'])->not->toContain($reais(100))
        ->and($r['numeros']['Sai até 21/12'] ?? null)->toBe($reais(9999));
});

it('UC-JUNICA-73: o caixa citado vira botão "Abrir ao lado", sem abrir sozinho', function () {
    $json = json_encode((new CaixaNaConversaTool(98, 10))->ver(caixaConversaUsuario('financeiro.dashboard.view'), 7), JSON_THROW_ON_ERROR);

    expect(RegistrosCitados::doResultado('CaixaNaConversaTool', $json))->toBe([['tipo' => 'caixa', 'id' => 7]]);
});

it('UC-JUNICA-73: a tool e o trecho do prompt existem em toda empresa (sem chave desde 2026-12-17), só com usuário na conversa', function () {
    $agente = fn (?int $biz, ?int $user) => new ChatCopilotoAgent(new Conversa(['business_id' => $biz, 'user_id' => $user]));
    $doCaixa = fn (ChatCopilotoAgent $a) => array_values(array_filter(
        iterator_to_array($a->tools(), false),
        static fn ($t): bool => $t instanceof CaixaNaConversaTool,
    ));

    expect($doCaixa($agente(98, 10)))->toHaveCount(1)
        ->and($doCaixa($agente(99, 10)))->toHaveCount(1)
        ->and($doCaixa($agente(98, null)))->toBe([])
        ->and($doCaixa($agente(null, 10)))->toBe([])
        ->and((string) $agente(98, 10)->instructions())->toContain('O CAIXA (responda na conversa)')
        ->and((string) $agente(98, null)->instructions())->not->toContain('O CAIXA (responda na conversa)');
});

// @covers-uc UC-JUNICA-74 — o gráfico do caixa vem dentro da resposta, com a série da ficha, nunca do texto da IA.
it('UC-JUNICA-74 [T0]: o caixa devolve o gráfico dia a dia, igual à conta feita à mão e à ficha ao lado', function () {
    $r = (new CaixaNaConversaTool(98, 10))->ver(caixaConversaUsuario('financeiro.dashboard.view'), 7);
    $serie = array_column($r['grafico']['serie'], 'valor', 'rotulo');

    // Caminho 1: a conta à mão (saldo 100; +30 em 14/12, −120 em 17/12, +50 em 21/12; 22/12 fora).
    expect($r['grafico']['titulo'])->toBe('Saldo previsto, dia a dia')
        ->and((float) $serie['14/12'])->toBe(130.0)
        ->and((float) $serie['16/12'])->toBe(130.0)
        ->and((float) $serie['17/12'])->toBe(10.0)
        ->and((float) $serie['21/12'])->toBe(60.0)
        ->and($serie)->not->toHaveKey('22/12');

    // Caminho 2: a série da ficha que a tela ao lado desenha é a mesma.
    $ficha = app(FichasAoLado::class)->abrir(caixaConversaUsuario('financeiro.dashboard.view'), 98, 'caixa', 7);
    expect($r['grafico']['serie'])->toBe($ficha->serie);

    // E o que a conversa recebe sai só do resultado da ferramenta, já no formato do evento.
    $json = json_encode($r, JSON_THROW_ON_ERROR);
    $graficos = \Modules\Jana\Services\Ai\GraficosDaResposta::doResultado($json);
    expect($graficos)->toHaveCount(1)
        ->and(array_column($graficos[0]['serie'], 'valor', 'rotulo')['17/12'])->toBe(10.0);
});

it('UC-JUNICA-74 [T0]: sem a permissão do caixa, nem gráfico; a empresa 99 não desenha a série da 98', function () {
    $sem = (new CaixaNaConversaTool(98, 10))->ver(caixaConversaUsuario('financeiro.contas_receber.view'), 7);
    $outra = (new CaixaNaConversaTool(99, 10))->ver(caixaConversaUsuario('financeiro.dashboard.view'), 7);

    expect($sem)->not->toHaveKey('grafico')
        ->and(\Modules\Jana\Services\Ai\GraficosDaResposta::doResultado(json_encode($sem, JSON_THROW_ON_ERROR)))->toBe([])
        ->and(array_column($outra['grafico']['serie'] ?? [], 'valor'))->not->toContain(130.0);
});
