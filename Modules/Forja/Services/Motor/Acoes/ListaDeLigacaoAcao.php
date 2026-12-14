<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Coletores\VendasColetor;
use Modules\Forja\Services\Motor\Fontes\VendasAbaixoDaMetaFonte;

/**
 * Vendas · `revisar_vendas_mes`: rascunho interno de ação comercial quando o mês está abaixo do
 * esperado (VendasAbaixoDaMetaFonte). Nada vai para cliente nenhum.
 *
 * `preparar()` relê as vendas da própria empresa agora e monta a LISTA DE LIGAÇÃO: os clientes que
 * mais compraram nos 90 dias antes do início do período e não compraram desde então (o cliente
 * balcão fica de fora), do maior para o menor, até `lista_ligacao_max` (padrão 10). Nome, quanto
 * comprou e a última compra; sem telefone no texto (o vendedor abre o cadastro). Período já fechado
 * ou ninguém parado = nada a guardar.
 *
 * A lista fica em `forja_motor_rascunhos` (alvo `vendas_mes`); quem liga é a equipe.
 */
final class ListaDeLigacaoAcao extends RascunhoDoGerente
{
    public const ACAO = VendasAbaixoDaMetaFonte::ACAO;

    /** Dias antes do início do período em que o cliente comprava. */
    public const DIAS_BASE = 90;

    public function __construct(private readonly VendasColetor $vendas = new VendasColetor()) {}

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    protected function alvoTipo(): string
    {
        return 'vendas_mes';
    }

    protected function ondeAplicar(): string
    {
        return 'Lista guardada para a equipe ligar. Nada foi mandado a cliente.';
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        if (empty($exp['periodo_ini']) || empty($exp['periodo_fim'])) {
            return $this->dispensada('O cartão não tem o período das vendas.');
        }
        $ini = CarbonImmutable::parse((string) $exp['periodo_ini'])->startOfDay();
        $fim = CarbonImmutable::parse((string) $exp['periodo_fim'])->startOfDay();
        if (CarbonImmutable::now('America/Sao_Paulo')->startOfDay()->gt($fim)) {
            return $this->dispensada('O período destas vendas já fechou.');
        }

        $max = max(1, min(30, (int) config('projectmgmt.motor.lista_ligacao_max', 10)));
        $clientes = $this->vendas->clientesQueParam($businessId, $ini, self::DIAS_BASE, $max);
        $nomes = $this->nomes($businessId, array_column($clientes, 'cliente_id'));
        $clientes = array_values(array_filter($clientes, static fn (array $c): bool => isset($nomes[$c['cliente_id']])));
        if ($clientes === []) {
            return $this->dispensada('Nenhum cliente que comprava antes do período ficou sem comprar: não há lista de ligação.');
        }

        $linhas = [sprintf('Clientes para ligar: compravam nos %d dias antes de %s e não compraram desde então.', self::DIAS_BASE, $ini->format('d/m/Y'))];
        foreach ($clientes as $i => $c) {
            $linhas[] = sprintf('%d. %s: %s em %d %s, a última em %s', $i + 1, $nomes[$c['cliente_id']], self::rs($c['total']), $c['vendas'], $c['vendas'] === 1 ? 'compra' : 'compras', self::data($c['ultima']));
        }
        $realizado = round((float) ($exp['realizado'] ?? 0), 2);
        $esperado = round((float) ($exp['esperado'] ?? 0), 2);
        if ($esperado > 0) {
            $linhas[] = sprintf('Vendas do período até o cartão: %s de %s esperados.', self::rs($realizado), self::rs($esperado));
        }
        $linhas[] = 'A lista é só para a equipe. Nada é mandado ao cliente.';

        $lista = array_map(static fn (array $c): array => $c + ['nome' => $nomes[$c['cliente_id']]], $clientes);

        return $this->pronto(implode("\n", $linhas), [
            'periodo_ini' => $ini->toDateString(),
            'periodo_fim' => $fim->toDateString(),
            'dias_base'   => self::DIAS_BASE,
            'clientes'    => $lista,
            'total_base'  => round(array_sum(array_column($clientes, 'total')), 2),
            'realizado'   => $realizado,
            'esperado'    => $esperado,
        ], isset($exp['periodo_id']) ? (int) $exp['periodo_id'] : null);
    }

    /**
     * Nomes dos clientes, só da empresa.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function nomes(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('contacts')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $colunas = Schema::hasColumn('contacts', 'supplier_business_name') ? ['id', 'name', 'supplier_business_name'] : ['id', 'name'];
        $saida = [];
        foreach (DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $ids)->get($colunas) as $c) {
            $nome = trim((string) ($c->name ?? ''));
            if ($nome === '') {
                $nome = trim((string) ($c->supplier_business_name ?? ''));
            }
            if ($nome !== '') {
                $saida[(int) $c->id] = $nome;
            }
        }

        return $saida;
    }
}
