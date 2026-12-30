<?php

declare(strict_types=1);

namespace Modules\KB\Services;

use App\Http\Controllers\DocumentacaoController;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;

/**
 * Quem lê o quê na `/kb` ([W] 2026-12-29). Vale só na empresa que liga a função `kb.niveis_de_acesso`;
 * desligada, só abre a `/kb` quem gerencia, e o nível do documento não muda nada.
 *
 * O filtro dos documentos é {@see \Modules\KB\Entities\KbNode::scopeAcessivelPara}.
 */
final class AcessoDaKb
{
    public const AREA = 'kb';

    public const FUNCAO = 'niveis_de_acesso';

    /** Único nível que a equipe inteira lê. Qualquer outro valor, ou vazio, é interno. */
    public const EQUIPE = 'equipe';

    /** Edita, apaga e vê tudo: a permissão que a `/kb` sempre pediu. */
    public const GERIR = 'jana.mcp.memory.manage';

    public const LER = 'kb.view';

    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    public function ligado(int $businessId): bool
    {
        return $businessId > 0 && $this->funcoes->ligada($businessId, self::AREA, self::FUNCAO);
    }

    public function gere(?User $user): bool
    {
        return $user !== null && $user->can(self::GERIR);
    }

    public function veInternos(?User $user): bool
    {
        return $this->gere($user) || DocumentacaoController::podeVer($user);
    }

    /** Sem `can()`: o Gate::before daria a leitura ao dono (`Admin#{biz}`) sem ninguém ter marcado. */
    public function leitor(?User $user): bool
    {
        return $user !== null && ($this->veInternos($user) || $user->checkPermissionTo(self::LER));
    }

    public function podeLer(?User $user, int $businessId): bool
    {
        return $this->gere($user) || ($this->ligado($businessId) && $this->leitor($user));
    }

    /** Separa o cache da IA: quem só vê a equipe não recebe resposta montada com documento interno. */
    public function soEquipe(?User $user, int $businessId): bool
    {
        return $this->ligado($businessId) && ! $this->veInternos($user);
    }
}
