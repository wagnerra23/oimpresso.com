<?php

namespace Modules\Juridico\Services\Lacunas;

/**
 * Modelos de solicitação para fechar uma lacuna da matriz (US-JURIDICO-018 · ADR 0468).
 *
 * Regras de texto (OAB · Código de Ética Médica, art. 11 e seguintes):
 *  - nenhum texto promete resultado do pedido, da perícia ou do processo;
 *  - o pedido ao profissional NUNCA diz o que ele deve concluir: pede que descreva o que avaliou, nos pontos do
 *    quesito, e deixa a conclusão inteira com ele — inclusive a de não ter elementos para responder;
 *  - o texto é sempre RASCUNHO para o advogado revisar; o sistema não envia nada.
 *
 * Quem costuma ter o elemento de cada quesito é SUGESTÃO de destinatário (o advogado escolhe outro na tela).
 */
class ModelosDeSolicitacao
{
    public const DESTINATARIOS = [
        'paciente' => 'Cliente',
        'medico' => 'Médico assistente',
        'fisioterapeuta' => 'Fisioterapeuta',
        'psicologo' => 'Psicólogo',
    ];

    /**
     * Destinatários sugeridos por quesito-guia (catálogo v1, Database/Data/quesitos-guia-v1.php). Código fora do
     * mapa → cliente e médico. É ponto de partida para o advogado, não regra.
     */
    private const SUGERIDOS = [
        'I01' => ['medico'], 'I02' => ['paciente', 'medico'], 'I03' => ['paciente'], 'I04' => ['medico'],
        'I05' => ['medico'], 'I06' => ['medico', 'paciente'], 'I07' => ['medico', 'paciente'], 'I08' => ['paciente'],
        'I09' => ['medico', 'paciente'], 'I10' => ['medico', 'paciente'], 'I11' => ['medico'], 'I12' => ['paciente'],
        'D01' => ['medico'], 'D02' => ['medico', 'paciente'], 'D03' => ['medico'],
        'D04' => ['medico'], 'D05' => ['psicologo', 'paciente'], 'D06' => ['fisioterapeuta', 'paciente'],
        'D07' => ['fisioterapeuta', 'paciente'], 'D08' => ['paciente', 'fisioterapeuta'],
        'D09' => ['paciente', 'psicologo'], 'D10' => ['psicologo', 'paciente'],
        'B01' => ['medico'], 'B02' => ['paciente'],
    ];

    /** @return list<string> */
    public function sugeridos(string $codigo): array
    {
        return self::SUGERIDOS[$codigo] ?? ['paciente', 'medico'];
    }

    /** Texto do pedido, para o advogado revisar antes de mandar pelo canal dele. */
    public function texto(string $destinatario, string $cliente, string $codigo, string $quesito): string
    {
        $ponto = "{$codigo} — {$quesito}";

        return match ($destinatario) {
            'paciente' => "Olá, {$cliente}. Para organizar o seu caso, precisamos de registros sobre o ponto abaixo:\n\n"
                ."{$ponto}\n\n"
                ."Se tiver, envie documentos que já existam (laudos, atestados, receitas, exames, relatórios) e, se possível, "
                ."anote por 14 dias, no diário, o que conseguiu e o que não conseguiu fazer em cada dia. Escreva com as suas "
                ."palavras, do jeito que aconteceu. Se não tiver nada sobre isso, nos avise — também é uma informação útil.",
            'medico', 'fisioterapeuta', 'psicologo' => 'Prezado(a) '.self::DESTINATARIOS[$destinatario].",\n\n"
                ."Represento {$cliente} em pedido junto à Previdência Social. Com a autorização do(a) paciente, solicito, "
                ."se entender pertinente, relatório que descreva, conforme a sua avaliação, o que observou sobre o ponto abaixo:\n\n"
                ."{$ponto}\n\n"
                ."Peço que o relatório traga a data da avaliação e, quando houver, a descrição das limitações funcionais "
                ."observadas. O conteúdo, as conclusões e a decisão de emitir ou não o relatório são inteiramente seus; se não "
                ."houver elementos para responder a este ponto, essa informação também é útil.",
            default => throw new \InvalidArgumentException("Destinatário desconhecido: {$destinatario}."),
        };
    }
}
