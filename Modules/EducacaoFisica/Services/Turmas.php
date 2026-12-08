<?php

declare(strict_types=1);

namespace Modules\EducacaoFisica\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\EducacaoFisica\Entities\Matricula;
use Modules\EducacaoFisica\Entities\Presenca;
use Modules\EducacaoFisica\Entities\Turma;
use Modules\LinhaCuidado\Entities\Plano;

/**
 * Regra única de vagas e lista de espera (US-EF-005). Matricular ocupa vaga se houver; senão o
 * paciente entra na espera, em ordem de chegada. Quando alguém sai, o primeiro da espera entra.
 * A turma é travada (lockForUpdate) para duas matrículas ao mesmo tempo não passarem das vagas.
 */
class Turmas
{
    public function matricular(Turma $turma, Plano $plano): Matricula
    {
        return DB::transaction(function () use ($turma, $plano) {
            Turma::query()->whereKey($turma->id)->lockForUpdate()->first();
            $ja = Matricula::query()->where('turma_id', $turma->id)->where('paciente_id', $plano->paciente_id)
                ->where('situacao', '!=', Matricula::SAIU)->first();
            if ($ja !== null) {
                return $ja;
            }

            return Matricula::query()->create([
                'business_id' => $turma->business_id, 'turma_id' => $turma->id, 'plano_id' => $plano->id, 'paciente_id' => $plano->paciente_id,
                'situacao' => $turma->ocupadas() < $turma->vagas ? Matricula::ATIVA : Matricula::ESPERA, 'chegou_em' => now(),
            ]);
        });
    }

    /** Tira da turma e chama o primeiro da espera para a vaga. Devolve quem entrou, se alguém. */
    public function sair(Matricula $m): ?Matricula
    {
        return DB::transaction(function () use ($m) {
            $turma = Turma::query()->whereKey($m->turma_id)->lockForUpdate()->firstOrFail();
            $m->forceFill(['situacao' => Matricula::SAIU, 'saiu_em' => now()])->save();
            if ($turma->ocupadas() >= $turma->vagas) {
                return null;
            }
            $proximo = Matricula::query()->where('turma_id', $turma->id)->where('situacao', Matricula::ESPERA)
                ->orderBy('chegou_em')->orderBy('id')->first();
            $proximo?->forceFill(['situacao' => Matricula::ATIVA])->save();

            return $proximo;
        });
    }

    /** Posição na lista de espera (1 = a próxima), ou null se não está esperando. */
    public function posicao(Matricula $m): ?int
    {
        if ($m->situacao !== Matricula::ESPERA) {
            return null;
        }

        return Matricula::query()->where('turma_id', $m->turma_id)->where('situacao', Matricula::ESPERA)
            ->where(fn ($q) => $q->where('chegou_em', '<', $m->chegou_em)->orWhere(fn ($w) => $w->where('chegou_em', $m->chegou_em)->where('id', '<', $m->id)))
            ->count() + 1;
    }

    /** Faltas seguidas nas aulas já encerradas desde a matrícula (da mais recente para trás). */
    public function faltasSeguidas(Matricula $m, Turma $turma, ?Carbon $agora = null): int
    {
        if ($m->situacao !== Matricula::ATIVA) {
            return 0;
        }
        $agora ??= now();
        $presentes = Presenca::query()->where('matricula_id', $m->id)->pluck('aula_em')->map(fn ($d) => $d->toDateString())->all();
        $faltas = 0;
        // Olha no máximo 120 dias para trás: o que importa é a sequência recente.
        $limite = $m->chegou_em->copy()->startOfDay()->max($agora->copy()->subDays(120)->startOfDay());
        for ($dia = $agora->copy()->startOfDay(); $dia->gte($limite); $dia->subDay()) {
            $janela = $turma->janela($dia);
            if ($janela === null || $janela[1]->gt($agora) || $janela[1]->lt($m->chegou_em)) {
                continue;
            }
            if (in_array($dia->toDateString(), $presentes, true)) {
                break;
            }
            $faltas++;
        }

        return $faltas;
    }
}
