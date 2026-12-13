<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

/**
 * O texto que o dono pode editar no cartão antes de aprovar (ADR 0497 itens 2 e 3).
 *
 * Regras:
 * - Destinatário, canal, títulos e valores continuam saindo do banco (`preparado` montado por
 *   regra). O dono só mexe nas palavras.
 * - O marcador do link de pagamento não pode sumir; todo valor em R$ do texto editado precisa
 *   ser um dos valores da mensagem montada pelo sistema (valor de título ou total); link
 *   escrito à mão não entra (o link de verdade nasce no envio, no lugar do marcador).
 * - O hash aprovado amarra o texto editado ao `preparado` do banco: se um título for pago ou
 *   mudar depois da aprovação, o hash de base muda e a mensagem não sai.
 * - Recado a fornecedor, funcionário ou parceiro (`texto_livre`, onda B): não tem título nem link
 *   de pagamento, então o texto é todo do dono; valem só o "não vazio" e o limite de tamanho. O
 *   hash continua amarrando o texto à pessoa escolhida.
 */
final class MensagemDoDono
{
    public const LIMITE_CARACTERES = 1000;

    /**
     * Confere o texto editado contra a mensagem montada pelo sistema.
     *
     * @param  array<string, mixed>  $base  `preparado` com status `pronto`
     * @return string|null o problema, em português, ou null se está ok
     */
    public static function conferir(array $base, string $editada): ?string
    {
        $texto = trim($editada);
        if ($texto === '') {
            return 'A mensagem não pode ficar vazia.';
        }
        if (mb_strlen($texto) > self::LIMITE_CARACTERES) {
            return 'A mensagem pode ter até '.self::LIMITE_CARACTERES.' caracteres.';
        }
        if (($base['texto_livre'] ?? false) === true) {
            return null;
        }
        $original = (string) ($base['mensagem'] ?? '');
        if (str_contains($original, AcaoDeCobranca::MARCA_LINK) && ! str_contains($texto, AcaoDeCobranca::MARCA_LINK)) {
            return 'Deixe '.AcaoDeCobranca::MARCA_LINK.' na mensagem: é ali que entra o link para o cliente pagar.';
        }
        if (preg_match('~https?://|www\.~i', $texto) === 1) {
            return 'Não escreva link na mensagem: o link de pagamento entra sozinho no lugar de '.AcaoDeCobranca::MARCA_LINK.'.';
        }
        $permitidos = array_flip(self::valores($original));
        foreach (self::valores($texto) as $v) {
            if (! isset($permitidos[$v])) {
                return 'O valor R$ '.$v.' não é de nenhum título desta mensagem. Os valores vêm do sistema e não mudam.';
            }
        }

        return null;
    }

    /**
     * O `preparado` com o texto do dono no lugar do texto do sistema e o hash do que ele aprovou.
     * Sem edição (ou texto igual), devolve o `preparado` como veio: o hash é o do sistema.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    public static function aplicar(array $base, ?string $editada): array
    {
        if ($editada === null || ($base['status'] ?? null) !== 'pronto') {
            return $base;
        }
        $editada = self::normalizar($editada);
        if ($editada === self::normalizar((string) ($base['mensagem'] ?? ''))) {
            return $base;
        }

        return array_merge($base, [
            'mensagem'          => $editada,
            'mensagem_sistema'  => (string) ($base['mensagem'] ?? ''),
            'hash_sistema'      => (string) ($base['hash'] ?? ''),
            'editada_pelo_dono' => true,
            'hash'              => self::hash((string) ($base['hash'] ?? ''), $editada),
        ]);
    }

    /** Hash do texto editado amarrado ao hash da mensagem do sistema (destinatário + canal + texto). */
    public static function hash(string $hashSistema, string $editada): string
    {
        return hash('sha256', $hashSistema.'|editada|'.self::normalizar($editada));
    }

    /** Quebras de linha do navegador (\r\n) viram \n; espaços nas pontas saem. */
    public static function normalizar(string $texto): string
    {
        return trim(str_replace(["\r\n", "\r"], "\n", $texto));
    }

    /**
     * Valores em R$ citados no texto, como escritos (ex.: "3.000,00").
     *
     * @return list<string>
     */
    public static function valores(string $texto): array
    {
        preg_match_all('/R\$\s*([0-9][0-9.]*(?:,[0-9]{1,2})?)/u', $texto, $m);

        return array_values(array_unique(array_map(static fn (string $v): string => self::canonico($v), $m[1])));
    }

    /** "3000" / "3.000" / "3.000,0" → "3.000,00", para comparar o mesmo valor escrito de outro jeito. */
    private static function canonico(string $v): string
    {
        $v = rtrim($v, '.');
        [$inteiro, $centavos] = array_pad(explode(',', $v, 2), 2, '00');
        $inteiro = str_replace('.', '', $inteiro);
        $numero = (float) ($inteiro.'.'.str_pad(substr($centavos, 0, 2), 2, '0'));

        return number_format($numero, 2, ',', '.');
    }
}
