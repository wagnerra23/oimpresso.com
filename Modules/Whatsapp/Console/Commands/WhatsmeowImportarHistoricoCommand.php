<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Console\Commands;

use App\Scopes\ScopeByBusiness;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Jobs\PersistWhatsmeowHistorySyncJob;
use Modules\Whatsapp\Services\Webhook\WhatsmeowHistorySync;

/**
 * whatsapp:whatsmeow-importar-historico — traz pro oimpresso as mensagens que só ficaram
 * no histórico local do WuzAPI (`message_history.datajson`, um `events.Message` por linha).
 *
 * Origem (2026-12-10): canal de suporte biz=1 ficou deslogado 04/11→10/12; ao reparear,
 * o HistorySync não estava assinado e as mensagens ficaram só no daemon. O assinar vem no
 * PR do HistorySync; este comando recupera o que já ficou para trás.
 *
 * Padrão é SÓ CONTAR (tabela por mês: lidas, fora de conversa, fora do período, já no
 * oimpresso, a importar). `--aplicar` enfileira as novas em `PersistWhatsmeowHistorySyncJob`
 * (modo histórico: sem não-lida, sem realtime, sem regredir a última mensagem; idempotente).
 *
 * A entrada vem do CT 100 por pipe, sem arquivo no servidor:
 *   tailscale ssh root@ct100-mcp python3 - <user_id> < scripts/whatsapp/wuzapi-exportar-historico.py \
 *     | ssh <hostinger> "cd <app> && php artisan whatsapp:whatsmeow-importar-historico 11 --de=2026-11-04"
 *
 * Multi-tenant Tier 0 (ADR 0093): o canal é buscado sem scope (CLI não tem sessão) e TODO
 * job leva o `business_id` do próprio canal — nada cruza de empresa.
 *
 * @see scripts/whatsapp/wuzapi-exportar-historico.py
 */
class WhatsmeowImportarHistoricoCommand extends Command
{
    protected $signature = 'whatsapp:whatsmeow-importar-historico
                            {canal : ID do canal whatsmeow}
                            {--arquivo=- : JSONL com um events.Message por linha ("-" = entrada padrão)}
                            {--de= : Só mensagens a partir desta data (AAAA-MM-DD, fuso da empresa)}
                            {--ate= : Só mensagens até esta data, inclusive (AAAA-MM-DD)}
                            {--aplicar : Enfileira a gravação. Sem isto só conta}';

    protected $description = 'Importa o histórico guardado no WuzAPI (message_history) para o canal whatsmeow. Padrão: só conta.';

    private const LOTE_CONSULTA = 500;

    /** @var array<string, array<string, int>> */
    private array $porMes = [];

    /** @var array<string, true> */
    private array $vistos = [];

    private int $invalidas = 0;

    private int $jobs = 0;

    public function handle(): int
    {
        // SUPERADMIN: CLI sem sessão — o canal é escolhido pelo ID e cada job leva o business_id DELE.
        $canal = Channel::query()->withoutGlobalScope(ScopeByBusiness::class)->find((int) $this->argument('canal'));
        if ($canal === null || $canal->type !== Channel::TYPE_WHATSAPP_WHATSMEOW) {
            $this->error('Canal não encontrado ou não é whatsmeow.');

            return self::FAILURE;
        }

        $fuso = (string) (DB::table('business')->where('id', $canal->business_id)->value('time_zone') ?: config('app.timezone'));
        $de = $this->option('de') ? Carbon::parse((string) $this->option('de'), $fuso)->startOfDay() : null;
        $ate = $this->option('ate') ? Carbon::parse((string) $this->option('ate'), $fuso)->endOfDay() : null;
        $aplicar = (bool) $this->option('aplicar');

        $origem = (string) $this->option('arquivo');
        $fh = $origem === '-' ? STDIN : @fopen($origem, 'rb');
        if ($fh === false) {
            $this->error("Não consegui abrir {$origem}.");

            return self::FAILURE;
        }

        $pendentes = [];
        while (($linha = fgets($fh)) !== false) {
            $linha = trim($linha);
            if ($linha === '') {
                continue;
            }
            $evento = json_decode($linha, true);
            $info = is_array($evento) ? ($evento['Info'] ?? null) : null;
            $id = is_array($info) ? (string) ($info['ID'] ?? '') : '';
            $quando = is_array($info) && ! empty($info['Timestamp']) ? $this->dataDe($info['Timestamp'], $fuso) : null;
            if ($id === '' || $quando === null) {
                $this->invalidas++;

                continue;
            }
            $mes = $quando->format('Y-m');
            $this->contar($mes, 'lidas');

            if (isset($this->vistos[$id])) {
                $this->contar($mes, 'repetidas');

                continue;
            }
            $this->vistos[$id] = true;

            if (! WhatsmeowHistorySync::ehConversa((string) ($info['Chat'] ?? ''))
                || ! WhatsmeowHistorySync::temConteudo((array) ($evento['Message'] ?? []))) {
                $this->contar($mes, 'fora_de_conversa');

                continue;
            }
            if (($de !== null && $quando->lt($de)) || ($ate !== null && $quando->gt($ate))) {
                $this->contar($mes, 'fora_do_periodo');

                continue;
            }

            $pendentes[] = ['mes' => $mes, 'id' => $id, 'evento' => ['Info' => $info, 'Message' => (array) $evento['Message']]];
            if (count($pendentes) >= self::LOTE_CONSULTA) {
                $this->despachar($pendentes, $canal, $aplicar);
                $pendentes = [];
            }
        }
        if ($origem !== '-') {
            fclose($fh);
        }
        $this->despachar($pendentes, $canal, $aplicar);

        $this->relatorio($canal, $aplicar);

        return self::SUCCESS;
    }

    /** @param list<array{mes: string, id: string, evento: array}> $lote */
    private function despachar(array $lote, Channel $canal, bool $aplicar): void
    {
        if ($lote === []) {
            return;
        }
        // provider_message_id é UNIQUE global — mesma checagem que o job faz antes de gravar.
        $existentes = array_flip(DB::table('messages')
            ->whereIn('provider_message_id', array_column($lote, 'id'))
            ->pluck('provider_message_id')->all());

        $novas = [];
        foreach ($lote as $item) {
            if (isset($existentes[$item['id']])) {
                $this->contar($item['mes'], 'ja_no_oimpresso');

                continue;
            }
            $this->contar($item['mes'], 'a_importar');
            $novas[] = $item['evento'];
        }
        if (! $aplicar) {
            return;
        }
        foreach (array_chunk($novas, PersistWhatsmeowHistorySyncJob::TAMANHO_DO_PEDACO) as $pedaco) {
            PersistWhatsmeowHistorySyncJob::dispatch((int) $canal->business_id, (int) $canal->id, $canal->whatsmeowUserName(), $pedaco);
            $this->jobs++;
        }
    }

    private function relatorio(Channel $canal, bool $aplicar): void
    {
        ksort($this->porMes);
        $colunas = ['lidas', 'repetidas', 'fora_de_conversa', 'fora_do_periodo', 'ja_no_oimpresso', 'a_importar'];
        $total = array_fill_keys($colunas, 0);
        $linhas = [];
        foreach ($this->porMes as $mes => $c) {
            $linha = [$mes];
            foreach ($colunas as $col) {
                $linha[] = $c[$col] ?? 0;
                $total[$col] += $c[$col] ?? 0;
            }
            $linhas[] = $linha;
        }
        $linhas[] = array_merge(['TOTAL'], array_values($total));

        $this->table(['Mês', 'Lidas', 'Repetidas', 'Grupo/status/sem conteúdo', 'Fora do período', 'Já no oimpresso', 'A importar'], $linhas);
        if ($this->invalidas > 0) {
            $this->warn("{$this->invalidas} linha(s) sem ID ou sem data foram ignoradas.");
        }
        $this->line($aplicar
            ? "Enfileirados {$total['a_importar']} mensagens em {$this->jobs} job(s) na fila whatsapp-history."
            : 'Nada gravado. Rode de novo com --aplicar para enfileirar.');

        Log::channel('single')->info('[whatsapp.whatsmeow.importar-historico] '.($aplicar ? 'aplicado' : 'contagem'), [
            'business_id' => (int) $canal->business_id,
            'channel_id' => (int) $canal->id,
            'a_importar' => $total['a_importar'],
            'ja_no_oimpresso' => $total['ja_no_oimpresso'],
            'jobs' => $this->jobs,
        ]);
    }

    private function contar(string $mes, string $coluna): void
    {
        $this->porMes[$mes][$coluna] = ($this->porMes[$mes][$coluna] ?? 0) + 1;
    }

    private function dataDe(mixed $timestamp, string $fuso): ?Carbon
    {
        try {
            return (is_int($timestamp) || ctype_digit((string) $timestamp)
                ? Carbon::createFromTimestamp((int) $timestamp)
                : Carbon::parse((string) $timestamp))->setTimezone($fuso);
        } catch (\Throwable) {
            return null;
        }
    }
}
