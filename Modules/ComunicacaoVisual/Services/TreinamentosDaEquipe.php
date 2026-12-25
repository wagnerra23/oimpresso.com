<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Treinamento;

/**
 * Treinamento com validade de cada pessoa (US-COMVIS-064): sem altura ou elétrica em dia, a pessoa não é escalada na
 * instalação que exige. Só trava com a função "treinamentos" ligada. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class TreinamentosDaEquipe
{
    public const TIPOS = ['altura' => 'trabalho em altura (NR-35)', 'eletrica' => 'elétrica (NR-10)'];

    /** O que uma instalação pode exigir: treinamento, ou análise de risco assinada no dia. */
    public const EXIGENCIAS = ['altura', 'eletrica', 'risco'];

    public function __construct(private readonly RecursosDaGrafica $recursos) {}

    public function gravar(int $businessId, int $userId, string $tipo, string $validade): Treinamento
    {
        isset(self::TIPOS[$tipo]) || throw new \DomainException('Escolha o tipo do treinamento.');
        DB::table('users')->where('business_id', $businessId)->where('id', $userId)->whereNull('deleted_at')->exists()
            || throw new \DomainException('A pessoa tem que ser desta empresa.');

        return Treinamento::query()->updateOrCreate(['business_id' => $businessId, 'user_id' => $userId, 'tipo' => $tipo], ['validade' => Carbon::parse($validade)->toDateString()]);
    }

    /**
     * @param  list<int>  $equipe
     * @param  list<string>  $exige
     *
     * @throws \DomainException alguém sem treinamento, ou com ele vencido no fim da instalação
     */
    public function exigir(int $businessId, array $equipe, array $exige, CarbonInterface $ate): void
    {
        $tipos = array_values(array_intersect($exige, array_keys(self::TIPOS)));
        if ($tipos === [] || ! $this->recursos->ligado($businessId, 'treinamentos')) {
            return;
        }
        $valem = DB::table('comvis_treinamentos')->where('business_id', $businessId)->whereIn('user_id', $equipe)->whereIn('tipo', $tipos)->get(['user_id', 'tipo', 'validade'])
            ->mapWithKeys(fn ($t) => [$t->user_id.':'.$t->tipo => (string) $t->validade]);
        foreach ($equipe as $pessoa) {
            foreach ($tipos as $tipo) {
                $validade = $valem[$pessoa.':'.$tipo] ?? null;
                if ($validade !== null && substr($validade, 0, 10) >= $ate->toDateString()) {
                    continue;
                }
                $u = DB::table('users')->where('business_id', $businessId)->where('id', $pessoa)->first(['first_name', 'last_name']);
                $quem = trim($u?->first_name.' '.$u?->last_name);
                $em = $validade === null ? null : Carbon::parse($validade);
                throw new \DomainException(($em === null ? "{$quem} não tem treinamento de ".self::TIPOS[$tipo] : 'O treinamento de '.self::TIPOS[$tipo]." de {$quem} ".($em->lt(Carbon::today()) ? 'venceu' : 'vence').' em '.$em->format('d/m/Y')
                    .($em->lt(Carbon::today()) ? '' : ', antes do fim do serviço')).'. Cadastre em Dia da equipe, no cartão Treinamentos.');
            }
        }
    }

    /** @return list<array{user_id: int, nome: string, tipo: string, validade: string, vencido: bool}> */
    public function listar(int $businessId): array
    {
        return DB::table('comvis_treinamentos as t')->join('users as u', fn ($j) => $j->on('u.id', '=', 't.user_id')->on('u.business_id', '=', 't.business_id'))
            ->where('t.business_id', $businessId)->orderBy('t.validade')->get(['t.user_id', 't.tipo', 't.validade', 'u.first_name', 'u.last_name'])
            ->map(fn ($t) => ['user_id' => (int) $t->user_id, 'nome' => trim($t->first_name.' '.$t->last_name), 'tipo' => (string) $t->tipo, 'validade' => substr((string) $t->validade, 0, 10),
                'vencido' => substr((string) $t->validade, 0, 10) < Carbon::today()->toDateString()])->all();
    }
}
