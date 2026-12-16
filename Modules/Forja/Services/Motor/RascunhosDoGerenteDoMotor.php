<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Contracts\Motor\RascunhosDoGerente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Motor\Acoes\RascunhoDoGerente;

/**
 * Implementação da Forja de {@see RascunhosDoGerente}: lê `forja_motor_rascunhos` da própria empresa,
 * só os abertos, do mais novo para o mais antigo (no máximo 50). Só leitura.
 */
final class RascunhosDoGerenteDoMotor implements RascunhosDoGerente
{
    private const MAXIMO = 50;

    public function abertos(int $businessId, string $alvoTipo, ?int $alvoId = null): array
    {
        if ($businessId <= 0 || ! in_array($alvoTipo, self::ALVOS, true) || ! Schema::hasTable(RascunhoDoGerente::TABELA)) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table(RascunhoDoGerente::TABELA)
            ->where('business_id', $businessId)
            ->where('alvo_tipo', $alvoTipo)
            ->where('status', 'aberto');
        if ($alvoId !== null) {
            $q->where('alvo_id', $alvoId);
        }

        $saida = [];
        foreach ($q->orderByDesc('id')->limit(self::MAXIMO)->get(['id', 'tarefa_id', 'acao', 'alvo_tipo', 'alvo_id', 'texto', 'dados', 'created_at']) as $r) {
            $dados = is_string($r->dados) ? json_decode($r->dados, true) : null;
            $saida[] = [
                'id'        => (int) $r->id,
                'tarefa_id' => (int) $r->tarefa_id,
                'acao'      => (string) $r->acao,
                'alvo_tipo' => (string) $r->alvo_tipo,
                'alvo_id'   => $r->alvo_id !== null ? (int) $r->alvo_id : null,
                'texto'     => (string) $r->texto,
                'dados'     => is_array($dados) ? $dados : [],
                'criado_em' => (string) $r->created_at,
            ];
        }

        return $saida;
    }
}
