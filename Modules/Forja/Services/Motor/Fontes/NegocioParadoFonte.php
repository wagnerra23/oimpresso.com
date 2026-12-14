<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use App\Contracts\Motor\LeitorDeSinais;
use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\NomesDosContatos;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\EmailEAgenda\DadoDeFora;

/**
 * Vendas · retomar um negócio do funil do CRM parado há `negocio_parado_dias` dias (onda D).
 *
 * O fato vem do CRM pelo sinal `negocio_parado` ({@see LeitorDeSinais}): negócio aberto (fora de
 * ganho e perdido) sem nenhuma gravação desde então. A Forja não lê `crm_deals`.
 *
 * Uma candidata por negócio, só os `negocio_parado_max` de maior valor ponderado. R$ em jogo =
 * valor estimado × chance de fechar da etapa (lead 10% … negociação 75%): o valor honesto de um
 * negócio que ainda pode não sair. Assunto `cliente:<id>` quando há contato, para a regra de
 * conflito derrubar a retomada de quem está sendo cobrado ou está insatisfeito com a última entrega.
 * O título do negócio pode ter vindo de formulário de captura (dado de fora): vai limpo e entre «».
 * O cartão só revisa: aprovar não manda nada ao cliente.
 *
 * Rendeu (janela 14 dias) = o negócio foi ganho (recupera o valor estimado) ou andou para uma etapa
 * adiante (recupera o aumento do valor ponderado). Perdido, apagado ou parado na mesma etapa não rende.
 */
final class NegocioParadoFonte implements FonteDeTarefas
{
    public const ACAO = 'retomar_negocio';

    public const SINAL = 'negocio_parado';

    private const ETAPAS = ['lead' => 'lead', 'qualificacao' => 'qualificação', 'proposta' => 'proposta', 'negociacao' => 'negociação'];

    public function __construct(
        private readonly LeitorDeSinais $sinais,
        private readonly NomesDosContatos $contatos,
    ) {}

    public function objetivo(): string
    {
        return 'vendas';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return 14;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $sinal = $this->sinais->porNome(self::SINAL);
        if ($sinal === null) {
            return [];
        }
        $dias = max(1, (int) $ctx->cfg('negocio_parado_dias', 14));
        $fatos = $sinal->fatos($ctx->businessId, $ctx->hoje, ['dias' => $dias]);
        if ($fatos === []) {
            return [];
        }

        $ponderado = static fn (array $f): float => round((float) $f['dados']['valor_estimado'] * (float) $f['dados']['probabilidade'], 2);
        usort($fatos, static fn (array $a, array $b): int => [$ponderado($b), (int) $a['dados']['negocio_id']] <=> [$ponderado($a), (int) $b['dados']['negocio_id']]);
        $fatos = array_slice($fatos, 0, max(1, (int) $ctx->cfg('negocio_parado_max', 20)));

        $nomes = $this->contatos->deIds($ctx->businessId, array_map(static fn (array $f): int => (int) ($f['dados']['contato_id'] ?? 0), $fatos));
        $saida = [];
        foreach ($fatos as $f) {
            $d = $f['dados'];
            $id = (int) $d['negocio_id'];
            $cid = (int) ($d['contato_id'] ?? 0);
            $temCliente = $cid > 0 && isset($nomes[$cid]);
            $cliente = $temCliente && $nomes[$cid]['nome'] !== '' ? $nomes[$cid]['nome'] : 'contato sem cadastro';
            $etapa = (string) $d['etapa'];
            $valor = round((float) $d['valor_estimado'], 2);
            $rs = $ponderado($f);
            $diasParado = (int) $d['dias_parado'];
            $fechamento = isset($d['data_fechamento_prevista']) && $d['data_fechamento_prevista'] !== null
                ? CarbonImmutable::parse((string) $d['data_fechamento_prevista'])->startOfDay()
                : null;
            $diasAteFechar = $fechamento !== null ? (int) $ctx->hoje->startOfDay()->diffInDays($fechamento, false) : null;

            $c = new Candidata(
                objetivo: 'vendas',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.$etapa,
                chave: 'negocio:'.$id,
                titulo: mb_substr(sprintf(
                    'Retomar negócio %s com %s: R$ %s parado há %d dias na etapa %s',
                    DadoDeFora::marcar((string) $d['titulo'], 60),
                    $cliente,
                    number_format($valor, 2, ',', '.'),
                    $diasParado,
                    self::ETAPAS[$etapa] ?? $etapa,
                ), 0, 250),
                rsEmJogo: $rs,
                urgencia: match (true) {
                    $diasAteFechar !== null && $diasAteFechar <= 7 => 1.8, // data prevista chegando ou já passou
                    $diasParado <= 30                              => 1.3,
                    default                                        => 0.9, // negócio frio: a pressa ajuda pouco
                },
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 5),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.05),
                prazoCurto: $diasAteFechar !== null && $diasAteFechar >= 0 && $diasAteFechar <= 2,
                explicacao: [
                    'origem'                   => 'crm',
                    'sinal'                    => self::SINAL,
                    'referencia'               => (string) $f['referencia'],
                    'negocio_id'               => $id,
                    'titulo_negocio'           => DadoDeFora::limpar((string) $d['titulo'], 60),
                    'etapa'                    => $etapa,
                    'ordem_etapa'              => (int) $d['ordem_etapa'],
                    'probabilidade'            => (float) $d['probabilidade'],
                    'valor_estimado'           => $valor,
                    'valor_ponderado'          => $rs,
                    'data_fechamento_prevista' => $fechamento?->toDateString(),
                    'parado_desde'             => (string) $d['parado_desde'],
                    'dias_parado'              => $diasParado,
                    'dias_minimo'              => $dias,
                    'responsavel_id'           => (int) ($d['responsavel_id'] ?? 0),
                    'cliente'                  => $cliente,
                    'cliente_id'               => $temCliente ? $cid : null,
                    'regra'                    => 'R$ = valor estimado × chance de fechar da etapa',
                    'dados_de_fora'            => ['titulo_negocio'],
                ],
            );
            $c->assunto = $temCliente ? 'cliente:'.$cid : 'negocio:'.$id;
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $referencia = (string) ($tarefa->explicacao['referencia'] ?? '');
        $sinal = $this->sinais->porNome(self::SINAL);
        if ($referencia === '' || $sinal === null) {
            return null;
        }
        $agora = $sinal->situacao($businessId, $referencia, $hoje);
        if ($agora === null) {
            return null;
        }
        $ordemAntes = (int) ($tarefa->explicacao['ordem_etapa'] ?? 0);
        $ponderadoAntes = round((float) ($tarefa->explicacao['valor_ponderado'] ?? $tarefa->rs_em_jogo), 2);
        $etapa = (string) ($agora['etapa'] ?? '');
        $ordem = (int) ($agora['ordem_etapa'] ?? 0);
        $apagado = (bool) ($agora['apagado'] ?? false);
        $ganho = ! $apagado && $etapa === 'ganho';
        $andou = ! $apagado && ! $ganho && $ordem > $ordemAntes;
        $valorHoje = round((float) ($agora['valor_estimado'] ?? 0), 2);

        return [
            'sucesso'       => $ganho || $andou,
            'rs_recuperado' => match (true) {
                $ganho  => $valorHoje,
                $andou  => max(0.0, round($valorHoje * (float) ($agora['probabilidade'] ?? 0) - $ponderadoAntes, 2)),
                default => 0.0,
            },
            'dados'         => ['etapa_proposta' => $tarefa->explicacao['etapa'] ?? null, 'etapa_hoje' => $etapa, 'ganho' => $ganho, 'andou' => $andou, 'apagado' => $apagado],
        ];
    }
}
