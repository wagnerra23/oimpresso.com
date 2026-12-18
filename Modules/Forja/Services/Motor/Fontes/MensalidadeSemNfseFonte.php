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
 * Fiscal · mensalidade paga há mais de `mensalidade_sem_nfse_horas` horas (padrão 24) sem NFS-e.
 *
 * O fato vem do RecurringBilling pelo sinal `mensalidade_paga_sem_nota` ({@see LeitorDeSinais}):
 * fatura paga de assinatura com nota configurada, sem a marca `nfse_despachada_em`. A Forja não lê
 * `rb_invoices`.
 *
 * Não duplica a NfeRejeitadaFonte (LC-19): nota despachada que voltou com erro é cartão dela, porque
 * ela lê `nfse_emissoes`; esta fonte só pega a mensalidade cuja nota nem saiu.
 *
 * Uma candidata por fatura. Risco fiscal sempre; R$ em jogo = valor da fatura. O cartão só revisa:
 * aprovar não emite nada (a emissão é do RecurringBilling/NFS-e).
 * Rendeu (janela 3 dias) = a fatura ganhou a marca de NFS-e despachada.
 */
final class MensalidadeSemNfseFonte implements FonteDeTarefas
{
    public const ACAO = 'emitir_nfse_mensalidade';

    public const SINAL = 'mensalidade_paga_sem_nota';

    public function __construct(
        private readonly LeitorDeSinais $sinais,
        private readonly NomesDosContatos $contatos,
    ) {}

    public function objetivo(): string
    {
        return 'fiscal';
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
        $sinal = $this->sinais->porNome(self::SINAL);
        if ($sinal === null) {
            return [];
        }
        $fatos = $sinal->fatos($ctx->businessId, $ctx->hoje, ['horas' => max(1, (int) $ctx->cfg('mensalidade_sem_nfse_horas', 24))]);
        if ($fatos === []) {
            return [];
        }
        $nomes = $this->contatos->deIds($ctx->businessId, array_map(static fn (array $f): int => (int) $f['dados']['contact_id'], $fatos));

        $saida = [];
        foreach ($fatos as $f) {
            $d = $f['dados'];
            $cid = (int) $d['contact_id'];
            $cliente = isset($nomes[$cid]) && $nomes[$cid]['nome'] !== '' ? $nomes[$cid]['nome'] : 'cliente sem cadastro';
            $valor = round((float) $d['valor'], 2);
            $horas = (int) $d['horas_sem_nota'];
            $c = new Candidata(
                objetivo: 'fiscal',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO,
                chave: (string) $f['referencia'],
                titulo: mb_substr(sprintf('Emitir a NFS-e da mensalidade de %s: fatura %s, R$ %s, paga há %d horas', $cliente, $d['numero'], number_format($valor, 2, ',', '.'), $horas), 0, 250),
                rsEmJogo: $valor,
                urgencia: $horas > 72 ? 2.5 : 2.0,
                minutosDono: (int) $ctx->cfg('minutos_'.self::ACAO, 5),
                risco: (float) $ctx->cfg('risco_'.self::ACAO, 0.05),
                prazoCurto: true,
                riscoFiscal: true,
                explicacao: [
                    'origem' => 'recurringbilling',
                    'sinal' => self::SINAL,
                    'referencia' => (string) $f['referencia'],
                    'fatura_id' => (int) $d['fatura_id'],
                    'assinatura_id' => (int) $d['subscription_id'],
                    'numero' => (string) $d['numero'],
                    'valor' => $valor,
                    'pago_em' => (string) $d['pago_em'],
                    'horas_sem_nota' => $horas,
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
        $sinal = $this->sinais->porNome(self::SINAL);
        $s = $sinal?->situacao($businessId, (string) ($tarefa->explicacao['referencia'] ?? ''), $hoje);
        if ($s === null) {
            return null;
        }
        $emitida = ! empty($s['nfse_despachada_em']);

        return [
            'sucesso' => $emitida,
            'rs_recuperado' => $emitida ? round((float) $tarefa->rs_em_jogo, 2) : 0.0,
            'dados' => ['status_hoje' => $s['status'], 'nfse_despachada_em' => $s['nfse_despachada_em']],
        ];
    }
}
