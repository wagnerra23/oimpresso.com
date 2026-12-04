<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Portal;

use Modules\Fisio\Entities\Patient;
use Modules\NucleoPaciente\Contracts\CartaoDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Cartão "Fisioterapia" no início do app do paciente (ADR 0485 D4, etapa 2): leva ao programa de
 * exercícios do dia em `/fisio/p/{token}`. Só aparece para quem tem ficha no Fisio, viva, na mesma
 * empresa do paciente (a ficha tem o mesmo id do paciente do núcleo — ADR 0466 item 3).
 */
class CartaoDaFisioterapia implements CartaoDoPortal
{
    public const CHAVE = 'fisioterapia';

    public function cartao(Paciente $paciente, string $token): ?array
    {
        $temFicha = Patient::withoutGlobalScopes() // SUPERADMIN: rota pública; filtra pela empresa do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->whereKey((int) $paciente->id)
            ->whereNull('blocked_at')
            ->exists();
        if (! $temFicha) {
            return null;
        }

        return [
            'chave' => self::CHAVE,
            'titulo' => 'Fisioterapia',
            'descricao' => 'Seus exercícios de hoje e como foi.',
            'href' => '/fisio/p/'.$token,
            'alerta' => false,
        ];
    }
}
