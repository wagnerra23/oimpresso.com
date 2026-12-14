<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\Aula;
use Modules\Associacoes\Entities\AulaAvaliacao;
use Modules\Associacoes\Entities\AulaInscricao;

/**
 * Aulas em grupo do plano Premium (US-ASSOC-046 · ADR 0483 e 0486 · UC-AAGRP do CASOS-APP-ASSOCIADO).
 *
 * Regras de acesso e de turma — o vídeo ao vivo (LiveKit, ADR 0446/0483) fica fora deste lote:
 *  - só associação com plano `premium`; sem ele, nada aparece para o associado (sem cadeado, sem "assine");
 *  - turma de até {@see self::MAX_VAGAS} associados (ADR 0486 D1.1);
 *  - a primeira aula só depois da avaliação individual registrada (ADR 0486 D1.3);
 *  - mensalidade em aberto NÃO tira a vaga (ADR 0483 D4.3): esta classe não consulta mensalidade;
 *  - os inscritos não se veem: o associado recebe só o número de vagas livres e se ELE está inscrito;
 *    a associação vê só números (inscritos por aula), nunca nomes (ADR 0483 D2.3 e D3.3);
 *  - a câmera do associado é vista só pela fisioterapeuta: {@see self::REGRA_CAMERA}, exposta como
 *    contrato para o PR do vídeo (a permissão de assinatura de trilhas é do backend, ADR 0483 D2.2).
 *
 * Nenhuma tela oferece compra ao associado: a aula "já está incluída na mensalidade da associação".
 */
final class AulasEmGrupo
{
    public const MAX_VAGAS = 6;

    /** Quem vê a câmera de um associado na aula: só quem conduz. Contrato para o token do vídeo. */
    public const REGRA_CAMERA = ['camera_do_associado_visivel_para' => ['fisioterapeuta'], 'associados_se_veem' => false, 'microfone_comeca' => 'desligado'];

    public const INCLUIDA = 'Já está incluída na sua mensalidade da associação.';

    public function premium(int $businessId, int $associacaoId): bool
    {
        return DB::table('assoc_associacoes')->where('business_id', $businessId)->where('id', $associacaoId)->value('plano') === 'premium';
    }

    /** @return array<string, mixed> */
    public static function regras(): array
    {
        return [
            'inicio' => ['required', 'date', 'after:now'],
            'titulo' => ['required', 'string', 'max:191'],
            'profissional' => ['nullable', 'string', 'max:120'],
            'vagas' => ['nullable', 'integer', 'between:1,'.self::MAX_VAGAS],
        ];
    }

    /** @return array<string, string> */
    public static function mensagens(): array
    {
        return [
            'inicio.after' => 'A aula precisa ser no futuro.',
            'titulo.required' => 'Dê um nome para a aula.',
            'vagas.between' => 'A turma tem de 1 a '.self::MAX_VAGAS.' associados.',
        ];
    }

    /** @param array<string, mixed> $dados */
    public function criar(Associacao $associacao, array $dados, int $userId): Aula
    {
        if (! $this->premium((int) $associacao->business_id, (int) $associacao->id)) {
            throw new InvalidArgumentException('As aulas em grupo são do plano Premium da associação.');
        }

        return Aula::withoutGlobalScopes() // SUPERADMIN: grava na empresa da associação já alcançada pelo controller.
            ->create([
                'business_id' => (int) $associacao->business_id,
                'associacao_id' => (int) $associacao->id,
                'inicio' => $dados['inicio'],
                'titulo' => trim((string) $dados['titulo']),
                'profissional' => $dados['profissional'] ?? null,
                'vagas' => min(self::MAX_VAGAS, (int) ($dados['vagas'] ?? self::MAX_VAGAS)),
                'created_by' => $userId,
            ]);
    }

    public function registrarAvaliacao(Associada $a, string $data, int $userId): void
    {
        AulaAvaliacao::withoutGlobalScopes() // SUPERADMIN: associada já alcançada pelo controller.
            ->updateOrCreate(
                ['business_id' => (int) $a->business_id, 'associada_id' => (int) $a->id],
                ['avaliada_em' => $data, 'registrada_por' => $userId],
            );
    }

    public function avaliada(Associada $a): bool
    {
        return AulaAvaliacao::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa vem do token assinado.
            ->where('business_id', (int) $a->business_id)->where('associada_id', (int) $a->id)->exists();
    }

    /**
     * O que o associado vê. `null` quando a associação não tem Premium: a tela e o cartão não existem.
     *
     * @return array{avaliada: bool, incluida: string, aulas: list<array<string, mixed>>}|null
     */
    public function doAssociado(Associada $a): ?array
    {
        $biz = (int) $a->business_id;
        if (! $this->premium($biz, (int) $a->associacao_id)) {
            return null;
        }
        $aulas = Aula::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa vem do token assinado.
            ->where('business_id', $biz)->where('associacao_id', (int) $a->associacao_id)
            ->whereNull('cancelada_em')->where('inicio', '>', now()->subHours(2))
            ->orderBy('inicio')->limit(20)->get();
        $inscritos = $this->inscritosPorAula($biz, $aulas->pluck('id')->all());
        $minhas = AulaInscricao::withoutGlobalScopes() // SUPERADMIN: idem.
            ->where('business_id', $biz)->where('associada_id', (int) $a->id)
            ->whereIn('aula_id', $aulas->pluck('id')->all())->pluck('aula_id')->map(fn ($v) => (int) $v)->all();
        $avaliada = $this->avaliada($a);

        return [
            'avaliada' => $avaliada,
            'incluida' => self::INCLUIDA,
            'aulas' => $aulas->map(function (Aula $aula) use ($inscritos, $minhas) {
                $vagas = max(0, (int) $aula->vagas - ($inscritos[(int) $aula->id] ?? 0));

                return [
                    'id' => (int) $aula->id,
                    'titulo' => (string) $aula->titulo,
                    'quando' => $aula->inicio->format('Y-m-d H:i'),
                    'profissional' => $aula->profissional,
                    'vagas_livres' => $vagas,
                    'inscrito' => in_array((int) $aula->id, $minhas, true),
                ];
            })->values()->all(),
        ];
    }

    /**
     * Inscreve o associado. Recusas com recado claro; NUNCA consulta mensalidade (ADR 0483 D4.3).
     *
     * @return array{ok: bool, recado: string|null, proxima: string|null}
     */
    public function inscrever(Associada $a, int $aulaId): array
    {
        $biz = (int) $a->business_id;
        if (! $this->premium($biz, (int) $a->associacao_id)) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
        }
        /** @var Aula|null $aula */
        $aula = Aula::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa vem do token assinado.
            ->where('business_id', $biz)->where('associacao_id', (int) $a->associacao_id)
            ->whereNull('cancelada_em')->where('inicio', '>', now())->find($aulaId);
        if ($aula === null) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
        }
        if (! $this->avaliada($a)) {
            return ['ok' => false, 'recado' => 'Antes da primeira aula, a fisioterapeuta faz uma avaliação com você. Fale com a associação para marcar.', 'proxima' => null];
        }

        return DB::transaction(function () use ($a, $aula, $biz) {
            // Trava a linha da aula: duas inscrições ao mesmo tempo não passam de 6.
            Aula::withoutGlobalScopes()->whereKey($aula->id)->lockForUpdate()->first(); // SUPERADMIN: mesma aula, mesma empresa.
            $ja = AulaInscricao::withoutGlobalScopes() // SUPERADMIN: idem.
                ->where('business_id', $biz)->where('aula_id', (int) $aula->id)->where('associada_id', (int) $a->id)->exists();
            if ($ja) {
                return ['ok' => true, 'recado' => null, 'proxima' => null];
            }
            $ocupadas = AulaInscricao::withoutGlobalScopes() // SUPERADMIN: idem.
                ->where('business_id', $biz)->where('aula_id', (int) $aula->id)->count();
            if ($ocupadas >= min(self::MAX_VAGAS, (int) $aula->vagas)) {
                $proxima = Aula::withoutGlobalScopes() // SUPERADMIN: idem.
                    ->where('business_id', $biz)->where('associacao_id', (int) $aula->associacao_id)
                    ->whereNull('cancelada_em')->where('inicio', '>', $aula->inicio)->orderBy('inicio')->value('inicio');

                return ['ok' => false, 'recado' => 'Turma cheia.', 'proxima' => $proxima !== null ? \Illuminate\Support\Carbon::parse($proxima)->format('Y-m-d H:i') : null];
            }
            AulaInscricao::withoutGlobalScopes()->create(['business_id' => $biz, 'aula_id' => (int) $aula->id, 'associada_id' => (int) $a->id]); // SUPERADMIN: idem.

            return ['ok' => true, 'recado' => null, 'proxima' => null];
        });
    }

    public function sair(Associada $a, int $aulaId): void
    {
        AulaInscricao::withoutGlobalScopes() // SUPERADMIN: rota pública; empresa vem do token assinado.
            ->where('business_id', (int) $a->business_id)->where('associada_id', (int) $a->id)->where('aula_id', $aulaId)->delete();
    }

    /**
     * O que a associação vê: aulas com inscritos por número, sem nome.
     *
     * @param list<int> $associacoes
     * @return list<array{id: int, titulo: string, quando: string, profissional: string|null, vagas: int, inscritos: int}>
     */
    public function daAssociacao(int $businessId, array $associacoes): array
    {
        $aulas = Aula::query()->where('business_id', $businessId)->whereIn('associacao_id', $associacoes ?: [0])
            ->whereNull('cancelada_em')->where('inicio', '>', now()->subDays(30))->orderBy('inicio')->limit(100)->get();
        $inscritos = $this->inscritosPorAula($businessId, $aulas->pluck('id')->all());

        return $aulas->map(fn (Aula $a) => [
            'id' => (int) $a->id,
            'titulo' => (string) $a->titulo,
            'quando' => $a->inicio->format('Y-m-d H:i'),
            'profissional' => $a->profissional,
            'vagas' => (int) $a->vagas,
            'inscritos' => (int) ($inscritos[(int) $a->id] ?? 0),
        ])->values()->all();
    }

    /** @param list<int> $ids @return array<int, int> */
    private function inscritosPorAula(int $biz, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return AulaInscricao::withoutGlobalScopes() // SUPERADMIN: contagem filtrada pela empresa explícita.
            ->where('business_id', $biz)->whereIn('aula_id', $ids)
            ->selectRaw('aula_id, count(*) as n')->groupBy('aula_id')->pluck('n', 'aula_id')
            ->map(fn ($v) => (int) $v)->all();
    }
}
