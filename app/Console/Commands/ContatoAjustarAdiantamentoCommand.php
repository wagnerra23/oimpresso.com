<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contact;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Ajusta o saldo de Adiantamento (`contacts.balance`) de UM cliente, com prévia e trava.
 *
 * Existe porque o sistema não tem tela nem comando para BAIXAR esse saldo, e saldo errado
 * em produção não se corrige com UPDATE à mão (proibicoes.md, "Mexeu, REGISTRA").
 * Origem: cancelar uma devolução com vale-troca somava o vale de novo no saldo (corrigido no
 * PR #11967); o cliente afetado ficou com crédito a mais.
 *
 * Regra mestre de valor (proibicoes.md):
 * - sem --aplicar só mostra o antes→depois, não grava nada;
 * - com --aplicar só grava se o saldo de agora for EXATAMENTE o --atual informado (quem
 *   aprovou viu esse número; se mudou, alguém vendeu ou pagou no meio e é preciso rever);
 * - grava o motivo, o antes e o depois no histórico do contato (activity_log).
 *
 * Tier 0 (ADR 0093): o contato é lido e gravado só dentro do --empresa informado.
 *
 * Exemplo:
 *   php artisan contato:ajustar-adiantamento --empresa=98 --contato=123 --atual=60.00 \
 *     --novo=20.00 --motivo="vale-troca somado de novo ao cancelar devolução (PR #11967)"
 */
class ContatoAjustarAdiantamentoCommand extends Command
{
    protected $signature = 'contato:ajustar-adiantamento
        {--empresa= : business_id do cliente}
        {--contato= : id do contato (contacts.id, não o código)}
        {--atual= : saldo de Adiantamento que deve estar gravado agora}
        {--novo= : saldo de Adiantamento correto}
        {--motivo= : por que o saldo está sendo ajustado}
        {--aplicar : grava; sem esta opção só mostra a prévia}';

    protected $description = 'Ajusta o saldo de Adiantamento de um cliente, com prévia e trava no valor atual';

    public function handle(): int
    {
        $empresa = (int) $this->option('empresa');
        $contatoId = (int) $this->option('contato');
        $atual = $this->decimal($this->option('atual'));
        $novo = $this->decimal($this->option('novo'));
        $motivo = trim((string) $this->option('motivo'));

        if ($empresa <= 0 || $contatoId <= 0 || $atual === null || $novo === null || $motivo === '') {
            $this->error('Informe --empresa, --contato, --atual, --novo (ex.: 385.80) e --motivo.');

            return self::INVALID;
        }

        return DB::transaction(function () use ($empresa, $contatoId, $atual, $novo, $motivo) {
            $contato = DB::table('contacts')
                ->where('business_id', $empresa)->where('id', $contatoId)
                ->lockForUpdate()->first(['id', 'name', 'contact_id', 'balance']);
            if ($contato === null) {
                $this->error("Contato {$contatoId} não encontrado na empresa {$empresa}.");

                return self::FAILURE;
            }

            $gravado = number_format((float) $contato->balance, 2, '.', '');
            $diferenca = number_format((float) $novo - (float) $gravado, 2, '.', '');
            $this->table(
                ['Cliente', 'Código', 'Saldo agora', 'Saldo novo', 'Diferença'],
                [[$contato->name, (string) $contato->contact_id, $gravado, $novo, $diferenca]],
            );

            if ($gravado !== $atual) {
                $this->error("O saldo gravado ({$gravado}) não é o --atual informado ({$atual}). Nada foi alterado: confira o saldo e refaça a prévia.");

                return self::FAILURE;
            }

            if (! $this->option('aplicar')) {
                $this->info('Prévia: nada foi gravado. Repita com --aplicar para gravar.');

                return self::SUCCESS;
            }

            DB::table('contacts')->where('business_id', $empresa)->where('id', $contatoId)
                ->update(['balance' => $novo, 'updated_at' => now()]);

            activity('crm.contact')
                ->performedOn(Contact::query()->where('business_id', $empresa)->findOrFail($contatoId))
                ->withProperties(['campo' => 'balance', 'antes' => $gravado, 'depois' => $novo, 'motivo' => $motivo])
                ->log('ajuste_saldo_adiantamento');

            $this->info("Saldo de Adiantamento ajustado de {$gravado} para {$novo}.");

            return self::SUCCESS;
        });
    }

    /** Aceita "385.80" ou "385,80"; devolve com 2 casas e ponto, ou null se não for número. */
    private function decimal(mixed $valor): ?string
    {
        $texto = str_replace(',', '.', trim((string) $valor));
        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $texto)) {
            return null;
        }

        return number_format((float) $texto, 2, '.', '');
    }
}
