<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;

/**
 * Prontidão das 5 certidões por esfera (US-ASSOC-009 · ADR 0463 D5).
 *
 * Para cada esfera (federal, estadual, municipal): as certidões que ela pede, se cada uma está em dia
 * (na lista, não recusada, não substituída e com validade não vencida) e o tempo de CNPJ que a parceria
 * daquela esfera exige ({@see AlcanceMrosc}: 1 ano no município, 3 no estado e na União). A esfera está
 * pronta quando as certidões estão em dia e o tempo de CNPJ foi cumprido. `verde` = as 5 em dia.
 *
 * Só lê a empresa da associação (ADR 0093) e não devolve dado pessoal.
 */
final class ProntidaoDasCertidoes
{
    /** @return array{verde: bool, em_dia: int, total: int, anos_cnpj: int, esferas: list<array<string, mixed>>} */
    public function calcular(Associacao $associacao, ?CarbonImmutable $hoje = null): array
    {
        $hoje = ($hoje ?? CarbonImmutable::today())->startOfDay();
        $biz = (int) $associacao->business_id;
        $tipos = CatalogoDeDocumentos::tipos();
        $porEsfera = CatalogoDeDocumentos::certidoesPorEsfera();
        $todas = array_merge(...array_values($porEsfera));

        $motor = Schema::hasColumn('assoc_documentos', 'situacao');
        $docs = DB::table('assoc_documentos')
            ->where('business_id', $biz)->where('associacao_id', (int) $associacao->id)
            ->whereNull('removido_em')->whereIn('tipo', $todas)
            ->when($motor, fn ($q) => $q->whereNull('substituido_em')->where('situacao', '!=', 'recusado'))
            ->get(['tipo', 'validade']);

        $emDia = [];
        $validade = [];
        foreach ($docs as $d) {
            $ok = $d->validade === null || CarbonImmutable::parse((string) $d->validade)->startOfDay()->gte($hoje);
            if ($ok) {
                $emDia[$d->tipo] = true;
                $validade[$d->tipo] = $d->validade !== null ? substr((string) $d->validade, 0, 10) : null;
            }
        }

        $abertura = ProntidaoDaRede::aberturasDoMapa($biz, [(int) $associacao->id])[(int) $associacao->id] ?? $associacao->fundada_em?->toDateString();
        $anos = AlcanceMrosc::anos($abertura !== null ? (string) $abertura : null, new DateTimeImmutable($hoje->toDateString()));

        $esferas = [];
        foreach (CatalogoDeDocumentos::ESFERAS as $chave => $rotulo) {
            $certidoes = [];
            foreach ($porEsfera[$chave] ?? [] as $tipo) {
                $certidoes[] = ['tipo' => $tipo, 'nome' => $tipos[$tipo]['nome'], 'em_dia' => isset($emDia[$tipo]), 'validade' => $validade[$tipo] ?? null];
            }
            $anosExigidos = AlcanceMrosc::ANOS[CatalogoDeDocumentos::AMBITO_DA_ESFERA[$chave]];
            $certidoesOk = ! in_array(false, array_column($certidoes, 'em_dia'), true);
            $esferas[] = [
                'chave' => $chave,
                'rotulo' => $rotulo,
                'certidoes' => $certidoes,
                'certidoes_em_dia' => $certidoesOk,
                'anos_exigidos' => $anosExigidos,
                'tempo_ok' => $anos >= $anosExigidos,
                'pronta' => $certidoesOk && $anos >= $anosExigidos,
            ];
        }
        $emDiaTotal = count(array_filter($todas, static fn ($t) => isset($emDia[$t])));

        return [
            'verde' => $emDiaTotal === count($todas),
            'em_dia' => $emDiaTotal,
            'total' => count($todas),
            'anos_cnpj' => $anos,
            'esferas' => $esferas,
        ];
    }
}
