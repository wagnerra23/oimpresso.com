<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Ferramentas;

use Carbon\CarbonImmutable;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\OsAtrasadaFonte;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\CartaoDoTrabalho;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\FerramentaDeLeitura;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\Formato;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\ProponeCartoes;

/**
 * OS atrasadas ou vencendo hoje, pelo mesmo Quadro da Produção que o motor e a ferramenta
 * `producao-os-atrasadas` do MCP de negócio leem ({@see OsAtrasadaFonte}). O "por quê" é a etapa em
 * que a OS parou no quadro. Linha vira cartão "avisar o cliente do atraso" quando o dono pediu aviso.
 */
class OsAtrasadasFerramenta implements FerramentaDeLeitura, ProponeCartoes
{
    public function __construct(
        private readonly OsAtrasadaFonte $fonte,
        private readonly CartaoDoTrabalho $cartoes,
    ) {}

    public function nome(): string
    {
        return 'os_atrasadas';
    }

    public function descricao(): string
    {
        return 'Ordens de serviço atrasadas ou vencendo hoje no quadro da produção: cliente, prazo, dias de atraso, etapa em que parou e valor, as mais atrasadas primeiro.';
    }

    public function parametros(): array
    {
        return [
            'limite' => ['tipo' => 'inteiro', 'padrao' => 20, 'min' => 1, 'max' => 50, 'descricao' => 'quantas OS listar'],
        ];
    }

    public function passo(array $args): string
    {
        return 'Ver no quadro da produção as OS atrasadas e onde cada uma parou';
    }

    public function acao(): string
    {
        return 'avisar_os';
    }

    public function ler(int $businessId, array $args, CarbonImmutable $hoje): array
    {
        $todas = $this->candidatas($businessId, $hoje);
        $top = array_slice($todas, 0, (int) $args['limite']);

        $linhas = [];
        $chaves = [];
        $etapas = [];
        foreach ($top as $c) {
            $e = $c->explicacao;
            $etapa = trim((string) ($e['etapa'] ?? ''));
            $etapa = $etapa !== '' ? $etapa : 'sem etapa no quadro';
            $etapas[$etapa] = ($etapas[$etapa] ?? 0) + 1;
            $linhas[] = [
                (string) ($e['numero'] ?? ''),
                (string) ($e['cliente'] ?? ''),
                Formato::data((string) ($e['prazo'] ?? '')),
                (string) ($e['atraso'] ?? '') === 'vence hoje' ? 'vence hoje' : Formato::n((int) ($e['dias_atraso'] ?? 0)),
                $etapa,
                Formato::rs($c->rsEmJogo),
            ];
            $chaves[] = $c->chave;
        }

        if ($todas === []) {
            $resumo = 'Nenhuma OS atrasada nem vencendo hoje no quadro da produção.';
        } else {
            arsort($etapas);
            $maisComum = (string) array_key_first($etapas);
            $resumo = sprintf(
                '%s atrasada%s ou vencendo hoje, somando %s. Onde mais param: %s (%s).',
                Formato::plural(count($todas), 'OS', 'OS'), count($todas) === 1 ? '' : 's',
                Formato::rs(round(array_sum(array_map(static fn (Candidata $c): float => $c->rsEmJogo, $todas)), 2)),
                $maisComum, Formato::plural($etapas[$maisComum], 'OS', 'OS'),
            );
        }

        return [
            'resumo'  => $resumo,
            'colunas' => ['OS', 'Cliente', 'Prazo', 'Dias de atraso', 'Parou em', 'Valor'],
            'linhas'  => $linhas,
            'chaves'  => $chaves,
            'de_onde' => 'Quadro da produção da empresa (cartões com prazo vencido ou vencendo hoje), com o valor da OS ou da venda ligada a ela.',
        ];
    }

    public function propor(int $businessId, array $args, string $chave, CarbonImmutable $hoje, array $extra): array
    {
        foreach ($this->candidatas($businessId, $hoje) as $c) {
            if ($c->chave === $chave) {
                return $this->cartoes->daCandidata($businessId, $c, $hoje, $extra);
            }
        }

        return ['status' => 'sem_linha', 'tarefa' => null];
    }

    /**
     * @return list<Candidata>
     */
    private function candidatas(int $businessId, CarbonImmutable $hoje): array
    {
        // Contexto SÓ em memória: os sinais que a fonte registra aqui não são gravados.
        $ctx = new ContextoDoCiclo($businessId, $hoje->startOfDay(), (array) config('projectmgmt.motor', []), null, 0.0);
        $lista = $this->fonte->candidatas($ctx);
        usort($lista, static fn (Candidata $a, Candidata $b): int => [(int) ($b->explicacao['dias_atraso'] ?? 0), $b->rsEmJogo, $a->chave]
            <=> [(int) ($a->explicacao['dias_atraso'] ?? 0), $a->rsEmJogo, $b->chave]);

        return $lista;
    }
}
