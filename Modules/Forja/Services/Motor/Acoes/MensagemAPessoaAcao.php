<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use App\Contracts\Atendimento\AvisaFuncionarioWhatsapp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Escrita\JeitoDoDono;
use Modules\Forja\Services\Motor\Recados\DestinatariosDaEmpresa;
use Modules\Forja\Services\Motor\Recados\RedacaoDoRecado;

/**
 * `mensagem_a_pessoa`: o rascunho para qualquer pessoa que não é cliente final (US-FORJA-014, onda B
 * parte 3). O mesmo cartão da cobrança, para FORNECEDOR, FUNCIONÁRIO ou PARCEIRO: o dono vê para
 * quem, por qual canal e o texto exato; edita se quiser; aprova pelo que viu.
 *
 * - `preparar()` relê a pessoa no cadastro da própria empresa ({@see DestinatariosDaEmpresa}) e monta
 *   o texto por regra, no tom do tipo ({@see RedacaoDoRecado}), com o miolo guardado na tarefa (o da
 *   regra ou o da IA, escolhido uma vez ao criar o cartão): a mesma tarefa dá sempre o mesmo texto e o
 *   mesmo hash. O texto sai do jeito do dono (onda C, {@see JeitoDoDono}), com os traços que valiam na
 *   aprovação quando o cartão já foi aprovado. Sem destinatário escolhido (mais de um candidato), o status é `escolher_destinatario`
 *   e vão os candidatos: o cartão mostra a escolha e não deixa aprovar antes.
 * - `executar()` só roda pelo ExecutorDeAcoes, depois do recibo do dono com o hash do texto aprovado.
 *   Antes de tocar no canal, confere de novo as chaves do TIPO de destinatário (a geral
 *   `envio_pessoas` e a da empresa `envio_fornecedor` | `envio_funcionario` | `envio_parceiro`),
 *   separadas da chave do cliente (MotorAcoesArquiteturaTest).
 * - Canal: só WhatsApp da empresa, pelos contratos do núcleo. Fornecedor e parceiro são contatos
 *   (`AvisaClienteWhatsapp`, que confere contato da mesma empresa, opt-out e celular); funcionário é
 *   usuário (`AvisaFuncionarioWhatsapp`). Não há contrato de e-mail no núcleo: e-mail fica de fora.
 * - `chegaAoCliente()` = false: não fala com cliente final, não entra em regra de envio sem perguntar
 *   (ADR 0498) e não conta no limite de 1 mensagem por cliente a cada 48 h.
 */
final class MensagemAPessoaAcao implements AcaoAPessoa
{
    public const ACAO = 'mensagem_a_pessoa';

    public const CANAL = 'whatsapp';

    public const ESCOLHER = 'escolher_destinatario';

    public const MOTIVO_ESCOLHER = 'Escolha para quem vai a mensagem antes de aprovar.';

    /** Motivos do canal em palavras do dono. */
    private const MOTIVOS = [
        'so_log'                   => 'o WhatsApp não está ativo nesta instalação',
        'sem_canal'                => 'a empresa não tem número de WhatsApp de saída ligado',
        'sem_celular'              => 'a pessoa não tem celular no cadastro',
        'sem_consentimento'        => 'a pessoa pediu para não receber mensagens',
        'trava_de_envio'           => 'o envio automático a clientes está pausado no sistema',
        'contato_de_outra_empresa' => 'a pessoa não está no cadastro desta empresa',
        'usuario_de_outra_empresa' => 'a pessoa não está no cadastro desta empresa',
        'mesmo_numero_do_canal'    => 'o celular da pessoa é o próprio número do canal',
    ];

    public function __construct(
        private readonly ChaveDeEnvio $chave,
        private readonly DestinatariosDaEmpresa $destinatarios,
    ) {}

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function chegaAoCliente(): bool
    {
        return false;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $dest = $exp['destinatario'] ?? null;
        if (! is_array($dest) || (int) ($dest['id'] ?? 0) <= 0) {
            $candidatos = $this->destinatarios->confirmar($businessId, (array) ($exp['candidatos'] ?? []));
            if ($candidatos === []) {
                return $this->dispensada('sem_destinatario', 'Nenhuma das pessoas deste recado está mais no cadastro da empresa.');
            }

            return $this->dispensada(self::ESCOLHER, 'Achei mais de uma pessoa com esse nome. Escolha para quem vai a mensagem.') + ['candidatos' => $candidatos];
        }

        $tipo = (string) ($dest['tipo'] ?? '');
        $pessoa = $this->destinatarios->pessoa($businessId, $tipo, (int) $dest['id']);
        if ($pessoa === null) {
            return $this->dispensada('sem_destinatario', 'Esta pessoa não está mais no cadastro da empresa.');
        }
        if ($pessoa['opt_out']) {
            return $this->dispensada('dispensada', 'Esta pessoa pediu para não receber mensagens (LGPD).');
        }
        if ($pessoa['celular_final'] === null) {
            return $this->dispensada('sem_destinatario', 'Esta pessoa não tem celular no cadastro.');
        }

        $corpo = self::corpoDaTarefa($exp, $tipo);
        $mensagem = RedacaoDoRecado::texto($tipo, $pessoa['saudacao'], self::empresa($businessId), $corpo['texto']);
        // Do jeito do dono (onda C): os traços aprendidos das edições dele neste tipo de recado.
        $noJeito = app(JeitoDoDono::class)->noJeito($businessId, JeitoDoDono::tipoDaMensagem(self::ACAO, $tipo), $t, $mensagem, $pessoa['saudacao']);
        $mensagem = $noJeito['texto'];
        $destinatario = ['tipo' => $tipo, 'pessoa_id' => $pessoa['id'], 'nome' => $pessoa['nome'], 'celular_final' => $pessoa['celular_final']];

        return [
            'acao'         => self::ACAO,
            'status'       => 'pronto',
            'motivo'       => null,
            'canal'        => self::CANAL,
            'destinatario' => $destinatario,
            'mensagem'     => $mensagem,
            'campos'       => ['para' => $tipo, 'redigido_por' => $corpo['redigido_por'], 'origem' => (string) ($exp['origem'] ?? 'conversa'), 'tom' => 'padrao', 'saudacao' => $pessoa['saudacao']],
            // Texto do dono, não do banco: a edição não fica presa a valores de título (MensagemDoDono).
            'texto_livre'  => true,
            'hash'         => self::hash($tipo, $pessoa['id'], $mensagem),
            'preparado_em' => Carbon::now()->toIso8601String(),
            'jeito'        => $noJeito['jeito'],
        ];
    }

    public function executar(int $businessId, Tarefa $t, array $preparado): array
    {
        if (($preparado['status'] ?? null) !== 'pronto') {
            return ['status' => 'nao_enviada', 'motivo' => (string) ($preparado['motivo'] ?? 'mensagem não ficou pronta'), 'canal' => self::CANAL];
        }
        $tipo = (string) ($preparado['destinatario']['tipo'] ?? '');
        $pessoaId = (int) ($preparado['destinatario']['pessoa_id'] ?? 0);
        $texto = (string) ($preparado['mensagem'] ?? '');

        $estado = $this->chave->estadoParaPessoa($businessId, $tipo); // envio_pessoas + envio_fornecedor|envio_funcionario|envio_parceiro da empresa
        if (! $estado['ligado']) {
            return ['status' => 'preparada_sem_envio', 'motivo' => (string) $estado['motivo'], 'canal' => self::CANAL];
        }
        if ($pessoaId <= 0 || trim($texto) === '') {
            return ['status' => 'nao_enviada', 'motivo' => 'sem destinatário ou sem texto', 'canal' => self::CANAL];
        }

        $funcionario = $tipo === DestinatariosDaEmpresa::FUNCIONARIO;
        $contrato = $funcionario ? AvisaFuncionarioWhatsapp::class : AvisaClienteWhatsapp::class;
        if (! app()->bound($contrato)) {
            return ['status' => 'sem_canal', 'motivo' => 'Nenhum canal de WhatsApp ligado nesta instalação (contrato do núcleo sem implementação).', 'canal' => self::CANAL];
        }

        try {
            $r = $funcionario
                ? app(AvisaFuncionarioWhatsapp::class)->avisarFuncionario($businessId, $pessoaId, $texto)
                : app(AvisaClienteWhatsapp::class)->avisar($businessId, $pessoaId, $texto);
        } catch (\Throwable $e) {
            Log::error('[forja-motor] envio do rascunho falhou', ['business_id' => $businessId, 'para' => $tipo, 'erro' => $e->getMessage()]);

            return ['status' => 'nao_enviada', 'motivo' => 'falha no envio', 'canal' => self::CANAL];
        }

        if ($r['enviado']) {
            return ['status' => 'enviada', 'motivo' => null, 'canal' => self::CANAL] + ExecutorDeAcoes::naFila($r);
        }
        $motivo = (string) ($r['motivo'] ?? '');

        return ['status' => 'nao_enviada', 'motivo' => self::MOTIVOS[$motivo] ?? ($motivo !== '' ? $motivo : 'falha no envio'), 'canal' => self::CANAL];
    }

    /** O que o dono aprova: tipo + pessoa + canal + texto. Mudou um, muda o hash. */
    public static function hash(string $tipo, int $pessoaId, string $mensagem): string
    {
        return hash('sha256', self::ACAO.'|'.self::CANAL.'|'.$tipo.':'.$pessoaId.'|'.$mensagem);
    }

    /**
     * O miolo guardado no cartão para o tipo (o da IA ou o da regra, escolhido ao criar), ou o da
     * regra montado agora quando o cartão não guardou um para este tipo.
     *
     * @param  array<string, mixed>  $exp
     * @return array{texto: string, redigido_por: string}
     */
    public static function corpoDaTarefa(array $exp, string $tipo): array
    {
        $guardado = $exp['corpos'][$tipo] ?? null;
        if (is_array($guardado) && trim((string) ($guardado['texto'] ?? '')) !== '') {
            return ['texto' => (string) $guardado['texto'], 'redigido_por' => (string) ($guardado['redigido_por'] ?? RedacaoDoRecado::REGRA)];
        }

        return [
            'texto'        => RedacaoDoRecado::corpo($tipo, (string) ($exp['verbo'] ?? RedacaoDoRecado::AVISO), (string) ($exp['conteudo'] ?? ''), (bool) ($exp['infinitivo'] ?? false), isset($exp['contexto']) ? (string) $exp['contexto'] : null),
            'redigido_por' => RedacaoDoRecado::REGRA,
        ];
    }

    /** @return array<string, mixed> */
    private function dispensada(string $status, string $motivo): array
    {
        return ['acao' => self::ACAO, 'status' => $status, 'motivo' => $motivo, 'canal' => self::CANAL, 'destinatario' => null, 'mensagem' => null, 'campos' => [], 'hash' => null, 'preparado_em' => Carbon::now()->toIso8601String()];
    }

    private static function empresa(int $businessId): string
    {
        if (! Schema::hasTable('business')) {
            return '';
        }

        return trim((string) DB::table('business')->where('id', $businessId)->value('name'));
    }
}
