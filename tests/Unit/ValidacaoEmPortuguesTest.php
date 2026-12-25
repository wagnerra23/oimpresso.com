<?php

declare(strict_types=1);

/**
 * As mensagens de validação que o cliente lê (`lang/pt/validation.php`). Regra sem linha em português cai no inglês do
 * framework ("The itens.0.m2 must be greater than 0"), e marcador com espaço ou dois-pontos a mais sai cru na tela
 * ("::attribute não deve ser maior que:max"). As duas aconteceram na demonstração da gráfica de 25/12/2026.
 */
$achatar = function (array $a, string $p = '') use (&$achatar): array {
    $r = [];
    foreach ($a as $k => $v) {
        $r += is_array($v) ? $achatar($v, "{$p}{$k}.") : ["{$p}{$k}" => $v];
    }

    return $r;
};

it('toda regra do framework tem a frase em português, com os mesmos marcadores', function () use ($achatar) {
    $raiz = dirname(__DIR__, 2);
    $en = array_diff_key(require $raiz.'/vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php', ['custom' => 1, 'attributes' => 1]);
    $pt = $achatar(array_diff_key(require $raiz.'/lang/pt/validation.php', ['custom' => 1, 'attributes' => 1]));
    $marcadores = function (string $s): array {
        preg_match_all('/:[a-z]+/', $s, $m);
        $u = array_values(array_unique($m[0]));
        sort($u);

        return $u;
    };
    foreach ($achatar($en) as $regra => $frase) {
        expect($pt)->toHaveKey($regra);
        expect($marcadores($pt[$regra]))->toBe($marcadores($frase), "marcadores de {$regra}");
        expect($pt[$regra])->not->toMatch('/::|: [a-z]+\.$|\S:(?!attribute)[a-z]+/', "marcador solto em {$regra}");
    }
});
