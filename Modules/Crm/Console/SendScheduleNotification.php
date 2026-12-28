<?php

namespace Modules\Crm\Console;

use App\Business;
use App\Tenancy\ContextoEmpresa;
use App\User;
use App\Utils\NotificationUtil;
use App\Utils\Util;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Crm\Entities\Schedule;
use Modules\Crm\Notifications\ScheduleNotification;
use Notification;

class SendScheduleNotification extends Command
{
    /**
     * The console command name.
     *
     * @var string
     */
    protected $signature = 'pos:sendScheduleNotification';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send Schedule Notification to User And Customer if notification is allowed.';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    protected $commonUtil;

    protected $notificationUtil;

    public function __construct(Util $commonUtil, NotificationUtil $notificationUtil)
    {
        parent::__construct();
        $this->commonUtil = $commonUtil;
        $this->notificationUtil = $notificationUtil;
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        // Comando de plataforma (ADR 0453): varre os lembretes de todas as empresas de propósito.
        // O resto do laço não lê model com escopo de empresa (User/Business, filtrados à mão).
        $schedules = app(ContextoEmpresa::class)->comoPlataforma(
            'crm: lembrete de acompanhamento varre todas as empresas',
            fn () => Schedule::with('users', 'createdBy')
                ->where('allow_notification', 1)
                ->where('start_datetime', '>=', Carbon::now())
                ->get()
        );

        foreach ($schedules as $key => $schedule) {
            $current_datetime = Carbon::now();
            $start_datetime = Carbon::parse($schedule->start_datetime);

            if ($this->chegouAHoraDoLembrete($schedule, $start_datetime, $current_datetime)) {
                //get notifiable users
                $business_id = $schedule->business_id;
                $contact_id = $schedule->contact_id;
                $users = User::where('business_id', $business_id)
                            // A coluna é `crm_contact_id` (login do contato, migration do Crm de
                            // 2020-03-19). `contact_id` não existe em `users`: o erro ficava escondido
                            // porque o lembrete nunca chegava aqui (I-01).
                            ->where('crm_contact_id', $contact_id)
                            ->get();

                $notifiable_users = $users->merge($schedule->users);

                //format schedule start date time in business format
                $business = Business::find($business_id);
                $startdatetime = $this->commonUtil->format_date($start_datetime, true, $business);

                //Used for broadcast notification
                $schedule['start_datetime'] = $startdatetime;
                $schedule['broadcast_title'] = __('crm.schedule');
                $schedule['body'] = __(
                    'crm::lang.schedule_notification',
                    [
                        'created_by' => $schedule->createdBy->user_full_name,
                        'title' => $schedule->title,
                        'startdatetime' => $startdatetime,
                    ]
                );
                $schedule['link'] = '';

                //get delivery channel for notification
                $delivery_channel = ['database'];
                if (! empty($schedule->notify_via['mail'])) {
                    $delivery_channel[] = 'mail';
                }

                // SMS não é canal do lembrete (auditoria Crm 2026-12-22, I-12): o envio nunca foi
                // escrito e a tela não oferece mais a opção. Um `notify_via.sms` antigo é ignorado.
                Notification::send($notifiable_users, new ScheduleNotification($schedule, $delivery_channel));
            }
        }
    }

    /**
     * O lembrete sai no tick do cron (everyMinute) em que o relógio passa de
     * `start_datetime - notify_before`: a janela é [hora do lembrete, +1 minuto).
     *
     * Antes comparava `diffInMinutes/Hours/Days` com o inteiro `notify_before`. No Carbon 3 essas
     * funções devolvem float com sinal, o cron nunca roda no segundo 00 exato e a igualdade quase
     * nunca batia; no ramo `day` a ordem invertida dava número negativo (auditoria Crm 2026-12-22,
     * I-01). Janela de 1 minuto: um único tick casa, então o lembrete não se repete.
     */
    private function chegouAHoraDoLembrete($schedule, Carbon $inicio, Carbon $agora): bool
    {
        $antes = (int) $schedule->notify_before;
        $unidade = match ($schedule->notify_type) {
            'minute' => 'minutes',
            'hour' => 'hours',
            'day' => 'days',
            default => null,
        };
        if ($unidade === null || $antes < 0) {
            return false;
        }

        $horaDoLembrete = $inicio->copy()->sub($antes, $unidade);

        return $agora->gte($horaDoLembrete) && $agora->lt($horaDoLembrete->copy()->addMinute());
    }
}
