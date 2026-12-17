<?php

declare(strict_types=1);

namespace Modules\Jana\Services;

use InvalidArgumentException;
use Modules\Jana\Entities\Assunto;
use Modules\Jana\Entities\Conversa;

/**
 * "O que combinamos aqui" (UC-JUNICA-56): dentro de um assunto, "lembre que…" guarda a frase só
 * naquele assunto, a Jana responde sem chamar a IA, e a frase vai junto em cada resposta dali.
 * Não passa para outro assunto, para Tudo nem para outra pessoa. Fonte: protótipo
 * `jana-tela-unica.html` (`lembre|guarde|anote … que`, `sobre()`).
 *
 * Tier 0 (ADR 0093): o assunto é sempre o da conversa, conferido por empresa e pessoa.
 */
final class CombinadosDoAssunto
{
    /** Quantos combinados um assunto guarda. */
    public const MAX = 20;

    /** Tamanho máximo de cada frase guardada. */
    public const MAX_TEXTO = 200;

    /** O pedido, como no protótipo: "lembre que…", "guarde que…", "anote que…". */
    public const PEDIDO = '/^(?:lembre|guarde|anote)(?:-se)?\s+(?:de\s+)?que\s+(.+)$/isu';

    /** Se a mensagem pede para lembrar algo num assunto, guarda e devolve a resposta; senão null. */
    public function guardarSePedido(Conversa $conversa, string $mensagem): ?string
    {
        if (! preg_match(self::PEDIDO, trim($mensagem), $m)) {
            return null;
        }
        $assunto = $this->doAssunto($conversa);
        if ($assunto === null || ! AssuntosDaJana::ligada((int) $conversa->business_id)) {
            return null;
        }
        $frase = mb_substr(rtrim(trim((string) preg_replace('/\s+/u', ' ', $m[1])), '.!'), 0, self::MAX_TEXTO);
        if ($frase === '') {
            return null;
        }
        $frase = mb_strtoupper(mb_substr($frase, 0, 1)).mb_substr($frase, 1);
        $lista = $assunto->combinados ?? [];
        if (count($lista) >= self::MAX) {
            return 'Já guardei '.self::MAX." combinados em {$assunto->nome}. Esqueça um em \"O que combinamos aqui\" para eu guardar outro.";
        }
        $assunto->combinados = [...$lista, $frase];
        $assunto->save();

        return "Guardei, e vale só em {$assunto->nome}.";
    }

    /** O que vai para a IA numa conversa de assunto; vazio fora de assunto ou sem combinado. */
    public function paraConversa(Conversa $conversa): string
    {
        $assunto = $this->doAssunto($conversa);
        $lista = $assunto?->combinados ?? [];
        if ($lista === []) {
            return '';
        }

        return "Esta conversa é do assunto \"{$assunto->nome}\". A pessoa combinou com você, e vale só neste assunto:\n"
            .implode("\n", array_map(static fn (string $f): string => '- '.$f, $lista))."\n";
    }

    /** Tira um combinado do assunto da pessoa (pela posição na lista). */
    public function esquecer(int $businessId, int $userId, int $assuntoId, int $indice): void
    {
        $assunto = Assunto::query()->where('business_id', $businessId)->where('user_id', $userId)->whereKey($assuntoId)->first();
        $lista = $assunto?->combinados ?? [];
        if ($assunto === null || ! array_key_exists($indice, $lista)) {
            throw new InvalidArgumentException('Esse combinado não existe mais.');
        }
        array_splice($lista, $indice, 1);
        $assunto->combinados = $lista === [] ? null : $lista;
        $assunto->save();
    }

    private function doAssunto(Conversa $conversa): ?Assunto
    {
        if ($conversa->status !== Assunto::STATUS_DA_CONVERSA) {
            return null;
        }

        return Assunto::query()
            ->where('business_id', (int) $conversa->business_id)
            ->where('user_id', (int) $conversa->user_id)
            ->where('conversa_id', (int) $conversa->id)
            ->first();
    }
}
