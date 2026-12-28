<?php

declare(strict_types=1);

namespace Modules\Juridico\Services;

use App\Contact;
use Modules\Juridico\Entities\Caso;
use Modules\LinhaCuidado\Services\PacientesDaLinha;

/**
 * Pré-preenchimento das peças (US-JURIDICO-010): requerimento ao INSS, recurso ao CRPS e petição inicial.
 *
 * Sai só do que o advogado já pode ver no caso: no da associação, as partes do dossiê que o associado liberou
 * (pedidos, documentos, laudo conjunto, CNIS — {@see DossieDoCaso::partes}); no do escritório, o cliente, o
 * benefício pretendido e o CNIS lido. Nada de CPF, endereço ou dado que o associado não liberou: a qualificação
 * fica para o advogado. É rascunho: o advogado revisa cada campo antes de gerar, e a peça só vale assinada por ele.
 * Nenhum texto promete resultado.
 */
class PecasDoCaso
{
    public function __construct(
        private readonly DossieDoCaso $dossie,
        private readonly PacientesDaLinha $pacientes,
    ) {}

    /** @return array<string, array<string, string>> modelo => campo => texto sugerido */
    public function sugestoes(Caso $caso): array
    {
        $associacao = $caso->origem === Caso::ORIGEM_ASSOCIACAO;
        $partes = $associacao ? $this->dossie->partes($caso) : ['cnis' => $this->dossie->cnis($caso)];
        $nome = $associacao
            ? (string) ($this->pacientes->nome((int) $caso->paciente_id) ?? '')
            : (string) (Contact::query()->where('business_id', $caso->business_id)->whereKey((int) $caso->contact_id)->value('name') ?? '');
        $beneficio = $caso->beneficio_alvo !== null
            ? (string) config("juridico.beneficios_alvo.{$caso->beneficio_alvo}")
            : (string) config("juridico.tipos_caso.{$caso->tipo}", '');

        $fatos = $this->fatos($partes);
        $documentos = $this->documentos($partes);
        $pedido = $this->ultimoPedido($partes);
        $decisao = $pedido !== null && ($pedido['decidido_em'] ?? null) !== null ? ' — decisão de '.$this->br((string) $pedido['decidido_em']) : '';
        $requerimento = $pedido !== null && ($pedido['protocolo'] ?? '') !== '' ? 'Requerimento nº '.$pedido['protocolo'].$decisao : '';

        return [
            'procuracao' => ['outorgante_nome' => $nome],
            'contrato_honorarios' => ['outorgante_nome' => $nome],
            'requerimento_inss' => [
                'requerente_nome' => $nome,
                'beneficio' => $beneficio,
                'fatos' => $fatos,
                'documentos' => $documentos,
                'pedido' => "Requer a análise e a concessão do benefício de {$beneficio}, com o reconhecimento do tempo de contribuição e da condição de saúde comprovados pelos documentos juntados.",
            ],
            'recurso_crps' => [
                'recorrente_nome' => $nome,
                'requerimento' => $requerimento,
                'decisao' => $pedido !== null ? trim('O pedido de '.mb_strtolower((string) $pedido['tipo']).' foi '.mb_strtolower((string) ($pedido['resultado'] ?? $pedido['situacao'])).'.') : '',
                'razoes' => $fatos,
                'documentos' => $documentos,
                'pedido' => "Requer o conhecimento e o provimento do recurso, com a reforma da decisão e a concessão do benefício de {$beneficio}.",
            ],
            'peticao_inicial' => [
                'autor_nome' => $nome,
                'fatos' => $fatos.($requerimento !== '' ? " O pedido administrativo ({$requerimento}) não foi atendido." : ''),
                'provas' => $documentos,
                'pedidos' => "a) a concessão do benefício de {$beneficio}, desde a data do requerimento administrativo; b) o pagamento das parcelas vencidas, com correção e juros; c) a produção de prova pericial; d) os benefícios da justiça gratuita.",
            ],
            // Só o que é igual em qualquer ação; o resto é do advogado.
            'peticao_geral' => ['autor_nome' => $nome],
        ];
    }

    /** @param  array<string, array<string, mixed>>  $partes */
    private function fatos(array $partes): string
    {
        $frases = [];
        $cnis = $partes['cnis']['itens'][0]['resumo'] ?? null;
        if (is_array($cnis)) {
            $frases[] = sprintf(
                'O extrato do CNIS soma %d ano(s), %d mês(es) e %d dia(s) de contribuição em %d vínculo(s), sem contar períodos concomitantes duas vezes%s.',
                (int) ($cnis['anos'] ?? 0), (int) ($cnis['meses'] ?? 0), (int) ($cnis['dias_resto'] ?? 0), (int) ($cnis['vinculos'] ?? 0),
                (int) ($cnis['pendencias'] ?? 0) > 0 ? ', com '.(int) $cnis['pendencias'].' vínculo(s) com pendência a comprovar' : ''
            );
        }
        $laudo = $partes['laudo_conjunto']['itens'][0] ?? null;
        if (is_array($laudo) && trim((string) ($laudo['conclusao'] ?? '')) !== '') {
            $frases[] = 'Laudo conjunto da equipe multiprofissional, concluído em '.$this->br((string) $laudo['concluido_em']).': '.trim((string) $laudo['conclusao']);
        }

        return implode(' ', $frases);
    }

    /** @param  array<string, array<string, mixed>>  $partes */
    private function documentos(array $partes): string
    {
        $lista = [];
        if (($partes['cnis']['itens'] ?? []) !== []) {
            $lista[] = 'extrato do CNIS';
        }
        foreach ((array) ($partes['laudo_conjunto']['itens'] ?? []) as $l) {
            $lista[] = 'laudo conjunto de '.$this->br((string) $l['concluido_em']);
        }
        foreach ((array) ($partes['documentos']['itens'] ?? []) as $d) {
            $lista[] = mb_strtolower((string) $d['modelo']).' de '.$this->br((string) ($d['criado_em'] ?? ''));
        }

        return implode('; ', array_values(array_unique($lista)));
    }

    /**
     * @param  array<string, array<string, mixed>>  $partes
     * @return array<string, mixed>|null
     */
    private function ultimoPedido(array $partes): ?array
    {
        $itens = (array) ($partes['dossie']['itens'] ?? []);

        return $itens[0] ?? null;
    }

    private function br(string $data): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $data, $m) === 1 ? "{$m[3]}/{$m[2]}/{$m[1]}" : $data;
    }
}
