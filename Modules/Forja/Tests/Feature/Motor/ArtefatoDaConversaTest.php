<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\ArtefatoDaConversaDoMotor;
use Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;

uses(Tests\TestCase::class);

require_once __DIR__.'/../../Support/gerente-do-motor.php';

/**
 * UC-JUNICA-66 — o que a Jana monta a pedido na conversa entra em Artefatos. Empresas 98 e 99 (nunca a 4);
 * só no sqlite :memory: (tabelas do motor pelo gerente-do-motor). Relógio: 17/12/2026.
 */
function conversaRelatorio(): string
{
    return "Vendas de dezembro até hoje.\n\n| Semana | Vendas |\n|---|---|\n| **1 a 6** | 27.590 |\n| 7 a 13 | 21.310 |\n\nA segunda semana vendeu menos.";
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas do motor só no sqlite :memory:');
    }
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-17 10:00', 'America/Sao_Paulo'));
    gerenteMontar();
});

it('UC-JUNICA-66 · [T0] o pedido de montar vira artefato da própria empresa: tabela vira tabela, o resto vira texto', function () {
    $id = app(ArtefatoDaConversaDoMotor::class)->guardar(98, 7, 501, 'Faça um relatório das vendas do mês', conversaRelatorio());
    $art = app(ArtefatosDoDono::class);
    $lista = $art->lista(98, CarbonImmutable::now());

    expect($id)->toBeInt()
        ->and(array_column($lista, 'id'))->toBe([$id])
        ->and($lista[0]['titulo'])->toBe('Faça um relatório das vendas do mês')
        ->and($lista[0]['novo'])->toBeTrue()
        ->and($lista[0]['limite_frase'])->toBe(ArtefatosDoDono::MAX_TEXTO)
        ->and($lista[0]['relatorio']['frase'])->toBe("Vendas de dezembro até hoje.\n\nA segunda semana vendeu menos.")
        ->and($lista[0]['relatorio']['tabelas'])->toBe([['titulo' => '', 'colunas' => ['Semana', 'Vendas'], 'linhas' => [['1 a 6', '27.590'], ['7 a 13', '21.310']]]])
        ->and($lista[0]['relatorio']['redigido_por'])->toBe('conversa')
        ->and($art->lista(99, CarbonImmutable::now()))->toBe([])
        ->and($art->marcarAberto(99, $id, CarbonImmutable::now()))->toBeFalse();
});

it('UC-JUNICA-66 · conversa comum, orçamento e resposta vazia não entram; a mesma mensagem não vira dois arquivos', function () {
    $guardar = app(ArtefatoDaConversaDoMotor::class);

    expect($guardar->guardar(98, 7, 502, 'Quem está devendo?', conversaRelatorio()))->toBeNull()
        ->and($guardar->guardar(98, 7, 503, 'Faça um orçamento de banner 3 x 1 m', conversaRelatorio()))->toBeNull()
        ->and($guardar->guardar(98, 7, 504, 'Monte uma lista dos clientes parados', "  \n "))->toBeNull()
        ->and($guardar->guardar(0, 7, 505, 'Faça um relatório das vendas', conversaRelatorio()))->toBeNull();

    $primeiro = $guardar->guardar(98, 7, 506, 'Escreva um texto de boas-vindas', 'Seja bem-vindo à gráfica.');
    expect($guardar->guardar(98, 7, 506, 'Escreva um texto de boas-vindas', 'Seja bem-vindo à gráfica.'))->toBe($primeiro)
        ->and(Trabalho::query()->where('business_id', 98)->count())->toBe(1);
});

it('UC-JUNICA-66 · o arquivo da conversa não aparece em Tarefas, e Corrigir aceita texto maior que a frase da tarefa', function () {
    $id = app(ArtefatoDaConversaDoMotor::class)->guardar(98, 7, 507, 'Prepare um resumo da semana', 'Semana boa.');
    $longo = str_repeat('Texto corrigido. ', 40);

    expect(app(TrabalhosDoGerente::class)->daTela(98, CarbonImmutable::now())->pluck('id')->all())->not->toContain($id)
        ->and(app(ArtefatosDoDono::class)->corrigir(98, $id, 7, ['frase' => $longo, 'tabelas' => []], CarbonImmutable::now()))->toBe(2)
        ->and(app(ArtefatosDoDono::class)->corrigir(99, $id, 8, ['frase' => 'Invadi.', 'tabelas' => []], CarbonImmutable::now()))->toBeNull();
});
