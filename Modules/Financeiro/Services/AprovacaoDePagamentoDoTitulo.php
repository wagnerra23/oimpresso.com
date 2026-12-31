<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Contracts\Financeiro\AprovacaoDePagamento;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;

/**
 * Dono único da regra de aprovar pagamento de título (Onda 21 #55 + US-FIN-028): a tela
 * (`UnificadoController::aprovar`) e o cartão da Jana passam por aqui.
 *
 * - Só título com `aprovacao_status` = pendente se aprova.
 * - Quem aprova precisa de `financeiro.titulo.aprovar` ou `superadmin`.
 * - Aprovar só grava as colunas de aprovação: nunca paga, nunca baixa, nunca muda valor,
 *   vencimento ou status do título.
 * - `business_id` vem do chamador e entra em toda consulta (Tier 0, ADR 0093); roda sem sessão.
 */
final class AprovacaoDePagamentoDoTitulo implements AprovacaoDePagamento
{
    public const SEM_PERMISSAO = 'Sem permissão pra aprovar títulos financeiros.';

    public const NAO_PENDENTE = 'Só títulos pendentes podem ser aprovados.';

    public const NAO_ENCONTRADO = 'Título não encontrado nesta empresa.';

    public const USUARIO_DE_FORA = 'O usuário que aprovou não é desta empresa.';

    /** Só com a alçada ligada na empresa (US-FIN-101). */
    public const PROPRIA_CONTA = 'Quem lançou a conta, ou mudou o valor ou o favorecido dela, não aprova. Peça a outra pessoa.';

    private const COLUNAS = ['id', 'numero', 'cliente_id', 'cliente_descricao', 'valor_aberto', 'vencimento', 'status', 'aprovacao_status'];

    public function pendentes(int $businessId, int $limite): array
    {
        if ($businessId <= 0 || ! self::instalado()) {
            return [];
        }
        $linhas = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('tipo', 'pagar')
            ->whereIn('status', ['aberto', 'parcial'])
            ->where('aprovacao_status', 'pendente')
            ->whereNull('deleted_at')
            ->orderBy('vencimento')
            ->orderBy('id')
            ->limit(max(1, $limite))
            ->get(self::COLUNAS);

        return array_values(array_map(self::linha(...), $linhas->all()));
    }

    public function titulo(int $businessId, int $tituloId): ?array
    {
        if ($businessId <= 0 || $tituloId <= 0 || ! self::instalado()) {
            return null;
        }
        $l = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('id', $tituloId)
            ->where('tipo', 'pagar')
            ->whereNull('deleted_at')
            ->first(self::COLUNAS);

        return $l !== null ? self::linha($l) : null;
    }

    public function aprovar(int $businessId, int $tituloId, int $userId): array
    {
        $user = $businessId > 0 && $userId > 0
            ? User::query()->where('business_id', $businessId)->whereKey($userId)->first()
            : null;
        if ($user === null) {
            return ['aprovado' => false, 'motivo' => self::USUARIO_DE_FORA, 'encontrado' => true];
        }

        return $this->aprovarComo($businessId, $tituloId, $user);
    }

    public function podeAprovar(?User $user): bool
    {
        return $user !== null && ($user->can('financeiro.titulo.aprovar') || $user->can('superadmin'));
    }

    /**
     * A regra inteira, com o usuário já carregado (a tela passa o usuário da sessão).
     *
     * @return array{aprovado: bool, motivo: string|null, encontrado: bool}
     */
    public function aprovarComo(int $businessId, int $tituloId, User $user): array
    {
        if (! $this->podeAprovar($user)) {
            return ['aprovado' => false, 'motivo' => self::SEM_PERMISSAO, 'encontrado' => true];
        }
        if ($businessId <= 0) {
            return ['aprovado' => false, 'motivo' => self::NAO_ENCONTRADO, 'encontrado' => false];
        }

        return DB::transaction(function () use ($businessId, $tituloId, $user): array {
            // SUPERADMIN: roda também sem sessão (motor); a empresa vem do chamador e filtra abaixo.
            $titulo = app(\Modules\Financeiro\Services\Recursos\ContasDaLoja::class)
                ->limitar(Titulo::withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId), $businessId, $user) // US-FIN-102
                ->whereKey($tituloId)
                ->lockForUpdate()
                ->first();
            if ($titulo === null) {
                return ['aprovado' => false, 'motivo' => self::NAO_ENCONTRADO, 'encontrado' => false];
            }
            if ($titulo->aprovacao_status !== 'pendente') {
                return ['aprovado' => false, 'motivo' => self::NAO_PENDENTE, 'encontrado' => true];
            }

            if (! app(\Modules\Financeiro\Services\Recursos\AlcadaDePagamento::class)->podeAprovar($titulo, (int) $user->id)) {
                return ['aprovado' => false, 'motivo' => self::PROPRIA_CONTA, 'encontrado' => true];
            }

            // forceFill: as colunas de aprovação não estão no $fillable do Titulo (de propósito —
            // nenhum form deve gravá-las), então update() as descartava EM SILÊNCIO (medido
            // 2026-11-05, Onda22AnexosPillPermissionTest).
            $titulo->forceFill([
                'aprovacao_status' => 'aprovado',
                'aprovado_by'      => (int) $user->id,
                'aprovado_at'      => now(),
                'aprovacao_motivo' => null,
            ])->save();

            return ['aprovado' => true, 'motivo' => null, 'encontrado' => true];
        });
    }

    private static function instalado(): bool
    {
        return Schema::hasTable('fin_titulos') && Schema::hasColumn('fin_titulos', 'aprovacao_status');
    }

    /** @return array{titulo_id: int, numero: string, contato_id: int|null, contato_descricao: string, valor_aberto: float, vencimento: string, status: string, aprovacao_status: string|null} */
    private static function linha(object $l): array
    {
        return [
            'titulo_id'         => (int) $l->id,
            'numero'            => (string) ($l->numero ?? ''),
            'contato_id'        => $l->cliente_id !== null ? (int) $l->cliente_id : null,
            'contato_descricao' => trim((string) ($l->cliente_descricao ?? '')),
            'valor_aberto'      => round((float) $l->valor_aberto, 2),
            'vencimento'        => substr((string) $l->vencimento, 0, 10),
            'status'            => (string) $l->status,
            'aprovacao_status'  => $l->aprovacao_status !== null ? (string) $l->aprovacao_status : null,
        ];
    }
}
