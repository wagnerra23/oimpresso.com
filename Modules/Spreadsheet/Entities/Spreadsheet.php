<?php

namespace Modules\Spreadsheet\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Spreadsheet extends Model
{
    // ADR 0093 — multi-tenant Tier 0: `business_id` direto em sheet_spreadsheets (auditoria Spreadsheet, lote 1.4).
    // As consultas do módulo seguem com o `where('business_id', ...)` explícito; o scope é a rede por baixo.
    use HasBusinessScope;
    use LogsActivity;

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = ['id'];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'sheet_data' => 'array',
    ];

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'sheet_spreadsheets';

    /**
     * user who created a sheet.
     */
    public function createdBy()
    {
        return $this->belongsTo(\App\User::class, 'created_by');
    }

    public function shares()
    {
        return $this->hasMany(\Modules\Spreadsheet\Entities\SpreadsheetShare::class, 'sheet_spreadsheet_id');
    }

    /**
     * Histórico no activity_log: quem fez e quando, nunca o conteúdo.
     *
     * Decisão [W] 2026-12-29 ("sim, sem conteúdo"): `sheet_data` não entra em nenhum evento, nem o
     * valor novo, nem o antigo da edição ou da exclusão. Sem `dontSubmitEmptyLogs`: uma edição que só
     * muda o conteúdo deixaria o log vazio e sumiria; ela fica registrada, com `conteudo_alterado`.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logExcept(['sheet_data'])
            ->logOnlyDirty();
    }

    /** Marca, sem o conteúdo, que o conteúdo mudou nesta edição. */
    public function tapActivity(\Spatie\Activitylog\Contracts\Activity $activity, string $eventName): void
    {
        if ($eventName === 'updated') {
            if ($activity instanceof \Illuminate\Database\Eloquent\Model) {
                $activity->setAttribute('properties', collect($activity->getAttribute('properties'))
                    ->put('conteudo_alterado', $this->wasChanged('sheet_data')));
            }
        }
    }
}
