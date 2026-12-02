<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Arquivos\Entities\Arquivo;
use Modules\Arquivos\Services\ArquivosService;
use Modules\Captacao\Entities\Etapa;
use Modules\Captacao\Entities\Exigencia;
use Modules\Captacao\Entities\Projeto;

/**
 * Gestão do projeto de captação (ADR 0470): cronograma de etapas, checklist das exigências do
 * edital, progresso e próximo prazo.
 *
 *  - A empresa vem SEMPRE do projeto (conferido antes pelo controller), nunca do request.
 *  - Progresso = (etapas concluídas + exigências atendidas) ÷ (etapas + exigências). Sem nenhuma
 *    das duas, não há progresso (null), em vez de um 0% enganoso.
 *  - Próximo prazo = o mais cedo entre: inscrição no edital (enquanto o projeto não foi inscrito),
 *    etapas abertas e prestação de contas ainda não entregue. Atrasado conta como urgente.
 *  - O documento da exigência vai para o Modules/Arquivos, como o comprovante da prestação.
 */
final class GestaoDoProjeto
{
    /** Prazo a até N dias (ou vencido) é destacado na lista. */
    public const DIAS_URGENTE = 7;

    public const MIMES = DespesasDoProjeto::MIMES;

    public const MAX_KB = DespesasDoProjeto::MAX_KB;

    /** Situações em que a inscrição no edital ainda é o prazo que importa. */
    private const ANTES_DA_INSCRICAO = ['ideia', 'elaboracao'];

    /** Situações em que a prestação de contas ainda é prazo aberto. */
    private const SEM_PRESTACAO = ['ideia', 'elaboracao', 'inscrito', 'reprovado', 'encerrado'];

    public function __construct(private ArquivosService $arquivos) {}

    /** @param array{titulo: string, responsavel_contact_id?: ?int, prazo?: ?string} $dados */
    public function novaEtapa(Projeto $projeto, array $dados, int $autor): Etapa
    {
        $ordem = (int) Etapa::query()->where('business_id', (int) $projeto->business_id)
            ->where('projeto_id', (int) $projeto->id)->max('ordem');

        return Etapa::query()->create([
            'business_id' => (int) $projeto->business_id,
            'projeto_id' => (int) $projeto->id,
            'titulo' => trim($dados['titulo']),
            'responsavel_contact_id' => $dados['responsavel_contact_id'] ?? null,
            'prazo' => $dados['prazo'] ?? null,
            'ordem' => $ordem + 1,
            'created_by' => $autor,
        ]);
    }

    /** Conclui (com a data de hoje) ou reabre a etapa. Repetir o mesmo estado não muda a data. */
    public function concluir(Etapa $etapa, bool $concluida): void
    {
        if ($concluida && $etapa->concluida_em === null) {
            $etapa->forceFill(['concluida_em' => Carbon::today()->toDateString()])->save();
        } elseif (! $concluida && $etapa->concluida_em !== null) {
            $etapa->forceFill(['concluida_em' => null])->save();
        }
    }

    /**
     * Grava a nova ordem. A lista precisa ter exatamente as etapas do projeto (nem a mais, nem de
     * outro projeto): devolve false sem mexer em nada quando não tem.
     *
     * @param list<int> $ids
     */
    public function reordenar(Projeto $projeto, array $ids): bool
    {
        $ids = array_values(array_map('intval', $ids));
        $doProjeto = Etapa::query()->where('business_id', (int) $projeto->business_id)
            ->where('projeto_id', (int) $projeto->id)->pluck('id')->map('intval')->sort()->values()->all();
        $pedidos = $ids;
        sort($pedidos);
        if ($pedidos !== $doProjeto || count(array_unique($ids)) !== count($ids)) {
            return false;
        }
        DB::transaction(function () use ($projeto, $ids) {
            foreach ($ids as $posicao => $id) {
                Etapa::query()->where('business_id', (int) $projeto->business_id)
                    ->where('projeto_id', (int) $projeto->id)->whereKey($id)->update(['ordem' => $posicao + 1]);
            }
        });

        return true;
    }

    /** @param array{descricao: string, obrigatoria?: bool} $dados */
    public function novaExigencia(Projeto $projeto, array $dados, int $autor): Exigencia
    {
        return Exigencia::query()->create([
            'business_id' => (int) $projeto->business_id,
            'projeto_id' => (int) $projeto->id,
            'descricao' => trim($dados['descricao']),
            'obrigatoria' => (bool) ($dados['obrigatoria'] ?? true),
            'created_by' => $autor,
        ]);
    }

    /** Anexa o documento da exigência e a marca como atendida. Reenviar troca o documento. */
    public function anexar(Exigencia $exigencia, UploadedFile $arquivo): Exigencia
    {
        return DB::transaction(function () use ($exigencia, $arquivo) {
            $salvo = $this->arquivos->attachNoNegocio($exigencia, $arquivo, (int) $exigencia->business_id);
            $exigencia->forceFill(['arquivo_id' => (int) $salvo->id, 'atendida_em' => $exigencia->atendida_em ?? now()])->save();

            return $exigencia;
        });
    }

    /** Marca ou desmarca como atendida, sem mexer no documento. */
    public function atender(Exigencia $exigencia, bool $atendida): void
    {
        if ($atendida && $exigencia->atendida_em === null) {
            $exigencia->forceFill(['atendida_em' => now()])->save();
        } elseif (! $atendida && $exigencia->atendida_em !== null) {
            $exigencia->forceFill(['atendida_em' => null])->save();
        }
    }

    /** O documento da exigência, filtrado pela empresa da exigência além do escopo do Arquivo. */
    public function arquivo(Exigencia $exigencia): ?Arquivo
    {
        if ($exigencia->arquivo_id === null) {
            return null;
        }
        /** @var ?Arquivo $a */
        $a = Arquivo::withoutGlobalScope('business_id') // SUPERADMIN: filtro de empresa explícito abaixo.
            ->whereKey((int) $exigencia->arquivo_id)
            ->where('business_id', (int) $exigencia->business_id)
            ->where('arquivable_type', Exigencia::class)
            ->where('arquivable_id', (int) $exigencia->id)
            ->first();

        return ($a !== null && isset(self::MIMES[(string) $a->mime_type]) && $a->temConteudo()) ? $a : null;
    }

    /**
     * Progresso em % inteiro (0 a 100), ou null quando o projeto não tem etapa nem exigência.
     */
    public static function progresso(int $etapas, int $concluidas, int $exigencias, int $atendidas): ?int
    {
        $total = $etapas + $exigencias;

        return $total === 0 ? null : (int) floor((($concluidas + $atendidas) * 100) / $total);
    }

    /**
     * O prazo aberto mais cedo do projeto, ou null.
     *
     * @return array{data: string, rotulo: string, dias: int, urgente: bool}|null
     */
    public static function proximoPrazo(Projeto $projeto, ?string $etapaMaisCedo, ?Carbon $hoje = null): ?array
    {
        $hoje ??= Carbon::today();
        $candidatos = [];
        if (in_array($projeto->situacao, self::ANTES_DA_INSCRICAO, true)) {
            $inscricao = $projeto->prazo_inscricao ?? $projeto->fonte?->inscricao_ate;
            if ($inscricao !== null) {
                $candidatos[] = [$inscricao->toDateString(), 'Inscrição no edital'];
            }
        }
        if ($etapaMaisCedo !== null) {
            $candidatos[] = [substr($etapaMaisCedo, 0, 10), 'Etapa do cronograma'];
        }
        if ($projeto->prestacao_contas_ate !== null && $projeto->prestacao_entregue_em === null
            && ! in_array($projeto->situacao, self::SEM_PRESTACAO, true)) {
            $candidatos[] = [$projeto->prestacao_contas_ate->toDateString(), 'Prestação de contas'];
        }
        if ($candidatos === []) {
            return null;
        }
        usort($candidatos, static fn ($a, $b) => strcmp($a[0], $b[0]));
        [$data, $rotulo] = $candidatos[0];
        $dias = (int) $hoje->copy()->startOfDay()->diffInDays(Carbon::parse($data)->startOfDay(), false);

        return ['data' => $data, 'rotulo' => $rotulo, 'dias' => $dias, 'urgente' => $dias <= self::DIAS_URGENTE];
    }

    /**
     * Resumo por projeto para a lista, em 2 consultas para a página inteira.
     *
     * @param list<int> $projetoIds
     * @return array<int, array{etapas: int, concluidas: int, exigencias: int, atendidas: int, etapa_mais_cedo: ?string}>
     */
    public function resumos(int $businessId, array $projetoIds): array
    {
        $out = [];
        if ($projetoIds === []) {
            return $out;
        }
        foreach ($projetoIds as $id) {
            $out[$id] = ['etapas' => 0, 'concluidas' => 0, 'exigencias' => 0, 'atendidas' => 0, 'etapa_mais_cedo' => null];
        }
        Etapa::query()->where('business_id', $businessId)->whereIn('projeto_id', $projetoIds)
            ->selectRaw('projeto_id, COUNT(*) as total, SUM(CASE WHEN concluida_em IS NULL THEN 0 ELSE 1 END) as feitas, MIN(CASE WHEN concluida_em IS NULL THEN prazo END) as mais_cedo')
            ->groupBy('projeto_id')->get()
            ->each(function ($r) use (&$out) {
                $id = (int) $r->getAttribute('projeto_id');
                $out[$id]['etapas'] = (int) $r->getAttribute('total');
                $out[$id]['concluidas'] = (int) $r->getAttribute('feitas');
                $out[$id]['etapa_mais_cedo'] = $r->getAttribute('mais_cedo') !== null ? (string) $r->getAttribute('mais_cedo') : null;
            });
        Exigencia::query()->where('business_id', $businessId)->whereIn('projeto_id', $projetoIds)
            ->selectRaw('projeto_id, COUNT(*) as total, SUM(CASE WHEN atendida_em IS NULL THEN 0 ELSE 1 END) as feitas')
            ->groupBy('projeto_id')->get()
            ->each(function ($r) use (&$out) {
                $id = (int) $r->getAttribute('projeto_id');
                $out[$id]['exigencias'] = (int) $r->getAttribute('total');
                $out[$id]['atendidas'] = (int) $r->getAttribute('feitas');
            });

        return $out;
    }
}