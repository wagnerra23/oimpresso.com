<?php

declare(strict_types=1);

namespace App\Services\Loja\Ia;

use Illuminate\Support\Str;

/**
 * As palavras com que a IA pode descrever uma roupa (IA-G05). Lista fechada de propósito: só com a mesma palavra em duas fotos
 * dá para somar, e nada do que a IA escrever sobre uma pessoa cabe aqui. Cada palavra traz como as lojas costumam escrevê-la
 * no cadastro, para achar a peça parecida no estoque.
 */
final class VocabularioDeModa
{
    /** campo => código => [como aparece na tela, como as lojas escrevem (sem acento)] */
    public const PALAVRAS = [
        'peca' => [
            'vestido' => ['Vestido', ['vestido']], 'saia' => ['Saia', ['saia']], 'calca' => ['Calça', ['calca', 'pantalona', 'legging']], 'short' => ['Short', ['short', 'bermuda']],
            'blusa' => ['Blusa', ['blusa', 'bata']], 'camisa' => ['Camisa', ['camisa']], 'camiseta' => ['Camiseta', ['camiseta', 't shirt', 'tshirt']], 'regata' => ['Regata', ['regata']],
            'cropped' => ['Cropped', ['cropped', 'top']], 'body' => ['Body', ['body']], 'casaco' => ['Casaco', ['casaco', 'sobretudo', 'trench']], 'jaqueta' => ['Jaqueta', ['jaqueta', 'bomber']],
            'blazer' => ['Blazer', ['blazer']], 'colete' => ['Colete', ['colete']], 'trico' => ['Tricô', ['trico', 'sueter', 'cardiga', 'cardigan']], 'moletom' => ['Moletom', ['moletom']],
            'macacao' => ['Macacão', ['macacao', 'macaquinho', 'jardineira']], 'conjunto' => ['Conjunto', ['conjunto']], 'moda_praia' => ['Moda praia', ['biquini', 'maio', 'saida de praia']],
            'calcado' => ['Calçado', ['sapato', 'sandalia', 'tenis', 'bota', 'sapatilha', 'scarpin', 'rasteira']], 'bolsa' => ['Bolsa', ['bolsa']], 'acessorio' => ['Acessório', ['cinto', 'lenco', 'chapeu', 'bone', 'colar', 'brinco']],
        ],
        'cor' => [
            'preto' => ['preto', ['preto', 'preta']], 'branco' => ['branco', ['branco', 'branca']], 'off_white' => ['off-white', ['off white', 'cru', 'natural']], 'bege' => ['bege', ['bege', 'areia', 'nude']],
            'marrom' => ['marrom', ['marrom', 'cafe', 'chocolate', 'caramelo', 'terracota']], 'cinza' => ['cinza', ['cinza', 'grafite', 'chumbo', 'mescla']], 'azul' => ['azul', ['azul', 'marinho']],
            'verde' => ['verde', ['verde', 'oliva', 'militar']], 'amarelo' => ['amarelo', ['amarelo', 'amarela', 'mostarda']], 'laranja' => ['laranja', ['laranja', 'coral']], 'vermelho' => ['vermelho', ['vermelho', 'vermelha']],
            'vinho' => ['vinho', ['vinho', 'bordo', 'marsala']], 'rosa' => ['rosa', ['rosa', 'pink', 'rose']], 'roxo' => ['roxo', ['roxo', 'roxa', 'lilas', 'violeta']], 'dourado' => ['dourado', ['dourado', 'dourada']],
            'prata' => ['prata', ['prata', 'prateado', 'prateada']], 'jeans' => ['jeans', ['jeans', 'indigo']], 'colorido' => ['colorido', ['colorido', 'colorida', 'multicor']],
        ],
        'estampa' => [
            'lisa' => ['lisa', []], 'floral' => ['floral', ['floral', 'florido', 'florida', 'flores']], 'listrada' => ['listrada', ['listrado', 'listrada', 'listras']], 'xadrez' => ['xadrez', ['xadrez']],
            'poa' => ['poá', ['poa', 'bolinha', 'bolinhas']], 'animal_print' => ['animal print', ['animal print', 'onca', 'oncinha', 'zebra', 'leopardo', 'cobra']], 'geometrica' => ['geométrica', ['geometrico', 'geometrica']],
            'tie_dye' => ['tie dye', ['tie dye']], 'abstrata' => ['abstrata', ['abstrato', 'abstrata']], 'paisley' => ['paisley', ['paisley', 'cashmere']], 'letras' => ['de letras', ['estampado', 'estampada']],
        ],
        'comprimento' => [
            'curto' => ['curto', ['curto', 'curta', 'mini']], 'joelho' => ['no joelho', ['joelho']], 'midi' => ['midi', ['midi']], 'longo' => ['longo', ['longo', 'longa']], 'alongado' => ['alongado', ['alongado', 'alongada', 'oversized']],
        ],
        'estilo' => [
            'basico' => ['Básico', []], 'casual' => ['Casual', []], 'alfaiataria' => ['Alfaiataria', []], 'festa' => ['Festa', []], 'esportivo' => ['Esportivo', []], 'romantico' => ['Romântico', []],
            'boho' => ['Boho', []], 'streetwear' => ['Streetwear', []], 'retro' => ['Retrô', []], 'minimalista' => ['Minimalista', []],
        ],
    ];

    /** @return list<string> */
    public static function codigos(string $campo): array
    {
        return array_map('strval', array_keys(self::PALAVRAS[$campo]));
    }

    /** O código, se a IA usou uma palavra da lista; senão nulo. */
    public static function valido(string $campo, mixed $v): ?string
    {
        return is_string($v) && isset(self::PALAVRAS[$campo][$v]) ? $v : null;
    }

    public static function nome(string $campo, string $codigo): string
    {
        return self::PALAVRAS[$campo][$codigo][0];
    }

    /** Como a tendência aparece na lista, sem depender do gênero da peça: "Saia em preto", "Saia, estampa floral". */
    public static function escrita(string $peca, string $campo, string $codigo): string
    {
        $nome = self::nome($campo, $codigo);

        return $peca === '' ? 'Estilo '.mb_strtolower($nome) : self::nome('peca', $peca).($campo === 'cor' ? ' em ' : ($campo === 'estampa' ? ', estampa ' : ', comprimento ')).$nome;
    }

    /** O texto do cadastro fala desta palavra? Palavra inteira, no singular ou no plural: "camisa" não acha "camiseta". */
    public static function fala(string $textoLimpo, string $campo, string $codigo): bool
    {
        foreach (self::PALAVRAS[$campo][$codigo][1] as $p) {
            if (preg_match('/(?:^| )'.preg_quote($p, '/').'s?(?: |$)/', $textoLimpo) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Sem acento, sem pontuação, minúsculo. */
    public static function limpar(string $texto): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($texto))));
    }
}
