<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que a REDE enxerga das associações-membro (ADR 0464 D4). É o ÚNICO ponto do sistema que lê
 * outra empresa para a federação, e lê só o mínimo:
 *
 *  - somente leitura;
 *  - só as empresas que ADERIRAM à federação da sessão (`empresa_id` das fichas DELA);
 *  - só estas tabelas: {@see self::TABELAS}. Nenhuma tabela ou Model clínico (prontuário,
 *    evolução, laudo, dossiê de Direitos, caso do Juridico...). Do plano de cuidado, só a
 *    CONTAGEM de planos ativos; nunca uma linha.
 *  - nome de pessoa só de associada com o consentimento `visivel_rede` VIGENTE
 *    ({@see Consentimentos}); celular sempre mascarado.
 *
 * Ficha ainda não vinculada (transição) conta as associadas antigas dela na própria federação.
 * O teste AgregadoDaRedeContratoTest lê o código deste arquivo para provar o alcance.
 */
class AgregadoDaRede
{
    /** Tabelas que este serviço pode ler. Tabela nova aqui = decisão de privacidade (ADR 0464). */
    public const TABELAS = ['assoc_associacoes', 'assoc_associadas', 'assoc_consentimentos', 'contacts', 'lc_planos'];

    /** Teto de nomes devolvidos por chamada (o painel não é cadastro). */
    public const LIMITE_NOMES = 300;

    public function __construct(private readonly Consentimentos $consentimentos) {}

    /**
     * Números por associação-membro.
     *
     * @param  list<int>|null  $associacaoIds  alcance do usuário; `null` = a rede inteira
     * @return list<array{id:int, nome:string, cidade:string, vinculada:bool, ativas:int, planosAtivos:int|null}>
     */
    public function porAssociacao(int $empresaDaRede, ?array $associacaoIds): array
    {
        if ($associacaoIds === []) {
            return [];
        }
        $fichas = $this->fichas($empresaDaRede, $associacaoIds);
        if ($fichas->isEmpty()) {
            return [];
        }

        $membros = $fichas->pluck('empresa_id')->filter()->map(static fn ($v) => (int) $v)->values()->all();

        $ativasNoMembro = $membros === [] ? collect() : DB::table('assoc_associadas')
            ->whereIn('business_id', $membros)
            ->where('situacao', 'ativa')
            ->select('business_id', DB::raw('COUNT(*) as total'))
            ->groupBy('business_id')
            ->pluck('total', 'business_id');

        $ativasNaRede = DB::table('assoc_associadas')
            ->where('business_id', $empresaDaRede)
            ->whereIn('associacao_id', $fichas->pluck('id'))
            ->where('situacao', 'ativa')
            ->select('associacao_id', DB::raw('COUNT(*) as total'))
            ->groupBy('associacao_id')
            ->pluck('total', 'associacao_id');

        $planos = $membros === [] || ! $this->temTabela('lc_planos') ? collect() : DB::table('lc_planos')
            ->whereIn('business_id', $membros)
            ->where('situacao', 'ativo')
            ->select('business_id', DB::raw('COUNT(*) as total'))
            ->groupBy('business_id')
            ->pluck('total', 'business_id');

        return $fichas->map(function ($f) use ($ativasNoMembro, $ativasNaRede, $planos) {
            $membro = $f->empresa_id !== null ? (int) $f->empresa_id : null;

            return [
                'id' => (int) $f->id,
                'nome' => (string) $f->nome,
                'cidade' => (string) $f->cidade,
                'vinculada' => $membro !== null,
                'ativas' => $membro !== null ? (int) ($ativasNoMembro[$membro] ?? 0) : (int) ($ativasNaRede[$f->id] ?? 0),
                'planosAtivos' => $membro !== null ? (int) ($planos[$membro] ?? 0) : null,
            ];
        })->values()->all();
    }

    /**
     * Associadas que aceitaram aparecer para a rede (`visivel_rede` vigente). Só nome, celular
     * mascarado, associação e cidade. Quem não aceitou não aparece — nem como linha sem nome.
     *
     * @param  list<int>|null  $associacaoIds
     * @return list<array{associacao_id:int, associacao:string, nome:string, celular:string, cidade:string}>
     */
    public function nomesComAceite(int $empresaDaRede, ?array $associacaoIds): array
    {
        if ($associacaoIds === []) {
            return [];
        }
        $saida = [];
        foreach ($this->fichas($empresaDaRede, $associacaoIds) as $f) {
            // Vinculada: as associadas moram na empresa da associação. Senão (transição), na rede.
            $empresa = $f->empresa_id !== null ? (int) $f->empresa_id : $empresaDaRede;
            $linhas = DB::table('assoc_associadas')
                ->join('contacts', function ($j) use ($empresa) {
                    $j->on('contacts.id', '=', 'assoc_associadas.contact_id')->where('contacts.business_id', $empresa);
                })
                ->where('assoc_associadas.business_id', $empresa)
                ->when($f->empresa_id === null, fn ($q) => $q->where('assoc_associadas.associacao_id', (int) $f->id))
                ->where('assoc_associadas.situacao', 'ativa')
                ->orderBy('contacts.name')
                ->limit(self::LIMITE_NOMES)
                ->get(['assoc_associadas.id', 'contacts.name', 'contacts.mobile', 'contacts.city']);
            if ($linhas->isEmpty()) {
                continue;
            }
            $comAceite = $this->consentimentos->comVigente(
                $empresa,
                $linhas->pluck('id')->map(static fn ($v) => (int) $v)->all(),
                Consentimentos::VISIVEL_REDE,
            );
            foreach ($linhas as $l) {
                if (! in_array((int) $l->id, $comAceite, true)) {
                    continue;
                }
                $saida[] = [
                    'associacao_id' => (int) $f->id,
                    'associacao' => (string) $f->nome,
                    'nome' => (string) $l->name,
                    'celular' => MascaraCelular::aplicar((string) $l->mobile),
                    'cidade' => (string) ($l->city ?: $f->cidade),
                ];
                if (count($saida) >= self::LIMITE_NOMES) {
                    return $saida;
                }
            }
        }

        return $saida;
    }

    /** @param list<int>|null $associacaoIds */
    private function fichas(int $empresaDaRede, ?array $associacaoIds): Collection
    {
        return DB::table('assoc_associacoes')
            ->where('business_id', $empresaDaRede)
            ->where('situacao', '!=', 'desligada')
            ->when($associacaoIds !== null, fn ($q) => $q->whereIn('id', $associacaoIds))
            ->orderBy('nome')
            ->get(['id', 'nome', 'cidade', 'empresa_id']);
    }

    private function temTabela(string $tabela): bool
    {
        return Schema::hasTable($tabela);
    }
}
