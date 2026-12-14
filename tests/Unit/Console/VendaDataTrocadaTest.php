<?php

declare(strict_types=1);

use App\Console\Commands\SellsDatasTrocadasCommand as Contagem;

/*
 * UC-SDT-01 · a assinatura da venda que gravou com dia e mês trocados (sells:datas-trocadas).
 * Regra pura, sem banco. À mão: criada em 14/12/2026 numa empresa m/d/Y → "12/14/2026" lido
 * como d/m/Y → dia 12 do mês 14 → 12/02/2027. Criada em 05/12/2026 → "12/05/2026" → 12/05/2026.
 */

it('UC-SDT-01 · mês 14 estourado para fevereiro do ano seguinte é acusado', function () {
    expect(Contagem::foiTrocada('2027-02-12 15:30:00', '2026-12-14 15:31:07'))->toBeTrue();
});

it('UC-SDT-01 · troca que cai no passado (05/12 → 12/05) também é acusada', function () {
    expect(Contagem::foiTrocada('2026-05-12 09:10:00', '2026-12-05 09:12:00'))->toBeTrue();
});

it('UC-SDT-01 · criada perto da meia-noite em outro fuso ainda bate (±1 dia)', function () {
    // created_at já em 15/12; a data padrão era a de 14/12 → 12/02/2027.
    expect(Contagem::foiTrocada('2027-02-12 23:50:00', '2026-12-15 02:51:00'))->toBeTrue();
});

it('UC-SDT-01 · venda gravada no dia certo não aparece', function () {
    expect(Contagem::foiTrocada('2026-12-14 15:30:00', '2026-12-14 15:31:07'))->toBeFalse();
});

it('UC-SDT-01 · dia igual ao mês (12/12) não tem como trocar e não aparece', function () {
    expect(Contagem::foiTrocada('2026-12-12 10:00:00', '2026-12-12 10:01:00'))->toBeFalse();
});

it('UC-SDT-01 · data retroativa qualquer, sem a assinatura, não aparece', function () {
    expect(Contagem::foiTrocada('2026-11-30 10:00:00', '2026-12-14 10:01:00'))->toBeFalse();
});

it('UC-SDT-01 · detalhe: minutos entre a hora gravada e a hora de criação', function () {
    // tela aberta 15:30, salva 15:31 → 1 min; created_at 3 h à frente (fuso) → 181; virada da meia-noite → 2
    expect(Contagem::minutosEntreHoras('2027-02-12 15:30:00', '2026-12-14 15:31:07'))->toBe(1)
        ->and(Contagem::minutosEntreHoras('2027-02-12 15:30:00', '2026-12-14 18:31:00'))->toBe(181)
        ->and(Contagem::minutosEntreHoras('2027-02-12 23:59:00', '2026-12-15 00:01:00'))->toBe(2)
        ->and(Contagem::minutosEntreHoras('2026-03-11 00:00:00', '2026-11-03 14:20:00'))->toBe(-580);
});
