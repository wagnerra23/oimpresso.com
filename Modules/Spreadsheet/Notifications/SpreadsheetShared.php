<?php

namespace Modules\Spreadsheet\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SpreadsheetShared extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    protected $spreadsheet;

    public function __construct($sheet)
    {
        $this->spreadsheet = $sheet;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['database'];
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
            'sheet_id' => $this->spreadsheet,
        ];
    }
}
