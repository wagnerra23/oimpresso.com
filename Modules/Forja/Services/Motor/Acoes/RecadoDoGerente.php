<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Escrita\JeitoDoDono;
use Modules\Forja\Services\Motor\Recados\RedacaoDoRecado;

/**
 * Base dos recados que NASCEM DE UMA FONTE do motor (onda D): o cartão de uma revisão que antes só
 * pedia "faça você" passa a trazer a mensagem pronta para a pessoa certa, fora do cliente final.
 * - furo de caixa: pedir prorrogação ao fornecedor do maior pagamento do furo ({@see PedirProrrogacaoAcao});
 * - certificado vencendo: avisar o contador ({@see AvisarContadorCertificadoAcao});
 * - nota rejeitada: explicar a rejeição ao contador e pedir orientação ({@see AvisarContadorNfeAcao}).
 *
 * Como o recado pedido na conversa ({@see MensagemAPessoaAcao}), é uma {@see AcaoAPessoa}: o cartão
 * mostra para quem e o texto exato, aprovar vale só para o texto visto, a janela de desfazer vale, e
 * o executor confere o texto aprovado, a chave do TIPO da pessoa e o horário antes de rodar.
 *
 * Diferenças do recado da conversa:
 * - os valores do texto saem do banco (título, data, certificado, nota), relidos na hora de preparar:
 *   pago, renovado ou corrigido = nada a mandar. Por isso o texto NÃO é livre (`texto_livre` = false):
 *   o dono muda as palavras, mas valor em R$ e link não entram (MensagemDoDono);
 * - o destinatário é inferido (fornecedor do título, contador do cadastro), nunca perguntado.
 *
 * O envio é o MESMO do recado da conversa: `executar()` entrega o `preparado` aprovado ao
 * {@see MensagemAPessoaAcao::executar()}, que confere de novo a chave do tipo da pessoa ao lado do
 * canal. Esta classe nunca toca num canal (MotorAcoesArquiteturaTest).
 */
abstract class RecadoDoGerente implements AcaoAPessoa
{
    public const CANAL = 'whatsapp';

    public function chegaAoCliente(): bool
    {
        return false;
    }

    final public function executar(int $businessId, Tarefa $t, array $preparado): array
    {
        return app(MensagemAPessoaAcao::class)->executar($businessId, $t, $preparado);
    }

    /**
     * A mensagem pronta para o cartão: saudação e fecho no tom do tipo da pessoa (RedacaoDoRecado),
     * miolo por regra, do jeito do dono (traços aprendidos das edições dele neste tipo de cartão).
     *
     * @param  array{tipo: string, id: int, nome: string, saudacao: string, celular_final: ?string, opt_out: bool}  $pessoa
     * @param  array<string, mixed>  $campos  valores do banco citados no texto
     * @param  string|null  $papel  como a tela chama a pessoa ("contador"), quando é mais claro que o tipo
     * @return array<string, mixed>
     */
    protected function pronto(int $businessId, Tarefa $t, array $pessoa, string $corpo, array $campos, ?string $papel = null): array
    {
        if ($pessoa['opt_out']) {
            return $this->dispensada('dispensada', 'Esta pessoa pediu para não receber mensagens (LGPD).');
        }
        if ($pessoa['celular_final'] === null) {
            return $this->dispensada('sem_destinatario', 'Esta pessoa não tem celular no cadastro.');
        }
        $mensagem = RedacaoDoRecado::texto($pessoa['tipo'], $pessoa['saudacao'], self::empresa($businessId), $corpo);
        $noJeito = app(JeitoDoDono::class)->noJeito($businessId, $this->acaoTipo(), $t, $mensagem, $pessoa['saudacao']);
        $mensagem = $noJeito['texto'];
        $destinatario = ['tipo' => $pessoa['tipo'], 'pessoa_id' => $pessoa['id'], 'nome' => $pessoa['nome'], 'celular_final' => $pessoa['celular_final']];
        if ($papel !== null) {
            $destinatario['papel'] = $papel;
        }

        return [
            'acao'         => $this->acaoTipo(),
            'status'       => 'pronto',
            'motivo'       => null,
            'canal'        => self::CANAL,
            'destinatario' => $destinatario,
            'mensagem'     => $mensagem,
            'campos'       => $campos + ['para' => $pessoa['tipo'], 'tom' => 'padrao', 'saudacao' => $pessoa['saudacao']],
            'texto_livre'  => false,
            'hash'         => self::hash($this->acaoTipo(), $pessoa['tipo'], $pessoa['id'], $mensagem),
            'preparado_em' => Carbon::now()->toIso8601String(),
            'jeito'        => $noJeito['jeito'],
        ];
    }

    /** @return array<string, mixed> */
    protected function dispensada(string $status, string $motivo): array
    {
        return ['acao' => $this->acaoTipo(), 'status' => $status, 'motivo' => $motivo, 'canal' => self::CANAL, 'destinatario' => null, 'mensagem' => null, 'campos' => [], 'hash' => null, 'preparado_em' => Carbon::now()->toIso8601String()];
    }

    /** O que o dono aprova: ação + tipo e pessoa + canal + texto. Mudou um, muda o hash. */
    public static function hash(string $acao, string $tipo, int $pessoaId, string $mensagem): string
    {
        return hash('sha256', $acao.'|'.self::CANAL.'|'.$tipo.':'.$pessoaId.'|'.$mensagem);
    }

    protected static function rs(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    protected static function data(string $iso): string
    {
        return Carbon::parse($iso)->format('d/m/Y');
    }

    private static function empresa(int $businessId): string
    {
        if (! Schema::hasTable('business')) {
            return '';
        }

        return trim((string) DB::table('business')->where('id', $businessId)->value('name'));
    }
}
