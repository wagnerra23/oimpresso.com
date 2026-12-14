<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Contracts;

/**
 * Lê a foto de uma receita e devolve o que está escrito (ADR 0487 item 3): nome, dose e como tomar.
 * Só transcreve — não interpreta, não sugere e não avisa. Cada item volta para a pessoa conferir antes
 * de entrar em "Meus remédios".
 *
 * Nenhuma implementação vem ligada: a leitura no app do associado fica DESLIGADA
 * (`nucleopaciente.saude.receita_pela_foto = false`) até a consultoria regulatória confirmar que fica
 * fora do dispositivo médico (gatilho de revisão da ADR 0487). Sem leitor configurado, a conferência
 * abre vazia e a pessoa escreve os itens olhando a foto.
 */
interface LeitorDeReceita
{
    /**
     * @param  string  $conteudo  bytes da foto (ou PDF) da receita
     * @return list<array{nome: string, como_toma: ?string}>
     */
    public function ler(string $conteudo, string $mime): array;
}
