<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use App\Contracts\Motor\LeitorDeSinais;
use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\NomesDosContatos;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Caixa · conta a pagar que vence nos próximos dias sem saldo previsto para cobrir (onda D).
 *
 * O fato vem do Financeiro pelo sinal `contas_a_pagar_sem_saldo` ({@see LeitorDeSinais}): a Forja não
 * lê `fin_titulos` para isto. A regra (saldo das contas + a receber − a pagar, dia a dia, de hoje a
 * hoje + `pagar_sem_saldo_dias`) é a da tela de fluxo de caixa; sem conta com saldo cadastrado, o
 * Financeiro não diz que falta dinheiro e nada é proposto.
 *
 * Uma candidata por título (cada fornecedor é uma conversa diferente: pedir prazo, pagar parte,
 * antecipar um recebimento), só as `pagar_sem_saldo_max` maiores faltas. R$ em jogo = o que falta
 * no caixa previsto para pagar aquele título (`descoberto`), não o título inteiro.
 * O cartão só revisa: aprovar não paga nem manda nada a ninguém.
 *
 * Rendeu (janela 10 dias) = o título foi pago, ou o vencimento passou para depois do proposto
 * (prazo negociado). Pago ou renegociado recupera o `descoberto`. Apagado ou cancelado não rende.
 */
final class ContaAPagarSemSaldoFonte implements FonteDeTarefas
{
    public const ACAO = 'pagar_conta_vencendo';

    public const SINAL = 'contas_a_pagar_sem_saldo';

    public function __construct(
        private readonly LeitorDeSinais $sinais,
        private readonly NomesDosContatos $contatos,
    ) {}

    public function objetivo(): string
    {
        return 'caixa';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return 10;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $sinal = $this->sinais->porNome(self::SINAL);
        if ($sinal === null) {
            return [];
        }
        $dias = max(1, (int) $ctx->cfg('pagar_sem_saldo_dias', 7));
        $fatos = $sinal->fatos($ctx->businessId, $ctx->hoje, ['dias' => $dias]);
        $ctx->registrarSinal('caixa', 'contas_a_pagar_sem_saldo', 'empresa', (float) count($fatos));
        if ($fatos === []) {
            return [];
        }

        usort($fatos, static fn (array $a, array $b): int => [(float) $b['dados']['descoberto'], (int) $a['dados']['titulo_id']]
            <=> [(float) $a['dados']['descoberto'], (int) $b['dados']['titulo_id']]);
        $fatos = array_slice($fatos, 0, max(1, (int) $ctx->cfg('pagar_sem_saldo_max', 10)));

        $nomes = $this->contatos->deIds($ctx->businessId, array_map(static fn (array $f): int => (int) ($f['dados']['contato_id'] ?? 0), $fatos));
        $saida = [];
        foreach ($fatos as $f) {
            $d = $f['dados'];
            $id = (int) $d['titulo_id'];
            $contatoId = isset($d['contato_id']) ? (int) $d['contato_id'] : 0;
            $contatoId = isset($nomes[$contatoId]) ? $contatoId : 0; // contato que não é da empresa não vira assunto
            $quem = $nomes[$contatoId]['nome'] ?? trim((string) ($d['contato_descricao'] ?? ''));
            $quem = $quem !== '' ? $quem : 'fornecedor sem cadastro';
            $valor = round((float) $d['valor_aberto'], 2);
            $falta = round((float) $d['descoberto'], 2);
            $vencimento = CarbonImmutable::parse((string) $d['vencimento'])->startOfDay();
            $diasAteVencer = (int) $ctx->hoje->startOfDay()->diffInDays($vencimento, false);

            $c = new Candidata(
                objetivo: 'caixa',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.($falta >= $valor ? 'sem_nada' : 'parte'),
                chave: 'titulo_pagar:'.$id,
                titulo: sprintf(
                    'Conta a pagar sem saldo: %s, R$ %s %s e faltam R$ %s no caixa previsto',
                    $quem,
                    number_format($valor, 2, ',', '.'),
                    match (true) {
                        $diasAteVencer <= 0 => 'vence hoje',
                        $diasAteVencer === 1 => 'vence amanhã',
                        default => 'vence em '.$vencimento->format('d/m'),
                    },
                    number_format($falta, 2, ',', '.'),
                ),
                rsEmJogo: $falta,
                urgencia: match (true) {
                    $diasAteVencer <= 0 => 2.0,
                    $diasAteVencer <= 2 => 1.6,
                    $diasAteVencer <= 4 => 1.3,
                    default             => 1.0,
                },
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 10),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.0),
                prazoCurto: $diasAteVencer <= 1,
                explicacao: [
                    'origem'          => 'financeiro',
                    'sinal'           => self::SINAL,
                    'referencia'      => (string) $f['referencia'],
                    'titulo_id'       => $id,
                    'numero'          => (string) ($d['numero'] ?? ''),
                    'fornecedor_id'   => $contatoId > 0 ? $contatoId : null,
                    'fornecedor'      => $quem,
                    'valor_aberto'    => $valor,
                    'vencimento'      => $vencimento->toDateString(),
                    'dias_ate_vencer' => $diasAteVencer,
                    'descoberto'      => $falta,
                    'saldo_antes'     => round((float) $d['saldo_antes'], 2),
                    'saldo_hoje'      => round((float) $d['saldo_hoje'], 2),
                    'dias_projecao'   => $dias,
                    'regra'           => 'saldo das contas + a receber − a pagar, dia a dia; R$ em jogo = o que falta para pagar este título',
                ],
            );
            $c->assunto = $contatoId > 0 ? 'fornecedor:'.$contatoId : 'titulo_pagar:'.$id;
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $referencia = (string) ($tarefa->explicacao['referencia'] ?? '');
        $falta = round((float) ($tarefa->explicacao['descoberto'] ?? $tarefa->rs_em_jogo), 2);
        $vencimento = (string) ($tarefa->explicacao['vencimento'] ?? '');
        $sinal = $this->sinais->porNome(self::SINAL);
        if ($referencia === '' || $sinal === null) {
            return null;
        }
        $agora = $sinal->situacao($businessId, $referencia, $hoje);
        if ($agora === null) {
            return null;
        }

        $pago = ($agora['status'] ?? null) === 'quitado';
        $renegociado = ! $pago && $vencimento !== '' && (string) ($agora['vencimento'] ?? '') > $vencimento;
        $perdido = (bool) ($agora['apagado'] ?? false) || ($agora['status'] ?? null) === 'cancelado';
        $rendeu = ! $perdido && ($pago || $renegociado);

        return [
            'sucesso'       => $rendeu,
            'rs_recuperado' => $rendeu ? $falta : 0.0,
            'dados'         => [
                'status'              => $agora['status'] ?? null,
                'pago'                => $pago,
                'renegociado'         => $renegociado,
                'vencimento_proposto' => $vencimento,
                'vencimento_hoje'     => $agora['vencimento'] ?? null,
                'valor_aberto_hoje'   => $agora['valor_aberto'] ?? null,
            ],
        ];
    }
}
