<?php

declare(strict_types=1);

namespace Modules\Jana\Support;

use Illuminate\Contracts\Database\Query\Builder;
use Modules\Jana\Services\BriefDiarioChatTrigger;
use Modules\Jana\Services\ChatTurnoService;
use Modules\Jana\Services\IaFora\MonitorDaIa;

/**
 * As falas gravadas da Jana que não são resposta: em branco ou só o aviso de que ela não conseguiu responder.
 * Ficam na conversa, mas não contam no limite de IA (UC-IALIM-10).
 *
 * O estado vem de quem respondeu e fica em `jana_mensagens.falhou` (UC-IALIM-11). O texto só decide nas linhas de antes
 * da coluna, em que ela é vazia.
 */
final class RespostaQueFalhou
{
    /** O fluxo caiu no controller antes do primeiro pedaço. */
    public const ERRO_NO_FLUXO = '_(erro)_';

    /** O modo sem fluxo, quando o defeito é nosso e não da IA de fora. */
    public const SEM_CONEXAO = 'Estou sem conexão com IA no momento. Você quer criar a meta manualmente?';

    private const TEXTOS = ['', self::ERRO_NO_FLUXO, self::SEM_CONEXAO, ChatTurnoService::RESPOSTA_FALHA,
        BriefDiarioChatTrigger::VEIO_VAZIO, BriefDiarioChatTrigger::FORA_DO_AR];

    /** Só nas linhas antigas: aviso no fim, sozinho ou depois do pedaço que chegou. O segundo é o de `erroNosso()`. */
    private const NO_FIM = ['%'.MonitorDaIa::MENSAGEM_NA_CONVERSA, '%(Erro de IA: %)_'];

    public static function erroNosso(string $erro): string
    {
        return '_(Erro de IA: '.mb_substr($erro, 0, 100).')_';
    }

    /** A fala inteira é um aviso nosso, ou nada. Pedaço de aviso dentro de uma resposta não é falha. */
    public static function soAviso(string $fala): bool
    {
        return in_array(trim($fala), [...self::TEXTOS, MonitorDaIa::MENSAGEM_NA_CONVERSA], true);
    }

    /**
     * Deixa na consulta só as falas que responderam.
     *
     * @template T of Builder
     *
     * @param  T  $consulta
     * @param  string  $prefixo  apelido da tabela com o ponto, como `m.`
     * @return T
     */
    public static function tirarDe(Builder $consulta, string $prefixo = ''): Builder
    {
        $consulta->where(function (Builder $q) use ($prefixo): void {
            $q->where($prefixo.'falhou', 0)->orWhere(function (Builder $antiga) use ($prefixo): void {
                $antiga->whereNull($prefixo.'falhou')->whereNotIn($prefixo.'content', self::TEXTOS);
                foreach (self::NO_FIM as $fim) {
                    $antiga->where($prefixo.'content', 'not like', $fim);
                }
            });
        });

        return $consulta;
    }
}
