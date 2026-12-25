<?php

namespace Modules\Juridico\Services;

use Illuminate\Validation\ValidationException;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Caso;

/**
 * Modelos de procuração e de contrato de honorários (US-JURIDICO-003) e das peças — requerimento ao INSS, recurso
 * ao CRPS e petição inicial (US-JURIDICO-010). O advogado preenche os campos; o texto final sai daqui, é gravado
 * com o hash e é exatamente o que cada parte assina no assinador ICP-Brasil. As peças chegam pré-preenchidas com o
 * dossiê ({@see PecasDoCaso}), mas só saem depois que o advogado revisa cada campo, gera e assina: nada vai ao
 * INSS ou ao Judiciário sem ele.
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
        'requerimento_inss' => [
            'requerente_nome' => 'Nome completo do associado (requerente)',
            'requerente_qualificacao' => 'Qualificação do requerente (CPF, NIT, data de nascimento e endereço)',
            'beneficio' => 'Benefício requerido',
            'fatos' => 'Fatos: tempo de contribuição, condição de saúde e o que o dossiê comprova',
            'documentos' => 'Documentos juntados',
            'pedido' => 'Pedido',
            'cidade' => 'Cidade',
        ],
        'recurso_crps' => [
            'recorrente_nome' => 'Nome completo do associado (recorrente)',
            'recorrente_qualificacao' => 'Qualificação do recorrente (CPF, NIT e endereço)',
            'requerimento' => 'Número do requerimento ou do benefício (NB) e a data da decisão recorrida',
            'decisao' => 'O que a decisão do INSS disse',
            'razoes' => 'Razões do recurso',
            'documentos' => 'Documentos juntados',
            'pedido' => 'Pedido',
            'cidade' => 'Cidade',
        ],
        'peticao_inicial' => [
            'juizo' => 'Juízo (ex.: Juizado Especial Federal de …)',
            'autor_nome' => 'Nome completo do associado (autor)',
            'autor_qualificacao' => 'Qualificação do autor (nacionalidade, estado civil, profissão, CPF, NIT e endereço)',
            'fatos' => 'Dos fatos',
            'direito' => 'Do direito',
            'provas' => 'Das provas',
            'pedidos' => 'Dos pedidos',
            'valor_causa' => 'Valor da causa (calculado pelo advogado)',
            'cidade' => 'Cidade',
        ],
        // Ação que não é contra o INSS: o réu e o nome da ação são do advogado.
        'peticao_geral' => [
            'juizo' => 'Juízo (ex.: Vara Cível da Comarca de …)',
            'autor_nome' => 'Nome completo do associado (autor)',
            'autor_qualificacao' => 'Qualificação do autor (nacionalidade, estado civil, profissão, CPF e endereço)',
            'acao' => 'Nome da ação',
            'reu' => 'Réu e qualificação (nome, CPF ou CNPJ e endereço)',
            'fatos' => 'Dos fatos',
            'direito' => 'Do direito',
            'provas' => 'Das provas',
            'pedidos' => 'Dos pedidos',
            'valor_causa' => 'Valor da causa (calculado pelo advogado)',
            'cidade' => 'Cidade',
        ],
    ];

    /** Peças do caso (US-JURIDICO-010): só o advogado assina. */
    public const PECAS = ['requerimento_inss', 'recurso_crps', 'peticao_inicial', 'peticao_geral'];

    /** Modelos que só servem a pedido contra o INSS. */
    private const DO_INSS = ['requerimento_inss', 'recurso_crps', 'peticao_inicial'];

    public const PODERES_GERAIS = 'os poderes da cláusula ad judicia et extra, para o foro em geral, em qualquer instância, e para representar o outorgante perante órgãos públicos e particulares, podendo juntar e retirar documentos, recorrer, desistir, transigir, firmar compromissos, receber intimações e substabelecer com ou sem reserva de poderes';

    /**
     * Os modelos que cabem neste caso. No caso do escritório a pessoa é cliente, não associado, e fora da área
     * previdenciária não aparece peça contra o INSS.
     *
     * @return array<string, array<string, string>>
     */
    public static function para(?Caso $caso): array
    {
        if ($caso === null || $caso->origem === Caso::ORIGEM_ASSOCIACAO) {
            return array_diff_key(self::CAMPOS, ['peticao_geral' => true]);
        }
        $modelos = self::previdenciario($caso) ? self::CAMPOS : array_diff_key(self::CAMPOS, array_flip(self::DO_INSS));

        return array_map(fn (array $campos) => array_map(fn (string $r) => str_replace('do associado', 'do cliente', $r), $campos), $modelos);
    }

    public static function poderesPadrao(?Caso $caso): string
    {
        return self::previdenciario($caso) ? self::PODERES_PADRAO : self::PODERES_GERAIS;
    }

    /** Caso da associação, da área previdenciária ou ainda sem área: os textos do INSS seguem como antes. */
    private static function previdenciario(?Caso $caso): bool
    {
        return $caso === null || $caso->origem === Caso::ORIGEM_ASSOCIACAO || in_array((string) ($caso->area ?? ''), ['', 'previdenciario'], true);
    }

    public const PODERES_PADRAO = 'os poderes da cláusula ad judicia et extra, para o foro em geral, em qualquer instância, e para representar o outorgante perante o INSS, o Conselho de Recursos da Previdência Social e demais órgãos públicos, podendo requerer benefícios, juntar e retirar documentos, recorrer, desistir, transigir, firmar compromissos, receber intimações e substabelecer com ou sem reserva de poderes';

    /**
     * @param  array<string, string>  $campos
     * @return array{campos: array<string, string>, texto: string}
     */
    public function gerar(string $modelo, array $campos, Advogado $advogado, string $data, ?Caso $caso = null): array
    {
        $modelos = self::para($caso);
        if (! isset($modelos[$modelo])) {
            throw ValidationException::withMessages(['modelo' => 'Modelo de documento desconhecido.']);
        }
        $limpos = [];
        foreach ($modelos[$modelo] as $campo => $rotulo) {
            $valor = trim((string) ($campos[$campo] ?? ''));
            if ($valor === '' && $campo === 'poderes') {
                $valor = self::poderesPadrao($caso);
            }
            if ($valor === '') {
                throw ValidationException::withMessages(["campos.{$campo}" => "Preencha: {$rotulo}."]);
            }
            $limpos[$campo] = mb_substr($valor, 0, 2000);
        }
        $adv = $advogado->nome().', inscrito(a) na '.$advogado->oab();

        $texto = match ($modelo) {
            'procuracao' => $this->procuracao($limpos, $adv, $data),
            'contrato_honorarios' => $this->contrato($limpos, $adv, $data, $caso === null || $caso->origem === Caso::ORIGEM_ASSOCIACAO),
            'requerimento_inss' => $this->requerimento($limpos, $adv, $data),
            'recurso_crps' => $this->recurso($limpos, $adv, $data),
            default => $this->peticao($limpos, $adv, $data), // peticao_inicial e peticao_geral
        };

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
    private function contrato(array $c, string $adv, string $data, bool $daAssociacao): string
    {
        return implode("\n\n", array_filter([
            'CONTRATO DE PRESTAÇÃO DE SERVIÇOS ADVOCATÍCIOS',
            "CONTRATANTE: {$c['outorgante_nome']}, {$c['outorgante_qualificacao']}.",
            "CONTRATADO(A): {$adv}.",
            "CLÁUSULA 1 — OBJETO. {$c['objeto']}.",
            'CLÁUSULA 2 — NATUREZA DA OBRIGAÇÃO. A obrigação do(a) contratado(a) é de meio: ele(a) se compromete a atuar com zelo e técnica, sem garantir o resultado, que depende da decisão do órgão ou do Judiciário.',
            "CLÁUSULA 3 — HONORÁRIOS. {$c['honorarios']}.",
            ! $daAssociacao ? null : 'CLÁUSULA 4 — ASSOCIAÇÃO. A associação a que o(a) contratante pertence não é parte deste contrato, não indica o(a) contratado(a) e não recebe parte dos honorários. O(a) contratante escolheu o(a) contratado(a) e pode revogar a qualquer tempo a autorização de acesso ao seu dossiê.',
            'CLÁUSULA '.($daAssociacao ? 5 : 4).' — FORO. Fica eleito o foro do domicílio do(a) contratante.',
            "{$c['cidade']}, {$data}.",
            '____________________________________',
            'Contratante',
            '____________________________________',
            'Contratado(a)',
        ]))."\n";
    }

    /** @param  array<string, string>  $c */
    private function requerimento(array $c, string $adv, string $data): string
    {
        return implode("\n\n", [
            'AO INSTITUTO NACIONAL DO SEGURO SOCIAL — INSS',
            'REQUERIMENTO ADMINISTRATIVO DE BENEFÍCIO',
            "REQUERENTE: {$c['requerente_nome']}, {$c['requerente_qualificacao']}, por seu(sua) procurador(a) {$adv}, conforme procuração anexa.",
            "BENEFÍCIO REQUERIDO: {$c['beneficio']}.",
            "DOS FATOS. {$c['fatos']}",
            "DOS DOCUMENTOS. Juntam-se: {$c['documentos']}.",
            "DO PEDIDO. {$c['pedido']}",
            'Requer, ainda, que as comunicações deste requerimento sejam feitas também ao(à) procurador(a).',
            "{$c['cidade']}, {$data}.",
            '____________________________________',
            $adv,
        ])."\n";
    }

    /** @param  array<string, string>  $c */
    private function recurso(array $c, string $adv, string $data): string
    {
        return implode("\n\n", [
            'À JUNTA DE RECURSOS DO CONSELHO DE RECURSOS DA PREVIDÊNCIA SOCIAL — CRPS',
            'RECURSO ORDINÁRIO',
            "RECORRENTE: {$c['recorrente_nome']}, {$c['recorrente_qualificacao']}, por seu(sua) procurador(a) {$adv}, conforme procuração anexa.",
            'RECORRIDO: Instituto Nacional do Seguro Social — INSS.',
            "REQUERIMENTO E DECISÃO RECORRIDA: {$c['requerimento']}.",
            "DA DECISÃO. {$c['decisao']}",
            "DAS RAZÕES DO RECURSO. {$c['razoes']}",
            "DOS DOCUMENTOS. Juntam-se: {$c['documentos']}.",
            "DO PEDIDO. {$c['pedido']}",
            "{$c['cidade']}, {$data}.",
            '____________________________________',
            $adv,
        ])."\n";
    }

    /** @param  array<string, string>  $c */
    private function peticao(array $c, string $adv, string $data): string
    {
        [$acao, $reu] = isset($c['reu']) ? [mb_strtoupper($c['acao']), $c['reu']] : ['AÇÃO PREVIDENCIÁRIA', 'INSTITUTO NACIONAL DO SEGURO SOCIAL — INSS, autarquia federal'];
        $contra = isset($c['reu']) ? 'em face de ' : 'em face do ';

        return implode("\n\n", [
            "EXCELENTÍSSIMO(A) SENHOR(A) JUIZ(A) DO {$c['juizo']}",
            "{$c['autor_nome']}, {$c['autor_qualificacao']}, por seu(sua) advogado(a) {$adv}, conforme procuração anexa, vem propor {$acao} {$contra}{$reu}, pelos fatos e fundamentos a seguir.",
            "I — DOS FATOS. {$c['fatos']}",
            "II — DO DIREITO. {$c['direito']}",
            "III — DAS PROVAS. {$c['provas']}",
            "IV — DOS PEDIDOS. {$c['pedidos']}",
            "Dá-se à causa o valor de {$c['valor_causa']}.",
            'Nestes termos, pede deferimento.',
            "{$c['cidade']}, {$data}.",
            '____________________________________',
            $adv,
        ])."\n";
    }
}
