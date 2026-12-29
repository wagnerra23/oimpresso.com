<?php

declare(strict_types=1);

namespace Modules\Financeiro\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Resumo do dia da conferência do dinheiro no sino da equipe da plataforma (tabela `notifications`).
 * Só número de empresa e contagem: sem nome de cliente e sem valor em reais. Nunca vai a cliente,
 * nem por e-mail ou WhatsApp.
 */
class ConferenciaDoDinheiroNotification extends Notification
{
    /** @param array<int, int> $empresas número da empresa => quantidade de divergências */
    public function __construct(public readonly array $empresas) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{texto: string} */
    public function toArray(object $notifiable): array
    {
        $empresas = $this->empresas;
        arsort($empresas);
        $lista = implode(', ', array_map(
            fn (int $id, int $total) => "empresa {$id} ({$total})",
            array_keys(array_slice($empresas, 0, 10, true)),
            array_slice($empresas, 0, 10, true)
        ));
        $resto = count($empresas) - 10;

        return ['texto' => 'Conferência do dinheiro: '.array_sum($empresas).' divergência(s). '.ucfirst($lista)
            .($resto > 0 ? " e mais {$resto}" : '').'.'];
    }
}
