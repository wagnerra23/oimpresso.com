<?php

namespace App\Console;

use App\Console\Scheduling\Agenda;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * O agendador usa a Agenda da casa: os workers em segundo plano soltam a trava do
     * cron do hPanel. Sem isso metade dos minutos é pulada (ver EventoAgendado).
     */
    public function resolveConsoleSchedule()
    {
        return tap(new Agenda($this->scheduleTimezone()), function (Agenda $schedule) {
            $this->schedule($schedule->useCache($this->scheduleCache()));
        });
    }

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $env = config('app.env');
        $email = config('mail.username');

        // Erros (Fase 2 · E-2) — janela de decaimento: arquiva grupos de erro abertos
        // sem ocorrência há N dias (config errors.group_decay_days). Plataforma, não
        // business-scoped. @see prototipo-ui/cowork/Wagner/handoffs/erros-dedup.md
        $schedule->command('errors:archive-stale-groups')
            ->dailyAt('04:00')
            ->withoutOverlapping();

        // US-SELL-070 · UC-FLX-04 — orçamento enviado há 48 h sem abertura do link vira tarefa de
        // retorno do vendedor (crm_schedules). Um QuoteFollowUpJob por empresa, com o business_id;
        // --sync porque não depende de worker de fila. Idempotente (rodar de novo não duplica).
        $schedule->command('sells:quote-follow-up --sync')
            ->dailyAt('08:15')
            ->withoutOverlapping();

        if ($env === 'live') {
            //Scheduling backup, specify the time when the backup will get cleaned & time when it will run.
            
            $schedule->command('backup:clean')->daily()->at('01:00');
            $schedule->command('backup:run')->daily()->at(config('backup.agendado_as', '01:30'));


            //Schedule to create recurring invoices
            $schedule->command('pos:generateSubscriptionInvoices')->dailyAt('23:30');
            // US-FIN-096: a despesa fixa também nasce sozinha, nas empresas de FIN_DESPESA_FIXA_BIZ (vazio = nenhuma).
            $schedule->command('pos:generateRecurringExpense --ligadas')->dailyAt('23:35');
            // US-FIN-099: baixa pelo extrato do banco, só nas empresas que ligaram a função (vazio = nenhuma).
            $schedule->command('financeiro:conciliar-sozinho')->hourlyAt(40)->withoutOverlapping();
            $schedule->command('pos:updateRewardPoints')->dailyAt('23:45');

            $schedule->command('pos:autoSendPaymentReminder')->dailyAt('8:00');

        }

        // Ponto — calcula os dois dias anteriores das empresas que ligaram a apuração automática (nasce
        // desligada, por empresa). É aqui que a falta aparece: quem não veio não bate ponto.
        $schedule->command('ponto:apurar-dias')
            ->dailyAt('03:20')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule ponto:apurar-dias FALHOU — faltas e horas de ontem podem não ter sido calculadas'
                );
            });

        // Ponto — crédito do banco de horas que passou do prazo vai para a folha. Só empresas que ligaram.
        $schedule->command('ponto:vencer-banco-horas')->dailyAt('03:50')->withoutOverlapping()->environments(['live']);

        // Gestão — cargo que começa hoje, metas do mês terminado e resumos. Só empresas que ligaram a função.
        $schedule->command('gestao:diario')->dailyAt('05:10')->withoutOverlapping()->environments(['live']);

        // Ponto — lembrete de bater ponto por push (ADR 0423). Avisa o colaborador alguns minutos
        // antes de cada horário da escala de hoje, se a marcação ainda não foi feita. Com a fila
        // `sync` o Job roda no mesmo tick (sem worker no Hostinger). Desligado até
        // PONTO_PUSH_ENABLED=true + credenciais do Firebase no servidor.
        $schedule->command('ponto:lembretes-push')
            ->everyFiveMinutes()
            ->withoutOverlapping(10)
            ->environments(['live'])
            ->when(fn () => (bool) config('ponto_push.enabled', false))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule ponto:lembretes-push FALHOU — lembretes de ponto podem não ter saído'
                );
            });

        // Ponto — saúde do módulo (triggers de imutabilidade da Portaria 671, cadeia de hash,
        // NSR, lag de apuração, última marcação). Só leitura. Com --alert sai 1 (WARN) ou
        // 2 (FAIL); o onFailure grava o alerta no canal single. 06:35 BRT, depois do
        // jana:health-check (06:00) e do fiscal:cert-health-check (06:30).
        $schedule->command('ponto:health --alert')
            ->dailyAt('06:35')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping(30)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule ponto:health --alert com WARN/FAIL — rodar `php artisan ponto:health --detail`'
                );
            });

        // OficinaAuto — lembrete de revisão do veículo por km estimado ou data (US-AUTO-014, decisão [W]
        // 2026-10-26). Só cliente com opt-in; o envio é do Modules/Whatsapp pelo contrato AvisaClienteWhatsapp.
        // Desligado até OFICINA_LEMBRETE_REVISAO_ENABLED=true (manda WhatsApp a clientes reais).
        $schedule->command('oficinaauto:lembretes-revisao')
            ->dailyAt('09:00')
            ->withoutOverlapping(30)
            ->environments(['live'])
            ->when(fn () => (bool) config('oficina-auto.lembrete_revisao.enabled', false))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule oficinaauto:lembretes-revisao FALHOU — lembretes de revisão podem não ter saído'
                );
            });

        // Histórico de entradas (/seguranca): sai pelo prazo de config/acesso.php.
        // Só empresa que a plataforma marcou pelo nome há sete dias, sem contrato e com o prazo de guarda vencido.
        $schedule->command('acesso:apagar-encerradas')->dailyAt('02:50')->withoutOverlapping(240)->environments(['live']);
        $schedule->command('acesso:limpar-historico')->dailyAt('03:40')->withoutOverlapping(30)->environments(['live']);
        // Batimento da página pública /situacao: um por minuto em que o agendador rodou.
        $schedule->call(fn () => app(\App\Services\SituacaoDoSistema::class)->bater())->everyMinute()->name('situacao-bater')->withoutOverlapping(1)->environments(['live']);
        // Auditoria: selo das linhas de ontem, arquivo do que passou do prazo (só com prazo definido) e
        // entrega às empresas que mandam a auditoria para um sistema próprio.
        $schedule->command('auditoria selar')->dailyAt('04:10')->withoutOverlapping(60)->environments(['live']);
        // Domingo, refaz a conta de todos os trechos; o que não fechar vai para o registro de erro e para o sino da plataforma.
        $schedule->command('auditoria conferir --avisar')->weeklyOn(0, '05:10')->withoutOverlapping(120)->environments(['live']);
        $schedule->command('auditoria arquivar')->monthlyOn(2, '04:40')->withoutOverlapping(120)->environments(['live']);
        $schedule->command('auditoria:enviar')->everyTenMinutes()->withoutOverlapping(10)->environments(['live']);

        // Devolução V3.2, onda 3 — crédito do cliente com validade: o que sobrou do crédito vencido
        // sai do saldo do cliente. Só créditos com validade (vale-troca não vence).
        $schedule->command('devolucao:vencer-creditos')
            ->dailyAt('02:10')
            ->withoutOverlapping(30)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule devolucao:vencer-creditos FALHOU — créditos vencidos podem seguir no saldo do cliente'
                );
            });

        // UC-VLOJ-353: reserva da loja com o prazo vencido solta a peça; o sinal fica de crédito do cliente.
        $schedule->command('loja:vencer-reservas')->dailyAt('02:20')->withoutOverlapping(30)->environments(['live']);
        // UC-JSP-11: reserva de peça da OS de assistência vence no prazo e solta a quantidade. Só a da OS.
        $schedule->call(fn () => (new \App\Domain\Fsm\Jobs\ExpireStaleReservationsJob((new \Modules\Repair\Entities\JobSheet)->getMorphClass()))->handle())
            ->dailyAt('02:25')->name('repair-vencer-reservas-da-os')->withoutOverlapping(30)->environments(['live']);
        // UC-VLOJ-686: pedido do autoatendimento que ninguém pagou no prazo solta as peças.
        $schedule->command('loja:soltar-autoatendimento')->everyFiveMinutes()->withoutOverlapping(10)->environments(['live']);
        // UC-VLOJ-706: foto de tendência com mais de 90 dias é apagada.
        $schedule->command('loja:apagar-fotos-de-tendencia')->dailyAt('03:35')->withoutOverlapping(30)->environments(['live']);
        // UC-VLOJ-472: remarcação que alguém aprovou para hoje, antes de a loja abrir.
        $schedule->command('loja:remarcacoes-do-dia')->dailyAt('05:40')->withoutOverlapping(30)->environments(['live']);
        // UC-VLOJ-462: aviso da manhã no sino (como foi ontem e tamanhos acabando), só para quem trabalha na loja.
        $schedule->command('loja:avisos')->dailyAt('07:10')->withoutOverlapping(30)->environments(['live']);

        // US-ESTOQUE-097: conferências do estoque, só leitura, antes da do dinheiro (05:40) e do expediente. Acharam algo,
        // avisam a equipe da plataforma. Desligadas até ESTOQUE_CONFERENCIA_DIARIA_ENABLED=true.
        foreach (['04:45' => 'estoque:conferir-filiais --avisar', '04:50' => 'estoque:conferir-dobro --avisar'] as $hora => $conferencia) {
            $schedule->command($conferencia)->dailyAt($hora)->environments(['live'])
                ->when(fn () => (bool) config('estoque.conferencia_diaria.enabled', false))->withoutOverlapping(60);
        }

        // PaymentGateway — polling de reconciliação PIX Inter (fallback do webhook).
        // O Inter não empurra confirmação sozinho; este cron PERGUNTA ao Inter
        // quais cobranças PIX emitidas já foram pagas e reconcilia (marca paga +
        // quita título + dispara CobrancaPaga). Roda em local+live pra permitir
        // teste no sandbox. withoutOverlapping evita sobreposição se um tick demorar.
        $schedule->command('paymentgateway:inter-reconcile-pix')
            ->everyTenMinutes()
            ->withoutOverlapping()
            ->environments(['local', 'live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule paymentgateway:inter-reconcile-pix FALHOU — cobranças PIX podem ficar não-reconciliadas'
                );
            });

        // PaymentGateway — boletos da mensalidade no Inter: completa linha e Pix do boleto que ficou
        // pronto depois da emissão e marca os pagos (o aviso do Inter não chega aqui, US-PG-006). De hora
        // em hora aos :40, para passar antes da régua das 09:00. Só nas empresas com boleto automático da
        // mensalidade, ou em todas com PAYMENTGATEWAY_INTER_CONFERIR_TODAS (as duas vazias = não roda).
        $schedule->command('paymentgateway:inter-conferir-boletos')
            ->hourlyAt(40)
            ->when(fn () => config('fiscal.boleto_fatura_recorrente_business_ids', []) !== []
                || (bool) config('fiscal.inter_conferir_todas', false))
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule paymentgateway:inter-conferir-boletos FALHOU — boleto pago pode seguir em aberto'
                );
            });

        // PaymentGateway — boletos do C6 em aberto: marca os pagos e os cancelados no banco, para quando o aviso
        // do C6 não chega (UC-COB-35). DESLIGADA por padrão, porque dá baixa sozinha: ligar é decisão [W].
        $schedule->command('paymentgateway:c6-conferir-boletos')
            ->hourlyAt(50)
            ->when(fn () => (bool) config('fiscal.c6_conferir_boletos', false))
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule paymentgateway:c6-conferir-boletos FALHOU — boleto pago pode seguir em aberto'
                );
            });

        // PaymentGateway — import diário de recebimentos Inter pro Financeiro
        // (US-PG-008). WR2 (biz=1) emite boletos no legado mas recebe no Inter;
        // este cron puxa os boletos pagos no Inter (GET /cobranca/v3/cobrancas
        // RECEBIDO) e cria título recebido + baixa na conta Inter (id=12).
        // Idempotente (dedup por metadata->inter_ref) — janela 15d cobre runs
        // perdidos sem duplicar. 07h BRT (antes do dia operacional).
        // Empresa/conta/janela vêm de config('paymentgateway_inter_importar')
        // (auditoria PG 2.6); defaults = os valores que estavam fixos aqui.
        $schedule->command('paymentgateway:inter-importar-recebimentos', array_filter([
            '--business' => (int) config('paymentgateway_inter_importar.business_id', 1),
            '--conta'    => config('paymentgateway_inter_importar.conta_id', 12),
            '--days'     => (int) config('paymentgateway_inter_importar.dias', 15),
        ], fn ($v) => $v !== null && $v !== ''))
            ->dailyAt('07:00')
            ->when(fn () => (int) config('paymentgateway_inter_importar.business_id', 1) > 0)
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule paymentgateway:inter-importar-recebimentos FALHOU — recebimentos Inter podem não entrar no Financeiro'
                );
            });

        // PaymentGateway — retry de webhooks ÓRFÃOS (race condition: o webhook do
        // gateway chega ANTES da Cobrança ser gravada no banco). O Job só
        // re-dispatcha CobrancaPaga (quita título → mexe em VALOR) pra eventos
        // com gateway_webhook_events.cobranca_id PREENCHIDO.
        //
        // ⚠️ DORMENTE por flag default-OFF (REGRA MESTRE valor/estoque): o fluxo
        // genérico de webhooks multi-gateway (Onda 3 — asaas/c6/bcb_pix/pagarme/
        // sicoob) ainda NÃO tinha feito cutover quando este bloco foi escrito. O
        // linkage cobranca_id JÁ existe: o WebhookProcessor resolve a Cobranca no
        // recebimento (best-effort) e grava cobranca_id; o Job re-resolve os que
        // chegaram antes da emissão. O schedule fica REGISTRADO (aparece em
        // `schedule:list`) mas NÃO executa até: (1) cutover dos webhooks Onda 3,
        // (2) Wagner habilitar PAYMENTGATEWAY_RETRY_ORPHAN_WEBHOOKS_ENABLED=true
        // após dry-run aprovado. O Job vai para a fila `paymentgateway`, drenada
        // pelo worker próprio mais abaixo.
        // A quitação PIX biz=1 LIVE roda por outro caminho (inter_webhook_log +
        // ProcessarWebhookPixInterJob), NÃO tocado aqui.
        $schedule->command('paymentgateway:retry-orphan-webhooks')
            ->everyFiveMinutes()
            ->withoutOverlapping(10)
            ->environments(['live'])
            ->when(fn () => (bool) config('paymentgateway.retry_orphan_webhooks_enabled', false))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule paymentgateway:retry-orphan-webhooks FALHOU — webhooks órfãos podem não ser reprocessados'
                );
            });

        // SRS — sincroniza memória Claude pra dentro do repo todo dia 23:00.
        // Histórico de renames: docvault:sync-memories → memcofre:sync-memories
        // (2026-04-24, DocVault → MemCofre) → Modules/MemCofre → Modules/SRS
        // (2026-05-06, Fase 3.7 PR-2). Signature do command mantida `memcofre:*`
        // por backwards compat (ADR 0088 — rename PHP-only, fachada legacy).
        // Scheduler ficou apontando pro nome antigo `docvault:*` até 2026-05-04,
        // causando 40+ arquivos atrasados (drift descoberto ao auditar 2 fontes
        // de verdade auto-mem ↔ git).
        // ⛔ DESATIVADO 2026-06-07 (auditoria de conflitos de memória).
        // Este sync copiava auto-mem local (~/.claude/.../memory/) → git memory/claude/:
        // foi o MECANISMO que vazou credenciais em claro pro git e ressuscitava o
        // legado a cada noite. Viola ADR 0061 (zero auto-mem privada — o próprio
        // comando cita o ADR mas rodava mesmo assim).
        // ⛔ REMOVIDO 2026-07-29 (E5 da deprecação do SRS, ADR 0357): o command
        // `memcofre:sync-memories` NÃO existe mais — `Modules/SRS/` foi deletado.
        // Este bloco fica como LÁPIDE: explica por que o schedule sumiu e por que
        // não volta. O invariante que impede a ressurreição continua vivo no
        // Check F do `scripts/governance/memory-health.mjs`, que falha se
        // `memory/claude/` reaparecer ou se esta linha for descomentada.
        // $schedule->command('memcofre:sync-memories')
        //     ->dailyAt('23:00')
        //     ->withoutOverlapping()
        //     ->environments(['local', 'live']);

        // H5 Onda 3 (Gap #5 COMPARATIVO-MCP-2026-05-13) — auto-fechamento cycles
        // expirados (Linear-style desde 2019). Daily 23:55 BRT detecta cycles com
        // end_date < today + status != closed, chama cycles-close --rollover auto.
        //
        // ── 2026-08-11 — `--no-auto-create-next` LIGADO. Abrir cycle volta a ser ato humano.
        // O passo "cria CYCLE-N+1 (auto-created) em status=planning" era a última coisa
        // ainda em movimento no rito de cycle — e quem o movia era este cron, não gente.
        //
        // Medido em prod: 17 cycles · ZERO ativos (2 planning + 15 closed). Os 2 em
        // planning são `Auto-created (após rollover de …)`, nascidos aqui em 2026-08-01
        // e 2026-08-05 às 23:55:04, com created_at == updated_at — NUNCA abertos. O
        // último cycle nomeado por humano é o #14. Adoção: 31 de 1154 tasks (2,7%).
        //
        // Fabricar casca vazia que ninguém abre não é higiene, é ruído que finge
        // atividade. O AUTO-FECHAMENTO de cycle expirado CONTINUA (isso é higiene
        // legítima: cycle vencido não deve ficar aberto) — só a criação do próximo sai.
        // A flag já existia no comando desde sempre; o schedule é que não a usava.
        //
        // Vale nos DOIS lados da US-FORJA-005 (reativar × aposentar), por isso não
        // espera a decisão [W]: se reativar, [W] abre cycle com nome e escopo; se
        // aposentar, o rito sai e este cron perde o resto do propósito.
        // Robô de editais do Captação (ADR 0504 D4): lê as páginas oficiais monitoradas e põe os
        // editais novos na fila de aprovação. Catálogo comum (sem business_id), não itera empresa.
        // Página cujo texto não mudou não chama a IA. 06:40 BRT, antes do dia das entidades.
        $schedule->command('captacao:editais-ler')
            ->dailyAt('06:40')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping(60)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule captacao:editais-ler FALHOU — editais novos não entram na fila do catálogo'
                );
            });

        $schedule->command('jana:cycles:auto-close-expired --no-auto-create-next')
            ->dailyAt('23:55')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule jana:cycles:auto-close-expired FALHOU — cycles expirados ficarão abertos'
                );
            });

        // PR-4 Loop de Handoff Zero-Paste (Fase 0 · ADR 0283) — anti feedback-void:
        // handoffs de design pendentes > 3d alertam o inbox ops (Wagner) pra
        // reauditar/aplicar ou rejeitar. Daily 08:30 BRT, idempotente (1 digest/dia).
        $schedule->command('handoff:stale-alert')
            ->dailyAt('08:30')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule handoff:stale-alert FALHOU — handoffs pendentes velhos não alertados'
                );
            });

        // Motor de decisão (ADR 0496) — ciclo diário por empresa: mede o que as
        // cobranças aprovadas renderam, lê os sinais do caixa e propõe tarefas ao
        // dono em /forja/motor. O ciclo só propõe; quem manda é o forja:motor:executar.
        // 05:30 BRT: antes do dono abrir o dia; cada empresa roda isolada.
        $schedule->command('forja:motor:ciclo --business=all')
            ->dailyAt('05:30')
            ->timezone('America/Sao_Paulo')
            ->name('forja-motor-ciclo-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:ciclo FALHOU — o dono fica sem as tarefas do dia (investigar "forja.motor.ciclo" no laravel.log)'
                );
            });

        // Motor de decisão (ADR 0496) — resumo da manhã: as 3 decisões do topo e os
        // números do caixa, montados por regra, um por empresa e por dia (idempotente).
        // Aviso só no sistema (tela /forja/motor); nada por WhatsApp/e-mail (ADR 0497).
        // 06:00 BRT: depois do ciclo das 05:30.
        $schedule->command('forja:motor:resumo --business=all')
            ->dailyAt('06:00')
            ->timezone('America/Sao_Paulo')
            ->name('forja-motor-resumo-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:resumo FALHOU — o dono fica sem o resumo da manhã (investigar "forja.motor.resumo" no laravel.log)'
                );
            });

        // Empresa de software (US-FORJA-030): defeito que voltou, prazo estourado, versão que subiu e
        // resumo da semana. Tudo nasce desligado; sem chave ligada, o comando não faz nada.
        $schedule->command('desenvolvimento:cuidar')
            ->everyTenMinutes()
            ->timezone('America/Sao_Paulo')
            ->name('desenvolvimento-cuidar')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error('Schedule desenvolvimento:cuidar FALHOU — defeito que volta e prazo estourado ficam sem aviso');
            });

        // Chamado aprovado só conclui, e só avisa quem relatou, com a correção no ar (UC-VOZ-42).
        $schedule->command('chamados:concluir-publicados')
            ->everyTenMinutes()
            ->timezone('America/Sao_Paulo')
            ->name('chamados-concluir-publicados')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error('Schedule chamados:concluir-publicados FALHOU — quem relatou fica sem a resposta do chamado já corrigido');
            });

        // Motor de decisão (ADR 0496) — ciclo de eventos: só as ações de prazo curto
        // (projectmgmt.motor.acoes_eventos: NF-e rejeitada, OS atrasada, título grande
        // vencendo). Não expira nem mede (isso é do ciclo diário). Não envia nada.
        // A cada 15 min no horário comercial, 07h–20h BRT.
        $schedule->command('forja:motor:ciclo --business=all --eventos')
            ->everyFifteenMinutes()
            ->timezone('America/Sao_Paulo')
            ->between('07:00', '20:00')
            ->name('forja-motor-eventos')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:ciclo --eventos FALHOU — ações de prazo curto sem proposta (investigar "forja.motor.ciclo" no laravel.log)'
                );
            });

        // Motor de decisão (ADR 0496, fase 0) — apura as metas ativas de cada empresa
        // e avalia o desvio (AlertaService::avaliar), que não tinham chamador agendado.
        // O desvio avisa só quem criou a meta, no sino do sistema; cliente final nunca.
        // 05:15 BRT: antes do ciclo das 05:30.
        $schedule->command('forja:motor:metas --business=all')
            ->dailyAt('05:15')
            ->timezone('America/Sao_Paulo')
            ->name('forja-motor-metas-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:metas FALHOU — metas sem apuração do dia e sem alerta de desvio (investigar "forja.motor.metas" no laravel.log)'
                );
            });

        // Motor de decisão (ADR 0496/0497/0498) — executa as tarefas que o dono aprovou (ou
        // que a regra de envio dele aprovou dentro dos limites). Envio a cliente final só com
        // a chave geral + a chave da empresa ligadas, ação na lista e o recibo com o hash da
        // mensagem mostrada; com uma trava fechada, só guarda a mensagem preparada.
        $schedule->command('forja:motor:executar --business=all')
            ->everyFifteenMinutes()
            ->between('07:00', '21:00')
            ->timezone('America/Sao_Paulo')
            ->name('forja-motor-executar')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:executar FALHOU — tarefas aprovadas sem execução (investigar "forja.motor.executar" no laravel.log)'
                );
            });

        // Motor de decisão (US-FORJA-014) — avisos ao DONO no WhatsApp dele, pelo canal da própria
        // empresa: resumo da manhã na hora que ele escolheu e check-in de 3 em 3 h (09h–22h) só com
        // cartão urgente novo, com o link assinado (12 h) da tela /forja/motor/celular. Usuário
        // interno, nunca cliente. Desligado por padrão na empresa (forja_motor_politicas.resumo_whatsapp);
        // a chave do sistema (projectmgmt.motor.aviso_dono_celular) é só de emergência. De 15 em 15 min,
        // todo dia: a hora e o fuso são de cada empresa, e cada aviso tem uma linha única
        // (forja_motor_avisos_dono: dia + tipo + bloco), então rodar de novo não repete.
        $schedule->command('forja:motor:aviso-celular --business=all')
            ->everyFifteenMinutes()
            ->timezone('America/Sao_Paulo')
            ->name('forja-motor-aviso-celular')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:aviso-celular FALHOU — o dono fica sem os avisos do motor no WhatsApp (investigar "forja.motor.aviso_celular" no laravel.log)'
                );
            });

        // Gerente do motor (US-FORJA-014, onda B) — tarefas do gerente, lembretes, rotinas e vigias
        // que o dono criou na conversa. Lembrete e rotina têm hora marcada (fuso America/Sao_Paulo);
        // cada disparo tem chave única (rotina + horário), então rodar de novo não repete.
        $schedule->command('forja:motor:gerente --business=all')
            ->everyFifteenMinutes()
            ->timezone('America/Sao_Paulo')
            ->name('forja-motor-gerente')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:gerente FALHOU — lembretes, rotinas e vigias do dono não dispararam (investigar "forja.motor.gerente" no laravel.log)'
                );
            });

        // Onda C: trabalho longo em segundo plano (US-FORJA-017) — worker da fila `forja-motor`
        // (`projectmgmt.motor.trabalho_longo_fila`), que drena o TrabalhoLongoJob despachado quando o
        // dono pede um levantamento ao gerente. Fila própria pela mesma razão de `backups`: a `default`
        // está atrás de `queue.backlog_worker_enabled`. Uma tentativa por job: se morrer, a rodada do
        // gerente (acima) põe na fila de novo até o limite de tempo do trabalho.
        $schedule->command('queue:work database --queue=forja-motor --max-time=55 --timeout=660 --tries=1')
            ->everyMinute()
            ->withoutOverlapping(12)
            ->environments(['live'])
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work forja-motor FALHOU — trabalho longo do gerente pode ficar parado na jobs table'
                );
            });

        // Gerente do motor (US-FORJA-018, onda C) — lê o e-mail e a agenda que o DONO conectou (OAuth
        // só de leitura: Gmail/Google Agenda ou Outlook/calendário): só o que mudou desde a última vez,
        // com tempo curto por chamada. Nada é enviado; nenhum evento é criado ou mudado. Sem conta
        // conectada, não faz nada. De 15 em 15 min, todo dia (o aviso de compromisso segue o horário
        // do check-in de cada empresa).
        $schedule->command('forja:motor:email-agenda --business=all')
            ->everyFifteenMinutes()
            ->timezone('America/Sao_Paulo')
            ->name('forja-motor-email-agenda')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:email-agenda FALHOU — o gerente ficou sem ler o e-mail e a agenda do dono (investigar "forja.motor.email_agenda" no laravel.log)'
                );
            });

        // Motor de decisão (fase 3) — lê respostas de clientes às ações executadas e
        // classifica por regra; nunca responde nem age sobre o texto do cliente.
        $schedule->command('forja:motor:respostas --business=all')
            ->everyFifteenMinutes()
            ->between('07:00', '21:00')
            ->timezone('America/Sao_Paulo')
            ->name('forja-motor-respostas')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:respostas FALHOU — respostas de clientes sem leitura (investigar "forja.motor.respostas" no laravel.log)'
                );
            });

        // Motor de decisão (fase 3) — soma o aprendizado entre empresas só por ação, com
        // ao menos 5 empresas e sem identificar nenhuma (ADR 0496 item 5).
        $schedule->command('forja:motor:pesos-globais')
            ->weeklyOn(1, '04:30')
            ->timezone('America/Sao_Paulo')
            ->name('forja-motor-pesos-globais-weekly')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:pesos-globais FALHOU — prior entre empresas desatualizado (investigar "forja.motor.pesos" no laravel.log)'
                );
            });

        // Motor de decisão (fase 3) — relatório do mês anterior: tratado contra controle.
        $schedule->command('forja:motor:relatorio --business=all')
            ->monthlyOn(1, '07:00')
            ->timezone('America/Sao_Paulo')
            ->name('forja-motor-relatorio-monthly')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule forja:motor:relatorio FALHOU — relatório mensal do motor não gerado (investigar "forja.motor.relatorio" no laravel.log)'
                );
            });

        // MEM-MET-3 (ADRs 0050+0051) — apura 8 métricas obrigatórias + 3 RAGAS
        // por business + plataforma, gravando 1 linha/dia em
        // copiloto_memoria_metricas via upsert idempotente.
        // Roda 23:55 pra fechar o dia (após scout:import e antes da rotação de log).
        $schedule->command('copiloto:metrics:apurar --business=all')
            ->dailyAt('23:55')
            ->withoutOverlapping()
            ->environments(['local', 'live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule MEM-MET-3 (copiloto:metrics:apurar --business=all) FALHOU'
                );
            });

        // H6 Onda 3 (G8 P2 AUDITORIA-KNOWLEDGE-2026-05-13) — Reflect-style weekly
        // digest. Coleta commits + PRs gh + US mcp_tasks + ADRs novas + handoffs +
        // cycle goals delta + audit log, chama gpt-4o-mini ~R$ [redacted Tier 0] → 5 seções
        // (marco/trabalho/cycle/decisões/próxima semana). Segunda 09h BRT pra
        // estar pronto antes do dia começar. Coexiste com `copiloto:sintese-semanal`
        // (sex 18h Haiku) — funções complementares.
        $schedule->command('jana:weekly-digest')
            ->mondays()
            ->at('09:00')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule jana:weekly-digest FALHOU — Reflect-style weekly não gerado'
                );
            });

        // MemoriaAutonoma Fase 1 — auto-sintese semanal (sex 18:00).
        // Le commits + arquivos memory/ + diffs CURRENT/TASKS/TEAM da semana
        // anterior, chama Haiku 4.5, salva memory/sessions/SEMANA-YYYY-Www-resumo.md.
        // Custo ~R$ [redacted Tier 0]/execucao. Ver ADR MemoriaAutonoma/0001.
        $schedule->command('copiloto:sintese-semanal')
            ->fridays()
            ->at('18:00')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule MemoriaAutonoma F1 (copiloto:sintese-semanal) FALHOU'
                );
            });

        // Retenção do corpus Claude Code (mcp_cc_messages + mcp_cc_blobs) — incidente
        // 2026-12-22: a tabela chegou a 1 GB, o banco passou do limite de 2 GB do plano
        // Hostinger e a escrita do app foi cortada. Prazo em
        // Modules/Forja/Config/retention-mcp.php. Com TEAM_MCP_RETENTION_ENABLED
        // desligado (padrão) o comando só conta e loga; ligar é decisão do [W].
        // 04:15 BRT: madrugada, antes dos ciclos das 05:30 e do health-check das 06:00.
        $schedule->command('team-mcp:retention-prune')
            ->dailyAt('04:15')
            ->timezone('America/Sao_Paulo')
            ->name('team-mcp-retention-prune-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule team-mcp:retention-prune FALHOU — mcp_cc_messages volta a crescer e o banco pode passar da cota do Hostinger (investigar "team-mcp:retention-prune" no laravel.log)'
                );
            });

        // Health-check Jana + Constituição v2 — 5 checks SQL diários.
        // Multi-tenant Tier 0 + Brief uptime + Custo Brain B + PII leak + Profile drift.
        // 06:00 BRT (após brief regenerar a primeira vez do dia).
        $schedule->command('jana:health-check --notify')
            ->dailyAt('06:00')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule jana:health-check FALHOU — investigar ' .
                    'storage/logs/laravel.log pra ALERT entries'
                );
            });

        // US-FISCAL-022 — Health-check do certificado A1 por business (cap #13
        // CAPTERRA Fiscal). Alerta vencimento ≤30d em mcp_alertas_eventos (dedup
        // por business+cert). 06:30 BRT, após jana:health-check. Multi-tenant Tier 0
        // (cada alerta escopado ao business do cert — ADR 0093). Hostinger só schedule.
        $schedule->command('fiscal:cert-health-check')
            ->dailyAt('06:30')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule fiscal:cert-health-check FALHOU — investigar storage/logs/laravel.log'
                );
            });

        // Parte B do T7 (auditoria IA OS) — loop telemetria→tier de skills (ADR 0095).
        // Trimestral: emite relatório APPEND-ONLY em memory/governance/skill-tier-review-AAAA-QN.md
        // com sugestões de promoção/rebaixamento. NÃO auto-aplica (sem --apply-suggestions):
        // B→A exige ADR, C→arquivar exige ADR HISTORICAL. quarterlyOn(1, '06:40') = 1º dia de
        // cada trimestre, ancorado no eixo 06:00-06:50 BRT (após jana:health-check 06:00).
        // Cross-tenant intencional (mcp_skill_telemetry é governança, sem business_id — ADR 0093).
        // Hostinger ≠ CT 100 (ADR 0062): só artisan + schedule, sem daemon.
        $schedule->command('skills:tier-review')
            ->quarterlyOn(1, '06:40')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule skills:tier-review FALHOU — investigar storage/logs/laravel.log'
                );
            });

        // ADR 0317 Onda 3 (M3) — flush trimestral da fila de revisão de ADR (Checks O/R
        // do memory-health). A linha diária do brief tem teto de vazão (top-3); este
        // flush despeja a fila COMPLETA no console + log estruturado pra triagem Onda 4.
        // NÃO escreve arquivo (vetor P11: write em árvore deployada sem git se perde).
        // quarterlyOn(1, '06:50') = mesmo eixo 06:00-06:50 BRT, após skills:tier-review.
        // Cross-tenant intencional (memory/ é governança, sem business_id — ADR 0093).
        $schedule->command('governance:adr-review-flush')
            ->quarterlyOn(1, '06:50')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule governance:adr-review-flush FALHOU — investigar storage/logs/laravel.log'
                );
            });

        // Distiller-módulo-verdade ([ADR 0291] · keystone SDD×memória, peça 2).
        // Reescreve as portas BRIEFING.md a partir dos eventos recentes (diário).
        // RE-COMENTADO 2026-07-01 (kill-switch, incidente Passo 0 do P11): o bloco foi
        // descomentado no #3155 ANTES do gate manual (dry-run → skim Wagner → real) rodar,
        // e o scheduler do Hostinger (hPanel) disparou DIARIAMENTE 05:30 desde 2026-06-22 —
        // ~50 "porta reescrita"/dia nos logs copiloto-ai (22-27/jun, 29/jun, 01/jul), TODAS
        // perdidas: o write é file_put_contents na árvore DEPLOYADA, sem git, e o deploy
        // seguinte reseta (por isso 0/76 portas têm distilled_at no git). Efeito líquido:
        // custo LLM diário + mutação não-skimada + write-loss. NÃO re-descomentar até
        // existir venue git-backed (clone + auto-PR draft via bot, precedente #3442/#3485)
        // e o fluxo de skim estar rodando — 1ª destilação real é gateada por lote
        // (`--module=X`, NUNCA `--all`: portas-fantasma Copiloto/MemCofre/FinanceiroAvancado
        // seriam re-escritas). Evidência completa: memory/sessions/2026-07-01-p11-e2b-
        // reseed-meilisearch-e3-distiller.md §Adendo Passo 0.
        // $schedule->command('jana:distill-module-truth --all')
        //     ->dailyAt('05:30')
        //     ->withoutOverlapping()
        //     ->environments(['live'])
        //     ->onFailure(function () {
        //         \Illuminate\Support\Facades\Log::channel('single')->error(
        //             'Schedule jana:distill-module-truth FALHOU — portas BRIEFING podem envelhecer (ADR 0291 D-5)'
        //         );
        //     });

        // Sentinela de FLUXO de inbound WhatsApp — cadência HORÁRIA em horário
        // comercial BRT (incidente 2026-06-16 #2726: recebimento morto 3 dias sem
        // ninguém ver; o cron diário 06:00 só detectaria ~22h depois). Reusa o
        // mesmo --notify/ALERT; o check whatsapp_inbound_flow só acende em horário
        // comercial e ignora canal sem histórico de inbound (baseline por canal).
        $schedule->command('jana:health-check --notify')
            ->hourlyAt(7)
            ->timezone('America/Sao_Paulo')
            ->between('8:00', '20:00')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule jana:health-check (horário · sentinela inbound) FALHOU'
                );
            });

        // IA fora (incidente 10/12 → 14/12/2026): queda que começou fora do horário comercial é
        // avisada quando o horário abre. O aviso na hora sai do próprio MonitorDaIa, na falha.
        $schedule->command('jana:ia-fora')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->environments(['live']);

        // Canário do webhook WhatsApp — Fase 1 perda-zero (proposta
        // whatsapp-ingestao-perda-zero.md, camadas 1+5). Posta um Presence
        // sintético na URL pública com ?wh= e confere 200; não-200 → ALERT + exit≠0.
        // Cadência 5min em horário comercial BRT: detecta a classe do incidente
        // #2726 (webhook recusando, 3 dias mudo) em <5min — dentro da janela de
        // retry do daemon (~10-15min), logo ANTES de qualquer mensagem ser perdida.
        // Só OBSERVA a via (Presence ACKa 200 sem criar mensagem) — baixo risco.
        $schedule->command('whatsapp:webhook-canary')
            ->everyFiveMinutes()
            ->timezone('America/Sao_Paulo')
            ->between('8:00', '20:00')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule whatsapp:webhook-canary FALHOU — recebimento WhatsApp pode estar parado (classe #2726)'
                );
            });

        // US-SELL-COWORK-R6-SMOKE — smoke automatizado Sells/Index Cowork.
        // 5 sinais críticos: schema essencial + multi-tenant biz=1/biz=4 com vendas 30d
        // + Vite manifest contém chunks Cowork (Sale*.tsx) + CSS scoped imports
        // + SellController::buildCoworkAggregates shape canônico.
        // 06:30 BRT — após brief (06:00) + grade-snapshot (06:05), antes de cliente abrir.
        // ROTA LIVRE (biz=4 piloto) zero vendas 30d = ALERT CRÍTICO em prod.
        $schedule->command('sells:smoke-daily --notify')
            ->dailyAt('06:30')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule sells:smoke-daily FALHOU — investigar Cowork drift'
                );
            });

        // US-SELL-071 · UC-FLX-25 — pesquisa de satisfação 2 dias depois da entrega (CSAT do
        // WhatsApp ou e-mail, respeitando o opt-in LGPD); nota baixa abre atendimento no CRM.
        // Um job por empresa que ligou (default desligado), com o business_id; --sync porque não
        // depende de worker. Idempotente (uma pesquisa por venda).
        $schedule->command('sells:pesquisa-entrega --sync')
            ->dailyAt('10:00')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping();

        // Ciclo diário de governança [CC]×Jana (ADVISORY — orquestra checks que já
        // existem; não cria daemon, não numera ADR, não auto-mergeia Tier 0).
        // Regenera o estado (governanca:scorecard) + frescor (graduation_ratio,
        // charter coverage, review/protocol-freshness) + gradua o inbox [W]
        // (COWORK_NOTES) + emite 1 digest/dia em storage/reports/governanca-digest.md.
        // 06:50 BRT — DEPOIS de health-check (06:00) + grade-snapshot (06:05) +
        // system-audit (06:15) + smoke (06:30), sobre o estado já fresco do dia.
        // SEM --notify e SEM onFailure ALERT: drift de processo não pagina à noite.
        // SEM --code-notes no cron: o append a CODE_NOTES.md (versionado) é manual
        // pro marco; o cron grava só o storage/digest (não suja arquivo git diário).
        $schedule->command('governanca:ciclo-diario')
            ->dailyAt('06:50')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live']);

        // Wave 24 Agent A (2026-05-16) — Scorecard snapshot bucket-scoped + drift detection.
        // Persiste 1 row/módulo/dia em mcp_scorecard_runs + alerta drifts >=5pts em mcp_alertas.
        // 07:00 BRT — usa scorecards YAML curated
        // (memory/governance/scorecards/<slug>.yaml + buckets/<bucket>.yaml).
        // Paired enforcement (cap 50%) canônico Wave 24. Cross-tenant intencional.
        $schedule->command('governance:scorecard-snapshot --alert')
            ->dailyAt('07:00')
            ->timezone('America/Sao_Paulo')
            ->onOneServer()
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule governance:scorecard-snapshot FALHOU — drift detection defasada (Wave 24)'
                );
            });

        // GT-G7 (ADR 0275 §1) — snapshot diário do scorecard SDD.
        //
        // ⛔ NÃO re-agendar aqui. O dono do cron é o **CT 100** (decisão [W] 2026-07-01,
        // RUNBOOK-ct100-sdd-scorecard-snapshot.md): `10 7 * * *` chamando
        // `/opt/oimpresso-governance/ct100-sdd-scorecard-snapshot.sh`, que passa o
        // artefato VERSIONADO via `--input` e grava na mesma prod DB.
        //
        // Havia aqui um `$schedule->command('governance:sdd-scorecard-snapshot')` às
        // 07:10 `['live']` — removido em 2026-08-08 por dois motivos MEDIDOS em prod:
        //
        //  1. Nunca funcionou. O comando roda `new Process(['node', ...])` e no
        //     Hostinger o node existe SÓ em `~/.nvm/versions/node/v24.15.0/bin/`
        //     (não há `/usr/bin/node` nem `/usr/local/bin/node`) — PATH que o cron
        //     não herda. Reproduzido: `sh: line 1: exec: node: not found`, rc=1.
        //     25 falhas registradas no laravel.log.
        //  2. Se um dia funcionasse seria PIOR: re-medir no Hostinger (sem GH_TOKEN,
        //     sem a órfã `governance/nightly-floor`) produz **composta fantasma
        //     não-reproduzível**, e o insert é delete+insert por `snapshot_date` —
        //     sobrescreveria a row correta do CT 100. É exatamente a lápide de
        //     2026-07-13 ("UMA composta": 64,1 do host vs 41,0 do artefato).
        //
        // Estado da série em prod (medido 2026-08-08): rows diárias contínuas até
        // 08-08 (composta 55,1) — o CT 100 entrega; o duplicado só fazia ruído.
        // O premissa antiga do RUNBOOK ("schedule:run não roda no Hostinger") era
        // FALSA: roda, e é por isso que o duplicado falhava visivelmente.

        // ADR 0277 peça 3/3 — a COBRANÇA da rota de migração Blade→React.
        //
        // SEMANAL (dom 07:45 BRT), não diário: estagnação se mede em dias e o
        // default de `--dias-estagnacao` é 30 — rodar todo dia só multiplicaria a
        // mesma linha. Domingo 07:45 fica fora do cluster 06:00-07:00 (drift-sentinel,
        // recall-eval, scorecard-snapshot) pra não disputar DB.
        //
        // ⚠️ ONDE A COBRANÇA APARECE: numa task `blocked`/`wagner` em `mcp_tasks`
        // (via HitlEscalationService, `task_id` determinístico) que o brief lê. NÃO
        // é no `onFailure` abaixo — medido em prod 2026-08-08, o pile de
        // "Schedule ... FALHOU" tem ~10 schedules com falha repetida e
        // `whatsapp:channels-reconcile` sozinho com 8996 linhas. Log de falha aqui é
        // rastro pra quem já está investigando, nunca o canal de cobrança.
        //
        // Sem `--dry-run` de propósito: escalar quando regride/estagna É o trabalho.
        //
        // O comando não morre sem `node` (o cron do Hostinger não alcança o nvm —
        // mesma causa da remoção acima): ele degrada pro estado `cego`, que segue
        // cobrando ESTAGNAÇÃO (sai do baseline versionado, não precisa de node) e
        // NOMEIA que a regressão não foi conferida — eixo que já tem dono na catraca
        // `blade-migration-census.mjs --ratchet` do governance-gate, a cada PR.
        $schedule->command('governance:blade-migration-sentinel')
            ->weeklyOn(0, '07:45')
            ->timezone('America/Sao_Paulo')
            ->onOneServer()
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule governance:blade-migration-sentinel FALHOU — baseline ausente/inválido ' .
                    '(governance/blade-migration-baseline.json). Censo sem node NÃO falha: sai `cego`.'
                );
            });

        // Wave 28 Agent 1 (2026-05-17) — Initiatives Cortex-style.
        // Sync diário Initiatives ↔ scorecards: abre breach (rule abaixo target),
        // fecha recuperadas (score_after >= target), expira deadlines passadas.
        // 08:00 BRT — 60min após governance:scorecard-snapshot (07:00), pra usar
        // scorecard_runs do dia. Cross-tenant intencional (mcp_governance_initiatives
        // é repo-wide). Alertas expired persistidos em mcp_alertas business_id=1 superadmin.
        $schedule->command('governance:initiative-sync')
            ->dailyAt('08:00')
            ->timezone('America/Sao_Paulo')
            ->onOneServer()
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule governance:initiative-sync FALHOU — initiatives auto-loop defasado (Wave 28)'
                );
            });

        // Wave 26 Agent 3 (2026-05-17, ADR 0162) — Rollup diário OTel spans.
        // Pega spans crus em mcp_observability_spans, computa p50/p95/p99 + error rate
        // por par (module, span_name) e popula mcp_observability_aggregates_daily.
        // 02:00 BRT — janela conservadora ANTES de jana:health-check (06:00),
        // que consome o aggregate.
        $schedule->command('observability:aggregate-daily')
            ->dailyAt('02:00')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule observability:aggregate-daily FALHOU — D9.b governance v4 ficará defasada'
                );
            });

        // ADR 0133 — System audit (5 dimensões: observability/evals/ADR-stale/cost-agg/test-coverage).
        // Princípio 2 (tiered cost): SQL+FS only, ZERO LLM. 06:15 BRT (15min após health-check
        // pra evitar disputa DB). Tool MCP system-health-audit consulta o mesmo output.
        $schedule->command('jana:system-audit --notify')
            ->dailyAt('06:15')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule jana:system-audit FALHOU — investigar ' .
                    'storage/logs/laravel.log pra ALERT entries (ADR 0133)'
                );
            });

        // Wave 23 — jana:drift-sentinel canary SEMANAL da Jana (dom 06:00 BRT).
        // Compara faithfulness atual vs baseline canon; ALERT se >10% das perguntas
        // divergirem. RELIGADO 2026-06-20 (auditoria de sentinelas): o docblock do
        // comando afirmava "Schedule weekly Sun 06:00" mas NÃO existia entry aqui —
        // ghost canary (existe + tem teste de mordida, nunca rodava).
        //
        // Skip-guard honesto (2026-06-20): SEM OPENAI_API_KEY o canary NÃO falha o
        // cron toda semana (era ruído / falso "DRIFT 100%") — sai DORMANT (exit 0,
        // status=dormant). ⚠️ 2026-08-04: a redação anterior dizia que isso era "visível
        // como ⊘ no agregador governance-audit.mjs" — o agregador NUNCA teve invocador
        // (medido; declarado morto no cabeçalho dele), então o dormant não era visível em
        // lugar nenhum além do log deste schedule. Fica o fato, sem a visibilidade falsa. O
        // onFailure abaixo só dispara em drift REAL acima do threshold. Domingo cedo
        // pra não disputar DB com os health-checks diários (06:00-06:30).
        $schedule->command('jana:drift-sentinel')
            ->weeklyOn(0, '06:00')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule jana:drift-sentinel FALHOU — drift Jana acima do threshold. ' .
                    'Ver storage/logs (canary sem OPENAI_API_KEY sai DORMANT, não falha).'
                );
            });

        // P12 (roadmap SDD · decay-real-ragas-recall) — jana:recall-eval --mode=real
        // SEMANAL (dom 06:30 BRT). Mede recall@K + a métrica recall_eval_violations
        // (ADR 0275, meta → 0) consultando o índice Meilisearch read-only.
        //
        // environments(['staging']) — NÃO ['live'] — desde 2026-07-02 (loop IA-OS #3,
        // mesmo racional do ragas-real-eval/ADR 0318 abaixo): o índice
        // `mcp_memory_documents` + Meilisearch só são alcançáveis do CT 100 staging.
        // Em 'live' (Hostinger) o schedule era DORMENTE POR CONSTRUÇÃO (Meilisearch
        // inacessível → exit 1 → onFailure toda semana = ruído sem medição).
        //
        // GATE (desde 2026-07-05, fecha o loop IA-OS #3): recall@K AGREGADO ≥ 0.80
        // (--min-recall default do comando) + recall_eval_violations = 0. Antes o
        // gate era binário 100%-por-query (n_queries_recall_fail=0), sem trend;
        // agora o report expõe recall_at_k e o alerta é literalmente "recall<80%".
        //
        // HONESTIDADE DA MEDIÇÃO (smoke real staging 2026-07-05): NESTA lane
        // (search Meilisearch direto no índice) recall@5 = 0.074 (25/27 queries
        // perdem docs) → o onFailure dispara toda semana e é sinal LEGÍTIMO: o
        // retrieval keyword segue abaixo do alvo (gap catalogado: context_recall
        // 0.38, hybrid docs_pipeline off — ADR 0312). O recall@5 = 0.815 do
        // handoff 2026-07-05 é da lane SEMANTIC/hybrid (next_step #2: reabrir
        // hybrid) — quando essa lane virar a via de leitura medida, o canary fica
        // verde e passa a detectar REGRESSÃO (<0.80). O gate BARATO de PR é o
        // irmão --mode=mock em .github/workflows/jana-recall-eval.yml (zero LLM,
        // zero Meilisearch). 06:30 BRT pra não disputar DB com os health-checks
        // diários (06:00-06:20) nem com o drift-sentinel (dom 06:00).
        //
        // Refs: ADR 0270 D-4/D-5 · ADR 0274 · ADR 0275 · plano P12
        // memory/requisitos/_Governanca/roadmap/P12-decay-real-ragas-recall.md.
        $schedule->command('jana:recall-eval --mode=real')
            ->weeklyOn(0, '06:30')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['staging'])
            ->appendOutputTo(storage_path('logs/recall-eval-real.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule jana:recall-eval (real) FALHOU — recall<80% no golden set ' .
                    'OU recall_eval_violations > 0 (superseded no top-N). Alerta loop IA-OS #3. ' .
                    'Ver storage/logs/recall-eval-real.log. Gate barato de PR é o --mode=mock em CI.'
                );
            });

        // 2026-07-01 (loop IA-OS #2 · ADR 0318) — jana:ragas-real-eval SEMANAL (dom 07:00 BRT).
        // Sibling REAL (não-tautológico) do gate PR jana-ragas-gate.yml: mede a saída de
        // VERDADE da Jana (KbAnswerService → retrieval em mcp_memory_documents + síntese
        // gpt-4o-mini), NÃO `answer=ground_truth` (tautologia banida ADR 0271 — PR #3516).
        //
        // environments(['staging']) — NÃO ['live'] — de propósito: o corpus + OPENAI_API_KEY
        // vivem no CT 100 staging (APP_ENV=staging, 1153 docs mcp_memory_documents). Em 'live'
        // (Hostinger shared hosting) não há Meilisearch/OPENAI → seria ghost como o recall-eval
        // real acima (dormant por construção, gated ['live'] que nunca tem a infra). Aqui roda
        // DE VERDADE toda semana no staging. O comando faz SKIP honesto (exit 0) se sem
        // chave/contexto — nunca inventa score. appendOutputTo deixa o trend JSON visível.
        // 07:00 pra não disputar DB com drift-sentinel (dom 06:00) nem recall-eval (dom 06:30).
        //
        // TRANSPORTE (ADR 0318 + pattern nightly-floor ADR 0279): o comando persiste o report
        // em storage/app/governance/ragas-real-eval-latest.json; o host CT 100 (cron dom 08:30
        // BRT, scripts/tests/ct100-ragas-publish.sh) faz merge no trend e publica na órfã
        // governance/ragas-real-trend — o scorecard SDD mede ragas_real_uptime de lá.
        //
        // Pisos NÃO vêm mais por flag aqui (US-COPI-136): o dono único é
        // `thresholds_regressao` em governance/jana-ragas-real-baseline.json, lido pelo
        // comando em runtime. Manter as flags aqui seria régua paralela — duas fontes
        // dizendo o mesmo número até o dia em que divergem. Hoje: faithfulness 0.65 ·
        // answer_relevancy 0.75 · context_recall 0.36 (medido menos margem; "start lower,
        // tighten iteratively"), todos alertando em REGRESSÃO real, não no 0.80 aspiracional.
        //
        // ⚠️ MEDIDO 2026-07-17 (US-COPI-140): este schedule NUNCA disparou sozinho —
        // nada invoca `schedule:run` no CT 100 (0 ocorrências em todo cron do host;
        // container sem cron/supervisord; /etc/periodic/* vazios). O gate
        // environments(['staging']) casa — APP_ENV do container É staging — mas o
        // scheduler não roda: os números do baseline vieram de runs MANUAIS. Vale
        // igual pro recall-eval acima — são os 2 ÚNICOS schedules de staging do arquivo.
        //
        // CONTRASTE que prova que o defeito é só o invocador do CT 100 (não o Kernel,
        // não o comando, não o gate): o irmão jana:drift-sentinel é ->environments(['live'])
        // e RODA semanal em prod, no horário (log copiloto-ai: 2026-07-05 06:01:29 e
        // 2026-07-12 06:01:27, mock_mode:false). Prod tem scheduler (cron do hPanel);
        // o CT 100 não.
        //
        // INVOCADOR REAL (decisão [W] 2026-07-17, caminho A): scripts/tests/ct100-jana-evals.sh,
        // cron dom 06:00 no host do CT 100. Esta declaração aqui é a INTENÇÃO (cadência,
        // ambiente, racional) — quem dispara é o cron. Custo aceito do caminho A: agenda
        // em 2 lugares. Se um dia o CT 100 ganhar `schedule:run`, este entry volta a ser
        // o invocador e o cron sai.
        //
        // Ver gaps_conhecidos.eval_nao_roda_sozinho + _errata_2026_07_17 no baseline, e
        // US-COPI-140 (que carrega a errata dos números: NÃO tente deduzir o raio de
        // `schedule:run` lendo este arquivo — o app registra 82 eventos e MÓDULOS
        // registram os seus; a autoridade é Event::runsInEnvironment() no runtime).
        $schedule->command('jana:ragas-real-eval --json')
            ->weeklyOn(0, '07:00')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['staging'])
            ->appendOutputTo(storage_path('logs/ragas-real-eval.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule jana:ragas-real-eval FALHOU — faithfulness/relevancy real abaixo ' .
                    'do baseline OU corpus/OPENAI inacessível. Ver storage/logs/ragas-real-eval.log. ' .
                    'Baseline honesto em governance/jana-ragas-real-baseline.json.'
                );
            });

        // Bug #4 BUGS-MCP-SYNC-2026-05-13 — mcp:tasks:health-check daily 06:20 BRT.
        // Flagga tasks dormentes em mcp_tasks (stale_todo >21d, stale_blocked >30d,
        // stale_doing >7d sem commit, stale_review >5d). Roda SEM --auto-comment
        // (só relatório no log) pra não poluir as US com comentários automáticos
        // diários. Tool MCP `tasks-health` permite Claude/Wagner rodar com
        // auto_comment=true quando quiser cleanup explícito.
        // 06:20 BRT pra evitar disputa DB com health-check (06:00) e system-audit (06:15).
        $schedule->command('mcp:tasks:health-check')
            ->dailyAt('06:20')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule mcp:tasks:health-check FALHOU — investigar ' .
                    'storage/logs/laravel.log pra entries "mcp:tasks:health-check"'
                );
            });

        // US-INFRA-043 (2026-07-27) — mcp:tasks:unassigned daily 06:45 BRT.
        // Flagga US `todo` sem `cycle_id` e/ou sem `owner` — ticket que nasce órfão e
        // fica invisível no roadmap (Jana filtra por cycle_id). Eixo DIFERENTE do
        // mcp:tasks:health-check das 06:20, que mede staleness (tempo sem movimento):
        // uma US pode ser fresquinha pro health-check e órfã desde o nascimento.
        //
        // A sentinela existia desde 2026-06-24 (#3302) com Pest e ZERO invocadores —
        // varredura contada: 14 ocorrências, 7 arquivos, nada em Kernel/workflow/.claude.
        // Máquina órfã é bug, não neutralidade (proibicoes.md §"Sempre fazer").
        //
        // ADVISORY de propósito (sem --strict): com ≥50 pendências medidas em
        // 2026-07-27, ligar o ratchet agora seria o anti-padrão foundation-ratchet.
        // O valor deste cron é a SÉRIE no log — é ela que, com o tempo, permite ao [W]
        // decidir com mordida provada se promove a --strict (ADR 0336). A visibilidade
        // diária de quem lê o brief vem do TasksSemDonoBriefLineService (6x/dia).
        //
        // Slot 06:45: 06:15 disputado (4), 06:20/06:30/06:35 ocupados — canon em
        // memory/reference/feedback-cron-slot-06h15-brt-disputado.md (verificado hoje).
        //
        // ── 2026-08-04 — REMOVIDO o ->onOneServer(). CAUSA NÃO ESTABELECIDA. ────────
        // Medido em prod (Hostinger), `grep "mcp:tasks:unassigned" storage/logs/laravel.log
        // | grep -o "2026-..-.. [0-9:]*" | sort | uniq -c`, 8 dias 07-28..08-04: a série
        // tem 2 buracos — 07-29 e 08-04 — sem NENHUM registro.
        //
        // O comando loga INCONDICIONALMENTE no fim do handle(), então "sem linha" = não
        // completou. E `grep -c "mcp:tasks:unassigned FALHOU"` = 0: o onFailure abaixo
        // nunca disparou, porque ele só cobre exit != 0 e é CEGO a "nunca começou" —
        // inclusive ao caso em que o próprio schedule:run morre (o comando roda in-process,
        // sem runInBackground).
        //
        // Descartado com evidência: deploy (`schedule:list` em prod, 2026-08-04, lista
        // `45 6 * * *`; e `gh run list --workflow=deploy.yml` não tem run na janela dos
        // 2 dias) · disco (`df -h`: 75% usado, 5,4T livres) · OOM (nenhum fatal/memory no
        // log em 06:40-06:55 dos 2 dias; memory_limit CLI = 3072M pra ~672 linhas).
        //
        // NÃO descartado — e é por isso que este ->onOneServer() sai: comparando os
        // DOIS únicos comandos com log incondicional, o vizinho mcp:tasks:health-check
        // (06:20) fez 12/12 dias e este fez 6/8, e a ÚNICA diferença estrutural entre
        // eles era o ->onOneServer(). Não é prova (Fisher 1-cauda = 0,1474 com n=8), mas
        // ele é uma via de SKIP SILENCIOSO dependente de cache (CACHE_DRIVER=file) e não
        // tem função aqui: um único host roda schedule:run com APP_ENV=live (o cron do
        // hPanel — memory/requisitos/Infra/AUDITORIA-OPS-DR-2026-07.md; no CT 100 o
        // schedule:run é 0, medido 2026-07-17 em memory/requisitos/Jana/SPEC.md).
        // Mesmo que um 2º host surgisse, rodar 2× é inócuo: o comando é SELECT + log.
        //
        // Isto é uma MITIGAÇÃO QUE DISCRIMINA, não um conserto de causa conhecida: se os
        // buracos persistirem sem o onOneServer, a causa está noutro lugar e o dado passa
        // a valer. NÃO fecha a visibilidade — nada hoje ALARMA quando o cron falta, e o
        // cron-watchdog.mjs põe os schedules Laravel fora do eixo 1 (sem API de liveness).
        // Heartbeat em DB é a opção que fecharia, e é decisão [W].
        // Ver memory/sessions/2026-08-04-cron-unassigned-buraco-na-serie.md.
        //
        // Diverge de propósito do passo 2 do canon do slot (que prescreve "sempre"
        // onOneServer) — desvio declarado lá, no mesmo PR.
        $schedule->command('mcp:tasks:unassigned')
            ->dailyAt('06:45')
            ->timezone('America/Sao_Paulo')
            ->environments(['live'])
            ->withoutOverlapping(60)
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule mcp:tasks:unassigned FALHOU — US órfãs deixam de ser ' .
                    'contadas; investigar entries "mcp:tasks:unassigned" em laravel.log'
                );
            });

        // Auditoria Jana 2026-12-22 (L5) — dois medidores que existiam sem invocador.
        // Os dois são só leitura (SELECT + leitura de arquivo + log) e ficam ADVISORY:
        // exit 1 cai no onFailure e no log, não bloqueia nada. Promover é decisão [W].
        //
        // mcp:tasks:orphans — US-* no DB ausente de todo SPEC.md (risco de o sync
        // sobrescrever a task, ADR 0144). Medido 2026-12-22 contra o DB de produção:
        // 0 órfãs abertas em 639 US abertas (45 fechadas, ocultas por design).
        // Sem SPEC.md legível ele sai 1 (não "nenhuma órfã"). Slot 06:55 livre.
        $schedule->command('mcp:tasks:orphans')
            ->dailyAt('06:55')
            ->timezone('America/Sao_Paulo')
            ->environments(['live'])
            ->withoutOverlapping(30)
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule mcp:tasks:orphans FALHOU — há US no DB fora do SPEC ou nenhum ' .
                    'SPEC.md foi lido; ver entries "mcp:tasks:orphans" em laravel.log'
                );
            });

        // jana:reconcile --check (ADR 0237) — git == índice == settings == deploy ==
        // eval == tasks. Só --check: ele nunca cura; --heal escreve e é decisão [W].
        // Medido 2026-12-22 (CT 100, DB de produção): VERMELHO, 911 drifts —
        // tasks 907 (done sem acceptance_ref e bloqueadas por task já fechada, dívida
        // legada), index 3 (contagens do lifecycle de ADR), deploy 1. Vai ficar
        // vermelho até a dívida baixar; o valor é a série no log (linha
        // "jana:reconcile" com total_drift), não o alarme.
        // `content` fica FORA do --only: faz um `git log` por documento indexado e
        // passou de 10 min no CT 100. Incluí-lo num cron diário é outra conversa.
        // Insumo que falta (Meilisearch, SHA, config vazia) sai como drift ou exit 1,
        // nunca como verde. Slot 07:05 livre.
        $schedule->command('jana:reconcile --check --only=index,settings,deploy,eval,tasks')
            ->dailyAt('07:05')
            ->timezone('America/Sao_Paulo')
            ->environments(['live'])
            ->withoutOverlapping(30)
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule jana:reconcile --check FALHOU — drift ou reconciler em erro; ' .
                    'ver entry "jana:reconcile" (total_drift, had_error) em laravel.log'
                );
            });

        // US-COPI-100 — Brain A narrador horário do Cockpit Saúde do Ecossistema.
        // Lê snapshot via HealthSnapshotService + invoca HealthNarratorService
        // (gpt-4o-mini canônico ADR 0035) → persiste em jana_health_narratives.
        // Severity=critical escala via Log::single ALERT (mesmo padrão health-check).
        // Custo: ~R$ [redacted Tier 0]/dia (24 chamadas × R$ [redacted Tier 0]) — protegido por
        // `jana:health-check` check custo_brain_b_24h alvo ≤ R$ [redacted Tier 0]/dia.
        // Roda hourlyAt(30) pra evitar conflito com brief:generate (00 cada 3h)
        // e mcp:sync-memory (every 5min — múltiplos de 0).
        $schedule->job(new \Modules\Jana\Jobs\NarrarSaudeEcosistemaJob)
            ->hourlyAt(30)
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule NarrarSaudeEcosistemaJob FALHOU — narrativa horária pulada'
                );
            });

        // S6 F2 charter:health — drift detector daily de Page Charters.
        // Roda 06:30 BRT (após jana:health-check). Métrica M6 (anti-hallucination
        // ratchet) lê daqui pro dashboard /copiloto/admin/qualidade em F4.
        // Spec em memory/sprints/s6-charter-capterra/03-charter-pest-runner.md.
        $schedule->command('charter:health --notify')
            ->dailyAt('06:30')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule charter:health FALHOU — investigar drift de Page Charters'
                );
            });

        // Sprint 2 ADR 0123 — arquivos:health-check diário 06:30 BRT.
        // 5 sinais compliance LGPD + integridade DMS: orphan_files, dedupe_inconsistent,
        // audit_log_lag, retention_overdue, vault_encryption_ratio.
        // Defasagem de 30min do jana:health-check (06:00) pra evitar disputa de DB.
        // --alert ativa exit code 2=FAIL / 1=WARN pra integração com monitoring.
        $schedule->command('arquivos:health-check --alert')
            ->dailyAt('06:30')
            ->timezone('America/Sao_Paulo')
            ->name('arquivos-health-check-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule arquivos:health-check FALHOU — investigar storage/logs/laravel.log'
                );
            });

        // ADR 0423 — aviso ao titular (LGPD Art. 18) por e-mail/WhatsApp, diário 10:00 BRT
        // ([W] 2026-10-01: "agende o arquivos:avisar-titulares diário no Kernel").
        // Horário comercial: a mensagem chega a uma pessoa, não a um sistema. `--todos` só
        // entra em negócio que LIGOU algum canal (default desligado) — sem isso, nada sai.
        // Re-rodar é seguro: arquivo já avisado sai da janela (registrarAviso é idempotente).
        $schedule->command('arquivos:avisar-titulares --todos')
            ->dailyAt('10:00')
            ->timezone('America/Sao_Paulo')
            ->name('arquivos-avisar-titulares-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule arquivos:avisar-titulares FALHOU — investigar storage/logs/laravel.log'
                );
            });

        // Onda 3 Ops/DR (AUDITORIA-OPS-DR-2026-07) — catraca de frescor do backup.
        // `backup:run` (01:30) só CRIA o backup; nada VERIFICAVA se ele existe/está
        // fresco. spatie tem `monitor_backups` (config/backup.php: MaximumAgeInDays=1,
        // MaximumStorageInMegabytes=5000) + UnhealthyBackupWasFoundNotification via
        // mail — mas `backup:monitor` NUNCA era agendado, então a morte silenciosa
        // do backup (o mesmo modo de falha do baileys-auth backup, quebrado 6+ dias
        // sem alarme) passava batido. Daily 09:00 BRT: DEPOIS do backup:run (01:30) e
        // do cleanup (01:00), fora do pico dos health-checks (06:00-06:30).
        $schedule->command('backup:monitor')
            ->dailyAt('09:00')
            ->timezone('America/Sao_Paulo')
            ->name('backup-monitor-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule backup:monitor FALHOU (backup ausente/stale/oversized) — investigar storage/logs/laravel.log + config/backup.php monitor_backups'
                );
            });

        // Quem busca a cópia vem às 04:15; se ele parar, só o próprio servidor pode perceber.
        $schedule->command('backup:de-fora')
            ->dailyAt('09:05')
            ->timezone('America/Sao_Paulo')
            ->name('backup-de-fora-diario')
            ->withoutOverlapping()
            ->environments(['live']);

        // A cópia da madrugada de domingo passa pela conferência de restauração; falha avisa no sino.
        $schedule->command('backup:ensaiar')
            ->weeklyOn(0, '02:30')
            ->timezone('America/Sao_Paulo')
            ->name('backup-ensaiar-semanal')
            ->withoutOverlapping()
            ->environments(['live']);

        // ENFORCEMENT.md §2 #5 (Constituição Art. 7) — Drift detection cron.
        // Compara memory/requisitos/<X>/SCOPE.md.contains[] × filesystem real de
        // Modules/<X>/Http/Controllers/*. Persiste alertas idempotentes em
        // mcp_alertas_eventos (tipo=module_drift). UI consome via
        // Modules/Governance/Http/Controllers/DriftAlertsController.
        //
        // Por que daily 06:15: defesa cron complementa Mecanismo #3 (pre-commit
        // hook) — pega PRs antigos pré-SCOPE.md, branches paralelas que escaparam
        // do gate, edits SSH direto em prod (violação "mexeu, registra"). Time
        // entra em breve no MCP — drift escala N× pessoas.
        //
        // 06:15 BRT pra evitar disputa DB com jana:health-check (06:00) e ficar
        // antes do horário comercial. Exit 1 quando drift_added > 0 → Log warning
        // → cron alerting (mesmo padrão fsm:scan-drift transactions).
        $schedule->command('governance:detect-drift')
            ->dailyAt('06:15')
            ->timezone('America/Sao_Paulo')
            ->name('governance-detect-drift-daily')
            ->onOneServer()
            ->withoutOverlapping()
            ->environments(['live'])
            ->appendOutputTo(storage_path('logs/governance-drift.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule governance:detect-drift FALHOU ou DETECTOU drift — ' .
                    'investigar storage/logs/governance-drift.log e ' .
                    'mcp_alertas_eventos WHERE tipo=module_drift'
                );
            });

        // US-RB-046 — sync extrato bancário Inter D-7 (Banking API v2).
        // Roda 07:00 BRT pra ter dia anterior fechado. Idempotente via UNIQUE
        // (conta_bancaria_id, idempotency_key) em fin_extrato_lancamentos.
        $schedule->job(new \Modules\RecurringBilling\Jobs\SyncBankStatementsJob())
            ->dailyAt('07:00')
            ->withoutOverlapping()
            ->environments(['live']);

        // US-WA-VOZ-001 — Customer Memory refresh daily (2026-05-15).
        // Re-dispatcha RebuildCustomerMemoryJob pra customers com
        // last_rebuilt_at > 24h ou NULL. Idempotente. 02:00 BRT alinhado
        // com horário de baixa atividade (canal Suporte pico 12-18h BRT).
        $schedule->command('customer-memory:refresh-daily')
            ->dailyAt('02:00')
            ->timezone('America/Sao_Paulo')
            ->name('customer-memory-refresh-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule customer-memory:refresh-daily FALHOU — stats agregados ficarão stale'
                );
            });

        // US-WA-VOZ-003 — Employee Performance refresh daily (2026-05-15).
        // Re-dispatcha rebuild de scorecards. Offset 30min do customer-memory
        // pra evitar disputa DB (02:30 BRT).
        $schedule->command('employee-performance:refresh-daily')
            ->dailyAt('02:30')
            ->timezone('America/Sao_Paulo')
            ->name('employee-performance-refresh-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule employee-performance:refresh-daily FALHOU — scorecards ficarão stale'
                );
            });

        // ── ADS · 5 schedules REMOVIDOS em 2026-07-31 (decisão [W]) ──────────────
        // Eram: ads:review-decisions (15min) · ads:learn-patterns (02:00) ·
        // ads:auto-generate-tasks (9-18h úteis) · ads:plan-decisions (10min) ·
        // ads:process-brain-b (5min). Os cinco alimentavam `mcp_dual_brain_decisions`.
        //
        // POR QUE SAÍRAM, medido em prod 2026-07-30/31 (não estimado):
        //   - 36.862 linhas acumuladas, `resolved_by` em 41 (0,11%);
        //   - `pr_url NOT NULL` = 0 e `commit_sha NOT NULL` = 0 — nenhuma decisão
        //     virou PR ou commit em ~3 meses;
        //   - `outcome` em 100% no DEFAULT da coluna ('cancelled'), que o próprio
        //     DecisionPresenter exibe como "Aguardando você decidir": a fila nunca
        //     saiu do estado inicial, e sem outcome o PatternLearning não aprende.
        //   - cadência medida: +204 linhas em ~24h.
        //
        // O produtor externo (daemon systemd `ads-brain-a` no CT 100, que fazia poll
        // de /api/ads/*) foi desligado no mesmo movimento — desligar só os crons
        // deixaria a escrita em vôo pela outra ponta.
        //
        // O Governance incorpora a POLÍTICA do ADS (PolicyEngine + GovernanceRules
        // + mcp_governance_rules); o núcleo dual-brain não tem receptor e acaba.
        // Ver ADR de deprecação (supersedes 0145) + memory/requisitos/ADS/DEPRECATION-PLAN.md.

        // G1 P0 AUDIT-SENIOR-2026-05-25 §6 — D7.d LGPD purge job daily 03:00 BRT.
        // Aplica Modules/Jana/Config/retention.php sobre 7 entidades PII-relevantes
        // (Conversa, Mensagem, Sugestao, CacheSemantico, MemoriaFato, MemoriaMetrica,
        // HealthNarrative). Estratégia default `anonymize` (LGPD-preferred — preserva
        // métricas agregadas, redacta PII via PiiRedactor canônico).
        //
        // Atrás de JANA_RETENTION_ENABLED=true (default false). Wagner aprova flag=true
        // em prod biz=1 só após canary 7d (ADR 0105 sinal qualificado).
        //
        // Multi-tenant Tier 0 (ADR 0093) IRREVOGÁVEL: command itera business by business
        // via loop Business::each() explícito. NUNCA cross-tenant cleanup.
        //
        // 03:00 BRT — janela de baixa atividade, antes do horário comercial. 30min antes
        // do fsm:scan-drift (03:00 simultâneo OK — escopos diferentes), 1h antes de
        // memcofre:sync-memories conclusão (23:00 dia anterior).
        $schedule->command('jana:retention-purge')
            ->dailyAt('03:00')
            ->timezone('America/Sao_Paulo')
            ->name('jana-retention-purge-daily')
            ->withoutOverlapping(60)
            ->environments(['live'])
            ->when(fn () => (bool) config('jana.retention.enabled', false))
            ->appendOutputTo(storage_path('logs/jana-retention.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule jana:retention-purge FALHOU — D7 LGPD purge atrasou ' .
                    '(investigar storage/logs/jana-retention.log)'
                );
            });

        // Defesa em profundidade — poda preventiva de mcp_memory_documents_history.
        // Incidente 2026-06-21: o history append-only (snapshot do content inteiro por
        // mudança) inflou pra 5 GB, estourou a cota do Hostinger e o provedor REVOGOU a
        // escrita do ERP. Este cron mantém a tabela pequena DESDE O INÍCIO: por
        // document_id: TETO DURO de 20 versões por doc, idade ignorada (git é a fonte
        // canônica — ADR 0061). De 6 em 6h (não mais diário) pra trimar bursts de
        // governança ANTES de reinflar a cota Hostinger — reincidência 2026-06-26:
        // janela de 90d blindava o burst, tabela voltou a 5,2 GB e revogou INSERT do ERP.
        $schedule->command('jana:memory-history-prune')
            ->everySixHours()
            ->timezone('America/Sao_Paulo')
            ->name('jana-memory-history-prune-6h')
            ->withoutOverlapping(60)
            ->environments(['live'])
            ->appendOutputTo(storage_path('logs/jana-memory-history-prune.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule jana:memory-history-prune FALHOU — mcp_memory_documents_history ' .
                    'pode voltar a inflar (investigar storage/logs/jana-memory-history-prune.log)'
                );
            });

        // MEM-FASE8 — esquecimento semanal (domingo 03:00).
        // Remove bloat (hits=0, >30d) + expirados (valid_until >90d) + órfãos MCP.
        // Soft-delete por padrão. Hard-delete LGPD só via comando manual com --hard.
        $schedule->command('copiloto:cleanup-memoria')
            ->weeklyOn(0, '03:00')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule MEM-FASE8 (copiloto:cleanup-memoria) FALHOU'
                );
            });

        // MCP sync-memory — rede de proteção pra webhook GitHub.
        // Webhook (SyncMemoryWebhookController) já roda pull-safe + sync a cada
        // push em main; este cron cobre falhas (timeout/network) e drift de
        // filesystem-vs-DB (admin fez git pull manual e esqueceu o sync).
        // Idempotente: só re-indexa quando sha de arquivo muda.
        $schedule->command('mcp:sync-memory --reason=cron')
            ->everyFiveMinutes()
            ->withoutOverlapping(10)
            ->environments(['live'])
            ->appendOutputTo(storage_path('logs/mcp-cron.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule mcp:sync-memory FALHOU'
                );
            });

        // MCP tasks:sync — rede de proteção pra task sync (US-FIN-043 incident 2026-05-21).
        // Webhook handler (SyncMemoryWebhookController::handle) chama
        // TaskParserService::syncAll() quando SPEC.md muda — mas se o webhook
        // retornar 5xx (env stale, network), as tasks NUNCA chegam no DB MCP.
        // Cron everyTenMinutes cobre essa falha. Idempotente: parser usa hash do SPEC.
        $schedule->command('mcp:tasks:sync')
            ->everyTenMinutes()
            ->withoutOverlapping(15)
            ->environments(['live'])
            ->appendOutputTo(storage_path('logs/mcp-tasks-cron.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule mcp:tasks:sync FALHOU — tasks SPEC.md podem nao estar no DB'
                );
            });

        // GAP D7 #2 (auditoria memoria-senior 2026-05-15) — Freshness pipeline ativo.
        // Complementa `mcp:sync-memory` (every5min): classifica docs em 4 níveis
        // (FRESH/WARM/STALE/CRITICAL), detecta drift DB↔git, alerta CRITICAL em
        // mcp_alertas_eventos (idempotente por dia) e dispatcha ReindexarDocumentoJob
        // pros stale/drift (max 50/execução, queue jana-index).
        // Daily 04:30 BRT pra não conflitar com backup:run (01:30), Brief Brain B
        // (cron hourly) nem sync-memory (every5min). Exit code 1 quando CRITICAL > 0
        // pra cron enviar alerta operacional.
        $schedule->command('jana:freshness-check --alert --reindex --limit=50')
            ->dailyAt('04:30')
            ->timezone('America/Sao_Paulo')
            ->onOneServer()
            ->withoutOverlapping(20)
            ->environments(['live'])
            ->appendOutputTo(storage_path('logs/jana-freshness.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule jana:freshness-check FALHOU — docs memory podem estar STALE/CRITICAL'
                );
            });

        // NOTA: a detecção de drift de settings/embedder do Meilisearch NÃO tem cron
        // próprio — é o MeilisearchSettingsDriftChecker (Modules/Governance, ADR 0216)
        // que roda no `governance:audit --all --notify` já agendado abaixo. Cura =
        // `php artisan jana:meilisearch-setup`.

        // MEM-MULTI-1 (auditoria seed 2026-05-28) — re-seed ADRs → jana_memoria_facts
        // diário. Sem este schedule os fatos de ADR ficavam STALE: nova ADR aceita /
        // ADR supersedida não viravam fato pesquisável até alguém rodar o command na mão.
        //
        // 04:45 BRT escolhido de propósito: DEPOIS do jana:freshness-check (04:30) que
        // reindexa docs STALE/drift no Meilisearch, e bem depois do último ciclo de
        // mcp:sync-memory (every5min — withoutOverlapping protege se o sync ainda estiver
        // rodando). Idempotente (upsert por source_slug), safe pra cron diário.
        // --type=all cobre adr+spec+reference numa passada.
        $schedule->command('copiloto:seed-adrs --type=all')
            ->dailyAt('04:45')
            ->timezone('America/Sao_Paulo')
            ->name('copiloto-seed-adrs-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->appendOutputTo(storage_path('logs/copiloto-seed-adrs.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule copiloto:seed-adrs FALHOU — fatos de ADR podem ficar STALE ' .
                    '(investigar storage/logs/copiloto-seed-adrs.log)'
                );
            });

        // COPI-26 fix (incidente 2026-06-20) — ProfileDistiller NUNCA foi agendado:
        // `->destilar()` tinha ZERO call sites, então jana_business_profile só tinha
        // 3 seeds one-off (biz 1/4/164) que envelheceram >7d e acendiam o check
        // `profile_distiller_drift` no jana:health-check (06:00). A sentinela
        // (L-OP-002) estava CORRETA — vigiava um job de manutenção que nunca rodava.
        // Este schedule é o job que faltava.
        //
        // 04:50 BRT: DEPOIS de copiloto:seed-adrs (04:45) e jana:freshness-check (04:30),
        // ANTES do jana:health-check (06:00) reavaliar o check. Bem dentro da janela 7d.
        // Multi-tenant Tier 0 (ADR 0093): o command itera business by business EXPLÍCITO.
        // ~76 chamadas LLM/dia (~$0,02). withoutOverlapping(15) cobre run lento (76 × ~3s).
        $schedule->command('jana:profile-distill')
            ->dailyAt('04:50')
            ->timezone('America/Sao_Paulo')
            ->name('jana-profile-distill-daily')
            ->withoutOverlapping(15)
            ->environments(['live'])
            ->appendOutputTo(storage_path('logs/jana-profile-distill.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule jana:profile-distill FALHOU — jana_business_profile pode ficar ' .
                    'STALE (profile_distiller_drift acende no jana:health-check 06:00)'
                );
            });

        // Sprint 1 — Daily Brief (ADR 0091, camada L7 da Constituição V2).
        // Gera o brief 6x/dia em horário comercial PT-BR (07/11/14/17/20/23h).
        // Custo médio: $0.05/run × 6 = $0.30/dia. Cap diário no command.
        $schedule->command('brief:generate')
            ->cron('0 7,11,14,17,20,23 * * *')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping(10)
            ->environments(['live'])
            ->appendOutputTo(storage_path('logs/brief-cron.log'))
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('copiloto-ai')->error(
                    'Schedule brief:generate FALHOU — mantém snapshot anterior'
                );
            });

        // US-WA-335 — prazo de resposta, mensagem agendada e conversa parada. Só mexe em empresa que
        // ligou cada função; sem nenhuma, é uma consulta e acabou.
        $schedule->command('whatsapp:atendimento-rotina')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::error('Schedule whatsapp:atendimento-rotina FALHOU — prazo e mensagem agendada podem atrasar');
            });

        // US-WA-076 (ADR 0142 §5) — ProcessRemindersJob a cada minuto.
        // Varre `whatsapp_reminders` com status='pending' + due_at<=now() +
        // notified_at IS NULL, publica Centrifugo em `user:{atendente_id}` e
        // marca notified_at. Cross-tenant (job genérico, sem session) —
        // canal Centrifugo per-user impede leak. withoutOverlapping(30) cobre
        // ~2 ciclos consecutivos pra job lento.
        $schedule->job(new \Modules\Whatsapp\Jobs\ProcessRemindersJob())
            ->everyMinute() // era de hora em hora: o lembrete das 14h05 saía às 15h (UC-CXU-44)
            ->withoutOverlapping(5)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule ProcessRemindersJob FALHOU — lembretes /lembrete podem atrasar'
                );
            });

        // US-WA-014 (ADR 0096) — Whatsapp driver health check pra detectar
        // ban Z-API/Baileys e ativar fallback automático Meta Cloud.
        // Roda a cada 6h. Pula Meta Cloud (oficial não bane).
        $schedule->command('whatsapp:health-check-all')
            ->cron('0 */6 * * *')
            ->withoutOverlapping()
            ->environments(['local', 'live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::warning(
                    'Schedule whatsapp:health-check-all FALHOU — drivers Z-API/Baileys podem estar sem fallback ativo'
                );
            });

        // US-WA-326 — régua de relacionamento por WhatsApp (aniversário e recompra), 1×/dia às 10h BRT.
        // O próprio command não faz nada com WHATSAPP_REGUA_RELACIONAMENTO_ENABLED desligado (padrão).
        $schedule->command('whatsapp:regua-relacionamento')
            ->dailyAt('10:00')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule whatsapp:regua-relacionamento FALHOU — avisos de aniversário/recompra do dia não saíram'
                );
            });

        // US-WA-078 (PR-5 CYCLE-07) — Backfill weekly auto-link Conversation→Contact CRM
        // por phone match. Webhook auto-link cobre NOVAS conversations; este cron
        // cuida das órfãs históricas e dos casos onde o Contact CRM foi cadastrado
        // DEPOIS da conv ser criada (atendente cadastrou via /contacts).
        // Segunda 03:00 BRT — horário de baixa carga + após scan-drift 03:00 sem
        // disputa por being weekly. Limit 500 protege contra business com 10k+
        // órfãs travando a janela; próxima execução pega o restante.
        $schedule->command('whatsapp:auto-link-contacts --business=all --limit=500')
            ->weeklyOn(1, '03:00')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule whatsapp:auto-link-contacts FALHOU — convs órfãs podem acumular sem Contact CRM vinculado'
                );
            });

        // ┌─ REMOVIDOS 2026-09-08 — dois agendamentos da era Baileys ────────────┐
        //
        // `whatsapp:channels-reconcile` (era */5) e `whatsapp:health-probe-channels`
        // (era daily 03:30) saíram do schedule. Medido em prod (SHA 3e9f463e54) no
        // dia da remoção — os dois só produziam falha, por causas DIFERENTES:
        //
        // 1) channels-reconcile — a ADR 0202 (2026-05-27) descomissionou o Baileys e
        //    removeu a seção `baileys` de Modules/Whatsapp/Config/config.php (ver o
        //    comentário na linha 53 de lá). O comando abre com
        //    `config('whatsapp.baileys.daemon_url')`, que passou a cair no default
        //    '' — então ele retornava FAILURE na primeira guarda, antes de qualquer
        //    trabalho. E não teria trabalho: filtra `type = whatsapp_baileys`, e em
        //    prod havia 0 canais desse tipo (os 2 vivos são whatsmeow). Rastro:
        //    14.454 linhas 'Schedule ... FALHOU' no laravel.log da janela observável.
        //
        // 2) health-probe-channels — causa OUTRA, e não é descomissionamento: a
        //    classe HealthProbeChannelsCommand existe e é dual-driver (Baileys
        //    auto-recovery + whatsmeow detect-only via WhatsmeowReconciler, ADR 0206),
        //    mas NÃO estava no `commands([...])` do WhatsappServiceProvider nem
        //    importada lá — então o schedule morria em CommandNotFoundException
        //    (226 linhas no log). Tirar do schedule não perde cobertura real, porque
        //    ela já não acontecia; perde a cobertura PRETENDIDA. Re-registrar o
        //    comando (e reagendá-lo) ou aposentá-lo de vez é decisão [W] — a perna
        //    whatsmeow dele hoje tem um vizinho vivo em `whatsmeow:health-probe`
        //    (US-WA-308, cron 3min, logo abaixo), que pode ou não torná-la redundante.
        //
        // Os dois comandos seguem REGISTRADOS e invocáveis à mão — só não são mais
        // agendados. Reviver Baileys exigiria antes reverter a ADR 0202, que hoje
        // lista 'baileys' em `forbidden_drivers` (Tier 0).
        // └──────────────────────────────────────────────────────────────────────┘

        // whatsmeow:health-probe (3 em 3 min) — fecha a lacuna que o reconciler
        // Baileys-only NÃO cobre (incidente 2026-06-18, US-WA-308): canal whatsmeow
        // "logged out from another device" sem webhook LoggedOut → channel_health
        // ficava 'healthy' e a Caixa não avisava (linha caída ~3h sem ninguém ver).
        // Probe consulta /session/status REAL e converge disconnected/banned/healthy.
        $schedule->command('whatsmeow:health-probe')
            ->everyThreeMinutes()
            ->withoutOverlapping(3)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule whatsmeow:health-probe FALHOU — queda de canal whatsmeow pode ficar invisível'
                );
            });

        // whatsapp:channel-health-snapshot (5 em 5 min) — série temporal append-only de
        // channel_health (ADR 0288): habilita uptime%/time-to-detect (SLIs) e ALERTA
        // canal-down > N min (1× por streak). Fecha o pilar de observabilidade (não
        // depende de ninguém olhar a tela).
        $schedule->command('whatsapp:channel-health-snapshot')
            ->everyFiveMinutes()
            ->withoutOverlapping(5)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule whatsapp:channel-health-snapshot FALHOU — observabilidade de canal pode estar cega'
                );
            });

        // Worker da fila `whatsapp-history` (Wagner request 2026-05-14 02h):
        // "recebe tudo de maneira rapida... depois sincroniza com o banco,
        // sempre guarda para não perder". Cron everyMinute pra processar
        // PersistHistorySyncBatchJob da tabela `jobs` (queue=database).
        //
        // --max-time=55 sai antes do próximo tick. SEM --stop-when-empty
        // (2026-06-19): o worker fica vivo os 55s pegando os batches em ~1-3s em
        // vez de morrer assim que a fila esvazia (antes: até 1min de latência pra
        // 1ª msg histórica aparecer pós-pareamento). withoutOverlapping(1) mantém
        // 1 processo/fila (respeita o limite de LSPHP do shared hosting).
        //
        // Hostinger shared hosting sem supervisor — cron é o workaround
        // padrão pra rodar queue worker.
        $schedule->command('queue:work database --queue=whatsapp-history --max-time=55 --tries=3')
            ->everyMinute()
            ->withoutOverlapping(1)
            ->environments(['live'])
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work whatsapp-history FALHOU — msgs históricas podem acumular em jobs table'
                );
            });

        // Worker da fila `whatsapp` (default do `ProcessIncomingWebhookJob`):
        // recebe webhooks Meta/Z-API/Baileys/whatsmeow + dispara persistência.
        // SEM ESTE CRON, msgs entrantes não persistem — incident 2026-05-28:
        // queue worker `whatsapp` órfão fazia tela ficar vazia mesmo com daemon
        // healthy e fix de código aplicado (PR #1825). Webhook chegava, job
        // enfileirado, ninguém executava. Worker manual processou 54 jobs em 2s.
        //
        // Hostinger shared hosting cron-based (sem supervisor). SEM --stop-when-empty
        // (2026-06-19): antes o worker morria assim que a fila esvaziava, deixando a
        // maior parte do minuto SEM worker → a msg entrante esperava o próximo tick
        // (0-60s, ~30s médio; reclamação real "~20s pra um oi" chegar na Caixa).
        // Agora fica vivo os 55s do --max-time e pega o webhook em ~1-3s. Custo:
        // poll leve do DB durante os 55s — limitado por --max-time=55 +
        // withoutOverlapping(1) (1 processo/fila → respeita LSPHP). Tries=3 cobre
        // retry transient (DB lock, OTel sidecar momentâneo).
        $schedule->command('queue:work database --queue=whatsapp --max-time=55 --tries=3')
            ->everyMinute()
            ->withoutOverlapping(1)
            ->environments(['live'])
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work whatsapp FALHOU — msgs recebidas podem ficar órfãs em jobs table'
                );
            });

        // Worker da fila `whatsapp-audio` (auditoria Whatsapp, lote 3): drena o TranscribeAudioJob,
        // que ia para `default` e só andava com `queue.backlog_worker_enabled` ligado.
        //
        // Fila própria porque a transcrição espera até 60s do Whisper: na `whatsapp` ela bateria no
        // corte de 60s do worker e seguraria as mensagens entrantes. --timeout=75 casa com o $timeout
        // do job e fica abaixo do retry_after=90; withoutOverlapping(3) cobre 55s + 75s de um job em
        // curso. --stop-when-empty: áudio é esporádico e até 1min de espera serve, então o processo
        // não fica vivo à toa no Hostinger.
        $schedule->command('queue:work database --queue=whatsapp-audio --stop-when-empty --max-time=55 --timeout=75 --tries=2')
            ->everyMinute()
            ->withoutOverlapping(3)
            ->environments(['live'])
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work whatsapp-audio FALHOU — transcrição de áudio pode ficar parada na jobs table'
                );
            });

        // Worker das demais filas database (audit 2026-07-02): nfe (fiscal,
        // prioridade), default (syncs operacionais), customer-memory /
        // employee-performance / jana-index / copiloto-memoria (rebuilds
        // idempotentes). Sem este worker, ~48k jobs acumularam desde 14/mai
        // (NFC-e auto-emission nunca rodou, memória Jana nunca extraiu fatos,
        // rebuilds diários empilhando).
        //
        // GATE: config('queue.backlog_worker_enabled') default FALSE — ligar
        // ANTES de purgar o backlog stale dispararia efeitos indesejados
        // (NFC-e retroativa, links WhatsApp de semanas atrás pra cliente real,
        // syncs bancários ×1000 = rate limit). Sequência canônica: deploy →
        // `jobs:purge-represados --execute` (Wagner aprova dry-run antes) →
        // QUEUE_BACKLOG_WORKER_ENABLED=true no .env.
        //
        // Mesmo pattern dos workers whatsapp: --max-time=55 + everyMinute +
        // withoutOverlapping(1) = 1 processo vivo (respeita LSPHP shared hosting).
        if (config('queue.backlog_worker_enabled')) {
            $schedule->command('queue:work database --queue=nfe,default,customer-memory,employee-performance,jana-index,copiloto-memoria --max-time=55 --tries=3')
                ->everyMinute()
                ->withoutOverlapping(1)
                ->environments(['live'])
                ->runInBackground()
                ->onFailure(function () {
                    \Illuminate\Support\Facades\Log::channel('single')->error(
                        'Schedule queue:work backlog (nfe/default/memórias) FALHOU — jobs vão voltar a represar na jobs table'
                    );
                });
        }

        // Worker da fila `backups` (Onda 2 da migracao do Backup): drena o
        // RunBackupJob despachado pela tela /backup.
        //
        // POR QUE FILA PROPRIA, e NAO `default`: quem drena `default` e o worker de
        // backlog logo acima, que esta atras de `queue.backlog_worker_enabled` (default
        // FALSE, com sequencia propria de liberacao). Um backup despachado pra `default`
        // ficaria parado na tabela `jobs` ate alguem ligar aquele gate — ou seja, o
        // backup nao aconteceria, em silencio. A fila `backups` so recebe job recem-
        // despachado por acao humana na tela, entao nao tem o risco de backlog stale
        // que justifica aquele gate, e por isso este worker NAO e gated.
        //
        // withoutOverlapping(30) casa com o $timeout=1800 do job: enquanto um backup
        // roda, o tick seguinte nao sobe um segundo worker. Hostinger e shared hosting
        // sem supervisor — cron e o workaround padrao (mesmo pattern dos workers acima).
        $schedule->command('queue:work database --queue=backups --max-time=55 --tries=1')
            ->everyMinute()
            ->withoutOverlapping(30)
            ->environments(['live'])
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work backups FALHOU — backup pedido na tela pode ficar parado na jobs table'
                );
            });

        // Worker da fila `attendance-import` REMOVIDO (Essentials lote 8, G1): o import de presenca
        // cedeu ao Ponto (ADR 0014 emenda) e `/hrm/import-attendance` e 301; ninguem mais despacha
        // o ImportarPresencaJob, que saiu junto.

        // Worker da fila `sales-import` (thread 05 de Vendas, decisão D2 de [W] 2026-10-02):
        // drena o ImportarVendasJob, despachado pela tela /import-sales quando a planilha
        // passa de `config('sells.import.limite_sincrono')` linhas.
        //
        // POR QUE FILA PROPRIA — mesma razao de `backups` acima: quem
        // drena `default` esta atras de `queue.backlog_worker_enabled`, e `default` esta na
        // lista do `jobs:purge-represados`. NAO gated: so recebe job recem-despachado por
        // acao humana. withoutOverlapping(15) casa com o $timeout=900 do job.
        $schedule->command('queue:work database --queue=sales-import --max-time=55 --tries=1')
            ->everyMinute()
            ->withoutOverlapping(15)
            ->environments(['live'])
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work sales-import FALHOU — importacao de vendas pode ficar parada na jobs table'
                );
            });

        // Worker da fila `juridico-ocr` (2026-12-08): drena o LerProvaPorOcr, a leitura das provas do
        // escritório (US-JURIDICO-016). Antes o job ia para `default`, que só é drenada com
        // `queue.backlog_worker_enabled` ligado: com o OCR ligado em config e o gate desligado, a prova
        // ficava `pendente` para sempre, sem erro. NAO gated, mesma razão de `backups` e `sales-import`:
        // só recebe job despachado por ação humana e não está na lista do `jobs:purge-represados`.
        //
        // --timeout=120 casa com o $timeout do job. Ele passa do retry_after=90 da conexão database, mas
        // aqui não há segundo processo para reservar o job em curso: withoutOverlapping(4) cobre 55s +
        // 120s de um job em andamento, então o tick seguinte não sobe outro worker. --tries=1 casa com o
        // $tries do job: reler é ação do advogado, nunca retry automático com o documento.
        $schedule->command('queue:work database --queue=juridico-ocr --max-time=55 --timeout=120 --tries=1')
            ->everyMinute()
            ->withoutOverlapping(4)
            ->environments(['live'])
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work juridico-ocr FALHOU — leitura de prova do escritório pode ficar parada na jobs table'
                );
            });

        // Worker da fila `nfse` (auditoria NFSe, 2026-11-17): drena o EmitirNfseJob, que o
        // NfseEmissaoService despacha com ->onQueue('nfse'). Em leitura de producao de
        // 2026-11-17 nenhum dos queue:work acima lia esta fila: a primeira emissao real
        // ficaria parada na tabela `jobs` e a nota nem chegaria a ser criada.
        //
        // POR QUE ENTRADA PROPRIA, e NAO `nfse` na lista do worker de backlog: aquele worker
        // esta atras de `queue.backlog_worker_enabled` (default FALSE) — incluir `nfse` la
        // deixaria a emissao parada do mesmo jeito. E, ligado, ele divide o processo com
        // `default` e as filas de memoria; a nota esperaria atras desse backlog. Aqui o
        // usuario espera a nota sair, entao a fila tem worker proprio, vivo os 55s (sem
        // --stop-when-empty, como o `whatsapp`). NAO gated: so recebe job despachado por
        // acao humana, sem backlog stale, e nao esta na lista do `jobs:purge-represados`.
        //
        // --timeout=85: a emissao tenta ate 3x com Http::timeout(30) e backoff 1+2+4s
        // (pior caso ~97s). O default do worker (60s) cortaria o job na 2a tentativa; acima
        // de 85 passaria o retry_after=90 da conexao database. Se o pior caso estourar, o job
        // volta como tentativa seguinte e reenvia o MESMO nº de DPS (retomarPendente), sem
        // nota em dobro. --tries=3 casa com o $tries do job. withoutOverlapping(5) cobre
        // 55s + 85s de um job em curso: 1 processo por vez (respeita o LSPHP do Hostinger).
        $schedule->command('queue:work database --queue=nfse --max-time=55 --timeout=85 --tries=3')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->environments(['live'])
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work nfse FALHOU — emissao de NFS-e pode ficar parada na jobs table'
                );
            });

        // Worker da fila `rb_webhooks` (auditoria RecurringBilling 2026-11-19, achado a2):
        // drena o ProcessAsaasWebhookJob e o ProcessInterWebhookJob, que o AsaasWebhookController
        // e o InterWebhookController despacham com ->onQueue('rb_webhooks'). Nenhum queue:work
        // acima lia esta fila: o evento ficava `processed=false` e a fatura nao virava paga.
        //
        // Medido em producao em 2026-11-19 (so leitura): QUEUE_CONNECTION=database, 0 jobs nesta
        // fila, 0 em failed_jobs e `pg_webhook_events` vazia — nao ha backlog para o worker
        // drenar, entao ele nasce sem flag. O credito do Asaas so e lancado na transicao da
        // fatura para paga (ProcessAsaasWebhookJob, mesmo lote): reentrega e retry nao somam.
        //
        // POR QUE ENTRADA PROPRIA, e NAO na lista do worker de backlog: aquele esta atras de
        // `queue.backlog_worker_enabled` (default FALSE). --tries=3 casa com o $tries dos dois
        // jobs; o $timeout default (60s) cobre a chamada ao banco. withoutOverlapping(5):
        // 1 processo por vez (LSPHP do Hostinger).
        $schedule->command('queue:work database --queue=rb_webhooks --max-time=55 --tries=3')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->environments(['live'])
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work rb_webhooks FALHOU — pagamento recebido pelo webhook do RecurringBilling pode ficar parado na jobs table'
                );
            });

        // Worker da fila `paymentgateway` (auditoria PaymentGateway L0, 2026-11-19): drena
        // ProcessarWebhookPixInterJob, ProcessarWebhookBcbPixJob e RetryOrphanWebhookJob, que
        // fazem ->onQueue('paymentgateway'). Nenhum queue:work acima lia esta fila — mesmo
        // defeito da `nfse` (2026-11-17): o webhook de PIX pago entraria na tabela `jobs` e a
        // baixa da cobrança nunca aconteceria.
        //
        // Antes de agendar, leitura de produção em 2026-11-19 (QUEUE_CONNECTION=database):
        // 0 jobs com queue='paymentgateway' e 0 em failed_jobs. Sem backlog parado, ligar o
        // worker não processa nenhuma baixa antiga de uma vez (regra de valor, decisão B10).
        //
        // Entrada PRÓPRIA pela mesma razão da `nfse`: o worker de backlog está atrás de
        // `queue.backlog_worker_enabled` (default FALSE). NÃO gated: a fila só recebe job
        // despachado por webhook do banco ou pelo cron de órfãos (este, atrás de flag).
        // --tries=3 casa com o $tries dos dois jobs de PIX; withoutOverlapping(5) deixa
        // 1 processo por vez (LSPHP do Hostinger).
        $schedule->command('queue:work database --queue=paymentgateway --max-time=55 --tries=3')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->environments(['live'])
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work paymentgateway FALHOU — baixa de cobranca por webhook pode ficar parada na jobs table'
                );
            });

        // US-WA-082 — Cleanup nonces antigos (>24h) da tabela webhook_nonces.
        // Replay window é 5min, mas mantemos 24h por margem segurança vs time
        // skew + audit forense. Após 24h é seguro deletar (replay já seria
        // rejeitado pelo REPLAY_WINDOW_SECONDS no middleware).
        $schedule->command('whatsapp:cleanup-webhook-nonces')
            ->hourly()
            ->withoutOverlapping()
            ->environments(['live']);

        // US-WA-084 — Cleanup jobs presos na fila `whatsapp-history` (>6h
        // default). Worker crashou mid-flight ou jobs órfãos consumindo queue
        // depth sem progresso → backpressure dispararia 429 sem necessidade.
        $schedule->command('whatsapp:jobs-cleanup-stale')
            ->hourly()
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule whatsapp:jobs-cleanup-stale FALHOU — backpressure pode disparar falso-positivo'
                );
            });

        // REMOVIDO 2026-09-08 — `whatsapp:daemon-source-drift-check` (era weekly
        // segunda 09:00 BRT) vigiava o drift do source do daemon Baileys no CT 100.
        // Mesma causa do (1) acima: a ADR 0202 (2026-05-27) descomissionou aquele
        // daemon e removeu a config que o comando lê, então ele saía com exit 1 em
        // toda execução (medido em prod no dia da remoção; 128 linhas no log).
        // O comando segue registrado e invocável à mão. O sentinela irmão que NÃO
        // depende do daemon Baileys — `whatsapp:auth-state-drift-check`, logo abaixo
        // — continua agendado e não foi tocado.

        // whatsapp:auth-state-drift-check — daily 03h BRT
        // Detecta orphans (instance_id sem channel), banned/inactive rows
        // residuais, e stale >90d (sinal de major bump não-purgado).
        //
        // Por que daily 03h: incident 2026-05-15 catalogou que auth_state
        // 6.x → 7.x produziu 103 rows corrompidas que travaram daemon. Com
        // detection daily, alerta cai em ≤24h se algum drift novo aparecer.
        // Lição em [skill baileys-update-procedure §Fase 1.5].
        $schedule->command('whatsapp:auth-state-drift-check')
            ->dailyAt('03:00')
            ->timezone('America/Sao_Paulo')
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule whatsapp:auth-state-drift-check FALHOU — drift Baileys auth_state pode estar acumulando'
                );
            });

        // Secrets Governance — ADR 0215 Camada 3 (auto-validate daily).
        // Lê memory/_INDEX-SECRETS.md, valida cada secret (curl/grep/ssh),
        // atualiza status, alerta Centrifugo + Brief Jana se drift.
        // 06h BRT (após brief regenerar primeira vez do dia).
        // --auto-pr commita mudanças; --notify publica Centrifugo.
        $schedule->command('secrets:audit --auto-pr --notify')
            ->dailyAt('06:15')
            ->timezone('America/Sao_Paulo')
            ->environments(['live'])
            ->withoutOverlapping()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule secrets:audit FALHOU — secrets drift pode estar passando despercebido'
                );
            });

        // ADR 0215 Camada 1 — discovery weekly (segundas 09h BRT).
        // Procura secrets em git canon sem entry no índice.
        $schedule->command('secrets:scan')
            ->weeklyOn(1, '09:00')
            ->timezone('America/Sao_Paulo')
            ->environments(['live']);

        // ADR 0216 — Governance Drift Framework (orchestrator)
        // Slot 06:35 BRT escolhido (06:15 disputado por 4 schedules; 06:30 charter:health).
        // Roda TODOS DriftCheckers registrados em config/governance.php > drift_checkers[].
        // PR1 ships com 4 checkers: composer_audit, multi_tenant_scope, adr_link_rot, routes_zombie.
        // --notify publica governance:drift Centrifugo (consumido por Brief Jana 07h).
        // Canary 7d: roda em paralelo com schedules legacy (secrets:audit, governance:detect-drift).
        // Após 7d sem regressão, PR cleanup remove entries legacy.
        $schedule->command('governance:audit --all --notify')
            ->dailyAt('06:35')
            ->timezone('America/Sao_Paulo')
            ->environments(['live'])
            ->onOneServer()
            ->withoutOverlapping(60)
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule governance:audit FALHOU — drift detection paralisado, fallback nos checkers legacy 06:15'
                );
            });

        // Guardião 6 camadas anti-mídia-perdida — Camada 4 (retry hourly).
        // Rede de proteção pra mídia órfã (status=pending|downloading, media_url=null,
        // attempts<5, criada nos últimos 7d). Dispatcha DownloadMediaJob pra cada.
        // Observer Camada 1 já dispara no created; este cron cobre falhas onde:
        //   - Queue connection down quando Observer rodou
        //   - Daemon CT 100 offline temporariamente
        //   - Race condition entre webhook + observer
        // withoutOverlapping(30) evita 2 instâncias batendo no daemon ao mesmo tempo.
        $schedule->job(new \Modules\Whatsapp\Jobs\RetryFailedMediaDownloadsJob())
            ->hourly()
            ->withoutOverlapping(30)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule RetryFailedMediaDownloadsJob FALHOU — mídia órfã pode acumular'
                );
            });

        // Wave 3 Agent B (2026-05-15) — retry mídia inbound recente (24h) órfã.
        // Camada 4 pareada: Camada 4 só pega `status IN (pending, downloading)`.
        // Este comando é MAIS PERMISSIVO (qualquer media_url IS NULL com media_mime
        // NOT NULL, status irrelevante exceto failed_permanent) e MAIS CONSERVADOR
        // (só últimas 24h, limit 200).
        //
        // Cenário origem: 2026-05-15 09:25 BRT re-pareamento Baileys 7.x prod biz=1
        // (ROTA LIVRE) — 55 msgs history sync ficaram com `media_url=NULL` em estado
        // anômalo (status NULL ou success-sem-URL) — Camada 4 não pega; este pega.
        //
        // hourlyAt(15) pra NÃO disputar com Camada 4 (hourlyAt(0)) — minimiza
        // chance de 2 cron jobs batendo no daemon CT 100 no mesmo segundo.
        // withoutOverlapping(30) cobre run lento sem stomp do próximo tick.
        $schedule->command('whatsapp:retry-recent-media-downloads --hours=24 --limit=200')
            ->hourlyAt(15)
            ->withoutOverlapping(30)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule whatsapp:retry-recent-media-downloads FALHOU — mídia recente pode atrasar no Inbox'
                );
            });

        // Guardião 6 camadas anti-mídia-perdida — Camada 5 (scan drift daily 03:30 BRT).
        // Não corrige drift, apenas LOGA métricas (pending_count_1h/24h, failed_permanent_7d,
        // total_size_pending_bytes) pra observability. 30min após fsm:scan-drift (03:00)
        // pra evitar disputa DB. Health check Camada 6 (jana:health-check 06:00) alerta
        // se pending_count_1h > 0.
        $schedule->command('whatsapp:scan-media-drift')
            ->dailyAt('03:30')
            ->timezone('America/Sao_Paulo')
            ->name('whatsapp-scan-media-drift-daily')
            ->withoutOverlapping()
            ->environments(['live']);

        // CYCLE-07 PR-2 — SLA scan policies + alertas escalation (Gap P0 #2).
        // Itera sla_policies ativas cross-tenant, varre conversations que
        // violam threshold, dispara action (Centrifugo notify / reassign /
        // set_status). withoutOverlapping(10) cobre ~2 ciclos de 5min.
        $schedule->command('whatsapp:sla-scan --business=all')
            ->everyFiveMinutes()
            ->withoutOverlapping(10)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule whatsapp:sla-scan FALHOU — alertas SLA podem não disparar'
                );
            });

        // US-WA-021/041 (CYCLE-07 PR-3) — Snapshot diário de métricas
        // omnichannel (conversation/messages) em `whatsapp_conversation_metricas`.
        // 02:30 BRT daily, ANTES do health-check 06:00, pra dashboard
        // `/atendimento/metricas` já estar fresh quando time chega.
        // Idempotente (UPSERT) — re-run mesmo dia substitui rows.
        $schedule->command('whatsapp:metrics-aggregate')
            ->dailyAt('02:30')
            ->timezone('America/Sao_Paulo')
            ->name('whatsapp-metrics-aggregate-daily')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule whatsapp:metrics-aggregate FALHOU — dashboard /atendimento/metricas pode mostrar dados stale'
                );
            });

        // ADR 0195 Fase B — Feedback reindex semanal (rescore + INDEX.md HOT +
        // archive trimestral COLD). Domingo 03:00 BRT, depois que activity baixa
        // de fim-de-semana. Roda quieto sem PII em log (LGPD).
        $schedule->command('feedback:reindex')
            ->weeklyOn(0, '03:00')                // 0 = domingo
            ->timezone('America/Sao_Paulo')
            ->name('feedback-reindex-weekly')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule feedback:reindex FALHOU — INDEX.md pode estar stale (impacto baixo, semanal)'
                );
            });

        // US-NFE-051 (ADR 0116 caso Gold) — Distribuição DFe pra businesses com cert
        // ativo. Puxa NF-e emitidas contra meu CNPJ via NSU SEFAZ ambiente nacional.
        // 06:15 BRT (após jana:health-check 06:00). Cooldown 5min protege se cron
        // disparar duplicado.
        $schedule->command('nfebrasil:dist-dfe-puxar')
            ->dailyAt('06:15')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule nfebrasil:dist-dfe-puxar FALHOU — manifestação pode atrasar prazo SEFAZ 180d'
                );
            });

        // US-SELL-032 v2 — `fsm:scan-drift transactions` daily 03:00 BRT.
        // Detecta current_stage_id que bypassou o TransactionFsmObserver via
        // mass-update Eloquent ou DB::table writes (FsmDriftDetector compara
        // current_stage_id atual vs último to_stage_id em sale_stage_history).
        // Exit 1 → log error → alerta. ADR 0129 §Drift Detection.
        $schedule->command('fsm:scan-drift transactions')
            ->dailyAt('03:00')
            ->timezone('America/Sao_Paulo')
            ->name('fsm-scan-drift-transactions')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule fsm:scan-drift transactions FALHOU ou DETECTOU drift — ' .
                    'investigar storage/logs/laravel.log entries "FsmDriftDetector: drift detected"'
                );
            });

        // Sinal "servido" (grade v3 verificação runtime) — move contadores de
        // hits por rota do cache pra tabela route_hits (batch, único caminho de
        // escrita) + prune além da retenção. No-op barato se ROUTE_HITS_ENABLED
        // ficou false o dia todo (cache vazio). Export → JSON é manual (--write
        // no host de prod), igual governance:prod-flags.
        $schedule->command('route-hits:flush --prune')
            ->dailyAt('00:15')
            ->timezone('America/Sao_Paulo')
            ->name('route-hits-flush')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule route-hits:flush FALHOU — contadores de hits podem expirar no cache (TTL 48h) sem virar ledger'
                );
            });

        // Uso real das tarefas principais (venda balcão, cliente novo, receber título,
        // OS da oficina): agrega usabilidade_eventos por empresa e guarda o retrato do
        // dia em storage/app/usabilidade/ (fora do git). PHP puro — sem node, porque o
        // cron do Hostinger não enxerga o node (§5 2026-08-08). Falhar aqui só deixa o
        // retrato do dia sem arquivo; nenhum dado se perde (a tabela continua sendo a fonte).
        $schedule->command('usabilidade:relatorio --todas --salvar')
            ->dailyAt('00:40')
            ->timezone('America/Sao_Paulo')
            ->name('usabilidade-relatorio')
            ->withoutOverlapping()
            ->environments(['live']);

        // Bug #3 fix MCP inbox (2026-05-13) — auto-cleanup notifications stale.
        // Marca read todas as mcp_inbox_notifications unread com created_at > 7d.
        // Daily 04:00 BRT — antes do horário comercial, depois das janelas Brain B
        // (02:00 ads:learn-patterns, 03:00 fsm:scan-drift, 03:30 health-probe).
        // Multi-tenant safe (per-user via user_id, sem business_id).
        // Ver memory/requisitos/Jana/BUGS-MCP-SYNC-2026-05-13.md.
        $schedule->job(new \Modules\Jana\Jobs\Mcp\InboxAutoCleanupJob())
            ->dailyAt('04:00')
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule InboxAutoCleanupJob FALHOU — inbox notifications stale podem acumular'
                );
            });

        // ADR 0149 (ONDA 1 — 2026-05-15) — KB unificado bridge job.
        // Sincroniza mcp_memory_documents → kb_nodes incrementalmente
        // (filtro mcp_memory_documents.updated_at > kb_bridge_state.last_bridge_at).
        // Multi-tenant Tier 0: itera businesses ativos; cada biz dispatch separado.
        //
        // 15min: balance entre frescor do grafo (Wagner cria ADR, vê node em ≤15min)
        // e custo (~700 docs biz=1 + biz=4 → < 30s por run no caso incremental).
        //
        // TODO[CL]: por ora dispara só biz=1 e biz=4 explicit. Quando expandir pro
        // time MCP completo (5 pessoas), trocar pra `foreach business`. Sem afetar
        // contrato, ajuste em PR separado.
        $schedule->call(function () {
            foreach ([1, 4] as $bizId) {
                \Modules\KB\Jobs\KbBridgeFromMcpJob::dispatch($bizId, false);
            }
        })
            ->name('kb-bridge-from-mcp')
            ->everyFifteenMinutes()
            ->withoutOverlapping(10)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule KbBridgeFromMcpJob FALHOU — grafo KB pode estar stale ' .
                    '(ver kb_bridge_state.last_error por business)'
                );
            });

        // PR G (2026-05-25) G11 auditoria pós Ondas 24/25 — Backfill plano_conta_id
        // weekly pra businesses ativos. Cobre auto-criação Observer venda/compra
        // que cria Titulo sem classificação (não-Observer caminho dá DRE zerada).
        // Idempotente: só toca rows ainda NULL.
        //
        // Domingo 04:00 BRT: baixa carga, depois fsm:scan-drift (03:00) e antes
        // do horário comercial. withoutOverlapping(60) cobre business com 50k+
        // títulos (ROTA LIVRE biz=4 tinha 18054 backfilled 2026-05-20).
        $schedule->call(function () {
            try {
                $businesses = \App\Business::query()->pluck('id');
                foreach ($businesses as $bizId) {
                    \Illuminate\Support\Facades\Artisan::call('financeiro:backfill-plano-conta', [
                        '--business' => $bizId,
                    ]);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule financeiro:backfill-plano-conta FALHOU: '.$e->getMessage()
                );
            }
        })
            ->name('financeiro-backfill-plano-conta-weekly')
            ->weeklyOn(0, '04:00') // Domingo 04:00
            ->timezone('America/Sao_Paulo')
            ->withoutOverlapping(60)
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule financeiro:backfill-plano-conta FALHOU — DRE pode zerar pra business sem classificação'
                );
            });

        // US-RB-045 — Sincroniza saldo Asaas/Inter pra contas_bancarias.saldo_cached.
        // Sem este schedule, dashboard /financeiro mostra "—" (saldo_cached NULL).
        // Hourly: latência aceitável vs custo de chamadas API gateways.
        $schedule->command('rb:sync-bank-balances')
            ->hourly()
            ->withoutOverlapping()
            ->environments(['live'])
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule rb:sync-bank-balances FALHOU — saldo Asaas/Inter ficará stale no dashboard /financeiro'
                );
            });

        if ($env === 'demo') {
            //IMPORTANT NOTE: This command will delete all business details and create dummy business, run only in demo server.
            $schedule->command('pos:dummyBusiness')
                    ->cron('0 */3 * * *')
                    //->everyThirtyMinutes()
                    ->emailOutputTo($email);
        }
    }

    /**
     * Register the Closure based commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');
        require base_path('routes/console.php');
    }
}
