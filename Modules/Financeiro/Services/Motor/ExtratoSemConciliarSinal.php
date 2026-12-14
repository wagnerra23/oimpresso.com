<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal `extrato_sem_conciliar`: lançamentos do extrato bancário (`fin_extrato_lancamentos`, vindos
 * da API do banco, do OFX ou digitados) ainda sem conciliar há `dias` dias ou mais (onda D do
 * gerente, fonte `conciliar_extrato` da Forja).
 *
 * "Sem conciliar" = status `pendente` ou `sugerido` (a sugestão existe, mas ninguém confirmou), a
 * mesma régua da tela de conciliação. Um fato por conta bancária, com os lançamentos mais antigos
 * primeiro (no máximo {@see self::MAX_LANCAMENTOS} ids, para medir depois quantos foram conciliados).
 * Nome da conta: `accounts.name` do núcleo (a conta bancária é 1-1 com ela); sem nome, banco e agência.
 *
 * Só leitura, só a empresa pedida (`business_id` em toda consulta), tabela ou coluna ausente = vazio.
 */
final class ExtratoSemConciliarSinal implements SinaisDoModulo
{
    public const SINAL = 'extrato_sem_conciliar';

    public const MAX_LANCAMENTOS = 500;

    private const DIAS_PADRAO = 5;

    private const ABERTOS = ['pendente', 'sugerido'];

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! $this->instalado()) {
            return [];
        }
        $dias = max(1, (int) ($parametros['dias'] ?? self::DIAS_PADRAO));
        $corte = $hoje->startOfDay()->subDays($dias)->toDateString();

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $linhas = DB::table('fin_extrato_lancamentos')
            ->where('business_id', $businessId)
            ->whereIn('status', self::ABERTOS)
            ->whereDate('data', '<=', $corte)
            ->orderBy('conta_bancaria_id')->orderBy('data')->orderBy('id')
            ->get(['id', 'conta_bancaria_id', 'data', 'valor', 'tipo', 'status']);
        if ($linhas->isEmpty()) {
            return [];
        }

        $porConta = [];
        foreach ($linhas as $l) {
            $porConta[(int) $l->conta_bancaria_id][] = $l;
        }
        $nomes = $this->nomesDasContas($businessId, array_keys($porConta));

        $fatos = [];
        foreach ($porConta as $contaId => $lancamentos) {
            $entradas = 0.0;
            $saidas = 0.0;
            $sugeridos = 0;
            foreach ($lancamentos as $l) {
                $valor = abs(round((float) $l->valor, 2));
                if (strtoupper((string) $l->tipo) === 'C') {
                    $entradas += $valor;
                } else {
                    $saidas += $valor;
                }
                if ($l->status === 'sugerido') {
                    $sugeridos++;
                }
            }
            $maisAntigo = CarbonImmutable::parse((string) $lancamentos[0]->data)->startOfDay();
            $fatos[] = [
                'referencia' => 'conta:'.$contaId,
                'dados'      => [
                    'conta_id'         => $contaId,
                    'conta'            => $nomes[$contaId] ?? 'conta bancária #'.$contaId,
                    'quantidade'       => count($lancamentos),
                    'sugeridos'        => $sugeridos,
                    'entradas'         => round($entradas, 2),
                    'saidas'           => round($saidas, 2),
                    'mais_antigo'      => $maisAntigo->toDateString(),
                    'dias_mais_antigo' => (int) $maisAntigo->diffInDays($hoje->startOfDay()),
                    'dias_minimo'      => $dias,
                    'lancamentos'      => array_map(static fn (object $l): int => (int) $l->id, array_slice($lancamentos, 0, self::MAX_LANCAMENTOS)),
                ],
            ];
        }

        usort($fatos, static fn (array $a, array $b): int => strnatcmp($a['referencia'], $b['referencia']));

        return $fatos;
    }

    /**
     * `pendentes`: ids ainda sem conciliar na conta, os mais antigos primeiro (até 2× o máximo
     * listado), para o motor ver quais dos lançamentos do cartão já foram conciliados.
     */
    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $contaId = str_starts_with($referencia, 'conta:') ? (int) substr($referencia, 6) : 0;
        if ($businessId <= 0 || $contaId <= 0 || ! $this->instalado()) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $base = DB::table('fin_extrato_lancamentos')
            ->where('business_id', $businessId)
            ->where('conta_bancaria_id', $contaId)
            ->whereIn('status', self::ABERTOS);

        return [
            'quantidade_pendente' => (clone $base)->count(),
            'pendentes'           => array_map(
                static fn ($id): int => (int) $id,
                (clone $base)->orderBy('data')->orderBy('id')->limit(2 * self::MAX_LANCAMENTOS)->pluck('id')->all(),
            ),
        ];
    }

    private function instalado(): bool
    {
        return Schema::hasTable('fin_extrato_lancamentos') && Schema::hasColumn('fin_extrato_lancamentos', 'status');
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function nomesDasContas(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('fin_contas_bancarias')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $contas = DB::table('fin_contas_bancarias')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get(['id', 'account_id', 'banco_codigo', 'agencia']);

        $nomesCore = [];
        $accountIds = array_values(array_filter(array_map(static fn (object $c): int => (int) ($c->account_id ?? 0), $contas->all())));
        if ($accountIds !== [] && Schema::hasTable('accounts')) {
            foreach (DB::table('accounts')->where('business_id', $businessId)->whereIn('id', $accountIds)->get(['id', 'name']) as $a) {
                $nomesCore[(int) $a->id] = trim((string) $a->name);
            }
        }

        $saida = [];
        foreach ($contas as $c) {
            $nome = $nomesCore[(int) ($c->account_id ?? 0)] ?? '';
            $saida[(int) $c->id] = $nome !== '' ? $nome : trim(sprintf('banco %s agência %s', (string) $c->banco_codigo, (string) $c->agencia));
        }

        return $saida;
    }
}
