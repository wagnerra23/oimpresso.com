<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Evento de MDF-e ou de CT-e pedido à SEFAZ, aceito ou não (US-FISCAL-029).
 *
 * @property int $id
 * @property string $tipo
 * @property int $sequencia
 * @property bool $aceito
 * @property string|null $cstat
 * @property string|null $motivo
 * @property string|null $protocolo
 */
class NfeTransporteEvento extends Model
{
    use HasBusinessScope;

    public const CANCELAMENTO = '110111';

    public const ENCERRAMENTO = '110112';

    public const CONDUTOR = '110114';

    protected $table = 'nfe_transporte_eventos';

    protected $fillable = ['business_id', 'documento', 'documento_id', 'tipo', 'sequencia', 'aceito', 'cstat', 'motivo', 'protocolo', 'xml_path', 'created_by'];

    protected $casts = ['aceito' => 'boolean', 'sequencia' => 'integer'];
}
