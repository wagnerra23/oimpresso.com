<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Recados\DestinatariosDaEmpresa;

/**
 * O envio aprovado que não saiu, em palavras para a conversa da Jana (UC-JUNICA-79, linha 9 do
 * inventário da tela única): o que aconteceu, o que fazer e se dá para usar outro contato.
 *
 * Só lê a tarefa: quem decide se saiu é a execução ({@see ExecutorDeAcoes}), gravada em `execucao`.
 * "Outro contato" só existe no recado que teve mais de uma pessoa possível, com pelo menos uma que
 * continua no cadastro da empresa e não é a que falhou, e só uma vez por tarefa
 * ({@see \Modules\Forja\Services\Motor\Recados\RecadoPedidoPeloDono::outroContato}).
 *
 * Entra aqui a recusa na hora de pôr na fila (sem celular, pediu para não receber, sem canal) e a
 * falha depois dela, que o {@see \Modules\Forja\Listeners\AtualizarEnvioDaTarefa} traz de volta.
 * Limite: mensagem que o WhatsApp aceitou e que não chega ao aparelho continua como enviada.
 */
class FalhaDoEnvio
{
    /** Status da execução que querem dizer "a mensagem não saiu" (os mesmos do {@see EstadoDoCartao}). */
    public const STATUS = ['nao_enviada', 'sem_canal'];

    /** Códigos do contrato do WhatsApp em palavras. O recado já grava em palavras. */
    private const MOTIVOS = [
        'sem_canal'                => 'a empresa não tem número de WhatsApp de saída ligado',
        'sem_celular'              => 'não há celular no cadastro',
        'sem_consentimento'        => 'a pessoa pediu para não receber mensagens',
        'trava_de_envio'           => 'o envio automático a clientes está pausado no sistema',
        'contato_de_outra_empresa' => 'o contato não está no cadastro desta empresa',
        'falha_envio'              => 'o WhatsApp não aceitou a mensagem',
        'falha no envio'           => 'o WhatsApp não aceitou a mensagem',
    ];

    public const PREFIXO_CHAVE = 'recado:outro:';

    public function __construct(private readonly DestinatariosDaEmpresa $destinatarios) {}

    /**
     * @return array{motivo: string, fazer: string, outro_contato: bool, reaberta: bool}|null
     */
    public function para(int $businessId, Tarefa $t): ?array
    {
        if ($t->status !== Tarefa::APROVADA || $t->getAttribute('executada_em') === null) {
            return null;
        }
        $exec = ExecutorDeAcoes::json($t->getAttribute('execucao'));
        if (! in_array((string) ($exec['status'] ?? ''), self::STATUS, true)) {
            return null;
        }
        $bruto = trim((string) ($exec['motivo'] ?? ''));
        $motivo = self::emPalavras($bruto) ?? 'o WhatsApp não aceitou a mensagem';

        $reaberta = $this->reaberta($businessId, (int) $t->id);
        $outro = ! $reaberta && $this->outros($businessId, $t) !== [];

        return [
            'motivo'        => $motivo,
            'fazer'         => $reaberta
                ? 'Voltou para a sua fila com outro contato.'
                : ($outro ? 'Escolha outro contato.' : 'Faça o contato como sempre.'),
            'outro_contato' => $outro,
            'reaberta'      => $reaberta,
        ];
    }

    /** O código do canal em palavras; o que já veio em palavras passa igual. Vazio = null. */
    public static function emPalavras(?string $motivo): ?string
    {
        $motivo = trim((string) $motivo);

        return self::MOTIVOS[$motivo] ?? ($motivo !== '' ? $motivo : null);
    }

    /**
     * As pessoas do recado que ainda dá para usar: as opções do cartão que seguem no cadastro desta
     * empresa, sem a que falhou. Fora do recado, nenhuma.
     *
     * @return list<array{tipo: string, id: int, nome: string, rotulo: string}>
     */
    public function outros(int $businessId, Tarefa $t): array
    {
        if ((string) $t->acao_tipo !== MensagemAPessoaAcao::ACAO) {
            return [];
        }
        $exp = (array) $t->explicacao;
        $falhou = (array) ($exp['destinatario'] ?? []);
        $opcoes = array_values(array_filter(
            $this->destinatarios->confirmar($businessId, (array) ($exp['candidatos'] ?? [])),
            static fn (array $c): bool => ! ($c['tipo'] === (string) ($falhou['tipo'] ?? '') && $c['id'] === (int) ($falhou['id'] ?? 0)),
        ));

        return $opcoes;
    }

    /** Já voltou para a fila uma vez: a tarefa nova tem a chave desta. */
    public function reaberta(int $businessId, int $tarefaId): bool
    {
        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('acao_tipo', MensagemAPessoaAcao::ACAO)
            ->where('chave', self::PREFIXO_CHAVE.$tarefaId)
            ->exists();
    }
}
