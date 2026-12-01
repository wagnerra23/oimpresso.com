<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use Illuminate\Support\Str;

/**
 * "Buscar do seu jeito" da biblioteca (US-FISIO-072, protótipo `BuscaBiblioteca.dc.html`).
 *
 * Lê a frase do profissional ("glúteo médio deitado de lado sem material") contra o vocabulário
 * FECHADO que a biblioteca já tem — regiões existentes, posições e equipamentos de
 * `config('fisio.biblioteca.*')` — e o que sobra vira texto procurado no nome, nos outros nomes
 * e nos passos. Regra pura, sem banco e sem modelo de linguagem: o mesmo texto dá sempre o mesmo
 * resultado, e a tela mostra o que foi entendido ("Entendi assim") e por que cada exercício
 * apareceu ("Apareceu porque").
 *
 * Só DESCREVE exercícios: não escolhe o que o paciente deve fazer (ADR 0437 §5). A ordem é
 * "quantos termos batem, depois nome".
 */
final class BuscaDoSeuJeito
{
    /** Formas de dizer "sem material" → equipamento `nenhum`. */
    private const SEM_MATERIAL = ['sem material', 'sem equipamento', 'sem nada', 'sem acessorio'];

    /** Sinônimos curtos de posição (normalizados) → chave do config. */
    private const POSICAO_SINONIMOS = [
        'de lado' => 'deitado_lado',
        'decubito lateral' => 'deitado_lado',
        'de barriga para cima' => 'deitado_costas',
        'barriga para cima' => 'deitado_costas',
        'decubito dorsal' => 'deitado_costas',
        'de barriga para baixo' => 'de_brucos',
        'barriga para baixo' => 'de_brucos',
        'prono' => 'de_brucos',
        'em pe' => 'em_pe',
        'de pe' => 'em_pe',
    ];

    /** Palavras que não viram termo de texto. */
    private const VAZIAS = ['de', 'da', 'do', 'das', 'dos', 'e', 'com', 'para', 'pra', 'o', 'a', 'os', 'as', 'no', 'na', 'em', 'um', 'uma', 'exercicio', 'exercicios'];

    /**
     * @param  list<string>  $regioes  regiões que existem na biblioteca visível
     * @param  array<string, string>  $posicoes  chave => rótulo
     * @param  array<string, string>  $equipamentos  chave => rótulo
     * @return array{termos: list<array{tipo: string, valor: string, rotulo: string}>, interpretou: bool}
     */
    public function interpretar(string $q, array $regioes, array $posicoes, array $equipamentos): array
    {
        $resto = ' '.self::normalizar($q).' ';
        $termos = [];

        $tirar = function (string $frase) use (&$resto): bool {
            $f = ' '.$frase.' ';
            if ($frase === '' || ! str_contains($resto, $f)) {
                return false;
            }
            $resto = str_replace($f, ' ', $resto);

            return true;
        };

        foreach (self::SEM_MATERIAL as $frase) {
            if ($tirar($frase)) {
                $termos[] = ['tipo' => 'equipamento', 'valor' => 'nenhum', 'rotulo' => 'Sem material'];
                break;
            }
        }

        // Posições: rótulo do config primeiro (mais longo vence), depois os sinônimos curtos.
        $frasesPosicao = [];
        foreach ($posicoes as $chave => $rotulo) {
            $frasesPosicao[self::normalizar($rotulo)] = $chave;
        }
        $frasesPosicao += self::POSICAO_SINONIMOS;
        uksort($frasesPosicao, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        foreach ($frasesPosicao as $frase => $chave) {
            if (isset($posicoes[$chave]) && $tirar($frase)) {
                $termos[] = ['tipo' => 'posicao', 'valor' => $chave, 'rotulo' => $posicoes[$chave]];
                break;
            }
        }

        foreach ($equipamentos as $chave => $rotulo) {
            if ($chave === 'nenhum') {
                continue;
            }
            // "Elástico ou faixa" casa com "elástico" ou com "faixa".
            foreach (preg_split('/\s+ou\s+/', self::normalizar($rotulo)) ?: [] as $parte) {
                if ($tirar($parte) || $tirar(rtrim($parte, 's').'s')) {
                    $termos[] = ['tipo' => 'equipamento', 'valor' => $chave, 'rotulo' => $rotulo];
                    break;
                }
            }
        }

        foreach ($regioes as $regiao) {
            $frase = self::normalizar(str_replace('_', ' ', $regiao));
            if ($tirar($frase)) {
                $termos[] = ['tipo' => 'regiao', 'valor' => $regiao, 'rotulo' => Str::ucfirst(str_replace('_', ' ', $regiao))];
            }
        }

        // O que sobrou, sem as palavras vazias, vira UM termo de texto (a ordem do profissional).
        $palavras = array_values(array_filter(
            preg_split('/\s+/', trim($resto)) ?: [],
            fn (string $p) => $p !== '' && ! in_array($p, self::VAZIAS, true),
        ));
        if ($palavras !== []) {
            $texto = implode(' ', $palavras);
            array_unshift($termos, ['tipo' => 'texto', 'valor' => $texto, 'rotulo' => self::textoOriginal($q, $palavras)]);
        }

        // Só vale a leitura "do seu jeito" quando a frase tem algo além de texto solto.
        $interpretou = count(array_filter($termos, fn (array $t) => $t['tipo'] !== 'texto')) > 0;

        return ['termos' => $termos, 'interpretou' => $interpretou];
    }

    /**
     * Pontua e ordena os exercícios: um ponto por termo que bate; fica de fora quem não bate nenhum.
     *
     * @param  list<array<string, mixed>>  $exercicios  linhas da biblioteca (region, pose, equipment, name, synonyms, steps)
     * @param  list<array{tipo: string, valor: string, rotulo: string}>  $termos
     * @return list<array<string, mixed>> as mesmas linhas + `motivos` (rótulos dos termos que bateram)
     */
    public function ordenar(array $exercicios, array $termos): array
    {
        $saida = [];
        foreach ($exercicios as $e) {
            $motivos = [];
            foreach ($termos as $t) {
                if ($this->bate($e, $t)) {
                    $motivos[] = $t['rotulo'];
                }
            }
            if ($motivos !== []) {
                $saida[] = [...$e, 'motivos' => $motivos];
            }
        }
        usort($saida, fn (array $a, array $b) => [count($b['motivos']), self::normalizar((string) $a['name'])]
            <=> [count($a['motivos']), self::normalizar((string) $b['name'])]);

        return $saida;
    }

    /** @param  array<string, mixed>  $e  @param  array{tipo: string, valor: string, rotulo: string}  $t */
    private function bate(array $e, array $t): bool
    {
        return match ($t['tipo']) {
            'regiao' => ($e['region'] ?? null) === $t['valor'],
            'posicao' => ($e['pose'] ?? null) === $t['valor'],
            'equipamento' => in_array($t['valor'], (array) ($e['equipment'] ?? []), true),
            'texto' => str_contains(
                self::normalizar(implode(' ', [(string) ($e['name'] ?? ''), ...(array) ($e['synonyms'] ?? []), ...(array) ($e['steps'] ?? [])])),
                $t['valor'],
            ),
            default => false,
        };
    }

    /** minúsculas, sem acento, só letras/números/espaço. */
    public static function normalizar(string $s): string
    {
        $s = Str::lower(Str::ascii($s));

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9 ]+/', ' ', $s)));
    }

    /** Devolve as palavras na grafia que o profissional digitou (com acento). @param  list<string>  $palavras */
    private static function textoOriginal(string $q, array $palavras): string
    {
        $originais = preg_split('/\s+/', trim($q)) ?: [];
        $achadas = [];
        foreach ($palavras as $p) {
            foreach ($originais as $o) {
                if (self::normalizar($o) === $p) {
                    $achadas[] = Str::lower($o);
                    continue 2;
                }
            }
            $achadas[] = $p;
        }

        return implode(' ', $achadas);
    }
}
