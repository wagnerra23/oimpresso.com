<?php

declare(strict_types=1);

namespace Modules\Financeiro\Jobs;

use App\Contact;
use App\Contracts\Atendimento\AvisaClienteCobrancaWhatsapp;
use App\Contracts\Crm\AgendaDeTarefas;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Mail\LembreteCobrancaMail;
use Modules\Financeiro\Services\MeioDePagarDoTitulo;
use Modules\Financeiro\Services\ReguaCobrancaConfig;

/**
 * Régua de cobrança do título vencido — US-FIN-071 · UC-FLX-29.
 *
 * Para UM business (Tier 0, ADR 0093 — `$businessId` no constructor; job não tem session):
 *  1. régua desligada (default) → não faz nada;
 *  2. pega os títulos a receber em aberto/parcial cujo vencimento caiu EXATAMENTE há D dias,
 *     para cada D da régua (padrão 1/5/15). D+2 não é etapa → nada. Com `dias_antes`
 *     (US-FIN-033, vazio por padrão) também os que vencem EXATAMENTE daqui a D dias — fase
 *     `antes`, só aviso: não cria tarefa;
 *  3. por (título, fase, etapa, canal) grava uma linha em `fin_titulo_lembretes` — o UNIQUE garante
 *     um envio só por canal, mesmo rodando duas vezes no dia;
 *  4. envia e-mail se `Contact::canReceiveEmailNotification()`; opt-out / sem e-mail / sem
 *     contato ficam como `nao_enviado` com o motivo (LGPD — proibicoes.md §FSM);
 *  5. com `whatsapp` ligado na régua (US-FIN-033 · US-RB-059, desligado por padrão) também avisa
 *     por WhatsApp, pelo contrato `AvisaClienteCobrancaWhatsapp` (canal "atende cobrança"; opt-out,
 *     celular e canal conferidos por quem implementa). A preferência do cliente
 *     (`contacts.canal_cobranca`: whatsapp | email | ambos; NULL = ambos) escolhe os canais. Quem
 *     prefere só WhatsApp e não recebeu por ele recebe o e-mail, com motivo `fallback_whatsapp`
 *     (US-RB-061); quem prefere WhatsApp numa empresa sem WhatsApp na régua recebe o e-mail;
 *  6. na última etapa cria tarefa pelo contrato `App\Contracts\Crm\AgendaDeTarefas` (o Crm grava
 *     o follow-up) para o vendedor da venda de origem; sem vendedor, para o dono do business.
 *     Uma tarefa por etapa, não por canal.
 *
 * Fora desta entrega (follow-up no SPEC): estado "em cobrança" no título, tela de configuração
 * com permissão.
 */
class ReguaCobrancaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $businessId,
        public readonly ?string $hoje = null,
    ) {}

    public function handle(ReguaCobrancaConfig $configs): void
    {
        $config = $configs->de($this->businessId);
        if (! $config['ativo'] || ! Schema::hasTable('fin_titulo_lembretes')) {
            return;
        }

        $hoje = Carbon::parse($this->hoje ?? now()->toDateString())->startOfDay();
        $ultima = max($config['dias']);
        $etapaPorData = [];
        foreach ($config['dias'] as $d) {
            $etapaPorData[$hoje->copy()->subDays($d)->toDateString()] = ['apos', $d];
        }
        if (Schema::hasColumn('fin_titulo_lembretes', 'fase')) {
            foreach ($config['dias_antes'] as $d) {
                $etapaPorData[$hoje->copy()->addDays($d)->toDateString()] = ['antes', $d];
            }
        }

        $titulos = DB::table('fin_titulos')
            ->where('business_id', $this->businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->where('valor_aberto', '>', 0)
            ->whereNull('deleted_at')
            ->whereIn('vencimento', array_keys($etapaPorData))
            ->get(['id', 'numero', 'cliente_id', 'vencimento', 'valor_aberto', 'origem', 'origem_id']);

        foreach ($titulos as $titulo) {
            [$fase, $etapa] = $etapaPorData[Carbon::parse($titulo->vencimento)->toDateString()];
            $this->processar($titulo, $fase, $etapa, $fase === 'apos' && $etapa === $ultima, $config['whatsapp']);
        }
    }

    private function processar(object $titulo, string $fase, int $etapa, bool $ultima, bool $whatsappLigado): void
    {
        $temFase = Schema::hasColumn('fin_titulo_lembretes', 'fase');
        $jaHavia = DB::table('fin_titulo_lembretes')
            ->where('business_id', $this->businessId)
            ->where('titulo_id', $titulo->id)
            ->where('etapa_dias', $etapa)
            ->when($temFase, fn ($q) => $q->where('fase', $fase))
            ->exists();

        $contato = $titulo->cliente_id
            ? Contact::withoutGlobalScopes() // SUPERADMIN: job sem session; business_id explícito abaixo
                ->where('business_id', $this->businessId)
                ->find($titulo->cliente_id)
            : null;

        $corpo = $contato !== null ? $this->corpo($titulo, $fase, $contato) : '';
        $tarefaFeita = $jaHavia;
        $whatsappFalhou = false;

        foreach ($this->canais($contato, $whatsappLigado) as $canal) {
            $soSeFalhar = $canal === 'email_se_whatsapp_falhar';
            $canal = $soSeFalhar ? 'email' : $canal;
            if ($soSeFalhar && ! $whatsappFalhou) {
                continue;
            }

            $linha = [
                'business_id' => $this->businessId,
                'titulo_id' => $titulo->id,
                'etapa_dias' => $etapa,
                'canal' => $canal,
                'status' => 'nao_enviado',
                'motivo' => 'pendente',
                'created_at' => now(),
                'updated_at' => now(),
            ];
            if ($fase === 'antes') {
                $linha['fase'] = 'antes'; // `apos` é o default da coluna (e o único valor antes dela existir)
            }
            if (DB::table('fin_titulo_lembretes')->insertOrIgnore($linha) === 0) {
                continue; // já processado nesta etapa e canal — idempotência
            }

            [$status, $motivo] = $canal === 'whatsapp'
                ? $this->enviarWhatsapp($contato, $corpo)
                : $this->enviarEmail($titulo, $fase, $etapa, $contato, $corpo);
            if ($canal === 'whatsapp') {
                $whatsappFalhou = $status !== 'enviado';
            } elseif ($soSeFalhar && $status === 'enviado') {
                $motivo = 'fallback_whatsapp';
            }

            $tarefa = null;
            if ($ultima && ! $tarefaFeita) {
                $tarefa = $this->criarTarefa($titulo, $etapa, $contato);
                $tarefaFeita = true;
            }

            DB::table('fin_titulo_lembretes')
                ->where('business_id', $this->businessId)
                ->where('titulo_id', $titulo->id)
                ->where('etapa_dias', $etapa)
                ->where('canal', $canal)
                ->when($temFase, fn ($q) => $q->where('fase', $fase))
                ->update([
                    'status' => $status,
                    'motivo' => $motivo,
                    'enviado_em' => $status === 'enviado' ? now() : null,
                    'tarefa_id' => $tarefa,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Canais do lembrete, na ordem de envio. `email_se_whatsapp_falhar` = o e-mail de reserva de quem
     * prefere só WhatsApp. Sem contato, só o e-mail (que registra `sem_contato`).
     *
     * @return list<string>
     */
    private function canais(?Contact $contato, bool $whatsappLigado): array
    {
        $preferencia = $contato !== null && Schema::hasColumn('contacts', 'canal_cobranca')
            ? (string) ($contato->canal_cobranca ?? '')
            : '';

        if (! $whatsappLigado || $contato === null || $preferencia === 'email') {
            return ['email'];
        }

        return $preferencia === 'whatsapp' ? ['whatsapp', 'email_se_whatsapp_falhar'] : ['email', 'whatsapp'];
    }

    private function corpo(object $titulo, string $fase, Contact $contato): string
    {
        $vencimento = Carbon::parse($titulo->vencimento)->format('d/m/Y');
        $corpo = $fase === 'antes'
            ? "Olá, {$contato->name}.\n\nO título {$titulo->numero} vence em {$vencimento}. "
                .'Se já pagou, desconsidere esta mensagem.'
            : "Olá, {$contato->name}.\n\nO título {$titulo->numero}, vencido em {$vencimento}, "
                .'segue em aberto. Se já pagou, desconsidere esta mensagem.';
        $meioDePagar = app(MeioDePagarDoTitulo::class);

        return $corpo.$meioDePagar->paragrafo($meioDePagar->de($this->businessId, $titulo));
    }

    /** @return array{0: string, 1: ?string} */
    private function enviarWhatsapp(?Contact $contato, string $corpo): array
    {
        if ($contato === null) {
            return ['nao_enviado', 'sem_contato'];
        }
        if (! app()->bound(AvisaClienteCobrancaWhatsapp::class)) {
            return ['nao_enviado', 'sem_whatsapp'];
        }

        try {
            $r = app(AvisaClienteCobrancaWhatsapp::class)->avisarCobranca($this->businessId, (int) $contato->id, $corpo);
        } catch (\Throwable $e) {
            Log::error('[financeiro.regua_cobranca] falha no WhatsApp', [
                'business_id' => $this->businessId, 'contact_id' => $contato->id, 'error' => $e->getMessage(),
            ]);

            return ['nao_enviado', 'falha_envio'];
        }

        return $r['enviado'] ? ['enviado', null] : ['nao_enviado', (string) ($r['motivo'] ?? 'falha_envio')];
    }

    /** @return array{0: string, 1: ?string} */
    private function enviarEmail(object $titulo, string $fase, int $etapa, ?Contact $contato, string $corpo): array
    {
        if ($contato === null) {
            return ['nao_enviado', 'sem_contato'];
        }
        if (! $contato->canReceiveEmailNotification()) {
            return ['nao_enviado', 'opt_out_email'];
        }
        $email = trim((string) $contato->email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['nao_enviado', 'sem_email'];
        }

        try {
            Mail::to($email)->send(new LembreteCobrancaMail($this->businessId, (int) $titulo->id, $etapa, $corpo, $fase));
        } catch (\Throwable $e) {
            Log::error('[financeiro.regua_cobranca] falha no e-mail', [
                'business_id' => $this->businessId, 'titulo_id' => $titulo->id, 'error' => $e->getMessage(),
            ]);

            return ['nao_enviado', 'falha_envio'];
        }

        return ['enviado', null];
    }

    private function criarTarefa(object $titulo, int $etapa, ?Contact $contato): ?int
    {
        // A tarefa é do Crm (dono de crm_schedules): só pelo contrato do núcleo. Sem o módulo
        // ligado, não há agenda — o lembrete segue registrado, sem tarefa.
        if (! app()->bound(AgendaDeTarefas::class)) {
            return null;
        }
        $responsavel = $this->vendedor($titulo)
            ?? (int) DB::table('business')->where('id', $this->businessId)->value('owner_id');
        if (! $responsavel) {
            return null;
        }

        return app(AgendaDeTarefas::class)->criarTarefa(
            $this->businessId,
            $responsavel,
            "Cobrar título {$titulo->numero} — vencido há {$etapa} dias",
            'Régua de cobrança (US-FIN-071): última etapa sem pagamento.',
            $contato?->id,
            $titulo->origem === 'venda' && $titulo->origem_id ? (int) $titulo->origem_id : null,
            now(),
        );
    }

    /** Vendedor da venda de origem: comissionado, senão quem lançou a venda. */
    private function vendedor(object $titulo): ?int
    {
        if ($titulo->origem !== 'venda' || ! $titulo->origem_id) {
            return null;
        }
        $venda = DB::table('transactions')
            ->where('business_id', $this->businessId)
            ->where('id', $titulo->origem_id)
            ->first(['commission_agent', 'created_by']);

        $id = (int) ($venda->commission_agent ?? 0) ?: (int) ($venda->created_by ?? 0);

        return $id ?: null;
    }
}
