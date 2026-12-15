<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\OrcamentoPelaConversa;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Cartão `orcamento_pela_conversa` (RUNBOOK-tela-unica, etapa 7): o orçamento de gráfica que o dono
 * pediu na conversa da Jana. O sim grava o orçamento em rascunho na Comunicação Visual.
 *
 * - `preparar()` recalcula AGORA, pelo OrcamentoCalculator e com o preço do cadastro de agora, os
 *   itens que a conversa resolveu (ids de cliente, material e acabamento, medidas e quantidades) e
 *   monta o texto EXATO do cartão: cliente, itens, medidas, m² e valor. O hash prende o texto aos
 *   números. Não grava nada.
 * - `executar()` só roda pelo ExecutorDeAcoes, depois do recibo do dono. Grava só se o hash do que
 *   ele aprovou for o de agora: se o preço do cadastro mudou entre o sim e a gravação, NADA é gravado
 *   e o cartão diz para pedir de novo (o valor gravado é sempre o valor que o dono viu). Entre o
 *   cartão e o sim, quem recusa é o DecisaoDoDono (o hash do cartão não confere).
 * - Nunca chega ao cliente (`chegaAoCliente()` = false, sem canal, sem link de aceite): o orçamento
 *   nasce em rascunho. Idempotente pela marca da tarefa nas observações.
 */
final class OrcamentoPelaConversaAcao implements AcaoExecutavel
{
    public const ACAO = 'orcamento_pela_conversa';

    public const CANAL = 'interno';

    /** Status do cartão (controller): o resumo exato, só para ler e aprovar (o mesmo do rascunho). */
    public const NO_CARTAO = 'rascunho';

    public const GRAVADO = 'orcamento_gravado';

    public const PRECO_MUDOU = 'O preço do cadastro mudou depois do seu sim: nada foi gravado. Peça o orçamento de novo para ver o valor de hoje.';

    public const SEM_SIM_NO_CARTAO = 'Confira o orçamento no cartão e dê o sim nele: só gravo o valor que você viu.';

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function chegaAoCliente(): bool
    {
        return false;
    }

    /** A marca nas observações do orçamento: liga a gravação à tarefa (e impede gravar duas vezes). */
    public static function marca(int $tarefaId): string
    {
        return 'Orçamento pedido na conversa com a Jana (tarefa #'.$tarefaId.' do motor).';
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $agora = Carbon::now()->toIso8601String();
        $exp = (array) $t->explicacao;
        $cliente = (array) ($exp['cliente'] ?? []);
        $clienteId = (int) ($cliente['id'] ?? 0);
        $itens = array_values((array) ($exp['itens'] ?? []));

        if (! class_exists(OrcamentoPelaConversa::class) || ! Schema::hasTable('comvis_orcamentos')) {
            return $this->dispensada('A Comunicação Visual não está instalada: não há onde gravar o orçamento.', $agora);
        }
        if ($clienteId <= 0 || $itens === []) {
            return $this->dispensada('O cartão não tem cliente ou itens para orçar.', $agora);
        }
        $nomeCliente = DB::table('contacts')->where('business_id', $businessId)->where('id', $clienteId)->value('name');
        if ($nomeCliente === null) {
            return $this->dispensada('O cliente saiu do cadastro da empresa.', $agora);
        }

        try {
            $calculado = app(OrcamentoPelaConversa::class)->calcular(
                $businessId,
                $clienteId,
                isset($exp['vendedor_id']) ? (int) $exp['vendedor_id'] : null,
                $itens,
                self::marca((int) $t->id),
            );
        } catch (\InvalidArgumentException $e) {
            return $this->dispensada('Não deu para calcular agora: '.$e->getMessage(), $agora);
        }

        $mensagem = self::texto((string) $nomeCliente, $itens, $calculado);

        return [
            'acao'         => self::ACAO,
            'status'       => 'pronto',
            'motivo'       => null,
            'canal'        => self::CANAL,
            'destinatario' => null,
            'mensagem'     => $mensagem,
            'campos'       => ['cliente_id' => $clienteId, 'total' => (float) $calculado['total'], 'calculado' => $calculado],
            'alvo_id'      => null,
            'hash'         => self::hash($clienteId, $mensagem, $calculado),
            'preparado_em' => $agora,
        ];
    }

    public function executar(int $businessId, Tarefa $t, array $preparado): array
    {
        if (($preparado['status'] ?? null) !== 'pronto') {
            return ['status' => 'dispensada', 'motivo' => (string) ($preparado['motivo'] ?? 'Não havia orçamento a gravar.')];
        }
        $servico = app(OrcamentoPelaConversa::class);
        $marca = self::marca((int) $t->id);
        $ja = $servico->jaGravado($businessId, $marca);
        if ($ja !== null) {
            return ['status' => self::GRAVADO, 'motivo' => 'O orçamento '.$ja['numero'].' já estava gravado.', 'orcamento_id' => $ja['id'], 'numero' => $ja['numero'], 'total' => $ja['total']];
        }
        // Só grava o valor que o dono viu: o hash aprovado no cartão tem de ser o de agora.
        $aprovado = (string) ($preparado['aprovado_hash'] ?? '');
        if ($aprovado === '') {
            return ['status' => ExecutorDeAcoes::AGUARDA_APROVACAO, 'motivo' => self::SEM_SIM_NO_CARTAO];
        }
        if (! hash_equals($aprovado, (string) ($preparado['hash'] ?? ''))) {
            return ['status' => ExecutorDeAcoes::AGUARDA_APROVACAO, 'motivo' => self::PRECO_MUDOU];
        }

        $r = $servico->gravar($businessId, (array) $preparado['campos']['calculado'], $marca);

        return [
            'status'       => self::GRAVADO,
            'motivo'       => 'Orçamento '.$r['numero'].' gravado em rascunho na Comunicação Visual, no valor de '.self::rs($r['total']).'. Nada foi enviado ao cliente.',
            'orcamento_id' => $r['id'],
            'numero'       => $r['numero'],
            'total'        => $r['total'],
        ];
    }

    /**
     * O texto do cartão: cliente, cada item com medida, m² e valor, acabamentos e o total. Os números
     * são os do Calculator, formatados; nada aqui faz conta de valor.
     *
     * @param  list<array<string, mixed>>  $itens  os resolvidos (para dizer quando a medida foi falada em m²)
     * @param  array<string, mixed>  $calculado
     */
    public static function texto(string $cliente, array $itens, array $calculado): string
    {
        $linhas = ['Orçamento para '.$cliente.':'];
        foreach ((array) $calculado['itens'] as $n => $i) {
            $porArea = (bool) ($itens[$n]['por_area'] ?? false);
            $medida = $porArea
                ? self::num((float) $i['area_m2']).' m² (área informada)'
                : $i['quantidade'].' × '.self::num((float) $i['largura_m']).' m × '.self::num((float) $i['altura_m']).' m = '.self::num((float) $i['area_m2']).' m²';
            $cobrada = (float) $i['area_cobrada_m2'] !== (float) $i['area_m2'] ? ', cobrados '.self::num((float) $i['area_cobrada_m2']).' m²' : '';
            $material = (string) ($itens[$n]['material'] ?? '');
            $nome = $material !== '' && $material !== $i['descricao'] ? $i['descricao'].' ('.$material.')' : $i['descricao'];
            $linhas[] = '- '.$nome.': '.$medida.$cobrada.' × '.self::rs((float) $i['preco_unitario_m2']).'/m² = '.self::rs((float) $i['subtotal']);
            foreach ((array) ($i['acabamentos'] ?? []) as $a) {
                $linhas[] = '  + '.$a['nome'].': '.self::num((float) $a['base']).' × '.self::rs((float) $a['preco']).' = '.self::rs((float) $a['valor']);
            }
        }
        $linhas[] = 'Total: '.self::rs((float) $calculado['total']);
        $linhas[] = 'Fica gravado em rascunho na Comunicação Visual. Nada é enviado ao cliente.';

        return implode("\n", $linhas);
    }

    /** O hash prende o texto e cada número do cálculo (preço, áreas, subtotais, acabamentos, total). */
    public static function hash(int $clienteId, string $mensagem, array $calculado): string
    {
        $numeros = array_map(fn (array $i): array => [
            (int) ($i['material_id'] ?? 0), (float) $i['largura_m'], (float) $i['altura_m'], (int) $i['quantidade'],
            (float) $i['area_cobrada_m2'], (float) $i['preco_unitario_m2'], (float) $i['subtotal'], (float) $i['valor_acabamentos'],
        ], (array) $calculado['itens']);

        return hash('sha256', self::ACAO.'|'.$clienteId.'|'.json_encode($numeros).'|'.(float) $calculado['total'].'|'.$mensagem);
    }

    /** @return array<string, mixed> */
    private function dispensada(string $motivo, string $agora): array
    {
        return ['acao' => self::ACAO, 'status' => 'dispensada', 'motivo' => $motivo, 'canal' => self::CANAL, 'destinatario' => null, 'mensagem' => null, 'campos' => [], 'hash' => null, 'preparado_em' => $agora];
    }

    public static function rs(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    private static function num(float $v): string
    {
        $s = number_format($v, 3, ',', '.');

        return rtrim(rtrim($s, '0'), ',');
    }
}
