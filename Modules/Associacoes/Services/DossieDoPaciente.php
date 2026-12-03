<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

/**
 * Regras puras do dossiê do paciente (US-ASSOC-020 · decisão [W] 2026-12-02).
 *
 * Acesso em duas camadas: sem o aceite `dossie_saude` vigente, a associação vê presença, etapas,
 * direitos e documentos; CID, dor de 0 a 10 e laudo não saem do servidor (ADR 0463 D6, ADR 0461,
 * ADR 0459). O aceite é da própria associada, revogável, com data.
 */
final class DossieDoPaciente
{
    /** Documentos que a associada leva para o pedido da carteirinha (etapa 2 do PedidoDeCarteirinha). */
    public const DOCUMENTOS_CARTEIRINHA = [
        'laudo' => 'Laudo médico com o CID M79.7',
        'foto' => 'Documento com foto',
        'cpf' => 'CPF',
        'residencia' => 'Comprovante de residência',
    ];

    /** Validade de cada documento da carteirinha (canvas AssocAssociadaDocs · coluna Validade). Texto fixo. */
    public const VALIDADE_CARTEIRINHA = [
        'laudo' => 'A do laudo',
        'foto' => 'Não vence',
        'cpf' => 'Não vence',
        'residencia' => '90 dias da emissão',
    ];

    /**
     * Bloco de saúde. `null` sem aceite: nenhuma chave clínica vai para a tela nem para a API.
     * Com aceite, a estrutura existe e os valores chegam com os atendimentos (US-ASSOC-021) e o
     * laudo (US-ASSOC-010).
     *
     * @return array{desde: string|null, cid: string|null, dor: list<array{data: string, nota: int}>, laudo: string|null}|null
     */
    public static function saude(bool $liberado, ?string $desde): ?array
    {
        if (! $liberado) {
            return null;
        }

        return ['desde' => $desde, 'cid' => null, 'dor' => [], 'laudo' => null];
    }

    /**
     * Checklist dos documentos da carteirinha pela etapa do pedido: da etapa 2 em diante,
     * entregues; sem pedido ou na etapa 1, faltando.
     *
     * @return list<array{chave: string, titulo: string, entregue: bool, validade: string}>
     */
    public static function documentos(?int $etapa): array
    {
        $entregue = $etapa !== null && $etapa >= 2;
        $out = [];
        foreach (self::DOCUMENTOS_CARTEIRINHA as $chave => $titulo) {
            $out[] = ['chave' => $chave, 'titulo' => $titulo, 'entregue' => $entregue, 'validade' => self::VALIDADE_CARTEIRINHA[$chave] ?? '—'];
        }

        return $out;
    }

    /**
     * Leis que valem para a cidade da associada, numa lista só e na ordem federal → estadual →
     * municipal, com o nível em cada item.
     *
     * @param  array<string, list<array<string, mixed>>>  $porNivel
     * @return list<array<string, mixed>>
     */
    public static function direitos(array $porNivel): array
    {
        $out = [];
        foreach (['federal', 'estadual', 'municipal'] as $nivel) {
            foreach ($porNivel[$nivel] ?? [] as $lei) {
                $out[] = ['nivel' => $nivel] + $lei;
            }
        }

        return $out;
    }

    /**
     * "Pedir documentos que faltam" (US-ASSOC-037 · canvas AssocAssociadaDocs): mensagem pronta e
     * link wa.me para a equipe copiar ou abrir. O sistema NÃO envia. Só sai com WhatsApp autorizado
     * pela própria associada e quando falta algum documento; senão, null.
     *
     * @param  list<array{chave: string, titulo: string, entregue: bool}>  $documentos
     * @return array{mensagem: string, link: string}|null
     */
    public static function pedidoDeDocumentos(string $nome, array $documentos, bool $whatsappAutorizado): ?array
    {
        $faltam = array_values(array_map(static fn (array $d) => mb_strtolower($d['titulo']), array_filter($documentos, static fn (array $d) => ! $d['entregue'])));
        if (! $whatsappAutorizado || $faltam === []) {
            return null;
        }
        $primeiro = trim((string) strtok(trim($nome), ' '));
        $lista = count($faltam) === 1 ? $faltam[0] : implode(', ', array_slice($faltam, 0, -1)).' e '.$faltam[count($faltam) - 1];
        $mensagem = sprintf(
            'Olá%s. Para a sua carteirinha %s: %s. Envie a foto ou o PDF pelo portal.',
            $primeiro !== '' ? ', '.$primeiro : '',
            count($faltam) === 1 ? 'falta 1 documento' : 'faltam '.count($faltam).' documentos',
            $lista,
        );

        return ['mensagem' => $mensagem, 'link' => 'https://wa.me/?text='.rawurlencode($mensagem)];
    }
}
