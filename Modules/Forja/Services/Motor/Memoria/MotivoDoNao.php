<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Memoria;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\RegraCliente;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\RegrasDoDono;

/**
 * O motivo do não muda o que o gerente propõe depois (US-FORJA-015, onda C). Chamado só pela
 * {@see DecisaoDoDono}, dentro da transação da recusa, que já conferiu a empresa, o cartão e quem
 * decide. Devolve o que vai no recibo da recusa (`explicacao.recusa`): cada efeito fica escrito.
 *
 * - Já pagou / Valor errado: os títulos vão para a conferência e o motor não os cobra até alguém
 *   conferir ({@see \Modules\Forja\Services\Motor\ConferenciaDeCobrancas}).
 * - Já falei com ele: o "já falei" da memória, para a pessoa do cartão (cliente ou destinatário do
 *   recado), pelos dias que o dono escolheu.
 * - Não cobrar este cliente: a regra "não cobrar" de sempre, com origem "o dono disse".
 * - Cedo demais: o mesmo cartão espera a próxima faixa e a chance daquele tipo cai, com piso
 *   ({@see CedoDemais}).
 * - Outro motivo: só fica guardado.
 *
 * Recusa sem motivo continua como sempre (vira "outro" com o texto do dono).
 */
class MotivoDoNao
{
    public function __construct(
        private readonly MemoriaDoDono $memoria,
        private readonly CedoDemais $cedoDemais,
    ) {}

    /**
     * @return array<string, mixed> campos a mais para `explicacao.recusa`
     *
     * @throws \DomainException motivo que não cabe neste cartão (ex.: "não cobrar" sem cliente)
     */
    public function aplicar(int $businessId, Tarefa $tarefa, int $userId, string $tipo, ?string $nota, Carbon $agora): array
    {
        $hoje = CarbonImmutable::instance($agora)->setTimezone('America/Sao_Paulo')->startOfDay();
        $explicacao = (array) $tarefa->explicacao;
        $extra = [];
        $efeitos = [];

        switch ($tipo) {
            case DecisaoDoDono::MOTIVO_JA_PAGOU:
            case DecisaoDoDono::MOTIVO_VALOR_ERRADO:
                $linhas = app(DecisaoDoDono::class)->marcarTitulosParaConferencia($businessId, $tarefa, $userId, $nota, $tipo);
                $extra['conferencia'] = $linhas;
                $efeitos[] = $linhas !== []
                    ? sprintf('%s para a conferência: o motor não cobra até alguém conferir.', count($linhas) === 1 ? '1 título foi' : count($linhas).' títulos foram')
                    : 'Sem título neste cartão: o motivo fica guardado.';
                break;

            case DecisaoDoDono::MOTIVO_JA_FALEI:
                $pessoa = MemoriaDoDono::pessoaDoCartao((string) $tarefa->acao_tipo, $explicacao);
                $gravado = $pessoa !== null
                    ? $this->memoria->gravarJaFalei($businessId, $pessoa['tipo'], $pessoa['id'], null, null, $userId, $hoje)
                    : null;
                if ($gravado !== null) {
                    $extra['silencia_ate'] = $gravado['ate'];
                    $extra['memoria_id'] = $gravado['id'];
                    $extra['pessoa'] = ['tipo' => $pessoa['tipo'], 'id' => $pessoa['id']];
                    $efeitos[] = 'Nada do motor para esta pessoa até '.CarbonImmutable::parse($gravado['ate'])->format('d/m/Y').' ("já falei", na memória do gerente).';
                } else {
                    // Sem a memória instalada ou sem pessoa no cartão: o silêncio de antes, por ação.
                    $extra['silencia_ate'] = $hoje->addDays($this->memoria->diasJaFalei($businessId))->toDateString();
                    $efeitos[] = 'Sem esta ação até '.CarbonImmutable::parse($extra['silencia_ate'])->format('d/m/Y').'.';
                }
                break;

            case DecisaoDoDono::MOTIVO_NAO_COBRAR:
                $cliente = (int) ($explicacao['cliente_id'] ?? 0);
                if ($cliente <= 0) {
                    throw new \DomainException('"Não cobrar este cliente" só vale para cartão de um cliente.');
                }
                try {
                    $regra = app(RegrasDoDono::class)->salvar($businessId, $cliente, RegraCliente::NAO_COBRAR, null, $userId);
                } catch (\InvalidArgumentException $e) {
                    throw new \DomainException($e->getMessage());
                }
                $extra['regra'] = ['id' => (int) $regra->id, 'tipo' => RegraCliente::NAO_COBRAR, 'contato_id' => $cliente, 'origem' => MemoriaDoDono::DONO];
                $efeitos[] = 'Regra "não cobrar este cliente" criada (o dono disse). Para voltar a cobrar, tire a regra.';
                break;

            case DecisaoDoDono::MOTIVO_CEDO_DEMAIS:
                $peso = $this->cedoDemais->registro($businessId, $tarefa, $hoje);
                $extra['peso'] = $peso;
                $extra['adiado_na_faixa'] = (string) $tarefa->acao_chave;
                $efeitos[] = sprintf(
                    'Este cartão espera a próxima faixa (até %d dias). A chance deste tipo de cartão nesta faixa vai a %d%% da medida (nunca abaixo de %d%%).',
                    CedoDemais::diasAdia(),
                    (int) round($peso['fator_depois'] * 100),
                    (int) round($peso['piso'] * 100),
                );
                break;

            default:
                $efeitos[] = 'O motivo fica guardado.';
        }

        // Recusas repetidas do mesmo cliente viram PALPITE na memória (não muda nada até o dono confirmar).
        $palpite = $this->memoria->notarRecusa($businessId, $tarefa, $tipo, $hoje);
        if ($palpite !== null) {
            $extra['palpite_id'] = $palpite;
            $efeitos[] = 'O gerente anotou um palpite: não cobrar este cliente? Espera você confirmar.';
        }
        $extra['efeitos'] = $efeitos;

        return $extra;
    }

    /** O aviso depois de recusar: o que o motivo mudou, tirado do recibo da recusa. */
    public static function textoDaRecusa(Tarefa $tarefa): string
    {
        $efeitos = array_values(array_filter((array) (((array) $tarefa->explicacao)['recusa']['efeitos'] ?? []), 'is_string'));
        if ($efeitos === [] || $efeitos === ['O motivo fica guardado.']) {
            return 'Recusada. O motivo fica guardado para o motor aprender.';
        }

        return 'Recusada. '.implode(' ', $efeitos);
    }
}
