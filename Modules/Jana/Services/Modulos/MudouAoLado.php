<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Modulos;

use App\Contracts\Jana\Ficha;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Entities\Mensagem;

/**
 * A pessoa salvou na tela ao lado e a conversa fica sabendo (UC-JUNICA-33).
 *
 * O "depois" é a ficha relida AGORA pelo módulo dono, com a permissão da pessoa; o "antes" é o que o painel
 * mostrava. Só os campos que mudaram viram uma linha curta guardada na conversa (`role=system`), que a tela
 * mostra e a Jana lê na próxima resposta. Nada do registro muda aqui: quem gravou foi a tela do módulo.
 */
final class MudouAoLado
{
    /** Marca do começo da linha: é por ela que a Jana separa estas notas de outras mensagens de sistema. */
    public const MARCA = 'Salvo na tela ao lado';

    private const MAX_CAMPOS = 6;

    /**
     * @param  list<array{chave: string, valor: string}>  $antes
     * @return list<string> cada campo que mudou: "Rótulo: antes → depois"
     */
    public function diferencas(Ficha $agora, array $antes): array
    {
        $eraAntes = [];
        foreach ($antes as $c) {
            $eraAntes[$c['chave']] = $c['valor'];
        }
        $rotulos = [];
        $depois = [];
        foreach ($agora->campos as $c) {
            $rotulos[$c['chave']] = $c['rotulo'];
            $depois[$c['chave']] = $c['valor'];
        }

        $linhas = [];
        foreach ($depois as $chave => $valor) {
            if (array_key_exists($chave, $eraAntes) && $eraAntes[$chave] !== $valor) {
                $linhas[] = "{$rotulos[$chave]}: {$eraAntes[$chave]} → {$valor}";
            } elseif (! array_key_exists($chave, $eraAntes)) {
                $linhas[] = "{$rotulos[$chave]}: — → {$valor}";
            }
        }

        return array_slice($linhas, 0, self::MAX_CAMPOS);
    }

    /** Guarda a linha na conversa. Nada mudou: não guarda e devolve null. */
    public function registrar(Conversa $conversa, Ficha $agora, array $antes): ?string
    {
        $mudou = $this->diferencas($agora, $antes);
        if ($mudou === []) {
            return null;
        }
        $linha = self::MARCA.', '.$agora->titulo.': '.implode('; ', $mudou).'.';
        Mensagem::create(['conversa_id' => $conversa->id, 'role' => 'system', 'content' => mb_substr($linha, 0, 1000)]);

        return $linha;
    }

    /**
     * As notas salvas depois da última resposta da Jana, para ela usar o dado novo (e não o de antes).
     *
     * @return list<string>
     */
    public static function desdeAUltimaResposta(Conversa $conversa): array
    {
        $ultima = $conversa->mensagens()->where('role', 'assistant')->max('id');

        return $conversa->mensagens()
            ->where('role', 'system')
            ->where('content', 'like', self::MARCA.'%')
            ->when($ultima !== null, fn ($q) => $q->where('id', '>', $ultima))
            ->orderBy('id')
            ->limit(10)
            ->pluck('content')
            ->all();
    }
}
