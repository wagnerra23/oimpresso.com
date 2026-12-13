<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Recados;

use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Escrita\JeitoDoDono;
use Modules\Forja\Services\Motor\RedatorDaConversa;
use Modules\Forja\Services\Motor\ResumoDaManha;

/**
 * O texto do rascunho para fornecedor, funcionário ou parceiro (US-FORJA-014, onda B parte 3).
 *
 * Montado POR REGRA, no tom de cada tipo de destinatário:
 * - fornecedor: cordial e direto ("Olá, Carlos! Tudo bem? Aqui é da Gráfica Um. Você pode mandar a
 *   cotação da lona? Obrigado!");
 * - funcionário: interno e curto ("Oi, João. A OS 123 atrasou.");
 * - parceiro: cordial ("Olá, Marta! Aqui é da Gráfica Um. ... Obrigado!").
 *
 * O miolo (`corpo`) pode ser reescrito pela IA do redator da conversa ({@see RedatorDaConversa}), só
 * com `projectmgmt.motor.conversa_ia` ligada, uma vez, na hora de montar o cartão: todo número do texto
 * da IA tem de estar no texto da regra (senão fica o da regra). Saudação e fecho são sempre da regra.
 * O texto que sai é sempre o que o dono viu no cartão, ou o que ele editou.
 *
 * Onda C (US-FORJA-016): a IA recebe o jeito de escrever do dono como instrução de estilo (tratamento,
 * tamanho, emoji, exclamação, frases que ele corta); a conferência dos números continua a mesma. O texto
 * inteiro (saudação, despedida, frases) ainda passa pelos traços por regra na hora de montar o cartão.
 */
class RedacaoDoRecado
{
    public const PEDIDO = 'pedido';

    public const AVISO = 'aviso';

    public const LEMBRETE = 'lembrete';

    public const REGRA = 'regra';

    public const IA = 'ia';

    public function __construct(private readonly RedatorDaConversa $redator) {}

    /**
     * O miolo da mensagem, por regra.
     *
     * @param  string  $verbo  pedido | aviso | lembrete
     * @param  string  $conteudo  o que o dono escreveu depois do nome, como ele escreveu
     * @param  bool  $infinitivo  o conteúdo começa por um verbo no infinitivo ("mandar a cotação")
     * @param  string|null  $contexto  complemento que identificou a pessoa ("da lona"), quando ela foi achada pelo produto
     */
    public static function corpo(string $tipo, string $verbo, string $conteudo, bool $infinitivo, ?string $contexto = null): string
    {
        $c = self::semPontoFinal($conteudo);
        if ($contexto !== null && $contexto !== '' && ! str_contains(mb_strtolower($c), mb_strtolower($contexto))) {
            $c .= ' '.$contexto;
        }
        $minusculo = self::minuscula($c);
        $interno = $tipo === DestinatariosDaEmpresa::FUNCIONARIO;

        if ($infinitivo) {
            return match ($verbo) {
                self::LEMBRETE => 'Não esqueça de '.$minusculo.'.',
                default        => ($interno ? 'Pode ' : 'Você pode ').$minusculo.'?',
            };
        }

        return match ($verbo) {
            self::PEDIDO   => 'Por favor, '.$minusculo.'.',
            self::LEMBRETE => 'Lembrete: '.$minusculo.'.',
            default        => self::maiuscula($c).'.',
        };
    }

    /**
     * A mensagem inteira: saudação no tom do tipo + miolo + fecho.
     *
     * @param  string  $saudacao  o nome para cumprimentar ('' = nome de empresa: "Olá!")
     */
    public static function texto(string $tipo, string $saudacao, string $empresa, string $corpo): string
    {
        $primeiro = trim((string) strtok(trim($saudacao), ' '));
        $corpo = trim($corpo);

        if ($tipo === DestinatariosDaEmpresa::FUNCIONARIO) {
            return ($primeiro !== '' ? 'Oi, '.$primeiro.'.' : 'Oi.').' '.$corpo;
        }
        $aqui = $empresa !== '' ? ' Aqui é da '.$empresa.'.' : '';
        $ola = $primeiro !== '' ? 'Olá, '.$primeiro.'!' : 'Olá!';
        if ($tipo === DestinatariosDaEmpresa::FORNECEDOR) {
            $ola .= ' Tudo bem?';
        }

        return $ola.$aqui."\n\n".$corpo."\n\nObrigado!";
    }

    /**
     * Pedido de cotação dos itens de um rascunho de compra, para o fornecedor de quem a empresa
     * comprou por último. Só produto e quantidade: preço é o fornecedor que manda.
     *
     * @param  list<array{produto: string, quantidade: int|float}>  $itens
     */
    public static function corpoDeCotacao(array $itens): string
    {
        $linhas = array_map(
            static fn (array $i): string => sprintf('- %s: %s un.', $i['produto'], rtrim(rtrim(number_format((float) $i['quantidade'], 2, ',', '.'), '0'), ',')),
            $itens,
        );
        $um = count($itens) === 1;

        return ($um ? 'Preciso de cotação deste item:' : 'Preciso de cotação destes itens:')."\n".implode("\n", $linhas)."\n".'Você pode mandar o preço e o prazo de entrega?';
    }

    /**
     * O miolo reescrito pela IA, no tom do tipo, ou o da regra. Nunca lança.
     *
     * @return array{texto: string, redigido_por: string}
     */
    public function talvezReescrever(int $businessId, string $tipo, string $corpoRegra): array
    {
        if (! (bool) config('projectmgmt.motor.conversa_ia', false)) {
            return ['texto' => $corpoRegra, 'redigido_por' => self::REGRA];
        }
        try {
            $estilo = app(JeitoDoDono::class)->instrucao($businessId, JeitoDoDono::tipoDaMensagem(MensagemAPessoaAcao::ACAO, $tipo));
            $ia = trim((string) $this->redator->reescreverMensagem($businessId, $tipo, $corpoRegra, $estilo !== '' ? $estilo : null));
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] redator do rascunho falhou; fica o texto da regra', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return ['texto' => $corpoRegra, 'redigido_por' => self::REGRA];
        }
        if ($ia === '' || mb_strlen($ia) > 2 * mb_strlen($corpoRegra) + 100 || ! ResumoDaManha::numerosConferem($ia, $corpoRegra)) {
            return ['texto' => $corpoRegra, 'redigido_por' => self::REGRA];
        }

        return ['texto' => $ia, 'redigido_por' => self::IA];
    }

    private static function semPontoFinal(string $texto): string
    {
        return rtrim(trim($texto), " \t\n\r\0\x0B.!?;,");
    }

    private static function minuscula(string $texto): string
    {
        // "OS 123" e siglas ficam como estão: só a primeira letra de palavra comum desce.
        if (preg_match('/^\p{Lu}{2,}\b/u', $texto) === 1) {
            return $texto;
        }

        return mb_strtolower(mb_substr($texto, 0, 1)).mb_substr($texto, 1);
    }

    private static function maiuscula(string $texto): string
    {
        return mb_strtoupper(mb_substr($texto, 0, 1)).mb_substr($texto, 1);
    }
}
