<?php

namespace Modules\Connector\Transformers;

use Illuminate\Http\Resources\Json\JsonResource;

class BusinessResource extends JsonResource
{
    /**
     * Segredos que a API nunca entrega. Os demais campos continuam: app POS e desktop podem ler.
     */
    private const SEGREDOS = [
        'senha_certificado', 'certificado', 'csc', 'csc_id', 'woocommerce_api_settings',
        'woocommerce_wh_oc_secret', 'woocommerce_wh_ou_secret', 'woocommerce_wh_od_secret', 'woocommerce_wh_or_secret',
    ];

    /** Credenciais dentro dos ajustes: mesma lista que a tela web não manda ao navegador (BusinessController). */
    private const SEGREDOS_EMAIL = ['mail_password'];

    private const SEGREDOS_SMS = ['nexmo_secret', 'twilio_token', 'header_val_1', 'header_val_2', 'header_val_3',
        'param_val_1', 'param_val_2', 'param_val_3', 'param_val_4', 'param_val_5', 'param_val_6', 'param_val_7',
        'param_val_8', 'param_val_9', 'param_val_10'];

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request
     * @return array
     */
    public function toArray($request)
    {
        $array = array_diff_key(parent::toArray($request), array_flip(self::SEGREDOS));
        foreach (['email_settings' => self::SEGREDOS_EMAIL, 'sms_settings' => self::SEGREDOS_SMS] as $ajuste => $segredos) {
            if (is_array($array[$ajuste] ?? null)) {
                $array[$ajuste] = array_diff_key($array[$ajuste], array_flip($segredos));
            }
        }
        $array['keyboard_shortcuts'] = ! empty($array['keyboard_shortcuts']) ? json_decode($array['keyboard_shortcuts'], true) : null;
        $array['custom_labels'] = ! empty($array['custom_labels']) ? json_decode($array['custom_labels'], true) : null;
        $array['pos_settings'] = ! empty($array['pos_settings']) ? json_decode($array['pos_settings'], true) : null;
        $array['logo'] = ! empty($array['logo']) ? url('uploads/business_logos/'.$array['logo']) : null;

        foreach ($array['locations'] as $key => $value) {
            $array['locations'][$key]['default_payment_accounts'] = ! empty($value['default_payment_accounts']) ? json_decode($value['default_payment_accounts'], true) : null;
        }

        return $array;
    }
}
