<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Vendas · `lembrar_orcamento`: lembrete de orçamento enviado e sem resposta.
 *
 * O orçamento é relido no módulo dono, na própria empresa: `comvis_orcamentos` (gráfica, ainda
 * `enviado`) ou `transactions` (orçamento da venda, ainda não virou venda). Andou no funil,
 * venceu ou sumiu = nada a mandar. Número, valor e validade saem do banco.
 *
 * Etapa 5 da tela única da Jana: sai para o cliente só com a chave da empresa
 * `janaSimLembrarOrcamento` ligada ({@see ChaveDeEnvio::LISTA_POR_EMPRESA}, desligada por padrão) e o
 * sim do dono naquele cartão. O "faz e me avisa" nunca manda este lembrete.
 */
final class LembrarOrcamentoAcao extends AcaoAoCliente
{
    public const ACAO = 'lembrar_orcamento';

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $orc = $this->orcamento($businessId, (string) ($exp['origem'] ?? ''), (int) ($exp['orcamento_id'] ?? 0));
        if ($orc === null) {
            return $this->dispensada('dispensada', 'O orçamento já foi respondido, venceu ou não existe mais.');
        }

        $contato = $this->contato($businessId, $orc['cliente_id']);
        $empresa = self::empresa($businessId);
        $tom = $this->tom($businessId, $orc['cliente_id']);
        // Sem número de venda, '#123' é o id interno: o cliente nunca viu, então não vai no texto.
        $qual = str_starts_with($orc['numero'], '#') ? 'o seu orçamento' : 'o orçamento '.$orc['numero'];
        $mensagem = self::saudacao((string) ($contato['nome'] ?? ''), $tom)
            .($empresa !== '' ? ' Aqui é da '.$empresa.'.' : '')
            ."\n\n".($tom === 'formal' ? 'Gostaríamos de saber se ficou alguma dúvida sobre ' : 'Passando para saber se ficou alguma dúvida sobre ').$qual
            .', no valor de '.self::rs($orc['total'])
            .($orc['validade'] !== null ? ', válido até '.self::data($orc['validade']) : '')
            .'.'
            ."\n".match ($tom) {
                'formal'   => 'Caso seja necessário algum ajuste, estamos à disposição. Basta responder a esta mensagem.',
                'amigavel' => 'Se quiser mudar alguma coisa, a gente ajusta. É só responder por aqui!',
                default    => 'Se quiser, ajustamos o que for preciso. É só responder por aqui.',
            };

        return $this->pronto($contato, $mensagem, $orc + ['tom' => $tom], $t);
    }

    /** @return array{origem: string, orcamento_id: int, numero: string, total: float, validade: ?string, cliente_id: ?int}|null */
    private function orcamento(int $businessId, string $origem, int $id): ?array
    {
        if ($businessId <= 0 || $id <= 0) {
            return null;
        }
        if ($origem === 'grafica' && Schema::hasTable('comvis_orcamentos')) {
            $o = DB::table('comvis_orcamentos')
                ->where('business_id', $businessId)
                ->where('id', $id)
                ->where('status', 'enviado')
                ->whereNull('deleted_at')
                ->first(['id', 'numero', 'contato_id', 'total', 'data_validade']);
            if ($o === null || (float) $o->total <= 0) {
                return null;
            }
            $validade = $o->data_validade !== null ? substr((string) $o->data_validade, 0, 10) : null;
            if ($validade !== null && $validade < now()->toDateString()) {
                return null; // venceu: lembrar de orçamento vencido não ajuda
            }

            return ['origem' => 'grafica', 'orcamento_id' => (int) $o->id, 'numero' => (string) $o->numero, 'total' => round((float) $o->total, 2), 'validade' => $validade, 'cliente_id' => $o->contato_id !== null ? (int) $o->contato_id : null];
        }
        if ($origem === 'venda' && Schema::hasTable('transactions')) {
            $v = DB::table('transactions')
                ->where('business_id', $businessId)
                ->where('id', $id)
                ->where('status', '!=', 'final')
                ->first(['id', 'invoice_no', 'contact_id', 'final_total']);
            if ($v === null || (float) $v->final_total <= 0) {
                return null;
            }

            return ['origem' => 'venda', 'orcamento_id' => (int) $v->id, 'numero' => (string) ($v->invoice_no ?: '#'.$v->id), 'total' => round((float) $v->final_total, 2), 'validade' => null, 'cliente_id' => $v->contact_id !== null ? (int) $v->contact_id : null];
        }

        return null;
    }
}
