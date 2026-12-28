<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Utils\Util;

/**
 * A data do documento de compra, estoque e fabricação como a tela mostra (US-ESTOQUE-016). `format_date` e as diretivas
 * da Blade mostram 3 horas a mais de propósito (ADR 0066); a empresa que liga `hora_certa_nas_listas` vê a hora em que
 * lançou. Só muda o que aparece. O campo do formulário nunca usa isto: o que ele mostra é o que volta para o banco.
 */
final class DataDoDocumento
{
    /** @var array<int, bool> */
    private array $certa = [];

    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly Util $util) {}

    public function texto(mixed $data, bool $hora = true, ?int $businessId = null): ?string
    {
        if (empty($data)) {
            return null;
        }
        $empresa = $businessId ?? (int) session('user.business_id');
        $this->certa[$empresa] ??= $this->regras->ligada($empresa, 'hora_certa_nas_listas');
        $formato = (object) [
            'date_format' => session('business.date_format', config('constants.default_date_format', 'd/m/Y')),
            'time_format' => session('business.time_format') == 24 ? 24 : 12,
        ];

        return $this->certa[$empresa] ? $this->util->format_date_no_shift((string) $data, $hora, $formato) : $this->util->format_date((string) $data, $hora, $formato);
    }

    /** Para a Blade e as colunas das listas antigas. */
    public static function mostrar(mixed $data, bool $hora = true): ?string
    {
        return app(self::class)->texto($data, $hora);
    }
}
