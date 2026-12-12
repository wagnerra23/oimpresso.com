<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\LinkDePagamentoDoTitulo;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Caixa · `cobrar_cliente`: lembrete de cobrança com os títulos em aberto e o link de pagamento.
 *
 * Campos do banco (ADR 0497 item 2): os títulos são relidos em `fin_titulos` da própria empresa
 * na hora de preparar — título já pago some da mensagem; nenhum aberto = nada a mandar.
 * Título com lembrete da régua enviado há menos de 48 h fica de fora (ADR 0497 item 4).
 *
 * Link: só com `financeiro.link_pagamento.enabled`. O texto aprovado leva o marcador
 * {@see self::MARCA_LINK}; o link de verdade (token novo em `fin_titulo_links_pagamento`, pelo
 * `LinkDePagamentoDoTitulo`) só nasce no envio, com as duas chaves ligadas.
 * Sai pelo canal de cobrança da empresa (`handles_billing`).
 */
final class CobrarClienteAcao extends AcaoAoCliente
{
    public const ACAO = 'cobrar_cliente';

    public const MARCA_LINK = '[link de pagamento]';

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    protected function canalDeCobranca(): bool
    {
        return true;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $ids = array_map('intval', array_keys((array) ($exp['titulos'] ?? [])));
        $titulos = $this->titulosAbertos($businessId, $ids);
        if ($titulos === []) {
            return $this->dispensada('dispensada', 'Os títulos desta cobrança já foram pagos ou baixados.');
        }

        $total = round(array_sum(array_column($titulos, 'valor_aberto')), 2);
        $linhas = array_map(
            fn (array $x): string => sprintf('- Título %s, vencido em %s: %s', $x['numero'], self::data($x['vencimento']), self::rs($x['valor_aberto'])),
            $titulos,
        );
        $comLink = class_exists(LinkDePagamentoDoTitulo::class) && LinkDePagamentoDoTitulo::ligado();
        $contato = $this->contato($businessId, isset($exp['cliente_id']) ? (int) $exp['cliente_id'] : null);
        $empresa = self::empresa($businessId);

        $mensagem = self::saudacao((string) ($contato['nome'] ?? ''))
            .($empresa !== '' ? ' Aqui é da '.$empresa.'.' : '')
            ."\n\n".(count($titulos) === 1 ? 'Consta em aberto o título abaixo:' : 'Constam em aberto os títulos abaixo:')
            ."\n".implode("\n", $linhas)
            ."\n\nTotal em aberto: ".self::rs($total).'.'
            .($comLink ? "\nPara pagar por Pix ou boleto: ".self::MARCA_LINK : '')
            ."\n\nSe já pagou, por favor desconsidere esta mensagem.";

        return $this->pronto($contato, $mensagem, [
            'titulos'        => $titulos,
            'total'          => $total,
            'link_pagamento' => $comLink ? 'gerado no envio' : 'desligado',
        ]);
    }

    public function executar(int $businessId, Tarefa $t, array $preparado): array
    {
        if (($preparado['status'] ?? null) !== 'pronto') {
            return parent::executar($businessId, $t, $preparado);
        }
        if (! $this->chave->ligado($businessId)) { // envio_cliente: nada de gerar link sem as duas chaves
            return ['status' => 'preparada_sem_envio', 'motivo' => 'envio_cliente desligado', 'canal' => self::CANAL];
        }

        $mensagem = (string) $preparado['mensagem'];
        if (str_contains($mensagem, self::MARCA_LINK)) {
            $urls = [];
            foreach ((array) ($preparado['campos']['titulos'] ?? []) as $x) {
                try {
                    $link = app(LinkDePagamentoDoTitulo::class)->gerar($businessId, (int) $x['id'], $t->decidida_por !== null ? (int) $t->decidida_por : null);
                } catch (\Throwable $e) {
                    return ['status' => 'nao_enviada', 'motivo' => 'Não deu para gerar o link de pagamento do título '.$x['numero'].': '.$e->getMessage(), 'canal' => self::CANAL];
                }
                $urls[] = (count($preparado['campos']['titulos']) > 1 ? 'título '.$x['numero'].': ' : '').url('/pagar/'.$link['token']);
            }
            $mensagem = str_replace(self::MARCA_LINK, implode(' | ', $urls), $mensagem);
        }

        return $this->enviarPeloWhatsapp($businessId, (int) ($preparado['destinatario']['cliente_id'] ?? 0), $mensagem);
    }

    /** @return list<array{id: int, numero: string, vencimento: ?string, valor_aberto: float}> */
    private function titulosAbertos(int $businessId, array $ids): array
    {
        if ($businessId <= 0 || $ids === [] || ! Schema::hasTable('fin_titulos')) {
            return [];
        }
        $temNumero = Schema::hasColumn('fin_titulos', 'numero');
        $linhas = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->where('valor_aberto', '>', 0)
            ->whereNull('deleted_at')
            ->orderBy('vencimento')
            ->orderBy('id')
            ->get(array_merge(['id', 'vencimento', 'valor_aberto'], $temNumero ? ['numero'] : []));

        $recentes = $this->comLembreteRecente($businessId, $linhas->pluck('id')->all());
        $saida = [];
        foreach ($linhas as $l) {
            if (isset($recentes[(int) $l->id])) {
                continue; // a régua já lembrou há menos de 48 h
            }
            $saida[] = [
                'id'           => (int) $l->id,
                'numero'       => $temNumero && (string) ($l->numero ?? '') !== '' ? (string) $l->numero : '#'.$l->id,
                'vencimento'   => $l->vencimento !== null ? substr((string) $l->vencimento, 0, 10) : null,
                'valor_aberto' => round((float) $l->valor_aberto, 2),
            ];
        }

        return $saida;
    }

    /** @return array<int, true> */
    private function comLembreteRecente(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('fin_titulo_lembretes')) {
            return [];
        }

        return array_fill_keys(DB::table('fin_titulo_lembretes')
            ->where('business_id', $businessId)
            ->whereIn('titulo_id', $ids)
            ->where('status', 'enviado')
            ->where('enviado_em', '>=', CarbonImmutable::now()->subHours(48)->toDateTimeString())
            ->pluck('titulo_id')
            ->map(fn ($id) => (int) $id)
            ->all(), true);
    }
}
