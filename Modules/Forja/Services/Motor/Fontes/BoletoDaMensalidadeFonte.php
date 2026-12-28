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
 * Caixa · mensalidade em aberto que ficou sem boleto: o banco recusou, não respondeu, ou a rotina passou
 * e nada saiu. Sem isto o cliente recebe o lembrete sem ter como pagar, e ninguém fica sabendo.
 *
 * O fato vem do RecurringBilling pelo sinal `mensalidade_sem_boleto` ({@see LeitorDeSinais}); a Forja não
 * lê `rb_invoices` nem `cobrancas`. Uma candidata por fatura; R$ em jogo = valor da fatura.
 * O cartão só revisa: aprovar não emite nada.
 * Rendeu (janela 3 dias) = a fatura ganhou boleto ou foi paga.
 */
final class BoletoDaMensalidadeFonte implements FonteDeTarefas
{
    public const ACAO = 'resolver_boleto_mensalidade';

    public const SINAL = 'mensalidade_sem_boleto';

    private const O_QUE_HOUVE = [
        'recusado' => 'o banco recusou o boleto',
        'sem_resposta' => 'o banco não confirmou o boleto',
        'sem_boleto' => 'a fatura está sem boleto',
    ];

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
        return 3;
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $fatos = $this->sinais->porNome(self::SINAL)?->fatos($ctx->businessId, $ctx->hoje) ?? [];
        if ($fatos === []) {
            return [];
        }
        $nomes = $this->contatos->deIds($ctx->businessId, array_map(static fn (array $f): int => (int) $f['dados']['contact_id'], $fatos));

        $saida = [];
        foreach ($fatos as $f) {
            $d = $f['dados'];
            $cid = (int) $d['contact_id'];
            $cliente = ($nomes[$cid]['nome'] ?? '') !== '' ? $nomes[$cid]['nome'] : 'cliente sem cadastro';
            $valor = round((float) $d['valor'], 2);
            $vence = CarbonImmutable::parse((string) $d['vencimento']);
            $motivo = $d['motivo'] !== null ? DadoDeFora::limpar((string) $d['motivo'], 100) : '';
            $c = new Candidata(
                objetivo: 'caixa',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO,
                chave: (string) $f['referencia'],
                titulo: mb_substr(sprintf('Resolver o boleto da mensalidade de %s: %s%s. Fatura %s, R$ %s, vence %s', $cliente, self::O_QUE_HOUVE[$d['situacao']], $motivo !== '' ? ' ('.$motivo.')' : '', $d['numero'], number_format($valor, 2, ',', '.'), $vence->format('d/m')), 0, 250),
                rsEmJogo: $valor,
                urgencia: $vence->lessThanOrEqualTo($ctx->hoje->addDays(3)) ? 2.5 : 2.0,
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 5),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.05),
                prazoCurto: true,
                explicacao: [
                    'origem' => 'recurringbilling',
                    'sinal' => self::SINAL,
                    'referencia' => (string) $f['referencia'],
                    'fatura_id' => (int) $d['fatura_id'],
                    'assinatura_id' => (int) $d['subscription_id'],
                    'numero' => (string) $d['numero'],
                    'valor' => $valor,
                    'vencimento' => (string) $d['vencimento'],
                    'situacao' => (string) $d['situacao'],
                    'motivo_do_banco' => $motivo !== '' ? $motivo : null,
                    'tentativas' => (int) $d['tentativas'],
                    'cliente' => $cliente,
                    'cliente_id' => $cid > 0 ? $cid : null,
                ],
            );
            $c->assunto = 'fatura_rb:'.(int) $d['fatura_id'];
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $s = $this->sinais->porNome(self::SINAL)?->situacao($businessId, (string) ($tarefa->explicacao['referencia'] ?? ''), $hoje);
        if ($s === null) {
            return null;
        }
        $paga = $s['status'] === 'paid';

        return [
            'sucesso' => $paga || $s['tem_boleto'],
            'rs_recuperado' => $paga ? round((float) $tarefa->rs_em_jogo, 2) : 0.0, // boleto na mão ainda não é dinheiro
            'dados' => ['status_hoje' => $s['status'], 'tem_boleto' => $s['tem_boleto']],
        ];
    }
}
