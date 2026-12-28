<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use App\Transaction;
use App\User;
use App\Utils\Util;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Alçada de valor do pedido de compra — US-COM-032 (decisão [W] 2026-10-26: no pedido de compra, com
 * limites de valor configuráveis por empresa — comprador, gerente, diretoria).
 *
 * Configuração em `business.common_settings['compras_alcada']` = `{ativo, comprador_ate, gerente_ate}`,
 * DESLIGADA por padrão: ninguém muda no deploy.
 *   total ≤ comprador_ate            → não precisa de aprovação
 *   comprador_ate < total ≤ gerente_ate → nível `gerente`  (permissão `compras.alcada.gerente`)
 *   total > gerente_ate              → nível `diretoria` (permissão `compras.alcada.diretoria`)
 * A diretoria também aprova o nível gerente. Quem fez o pedido e já tem a permissão do nível o aprova
 * na hora (fica registrado como aprovado por ele).
 *
 * O pedido pendente ou recusado não vira compra recebida (`bloqueiaRecebimento`). Valores comparados
 * em dez-milésimos inteiros, sem float. Tier 0: tudo pelo `$businessId` recebido.
 */
final class AlcadaDoPedido implements \App\Contracts\Compras\Alcada
{
    public const CHAVE = 'compras_alcada';

    public const PERM_GERENTE = 'compras.alcada.gerente';

    public const PERM_DIRETORIA = 'compras.alcada.diretoria';

    /** @return array{ativo: bool, comprador_ate: string, gerente_ate: string} */
    public function config(int $businessId): array
    {
        $c = ($this->settings($businessId)[self::CHAVE] ?? []);

        return [
            'ativo' => (bool) ($c['ativo'] ?? false),
            'comprador_ate' => (string) ($c['comprador_ate'] ?? '0'),
            'gerente_ate' => (string) ($c['gerente_ate'] ?? '0'),
        ];
    }

    public function definir(int $businessId, bool $ativo, string $compradorAte, string $gerenteAte): void
    {
        if (self::dm($compradorAte) < 0 || self::dm($gerenteAte) < self::dm($compradorAte)) {
            throw new InvalidArgumentException('O limite do gerente precisa ser maior ou igual ao do comprador.');
        }
        $s = $this->settings($businessId);
        $s[self::CHAVE] = ['ativo' => $ativo, 'comprador_ate' => $compradorAte, 'gerente_ate' => $gerenteAte];
        DB::table('business')->where('id', $businessId)->update(['common_settings' => json_encode($s)]);
    }

    /** Nível exigido para um total; null quando não precisa de aprovação (ou a alçada está desligada). */
    public function nivelExigido(int $businessId, string $total, ?int $pedidoId = null): ?string
    {
        $c = $this->limitesDoPedido($businessId, $pedidoId) + $this->config($businessId);
        if (! $c['ativo'] || self::dm($total) <= self::dm($c['comprador_ate'])) {
            return null;
        }

        return self::dm($total) <= self::dm($c['gerente_ate']) ? 'gerente' : 'diretoria';
    }

    /**
     * Os limites do centro de custo e da filial do pedido (US-ESTOQUE-012, regra `alcada_por_centro`, desligada por padrão).
     * Pedido com mais de um centro usa o menor limite entre eles. Vazio = vale o limite geral da empresa.
     *
     * @return array{comprador_ate?: string, gerente_ate?: string}
     */
    private function limitesDoPedido(int $businessId, ?int $pedidoId): array
    {
        if ($pedidoId === null || ! app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada($businessId, 'alcada_por_centro')) {
            return [];
        }
        $filial = (int) DB::table('transactions')->where('business_id', $businessId)->where('id', $pedidoId)->value('location_id');
        $todas = DB::table('compras_alcadas')->where('business_id', $businessId)->where(fn ($q) => $q->whereNull('location_id')->orWhere('location_id', $filial))
            ->get(['centro_custo_id', 'location_id', 'comprador_ate', 'gerente_ate']);
        $limites = [];
        foreach (array_keys(app(\App\Services\Suprimentos\CentroDeCustoDaCompra::class)->doPedido($businessId, $pedidoId)) ?: [0] as $centro) {
            // A mais específica vence: centro e filial, só centro, só filial.
            $a = $todas->filter(fn ($x) => $x->centro_custo_id === null || (int) $x->centro_custo_id === $centro)
                ->sortByDesc(fn ($x) => ($x->centro_custo_id !== null ? 2 : 0) + ($x->location_id !== null ? 1 : 0))->first();
            if ($a !== null) {
                $limites[] = $a;
            }
        }
        if ($limites === []) {
            return [];
        }
        $menor = fn (string $campo): string => collect($limites)->sortBy(fn ($l) => self::dm((string) $l->{$campo}))->first()->{$campo};

        return ['comprador_ate' => (string) $menor('comprador_ate'), 'gerente_ate' => (string) $menor('gerente_ate')];
    }

    /** Chamado quando o pedido nasce. Devolve o status gravado, ou null se não precisou. */
    public function registrar(int $businessId, int $pedidoId, int $userId): ?string
    {
        $pedido = DB::table('transactions')->where('business_id', $businessId)->where('type', 'purchase_order')
            ->where('id', $pedidoId)->first(['id', 'final_total']);
        if ($pedido === null) {
            return null;
        }
        $nivel = $this->nivelExigido($businessId, (string) $pedido->final_total, $pedidoId);
        if ($nivel === null) {
            return null;
        }
        $autor = User::where('business_id', $businessId)->find($userId);
        $jaPode = $autor !== null && $this->podeDecidir($autor, $nivel);
        $agora = now();
        // A linha de compras_aprovacoes_pedido guarda o estado ATUAL (uma por pedido). Quem guarda
        // o histórico é o activity_log: a decisão anterior vai junto, antes de ser sobrescrita.
        $anterior = DB::table('compras_aprovacoes_pedido')->where('business_id', $businessId)
            ->where('transaction_id', $pedidoId)->first(['nivel', 'status', 'valor', 'decidido_por', 'decidido_em', 'motivo']);
        DB::table('compras_aprovacoes_pedido')->updateOrInsert(
            ['business_id' => $businessId, 'transaction_id' => $pedidoId],
            ['valor' => (string) $pedido->final_total, 'nivel' => $nivel, 'status' => $jaPode ? 'aprovado' : 'pendente',
                'pedido_por' => $userId, 'decidido_por' => $jaPode ? $userId : null, 'decidido_em' => $jaPode ? $agora : null,
                'created_at' => $agora, 'updated_at' => $agora],
        );
        $this->historico($businessId, $pedidoId, 'compras_alcada_registrada', [
            'nivel' => $nivel, 'status' => $jaPode ? 'aprovado' : 'pendente', 'valor' => (string) $pedido->final_total,
            'pedido_por' => $userId, 'anterior' => $anterior === null ? null : (array) $anterior,
        ]);

        return $jaPode ? 'aprovado' : 'pendente';
    }

    public function decidir(int $businessId, int $pedidoId, User $quem, bool $aprovar, ?string $motivo = null): void
    {
        $linha = DB::table('compras_aprovacoes_pedido')->where('business_id', $businessId)->where('transaction_id', $pedidoId)->first();
        if ($linha === null || $linha->status !== 'pendente') {
            throw new InvalidArgumentException('Este pedido não está aguardando aprovação.');
        }
        if ((int) $quem->business_id !== $businessId || ! $this->podeDecidir($quem, (string) $linha->nivel)) {
            throw new InvalidArgumentException('Você não tem alçada para este valor.');
        }
        if (! $aprovar && trim((string) $motivo) === '') {
            throw new InvalidArgumentException('Diga o motivo da recusa.');
        }
        DB::table('compras_aprovacoes_pedido')->where('id', $linha->id)->update([
            'status' => $aprovar ? 'aprovado' : 'recusado', 'decidido_por' => $quem->id, 'decidido_em' => now(),
            'motivo' => $aprovar ? null : trim((string) $motivo), 'updated_at' => now(),
        ]);
        $this->historico($businessId, $pedidoId, 'compras_alcada_decidida', [
            'nivel' => (string) $linha->nivel, 'valor' => (string) $linha->valor,
            'status' => $aprovar ? 'aprovado' : 'recusado', 'decidido_por' => (int) $quem->id,
            'motivo' => $aprovar ? null : trim((string) $motivo),
        ]);
    }

    /**
     * Uma entrada nova no activity_log por evento da alçada (D4, auditoria de Compras 2026-11-05).
     * Só insere; nada aqui atualiza ou apaga entrada anterior.
     */
    private function historico(int $businessId, int $pedidoId, string $acao, array $propriedades): void
    {
        $pedido = Transaction::where('business_id', $businessId)->find($pedidoId);
        if ($pedido !== null) {
            app(Util::class)->activityLog($pedido, $acao, null, $propriedades, false, $businessId);
        }
    }

    /** Ids dos pedidos, dentre os dados, que ainda não podem virar compra recebida. */
    public function bloqueiaRecebimento(int $businessId, array $pedidoIds): array
    {
        if ($pedidoIds === []) {
            return [];
        }

        return DB::table('compras_aprovacoes_pedido')->where('business_id', $businessId)
            ->whereIn('transaction_id', array_map('intval', $pedidoIds))
            ->whereIn('status', ['pendente', 'recusado'])
            ->pluck('transaction_id')->map(fn ($id) => (int) $id)->all();
    }

    public function podeDecidir(User $u, string $nivel): bool
    {
        $tem = fn (User $x): bool => $x->can(self::PERM_DIRETORIA) || ($nivel === 'gerente' && $x->can(self::PERM_GERENTE));

        return $tem($u) || $this->titulares($u)->contains($tem);
    }

    /** De quem esta pessoa é substituta hoje. @return \Illuminate\Support\Collection<int, User> */
    private function titulares(User $u): \Illuminate\Support\Collection
    {
        $empresa = (int) $u->business_id;
        if (! app(\App\Services\Suprimentos\RegrasDeSuprimentos::class)->ligada($empresa, 'alcada_por_centro')) {
            return collect();
        }
        $hoje = now()->toDateString();

        return User::where('business_id', $empresa)->whereIn('id', DB::table('compras_alcada_substitutos')->where('business_id', $empresa)
            ->where('substituto_id', $u->id)->where('de', '<=', $hoje)->where('ate', '>=', $hoje)->pluck('titular_id'))->get();
    }

    private function settings(int $businessId): array
    {
        $s = json_decode((string) DB::table('business')->where('id', $businessId)->value('common_settings'), true);

        return is_array($s) ? $s : [];
    }

    private static function dm(string $v): int
    {
        $v = trim($v) === '' ? '0' : trim($v);
        $neg = str_starts_with($v, '-');
        [$i, $f] = array_pad(explode('.', ltrim($v, '-'), 2), 2, '');
        $n = (int) $i * 10000 + (int) substr(str_pad($f, 4, '0'), 0, 4);

        return $neg ? -$n : $n;
    }
}
