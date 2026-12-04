<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services\Portal;

use Modules\Associacoes\Entities\Associacao;
use Modules\NucleoPaciente\Contracts\CartaoDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Cartão "Minha associação" no início do app do paciente (ADR 0485 D4, etapa 4 · US-ASSOC-038): leva
 * à área da associada (`/associacoes/m/{token}`) com o MESMO token do app. Só aparece para quem é
 * associada ativa na empresa do paciente, com o pacote ligado.
 */
class CartaoDaAssociacao implements CartaoDoPortal
{
    public const CHAVE = 'associacao';

    public function __construct(private readonly AreaDaAssociada $area) {}

    public function cartao(Paciente $paciente, string $token): ?array
    {
        $associada = $this->area->daPessoa((int) $paciente->business_id, (int) $paciente->contact_id);
        if ($associada === null) {
            return null;
        }
        $nome = Associacao::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pela empresa do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->whereKey((int) $associada->associacao_id)
            ->value('nome');

        return [
            'chave' => self::CHAVE,
            'titulo' => 'Minha associação',
            'descricao' => is_string($nome) && $nome !== '' ? $nome.': carteirinha, mensalidade e assembleias.' : 'Carteirinha, mensalidade e assembleias.',
            'href' => '/associacoes/m/'.$token,
            'alerta' => false,
        ];
    }
}
