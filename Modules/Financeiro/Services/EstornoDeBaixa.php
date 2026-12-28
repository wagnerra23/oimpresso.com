<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Desfazer um recebimento ou pagamento dado no Financeiro: a regra única do app (tela 06) e da Visão Unificada.
 *
 * REGRA MESTRE (valor). Livro só de acréscimo: cada baixa ativa ganha a linha de estorno com o valor negativo
 * (principal, juros, multa e desconto), nunca se apaga nada. O restante de uma baixa em partes do app, ainda em
 * aberto, volta para este lançamento; a soma de valor_total não muda. Na baixa em partes da Visão Unificada o
 * pedaço recebido é um lançamento próprio: ele reabre com o valor dele, ao lado do que já estava em aberto.
 *
 * Só o dinheiro volta: o que foi abatido por devolução, encontro de contas, perda ou desconto (MEIOS_FORA_DO_CAIXA)
 * continua abatido, e o lançamento reabre pelo que resta (UC-VLOJ-241).
 *
 * Quem chama trava o título (lockForUpdate) e abre a transação. Tier 0: o título já vem da empresa conferida.
 */
final class EstornoDeBaixa
{
    /** Histórico do lançamento, o mesmo do app. */
    public const LOG = 'financeiro.app';

    public static function podeEstornar(?User $user, string $tipo): bool
    {
        return $user !== null && ($user->can('superadmin')
            || $user->can($tipo === 'receber' ? 'financeiro.contas_receber.baixar' : 'financeiro.contas_pagar.pagar'));
    }

    /** Por que não dá para desfazer por aqui, ou null. */
    public function recusa(Titulo $t): ?string
    {
        $recebe = $t->tipo === 'receber';
        if (self::excluido($t) || $t->status !== 'quitado') {
            return $recebe ? 'Este lançamento ainda não foi recebido.' : 'Este lançamento ainda não foi pago.';
        }
        $ativas = self::baixasAtivas((int) $t->id);
        if ($ativas->contains(fn ($b) => $b->transaction_payment_id !== null)) {
            return 'Pagamento registrado na venda ou compra: retorne por lá.';
        }
        // O boleto do título também pagou a venda: retornar só aqui reabriria o que o banco já recebeu.
        if ($t->origem === 'venda' && $ativas->contains(fn ($b) => $b->cobranca_id !== null)) {
            return 'O banco já recebeu esta venda: cancele o recebimento na venda, no computador.';
        }
        if ($ativas->isNotEmpty() && $ativas->every(fn ($b) => self::semDinheiro($b))) {
            return 'Este lançamento foi baixado por devolução, acerto ou desconto, sem dinheiro: desfaça por lá.';
        }
        // Quitada por acordo, não por dinheiro: reabrir só ela cobraria duas vezes, aqui e na parcela nova.
        $grupo = app(AgrupamentoDeTitulos::class)->doTitulo((int) $t->business_id, (int) $t->id);
        if ($grupo !== null && $grupo['papel'] === 'origem') {
            return "Esta parcela está em {$grupo['numero']}: desfaça por lá.";
        }

        return null;
    }

    /**
     * @throws DomainException com o motivo, quando não dá para desfazer (quem chama desfaz a transação)
     */
    public function estornar(Titulo $t, User $user, string $onde, ?string $motivo = null): void
    {
        if (($recusa = $this->recusa($t)) !== null) {
            throw new DomainException($recusa);
        }
        $bizId = (int) $t->business_id;
        $recebe = $t->tipo === 'receber';
        $meta = (array) ($t->metadata ?? []);
        $total = (int) round(((float) $t->valor_total) * 100);
        $junta = '';

        if (! empty($meta['restante_id'])) {
            $resto = Titulo::withTrashed()->where('business_id', $bizId)->whereKey((int) $meta['restante_id'])->lockForUpdate()->first();
            if ($resto !== null && ! self::excluido($resto)) {
                if ($resto->status !== 'aberto' || self::centavosBaixados((int) $resto->id) > 0) {
                    throw new DomainException("O restante (lançamento #{$resto->id}) já foi " . ($recebe ? 'recebido' : 'pago') . ': retorne ele antes.');
                }
                $metaR = (array) ($resto->metadata ?? []);
                $metaR['juntado_em'] = (int) $t->id;
                $resto->fill(['metadata' => $metaR])->save();
                self::cancelar($resto, $user, "Juntado de volta ao lançamento #{$t->id}");
                self::historico($resto, $user, "Juntado de volta ao lançamento #{$t->id} (retorno do pagamento parcial)");
                $total += (int) round(((float) $resto->valor_total) * 100);
                $this->juntarAprovacao($t, $resto, $total !== (int) round(((float) ($meta['valor_antes_parcial'] ?? 0)) * 100));
                $junta = "; o restante #{$resto->id} voltou para este lançamento";
            }
            unset($meta['restante_id'], $meta['valor_antes_parcial']);
            // UC-VLOJ-626: a parte com multa e juros recebida no app; desfeita, a parcela volta a dever desde a data de antes.
            if (isset($meta[RecebimentoComAcrescimo::ANTES])) {
                $ate = $meta[RecebimentoComAcrescimo::ANTES]['ate'] ?? null;
                unset($meta[RecebimentoComAcrescimo::ANTES]);
                $meta += $ate === null ? [] : [\App\Services\Loja\AcrescimoPorAtraso::PAGO_ATE => $ate];
            }
        }

        // Pedaço de uma baixa em partes com multa e juros: a parcela de onde saiu volta a dever desde a data de antes.
        if (isset($meta[RecebimentoComAcrescimo::ANTES]) && $t->titulo_pai_id !== null) {
            $pai = Titulo::where('business_id', $bizId)->whereKey($t->titulo_pai_id)->lockForUpdate()->first();
            if ($pai !== null) {
                RecebimentoComAcrescimo::desmarcarPagoAte($pai, $t);
            }
            unset($meta[RecebimentoComAcrescimo::ANTES]);
        }

        $datas = [];
        $abatido = 0;
        foreach (self::baixasAtivas((int) $t->id) as $b) {
            if (self::semDinheiro($b)) {
                $abatido += (int) round(((float) $b->valor_baixa) * 100);

                continue;
            }
            TituloBaixa::create([
                'business_id' => $bizId,
                'titulo_id' => $t->id,
                'conta_bancaria_id' => $b->conta_bancaria_id,
                'valor_baixa' => -1 * (float) $b->valor_baixa,
                'juros' => -1 * (float) $b->juros,
                'multa' => -1 * (float) $b->multa,
                'desconto' => -1 * (float) $b->desconto,
                'data_baixa' => CarbonImmutable::today()->toDateString(),
                'meio_pagamento' => $b->meio_pagamento,
                'idempotency_key' => (string) Str::uuid(),
                'estorno_de_id' => $b->id,
                'observacoes' => "Estorno {$onde} (retornar " . ($recebe ? 'a receber' : 'a pagar') . ')' . ($motivo !== null ? ": {$motivo}" : ''),
                'created_by' => $user->id,
            ]);
            $datas[] = implode('/', array_reverse(explode('-', substr((string) $b->data_baixa, 0, 10))));
        }
        $reais = fn (int $c) => sprintf('%d.%02d', intdiv($c, 100), $c % 100);
        $t->fill(['metadata' => $meta, 'valor_total' => $reais($total), 'valor_aberto' => $reais(max(0, $total - $abatido)),
            'status' => $abatido > 0 ? 'parcial' : 'aberto', 'updated_by' => $user->id])->save();
        self::historico($t, $user, ($recebe ? 'Retornado a receber' : 'Retornado a pagar')
            . ' (baixa de ' . (implode(', ', array_unique($datas)) ?: '—') . " desfeita{$junta})" . ($motivo !== null ? ". Motivo: {$motivo}" : ''));
    }

    private static function semDinheiro(object $baixa): bool
    {
        return in_array($baixa->meio_pagamento, TituloBaixa::MEIOS_FORA_DO_CAIXA, true);
    }

    public static function excluido(Titulo $t): bool
    {
        return $t->trashed() || $t->status === 'cancelado';
    }

    /** Baixas que valem: nem estorno, nem estornadas. */
    public static function baixasAtivas(int $tituloId): Collection
    {
        return DB::table('fin_titulo_baixas as b')->where('b.titulo_id', $tituloId)->whereNull('b.estorno_de_id')
            ->whereNotExists(fn ($e) => $e->from('fin_titulo_baixas as e')->whereColumn('e.estorno_de_id', 'b.id'))
            ->orderBy('b.id')->get();
    }

    public static function centavosBaixados(int $tituloId): int
    {
        return (int) round(self::baixasAtivas($tituloId)->sum(fn ($b) => (float) $b->valor_baixa) * 100);
    }

    public static function cancelar(Titulo $t, User $user, ?string $motivo): void
    {
        $meta = (array) ($t->metadata ?? []);
        $meta['motivo_exclusao'] = $motivo;
        $meta['status_antes_exclusao'] = (string) $t->status;
        $t->fill(['status' => 'cancelado', 'metadata' => $meta, 'updated_by' => $user->id])->save();
    }

    public static function historico(Titulo $t, User $user, string $texto): void
    {
        activity(self::LOG)->performedOn($t)->causedBy($user)
            ->tap(fn ($a) => $a->business_id = (int) $t->business_id)
            ->log($texto);
    }

    /**
     * O sim dado ao valor de antes não cobre outro valor (UC-FUNI-26): se o restante mudou, ou ficou sem o sim,
     * o lançamento inteiro volta a pendente.
     */
    private function juntarAprovacao(Titulo $t, Titulo $resto, bool $mudouValor): void
    {
        if (in_array($resto->getAttribute('aprovacao_status'), ['pendente', 'rejeitado'], true)) {
            $t->forceFill(['aprovacao_status' => 'pendente', 'aprovado_by' => null, 'aprovado_at' => null, 'aprovacao_motivo' => null]);
        } elseif ($mudouValor) {
            $t->derrubarAprovacao();
        }
    }
}
