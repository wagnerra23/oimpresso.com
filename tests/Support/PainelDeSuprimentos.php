<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Testing\TestResponse;

/** Usa os controles de /suprimentos pelas mesmas rotas da tela. */
final class PainelDeSuprimentos
{
    public static function ligar(string ...$regras): void
    {
        foreach ($regras as $r) {
            app(RegrasDeSuprimentos::class)->definir(SuprimentosFixture::BIZ, $r, true);
        }
    }

    public static function gravar(object $t, string $onde, array $dados): TestResponse
    {
        return $t->postJson("/suprimentos/{$onde}", $dados);
    }

    public static function agir(object $t, string $onde, int|string $id, string $acao, array $dados = []): TestResponse
    {
        return $t->postJson("/suprimentos/{$onde}/{$id}/{$acao}", $dados);
    }

    /** As linhas que a tela mostra. @return array<string, array<string, mixed>> id => células, com `acoes` */
    public static function linhas(object $t, string $onde): array
    {
        $p = self::pagina($t, $onde);

        return array_column(array_map(fn ($l) => ['id' => $l['id'], 'l' => (array) $l['celulas'] + ['acoes' => $l['acoes']]], $p['linhas']), 'l', 'id');
    }

    /** @return array<string, mixed> */
    public static function pagina(object $t, string $onde): array
    {
        return json_decode((string) json_encode($t->get("/suprimentos/{$onde}")->assertOk()->viewData('page')['props']), true);
    }
}
