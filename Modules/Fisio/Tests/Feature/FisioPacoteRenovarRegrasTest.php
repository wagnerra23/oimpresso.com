<?php

declare(strict_types=1);
// @covers-us US-FISIO-022
// Regras sem banco do UC-FPK-11 (Fisio/Pacientes/Pacote.casos.md): o link da venda e a origem.

use App\Services\Sells\VendaPreenchida;
use Modules\Fisio\Entities\Pacote;
use Modules\Fisio\Services\Pacotes\SaldoDoPacote;
use Modules\Fisio\Services\Pacotes\VendaDoPacote;

uses(Tests\TestCase::class);

function fprrPacote(int $id, ?int $produto): Pacote
{
    return (new Pacote)->forceFill(['id' => $id, 'product_id' => $produto, 'sessions_total' => 10]);
}

it('UC-FPK-11 · o link leva o paciente, o serviço com quantidade 1 e a origem no formato da US-SELL-080', function () {
    $link = (new VendaDoPacote(new SaldoDoPacote))->link(fprrPacote(12, 7), 345);
    $url = parse_url($link);
    parse_str($url['query'] ?? '', $q);

    expect($url['path'])->toBe('/sells/create')
        ->and($q)->toBe(['contact_id' => '345', 'product_id' => '7', 'qty' => '1', 'origem' => 'fisio_pacote:12'])
        ->and(VendaPreenchida::origem($q['origem']))->toBe('fisio_pacote:12');
});

it('UC-FPK-11 · pacote sem serviço: a venda abre só com o paciente e a origem; nenhum valor no link', function () {
    $link = (new VendaDoPacote(new SaldoDoPacote))->link(fprrPacote(9, null), 5);
    parse_str((string) parse_url($link, PHP_URL_QUERY), $q);

    expect($q)->toBe(['contact_id' => '5', 'origem' => 'fisio_pacote:9'])
        ->and($link)->not->toContain('price')->not->toContain('valor');
});

it('UC-FPK-12 · só a origem do Fisio vira pacote; qualquer outra coisa é ignorada', function () {
    expect(VendaDoPacote::pacoteDaOrigem('fisio_pacote:12'))->toBe(12)
        ->and(VendaDoPacote::pacoteDaOrigem(null))->toBeNull()
        ->and(VendaDoPacote::pacoteDaOrigem('repair_os:12'))->toBeNull()
        ->and(VendaDoPacote::pacoteDaOrigem('fisio_pacote:0'))->toBeNull()
        ->and(VendaDoPacote::pacoteDaOrigem('fisio_pacote:12; drop'))->toBeNull()
        ->and(VendaDoPacote::pacoteDaOrigem('xfisio_pacote:12'))->toBeNull();
});