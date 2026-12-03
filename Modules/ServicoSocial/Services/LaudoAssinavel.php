<?php

declare(strict_types=1);

namespace Modules\ServicoSocial\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Contracts\DocumentoAssinavel;
use Modules\LinhaCuidado\Services\Assinatura\DocumentoClinico;
use Modules\LinhaCuidado\Services\Profissional\ConferenciaDoConselho;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Secao;

/**
 * Laudo biopsicossocial conjunto como documento assinável (`servicosocial-laudo` · ADR 0472 ·
 * US-LC-018). O documento é a conclusão conjunta com o hash de cada seção assinada
 * ({@see LaudoConjunto::documentoDaConclusao()}). Se qualquer parte mudar depois da assinatura, o
 * hash muda: a assinatura é invalidada e o laudo só volta a valer com nova versão assinada.
 * Assina quem responde por uma seção do laudo, com o conselho dela conferido, e só o laudo concluído.
 */
class LaudoAssinavel implements DocumentoAssinavel
{
    public function __construct(
        private readonly ServicoSocialAcesso $acesso,
        private readonly LaudoConjunto $laudos,
    ) {}

    public function paraAssinar(int $id, Authenticatable $user): DocumentoClinico
    {
        [$laudo, $plano] = $this->carregar($id, $user);
        $profissao = $this->laudos->profissaoDoUsuario($plano, $laudo, $user);
        abort_if($profissao === null, 403, 'Só a equipe do laudo o assina.');
        // Só o laudo concluído (todas as profissões assinaram a conclusão) vira documento final
        // assinado: aí o Model já recusa alteração, e qualquer mudança por fora invalida o hash.
        abort_if($laudo->concluido_em === null, 422, 'O laudo conjunto só recebe a assinatura final depois de concluído.');
        $papel = (string) (Secao::config($profissao)['papel'] ?? $profissao);

        return $this->documento($laudo, ConferenciaDoConselho::PAPEIS[$papel] ?? 'servicosocial');
    }

    public function atual(int $id, Authenticatable $user): DocumentoClinico
    {
        [$laudo] = $this->carregar($id, $user);

        return $this->documento($laudo, 'servicosocial');
    }

    /** @return array{0: Laudo, 1: \Modules\LinhaCuidado\Entities\Plano} */
    private function carregar(int $id, Authenticatable $user): array
    {
        // A rota de assinatura é da linha de cuidado: o pacote e a permissão do Serviço Social valem aqui também.
        abort_unless($this->acesso->liberado($user, session('user.business_id')), 403);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $laudo = Laudo::query()->where('business_id', (int) session('user.business_id'))->whereKey($id)->firstOrFail();
        $laudo->load('secoes');

        return [$laudo, $this->acesso->planoOuFalha((int) $laudo->plano_id, $user)];
    }

    private function documento(Laudo $laudo, string $profissao): DocumentoClinico
    {
        return new DocumentoClinico((int) $laudo->business_id, $this->laudos->documentoDaConclusao($laudo), $profissao);
    }
}