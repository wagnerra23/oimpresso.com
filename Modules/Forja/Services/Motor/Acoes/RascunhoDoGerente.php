<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Base dos RASCUNHOS internos do motor (onda D): a revisão que antes terminava na aprovação passa a
 * deixar um rascunho pronto, guardado em `forja_motor_rascunhos`, que nunca sai da empresa.
 * - margem do orçamento: proposta de preço novo do orçamento ({@see PropostaDePrecoOrcamentoAcao});
 * - preço do produto: proposta de preço novo da variação ({@see PropostaDePrecoProdutoAcao});
 * - vendas do mês: lista de clientes para o vendedor ligar ({@see ListaDeLigacaoAcao}).
 *
 * REGRA MESTRE: nenhum rascunho muda preço, quantidade, título ou estoque gravado. O motor só escreve
 * na própria tabela; quem aplica é o usuário, na tela dona (que lê pelo contrato
 * `App\Contracts\Motor\RascunhosDoGerente`).
 *
 * - `preparar()` relê o dado na hora (orçamento, cadastro, vendas) e monta o texto EXATO que o cartão
 *   mostra; o que já se resolveu sozinho (preço corrigido, orçamento fechado) = nada a guardar.
 * - `executar()` só roda pelo ExecutorDeAcoes, depois do recibo do dono. Não manda nada a ninguém
 *   (`chegaAoCliente()` = false, sem canal) e é idempotente: uma linha por tarefa.
 */
abstract class RascunhoDoGerente implements AcaoExecutavel
{
    public const CANAL = 'interno';

    public const TABELA = 'forja_motor_rascunhos';

    /** Status da mensagem no cartão (controller): o rascunho exato, só para ler e aprovar. */
    public const NO_CARTAO = 'rascunho';

    /** Status da execução: o rascunho ficou guardado (ou já estava). */
    public const REGISTRADO = 'rascunho_guardado';

    /** Onde o rascunho é usado: `alvo_tipo` da linha (orcamento | variacao | vendas_mes). */
    abstract protected function alvoTipo(): string;

    /** O próximo passo do usuário depois de guardado, em palavras simples. */
    abstract protected function ondeAplicar(): string;

    public function chegaAoCliente(): bool
    {
        return false;
    }

    final public function executar(int $businessId, Tarefa $t, array $preparado): array
    {
        if (($preparado['status'] ?? null) !== 'pronto') {
            return ['status' => 'dispensada', 'motivo' => (string) ($preparado['motivo'] ?? 'Não havia rascunho a guardar.')];
        }
        if (! Schema::hasTable(self::TABELA)) {
            return ['status' => 'sem_canal', 'motivo' => 'A tabela de rascunhos do motor ainda não existe nesta instalação.'];
        }
        $ja = DB::table(self::TABELA)->where('business_id', $businessId)->where('tarefa_id', (int) $t->id)->value('id');
        if ($ja !== null) {
            return ['status' => self::REGISTRADO, 'motivo' => $this->ondeAplicar(), 'rascunho_id' => (int) $ja];
        }
        // O executor passa o hash do rascunho que o cartão mostrou na aprovação (quando o cartão mandou).
        $aprovado = isset($preparado['aprovado_hash']) ? (string) $preparado['aprovado_hash'] : '';
        $refeito = $aprovado !== '' && ! hash_equals($aprovado, (string) ($preparado['hash'] ?? ''));

        $agora = Carbon::now();
        $id = DB::table(self::TABELA)->insertGetId([
            'business_id' => $businessId,
            'tarefa_id'   => (int) $t->id,
            'acao'        => $this->acaoTipo(),
            'alvo_tipo'   => $this->alvoTipo(),
            'alvo_id'     => isset($preparado['alvo_id']) ? (int) $preparado['alvo_id'] : null,
            'texto'       => (string) $preparado['mensagem'],
            'dados'       => json_encode((array) ($preparado['campos'] ?? []), JSON_UNESCAPED_UNICODE),
            'status'      => 'aberto',
            'criado_por'  => $t->decidida_por !== null ? (int) $t->decidida_por : null,
            'created_at'  => $agora,
            'updated_at'  => $agora,
        ]);
        $motivo = $this->ondeAplicar().($refeito ? ' Os números mudaram desde a aprovação: o rascunho guardado é o de hoje.' : '');

        return ['status' => self::REGISTRADO, 'motivo' => $motivo, 'rascunho_id' => (int) $id, 'refeito' => $refeito];
    }

    /**
     * O rascunho pronto para o cartão: texto exato, números em `campos`, sem destinatário nem canal
     * de envio. O hash prende o texto aos números de agora.
     *
     * @param  array<string, mixed>  $campos
     * @return array<string, mixed>
     */
    protected function pronto(string $mensagem, array $campos, ?int $alvoId): array
    {
        return [
            'acao'         => $this->acaoTipo(),
            'status'       => 'pronto',
            'motivo'       => null,
            'canal'        => self::CANAL,
            'destinatario' => null,
            'mensagem'     => $mensagem,
            'campos'       => $campos,
            'alvo_id'      => $alvoId,
            'hash'         => hash('sha256', $this->acaoTipo().'|'.$this->alvoTipo().':'.($alvoId ?? 0).'|'.$mensagem),
            'preparado_em' => Carbon::now()->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    protected function dispensada(string $motivo): array
    {
        return ['acao' => $this->acaoTipo(), 'status' => 'dispensada', 'motivo' => $motivo, 'canal' => self::CANAL, 'destinatario' => null, 'mensagem' => null, 'campos' => [], 'hash' => null, 'preparado_em' => Carbon::now()->toIso8601String()];
    }

    protected static function rs(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    protected static function pct(float $v): string
    {
        return number_format($v * 100, 1, ',', '.').'%';
    }

    protected static function data(string $iso): string
    {
        return Carbon::parse($iso)->format('d/m/Y');
    }
}
