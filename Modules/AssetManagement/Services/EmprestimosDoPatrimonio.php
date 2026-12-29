<?php

declare(strict_types=1);

namespace Modules\AssetManagement\Services;

use App\Contracts\Patrimonio\EmprestimoDeBens;
use App\Utils\Util;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\AssetManagement\Entities\Asset;
use Modules\AssetManagement\Entities\AssetMaintenance;
use Modules\AssetManagement\Entities\AssetTransaction;
use Modules\AssetManagement\Utils\AssetUtil;

/**
 * Bem emprestado a um contato, com prazo (US-ASSET-013). É a mesma alocação de sempre (`asset_transactions`),
 * só que quem recebe é `receiver_contact_id`; a devolução é o mesmo `revoke`.
 *
 * Livres = quantidade − (saiu − voltou) − no conserto. Só a manutenção aberta COM quantidade conta como
 * conserto: a antiga, sem quantidade, continua não mexendo no saldo. Toda gravação trava antes a linha do bem.
 */
final class EmprestimosDoPatrimonio implements EmprestimoDeBens
{
    private const ABERTAS = ['new', 'in_progress'];

    public function __construct(private readonly Util $util, private readonly AssetUtil $ajustes, private readonly AssetService $bens) {}

    public function disponivel(): bool
    {
        return true;
    }

    public function bens(int $businessId): array
    {
        $fora = DB::table('asset_transactions')->where('business_id', $businessId)->groupBy('asset_id')
            ->selectRaw("asset_id, SUM(CASE transaction_type WHEN 'allocate' THEN quantity WHEN 'revoke' THEN -quantity ELSE 0 END) as q")->pluck('q', 'asset_id');
        $conserto = DB::table('asset_maintenances')->where('business_id', $businessId)->whereIn('status', self::ABERTAS)->groupBy('asset_id')
            ->selectRaw('asset_id, SUM(COALESCE(quantidade, 0)) as q')->pluck('q', 'asset_id');

        return Asset::where('business_id', $businessId)->where('is_allocatable', 1)->orderBy('name')->limit(500)->get(['id', 'name', 'asset_code', 'quantity'])
            ->map(function (Asset $b) use ($fora, $conserto) {
                $id = (int) $b->getKey();
                $total = (float) $b->getAttribute('quantity');
                $f = round((float) ($fora[$id] ?? 0), 4);
                $c = round((float) ($conserto[$id] ?? 0), 4);

                return ['id' => $id, 'nome' => (string) $b->getAttribute('name'), 'codigo' => (string) $b->getAttribute('asset_code'), 'total' => $total, 'emprestados' => $f, 'conserto' => $c, 'livres' => max(0.0, round($total - $f - $c, 4))];
            })->values()->all();
    }

    public function abertos(int $businessId): array
    {
        return self::queryAbertos($businessId)->join('assets as b', 'b.id', '=', 'x.asset_id')->orderBy('x.allocated_upto')->orderBy('x.id')->limit(500)
            ->get(['x.id', 'b.name as bem', 'x.receiver_contact_id', 'x.transaction_datetime', 'x.allocated_upto', DB::raw('x.quantity - COALESCE(v.q, 0) as falta')])
            ->map(fn ($x) => ['id' => (int) $x->id, 'bem' => (string) $x->bem, 'contact_id' => (int) $x->receiver_contact_id, 'quantidade' => (float) $x->falta,
                'saiu_em' => substr((string) $x->transaction_datetime, 0, 10), 'prazo' => (string) $x->allocated_upto])->values()->all();
    }

    public function emConserto(int $businessId): array
    {
        return DB::table('asset_maintenances as m')->join('assets as b', fn ($j) => $j->on('b.id', '=', 'm.asset_id')->on('b.business_id', '=', 'm.business_id'))
            ->where('m.business_id', $businessId)->whereIn('m.status', self::ABERTAS)->where('m.quantidade', '>', 0)->orderBy('m.id')->limit(500)
            ->get(['m.id', 'b.name as bem', 'm.quantidade', 'm.created_at'])
            ->map(fn ($m) => ['id' => (int) $m->id, 'bem' => (string) $m->bem, 'quantidade' => (float) $m->quantidade, 'desde' => substr((string) $m->created_at, 0, 10)])->values()->all();
    }

    public function cadastrar(int $businessId, int $autorId, string $nome, int $quantidade): int
    {
        $nome = trim($nome);
        if ($nome === '' || $quantidade < 1) {
            throw new DomainException('Diga o nome do bem e quantos são.');
        }

        // O mesmo caminho do cadastro do Patrimônio: código, auditoria e campos iguais.
        return (int) $this->bens->criar(new Request(['name' => mb_substr($nome, 0, 190), 'quantity' => (string) $quantidade, 'unit_price' => 0, 'is_allocatable' => 1, 'purchase_type' => 'owned']), $businessId, $autorId)->getKey();
    }

    public function emprestar(int $businessId, int $autorId, int $bemId, int $contactId, int $quantidade, string $prazo): int
    {
        if (! Carbon::hasFormat($prazo, 'Y-m-d') || $prazo < Carbon::today()->toDateString()) {
            throw new DomainException('O prazo precisa ser de hoje em diante.');
        }
        if (! DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')->where('id', $contactId)->exists()) {
            throw new DomainException('Pessoa não encontrada nesta empresa.');
        }

        return DB::transaction(function () use ($businessId, $autorId, $bemId, $contactId, $quantidade, $prazo): int {
            $bem = $this->travar($businessId, $bemId);
            if (! $bem->getAttribute('is_allocatable')) {
                throw new DomainException('Este bem não está liberado para empréstimo.');
            }
            $this->exigirLivre($bem, $quantidade);

            return (int) AssetTransaction::create(['business_id' => $businessId, 'asset_id' => $bemId, 'transaction_type' => 'allocate', 'ref_no' => $this->referencia($businessId, 'allocation_code'),
                'receiver_contact_id' => $contactId, 'quantity' => $quantidade, 'transaction_datetime' => now(), 'allocated_upto' => $prazo, 'created_by' => $autorId])->getKey();
        });
    }

    public function devolver(int $businessId, int $autorId, int $emprestimoId, int $quantidade, int $paraConserto = 0): void
    {
        // Lido fora da transação: dentro dela, a primeira leitura sem trava congelaria o saldo antes da trava.
        $bemId = DB::table('asset_transactions')->where('business_id', $businessId)->where('transaction_type', 'allocate')->whereNotNull('receiver_contact_id')->where('id', $emprestimoId)->value('asset_id');
        if ($bemId === null) {
            throw new DomainException('Empréstimo não encontrado.');
        }
        DB::transaction(function () use ($businessId, $autorId, $emprestimoId, $quantidade, $paraConserto, $bemId): void {
            // Bem primeiro, saldo depois: a mesma ordem do empréstimo.
            $this->travar($businessId, (int) $bemId);
            $x = self::queryAbertos($businessId)->where('x.id', $emprestimoId)->first(['x.receiver_contact_id', DB::raw('x.quantity - COALESCE(v.q, 0) as falta')]);
            if ($x === null) {
                throw new DomainException('Este empréstimo já foi devolvido.');
            }
            if ($quantidade < 1 || $quantidade > (float) $x->falta + 0.00005) {
                throw new DomainException("Falta devolver {$this->n((float) $x->falta)}.");
            }
            if ($paraConserto < 0 || $paraConserto > $quantidade) {
                throw new DomainException('Para o conserto vai no máximo o que voltou.');
            }
            AssetTransaction::create(['business_id' => $businessId, 'asset_id' => (int) $bemId, 'transaction_type' => 'revoke', 'ref_no' => $this->referencia($businessId, 'revoke_code'), 'parent_id' => $emprestimoId,
                'receiver_contact_id' => (int) $x->receiver_contact_id, 'quantity' => $quantidade, 'transaction_datetime' => now(), 'created_by' => $autorId]);
            if ($paraConserto > 0) {
                $this->abrirConserto($businessId, $autorId, (int) $bemId, $paraConserto);
            }
        });
    }

    public function mandarParaConserto(int $businessId, int $autorId, int $bemId, int $quantidade): void
    {
        DB::transaction(function () use ($businessId, $autorId, $bemId, $quantidade): void {
            $this->exigirLivre($this->travar($businessId, $bemId), $quantidade);
            $this->abrirConserto($businessId, $autorId, $bemId, $quantidade);
        });
    }

    public function consertoPronto(int $businessId, int $consertoId): void
    {
        DB::transaction(function () use ($businessId, $consertoId): void {
            $m = AssetMaintenance::where('business_id', $businessId)->whereIn('status', self::ABERTAS)->where('quantidade', '>', 0)->lockForUpdate()->find($consertoId);
            if ($m === null) {
                throw new DomainException('Este conserto já foi encerrado.');
            }
            $m->update(['status' => 'completed']);
        });
    }

    /** Unidades do bem paradas no conserto. */
    public static function emConsertoDe(int $businessId, int $assetId): float
    {
        return (float) DB::table('asset_maintenances')->where('business_id', $businessId)->where('asset_id', $assetId)->whereIn('status', self::ABERTAS)->sum('quantidade');
    }

    /** Quantos empréstimos a contato deste bem ainda não voltaram por inteiro. */
    public static function abertosDe(int $businessId, int $assetId): int
    {
        return self::queryAbertos($businessId)->where('x.asset_id', $assetId)->count();
    }

    private static function queryAbertos(int $businessId): \Illuminate\Database\Query\Builder
    {
        $voltou = DB::table('asset_transactions')->where('business_id', $businessId)->where('transaction_type', 'revoke')->whereNotNull('parent_id')->groupBy('parent_id')->selectRaw('parent_id, SUM(quantity) as q');

        return DB::table('asset_transactions as x')->leftJoinSub($voltou, 'v', 'v.parent_id', '=', 'x.id')->where('x.business_id', $businessId)->where('x.transaction_type', 'allocate')
            ->whereNotNull('x.receiver_contact_id')->whereRaw('x.quantity - COALESCE(v.q, 0) > 0.00005');
    }

    private function travar(int $businessId, int $bemId): Asset
    {
        return Asset::where('business_id', $businessId)->lockForUpdate()->find($bemId) ?? throw new DomainException('Bem não encontrado nesta empresa.');
    }

    private function exigirLivre(Asset $bem, int $quantidade): void
    {
        $biz = (int) $bem->getAttribute('business_id');
        $id = (int) $bem->getKey();
        $fora = (float) DB::table('asset_transactions')->where('business_id', $biz)->where('asset_id', $id)
            ->selectRaw("COALESCE(SUM(CASE transaction_type WHEN 'allocate' THEN quantity WHEN 'revoke' THEN -quantity ELSE 0 END), 0) as q")->value('q');
        $livres = max(0.0, round((float) $bem->getAttribute('quantity') - $fora - self::emConsertoDe($biz, $id), 4));
        if ($quantidade < 1) {
            throw new DomainException('Diga quantos.');
        }
        if ($quantidade > $livres + 0.00005) {
            throw new DomainException($livres > 0 ? "Só há {$this->n($livres)} livre(s)." : 'Nenhum livre agora: tudo está emprestado ou no conserto.');
        }
    }

    private function abrirConserto(int $businessId, int $autorId, int $bemId, int $quantidade): void
    {
        AssetMaintenance::create(['business_id' => $businessId, 'asset_id' => $bemId, 'maitenance_id' => $this->referencia($businessId, 'asset_maintenance'), 'status' => 'new', 'priority' => 'medium', 'quantidade' => $quantidade, 'created_by' => $autorId]);
    }

    private function referencia(int $businessId, string $tipo): string
    {
        $prefixo = $this->ajustes->getAssetSettings($businessId)[$tipo.'_prefix'] ?? null;

        return (string) $this->util->generateReferenceNumber($tipo, $this->util->setAndGetReferenceCount($tipo, $businessId), $businessId, $prefixo);
    }

    private function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, ',', '.'), '0'), ',');
    }
}
