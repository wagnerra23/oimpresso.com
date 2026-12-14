<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

/**
 * Acha a implementação de um sinal entre as classes marcadas com {@see SinaisDoModulo::TAG}.
 * Quem consome: as fontes da onda D no motor da Forja. Sem o módulo dono, devolve null.
 */
final class LeitorDeSinais
{
    public function porNome(string $sinal): ?SinaisDoModulo
    {
        foreach (app()->tagged(SinaisDoModulo::TAG) as $implementacao) {
            if ($implementacao instanceof SinaisDoModulo && $implementacao->sinal() === $sinal) {
                return $implementacao;
            }
        }

        return null;
    }

    /** @return list<string> nomes dos sinais disponíveis nesta instalação, em ordem alfabética */
    public function nomes(): array
    {
        $nomes = [];
        foreach (app()->tagged(SinaisDoModulo::TAG) as $implementacao) {
            if ($implementacao instanceof SinaisDoModulo) {
                $nomes[] = $implementacao->sinal();
            }
        }
        sort($nomes);

        return array_values(array_unique($nomes));
    }
}
