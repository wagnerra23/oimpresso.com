<?php

namespace Modules\Juridico\Services;

use Illuminate\Validation\ValidationException;
use Modules\Juridico\Entities\Advogado;

/**
 * Modelos de procuração e de contrato de honorários (US-JURIDICO-003). O advogado preenche os campos; o texto
 * final sai daqui, é gravado com o hash e é exatamente o que cada parte assina no assinador ICP-Brasil.
 *
 * Regras que os modelos carregam: a obrigação do advogado é de meio, não de resultado; a associação não é
 * parte do contrato nem recebe honorários; o valor e a forma de pagamento são os que as partes escreverem
 * (o sistema não sugere preço nem desconto — Provimento 205/2021).
 */
final class ModelosJuridicos
{
    /** Campos que o advogado preenche, por modelo: campo => rótulo. */
    public const CAMPOS = [
        'procuracao' => [
            'outorgante_nome' => 'Nome completo do associado (outorgante)',
            'outorgante_qualificacao' => 'Qualificação do outorgante (nacionalidade, estado civil, profissão, documento e endereço)',
            'poderes' => 'Poderes',
            'cidade' => 'Cidade',
        ],
        'contrato_honorarios' => [
            'outorgante_nome' => 'Nome completo do associado (contratante)',
            'outorgante_qualificacao' => 'Qualificação do contratante (nacionalidade, estado civil, profissão, documento e endereço)',
            'objeto' => 'Objeto (o pedido ou a ação)',
            'honorarios' => 'Honorários: valor e forma de pagamento, como combinado entre as partes',
            'cidade' => 'Cidade',
        ],
    ];

    public const PODERES_PADRAO = 'os poderes da cláusula ad judicia et extra, para o foro em geral, em qualquer instância, e para representar o outorgante perante o INSS, o Conselho de Recursos da Previdência Social e demais órgãos públicos, podendo requerer benefícios, juntar e retirar documentos, recorrer, desistir, transigir, firmar compromissos, receber intimações e substabelecer com ou sem reserva de poderes';

    /**
     * @param  array<string, string>  $campos
     * @return array{campos: array<string, string>, texto: string}
     */
    public function gerar(string $modelo, array $campos, Advogado $advogado, string $data): array
    {
        if (! isset(self::CAMPOS[$modelo])) {
            throw ValidationException::withMessages(['modelo' => 'Modelo de documento desconhecido.']);
        }
        $limpos = [];
        foreach (self::CAMPOS[$modelo] as $campo => $rotulo) {
            $valor = trim((string) ($campos[$campo] ?? ''));
            if ($valor === '' && $campo === 'poderes') {
                $valor = self::PODERES_PADRAO;
            }
            if ($valor === '') {
                throw ValidationException::withMessages(["campos.{$campo}" => "Preencha: {$rotulo}."]);
            }
            $limpos[$campo] = mb_substr($valor, 0, 2000);
        }
        $adv = $advogado->nome().', inscrito(a) na '.$advogado->oab();

        $texto = $modelo === 'procuracao'
            ? $this->procuracao($limpos, $adv, $data)
            : $this->contrato($limpos, $adv, $data);

        return ['campos' => $limpos, 'texto' => $texto];
    }

    /** @param  array<string, string>  $c */
    private function procuracao(array $c, string $adv, string $data): string
    {
        return implode("\n\n", [
            'PROCURAÇÃO',
            "OUTORGANTE: {$c['outorgante_nome']}, {$c['outorgante_qualificacao']}.",
            "OUTORGADO(A): {$adv}.",
            "PODERES: a quem confere {$c['poderes']}.",
            "{$c['cidade']}, {$data}.",
            '____________________________________',
            $c['outorgante_nome'],
        ])."\n";
    }

    /** @param  array<string, string>  $c */
    private function contrato(array $c, string $adv, string $data): string
    {
        return implode("\n\n", [
            'CONTRATO DE PRESTAÇÃO DE SERVIÇOS ADVOCATÍCIOS',
            "CONTRATANTE: {$c['outorgante_nome']}, {$c['outorgante_qualificacao']}.",
            "CONTRATADO(A): {$adv}.",
            "CLÁUSULA 1 — OBJETO. {$c['objeto']}.",
            'CLÁUSULA 2 — NATUREZA DA OBRIGAÇÃO. A obrigação do(a) contratado(a) é de meio: ele(a) se compromete a atuar com zelo e técnica, sem garantir o resultado, que depende da decisão do órgão ou do Judiciário.',
            "CLÁUSULA 3 — HONORÁRIOS. {$c['honorarios']}.",
            'CLÁUSULA 4 — ASSOCIAÇÃO. A associação a que o(a) contratante pertence não é parte deste contrato, não indica o(a) contratado(a) e não recebe parte dos honorários. O(a) contratante escolheu o(a) contratado(a) e pode revogar a qualquer tempo a autorização de acesso ao seu dossiê.',
            'CLÁUSULA 5 — FORO. Fica eleito o foro do domicílio do(a) contratante.',
            "{$c['cidade']}, {$data}.",
            '____________________________________',
            'Contratante',
            '____________________________________',
            'Contratado(a)',
        ])."\n";
    }
}
