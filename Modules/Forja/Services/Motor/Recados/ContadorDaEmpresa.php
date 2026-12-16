<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Recados;

use Modules\Forja\Services\Motor\ConversaComDono;

/**
 * Quem é o contador da empresa, para os recados do motor sobre o fiscal (certificado digital vencendo,
 * nota rejeitada; onda D).
 *
 * O sistema infere, não pergunta: o contador é um PARCEIRO do cadastro da própria empresa
 * ({@see DestinatariosDaEmpresa}, contato marcado como representante primeiro, contato livre depois;
 * nunca cliente nem fornecedor) com uma destas palavras no nome ou no nome fantasia: contador,
 * contadora, contabilidade, contábil, contábeis, contabilista. Só entra quem tem celular e não pediu
 * para não receber mensagens. Mais de um: o de cadastro mais antigo (menor id), e o cartão diz quantos
 * outros havia; o dono vê o nome no cartão antes de aprovar e recusa se for o errado. Nome de firma
 * ("Contabilidade Silva") é cumprimentado sem nome.
 *
 * Tier 0: tudo pela busca do {@see DestinatariosDaEmpresa}, que filtra `business_id` em toda consulta.
 */
class ContadorDaEmpresa
{
    /** Palavras do nome (já normalizadas, sem acento) que dizem "contador". */
    public const PALAVRAS = ['contador', 'contadora', 'contabilidade', 'contabil', 'contabeis', 'contabilista'];

    public function __construct(private readonly DestinatariosDaEmpresa $destinatarios) {}

    /**
     * @return array{tipo: string, id: int, nome: string, saudacao: string, celular_final: string, opt_out: bool, outros: int}|null
     */
    public function achar(int $businessId): ?array
    {
        if ($businessId <= 0) {
            return null;
        }
        $ids = [];
        foreach (self::PALAVRAS as $palavra) {
            foreach ($this->destinatarios->procurar($businessId, [DestinatariosDaEmpresa::PARCEIRO], [$palavra]) as $c) {
                $ids[(int) $c['id']] = true;
            }
        }
        $ids = array_keys($ids);
        sort($ids);

        $validos = [];
        foreach ($ids as $id) {
            $p = $this->destinatarios->pessoa($businessId, DestinatariosDaEmpresa::PARCEIRO, $id);
            if ($p !== null && ! $p['opt_out'] && $p['celular_final'] !== null) {
                $validos[] = $p;
            }
        }
        if ($validos === []) {
            return null;
        }
        $escolhido = $validos[0];

        return [
            'tipo'          => $escolhido['tipo'],
            'id'            => $escolhido['id'],
            'nome'          => $escolhido['nome'],
            'saudacao'      => self::saudacao($escolhido['saudacao']),
            'celular_final' => (string) $escolhido['celular_final'],
            'opt_out'       => false,
            'outros'        => count($validos) - 1,
        ];
    }

    /** "Contabilidade Silva" ou "Escritório Contábil": nome de firma, a saudação fica sem nome ("Olá!"). */
    public static function saudacao(string $nome): string
    {
        $primeira = (string) strtok(ConversaComDono::normalizar($nome), ' ');

        return in_array($primeira, array_merge(self::PALAVRAS, ['escritorio']), true) ? '' : $nome;
    }
}
