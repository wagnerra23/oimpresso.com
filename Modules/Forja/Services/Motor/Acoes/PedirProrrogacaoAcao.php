<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Coletores\FuroDeCaixaColetor;
use Modules\Forja\Services\Motor\Recados\DestinatariosDaEmpresa;

/**
 * Caixa · `revisar_furo_caixa`: pedir PRORROGAÇÃO ao fornecedor do maior pagamento que cai no furo.
 *
 * A fonte ({@see \Modules\Forja\Services\Motor\Fontes\FuroDeCaixaFonte}) guarda na tarefa os 5 maiores
 * títulos a pagar dos próximos 30 dias e o pior dia da projeção. Na hora de preparar, esses títulos são
 * relidos em `fin_titulos` da própria empresa ({@see FuroDeCaixaColetor::titulosAPagar}): só entram os
 * ainda em aberto que vencem de hoje até o pior dia (depois dele já não ajudam a tapar o furo). Pago ou
 * mudado de data = some. Do maior para o menor, o primeiro cujo fornecedor está no cadastro da empresa,
 * com celular e sem pedido de não receber, vira o recado. Nenhum = nada a mandar.
 *
 * A nova data é regra fixa: vencimento + `pedir_prorrogacao_dias` (padrão 15), marcada em `campos` como
 * data por regra para o dono conferir antes de aprovar. O texto cita o valor e o vencimento (o que o
 * fornecedor reconhece), nunca o número interno do título. Mudar o vencimento no Financeiro continua
 * com o dono, depois do sim do fornecedor: o motor não grava nada no título.
 */
final class PedirProrrogacaoAcao extends RecadoDoGerente
{
    public const ACAO = 'revisar_furo_caixa';

    public function __construct(
        private readonly FuroDeCaixaColetor $coletor,
        private readonly DestinatariosDaEmpresa $destinatarios,
    ) {}

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $ids = array_map('intval', array_keys((array) ($exp['maiores_pagar'] ?? [])));
        $hoje = CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
        $piorDia = isset($exp['pior_dia']) && is_string($exp['pior_dia']) && $exp['pior_dia'] !== ''
            ? CarbonImmutable::parse($exp['pior_dia'])->startOfDay()
            : $hoje->addDays(30);
        $titulos = $this->coletor->titulosAPagar($businessId, $ids, $hoje, $piorDia);
        if ($titulos === []) {
            return $this->dispensada('dispensada', 'Os pagamentos do furo já foram pagos ou mudaram de data.');
        }

        foreach ($titulos as $x) {
            if ($x['fornecedor_id'] === null) {
                continue;
            }
            $pessoa = $this->destinatarios->pessoa($businessId, DestinatariosDaEmpresa::FORNECEDOR, $x['fornecedor_id']);
            if ($pessoa === null || $pessoa['opt_out'] || $pessoa['celular_final'] === null) {
                continue;
            }
            $dias = max(1, (int) config('projectmgmt.motor.pedir_prorrogacao_dias', 15));
            $nova = CarbonImmutable::parse($x['vencimento'])->addDays($dias);
            $corpo = 'Temos um pagamento de '.self::rs($x['valor_aberto']).' com vencimento em '.self::data($x['vencimento']).'.'
                ."\n".'Conseguimos prorrogar para '.$nova->format('d/m/Y').'? Se puder, me confirme por aqui.';

            return $this->pronto($businessId, $t, $pessoa, $corpo, [
                'titulo_id'        => $x['id'],
                'valor'            => $x['valor_aberto'],
                'vencimento'       => $x['vencimento'],
                'nova_data'        => $nova->toDateString(),
                'nova_data_origem' => 'regra: vencimento + '.$dias.' dias — confira antes de aprovar',
                'fornecedor_id'    => $pessoa['id'],
                'furo'             => (float) ($exp['furo'] ?? 0),
                'pior_dia'         => $piorDia->toDateString(),
            ]);
        }

        return $this->dispensada('sem_destinatario', 'Nenhum dos maiores pagamentos do furo tem fornecedor com celular no cadastro.');
    }
}
