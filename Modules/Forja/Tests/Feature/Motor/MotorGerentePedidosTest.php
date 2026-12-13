<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\Gerente\Agenda;
use Modules\Forja\Services\Motor\Gerente\InterpretadorDePedidos;
use Modules\Forja\Services\Motor\Gerente\Passos;
use Modules\Forja\Services\Motor\Gerente\Vigias;

uses(Tests\TestCase::class);

/**
 * Gerente do motor (US-FORJA-014, onda B) — a parte pura: como o pedido do dono é lido POR
 * REGRA, a agenda no fuso America/Sao_Paulo e o estado de uma tarefa a partir dos passos.
 * Não toca banco: roda em qualquer lane. Relógio fixo: segunda, 14/12/2026, 10h em Brasília.
 * Casos em Resources/js/Pages/Forja/Motor/Index.casos.md (UC-MOTOR-191, 195, 196 e 198).
 *
 * @covers-us US-FORJA-014
 */
function pedAgora(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-14 10:00', 'America/Sao_Paulo');
}

it('UC-MOTOR-195 · as frases de exemplo viram lembrete, rotina, vigia e tarefa, com o que foi inferido', function () {
    $lembrete = InterpretadorDePedidos::ler('me lembra sexta de ligar pro fornecedor', pedAgora());
    expect($lembrete)->toBe(['tipo' => 'lembrete', 'agenda' => ['tipo' => 'uma_vez', 'em' => '2026-12-18 09:00'], 'texto' => 'ligar pro fornecedor', 'inferido' => ['hora']]);

    $rotina = InterpretadorDePedidos::ler('todo dia 5 me mostra quem está devendo', pedAgora());
    expect($rotina)->toBe(['tipo' => 'rotina', 'agenda' => ['tipo' => 'mensal', 'dia' => 5, 'hora' => '08:00'], 'texto' => 'quem está devendo', 'inferido' => ['hora']]);

    $vigia = InterpretadorDePedidos::ler('avisa se a lona baixar de 10 rolos', pedAgora());
    expect($vigia)->toMatchArray(['tipo' => 'vigia', 'fonte' => 'estoque', 'alvo' => 'lona', 'limite' => 10.0, 'comparacao' => '<', 'unidade' => 'rolos']);

    $tarefa = InterpretadorDePedidos::ler('cobra todos os vencidos acima de 30 dias', pedAgora());
    expect($tarefa)->toBe(['tipo' => 'tarefa', 'receita' => 'cobrar_vencidos', 'dias_minimos' => 30]);

    expect(InterpretadorDePedidos::ler('me lembra amanhã às 14h de mandar o orçamento', pedAgora())['agenda'])->toBe(['tipo' => 'uma_vez', 'em' => '2026-12-15 14:00'])
        ->and(InterpretadorDePedidos::ler('me lembra de ligar pro contador', pedAgora())['agenda']['em'])->toBe('2026-12-15 09:00')
        ->and(InterpretadorDePedidos::ler('toda segunda às 8h me manda as prioridades', pedAgora())['agenda'])->toBe(['tipo' => 'semanal', 'dias' => [1], 'hora' => '08:00'])
        ->and(InterpretadorDePedidos::ler('avisa se o João Silva atrasar', pedAgora()))->toMatchArray(['fonte' => 'cliente_vencido', 'alvo' => 'João Silva'])
        ->and(InterpretadorDePedidos::ler('avisa se o vencido a receber passar de 5 mil', pedAgora()))->toMatchArray(['fonte' => 'vencido_total', 'limite' => 5000.0])
        ->and(InterpretadorDePedidos::ler('avisa se o papel couché zerar', pedAgora()))->toMatchArray(['fonte' => 'estoque', 'alvo' => 'papel couché', 'limite' => 0.0, 'comparacao' => '<='])
        ->and(InterpretadorDePedidos::ler('me lembra sexta', pedAgora())['erro'])->toBe('sem_texto')
        ->and(InterpretadorDePedidos::ler('avisa se baixar', pedAgora())['erro'])->toBe('nao_entendi');
});

it('UC-MOTOR-195 · pergunta comum não vira pedido ao gerente, e a conversa ainda entende cada uma como antes', function () {
    $conversa = app(ConversaComDono::class);
    $antes = [
        'O que faço hoje?'                    => 'prioridades',
        'Por que cobrar a Gráfica Alfa?'      => 'por_que',
        'aprove os 3 maiores vencidos'        => 'decidir',
        'cobra o João Silva'                  => 'cobrar',
        'não cobra mais o João Silva'         => 'nao_cobrar',
        'desliga o motor'                     => 'ajuste',
        'quem mais deve?'                     => 'maiores_vencidos',
        'quem está devendo?'                  => 'maiores_vencidos',
        'Como está a inadimplência?'          => 'sinais',
    ];
    foreach ($antes as $frase => $intencao) {
        expect(InterpretadorDePedidos::ler($frase, pedAgora()))->toBeNull("virou pedido ao gerente: {$frase}")
            ->and($conversa->intencao($frase))->toBe($intencao, $frase);
    }

    // "me lembra de LIGAR..." tem "ligar" (que seria ajuste): o pedido ao gerente vem antes.
    expect($conversa->intencao('me lembra sexta de ligar pro fornecedor'))->toBe('lembrete')
        ->and($conversa->intencao('todo dia 5 me mostra quem está devendo'))->toBe('rotina')
        ->and($conversa->intencao('avisa se a lona baixar de 10 rolos'))->toBe('vigia')
        ->and($conversa->intencao('cobra todos os vencidos acima de 30 dias'))->toBe('tarefa')
        ->and(ConversaComDono::INTENCOES)->toContain('tarefa', 'lembrete', 'rotina', 'vigia')
        ->and(\App\Contracts\Motor\ConversaDoMotor::INTENCOES_DO_GERENTE)->toBe(['tarefa', 'lembrete', 'rotina', 'vigia']);
});

it('UC-MOTOR-195 · a agenda dá a próxima vez no fuso de Brasília e a descrição legível', function () {
    $proxima = fn (array $a): ?string => Agenda::proximo($a, pedAgora())?->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i');

    expect(Agenda::descricao(['tipo' => 'semanal', 'dias' => [1], 'hora' => '08:00']))->toBe('toda segunda às 8h')
        ->and(Agenda::descricao(['tipo' => 'mensal', 'dia' => 5, 'hora' => '08:00']))->toBe('todo dia 5 às 8h')
        ->and(Agenda::descricao(['tipo' => 'semanal', 'dias' => [1, 2, 3, 4, 5], 'hora' => '18:00']))->toBe('de segunda a sexta às 18h')
        ->and(Agenda::descricao(['tipo' => 'diaria', 'hora' => '07:30']))->toBe('todo dia às 7h30')
        ->and(Agenda::descricao(['tipo' => 'uma_vez', 'em' => '2026-12-18 09:00']))->toBe('sexta, 18/12 às 9h')
        ->and($proxima(['tipo' => 'mensal', 'dia' => 5, 'hora' => '08:00']))->toBe('2027-01-05 08:00')
        ->and($proxima(['tipo' => 'semanal', 'dias' => [1], 'hora' => '08:00']))->toBe('2026-12-21 08:00')   // hoje 8h já passou
        ->and($proxima(['tipo' => 'diaria', 'hora' => '15:00']))->toBe('2026-12-14 15:00')
        ->and($proxima(['tipo' => 'mensal', 'dia' => 31, 'hora' => '08:00']))->toBe('2026-12-31 08:00')
        ->and($proxima(['tipo' => 'uma_vez', 'em' => '2026-12-14 09:00']))->toBeNull()                       // já passou
        // Guardado em UTC: 9h em Brasília = 12h UTC.
        ->and(Agenda::proximo(['tipo' => 'uma_vez', 'em' => '2026-12-18 09:00'], pedAgora())?->utc()->format('H:i'))->toBe('12:00');
});

it('UC-MOTOR-191 · o estado da tarefa sai dos passos: trabalhando, precisa de você, parado com motivo, feito com resultado', function () {
    $passos = [
        Passos::novo('levantar', 'Levantar quem está devendo', Passos::GERENTE),
        Passos::novo('aprovar', 'Aprovar ou recusar os cartões', Passos::DONO),
        Passos::novo('acompanhar', 'Acompanhar os pagamentos', Passos::GERENTE),
    ];
    expect(Passos::andamento($passos))->toMatchArray(['estado' => Trabalho::TRABALHANDO, 'proxima_acao' => 'O gerente vai levantar quem está devendo.']);

    $passos = Passos::feito($passos, 0, '3 clientes.');
    expect(Passos::andamento($passos))->toMatchArray(['estado' => Trabalho::PRECISA_DE_VOCE, 'proxima_acao' => 'Aprovar ou recusar os cartões']);

    $passos = Passos::feito($passos, 1, '2 aprovados.');
    $parado = Passos::parado($passos, 2, 'O envio ao cliente está desligado.');
    expect(Passos::andamento($parado))->toMatchArray(['estado' => Trabalho::PARADO, 'motivo' => 'O envio ao cliente está desligado.']);

    $feito = Passos::feito($passos, 2, 'Todos pagaram.');
    expect(Passos::andamento($feito))->toMatchArray(['estado' => Trabalho::FEITO, 'resultado' => 'Todos pagaram.'])
        ->and(Passos::andamento(Passos::encerrar($passos, 2, 'Nada a acompanhar.'))['resultado'])->toBe('Nada a acompanhar.');
});

it('UC-MOTOR-198 · a condição do vigia em palavras e a comparação com o limite', function () {
    expect(Vigias::descricao(['fonte' => 'estoque', 'alvo_nome' => 'Lona 3m', 'limite' => 10, 'comparacao' => '<', 'unidade' => 'rolos']))->toBe('Quando Lona 3m ficar abaixo de 10 rolos')
        ->and(Vigias::descricao(['fonte' => 'estoque', 'alvo_nome' => 'Papel', 'limite' => 0, 'comparacao' => '<=']))->toBe('Quando Papel zerar')
        ->and(Vigias::descricao(['fonte' => 'cliente_vencido', 'alvo_nome' => 'João Silva']))->toBe('Quando João Silva tiver conta vencida')
        ->and(Vigias::compara(9.0, '<', 10.0))->toBeTrue()
        ->and(Vigias::compara(10.0, '<', 10.0))->toBeFalse()
        ->and(Vigias::compara(0.0, '<=', 0.0))->toBeTrue()
        ->and(Vigias::compara(5001.0, '>', 5000.0))->toBeTrue();
});

it('UC-MOTOR-196 · a rodada do gerente está no agendador, de 15 em 15 minutos, no fuso de Brasília, só em live', function () {
    $kernel = (string) file_get_contents(base_path('app/Console/Kernel.php'));
    $trecho = substr($kernel, (int) strpos($kernel, "command('forja:motor:gerente --business=all')"), 400);

    expect($kernel)->toContain("command('forja:motor:gerente --business=all')")
        ->and($trecho)->toContain('everyFifteenMinutes()')
        ->and($trecho)->toContain("timezone('America/Sao_Paulo')")
        ->and($trecho)->toContain("name('forja-motor-gerente')")
        ->and($trecho)->toContain('withoutOverlapping()')
        ->and($trecho)->toContain("environments(['live'])")
        ->and(Artisan::all())->toHaveKey('forja:motor:gerente');
});
