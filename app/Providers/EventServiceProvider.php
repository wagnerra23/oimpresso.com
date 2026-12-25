<?php

namespace App\Providers;

use App\Console\Scheduling\RegistroDaAgenda;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array
     */
    protected $listen = [
        // 'App\Events\Event' => [
        //     'App\Listeners\EventListener',
        // ],
        \Spatie\Backup\Events\BackupHasFailed::class => [\App\Listeners\AvisaFalhaDaCopia::class],
        \Spatie\Backup\Events\UnhealthyBackupWasFound::class => [\App\Listeners\AvisaFalhaDaCopia::class],
        \App\Events\TransactionPaymentAdded::class => [
            \App\Listeners\AddAccountTransaction::class,
        ],

        \App\Events\TransactionPaymentUpdated::class => [
            \App\Listeners\UpdateAccountTransaction::class,
        ],

        \App\Events\TransactionPaymentDeleted::class => [
            \App\Listeners\DeleteAccountTransaction::class,
            \App\Listeners\SoltarPixDoCaixa::class,
        ],

        // UC-VLOJ-660: a nota em rascunho acompanha a transferência entre CNPJs (chave `transferencia_com_nota`).
        \App\Events\StockTransferCreatedOrModified::class => [
            \App\Listeners\AcompanharNotaDaTransferencia::class,
        ],

        // Histórico de entradas da empresa.
        \Illuminate\Auth\Events\Failed::class => [\App\Services\Acesso\HistoricoDeEntradas::class.'@aoFalhar'],
        \Illuminate\Auth\Events\Lockout::class => [\App\Services\Acesso\HistoricoDeEntradas::class.'@aoTravar'],

        // Agendador: anota o que começou e recupera a rotina que perdeu o minuto.
        \Illuminate\Console\Events\ScheduledTaskStarting::class => [RegistroDaAgenda::class.'@iniciou'],
        \Illuminate\Console\Events\ScheduledTaskFinished::class => [RegistroDaAgenda::class.'@terminou'],
        \Illuminate\Console\Events\ScheduledTaskFailed::class => [RegistroDaAgenda::class.'@falhou'],
        \Illuminate\Console\Events\ScheduledTaskSkipped::class => [RegistroDaAgenda::class.'@pulou'],
        \Illuminate\Console\Events\CommandFinished::class => [RegistroDaAgenda::class.'@comandoTerminou'],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        // Devolução V3.2, onda 7: a NF-e de devolução de compra autorizada tira a mercadoria do estoque.
        if (class_exists(\Modules\NfeBrasil\Events\NFeAutorizada::class)) {
            Event::listen(\Modules\NfeBrasil\Events\NFeAutorizada::class, \App\Listeners\ExpedirDevolucaoCompraNaAutorizacao::class);
        }
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     *
     * @return bool
     */
    public function shouldDiscoverEvents()
    {
        return false;
    }
}
