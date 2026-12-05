<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Collection;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\Pesquisa;
use Modules\Associacoes\Entities\PesquisaResposta;

/**
 * Pesquisa da associação, só somada (US-ASSOC-045 · UC-AAPESQ do CASOS-APP-ASSOCIADO).
 *
 *  - Responder é opcional: pular não grava nada nem deixa marca.
 *  - O associado vê o que respondeu e pode retirar; a resposta sai do total.
 *  - A associação vê só totais por resposta, sem nome, e só quando a pesquisa tem pelo menos
 *    {@see self::MINIMO} respostas. Abaixo disso, nem os totais aparecem.
 *
 * Toda leitura filtra pela empresa e pela associação da pessoa (ADR 0093). As rotas públicas chamam
 * com a associada que veio do token assinado; por isso aqui as consultas tiram o escopo de sessão
 * e filtram a empresa explicitamente.
 */
final class PesquisasDaAssociacao
{
    /** Menos que isso, a associação não vê nada da pesquisa (anonimato do grupo pequeno). */
    public const MINIMO = 5;

    /** @return array<string, mixed> regras de validação da pesquisa nova */
    public static function regras(): array
    {
        return [
            'pergunta' => ['required', 'string', 'min:5', 'max:255'],
            'opcoes' => ['required', 'array', 'min:2', 'max:6'],
            'opcoes.*' => ['required', 'string', 'min:1', 'max:80', 'distinct'],
            'aberta_ate' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    /** @return array<string, string> */
    public static function mensagens(): array
    {
        return [
            'pergunta.required' => 'Escreva a pergunta.',
            'opcoes.min' => 'Dê pelo menos 2 respostas para escolher.',
            'opcoes.max' => 'No máximo 6 respostas.',
            'opcoes.*.distinct' => 'As respostas precisam ser diferentes.',
            'aberta_ate.after_or_equal' => 'A data final não pode ser no passado.',
        ];
    }

    /** @param array<string, mixed> $dados */
    public function criar(Associacao $associacao, array $dados, int $userId): Pesquisa
    {
        return Pesquisa::withoutGlobalScopes() // SUPERADMIN: gravação na empresa da associação já alcançada pelo controller.
            ->create([
                'business_id' => (int) $associacao->business_id,
                'associacao_id' => (int) $associacao->id,
                'pergunta' => trim((string) $dados['pergunta']),
                'opcoes' => array_values(array_map(static fn ($o) => trim((string) $o), (array) $dados['opcoes'])),
                'aberta_ate' => $dados['aberta_ate'] ?? null,
                'created_by' => $userId,
            ]);
    }

    public function encerrar(Pesquisa $pesquisa): void
    {
        if ($pesquisa->encerrada_em === null) {
            $pesquisa->forceFill(['encerrada_em' => now()])->save();
        }
    }

    /**
     * As pesquisas abertas da associação da pessoa, com a resposta dela (se respondeu).
     *
     * @return list<array{id: int, pergunta: string, opcoes: list<string>, aberta_ate: string|null, minha: int|null}>
     */
    public function doAssociado(Associada $a): array
    {
        $biz = (int) $a->business_id;
        $abertas = $this->abertas($biz, (int) $a->associacao_id);
        if ($abertas->isEmpty()) {
            return [];
        }
        $minhas = PesquisaResposta::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa vem do token assinado.
            ->where('business_id', $biz)->where('associada_id', (int) $a->id)
            ->whereIn('pesquisa_id', $abertas->pluck('id'))
            ->pluck('opcao', 'pesquisa_id');

        return $abertas->map(fn (Pesquisa $p) => [
            'id' => (int) $p->id,
            'pergunta' => (string) $p->pergunta,
            'opcoes' => array_values((array) $p->opcoes),
            'aberta_ate' => $p->aberta_ate?->toDateString(),
            'minha' => isset($minhas[$p->id]) ? (int) $minhas[$p->id] : null,
        ])->values()->all();
    }

    /** Grava ou troca a resposta da pessoa. Pesquisa de outra associação ou fechada = 404 no controller. */
    public function responder(Associada $a, int $pesquisaId, int $opcao): void
    {
        $p = $this->aberta($a, $pesquisaId);
        if ($opcao < 0 || $opcao >= count((array) $p->opcoes)) {
            throw new InvalidArgumentException('Escolha uma das respostas.');
        }
        PesquisaResposta::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa vem do token assinado.
            ->updateOrCreate(
                ['business_id' => (int) $a->business_id, 'pesquisa_id' => (int) $p->id, 'associada_id' => (int) $a->id],
                ['opcao' => $opcao],
            );
    }

    /** A pessoa retira a resposta dela: a linha sai, e o total cai. */
    public function retirar(Associada $a, int $pesquisaId): void
    {
        PesquisaResposta::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa vem do token assinado.
            ->where('business_id', (int) $a->business_id)
            ->where('associada_id', (int) $a->id)
            ->where('pesquisa_id', $pesquisaId)
            ->delete();
    }

    /**
     * O que a associação vê de uma pesquisa: totais por resposta, só com {@see self::MINIMO} ou mais.
     *
     * @return array{id: int, pergunta: string, aberta: bool, aberta_ate: string|null, liberada: bool, respostas: int|null, totais: list<array{opcao: string, total: int}>|null}
     */
    public function resultado(Pesquisa $p): array
    {
        $contagem = PesquisaResposta::withoutGlobalScopes() // SUPERADMIN: conta só a pesquisa já escopada pelo controller.
            ->where('business_id', (int) $p->business_id)->where('pesquisa_id', (int) $p->id)
            ->selectRaw('opcao, count(*) as total')->groupBy('opcao')->pluck('total', 'opcao');
        $n = (int) $contagem->sum();
        $liberada = $n >= self::MINIMO;

        return [
            'id' => (int) $p->id,
            'pergunta' => (string) $p->pergunta,
            'aberta' => $this->estaAberta($p),
            'aberta_ate' => $p->aberta_ate?->toDateString(),
            'liberada' => $liberada,
            // Abaixo do mínimo nem o número de respostas aparece: ele também identifica num grupo pequeno.
            'respostas' => $liberada ? $n : null,
            'totais' => $liberada
                ? array_values(array_map(static fn ($rotulo, $i) => ['opcao' => (string) $rotulo, 'total' => (int) ($contagem[$i] ?? 0)], (array) $p->opcoes, array_keys((array) $p->opcoes)))
                : null,
        ];
    }

    /** @return Collection<int, Pesquisa> */
    private function abertas(int $biz, int $associacaoId): Collection
    {
        return Pesquisa::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa vem do token assinado.
            ->where('business_id', $biz)->where('associacao_id', $associacaoId)
            ->whereNull('encerrada_em')
            ->where(fn ($q) => $q->whereNull('aberta_ate')->orWhereDate('aberta_ate', '>=', now()->toDateString()))
            ->orderByDesc('id')->limit(20)->get();
    }

    private function aberta(Associada $a, int $pesquisaId): Pesquisa
    {
        /** @var Pesquisa|null $p */
        $p = $this->abertas((int) $a->business_id, (int) $a->associacao_id)->firstWhere('id', $pesquisaId);
        if ($p === null) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
        }

        return $p;
    }

    private function estaAberta(Pesquisa $p): bool
    {
        return $p->encerrada_em === null && ($p->aberta_ate === null || $p->aberta_ate->gte(now()->startOfDay()));
    }
}
