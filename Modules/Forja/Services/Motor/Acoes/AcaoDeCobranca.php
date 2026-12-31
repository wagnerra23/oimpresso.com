<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\LinkDePagamentoDoTitulo;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Base das mensagens de cobrança ao cliente (`cobrar_cliente`, `lembrar_antes_vencimento`).
 *
 * Campos do banco (ADR 0497 item 2): os títulos são relidos em `fin_titulos` da própria empresa
 * na hora de preparar; título já pago some da mensagem; nenhum aberto = nada a mandar. Título
 * com lembrete da régua enviado há menos de 48 h fica de fora (ADR 0497 item 4).
 *
 * Link: só com `financeiro.link_pagamento.enabled`. O texto aprovado leva o marcador
 * {@see self::MARCA_LINK}; o link de verdade (token novo em `fin_titulo_links_pagamento`, pelo
 * `LinkDePagamentoDoTitulo`) só nasce no envio, com as duas chaves ligadas e a ação na lista.
 * Sai pelo canal de cobrança da empresa (`handles_billing`).
 *
 * O jeito de escrever segue o tom do cliente (padrão, formal ou amigável); os valores não mudam.
 */
abstract class AcaoDeCobranca extends AcaoAoCliente
{
    public const MARCA_LINK = '[link de pagamento]';

    protected function canalDeCobranca(): bool
    {
        return true;
    }

    public function executar(int $businessId, Tarefa $t, array $preparado): array
    {
        if (($preparado['status'] ?? null) !== 'pronto') {
            return parent::executar($businessId, $t, $preparado);
        }
        if (! $this->chave->ligado($businessId)) { // envio_cliente: nada de gerar link sem as duas chaves
            return ['status' => 'preparada_sem_envio', 'motivo' => 'envio_cliente desligado', 'canal' => self::CANAL];
        }
        if (! $this->chave->acaoNaLista($this->acaoTipo())) { // envio_cliente_acoes: nada de gerar link para ação fora da lista
            return ['status' => 'preparada_sem_envio', 'motivo' => self::FORA_DA_LISTA, 'canal' => self::CANAL];
        }

        $mensagem = (string) $preparado['mensagem'];
        if (str_contains($mensagem, self::MARCA_LINK)) {
            $titulos = (array) ($preparado['campos']['titulos'] ?? []);
            $urls = [];
            foreach ($titulos as $x) {
                try {
                    $link = app(LinkDePagamentoDoTitulo::class)->gerar($businessId, (int) $x['id'], $t->decidida_por !== null ? (int) $t->decidida_por : null);
                } catch (\Throwable $e) {
                    return ['status' => 'nao_enviada', 'motivo' => 'Não deu para gerar o link de pagamento do título '.$x['numero'].': '.$e->getMessage(), 'canal' => self::CANAL];
                }
                $urls[] = (count($titulos) > 1 ? mb_lcfirst($x['nome_no_link']).': ' : '').url('/pagar/'.$link['token']);
            }
            $mensagem = str_replace(self::MARCA_LINK, implode(' | ', $urls), $mensagem);
        }

        return $this->enviarPeloWhatsapp($businessId, (int) ($preparado['destinatario']['cliente_id'] ?? 0), $mensagem);
    }

    // ── montagem por regra ────────────────────────────────────────────────
    /**
     * O lembrete ANTES do vencimento, com os títulos da tarefa (`explicacao.titulos`) relidos agora:
     * só os ainda em aberto que vencem de hoje em diante (venceu = é cobrança, não lembrete; pago =
     * some). Nenhum = nada a mandar. Serve a `lembrar_antes_vencimento` (cliente que costuma atrasar)
     * e a `lembrar_titulo_grande` (título grande vencendo): o mesmo texto, cada um com o seu hash.
     *
     * @return array<string, mixed>
     */
    protected function prepararLembrete(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $ids = array_map('intval', array_keys((array) ($exp['titulos'] ?? [])));
        $hoje = CarbonImmutable::now('America/Sao_Paulo')->toDateString();
        $titulos = $this->titulosAbertos($businessId, $ids, $hoje);
        if ($titulos === []) {
            return $this->dispensada('dispensada', 'Os títulos deste lembrete já foram pagos ou já venceram.');
        }

        $total = round(array_sum(array_column($titulos, 'valor_aberto')), 2);
        $linhas = array_map(
            fn (array $x): string => sprintf('- %s, vence em %s: %s', $x['nome'], self::data($x['vencimento']), self::rs($x['valor_aberto'])),
            $titulos,
        );
        $comLink = self::linkLigado();
        $clienteId = isset($exp['cliente_id']) ? (int) $exp['cliente_id'] : null;
        $contato = $this->contato($businessId, $clienteId);
        $tom = $this->tom($businessId, $clienteId);
        $vence = NomeDoTitulo::daLista($titulos).(count($titulos) === 1 ? ' vence' : ' vencem').' em breve';
        $abertura = match ($tom) {
            'formal'   => 'Lembramos que '.$vence.':',
            'amigavel' => 'Só um lembrete: '.$vence.'.',
            default    => 'Passando para lembrar que '.$vence.':',
        };

        $mensagem = self::texto($tom, (string) ($contato['nome'] ?? ''), self::empresa($businessId), $abertura, $linhas, 'Total a vencer', $total, $comLink);

        return $this->pronto($contato, $mensagem, [
            'titulos'        => $titulos,
            'total'          => $total,
            'tom'            => $tom,
            'link_pagamento' => $comLink ? 'gerado no envio' : 'desligado',
        ], $t);
    }


    protected static function linkLigado(): bool
    {
        return class_exists(LinkDePagamentoDoTitulo::class) && LinkDePagamentoDoTitulo::ligado();
    }

    /**
     * O corpo da mensagem no tom do cliente. Mesmos números em qualquer tom.
     *
     * @param  list<string>  $linhas
     */
    protected static function texto(string $tom, string $nome, string $empresa, string $abertura, array $linhas, string $rotuloTotal, float $total, bool $comLink): string
    {
        $link = match ($tom) {
            'formal'   => 'Para pagamento por Pix ou boleto: ',
            'amigavel' => 'Para pagar por Pix ou boleto, é só usar este link: ',
            default    => 'Para pagar por Pix ou boleto: ',
        };
        $fecho = match ($tom) {
            'formal'   => 'Caso o pagamento já tenha sido feito, por favor desconsidere esta mensagem.',
            'amigavel' => 'Se já pagou, é só desconsiderar. Agradecemos a parceria!',
            default    => 'Se já pagou, por favor desconsidere esta mensagem.',
        };

        return self::saudacao($nome, $tom)
            .($empresa !== '' ? ' Aqui é da '.$empresa.'.' : '')
            ."\n\n".$abertura
            ."\n".implode("\n", $linhas)
            ."\n\n".$rotuloTotal.': '.self::rs($total).'.'
            .($comLink ? "\n".$link.self::MARCA_LINK : '')
            ."\n\n".$fecho;
    }

    /**
     * Títulos a receber em aberto da própria empresa, relidos no banco, já com o nome que o cliente lê
     * ({@see NomeDoTitulo}: "Mensalidade de julho" quando a observação do título diz o mês).
     *
     * @param  list<int>  $ids
     * @param  string|null  $venceDesde  só os que vencem nesta data ou depois (AAAA-MM-DD)
     * @return list<array{id: int, numero: string, nome: string, nome_no_link: string, mensalidade: bool, vencimento: ?string, valor_aberto: float}>
     */
    protected function titulosAbertos(int $businessId, array $ids, ?string $venceDesde = null): array
    {
        if ($businessId <= 0 || $ids === [] || ! Schema::hasTable('fin_titulos')) {
            return [];
        }
        $colunas = Schema::getColumnListing('fin_titulos');
        $temNumero = in_array('numero', $colunas, true);
        $temObservacao = in_array('observacoes', $colunas, true);
        $q = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->where('valor_aberto', '>', 0)
            ->whereNull('deleted_at');
        if ($venceDesde !== null) {
            $q->whereDate('vencimento', '>=', $venceDesde);
        }
        $linhas = $q->orderBy('vencimento')
            ->orderBy('id')
            ->get(array_merge(['id', 'vencimento', 'valor_aberto'], $temNumero ? ['numero'] : [], $temObservacao ? ['observacoes'] : []));

        $recentes = $this->comLembreteRecente($businessId, $linhas->pluck('id')->all());
        $saida = [];
        foreach ($linhas as $l) {
            if (isset($recentes[(int) $l->id])) {
                continue; // a régua já lembrou há menos de 48 h
            }
            $saida[] = [
                'id'           => (int) $l->id,
                'numero'       => $temNumero && (string) ($l->numero ?? '') !== '' ? (string) $l->numero : '#'.$l->id,
                'observacoes'  => $temObservacao && $l->observacoes !== null ? (string) $l->observacoes : null,
                'vencimento'   => $l->vencimento !== null ? substr((string) $l->vencimento, 0, 10) : null,
                'valor_aberto' => round((float) $l->valor_aberto, 2),
            ];
        }

        return NomeDoTitulo::nomear($saida);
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
