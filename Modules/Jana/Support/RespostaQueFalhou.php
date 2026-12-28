<?php

declare(strict_types=1);

namespace Modules\Jana\Support;

use Illuminate\Contracts\Database\Query\Builder;
use Modules\Jana\Services\BriefDiarioChatTrigger;
use Modules\Jana\Services\ChatTurnoService;
use Modules\Jana\Services\IaFora\MonitorDaIa;

/**
 * As falas gravadas da Jana que não são resposta: em branco ou só o aviso de que ela não conseguiu responder.
 * Ficam na conversa, mas não contam no limite de IA (UC-IALIM-10). Vale também para as já gravadas.
 */
final class RespostaQueFalhou
{
    /** O fluxo caiu no controller antes do primeiro pedaço. */
    public const ERRO_NO_FLUXO = '_(erro)_';

    /** O modo sem fluxo, quando o defeito é nosso e não da IA de fora. */
    public const SEM_CONEXAO = 'Estou sem conexão com IA no momento. Você quer criar a meta manualmente?';

    private const TEXTOS = ['', self::ERRO_NO_FLUXO, self::SEM_CONEXAO, ChatTurnoService::RESPOSTA_FALHA,
        BriefDiarioChatTrigger::VEIO_VAZIO, BriefDiarioChatTrigger::FORA_DO_AR];

    /** Aviso no fim, sozinho ou depois do pedaço que chegou. O segundo é o de `erroNosso()`. */
    private const NO_FIM = ['%'.MonitorDaIa::MENSAGEM_NA_CONVERSA, '%(Erro de IA: %)_'];

    public static function erroNosso(string $erro): string
    {
        return '_(Erro de IA: '.mb_substr($erro, 0, 100).')_';
    }

    /**
     * Deixa na consulta só as falas que responderam.
     *
     * @template T of Builder
     *
     * @param  T  $consulta
     * @return T
     */
    public static function tirarDe(Builder $consulta, string $coluna = 'content'): Builder
    {
        $consulta->whereNotIn($coluna, self::TEXTOS);
        foreach (self::NO_FIM as $fim) {
            $consulta->where($coluna, 'not like', $fim);
        }

        return $consulta;
    }
}
