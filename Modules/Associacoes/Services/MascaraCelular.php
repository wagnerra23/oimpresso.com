<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

/**
 * Celular mascarado, igual em toda tela que mostra associada para quem não é a associação dela
 * (lista de associadas, painel da rede — ADR 0451 D5, ADR 0464 D4).
 */
final class MascaraCelular
{
    /** "(48) 9****-**12": DDD e os 2 últimos dígitos, o resto oculto. Vazio fica vazio. */
    public static function aplicar(string $celular): string
    {
        $d = preg_replace('/\D/', '', $celular) ?? '';
        if (strlen($d) > 11 && str_starts_with($d, '55')) {
            $d = substr($d, 2);
        }
        if (strlen($d) < 6) {
            return $d === '' ? '' : '****';
        }

        return '('.substr($d, 0, 2).') '.$d[2].'****-**'.substr($d, -2);
    }
}
