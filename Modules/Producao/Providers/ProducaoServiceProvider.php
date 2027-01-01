<?php

namespace Modules\Producao\Providers;

use App\Domain\Fsm\Models\SaleStageHistory;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Modules\Producao\Console\FecharTurnoCommand;
use Modules\Producao\Jobs\CriarOsDaVendaJob;
use Modules\Producao\Services\CriarOsDaVenda;
use Modules\Producao\Entities\Ordem;
use Modules\Producao\Services\OsDaVenda;
use Modules\Producao\Services\ReservaDeInsumoDaOs;
use Modules\Producao\Services\SituacaoDaOrdem;

class ProducaoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->registerConfig();
        $this->registerTranslations();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        // Thread 04 (UC-PCV-22/36): fecha o cronômetro esquecido. A cada 15 min, sem sobreposição;
        // o comando só age depois do fim do turno de cada empresa e é idempotente. A trava da sobreposição
        // vence em 30 min (o padrão é 24 h: um processo morto segurava o fechamento o dia inteiro).
        $this->commands([FecharTurnoCommand::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('producao:fechar-turno')->everyFifteenMinutes()->withoutOverlapping(30);
        });

        // ADR 0436 (UC-FLX-01): a venda de um modelo entrou em "Aprovado" → uma OS por item, depois
        // do commit da transição. O motor grava o histórico em toda transição, de venda ou de OS.
        SaleStageHistory::created(function (SaleStageHistory $h) {
            $biz = (int) $h->business_id;
            if (app(CriarOsDaVenda::class)->deveCriar($biz, $h->to_stage_id !== null ? (int) $h->to_stage_id : null)) {
                CriarOsDaVendaJob::dispatch($biz, (int) $h->transaction_id, $h->user_id !== null ? (int) $h->user_id : null)->afterCommit();
            }
        });

        // ADR 0436: "Concluir" da venda (→ Entregue) exige as OS prontas. Roda no updating da venda,
        // dentro da transação do motor: a recusa desfaz a transição inteira.
        Transaction::updating(function (Transaction $tx) {
            if ($tx->isDirty('current_stage_id')) {
                app(OsDaVenda::class)->guardar((int) $tx->business_id, (int) $tx->id, $tx->current_stage_id !== null ? (int) $tx->current_stage_id : null);
            }
        });

        // US-PCP-031 · UC-FLX-14: a reserva do insumo da OS sob encomenda acaba quando a OS acaba (o que
        // sobrou é liberado) ou quando a venda é cancelada. Dentro da transação do motor, no `updated`.
        Ordem::updated(function (Ordem $o) {
            if ($o->wasChanged('current_stage_id') && $o->current_stage_id !== null
                && in_array(DB::table('sale_process_stages')->where('id', $o->current_stage_id)->value('key'), ['concluida', 'cancelada'], true)) {
                app(ReservaDeInsumoDaOs::class)->liberar((int) $o->business_id, (int) $o->id);
            }
        });
        Transaction::updated(function (Transaction $tx) {
            if ($tx->type === 'sell' && $tx->wasChanged('current_stage_id') && $tx->current_stage_id !== null
                && (bool) DB::table('sale_process_stages')->where('id', $tx->current_stage_id)->value('is_cancelled')) {
                // P-113: a venda cancelada cancela as OS dela. Falha aqui desfaz o cancelamento inteiro.
                app(SituacaoDaOrdem::class)->cancelarPelaVenda((int) $tx->business_id, (int) $tx->id);
                app(ReservaDeInsumoDaOs::class)->liberarDaVenda((int) $tx->business_id, (int) $tx->id);
            }
        });

        // US-PCP-025 (UC-FLX-28): pagamento gravado na venda — baixa manual, PDV ou retorno do banco que
        // cria o pagamento — tenta liberar as OS dessa venda pelo sinal. Usa a empresa do PRÓPRIO
        // pagamento (Tier 0). Falha aqui nunca derruba o pagamento, mas aparece: vai para o report()
        // e o log de erro (antes era warning, e a OS ficava aguardando sem ninguém saber por quê).
        TransactionPayment::saved(function (TransactionPayment $tp) {
            if ($tp->transaction_id === null || $tp->business_id === null || (int) $tp->is_return === 1) {
                return;
            }
            try {
                app(SituacaoDaOrdem::class)->liberarPeloSinalDaVenda((int) $tp->business_id, (int) $tp->transaction_id);
            } catch (\Throwable $e) {
                report($e);
                Log::error('producao.sinal: falha ao liberar OS pelo pagamento', ['business_id' => $tp->business_id, 'transaction_id' => $tp->transaction_id, 'erro' => $e::class]);
            }
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        // UC-FLX-33 · US-COMVIS-019: o orçamento da CV guarda o custo da hora de máquina do dia.
        $this->app->bind(\App\Contracts\Producao\CustoHoraDoPosto::class, \Modules\Producao\Services\CustoHoraDoPostoService::class);
        // A gráfica fictícia da CV cadastra as máquinas como postos do PCP sem tocar `pcp_postos` direto.
        $this->app->bind(\App\Contracts\Producao\CadastroDeMaquina::class, \Modules\Producao\Services\CadastroDeMaquinaService::class);
        // US-COMVIS-003 (decisão [W] 2026-10-26): a OS da CV entra no quadro com o roteiro padrão da empresa.
        $this->app->bind(\App\Contracts\Producao\ProgramacaoDaOs::class, \Modules\Producao\Services\ProgramacaoDoRoteiro::class);
        // US-COMVIS-005: o pós-cálculo da OS da CV lê as horas e o m² impresso apontados.
        $this->app->bind(\App\Contracts\Producao\CustoRealDaOs::class, \Modules\Producao\Services\CustoRealDaOsService::class);
        // US-COMVIS-047: a gráfica marca a manutenção da máquina e a agenda não aceita etapa naquele horário.
        $this->app->bind(\App\Contracts\Producao\ParadaDeMaquina::class, \Modules\Producao\Services\ParadasDaMaquina::class);
        // US-FIN-070 (custeio RKW): o Financeiro lê horas e troca custo-hora só por aqui.
        $this->app->bind(\App\Contracts\Producao\HorasDosPostos::class, \Modules\Producao\Services\HorasDosPostosService::class);
        // UC-FLXT-22: o interruptor da reserva de insumo na tela Fluxos (núcleo) chega aqui pelo contrato.
        $this->app->bind(\App\Contracts\Producao\ReservaDeInsumo::class, \Modules\Producao\Services\ReservaDeInsumoDaOs::class);
        // UC-CMP-15: a compra diz quais OS abertas usam o material comprado.
        $this->app->bind(\App\Contracts\Producao\OrdensDoMaterial::class, \Modules\Producao\Services\OrdensDoMaterialService::class);
        // UC-FLX-07 · UC-FLX-08: a consulta de produto (núcleo) mostra o roteiro com o setor de cada etapa.
        $this->app->bind(\App\Contracts\Producao\RoteiroDoProduto::class, \Modules\Producao\Services\RoteiroDoProdutoService::class);
        // US-COMVIS-086: quem confirma o metro real da bobina na CV divide pelas OS do arranjo aceito.
        $this->app->bind(\App\Contracts\Producao\ArranjosDaBobina::class, \Modules\Producao\Services\ArranjosDaBobinaService::class);
        // US-SELL-083 · a gaveta da venda (núcleo) mostra as OS da venda, a prova e o material, só leitura.
        $this->app->bind(\App\Contracts\Producao\ProducaoDaVenda::class, \Modules\Producao\Services\ProducaoDaVendaService::class);
        // US-ESS-024: a tarefa aponta para uma OS; a Produção diz quais OS a pessoa vê, nas quatro origens.
        $this->app->bind(\App\Contracts\Producao\OrdemDaTarefa::class, \Modules\Producao\Services\OrdemDaTarefaService::class);

        // UC-V467: editar na V3 a venda que já tem OS leva a medida nova à OS, ou recusa se ela já começou.
        $this->app->bind(\App\Contracts\Producao\OrdensDaVendaEditada::class, \Modules\Producao\Services\OrdensDaVendaEditadaService::class);
        // Onda D do gerente (US-FORJA-014): o motor da Forja lê a arte parada e o refugo por contrato do núcleo.
        // ADR 0501: a OS por item abre ao lado da conversa da Jana.
        $this->app->tag([\Modules\Producao\Services\Jana\OrdemAoLado::class], \App\Contracts\Jana\FichaAoLado::TAG);
        // UC-JUNICA-31: a OS por item pedida na conversa da Jana abre ao lado (pelo número, pela venda ou pelo cliente).
        $this->app->tag([\Modules\Producao\Services\Jana\OrdemEncontradaAoLado::class], \App\Contracts\Jana\EncontraAoLado::TAG);
        // UC-JUNICA-36: a Jana preenche o material gasto na OP, e quem faz a etapa baixa no Apontamento.
        $this->app->tag([\Modules\Producao\Services\Jana\MaterialDaOpAoLado::class], \App\Contracts\Jana\PreencheAoLado::TAG);
        $this->app->tag([
            \Modules\Producao\Services\Motor\ArteEsperandoClienteSinal::class,
            \Modules\Producao\Services\Motor\RefugoAcimaDoNormalSinal::class,
        ], \App\Contracts\Motor\SinaisDoModulo::TAG);
    }

    protected function registerConfig(): void
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('producao.php'),
        ], 'config');

        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'producao');
    }

    protected function registerTranslations(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'producao');
    }
}
