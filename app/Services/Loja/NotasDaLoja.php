<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contracts\Fiscal\RascunhosDeNota;
use Illuminate\Support\Facades\DB;

/**
 * A nota de cada operação da loja (condicional e transferência): preparada em rascunho, faltando alguma coisa, ou que não se faz.
 *
 * Fala com o módulo fiscal só pelo contrato {@see RascunhosDeNota}, que nunca transmite. Falhar aqui não derruba a operação: a peça sai e
 * volta como sempre, e a tela diz o que falta (UC-VLOJ-655).
 *
 * Tier 0: a empresa é sempre explícita.
 */
final class NotasDaLoja
{
    private const PREPARADA = 'preparada';

    private const FALTA = 'falta';

    private const FORA = 'fora';

    private const DESCARTADA = 'descartada';

    public function __construct(private readonly RascunhosDeNota $rascunhos) {}

    /**
     * Prepara ou atualiza o rascunho. Sem módulo ou cadastro fiscal, só anota o que falta.
     *
     * @param  array<string, mixed>  $pedido  ver {@see RascunhosDeNota::preparar}
     */
    public function preparar(int $biz, array $pedido): void
    {
        $falta = $this->rascunhos->falta($biz);
        if ($falta === []) {
            try {
                $this->rascunhos->preparar($biz, $pedido); // @phpstan-ignore argument.type (o formato é conferido em quem monta)
            } catch (\Throwable $e) {
                report($e);
                $falta = ['Não deu para preparar a nota agora. Tente de novo em "Preparar nota".'];
            }
        }
        $this->gravar($biz, $pedido['origem'], (int) $pedido['origem_id'], $falta === [] ? self::PREPARADA : self::FALTA, $falta === [] ? null : implode(' ', $falta));
    }

    /** Esta operação não tem nota nossa, e a tela explica. */
    public function fora(int $biz, string $origem, int $id, string $motivo): void
    {
        $this->rascunhos->descartar($biz, $origem, $id);
        $this->gravar($biz, $origem, $id, self::FORA, $motivo);
    }

    /** A operação foi desfeita: o rascunho sai da lista. */
    public function descartar(int $biz, string $origem, int $id): void
    {
        if (DB::table('loja_notas')->where('business_id', $biz)->where('origem', $origem)->where('origem_id', $id)->where('situacao', '<>', self::DESCARTADA)->exists()) {
            $this->rascunhos->descartar($biz, $origem, $id);
            $this->gravar($biz, $origem, $id, self::DESCARTADA, null);
        }
    }

    /** Por que a operação não pode mudar: a nota dela já foi à SEFAZ. */
    public function trava(int $biz, string $origem, int $id, string $oque): ?string
    {
        $n = $this->rascunhos->situacoes($biz, $origem, [$id])[$id] ?? null;

        return $n === null || $n['situacao'] !== 'emitida' ? null
            : "A nota {$n['numero']} {$oque} já foi transmitida. Cancele a nota em Fiscal › NF-e antes de mudar aqui.";
    }

    /**
     * O que a tela mostra de cada operação.
     *
     * @param  list<int>  $ids
     * @return array<int, array{situacao: string, texto: string, numero: ?int, emitida_em: ?string, valor: ?float, cfop: ?string, pendencias: list<string>, avisos: list<string>, conferencia: mixed}>
     */
    public function ver(int $biz, string $origem, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rascunhos = $this->rascunhos->situacoes($biz, $origem, $ids);
        $saida = [];
        foreach (DB::table('loja_notas')->where('business_id', $biz)->where('origem', $origem)->whereIn('origem_id', $ids)->get() as $l) {
            $r = $rascunhos[(int) $l->origem_id] ?? null;
            $situacao = $r !== null && $r['situacao'] === 'emitida' ? 'emitida' : $l->situacao;
            if ($situacao === self::PREPARADA && $r !== null) {
                $situacao = match (true) {
                    $r['situacao'] === 'descartado' => self::DESCARTADA,
                    $r['situacao'] === 'cancelada' => 'cancelada',
                    default => $r['pendencias'] === [] ? 'pronta' : 'incompleta',
                };
            }
            $saida[(int) $l->origem_id] = [
                'situacao' => $situacao,
                'texto' => match ($situacao) {
                    'emitida' => self::emitida($r['status'] ?? null, $r['numero'] ?? null), 'pronta' => 'Pronta para você transmitir no Fiscal.', 'incompleta' => 'Em rascunho, falta completar.',
                    'cancelada' => 'A nota transmitida foi cancelada. Prepare outra, se ainda precisar.', self::DESCARTADA => 'Rascunho descartado.', default => (string) $l->motivo,
                },
                'numero' => $r['numero'] ?? null, 'emitida_em' => $r['emitida_em'] ?? null, 'valor' => $r['valor'] ?? null, 'cfop' => $r['cfop'] ?? null,
                'pendencias' => $r['pendencias'] ?? [], 'avisos' => $r['avisos'] ?? [], 'conferencia' => $l->conferencia === null ? null : json_decode((string) $l->conferencia, true),
            ];
        }

        return $saida;
    }

    /** @param  array<string, mixed>  $conferencia */
    public function conferida(int $biz, string $origem, int $id, array $conferencia, ?int $userId): void
    {
        DB::table('loja_notas')->where('business_id', $biz)->where('origem', $origem)->where('origem_id', $id)
            ->update(['conferencia' => json_encode($conferencia), 'conferida_em' => now(), 'conferida_por' => $userId, 'updated_at' => now()]);
    }

    private static function emitida(?string $status, ?int $numero): string
    {
        return match ($status) {
            'autorizada' => "Nota {$numero} autorizada.",
            'contingencia' => "Nota {$numero} emitida em contingência.",
            default => "Nota {$numero} enviada, sem resposta da SEFAZ ainda.",
        };
    }

    private function gravar(int $biz, string $origem, int $id, string $situacao, ?string $motivo): void
    {
        DB::table('loja_notas')->upsert([['business_id' => $biz, 'origem' => $origem, 'origem_id' => $id, 'situacao' => $situacao,
            'motivo' => $motivo === null ? null : mb_substr($motivo, 0, 500), 'created_at' => now(), 'updated_at' => now()]], ['business_id', 'origem', 'origem_id'], ['situacao', 'motivo', 'updated_at']);
    }
}
