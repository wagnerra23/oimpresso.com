<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Um dia do diário da pessoa (np_diario · US-ASSOC-039). Um por paciente e dia (UNIQUE no banco):
 * mandar de novo no mesmo dia troca a linha. Escopo por empresa (ADR 0093). É dado de saúde da pessoa:
 * a associação nunca lê; um profissional só com a permissão "Diário e remédios" ligada.
 *
 * @property int $id
 * @property int $business_id
 * @property int $paciente_id
 * @property \Illuminate\Support\Carbon $data
 * @property ?int $dor
 * @property bool $crise
 * @property ?array<string, string> $respostas
 * @property ?string $client_key
 */
class DiarioDoDia extends Model
{
    use HasBusinessScope;

    protected $table = 'np_diario';

    protected $fillable = ['business_id', 'paciente_id', 'data', 'dor', 'crise', 'respostas', 'client_key'];

    protected $casts = [
        'data' => 'date:Y-m-d',
        'dor' => 'integer',
        'crise' => 'boolean',
        'respostas' => 'array',
    ];
}
