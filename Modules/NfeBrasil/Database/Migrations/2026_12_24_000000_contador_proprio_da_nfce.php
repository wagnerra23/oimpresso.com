<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A NFC-e passa a numerar por `business.numero_serie_nfce` / `ultimo_numero_nfce`. Até aqui o emissor
 * usava a série e o contador da NF-e para as duas: cada NFC-e empurrava a NF-e e abria buraco na
 * sequência dela, e o contrário também.
 *
 * As colunas já existem (o emissor antigo as usava) e podem estar com valor que não é o da sequência
 * em uso. Esta migração as alinha pelo que já foi emitido, sem reiniciar nem pular número:
 *
 *  - série da NFC-e: a da última NFC-e emitida pela matriz. Sem nenhuma, fica a que já estava
 *    configurada; se nunca foi configurada (série 1, contador 0), copia a da NF-e, que era a usada;
 *  - último número da NFC-e: o maior já usado nela (nota emitida, excluída ou faixa inutilizada). O
 *    contador que já estava na coluna só conta se for desta mesma série;
 *  - último número da NF-e: só volta atrás quando está provado que foi a NFC-e que o empurrou, ou seja,
 *    todos os números entre a última NF-e e o contador são de NFC-e desta empresa. Na dúvida fica como
 *    está: pular um número se resolve com inutilização, repetir não.
 *
 * Nota de local emissor próprio (filial) tem série própria e fica de fora. Rodar de novo não muda nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nfe_emissoes') || ! Schema::hasColumn('business', 'numero_serie_nfce')
            || ! Schema::hasColumn('business', 'ultimo_numero_nfce') || ! Schema::hasColumn('business', 'ultimo_numero_nfe')) {
            return;
        }

        DB::table('business')->select(['id'])->orderBy('id')->each(function (object $b): void {
            DB::transaction(function () use ($b): void {
                // Mesma trava do emissor (NfeService::proximoNumeroLocked).
                $negocio = DB::table('business')->where('id', $b->id)->lockForUpdate()
                    ->first(['id', 'numero_serie_nfe', 'ultimo_numero_nfe', 'numero_serie_nfce', 'ultimo_numero_nfce']);
                $novo = [...$this->nfce($negocio), ...$this->nfe($negocio)];
                if ($novo !== []) {
                    DB::table('business')->where('id', $negocio->id)->update($novo);
                }
            });
        });
    }

    public function down(): void
    {
        // Não volta: as notas emitidas depois daqui já seguem a sequência nova.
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
};
