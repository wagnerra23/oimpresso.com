<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeLocalEmissor;

/**
 * R-NFE-049 · com que regimes a empresa emite, no código que a tela das naturezas usa: LP, LR, SN e SE (Simples acima do
 * sublimite, CRT 2). A empresa vem primeiro; depois, as lojas que emitem com regime próprio. A tela mostra os códigos de
 * todos eles e grava, na natureza, para quais foi conferida: a nota não sai com código que ninguém viu.
 */
final class RegimesQueEmitem
{
    public const SUBLIMITE = 'SE';

    /** Chave do `config_tela` com os regimes que estavam na tela quando a natureza foi salva. */
    public const CONFERIDA_PARA = 'conferida_para';

    /** @return non-empty-list<string> */
    public static function da(int $businessId): array
    {
        $config = NfeBusinessConfig::where('business_id', $businessId)->value('regime');
        $empresa = self::crt($businessId, $config) === 2 ? self::SUBLIMITE : ConferenciaNaturezaService::regimeDaConfig($config);
        $lojas = NfeLocalEmissor::where('business_id', $businessId)->whereNotNull('crt')->orderBy('location_id')->pluck('crt')
            ->map(fn ($crt) => match ((int) $crt) {
                2       => self::SUBLIMITE,
                3       => $config === 'lucro_real' ? 'LR' : 'LP',
                default => 'SN',
            })->all();

        return array_values(array_unique([$empresa, ...$lojas]));
    }

    /** CRT pelo cadastro, para os avisos: o Simples acima do sublimite está na empresa, e não na Tributação. Null = não sabido. */
    public static function crt(int $businessId, ?string $regimeConfig): ?int
    {
        if ((int) DB::table('business')->where('id', $businessId)->value('regime') === 2) {
            return 2;
        }

        return match ($regimeConfig) {
            'lucro_presumido', 'lucro_real' => 3,
            'simples', 'mei'                => 1,
            default                         => null,
        };
    }
}
