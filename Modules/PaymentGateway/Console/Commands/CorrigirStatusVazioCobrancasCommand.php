<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\StatusDaCobrancaMigrada;

/**
 * Devolve um status válido às cobranças gravadas com status vazio.
 *
 * Origem: o backfill WR2 de 2026-06-08 gravou `'aguardando'`, fora do enum de `cobrancas.status`, e o
 * MySQL sem modo estrito guardou string vazia. Essas cobranças somem das abas da tela de Cobrança.
 *
 * O status é derivado da origem, não inventado:
 *  - `invoice`  → `rb_invoices.status` da MESMA empresa (open → emitida, overdue → vencida, paid → paga…);
 *  - `avulsa`   → `payload_gateway.firebird.situacao_boleto` (VENCIDO/EXPIRADO → vencida, senão emitida);
 *  - demais     → `emitida`.
 *
 * Simula por padrão (`--dry-run` é o comportamento sem `--aplicar`): mostra, por empresa, quantas
 * cobranças vão de vazio para cada status. Só grava com `--aplicar`. Idempotente: só toca linha que
 * ainda está com status vazio. Grava pelo Eloquent, então cada mudança entra no activity_log.
 *
 * Não dispara evento (CobrancaPaga etc.): é correção de rótulo, não pagamento novo.
 * Cobrança `avulsa` cujo título já está quitado é listada à parte para conferência: o legado diz
 * "em aberto" e o comando não inventa pagamento.
 */
class CorrigirStatusVazioCobrancasCommand extends Command
{
    protected $signature = 'paymentgateway:cobrancas-status-vazio
                            {--business= : Só esta empresa (padrão: todas)}
                            {--dry-run : Só simula (é o padrão sem --aplicar)}
                            {--aplicar : Grava a correção}';

    protected $description = 'Corrige cobranças com status vazio (valor fora do enum gravado pelo backfill WR2), derivando da origem';

    public function handle(): int
    {
        $aplicar = (bool) $this->option('aplicar') && ! (bool) $this->option('dry-run');
        $soEmpresa = $this->option('business') !== null ? (int) $this->option('business') : null;

        $this->info($aplicar ? 'APLICANDO a correção.' : 'SIMULAÇÃO — nada será gravado (use --aplicar).');

        // SUPERADMIN: comando CLI sem sessão; percorre as empresas uma a uma e toda consulta abaixo
        // é filtrada pelo business_id da vez.
        $empresas = Cobranca::query()->withoutGlobalScopes()
            ->where('status', '')
            ->when($soEmpresa !== null, fn ($q) => $q->where('business_id', $soEmpresa))
            ->distinct()->orderBy('business_id')->pluck('business_id');

        if ($empresas->isEmpty()) {
            $this->info('Nenhuma cobrança com status vazio.');

            return self::SUCCESS;
        }

        $linhas = [];
        $conferir = [];
        foreach ($empresas as $biz) {
            $biz = (int) $biz;
            $plano = $this->plano($biz);

            foreach ($plano['contagem'] as $chave => $n) {
                [$origem, $para] = explode('|', $chave);
                $linhas[] = [$biz, $origem, '(vazio)', $para, $n];
            }
            foreach ($plano['conferir'] as $id) {
                $conferir[] = [$biz, $id];
            }

            if ($aplicar) {
                DB::transaction(function () use ($biz, $plano) {
                    foreach ($plano['novo'] as $id => $status) {
                        // SUPERADMIN: CLI sem sessão; escopo explícito por business_id + status vazio (idempotência).
                        $c = Cobranca::query()->withoutGlobalScopes()
                            ->where('business_id', $biz)->where('status', '')->whereKey($id)->first();
                        if ($c !== null) {
                            $c->status = $status;
                            $c->save();
                        }
                    }
                });
            }
        }

        $this->table(['empresa', 'origem', 'antes', 'depois', 'cobranças'], $linhas);

        if ($conferir !== []) {
            $this->warn('Para conferência (título já quitado, cobrança fica emitida):');
            $this->table(['empresa', 'cobrança'], $conferir);
        }

        $this->info($aplicar ? 'Correção gravada.' : 'Simulação concluída.');

        return self::SUCCESS;
    }

    /**
     * @return array{novo: array<int, string>, contagem: array<string, int>, conferir: list<int>}
     */
    private function plano(int $biz): array
    {
        $linhas = DB::table('cobrancas as c')
            ->leftJoin('rb_invoices as i', function ($j) {
                $j->on('i.id', '=', 'c.origem_id')
                    ->on('i.business_id', '=', 'c.business_id')
                    ->where('c.origem_type', '=', 'invoice');
            })
            ->leftJoin('fin_titulos as t', function ($j) {
                $j->on('t.id', '=', 'c.origem_id')
                    ->on('t.business_id', '=', 'c.business_id')
                    ->where('c.origem_type', '=', 'avulsa');
            })
            ->where('c.business_id', $biz)
            ->where('c.status', '')
            ->orderBy('c.id')
            ->get(['c.id', 'c.origem_type', 'c.payload_gateway', 'i.status as fatura', 't.status as titulo']);

        $novo = [];
        $contagem = [];
        $conferir = [];
        foreach ($linhas as $l) {
            $status = match ($l->origem_type) {
                'invoice' => StatusDaCobrancaMigrada::deFaturaRb($l->fatura),
                'avulsa' => StatusDaCobrancaMigrada::deBoletoFirebird(
                    data_get(json_decode((string) $l->payload_gateway, true), 'firebird.situacao_boleto')
                ),
                default => 'emitida',
            };
            $novo[(int) $l->id] = $status;
            $chave = ($l->origem_type ?? '-').'|'.$status;
            $contagem[$chave] = ($contagem[$chave] ?? 0) + 1;
            if ($l->origem_type === 'avulsa' && $l->titulo === 'quitado' && $status === 'emitida') {
                $conferir[] = (int) $l->id;
            }
        }
        ksort($contagem);

        return ['novo' => $novo, 'contagem' => $contagem, 'conferir' => $conferir];
    }
}
