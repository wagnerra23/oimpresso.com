<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Dto\NovoTituloAReceber;

/** Contribuição da associação filiada para a rede: valor fixo por mês ou por associado ativo, uma por mês. */
final class ContribuicaoDasFiliadas
{
    public const ORIGEM = 'assoc_contribuicao';

    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    /** @return array{criadas: int, total: float, puladas: list<string>} */
    public function gerar(int $businessId, int $autorId, Carbon $mes): array
    {
        $this->funcoes->exigir($businessId, 'associacoes', 'contribuicao');
        $valor = (int) round(((float) $this->funcoes->ajuste($businessId, 'associacoes', 'contribuicao', 'valor')) * 100);
        $porAssociado = $this->funcoes->ajuste($businessId, 'associacoes', 'contribuicao', 'base') === 'associado';
        $dia = (int) $this->funcoes->ajuste($businessId, 'associacoes', 'contribuicao', 'dia');
        if ($valor <= 0) {
            throw new DomainException('Defina o valor da contribuição em Funções.');
        }
        $criadas = 0;
        $total = 0;
        $puladas = [];
        foreach (Associacao::query()->where('business_id', $businessId)->where('situacao', 'ativa')->orderBy('id')->get() as $a) {
            // SUPERADMIN: a filiada com empresa própria guarda os associados lá; aqui só se conta quantos são.
            $n = Associada::withoutGlobalScopes()->where('business_id', (int) ($a->empresa_id ?? $businessId))->when($a->empresa_id === null, fn ($q) => $q->where('associacao_id', $a->id))->where('situacao', 'ativa')->count();
            $c = $porAssociado ? $valor * $n : $valor;
            if ($c <= 0 || $a->representante_contact_id === null) {
                $puladas[] = $a->nome.($c <= 0 ? ': sem associado ativo' : ': sem representante para cobrar');

                continue;
            }
            $criou = DB::transaction(function () use ($a, $businessId, $autorId, $mes, $porAssociado, $n, $c, $dia) {
                DB::table('assoc_associacoes')->where('id', $a->id)->lockForUpdate()->value('id');
                if (DB::table('assoc_contribuicoes')->where('business_id', $businessId)->where('associacao_id', $a->id)->where('competencia', $mes->format('Y-m'))->exists()) {
                    return false;
                }
                $vence = max($mes->copy()->startOfMonth()->day($dia), today());
                $id = (int) DB::table('assoc_contribuicoes')->insertGetId(['business_id' => $businessId, 'associacao_id' => $a->id, 'competencia' => $mes->format('Y-m'), 'associados' => $porAssociado ? $n : null, 'valor' => $c / 100, 'vence_em' => $vence->toDateString(),
                    'created_by' => $autorId, 'created_at' => now(), 'updated_at' => now()]);
                app(CriaTituloAReceber::class)->criarAReceber(new NovoTituloAReceber(businessId: $businessId, contatoId: (int) $a->representante_contact_id, valor: $c / 100, vencimento: $vence, descricao: 'Contribuição de '.$a->nome.' · '.$mes->format('m/Y'),
                    origemTipo: self::ORIGEM, origemId: $id, criadoPor: $autorId, competenciaMes: $mes->format('Y-m'), metadata: ['source' => 'associacao_contribuicao', 'associacao_id' => (int) $a->id]));

                return true;
            });
            if ($criou) {
                $criadas++;
                $total += $c;
            }
        }

        return ['criadas' => $criadas, 'total' => $total / 100, 'puladas' => $puladas];
    }
}
