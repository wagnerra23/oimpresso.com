<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Portal;

use Modules\NucleoPaciente\Contracts\CartaoDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Cartão "Meu advogado" no app do paciente (US-JURIDICO-011). Registrado em
 * `nucleopaciente.portal_extensoes` pelo ServiceProvider do Juridico; o app (NucleoPaciente, ADR 0485 D4) só mostra
 * o link e não sabe nada da autorização.
 *
 * Aparece só com o Juridico da associação ligado e, além disso, um plano aberto do associado com algum advogado ativo
 * na associação — ou uma autorização ativa dele, para que possa sempre revogar. O texto é o mesmo para todos: nenhum advogado
 * aparece no cartão.
 */
class CartaoAutorizarAdvogado implements CartaoDoPortal
{
    public function __construct(private readonly AppDoAssociado $app) {}

    public function cartao(Paciente $paciente, string $token): ?array
    {
        if (! $this->app->disponivel((int) $paciente->business_id)) {
            return null;
        }
        $podeEscolher = $this->app->planoDoAssociado($paciente) !== null && $this->app->advogados((int) $paciente->business_id) !== [];
        $temAtiva = $this->app->autorizacoes($paciente)->contains(fn ($a) => $a->ativa());
        if (! $podeEscolher && ! $temAtiva) {
            return null;
        }

        return [
            'chave' => 'juridico-autorizar',
            'titulo' => 'Meu advogado',
            'descricao' => 'Escolha o advogado que pode ver o seu caso, marque o que ele vê e revogue quando quiser.',
            'href' => '/juridico/p/'.rawurlencode($token),
            'alerta' => false,
        ];
    }
}
