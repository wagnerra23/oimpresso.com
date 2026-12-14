<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\NegativaDoPedido;

/**
 * Onde o pedido travou (US-ASSOC-014). Substitui o "conte pelo Instagram": nada é público. A associada
 * registra pela área dela (link + PIN) o órgão, a cidade, a etapa, o que disseram e a negativa por escrito
 * (como documento, pelo motor de documentos). A associação vê os casos agrupados por órgão e etapa, só
 * em números, para levar a ofício. Visão de rede: só o agregado publicado por adesão (fora daqui).
 */
final class NegativasDosPedidos
{
    /** @param array{orgao: string, cidade?: ?string, etapa: string, o_que_disseram?: ?string, processo_id?: ?int} $dados */
    public function registrar(Associada $associada, array $dados, ?int $documentoId, bool $pelaAssociada, ?int $autor = null): NegativaDoPedido
    {
        $processo = null;
        if (! empty($dados['processo_id'])) {
            // Só um pedido da própria associada, na mesma empresa.
            $processo = DB::table('assoc_processos')->where('business_id', (int) $associada->business_id)
                ->where('associada_id', (int) $associada->id)->where('id', (int) $dados['processo_id'])->value('id');
        }
        $n = new NegativaDoPedido;
        $n->forceFill([
            'business_id' => (int) $associada->business_id,
            'associada_id' => (int) $associada->id,
            'processo_id' => $processo !== null ? (int) $processo : null,
            'orgao' => $dados['orgao'],
            'cidade' => isset($dados['cidade']) ? (trim((string) $dados['cidade']) ?: null) : null,
            'etapa' => $dados['etapa'],
            'o_que_disseram' => isset($dados['o_que_disseram']) ? (trim((string) $dados['o_que_disseram']) ?: null) : null,
            'documento_id' => $documentoId,
            'pela_associada' => $pelaAssociada,
            'user_id' => $autor,
        ])->save();

        return $n;
    }

    /** As da própria associada, para a área dela. @return list<array<string, mixed>> */
    public function daAssociada(Associada $associada): array
    {
        if (! Schema::hasTable('assoc_negativas')) {
            return [];
        }

        return NegativaDoPedido::withoutGlobalScopes() // SUPERADMIN: empresa e associada explícitas (área pública).
            ->where('business_id', (int) $associada->business_id)->where('associada_id', (int) $associada->id)
            ->orderByDesc('created_at')->get()
            ->map(fn (NegativaDoPedido $n) => [
                'id' => (int) $n->id,
                'orgao' => NegativaDoPedido::ORGAOS[$n->orgao] ?? $n->orgao,
                'etapa' => NegativaDoPedido::ETAPAS[$n->etapa] ?? $n->etapa,
                'cidade' => $n->cidade,
                'o_que_disseram' => $n->o_que_disseram,
                'tem_documento' => $n->documento_id !== null,
                'em' => $n->created_at?->toDateString(),
            ])->values()->all();
    }

    /**
     * Casos agrupados por órgão e etapa, só contagem (US-ASSOC-014). Sem nome, sem texto.
     *
     * @param  list<int>|null  $associacaoIds  alcance do usuário
     * @return list<array{orgao: string, etapa: string, casos: int, cidades: int}>
     */
    public function agrupadas(int $biz, ?array $associacaoIds = null): array
    {
        if (! Schema::hasTable('assoc_negativas') || $associacaoIds === []) {
            return [];
        }

        return DB::table('assoc_negativas as n')
            ->join('assoc_associadas as a', function ($j) {
                $j->on('a.id', '=', 'n.associada_id')->on('a.business_id', '=', 'n.business_id');
            })
            ->where('n.business_id', $biz)
            ->when($associacaoIds !== null, fn ($q) => $q->whereIn('a.associacao_id', $associacaoIds))
            ->groupBy('n.orgao', 'n.etapa')
            ->orderByDesc(DB::raw('count(*)'))
            ->get([DB::raw('n.orgao as orgao'), DB::raw('n.etapa as etapa'), DB::raw('count(*) as casos'), DB::raw('count(distinct n.cidade) as cidades')])
            ->map(fn ($r) => [
                'orgao' => NegativaDoPedido::ORGAOS[$r->orgao] ?? (string) $r->orgao,
                'etapa' => NegativaDoPedido::ETAPAS[$r->etapa] ?? (string) $r->etapa,
                'casos' => (int) $r->casos,
                'cidades' => (int) $r->cidades,
            ])->values()->all();
    }
}
