<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\User;
use Illuminate\Contracts\Auth\Authenticatable as Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloValorPendencia;

/**
 * Mudança de valor de título feita por quem não é o dono espera o dono (decisão [W] 2026-12-14).
 *
 * - `precisaDoDono`: o dono (papel `Admin#{empresa}`) muda direto; qualquer outro usuário, não.
 * - `pedir`: guarda o valor novo como pendência e NÃO toca o título. Pedir de novo substitui a
 *   pendência aberta do mesmo título.
 * - `confirmar`: só o dono. Aplica o valor novo com a MESMA conta do `UnificadoController::update`
 *   (valor_aberto = max(0, valor_total − soma das baixas)). Recusa se o título não está mais
 *   como estava no pedido (outro valor, quitado ou cancelado): o dono decidiria sobre um número velho.
 * - `recusar`: só o dono. O título fica como está.
 *
 * Enquanto a pendência existe o título vale o valor antigo, então o motor cobra o antigo.
 * Tier 0: toda leitura passa pelo BusinessScope e pelo `business_id` explícito.
 */
class ValorDoTituloPeloDono
{
    /** Tabela já migrada (as leituras da tela não quebram antes do deploy da migration). */
    private static function instalada(): bool
    {
        return Schema::hasTable('fin_titulo_valor_pendencias');
    }

    public static function ehDono(?Usuario $user, int $businessId): bool
    {
        return $user !== null && method_exists($user, 'hasRole') && $user->hasRole('Admin#'.$businessId);
    }

    public function precisaDoDono(?Usuario $user, int $businessId, Titulo $titulo, float $valorNovo): bool
    {
        return ! self::ehDono($user, $businessId)
            && round($valorNovo, 2) !== round((float) $titulo->valor_total, 2);
    }

    public function pedir(Titulo $titulo, float $valorNovo, Usuario $user): TituloValorPendencia
    {
        return DB::transaction(function () use ($titulo, $valorNovo, $user) {
            TituloValorPendencia::query()
                ->where('business_id', $titulo->business_id)
                ->where('titulo_id', $titulo->id)
                ->where('status', TituloValorPendencia::PENDENTE)
                ->update(['status' => TituloValorPendencia::SUBSTITUIDO, 'updated_at' => now()]);

            return TituloValorPendencia::create([
                'business_id' => $titulo->business_id,
                'titulo_id' => $titulo->id,
                'valor_anterior' => round((float) $titulo->valor_total, 4),
                'valor_novo' => round($valorNovo, 4),
                'status' => TituloValorPendencia::PENDENTE,
                'solicitado_por' => (int) $user->getAuthIdentifier(),
            ]);
        });
    }

    /** Pendência aberta do título, ou null. */
    public function aberta(int $businessId, int $tituloId): ?TituloValorPendencia
    {
        return TituloValorPendencia::query()
            ->where('business_id', $businessId)
            ->where('titulo_id', $tituloId)
            ->where('status', TituloValorPendencia::PENDENTE)
            ->latest('id')
            ->first();
    }

    /**
     * Valor novo à espera do dono, por título (uma consulta para a página inteira).
     *
     * @param  list<int>  $tituloIds
     * @return array<int, float>
     */
    public function pendentesPorTitulo(int $businessId, array $tituloIds): array
    {
        if ($tituloIds === [] || ! self::instalada()) {
            return [];
        }

        return TituloValorPendencia::query()
            ->where('business_id', $businessId)
            ->where('status', TituloValorPendencia::PENDENTE)
            ->whereIn('titulo_id', $tituloIds)
            ->orderBy('id')
            ->get(['titulo_id', 'valor_novo'])
            ->mapWithKeys(fn (TituloValorPendencia $p) => [(int) $p->titulo_id => round((float) $p->valor_novo, 2)])
            ->all();
    }

    /**
     * Pendências abertas da empresa, para o dono decidir.
     *
     * @return list<array{id: int, titulo_id: int, numero: ?string, cliente: string, tipo: string, valor_anterior: float, valor_novo: float, solicitado_por: string, solicitado_em: ?string}>
     */
    public function abertas(int $businessId): array
    {
        if (! self::instalada()) {
            return [];
        }

        return TituloValorPendencia::query()
            ->where('business_id', $businessId)
            ->where('status', TituloValorPendencia::PENDENTE)
            ->with(['titulo' => fn ($q) => $q->where('business_id', $businessId)])
            ->orderBy('id')
            ->limit(50)
            ->get()
            ->filter(fn (TituloValorPendencia $p) => $p->titulo !== null)
            ->map(function (TituloValorPendencia $p) use ($businessId) {
                $quem = User::query()->where('business_id', $businessId)->find($p->solicitado_por);

                return [
                    'id' => (int) $p->id,
                    'titulo_id' => (int) $p->titulo_id,
                    'numero' => $p->titulo->numero,
                    'cliente' => (string) ($p->titulo->cliente_descricao ?: '—'),
                    'tipo' => (string) $p->titulo->tipo,
                    'valor_anterior' => round((float) $p->valor_anterior, 2),
                    'valor_novo' => round((float) $p->valor_novo, 2),
                    'solicitado_por' => $quem ? trim($quem->first_name.' '.$quem->last_name) : 'alguém da equipe',
                    'solicitado_em' => $p->created_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    /** @return array{ok: bool, motivo: ?string} */
    public function confirmar(int $businessId, int $pendenciaId, Usuario $dono): array
    {
        abort_unless(self::ehDono($dono, $businessId), 403, 'Só o dono confirma o valor novo de um título.');

        return DB::transaction(function () use ($businessId, $pendenciaId, $dono) {
            $p = TituloValorPendencia::query()->where('business_id', $businessId)
                ->where('status', TituloValorPendencia::PENDENTE)->lockForUpdate()->findOrFail($pendenciaId);
            $titulo = Titulo::query()->where('business_id', $businessId)->lockForUpdate()->findOrFail($p->titulo_id);

            $mudou = round((float) $titulo->valor_total, 2) !== round((float) $p->valor_anterior, 2);
            if ($mudou || in_array($titulo->status, ['quitado', 'cancelado'], true)) {
                $p->update(['status' => TituloValorPendencia::SUBSTITUIDO, 'decidido_por' => (int) $dono->getAuthIdentifier(), 'decidido_em' => now()]);

                return ['ok' => false, 'motivo' => 'O título mudou depois do pedido (valor, pagamento ou cancelamento). Nada foi alterado; peça o valor de novo se ainda for o caso.'];
            }

            // Mesma conta do UnificadoController::update.
            $valorTotal = (float) $p->valor_novo;
            $somaBaixas = (float) $titulo->baixas()->sum('valor_baixa');
            $titulo->derrubarAprovacao();
            $titulo->fill([
                'valor_total' => $valorTotal,
                'valor_aberto' => max(0, $valorTotal - $somaBaixas),
                'updated_by' => (int) $dono->getAuthIdentifier(),
            ])->save();

            $p->update(['status' => TituloValorPendencia::CONFIRMADO, 'decidido_por' => (int) $dono->getAuthIdentifier(), 'decidido_em' => now()]);

            return ['ok' => true, 'motivo' => null];
        });
    }

    public function recusar(int $businessId, int $pendenciaId, Usuario $dono): void
    {
        abort_unless(self::ehDono($dono, $businessId), 403, 'Só o dono recusa o valor novo de um título.');

        $p = TituloValorPendencia::query()->where('business_id', $businessId)
            ->where('status', TituloValorPendencia::PENDENTE)->findOrFail($pendenciaId);
        $p->update(['status' => TituloValorPendencia::RECUSADO, 'decidido_por' => (int) $dono->getAuthIdentifier(), 'decidido_em' => now()]);
    }
}
