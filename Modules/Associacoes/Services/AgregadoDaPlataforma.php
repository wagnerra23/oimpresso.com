<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Utils\ModuleUtil;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que a PLATAFORMA enxerga das associações (ADR 0469, emenda à ADR 0464 D4). É o ÚNICO ponto do
 * sistema que lê outra empresa para o painel da plataforma, e lê só o mínimo:
 *
 *  - somente leitura, e só para o superadmin (o controller exige; este serviço não decide acesso);
 *  - só as empresas apontadas pelas fichas da empresa da plataforma (`empresa_id`);
 *  - só estas tabelas: {@see self::TABELAS}. Nenhuma tabela ou Model clínico (prontuário,
 *    evolução, laudo, dossiê de Direitos, caso do Juridico...). Do plano de cuidado, só a
 *    CONTAGEM de planos ativos; nunca uma linha;
 *  - NENHUM nome de pessoa: nem associada, nem contato (`contacts` saiu da lista na ADR 0469, junto
 *    com o aceite `visivel_rede`). A plataforma é operadora LGPD de cada associação; o detalhe só
 *    se vê entrando na empresa dela (Modo Suporte, ADR 0305), com registro de acesso;
 *  - uso dos módulos = quais pacotes da linha de cuidado a assinatura da associação liga
 *    ({@see ModuleUtil}, sem ler tabela de nenhum deles).
 *
 * Ficha ainda sem empresa própria (transição) conta as associadas antigas dela na própria
 * empresa da plataforma. O teste AgregadoDaPlataformaContratoTest lê o código deste arquivo.
 */
class AgregadoDaPlataforma
{
    /** Tabelas que este serviço pode ler. Tabela nova aqui = decisão de privacidade (ADR 0469). */
    public const TABELAS = ['assoc_associacoes', 'assoc_associadas', 'lc_planos'];

    /** Pacotes cujo uso o painel mostra (só liga/desliga da assinatura; nenhum dado do módulo). */
    public const MODULOS = [
        'linhacuidado_module' => 'Linha de cuidado',
        'medicina_module' => 'Medicina',
        'psicologia_module' => 'Psicologia',
        'nutricao_module' => 'Nutrição',
        'fisio_module' => 'Fisio',
        'educacaofisica_module' => 'Educação Física',
        'terapiaocupacional_module' => 'Terapia Ocupacional',
        'servicosocial_module' => 'Serviço Social',
        'direitos_module' => 'Direitos',
        'juridico_module' => 'Jurídico',
        'captacao_module' => 'Captação',
    ];

    /**
     * Números por associação.
     *
     * @param  list<int>|null  $associacaoIds  alcance; `null` = todas as fichas da empresa
     * @return list<array{id:int, nome:string, cidade:string, plano:string|null, vinculada:bool, ativas:int, planosAtivos:int|null, modulos:list<string>}>
     */
    public function porAssociacao(int $empresaDaPlataforma, ?array $associacaoIds): array
    {
        if ($associacaoIds === []) {
            return [];
        }
        $fichas = $this->fichas($empresaDaPlataforma, $associacaoIds);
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

        $ativasNaPlataforma = DB::table('assoc_associadas')
            ->where('business_id', $empresaDaPlataforma)
            ->whereIn('associacao_id', $fichas->pluck('id'))
            ->where('situacao', 'ativa')
            ->select('associacao_id', DB::raw('COUNT(*) as total'))
            ->groupBy('associacao_id')
            ->pluck('total', 'associacao_id');

        $planos = $membros === [] || ! Schema::hasTable('lc_planos') ? collect() : DB::table('lc_planos')
            ->whereIn('business_id', $membros)
            ->where('situacao', 'ativo')
            ->select('business_id', DB::raw('COUNT(*) as total'))
            ->groupBy('business_id')
            ->pluck('total', 'business_id');

        return $fichas->map(function ($f) use ($ativasNoMembro, $ativasNaPlataforma, $planos) {
            $membro = $f->empresa_id !== null ? (int) $f->empresa_id : null;

            return [
                'id' => (int) $f->id,
                'nome' => (string) $f->nome,
                'cidade' => (string) $f->cidade,
                'plano' => $f->plano !== null ? (string) $f->plano : null,
                'vinculada' => $membro !== null,
                'ativas' => $membro !== null ? (int) ($ativasNoMembro[$membro] ?? 0) : (int) ($ativasNaPlataforma[$f->id] ?? 0),
                'planosAtivos' => $membro !== null ? (int) ($planos[$membro] ?? 0) : null,
                'modulos' => $membro !== null ? $this->modulosAtivos($membro) : [],
            ];
        })->values()->all();
    }

    /** @return list<string> rótulos dos pacotes da linha ligados na assinatura da empresa */
    public function modulosAtivos(int $empresa): array
    {
        $util = app(ModuleUtil::class);
        $saida = [];
        foreach (self::MODULOS as $pacote => $rotulo) {
            if ($util->hasThePermissionInSubscription($empresa, $pacote, 'superadmin_package')) {
                $saida[] = $rotulo;
            }
        }

        return $saida;
    }

    /** @param list<int>|null $associacaoIds */
    private function fichas(int $empresaDaPlataforma, ?array $associacaoIds): Collection
    {
        return DB::table('assoc_associacoes')
            ->where('business_id', $empresaDaPlataforma)
            ->where('situacao', '!=', 'desligada')
            ->when($associacaoIds !== null, fn ($q) => $q->whereIn('id', $associacaoIds))
            ->orderBy('nome')
            ->get(['id', 'nome', 'cidade', 'plano', 'empresa_id']);
    }
}
