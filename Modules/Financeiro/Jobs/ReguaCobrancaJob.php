<?php

declare(strict_types=1);

namespace Modules\Financeiro\Jobs;

use App\Contact;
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
 *  3. por (título, fase, etapa) grava uma linha em `fin_titulo_lembretes` — o UNIQUE garante um
 *     envio só, mesmo rodando duas vezes no dia;
 *  4. envia e-mail se `Contact::canReceiveEmailNotification()`; opt-out / sem e-mail / sem
 *     contato ficam como `nao_enviado` com o motivo (LGPD — proibicoes.md §FSM);
 *  5. na última etapa cria tarefa pelo contrato `App\Contracts\Crm\AgendaDeTarefas` (o Crm grava
 *     o follow-up) para o vendedor da venda de origem; sem vendedor, para o dono do business.
 *
 * Fora desta entrega (follow-up no SPEC): WhatsApp, estado "em cobrança" no título, tela de
 * configuração com permissão.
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
            // P-259: parcela migrada marcada para revisão do dono não é cobrada até ele decidir.
            ->when(Schema::hasColumn('fin_titulos', 'revisar_migrado_at'), fn ($q) => $q->where(
                fn ($w) => $w->whereNull('revisar_migrado_at')->orWhereNotNull('revisar_decidido_at')
            ))
            ->get(['id', 'numero', 'cliente_id', 'vencimento', 'valor_aberto', 'origem', 'origem_id']);

        foreach ($titulos as $titulo) {
            [$fase, $etapa] = $etapaPorData[Carbon::parse($titulo->vencimento)->toDateString()];
            $this->processar($titulo, $fase, $etapa, $fase === 'apos' && $etapa === $ultima);
        }
    }

    private function processar(object $titulo, string $fase, int $etapa, bool $ultima): void
    {
        $linha = [
            'business_id' => $this->businessId,
            'titulo_id' => $titulo->id,
            'etapa_dias' => $etapa,
            'canal' => 'email',
            'status' => 'nao_enviado',
            'motivo' => 'pendente',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if ($fase === 'antes') {
            $linha['fase'] = 'antes'; // `apos` é o default da coluna (e o único valor antes dela existir)
        }
        $inseridos = DB::table('fin_titulo_lembretes')->insertOrIgnore($linha);
        if ($inseridos === 0) {
            return; // já processado nesta etapa — idempotência
        }

        $contato = $titulo->cliente_id
            ? Contact::withoutGlobalScopes() // SUPERADMIN: job sem session; business_id explícito abaixo
                ->where('business_id', $this->businessId)
                ->find($titulo->cliente_id)
            : null;

        [$status, $motivo] = $this->enviarEmail($titulo, $fase, $etapa, $contato);

        DB::table('fin_titulo_lembretes')
            ->where('business_id', $this->businessId)
            ->where('titulo_id', $titulo->id)
            ->where('etapa_dias', $etapa)
            ->when(Schema::hasColumn('fin_titulo_lembretes', 'fase'), fn ($q) => $q->where('fase', $fase))
            ->update([
                'status' => $status,
                'motivo' => $motivo,
                'enviado_em' => $status === 'enviado' ? now() : null,
                'tarefa_id' => $ultima ? $this->criarTarefa($titulo, $etapa, $contato) : null,
                'updated_at' => now(),
            ]);
    }

    /** @return array{0: string, 1: ?string} */
    private function enviarEmail(object $titulo, string $fase, int $etapa, ?Contact $contato): array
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

        $vencimento = Carbon::parse($titulo->vencimento)->format('d/m/Y');
        $corpo = $fase === 'antes'
            ? "Olá, {$contato->name}.\n\nO título {$titulo->numero} vence em {$vencimento}. "
                .'Se já pagou, desconsidere esta mensagem.'
            : "Olá, {$contato->name}.\n\nO título {$titulo->numero}, vencido em {$vencimento}, "
                .'segue em aberto. Se já pagou, desconsidere esta mensagem.';
        $meioDePagar = app(MeioDePagarDoTitulo::class);
        $corpo .= $meioDePagar->paragrafo($meioDePagar->de($this->businessId, $titulo));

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
