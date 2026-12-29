<?php

namespace Modules\Crm\Notifications;

use App\System;
use App\Utils\NotificationUtil;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SendCampaignNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public $campaign;

    public $business;

    public function __construct($campaign, $business)
    {
        $this->campaign = $campaign;
        $this->business = $business;

        $this->usarContaDaEmpresa();
    }

    /**
     * A campanha sai pela conta de e-mail da empresa, como a proposta. Sem conta própria, ou quando a
     * empresa escolheu a do sistema, continua saindo pela do sistema.
     */
    private function usarContaDaEmpresa(): void
    {
        $conta = (array) ($this->business->email_settings ?? []);
        $escolheuSistema = ! empty($conta['use_superadmin_settings']) && System::getProperty('allow_email_settings_to_businesses');

        if (empty($conta['mail_host']) || $escolheuSistema) {
            return;
        }

        (new NotificationUtil)->configureEmail(['email_settings' => $conta + [
            'mail_port' => 465,
            'mail_username' => null,
            'mail_password' => null,
            'mail_encryption' => null,
            'mail_from_address' => config('mail.from.address'),
            'mail_from_name' => $this->business->name,
        ]], false);
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
        $subject = preg_replace(['/{contact_name}/', '/{campaign_name}/', '/{business_name}/'], [$notifiable->name, $this->campaign->name, $this->business->name], $this->campaign->subject);

        $body = preg_replace(['/{contact_name}/', '/{campaign_name}/', '/{business_name}/'], [$notifiable->name, $this->campaign->name, $this->business->name], $this->campaign->email_body);

        return (new MailMessage)
            ->subject($subject)
            ->view(
                'emails.plain_html',
                ['content' => $body]
            );
    }

    /**
     * Get the array representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function toArray($notifiable)
    {
        return [
            //
        ];
    }
}
