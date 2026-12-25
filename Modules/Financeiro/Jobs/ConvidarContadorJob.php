<?php

declare(strict_types=1);

namespace Modules\Financeiro\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Modules\Financeiro\Mail\ConviteDoContadorMail;

final class ConvidarContadorJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $businessId, public readonly int $contadorId)
    {
    }

    public function handle(): void
    {
        $a = DB::table('advisor_business_access as x')->join('advisors as a', 'a.id', '=', 'x.advisor_id')->where('x.business_id', $this->businessId)->where('a.id', $this->contadorId)
            ->whereNull('x.revoked_at')->whereNull('x.deleted_at')->whereNull('a.password_hash')->first(['a.id', 'a.nome', 'a.email']);
        if ($a === null) {
            return;
        }
        Mail::to($a->email)->send(new ConviteDoContadorMail((string) $a->nome, (string) DB::table('business')->where('id', $this->businessId)->value('name'),
            URL::temporarySignedRoute('advisor.senha.mostrar', now()->addHours(48), ['contador' => $a->id])));
    }
}
