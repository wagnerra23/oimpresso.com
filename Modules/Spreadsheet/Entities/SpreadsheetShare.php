<?php

namespace Modules\Spreadsheet\Entities;

use App\Concerns\BelongsToBusinessViaParent;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class SpreadsheetShare extends Model
{
    // ADR 0093 — sheet_spreadsheet_shares não tem `business_id`: o negócio vem da planilha (lote 1.4,
    // sem migration). O scope injeta `whereHas('spreadsheet', business_id da sessão)`.
    use BelongsToBusinessViaParent;
    use LogsActivity;

    protected string $businessParentRelation = 'spreadsheet';

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = ['id'];

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'sheet_spreadsheet_shares';

    /** Planilha dona do compartilhamento — de onde vem o negócio. */
    public function spreadsheet()
    {
        return $this->belongsTo(Spreadsheet::class, 'sheet_spreadsheet_id');
    }

    /**
     * Audit LGPD — registra mudanças via activity_log (D7.b dim v3 audit trail append-only).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * O compartilhamento não tem `business_id`: o observer do activity_log não acha o negócio pelo
     * subject e o registro ficaria fora da tela de auditoria, que filtra por empresa. O negócio vem da
     * planilha dona, que ainda existe aqui (na exclusão, os compartilhamentos saem antes da planilha).
     */
    public function tapActivity(\Spatie\Activitylog\Contracts\Activity $activity, string $eventName): void
    {
        $planilha = $this->getRelationValue('spreadsheet');
        $biz = $planilha instanceof Spreadsheet ? $planilha->getAttribute('business_id') : null;
        if (! empty($biz) && $activity instanceof Model
            && \Illuminate\Support\Facades\Schema::hasColumn('activity_log', 'business_id')) {
            $activity->setAttribute('business_id', (int) $biz);
        }
    }
}
