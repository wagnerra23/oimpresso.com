<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Modules\Forja\Services\Motor\EmailEAgenda\AgendaDoDono;

uses(Tests\TestCase::class);

/**
 * UC-JUNICA-22 — a agenda de hoje do dono em Tarefas, na tela única da Jana. Mesma leitura do resumo
 * da manhã ({@see AgendaDoDono::hoje}); aqui só a forma de mostrar e o "não conectou".
 */
function agendaTelaComp(string $ini, ?string $fim, string $titulo, bool $diaInteiro = false): array
{
    return [
        'inicio'      => CarbonImmutable::parse("2026-12-15 $ini", 'America/Sao_Paulo'),
        'fim'         => $fim === null ? null : CarbonImmutable::parse("2026-12-15 $fim", 'America/Sao_Paulo'),
        'titulo'      => $titulo,
        'dia_inteiro' => $diaInteiro,
    ];
}

it('UC-JUNICA-22 · cada compromisso sai com a hora, até quando, e se cruza com outro', function () {
    $linhas = AgendaDoDono::linhasDaTela([
        agendaTelaComp('00:00', null, 'Feriado fictício', true),
        agendaTelaComp('09:00', '10:00', 'Reunião com a Escola Fictícia'),
        agendaTelaComp('14:00', '15:00', 'Instalação fictícia'),
        agendaTelaComp('14:30', null, 'Entrega fictícia'),
        agendaTelaComp('17:00', '17:30', 'Ligação'),
    ]);

    expect($linhas)->toBe([
        ['hora' => null, 'ate' => null, 'titulo' => 'Feriado fictício', 'choque' => false],
        ['hora' => '09:00', 'ate' => '10:00', 'titulo' => 'Reunião com a Escola Fictícia', 'choque' => false],
        ['hora' => '14:00', 'ate' => '15:00', 'titulo' => 'Instalação fictícia', 'choque' => true],
        ['hora' => '14:30', 'ate' => null, 'titulo' => 'Entrega fictícia', 'choque' => true],
        ['hora' => '17:00', 'ate' => '17:30', 'titulo' => 'Ligação', 'choque' => false],
    ]);
});

it('UC-JUNICA-22 · sem agenda conectada a tela não recebe agenda nenhuma', function () {
    // No sqlite as tabelas do e-mail nem existem; no MySQL a empresa fictícia 98 não tem conta.
    expect(app(AgendaDoDono::class)->paraTela(98, CarbonImmutable::parse('2026-12-15 10:00')))->toBeNull();
});
