<?php

namespace Modules\Repair\Utils;

use App\Business;
use App\Charts\CommonChart;
use App\Util\OtelHelper;
use App\Utils\Util;
use DB;
use Illuminate\Support\Facades\Log;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Notifications\RepairStatusUpdated;
use Notification;

class RepairUtil extends Util
{
    public function replaceModuleTags($business_id, $data, $job_sheet)
    {
        // Wave 9 OTel — span hot-path: substituição de tags em template (DB read JobSheet+Business)
        return OtelHelper::spanBiz('repair.util.replace_module_tags', function () use ($business_id, $data, $job_sheet) {
            return $this->replaceModuleTagsInner($business_id, $data, $job_sheet);
        }, ['module' => 'Repair', 'biz' => (int) $business_id]);
    }

    /**
     * Lógica original preservada — chamada interna do span.
     */
    private function replaceModuleTagsInner($business_id, $data, $job_sheet)
    {
        $id = empty($job_sheet->repair_job_sheet_id) ? $job_sheet->id : $job_sheet->repair_job_sheet_id;

        $job_sheet = JobSheet::with('customer', 'technician', 'Brand',
                        'Device', 'deviceModel', 'status')
                        ->where('business_id', $business_id)
                        ->findOrFail($id);

        $business = Business::findOrFail($business_id);

        foreach ($data as $key => $value) {
            //replace customer name
            if (strpos($value, '{customer_name}') !== false) {
                $customer_name = $job_sheet->customer?->name;
                $data[$key] = str_replace('{customer_name}', $customer_name, $data[$key]);
            }

            //Replace job sheet number
            if (strpos($value, '{job_sheet_no}') !== false) {
                $job_sheet_no = $job_sheet->job_sheet_no;
                $data[$key] = str_replace('{job_sheet_no}', $job_sheet_no, $data[$key]);
            }

            //Replace status
            if (strpos($value, '{status}') !== false) {
                $data[$key] = str_replace('{status}', $job_sheet->status?->name, $data[$key]);
            }

            //Replace serial number
            if (strpos($value, '{serial_number}') !== false) {
                $serial_number = $job_sheet->serial_no;
                $data[$key] = str_replace('{serial_number}', $serial_number, $data[$key]);
            }

            //replace delivery_date
            if (strpos($value, '{delivery_date}') !== false) {
                $delivery_date = $job_sheet->delivery_date;
                if (! empty($delivery_date)) {
                    $delivery_date = $this->format_date($delivery_date, true);
                }
                $data[$key] = str_replace('{delivery_date}', $delivery_date, $data[$key]);
            }

            //replace service staff name
            if (strpos($value, '{service_staff}') !== false && ! empty($job_sheet->technician)) {
                $service_staff = $job_sheet->technician?->user_full_name;
                $data[$key] = str_replace('{service_staff}', $service_staff, $data[$key]);
            }

            //replace brand name
            if (strpos($value, '{brand}') !== false && ! empty($job_sheet->Brand)) {
                $brand = $job_sheet->Brand?->name;
                $data[$key] = str_replace('{brand}', $brand, $data[$key]);
            }

            //replace device name
            if (strpos($value, '{device}') !== false && ! empty($job_sheet->Device)) {
                $device = $job_sheet->Device?->name;
                $data[$key] = str_replace('{device}', $device, $data[$key]);
            }

            //replace device model name
            if (strpos($value, '{device_model}') !== false && ! empty($job_sheet->deviceModel)) {
                $device_model = $job_sheet->deviceModel?->name;
                $data[$key] = str_replace('{device_model}', $device_model, $data[$key]);
            }

            //Replace business_name
            if (strpos($value, '{business_name}') !== false) {
                $business_name = $business->name;
                $data[$key] = str_replace('{business_name}', $business_name, $data[$key]);
            }
        }

        return $data;
    }

    public function repairWarrantyExpiresIn($repair)
    {
        $warranty = '';
        if (! empty($repair->repair_completed_on)) {
            $repair_completed_on = \Carbon::parse($repair->repair_completed_on);

            $warranty_expires_on = $repair_completed_on;
            if ($repair->duration_type == 'months') {
                $warranty_expires_on = $warranty_expires_on->addMonths($repair->duration);
            } elseif ($repair->duration_type == 'years') {
                $warranty_expires_on = $warranty_expires_on->addYears($repair->duration);
            } elseif ($repair->duration_type == 'days') {
                $warranty_expires_on = $warranty_expires_on->addDays($repair->duration);
            }

            $warranty = $warranty_expires_on->diffForHumans();
        }

        return $warranty;
    }

    public function getRepairSettings($business_id)
    {
        $repair_settings = Business::where('id', $business_id)
                                ->value('repair_settings');

        $repair_settings = ! empty($repair_settings) ? json_decode($repair_settings, true) : [];

        return $repair_settings;
    }

    public function getJobsheetPdfSettings($business_id)
    {
        $repair_jobsheet_settings = Business::where('id', $business_id)
                                ->value('repair_jobsheet_settings');

        $repair_jobsheet_settings = ! empty($repair_jobsheet_settings) ?
        json_decode($repair_jobsheet_settings, true) : [];

        return $repair_jobsheet_settings;
    }

    public function sendRepairUpdateNotification($sms_body, $transaction)
    {
        $business_id = $transaction->business_id;
        $contact = $transaction->contact;
        $notification_data['sms_body'] = $sms_body;

        $tag_replaced_data = $this->replaceTags($business_id, $notification_data, $transaction);
        $tag_replaced_data = $this->replaceModuleTags($business_id, $tag_replaced_data, $transaction);

        $business = Business::findOrFail($business_id);
        $data['sms_settings'] = $business->sms_settings;
        $data['mobile_number'] = $contact->mobile;
        $data['sms_body'] = $tag_replaced_data['sms_body'];

        //Send sms
        if (! $this->clienteAceitaSms($contact, $business_id, 'repair_venda')) {
            return null;
        }

        if (! empty($contact->mobile) && ! empty($data['sms_body'])) {
            $response = $this->sendSms($data);

            if (! empty($response) && $response->getStatusCode() == 200) {
                $is_sent = __('repair::lang.sms_sent');
            } else {
                $is_sent = __('repair::lang.sms_not_sent');
            }

            //loging if notification sent
            activity()
            ->performedOn($transaction)
            ->withProperties($this->registroDoSms($data, $is_sent))
            ->log('is_sent_notification');

            return $response;
        } else {
            return null;
        }
    }

    public function sendJobSheetUpdateSmsNotification($sms_body, $job_sheet)
    {
        // Wave 9 OTel — span hot-path: envio SMS notificação OS
        return OtelHelper::spanBiz('repair.util.send_job_sheet_sms', function () use ($sms_body, $job_sheet) {
            return $this->sendJobSheetUpdateSmsNotificationInner($sms_body, $job_sheet);
        }, ['module' => 'Repair', 'biz' => (int) ($job_sheet->business_id ?? 0)]);
    }

    /**
     * Lógica original preservada — chamada interna do span.
     */
    private function sendJobSheetUpdateSmsNotificationInner($sms_body, $job_sheet)
    {
        $business_id = $job_sheet->business_id;
        $customer = $job_sheet->customer;
        $notification_data['sms_body'] = $sms_body;

        //replace tag from template
        $tag_replaced_data = $this->replaceModuleTags($business_id, $notification_data, $job_sheet);

        $business = Business::findOrFail($business_id);
        $data['sms_settings'] = $business->sms_settings;
        $data['mobile_number'] = $customer->mobile;
        $data['sms_body'] = $tag_replaced_data['sms_body'];

        //Send sms
        if (! $this->clienteAceitaSms($customer, $business_id, 'repair_os')) {
            return null;
        }

        if (! empty($data['sms_settings']) && ! empty($customer->mobile) && ! empty($data['sms_body'])) {
            $response = $this->sendSms($data);
            if (! empty($response) && $response->getStatusCode() == 200) {
                $is_sent = __('repair::lang.sms_sent');
            } else {
                $is_sent = __('repair::lang.sms_not_sent');
            }

            //loging if notification sent
            activity()
            ->performedOn($job_sheet)
            ->withProperties($this->registroDoSms($data, $is_sent))
            ->log('is_sent_notification');

            return $response;
        } else {
            return null;
        }
    }

    public function sendJobSheetUpdateEmailNotification($notification_data, $job_sheet)
    {
        // Wave 9 OTel — span hot-path: envio email notificação OS
        return OtelHelper::spanBiz('repair.util.send_job_sheet_email', function () use ($notification_data, $job_sheet) {
            $business_id = $job_sheet->business_id;
            $customer = $job_sheet->customer;

            // replace tag from template
            $tag_replaced_data = $this->replaceModuleTags($business_id, $notification_data, $job_sheet);

            if (empty($customer?->email)) {
                return;
            }

            if (! $customer->canReceiveEmailNotification()) {
                $this->registrarOptOut('email', $business_id, $customer);

                return;
            }

            $customer->notify(new RepairStatusUpdated($tag_replaced_data));
        }, ['module' => 'Repair', 'biz' => (int) ($job_sheet->business_id ?? 0)]);
    }

    /**
     * LGPD — o cliente aceita SMS?
     *
     * O `Contact` não tem consentimento próprio de SMS: tem `whatsapp_consent` e
     * `email_consent` (migration 2026_05_12_060001). O SMS vai para o MESMO celular que o
     * WhatsApp, então segue o consentimento do celular, `canReceiveWhatsappNotification()`:
     * NULL ou TRUE permitem (legado sem resposta), só FALSE bloqueia. Coluna `sms_consent`
     * própria é schema novo e fica para decisão [W].
     */
    private function clienteAceitaSms($contact, $business_id, string $origem): bool
    {
        if ($contact === null || $contact->canReceiveWhatsappNotification()) {
            return true;
        }

        $this->registrarOptOut('sms', $business_id, $contact, $origem);

        return false;
    }

    /** Log do bloqueio sem PII: só ids e o canal. */
    private function registrarOptOut(string $canal, $business_id, $contact, string $origem = 'repair_os'): void
    {
        Log::info('repair.notificacao.opt_out', [
            'canal' => $canal,
            'origem' => $origem,
            'business_id' => (int) $business_id,
            'contact_id' => (int) ($contact->id ?? 0),
        ]);
    }

    /**
     * O que vai para o `activity_log` de um SMS enviado.
     *
     * Sem o texto (leva nome do cliente e nº da OS) e com o celular mascarado: fica só o
     * final do número, o tamanho da mensagem e se o provedor aceitou.
     */
    private function registroDoSms(array $data, $is_sent): array
    {
        return [
            'mobile_number' => self::mascararCelular((string) ($data['mobile_number'] ?? '')),
            'sms_chars' => mb_strlen((string) ($data['sms_body'] ?? '')),
            'sent' => $is_sent,
        ];
    }

    /** `(48) 99999-1234` vira `****1234`. Com até 4 dígitos, tudo mascarado. */
    public static function mascararCelular(string $celular): string
    {
        $digitos = preg_replace('/[^0-9]/', '', $celular) ?? '';
        if (strlen($digitos) <= 4) {
            return str_repeat('*', strlen($digitos));
        }

        return '****'.substr($digitos, -4);
    }

    public function getRepairStatusTemplateTags()
    {
        return  [
            'tags' => ['{customer_name}', '{job_sheet_no}', '{status}', '{serial_number}', '{delivery_date}', '{service_staff}', '{brand}', '{device}', '{device_model}', '{business_name}'],
            'help_text' => __('lang_v1.available_tags'),
        ];
    }

    public function getRepairByStatus($business_id)
    {
        // Wave 9 OTel — span hot-path: agregação dashboard por status
        return OtelHelper::spanBiz('repair.util.get_repair_by_status', function () use ($business_id) {
            $job_sheets_by_status = JobSheet::join(
                        'repair_statuses as rs',
                        'repair_job_sheets.status_id',
                        '=',
                        'rs.id'
                    )
                    ->where('repair_job_sheets.business_id', $business_id)
                    ->select(
                        DB::raw('COUNT(repair_job_sheets.id) as total_job_sheets'),
                        'rs.name as status_name',
                        'rs.color',
                        'rs.sort_order'
                    )
                    ->groupBy('rs.id')
                    ->orderBy('sort_order', 'asc')
                    ->get();

            return $job_sheets_by_status;
        }, ['module' => 'Repair', 'biz' => (int) $business_id]);
    }

    public function getRepairByServiceStaff($business_id)
    {
        // Wave 9 OTel — span hot-path: agregação dashboard por técnico
        return OtelHelper::spanBiz('repair.util.get_repair_by_service_staff', function () use ($business_id) {
            $job_sheets_by_service_staff = JobSheet::leftJoin(
                            'users', 'repair_job_sheets.service_staff',
                             '=',
                             'users.id'
                            )
                            ->where('repair_job_sheets.business_id', $business_id)
                            ->whereNotNull('repair_job_sheets.service_staff')
                            ->select(DB::raw("CONCAT(COALESCE(surname, ''),' ',COALESCE(first_name, ''),' ',COALESCE(last_name,'')) as service_staff"),
                                DB::raw('COUNT(repair_job_sheets.id) as total_job_sheets')
                            )
                            ->groupBy('repair_job_sheets.service_staff')
                            ->get();

            return $job_sheets_by_service_staff;
        }, ['module' => 'Repair', 'biz' => (int) $business_id]);
    }

    public function getTrendingRepairBrands($business_id)
    {
        // Wave 9 OTel — span hot-path: trending dashboard brands
        return OtelHelper::spanBiz('repair.util.get_trending_brands', function () use ($business_id) {
            $job_sheets = JobSheet::leftJoin('brands',
                                'repair_job_sheets.brand_id',
                                '=',
                                'brands.id')
                                ->where('repair_job_sheets.business_id', $business_id)
                                ->whereNotNull('repair_job_sheets.brand_id')
                                ->select('brands.name as brand',
                                    DB::raw('COUNT(repair_job_sheets.id) as job_sheets_brands')
                                )
                                ->limit(5)
                                ->groupBy('brands.id')
                                ->orderBy('job_sheets_brands', 'desc')
                                ->get();

            $labels = [];
            $values = [];
            foreach ($job_sheets as $key => $job_sheet) {
                $labels[] = $job_sheet['brand'];
                $values[] = $job_sheet['job_sheets_brands'];
            }

            $chart = new CommonChart;
            $chart->labels($labels)
                ->options($this->__chartOptions(__('repair::lang.total_unit_repaired')))
                ->dataset(__('repair::lang.total_unit_repaired'), 'column', $values);

            return $chart;
        }, ['module' => 'Repair', 'biz' => (int) $business_id]);
    }

    private function __chartOptions($title)
    {
        return [
            'yAxis' => [
                'title' => [
                    'text' => $title,
                ],
            ],
            'legend' => [
                'align' => 'right',
                'verticalAlign' => 'top',
                'floating' => true,
                'layout' => 'vertical',
            ],
        ];
    }

    public function getTrendingDevices($business_id)
    {
        // Wave 9 OTel — span hot-path: trending dashboard devices
        return OtelHelper::spanBiz('repair.util.get_trending_devices', function () use ($business_id) {
            $job_sheets = JobSheet::leftJoin('categories as CAT',
                                'repair_job_sheets.device_id',
                                '=',
                                'CAT.id')
                                ->where('repair_job_sheets.business_id', $business_id)
                                ->whereNotNull('repair_job_sheets.device_id')
                                ->select('CAT.name as device',
                                    DB::raw('COUNT(repair_job_sheets.id) as job_sheet_devices')
                                )
                                ->limit(5)
                                ->groupBy('CAT.id')
                                ->orderBy('job_sheet_devices', 'desc')
                                ->get();

            $labels = [];
            $values = [];
            foreach ($job_sheets as $key => $job_sheet) {
                $labels[] = $job_sheet['device'];
                $values[] = $job_sheet['job_sheet_devices'];
            }

            $chart = new CommonChart;
            $chart->labels($labels)
                ->options($this->__chartOptions(__('repair::lang.total_unit_repaired')))
                ->dataset(__('repair::lang.total_unit_repaired'), 'column', $values);

            return $chart;
        }, ['module' => 'Repair', 'biz' => (int) $business_id]);
    }

    public function getTrendingDeviceModels($business_id)
    {
        // Wave 9 OTel — span hot-path: trending dashboard device models
        return OtelHelper::spanBiz('repair.util.get_trending_device_models', function () use ($business_id) {
            $job_sheets = JobSheet::leftJoin('repair_device_models as RDM',
                                'repair_job_sheets.device_model_id',
                                '=',
                                'RDM.id')
                                ->leftJoin('brands', 'RDM.brand_id',
                                '=', 'brands.id')
                                ->leftJoin('categories as CAT',
                                'RDM.device_id',
                                '=',
                                'CAT.id')
                                ->where('repair_job_sheets.business_id', $business_id)
                                ->whereNotNull('repair_job_sheets.device_model_id')
                                ->select('RDM.name as device_model', 'brands.name as brand',
                                    DB::raw('COUNT(repair_job_sheets.id) as job_sheet_models'),
                                    'CAT.name as device'
                                )
                                ->limit(5)
                                ->groupBy('RDM.id')
                                ->orderBy('job_sheet_models', 'desc')
                                ->get();

            $labels = [];
            $values = [];
            foreach ($job_sheets as $key => $job_sheet) {
                $label = $job_sheet['device_model'];
                $brand = $job_sheet['brand'];
                $device = $job_sheet['device'];
                if (! empty($brand) && ! empty($device)) {
                    $label = $job_sheet['device_model'].' ('.$brand.' / '.$device.')';
                } elseif (! empty($brand)) {
                    $label = $job_sheet['device_model'].' ('.$brand.')';
                } elseif (! empty($device)) {
                    $label = $job_sheet['device_model'].' ('.$device.')';
                }
                $labels[] = $label;
                $values[] = $job_sheet['job_sheet_models'];
            }

            $chart = new CommonChart;
            $chart->labels($labels)
                ->options($this->__chartOptions(__('repair::lang.total_unit_repaired')))
                ->dataset(__('repair::lang.total_unit_repaired'), 'column', $values);

            return $chart;
        }, ['module' => 'Repair', 'biz' => (int) $business_id]);
    }
}
