<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\Receitas;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\CobrancaPedidaPeloDono;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\ConferenciaDeCobrancas;
use Modules\Forja\Services\Motor\EstadoDoCartao;
use Modules\Forja\Services\Motor\Gerente\Passos;

/**
 * "Cobra todos os vencidos acima de 30 dias": a cobrança em lote como tarefa do gerente.
 *
 * Passos:
 * 1. levantar (gerente) — lê os vencidos da empresa uma vez, fica com quem deve há mais de N dias
 *    (os maiores primeiro, até `projectmgmt.motor.gerente_limite_cobrancas`). Título com motivo
 *    sem conferir ({@see ConferenciaDeCobrancas}) sai da conta, como no ciclo.
 * 2. montar (gerente) — um cartão de cobrança por cliente, pelo MESMO caminho do pedido pelo nome
 *    ({@see CobrancaPedidaPeloDono::pedirParaGrupo}): mesmas travas (não cobrar, OS atrasada,
 *    cartão vivo). Nada é enviado aqui.
 * 3. aprovar (dono) — os cartões esperam o dono na lista de propostas, como qualquer cartão.
 *    O passo anda sozinho quando nenhum cartão do trabalho está mais "proposta".
 * 4. acompanhar (gerente) — lê o estado de cada cartão aprovado ({@see EstadoDoCartao}): soma o
 *    que entrou; cartão parado que depende do dono (ex.: envio desligado) para o trabalho com o
 *    motivo; termina quando todos pagaram ou passou `gerente_acompanhar_dias`.
 */
final class CobrarVencidosReceita implements ReceitaDeTrabalho
{
    public const TIPO = 'cobrar_vencidos';

    public function __construct(
        private readonly TitulosVencidosColetor $vencidos,
        private readonly ConferenciaDeCobrancas $conferencia,
        private readonly CobrancaPedidaPeloDono $cobranca,
        private readonly EstadoDoCartao $estados,
    ) {}

    public function tipo(): string
    {
        return self::TIPO;
    }

    public static function titulo(int $dias): string
    {
        return $dias > 0 ? 'Cobrar quem está devendo há mais de '.$dias.' dias' : 'Cobrar todos os vencidos';
    }

    /** @return list<array<string, mixed>> */
    public static function passosIniciais(int $dias): array
    {
        return [
            Passos::novo('levantar', $dias > 0 ? 'Levantar quem deve há mais de '.$dias.' dias' : 'Levantar quem está devendo', Passos::GERENTE),
            Passos::novo('montar', 'Montar um cartão de cobrança para cada cliente', Passos::GERENTE),
            Passos::novo('aprovar', 'Aprovar ou recusar os cartões de cobrança', Passos::DONO),
            Passos::novo('acompanhar', 'Acompanhar os pagamentos', Passos::GERENTE),
        ];
    }

    public function avancar(Trabalho $trabalho, array $passos, CarbonImmutable $hoje): array
    {
        $i = Passos::atual($passos);
        if ($i === null) {
            return $passos;
        }

        return match ($passos[$i]['chave'] ?? '') {
            'levantar'   => $this->levantar($trabalho, $passos, $i, $hoje),
            'montar'     => $this->montar($trabalho, $passos, $i, $hoje),
            'aprovar'    => $this->aprovar($trabalho, $passos, $i, $hoje),
            'acompanhar' => $this->acompanhar($trabalho, $passos, $i, $hoje),
            default      => $passos,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function levantar(Trabalho $trabalho, array $passos, int $i, CarbonImmutable $hoje): array
    {
        $businessId = (int) $trabalho->business_id;
        $dados = (array) ($trabalho->dados ?? []);
        $dias = max(0, (int) ($dados['dias'] ?? 0));
        $limite = max(1, (int) config('projectmgmt.motor.gerente_limite_cobrancas', 20));
        $bloqueados = $this->conferencia->idsBloqueados($businessId, $hoje);

        $grupos = [];
        $emConferencia = 0;
        foreach ($this->vencidos->coletar($businessId, $hoje) as $g) {
            $titulos = [];
            $atrasos = [];
            foreach ($g['titulos'] as $id => $valor) {
                if (isset($bloqueados[(int) $id])) {
                    continue; // cliente em conferência: fica de fora da cobrança (contado em $emConferencia)
                }
                $titulos[(int) $id] = (float) $valor;
                $atrasos[(int) $id] = (int) ($g['atrasos'][$id] ?? 0);
            }
            if ($titulos === []) {
                $emConferencia++;

                continue;
            }
            $maior = max($atrasos);
            if ($maior <= $dias) {
                continue;
            }
            $grupos[] = ['chave' => $g['chave'], 'cliente_id' => $g['cliente_id'], 'cliente' => $g['cliente'], 'total' => round(array_sum($titulos), 2), 'quantidade' => count($titulos), 'maior_atraso_dias' => $maior, 'titulos' => $titulos, 'atrasos' => $atrasos];
        }
        usort($grupos, static fn (array $a, array $b): int => [$b['total'], $a['chave']] <=> [$a['total'], $b['chave']]);
        $deFora = max(0, count($grupos) - $limite);
        $grupos = array_slice($grupos, 0, $limite);

        if ($grupos === []) {
            $resultado = $dias > 0 ? 'Ninguém deve há mais de '.$dias.' dias: nada a cobrar.' : 'Ninguém está devendo: nada a cobrar.';
            if ($emConferencia > 0) {
                $resultado .= ' '.$emConferencia.' '.($emConferencia === 1 ? 'cliente espera' : 'clientes esperam').' a conferência de títulos.';
            }

            return Passos::encerrar($passos, $i, $resultado);
        }

        $total = array_sum(array_column($grupos, 'total'));
        $resultado = sprintf('%d %s, %s em aberto.', count($grupos), count($grupos) === 1 ? 'cliente' : 'clientes', Passos::rs($total));
        if ($deFora > 0) {
            $resultado .= ' Fiquei com os '.$limite.' maiores; '.$deFora.' ficam para a próxima.';
        }
        if ($emConferencia > 0) {
            $resultado .= ' '.$emConferencia.' fora: títulos em conferência.';
        }
        $dados['grupos'] = $grupos;
        $trabalho->dados = $dados;

        return Passos::feito($passos, $i, $resultado);
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function montar(Trabalho $trabalho, array $passos, int $i, CarbonImmutable $hoje): array
    {
        $businessId = (int) $trabalho->business_id;
        $dados = (array) ($trabalho->dados ?? []);
        $cartoes = [];
        $fora = ['nao_cobrar' => 0, 'ja_falei' => 0, 'os_atrasada' => 0, 'sem_cadastro' => 0, 'outros' => 0];
        foreach ((array) ($dados['grupos'] ?? []) as $g) {
            $grupo = [
                'chave'             => (string) $g['chave'],
                'cliente_id'        => isset($g['cliente_id']) ? (int) $g['cliente_id'] : null,
                'cliente'           => (string) $g['cliente'],
                'total'             => (float) $g['total'],
                'quantidade'        => (int) $g['quantidade'],
                'maior_atraso_dias' => (int) $g['maior_atraso_dias'],
                'titulos'           => array_map('floatval', (array) $g['titulos']),
            ];
            $r = $this->cobranca->pedirParaGrupo($businessId, $grupo, $hoje, ['trabalho_id' => (int) $trabalho->id]);
            if ($r['tarefa'] !== null && in_array($r['status'], ['criada', Tarefa::PROPOSTA, Tarefa::APROVADA], true)) {
                $cartoes[] = (int) $r['tarefa']->id;
            } elseif (isset($fora[$r['status']])) {
                $fora[$r['status']]++;
            } else {
                $fora['outros']++;
            }
        }
        unset($dados['grupos']);
        $dados['fora'] = $fora;
        $trabalho->dados = $dados;

        $motivos = array_filter([
            $fora['nao_cobrar'] > 0 ? $fora['nao_cobrar'].' com a sua regra de não cobrar' : null,
            $fora['ja_falei'] > 0 ? $fora['ja_falei'].' com quem você já falou' : null,
            $fora['os_atrasada'] > 0 ? $fora['os_atrasada'].' com OS atrasada' : null,
            $fora['sem_cadastro'] > 0 ? $fora['sem_cadastro'].' sem cadastro de cliente' : null,
            $fora['outros'] > 0 ? $fora['outros'].' com cartão deixado para depois' : null,
        ]);
        $deFora = $motivos === [] ? '' : ' Ficaram de fora: '.implode(', ', $motivos).'.';

        if ($cartoes === []) {
            return Passos::encerrar($passos, $i, 'Nenhum cartão novo.'.$deFora);
        }
        $passos = Passos::feito($passos, $i, count($cartoes).' '.(count($cartoes) === 1 ? 'cartão montado' : 'cartões montados').'.'.$deFora, $cartoes);
        $passos[$i + 1]['cartoes'] = $cartoes;

        return $passos;
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function aprovar(Trabalho $trabalho, array $passos, int $i, CarbonImmutable $hoje): array
    {
        $ids = array_map('intval', (array) ($passos[$i]['cartoes'] ?? []));
        $cartoes = Tarefa::query()->where('business_id', (int) $trabalho->business_id)->whereIn('id', $ids === [] ? [0] : $ids)->get(['id', 'status']);
        $conta = [Tarefa::PROPOSTA => 0, Tarefa::APROVADA => 0, Tarefa::RECUSADA => 0, Tarefa::PARQUEADA => 0, 'outros' => 0];
        foreach ($cartoes as $c) {
            $conta[isset($conta[$c->status]) ? (string) $c->status : 'outros']++;
        }
        if ($conta[Tarefa::PROPOSTA] > 0) {
            return Passos::aFazer($passos, $i, 'faltam '.$conta[Tarefa::PROPOSTA].' de '.count($ids));
        }

        $resultado = sprintf('%d %s, %d %s, %d %s.', $conta[Tarefa::APROVADA], $conta[Tarefa::APROVADA] === 1 ? 'aprovado' : 'aprovados', $conta[Tarefa::RECUSADA], $conta[Tarefa::RECUSADA] === 1 ? 'recusado' : 'recusados', $conta[Tarefa::PARQUEADA], $conta[Tarefa::PARQUEADA] === 1 ? 'deixado para depois' : 'deixados para depois');
        if ($conta[Tarefa::APROVADA] === 0) {
            $passos = Passos::feito($passos, $i, $resultado);

            return Passos::encerrar($passos, $i + 1, 'Nenhum cartão aprovado: nada saiu para o cliente.');
        }
        $aprovados = $cartoes->where('status', Tarefa::APROVADA)->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        $passos = Passos::feito($passos, $i, $resultado);
        $passos[$i + 1]['cartoes'] = $aprovados;

        return $passos;
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function acompanhar(Trabalho $trabalho, array $passos, int $i, CarbonImmutable $hoje): array
    {
        $businessId = (int) $trabalho->business_id;
        $ids = array_map('intval', (array) ($passos[$i]['cartoes'] ?? []));
        $cartoes = Tarefa::query()->where('business_id', $businessId)->whereIn('id', $ids === [] ? [0] : $ids)->get();
        $estados = $this->estados->estados($businessId, $cartoes);

        $pagos = 0;
        $entrou = 0.0;
        $travado = null;
        foreach ($estados as $e) {
            if ($e['chave'] === 'resolvido') {
                $pagos++;
                $entrou += (float) ($e['valor'] ?? 0);
            } elseif ($e['precisa_de_voce'] && $travado === null) {
                $travado = trim(($e['detalhe'] ?? $e['rotulo']).' '.$e['proximo']);
            }
        }
        $n = count($estados);
        // Conta do sim nos cartões, não do passo de cima: uma orientação do dono pode estar entre os dois.
        $aprovar = collect($passos)->firstWhere('chave', 'aprovar');
        $desde = isset($aprovar['feito_em']) ? CarbonImmutable::parse((string) $aprovar['feito_em']) : $hoje;
        $prazo = max(1, (int) config('projectmgmt.motor.gerente_acompanhar_dias', 14));
        $resumo = sprintf('%d de %d já %s', $pagos, $n, $pagos === 1 ? 'pagou' : 'pagaram').($entrou > 0 ? ', entrou '.Passos::rs($entrou) : '');

        if ($n === 0 || $pagos === $n) {
            return Passos::feito($passos, $i, $n === 0 ? 'Nada a acompanhar.' : 'Todos pagaram: entrou '.Passos::rs($entrou).'.');
        }
        if ($hoje->startOfDay()->greaterThanOrEqualTo($desde->startOfDay()->addDays($prazo))) {
            return Passos::feito($passos, $i, ucfirst($resumo).' em '.$prazo.' dias.');
        }
        if ($travado !== null) {
            return Passos::parado(Passos::aFazer($passos, $i, $resumo), $i, $travado);
        }

        return Passos::aFazer($passos, $i, $resumo);
    }
}
