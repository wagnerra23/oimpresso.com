<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Orcamento;

/**
 * Orçamento grande sai só com o comercial e o financeiro (US-COMVIS-044). Acima do valor que a empresa definiu, mandar o
 * link ao cliente e criar a OS esperam as duas aprovações, de pessoas diferentes. A aprovação vale para aquele total:
 * mudou o valor, aprova de novo. Orçamento já aprovado antes de a função ser ligada não é barrado.
 * Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class DuasAprovacoes
{
    public const PAPEIS = ['comercial' => 'comvis.material.manage', 'financeiro' => 'financeiro.access'];

    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    /** @return array{precisa: bool, limite: float|null, feitas: array<string, int>, faltam: list<string>} */
    public function situacao(int $businessId, Orcamento $orc): array
    {
        $limite = $this->recursos->ligado($businessId, 'aprovacao_dupla') ? $this->recursos->config($businessId, 'aprovacao_dupla')['limite'] ?? null : null;
        $precisa = $limite !== null && (float) $orc->total > (float) $limite && in_array($orc->status, ['rascunho', 'enviado'], true);
        $feitas = ! $precisa ? [] : DB::table('comvis_aprovacoes')->where('business_id', $businessId)->where('orcamento_id', $orc->id)->where('total', $orc->total)
            ->orderBy('id')->pluck('user_id', 'papel')->map(fn ($u) => (int) $u)->all();

        return ['precisa' => $precisa, 'limite' => $limite === null ? null : (float) $limite, 'feitas' => $feitas, 'faltam' => $precisa ? array_values(array_diff(array_keys(self::PAPEIS), array_keys($feitas))) : []];
    }

    /** O que a tela mostra: o que falta e quem já deu. @return array{faltam: list<string>, feitas: list<array{papel: string, nome: string, eu: bool}>} */
    public function paraTela(int $businessId, Orcamento $orc, ?int $userId): array
    {
        $s = $this->situacao($businessId, $orc);
        $nomes = $s['feitas'] === [] ? [] : DB::table('users')->where('business_id', $businessId)->whereIn('id', $s['feitas'])->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)])->all();

        return ['faltam' => $s['faltam'], 'feitas' => array_map(fn (string $papel, int $id) => ['papel' => $papel, 'nome' => $nomes[$id] ?? 'outra pessoa', 'eu' => $id === $userId], array_keys($s['feitas']), $s['feitas'])];
    }

    /** Duas pessoas ativas, uma que aprova pelo comercial e outra pelo financeiro. Com uma só, nenhum orçamento acima do valor anda. */
    public function temDuasPessoas(int $businessId): bool
    {
        [$comercial, $financeiro] = [[], []];
        foreach (User::query()->where('business_id', $businessId)->where('user_type', 'user')->where('status', 'active')->where('allow_login', 1)->orderBy('id')->lazy(100) as $u) {
            $u->can(self::PAPEIS['comercial']) && $comercial[] = $u->id;
            $u->can(self::PAPEIS['financeiro']) && $financeiro[] = $u->id;
            if ($comercial !== [] && $financeiro !== [] && count(array_unique([...$comercial, ...$financeiro])) > 1) {
                return true;
            }
        }

        return false;
    }

    public function conferir(int $businessId, Orcamento $orc): void
    {
        if (($faltam = $this->situacao($businessId, $orc)['faltam']) !== []) {
            throw new \DomainException('Este valor precisa da aprovação do '.implode(' e do ', $faltam).' antes de seguir.');
        }
    }

    public function aprovar(int $businessId, int $orcamentoId, string $papel, int $userId): array
    {
        return DB::transaction(function () use ($businessId, $orcamentoId, $papel, $userId) {
            $orc = Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->whereKey($orcamentoId)->lockForUpdate()->firstOrFail();
            $s = $this->situacao($businessId, $orc);
            if (! in_array($papel, $s['faltam'], true)) {
                throw new \DomainException('Este orçamento não está esperando essa aprovação.');
            }
            if (in_array($userId, $s['feitas'], true)) {
                throw new \DomainException('Quem deu a primeira aprovação não pode dar a segunda.');
            }
            DB::table('comvis_aprovacoes')->insert(['business_id' => $businessId, 'orcamento_id' => $orc->id, 'papel' => $papel, 'total' => $orc->total, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);

            return $this->situacao($businessId, $orc);
        });
    }
}
