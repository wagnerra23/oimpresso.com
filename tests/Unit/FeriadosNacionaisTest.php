<?php

declare(strict_types=1);

use App\Support\FeriadosNacionais;
use Illuminate\Support\Carbon;

it('conhece os feriados nacionais de data fixa e a Sexta-feira Santa, e só eles', function () {
    $dias = [];
    for ($d = Carbon::create(2027, 1, 1); $d->year === 2027; $d->addDay()) {
        FeriadosNacionais::cai($d) && $dias[] = $d->toDateString();
    }
    // Páscoa de 2027: 28 de março. Carnaval (9/2) e Corpus Christi (27/5) são ponto facultativo.
    expect($dias)->toBe(['2027-01-01', '2027-03-26', '2027-04-21', '2027-05-01', '2027-09-07', '2027-10-12', '2027-11-02', '2027-11-15', '2027-11-20', '2027-12-25']);
    expect(FeriadosNacionais::cai(Carbon::parse('2026-04-03 15:00')))->toBeTrue()->and(FeriadosNacionais::cai(Carbon::parse('2028-04-14')))->toBeTrue();
});
