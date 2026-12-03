<?php

declare(strict_types=1);
// @covers-us US-ASSOC-033

use App\Http\Middleware\SomenteLeituraSemAssinatura;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * PR C1 · C1-07 trava (ADR 0476 D3) — todo nome de LIBERADAS e todo padrão de CLINICAS do
 * SomenteLeituraSemAssinatura casa com ao menos uma rota de ESCRITA registrada. Um erro de digitação
 * faria a escrita clínica voltar a ser barrada em só leitura sem ninguém perceber. Não toca o banco.
 */
it('C1-07 trava: cada nome liberado e cada padrão clínico do só leitura casa com rota de escrita registrada', function () {
    $ref = new ReflectionClass(SomenteLeituraSemAssinatura::class);
    $escritas = [];
    foreach (Route::getRoutes()->getRoutes() as $rota) {
        $nome = $rota->getName();
        if ($nome !== null && array_diff($rota->methods(), ['GET', 'HEAD', 'OPTIONS']) !== []) {
            $escritas[] = $nome;
        }
    }
    expect($escritas)->not->toBeEmpty();

    foreach ((array) $ref->getConstant('LIBERADAS') as $nome) {
        $casou = array_filter($escritas, fn (string $n) => Str::is($nome, $n));
        expect($casou)->not->toBeEmpty("LIBERADAS: não há rota de escrita '{$nome}'");
    }
    foreach ((array) $ref->getConstant('CLINICAS') as $padrao) {
        $casou = array_filter($escritas, fn (string $n) => Str::is($padrao, $n));
        expect($casou)->not->toBeEmpty("CLINICAS: o padrão '{$padrao}' não casa com nenhuma rota de escrita");
    }
});
