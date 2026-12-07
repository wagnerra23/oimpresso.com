<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Contracts;

use Illuminate\Support\Carbon;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * O que um módulo de cuidado entrega às telas de saúde do app do paciente (US-ASSOC-040 e 043 ·
 * ADR 0488 D2 · ADR 0459 D1): o programa de exercícios, os dias do diário e os links do histórico.
 *
 * O núcleo não lê tabela de outro módulo. Cada módulo que guarda esse dado (hoje o Fisio) registra a
 * sua classe em `nucleopaciente.portal_saude` pelo próprio ServiceProvider; o núcleo junta e mostra.
 * A fonte filtra pelo business do paciente (rota pública, sem sessão — ADR 0093) e não interpreta nada:
 * devolve o que o profissional prescreveu e o que a pessoa registrou (ADR 0450 · ADR 0487 item 5).
 */
interface FonteDeSaudeDoApp
{
    /**
     * Programa prescrito ativo, ou null quando este módulo não tem programa para a pessoa.
     *
     * `leve` é a versão de dia ruim escrita pelo profissional (lista vazia quando ele não deixou uma);
     * `dia_ruim` diz se a pessoa já registrou crise ou dor alta hoje.
     *
     * @return array{origem: string, itens: list<array{id: int, nome: ?string, passos: list<string>, cuidados: list<string>, series: ?int, repeticoes: ?int, segurar_s: ?int, vezes_ao_dia: int, observacao: ?string}>, leve: list<string>, dia_ruim: bool, instrucao_pare: ?string}|null
     */
    public function exercicios(Paciente $paciente): ?array;

    /**
     * Dias do diário entre as duas datas (inclusive), um por dia. `ajuda` é null quando o diário deste
     * módulo não pergunta se a pessoa precisou de ajuda.
     *
     * @return list<array{data: string, dor: ?int, crise: bool, ajuda: ?bool}>
     */
    public function diario(Paciente $paciente, Carbon $de, Carbon $ate): array;

    /**
     * Links do "Meu histórico" deste módulo (PDF legível, FHIR e envio a uma clínica pelo código), ou null
     * quando o módulo não tem histórico da pessoa ou o pacote do núcleo está desligado.
     *
     * @return array{origem: string, pdf: string, fhir: string, envio: string}|null
     */
    public function historico(Paciente $paciente, string $token): ?array;
}
