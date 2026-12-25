<?php

namespace Modules\Cms\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\Cms\Entities\Concerns\RegistraCamposAlterados;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class CmsSiteDetail extends Model
{
    use LogsActivity;
    use RegistraCamposAlterados;

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = ['id'];

    protected $appends = ['logo_url', 'logo_path'];

    /**
     * Auditoria LGPD D7.b — registra mudanças em settings do site
     * (`notifiable_email`, `contact_us`, `mail_us`, `follow_us`) que são
     * configurações sensíveis com PII de admin/business.
     *
     * Audit trail append-only via spatie/laravel-activitylog (LGPD Art. 37/38).
     *
     * @see memory/requisitos/Cms/PII-REDACTION.md
     */
    public function getActivitylogOptions(): LogOptions
    {
        // `site_value` guarda e-mail e telefone: entra só pelo nome do campo.
        return LogOptions::defaults()
            ->logOnly(['site_key'])
            ->logOnlyDirty();
    }

    /**
     * Get display link for the media
     */
    public function getLogoUrlAttribute()
    {
        $url = null;
        $logo = CmsSiteDetail::getValue('logo');
        if (! empty($logo)) {
            $url = asset('/uploads/cms/'.rawurlencode($logo));
        }

        return $url;
    }

    /**
     * Get the feature image path.
     *
     * @return string
     */
    public function getLogoPathAttribute()
    {
        $logo_path = null;
        $logo = CmsSiteDetail::getValue('logo');
        if (! empty($logo)) {
            $logo_path = public_path('uploads').'/cms/'.$logo;
        }

        return $logo_path;
    }

    public static function createOrUpdateSiteDetails($site_details)
    {
        foreach ($site_details as $key => $site_detail) {
            CmsSiteDetail::updateOrCreate(['site_key' => $key], ['site_value' => json_encode($site_detail)]);
        }
    }

    /**
     * Return the value of the key
     *
     * @param $key string
     * @return mixed
     */
    public static function getValue($key, $jsonDecode = true)
    {
        $row = CmsSiteDetail::where('site_key', $key)
                ->first();

        if (! $jsonDecode) {
            return $row;
        }

        if (isset($row->site_value) && ! empty($row->site_value)) {
            return json_decode($row->site_value, true);
        }

        return null;
    }

    public static function getSiteDetails()
    {
        $site_details = CmsSiteDetail::pluck('site_value', 'site_key')->toArray();

        $details = [];
        if (! empty($site_details)) {
            foreach ($site_details as $site_key => $site_value) {
                $details[$site_key] = json_decode($site_value, true);
            }
        }

        return $details;
    }
}
