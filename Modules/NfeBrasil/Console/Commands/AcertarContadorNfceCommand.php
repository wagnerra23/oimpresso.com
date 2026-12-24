<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prepara a NFC-e para numerar sozinha (`nfebrasil.nfce_contador_proprio`). Sem `--aplicar` só mostra
 * o que mudaria; nada roda no deploy. Aplicar altera a numeração fiscal da empresa: peça o sim de [W],
 * rode uma empresa por vez e só depois ligue a chave.
 *
 * As colunas `business.numero_serie_nfce` e `ultimo_numero_nfce` já existem e podem estar com valor que
 * não é o da sequência em uso. O comando as alinha pelo que já foi emitido:
 *
 *  - série da NFC-e: a da última NFC-e emitida pela matriz. Sem nenhuma, fica a que já estava
 *    configurada; se nunca foi configurada (série 1, contador 0), copia a da NF-e, que era a usada;
 *  - último número da NFC-e: o maior já usado nela (nota emitida, excluída ou faixa inutilizada). O
 *    contador que já estava na coluna só conta se for desta mesma série;
 *  - último número da NF-e: só volta atrás quando está provado que foi a NFC-e que o empurrou, ou seja,
 *    todos os números entre a última NF-e e o contador são de NFC-e desta empresa. Na dúvida fica como
 *    está: pular um número se resolve com inutilização, repetir não.
 *
 * Quem emitia NFC-e em outro sistema informa o último número de lá antes. Local emissor próprio (filial)
 * tem série própria e fica de fora. Rodar de novo não muda nada.
 */
class AcertarContadorNfceCommand extends Command
{
    protected $signature = 'nfe:acertar-contador-nfce {--business= : id da empresa (obrigatório)} {--aplicar : grava; sem isto só mostra}';

    protected $description = 'Mostra (ou grava, com --aplicar) a série e o último número próprios da NFC-e de uma empresa.';

    public function handle(): int
    {
        $id = (int) $this->option('business');
        if ($id <= 0 || DB::table('business')->where('id', $id)->doesntExist()) {
            $this->error('Informe a empresa: --business=ID.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($id): void {
            // Mesma trava do emissor (NfeService::proximoNumeroLocked).
            $negocio = DB::table('business')->where('id', $id)->lockForUpdate()
                ->first(['id', 'numero_serie_nfe', 'ultimo_numero_nfe', 'numero_serie_nfce', 'ultimo_numero_nfce']);
            $novo = [...$this->nfce($negocio), ...$this->nfe($negocio)];
            foreach ($novo as $coluna => $valor) {
                $this->line("{$coluna}: {$negocio->{$coluna}} -> {$valor}");
            }
            if ($this->option('aplicar') && $novo !== []) {
                DB::table('business')->where('id', $id)->update($novo);
            }
        });
        $this->info($this->option('aplicar') ? 'Gravado.' : 'Nada foi gravado. Use --aplicar para gravar.');

        return self::SUCCESS;
    }

    /** @return array<string,int> */
    private function nfce(object $b): array
    {
        $serieAtual = (string) $b->numero_serie_nfce;
        $serie = $this->notas((int) $b->id, '65')->orderByDesc('id')->value('serie');
        if ($serie === null) {
            $configurada = (int) $b->ultimo_numero_nfce > 0 || (int) $b->numero_serie_nfce > 1;
            $serie = $configurada ? $serieAtual : (string) $b->numero_serie_nfe;
        }
        $serie = (string) $serie;
        $doContador = $serie === $serieAtual ? (int) $b->ultimo_numero_nfce : 0;

        return array_filter([
            'numero_serie_nfce' => $serie !== $serieAtual ? (int) $serie : null,
            'ultimo_numero_nfce' => max($doContador, $this->maiorUsado((int) $b->id, '65', $serie)),
        ], fn ($v) => $v !== null);
    }

    /** @return array<string,int> */
    private function nfe(object $b): array
    {
        $serie = (string) $b->numero_serie_nfe;
        $contador = (int) $b->ultimo_numero_nfe;
        $ultimaNfe = $this->notas((int) $b->id, '55')->where('serie', $serie)->exists()
            ? $this->maiorUsado((int) $b->id, '55', $serie)
            : 0;
        if ($ultimaNfe === 0 || $contador <= $ultimaNfe) {
            return [];
        }

        $daNfce = $this->notas((int) $b->id, '65')->where('serie', $serie)
            ->whereBetween('numero', [$ultimaNfe + 1, $contador])->distinct()->count('numero');

        return $daNfce === $contador - $ultimaNfe ? ['ultimo_numero_nfe' => $ultimaNfe] : [];
    }

    private function maiorUsado(int $businessId, string $modelo, string $serie): int
    {
        $emitido = (int) $this->notas($businessId, $modelo)->where('serie', $serie)->max('numero');
        $inutilizado = ! Schema::hasTable('nfe_inutilizacoes') ? 0 : (int) DB::table('nfe_inutilizacoes')
            ->where('business_id', $businessId)->where('modelo', $modelo)->where('serie', $serie)
            ->where('status', 'autorizado')->max('numero_ate');

        return max($emitido, $inutilizado);
    }

    /** Notas da matriz, inclusive as excluídas (o número continua usado). */
    private function notas(int $businessId, string $modelo): \Illuminate\Database\Query\Builder
    {
        return DB::table('nfe_emissoes')->where('business_id', $businessId)->where('modelo', $modelo)
            ->when(Schema::hasColumn('nfe_emissoes', 'location_id'), fn ($q) => $q->whereNull('location_id'));
    }
}
