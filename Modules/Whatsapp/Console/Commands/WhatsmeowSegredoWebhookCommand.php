<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\WebhookSegredo;
use Modules\Whatsapp\Services\Drivers\WhatsmeowDriver;
use Modules\Whatsapp\Services\Webhook\SegredoDoWebhook;

/**
 * Troca o segredo com que o daemon do WhatsApp se identifica no webhook, sem emudecer o canal (US-WA-338).
 *
 * Só mostra o que faria; `--aplicar` faz. Rodar de novo continua de onde parou, canal por canal:
 *   1. cria a chave, já aceita pelo app, e a grava no daemon; a anterior vale por mais `--janela` minutos;
 *   2. espera uma entrega real assinada (na primeira troca, o app precisa ver que o daemon assina);
 *   3. regrava a URL no daemon sem o `?wh=`; a URL anterior também vale pela janela.
 * Dentro da janela não troca de novo. Fora dela, uma nova execução é uma nova troca.
 *
 * `--reconfirmar` não cria chave: regrava no daemon a atual. É o conserto depois de restaurar o banco do
 * daemon ou de trocar a chave de cifra dele. Nunca imprime segredo.
 *
 * Passo a passo: memory/requisitos/Whatsapp/runbooks/trocar-segredo-webhook.md
 */
class WhatsmeowSegredoWebhookCommand extends Command
{
    protected $signature = 'whatsapp:whatsmeow-segredo-webhook
                            {--business=all : Empresa, ou "all"}
                            {--janela=60 : Minutos em que a chave e a URL anteriores ainda valem (mínimo 15)}
                            {--reconfirmar : Regrava no daemon a chave atual, sem criar outra}
                            {--aplicar : Executa; sem isto só mostra o que faria}';

    protected $description = 'Troca o segredo do webhook do WhatsApp no app e no daemon, aceitando o anterior por uma janela curta.';

    public function handle(WhatsmeowDriver $driver, SegredoDoWebhook $segredos): int
    {
        $empresa = (string) $this->option('business');
        $janela = (int) $this->option('janela');
        if ($empresa !== 'all' && (int) $empresa <= 0) {
            $this->error("--business='{$empresa}' inválido. Use \"all\" ou o número da empresa.");

            return self::FAILURE;
        }
        if ($janela < SegredoDoWebhook::JANELA_MINIMA) {
            $this->error('--janela precisa de pelo menos '.SegredoDoWebhook::JANELA_MINIMA.' minutos: é o tempo das retentativas do daemon.');

            return self::FAILURE;
        }

        $trava = Cache::lock('whatsapp:segredo-webhook', 600);
        if (! $trava->get()) {
            $this->error('Outra troca está em andamento.');

            return self::FAILURE;
        }

        try {
            return $this->trocar($driver, $segredos, $this->canais($empresa), $janela);
        } finally {
            $trava->release();
        }
    }

    /** @param Collection<int, Channel> $canais */
    private function trocar(WhatsmeowDriver $driver, SegredoDoWebhook $segredos, Collection $canais, int $janela): int
    {
        if ($canais->isEmpty()) {
            $this->info('Nenhum canal do WhatsApp conectado ao daemon.');

            return self::SUCCESS;
        }

        $linhas = [];
        $falhas = 0;
        foreach ($canais as $canal) {
            try {
                [$ok, $texto] = $this->canal($driver, $segredos, $canal, $janela);
            } catch (\Throwable $e) {
                // Só a classe: a mensagem do cliente HTTP pode citar o que foi enviado.
                [$ok, $texto] = [false, 'falha: '.class_basename($e)];
            }
            $falhas += $ok ? 0 : 1;
            $linhas[] = [$canal->id, $canal->business_id, mb_strimwidth((string) $canal->label, 0, 24, '…'), $texto];
        }

        $this->table(['canal', 'empresa', 'nome', 'resultado'], $linhas);
        if (! $this->option('aplicar')) {
            $this->warn('Simulação: nada mudou. Rode com --aplicar para executar.');
        }
        if ($falhas > 0) {
            $this->error("{$falhas} canal(is) com falha. A chave anterior continua valendo; rode de novo para continuar.");

            return self::FAILURE;
        }
        if ((string) config('whatsapp.whatsmeow.webhook_url_secret', '') !== '' && $this->urlAposentada($segredos)) {
            $this->info('Nenhuma empresa aceita mais o segredo na URL: WHATSMEOW_WEBHOOK_URL_SECRET já pode sair do .env.');
        }

        return self::SUCCESS;
    }

    /** @return array{0: bool, 1: string} deu certo, e o que aconteceu */
    private function canal(WhatsmeowDriver $driver, SegredoDoWebhook $segredos, Channel $canal, int $janela): array
    {
        $chave = $segredos->atual($canal);
        $aplicar = (bool) $this->option('aplicar');

        if ($this->option('reconfirmar')) {
            if ($chave === null) {
                return [true, 'sem chave para reconfirmar'];
            }

            return $aplicar ? $this->gravar($driver, $segredos, $canal, $chave, $janela) : [true, 'regravaria a chave atual'];
        }

        $gravada = $chave?->no_daemon_em !== null;
        if ($gravada && $chave->url_antiga_ate === null) {
            if (! $segredos->daemonAssina()) {
                return [true, 'chave no daemon; esperando a primeira entrega assinada para tirar o segredo da URL'];
            }

            return $aplicar ? $this->limparUrl($driver, $segredos, $canal, $chave, $janela) : [true, 'tiraria o segredo da URL'];
        }
        if ($gravada && $segredos->emJanela($chave)) {
            return [true, 'já trocado; o anterior ainda vale por alguns minutos'];
        }
        if (! $aplicar) {
            return [true, $chave !== null && ! $gravada ? 'terminaria a troca que ficou pela metade' : 'trocaria a chave'];
        }

        return $this->gravar($driver, $segredos, $canal, $chave !== null && ! $gravada ? $chave : $segredos->criar($canal), $janela);
    }

    /** @return array{0: bool, 1: string} */
    private function gravar(WhatsmeowDriver $driver, SegredoDoWebhook $segredos, Channel $canal, WebhookSegredo $chave, int $janela): array
    {
        $r = $driver->gravarChaveDoWebhook($canal, $chave->segredo);
        if (! $r['ok']) {
            return [false, 'o daemon não gravou a chave: '.($r['status'] ?? $r['reason'] ?? '?')];
        }
        $segredos->gravadaNoDaemon($chave, $janela);
        if (! $segredos->daemonAssina()) {
            return [true, 'chave gravada; rode de novo depois da próxima mensagem para tirar o segredo da URL'];
        }

        return $this->limparUrl($driver, $segredos, $canal, $chave, $janela);
    }

    /** @return array{0: bool, 1: string} */
    private function limparUrl(WhatsmeowDriver $driver, SegredoDoWebhook $segredos, Channel $canal, WebhookSegredo $chave, int $janela): array
    {
        $r = $driver->resubscribeEvents($canal);
        if (! $r['ok']) {
            return [false, 'chave gravada, mas o daemon não regravou a URL: '.($r['status'] ?? $r['reason'] ?? '?')];
        }
        $segredos->urlTrocada($chave, $janela);

        return [true, 'chave gravada e URL sem segredo; o anterior vale por mais '.SegredoDoWebhook::janela($janela).' min'];
    }

    /** @return Collection<int, Channel> canais que têm usuário no daemon */
    private function canais(string $empresa): Collection
    {
        return SegredoDoWebhook::canais()
            ->when($empresa !== 'all', fn ($q) => $q->where('business_id', (int) $empresa))
            ->whereNotIn('status', ['inactive', 'banned'])
            ->orderBy('business_id')->orderBy('id')->get()
            ->filter(fn (Channel $canal) => ! empty($canal->config_json['whatsmeow_user_token'] ?? null))
            ->values();
    }

    private function urlAposentada(SegredoDoWebhook $segredos): bool
    {
        $empresas = $this->canais('all')->pluck('business_id')->unique();

        return $empresas->every(fn ($id) => ! $segredos->urlAindaVale((int) $id));
    }
}
