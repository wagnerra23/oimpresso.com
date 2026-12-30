<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Entities\Terceiro;

/**
 * Serviço que sai para um terceiro (laser, letra caixa) e equipamento alugado (munck, andaime) numa OS
 * (US-COMVIS-027). O custo entra no custo real da OS (pós-cálculo); não muda o preço do cliente e não cria conta a
 * pagar. Serviço ainda fora, ou devolvido com defeito sem refazer, segura a OS antes da entrega, enquanto a função
 * está ligada na empresa (UC-CVMUD-24).
 *
 *   enviado → recebido | com_defeito | cancelado      com_defeito → refazer (novo envio ligado ao primeiro)
 *
 * Tier 0 (ADR 0093): OS e fornecedor têm de ser do `$businessId`.
 */
final class ServicoDeTerceiro
{
    /** @param array{tipo: string, descricao: string, fornecedor_id?: int|null, custo?: mixed, enviado_em?: string|null, prometido_para?: string|null, refaz_id?: int|null} $dados */
    public function registrar(int $businessId, int $osId, array $dados, ?int $userId): Terceiro
    {
        $os = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId)->first()
            ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
        if (in_array($os->status_etapa, ['concluida', 'cancelada'], true)) {
            throw new \DomainException("A ".NumeroDaOs::com($os->numero)." está encerrada.");
        }
        if (! in_array($dados['tipo'], Terceiro::TIPOS, true) || trim($dados['descricao']) === '') {
            throw new \DomainException('Diga o que vai para o terceiro.');
        }
        $custo = round((float) ($dados['custo'] ?? 0), 2, PHP_ROUND_HALF_UP);
        if ($custo < 0) {
            throw new \DomainException('O custo não pode ser negativo.');
        }
        $fornecedor = $dados['fornecedor_id'] ?? null;
        if ($fornecedor !== null && ! DB::table('contacts')->where('business_id', $businessId)->where('id', $fornecedor)
            ->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')->exists()) {
            throw new \DomainException('O fornecedor não é desta empresa.');
        }

        return DB::transaction(function () use ($businessId, $osId, $dados, $custo, $fornecedor, $userId) {
            $refaz = $dados['refaz_id'] ?? null;
            if ($refaz !== null) {
                $original = $this->travar($businessId, (int) $refaz);
                if ((int) $original->os_id !== $osId || $original->situacao !== 'com_defeito' || $this->temRefeito($businessId, (int) $refaz)) {
                    throw new \DomainException('Só dá para refazer um serviço que voltou com defeito e ainda não foi reenviado.');
                }
            }

            return Terceiro::create([
                'business_id' => $businessId, 'os_id' => $osId, 'fornecedor_id' => $fornecedor, 'tipo' => $dados['tipo'],
                'descricao' => mb_substr(trim($dados['descricao']), 0, 255), 'custo' => $custo,
                'enviado_em' => $dados['enviado_em'] ?? now()->toDateString(), 'prometido_para' => $dados['prometido_para'] ?? null,
                'situacao' => 'enviado', 'refaz_id' => $refaz, 'user_id' => $userId,
            ]);
        });
    }

    public function voltou(int $businessId, int $id, string $situacao, ?string $motivo): Terceiro
    {
        if (! in_array($situacao, ['recebido', 'com_defeito', 'cancelado'], true)) {
            throw new \DomainException('Situação desconhecida.');
        }
        $motivo = trim((string) $motivo);
        if ($situacao !== 'recebido' && $motivo === '') {
            throw new \DomainException($situacao === 'com_defeito' ? 'Conte qual foi o defeito.' : 'Conte por que foi cancelado.');
        }

        return DB::transaction(function () use ($businessId, $id, $situacao, $motivo) {
            $t = $this->travar($businessId, $id);
            if ($t->situacao !== 'enviado') {
                throw new \DomainException('Este serviço já voltou.');
            }
            $t->forceFill(['situacao' => $situacao, 'motivo' => $motivo !== '' ? mb_substr($motivo, 0, 500) : null,
                'devolvido_em' => $situacao === 'cancelado' ? null : now()->toDateString()])->save();

            return $t;
        });
    }

    /** Custo dos terceiros da OS, em centavos. Cancelado não custa; o com defeito e o refeito custam o que foi digitado. */
    public static function custoEmCentavos(int $businessId, int $osId): int
    {
        return (int) DB::table('comvis_terceiros')->where('business_id', $businessId)->where('os_id', $osId)
            ->where('situacao', '!=', 'cancelado')->get(['custo'])->sum(fn ($t) => (int) round(((float) $t->custo) * 100));
    }

    /** O que segura a OS com a função ligada: serviço fora, ou com defeito que ninguém reenviou. @return list<string> */
    public function pendentes(int $businessId, int $osId): array
    {
        return DB::table('comvis_terceiros as t')->where('t.business_id', $businessId)->where('t.os_id', $osId)->where('t.tipo', 'servico')
            ->where(fn ($q) => $q->where('t.situacao', 'enviado')->orWhere(fn ($q) => $q->where('t.situacao', 'com_defeito')
                ->whereNotExists(fn ($s) => $s->from('comvis_terceiros as r')->whereColumn('r.refaz_id', 't.id')->where('r.business_id', $businessId)->where('r.situacao', '!=', 'cancelado'))))
            ->orderBy('t.id')->pluck('t.descricao')->all();
    }

    private function temRefeito(int $businessId, int $id): bool
    {
        return DB::table('comvis_terceiros')->where('business_id', $businessId)->where('refaz_id', $id)->where('situacao', '!=', 'cancelado')->exists();
    }

    private function travar(int $businessId, int $id): Terceiro
    {
        return Terceiro::query()->where('comvis_terceiros.business_id', $businessId)->whereKey($id)->lockForUpdate()->first()
            ?? throw (new ModelNotFoundException)->setModel(Terceiro::class, [$id]);
    }
}
