<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * O cartão do motor que envolve UM título a receber, para aparecer dentro do título na
 * Visão Unificada do financeiro (o financeiro aprova sem sair da tela). Só leitura.
 *
 * Como a tarefa referencia títulos: as fontes de cobrança (`CobrancaVencidosFonte`,
 * `AtrasoPrevistoFonte`, `TituloGrandeVencendoFonte`) e o pedido do dono pela conversa
 * (`CobrancaPedidaPeloDono`) gravam `explicacao.titulos` como mapa id do título => valor em
 * aberto. É essa a referência lida aqui (a mesma que a ação usa para preparar a mensagem).
 *
 * Ordem da resposta:
 *  1. título de outra empresa, apagado ou inexistente: null (o controller responde 404);
 *  2. título a pagar: nada (o motor só cobra título a receber);
 *  3. título suspeito na conferência (`ConferenciaDeCobrancas::motivosDoTitulo`): os
 *     motivos, sem cartão de cobrança, porque o motor não cobra esse título até o dono conferir;
 *  4. proposta pendente do grupo tratado que inclui o título (a mais nova);
 *  5. senão, a tarefa decidida mais recente (aprovada, parqueada ou recusada) nos últimos
 *     {@see self::DIAS_DECIDIDA} dias, para mostrar em que pé está (esperando o cliente etc.);
 *  6. senão, nada.
 *
 * Grupo de controle nunca aparece, como na tela do motor: mostrar ao financeiro qual título
 * ficou de fora de propósito estragaria a medição (ADR 0496 item 1).
 *
 * Tier 0 (ADR 0093): `business_id` vem de quem chama (a sessão, no controller) e entra em
 * toda consulta, além do escopo global do model.
 */
final class CartaoDoTitulo
{
    /** Quantos dias depois da decisão o cartão continua aparecendo no título. */
    public const DIAS_DECIDIDA = 30;

    /** Teto de tarefas lidas por título (o filtro de texto já corta quase tudo). */
    private const LIMITE_TAREFAS = 100;

    public function __construct(
        private readonly ConferenciaDeCobrancas $conferencia = new ConferenciaDeCobrancas,
    ) {}

    /**
     * @return array{titulo_id: int, tipo: string, suspeito: list<array{motivo: string, rotulo: string, explicacao: string}>, tarefa: ?Tarefa, outros_titulos: int}|null
     */
    public function procurar(int $businessId, int $tituloId, CarbonImmutable $hoje): ?array
    {
        if ($businessId <= 0 || $tituloId <= 0) {
            return null;
        }
        $tipo = $this->tipoDoTitulo($businessId, $tituloId);
        if ($tipo === null) {
            return null;
        }
        $vazio = ['titulo_id' => $tituloId, 'tipo' => $tipo, 'suspeito' => [], 'tarefa' => null, 'outros_titulos' => 0];
        if ($tipo !== 'receber') {
            return $vazio;
        }

        $suspeito = $this->conferencia->motivosDoTitulo($businessId, $tituloId, $hoje);
        if ($suspeito !== []) {
            return array_merge($vazio, ['suspeito' => $suspeito]);
        }

        $tarefa = $this->tarefaDoTitulo($businessId, $tituloId);
        if ($tarefa === null) {
            return $vazio;
        }
        $titulos = (array) ($tarefa->explicacao['titulos'] ?? []);

        return array_merge($vazio, ['tarefa' => $tarefa, 'outros_titulos' => max(0, count($titulos) - 1)]);
    }

    /** 'receber' | 'pagar' | outro; null = não é desta empresa, foi apagado ou não existe. */
    private function tipoDoTitulo(int $businessId, int $tituloId): ?string
    {
        if (! Schema::hasTable('fin_titulos')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo
        $q = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('id', $tituloId);
        if (Schema::hasColumn('fin_titulos', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $tipo = $q->value('tipo');

        return $tipo !== null ? (string) $tipo : null;
    }

    private function tarefaDoTitulo(int $businessId, int $tituloId): ?Tarefa
    {
        // O id do título é chave do mapa `titulos` no JSON (sempre entre aspas): o LIKE só corta
        // o volume; quem decide é a conferência exata logo abaixo.
        $candidatas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->where('explicacao', 'like', '%"'.$tituloId.'"%')
            ->where(static function ($q): void {
                $q->where('status', Tarefa::PROPOSTA)
                    ->orWhere(static function ($d): void {
                        $d->whereIn('status', [Tarefa::APROVADA, Tarefa::PARQUEADA, Tarefa::RECUSADA])
                            ->where('decidida_em', '>=', now()->subDays(self::DIAS_DECIDIDA));
                    });
            })
            ->orderByDesc('id')
            ->limit(self::LIMITE_TAREFAS)
            ->get()
            ->filter(static fn (Tarefa $t): bool => (int) $t->business_id === $businessId
                && array_key_exists($tituloId, (array) ($t->explicacao['titulos'] ?? [])));

        $proposta = $candidatas->first(static fn (Tarefa $t): bool => $t->status === Tarefa::PROPOSTA);
        if ($proposta !== null) {
            return $proposta;
        }

        return $candidatas
            ->sortByDesc(static fn (Tarefa $t): string => ($t->decidida_em?->toIso8601String() ?? '').'|'.str_pad((string) $t->id, 12, '0', STR_PAD_LEFT))
            ->first();
    }
}
