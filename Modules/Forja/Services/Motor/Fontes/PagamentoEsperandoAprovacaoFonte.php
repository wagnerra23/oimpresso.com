<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use App\Contracts\Financeiro\AprovacaoDePagamento;
use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\Coletores\NomesDosContatos;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Caixa · título a pagar esperando aprovação no Financeiro (etapa 5 da tela única da Jana).
 *
 * O fato vem do Financeiro pelo contrato {@see AprovacaoDePagamento}: a Forja não lê `fin_titulos`.
 * Uma candidata por título pendente, do vencimento mais próximo, até `aprovar_pagamento_max`.
 * R$ em jogo = o valor aberto do título. Aprovar o cartão aprova o título no Financeiro (com a chave
 * da empresa ligada); nunca paga nem move dinheiro ({@see \Modules\Forja\Services\Motor\Acoes\AprovarPagamentoAcao}).
 *
 * Rendeu (janela 7 dias) = o título saiu de pendente para aprovado. Não recupera dinheiro (rs_recuperado zero).
 */
final class PagamentoEsperandoAprovacaoFonte implements FonteDeTarefas
{
    public const ACAO = 'aprovar_pagamento';

    public function __construct(
        private readonly AprovacaoDePagamento $aprovacao,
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
        return 7;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $titulos = $this->aprovacao->pendentes($ctx->businessId, max(1, (int) $ctx->cfg('aprovar_pagamento_max', 10)));
        $ctx->registrarSinal('caixa', 'pagamentos_esperando_aprovacao', 'empresa', (float) count($titulos));
        if ($titulos === []) {
            return [];
        }

        $nomes = $this->contatos->deIds($ctx->businessId, array_map(static fn (array $t): int => (int) ($t['contato_id'] ?? 0), $titulos));
        $saida = [];
        foreach ($titulos as $t) {
            $id = (int) $t['titulo_id'];
            $contatoId = (int) ($t['contato_id'] ?? 0);
            $contatoId = isset($nomes[$contatoId]) ? $contatoId : 0; // contato que não é da empresa não vira assunto
            $quem = $nomes[$contatoId]['nome'] ?? (string) $t['contato_descricao'];
            $quem = $quem !== '' ? $quem : 'fornecedor sem cadastro';
            $valor = round((float) $t['valor_aberto'], 2);
            $vencimento = CarbonImmutable::parse((string) $t['vencimento'])->startOfDay();
            $dias = (int) $ctx->hoje->startOfDay()->diffInDays($vencimento, false);

            $c = new Candidata(
                objetivo: 'caixa',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.($dias <= 2 ? 'vence_logo' : 'com_prazo'),
                chave: 'aprovar_titulo:'.$id,
                titulo: sprintf(
                    'Aprovar pagamento: %s, R$ %s, %s',
                    $quem,
                    number_format($valor, 2, ',', '.'),
                    match (true) {
                        $dias < 0   => 'venceu em '.$vencimento->format('d/m'),
                        $dias === 0 => 'vence hoje',
                        $dias === 1 => 'vence amanhã',
                        default     => 'vence em '.$vencimento->format('d/m'),
                    },
                ),
                rsEmJogo: $valor,
                urgencia: match (true) {
                    $dias <= 0 => 1.8,
                    $dias <= 2 => 1.5,
                    $dias <= 5 => 1.2,
                    default    => 1.0,
                },
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 2),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.0),
                prazoCurto: $dias <= 1,
                explicacao: [
                    'origem'          => 'financeiro',
                    'contrato'        => 'aprovacao_de_pagamento',
                    'titulo_id'       => $id,
                    'numero'          => (string) $t['numero'],
                    'fornecedor_id'   => $contatoId > 0 ? $contatoId : null,
                    'fornecedor'      => $quem,
                    'valor_aberto'    => $valor,
                    'vencimento'      => $vencimento->toDateString(),
                    'dias_ate_vencer' => $dias,
                    'regra'           => 'título a pagar aberto com aprovação pendente no Financeiro; aprovar não paga',
                ],
                semControle: true,
            );
            $c->assunto = $contatoId > 0 ? 'fornecedor:'.$contatoId : 'titulo_pagar:'.$id;
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $id = (int) ($tarefa->explicacao['titulo_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }
        $agora = $this->aprovacao->titulo($businessId, $id);
        if ($agora === null) {
            return null;
        }

        return [
            'sucesso'       => $agora['aprovacao_status'] === 'aprovado',
            'rs_recuperado' => 0.0,
            'dados'         => [
                'aprovacao_status' => $agora['aprovacao_status'],
                'status'           => $agora['status'],
            ],
        ];
    }
}
