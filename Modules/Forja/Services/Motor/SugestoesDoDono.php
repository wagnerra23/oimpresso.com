<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Resultado;
use Modules\Forja\Entities\Motor\Sinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\Fontes\AtrasoPrevistoFonte;

/**
 * Perguntas prontas para o dono, a partir dos dados reais da empresa (o dono não precisa saber
 * pedir). Cada sugestão é um botão: o rótulo curto (até 40 caracteres) e a pergunta que ele
 * manda para a conversa de sempre ({@see ConversaComDono}), que responde por regra.
 *
 * Regras de casa:
 * - Sem IA. Regra determinística sobre o banco: a mesma empresa, no mesmo dia, com o mesmo banco,
 *   dá as mesmas sugestões. Nenhum texto inventado: os números do detalhe saem das mesmas
 *   leituras que a conversa usa para responder.
 * - Só aparece a sugestão que tem dado por trás (há vencido, há título suspeito, há previsão de
 *   atraso, há furo previsto, há resultado medido, há proposta esperando o dono). No máximo 4,
 *   nesta ordem: maiores vencidos, conferência, quem vai atrasar, o que decidir primeiro, furo de
 *   caixa, quanto rendeu.
 * - Empresa sem nenhum desses dados recebe uma sugestão só, segura: "O que você sabe responder?".
 * - A sugestão só pergunta. Ela não decide, não aprova e não envia nada: o que vier de ação na
 *   resposta continua passando pelo cartão e pelo sim do dono, como hoje (ADR 0496 item 3).
 * - `business_id` vem do chamador (sessão no controller) e entra em TODA leitura. Casos do grupo
 *   de controle nunca contam. Uma fonte que falha (tabela ausente, erro de leitura) só some da
 *   lista; a tela nunca quebra por causa das sugestões.
 */
class SugestoesDoDono
{
    public const LIMITE = 4;

    public const LIMITE_ROTULO = 40;

    /** Quantos clientes a sugestão "maiores vencidos" lista. */
    public const MAIORES = 3;

    public function __construct(
        private readonly TitulosVencidosColetor $titulos,
        private readonly ConferenciaDeCobrancas $conferencia,
    ) {}

    /**
     * @return list<array{chave: string, rotulo: string, pergunta: string, detalhe: string}>
     */
    public function sugestoes(int $businessId, ?CarbonImmutable $hoje = null): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório nas sugestões do motor.');
        }
        $hoje = ($hoje ?? CarbonImmutable::now('America/Sao_Paulo'))->startOfDay();

        $candidatas = [];
        $regras = [
            'maiores_vencidos' => fn (): ?array => $this->maioresVencidos($businessId, $hoje),
            'conferencia'      => fn (): ?array => $this->titulosSuspeitos($businessId, $hoje),
            'vai_atrasar'      => fn (): ?array => $this->vaiAtrasar($businessId),
            'decisoes'         => fn (): ?array => $this->decisoes($businessId),
            'furo_caixa'       => fn (): ?array => $this->furoDeCaixa($businessId),
            'resultado'        => fn (): ?array => $this->resultado($businessId, $hoje),
        ];
        foreach ($regras as $regra => $montar) {
            try {
                $s = $montar();
            } catch (\Throwable $e) {
                Log::warning('[forja-motor] sugestão do dono não montada; segue sem ela', ['business_id' => $businessId, 'regra' => $regra, 'erro' => $e->getMessage()]);
                $s = null;
            }
            if ($s !== null) {
                $candidatas[] = $s;
            }
            if (count($candidatas) >= self::LIMITE) {
                break;
            }
        }

        if ($candidatas === []) {
            return [self::item(
                'ajuda',
                'O que você sabe responder?',
                'O que você sabe responder?',
                'Ainda não há dados da sua empresa para sugerir uma pergunta. O motor roda todo dia às 5h30.',
            )];
        }

        return $candidatas;
    }

    // ---------------------------------------------------------------- regras

    /** @return array{chave: string, rotulo: string, pergunta: string, detalhe: string}|null */
    private function maioresVencidos(int $businessId, CarbonImmutable $hoje): ?array
    {
        $grupos = $this->titulos->coletar($businessId, $hoje);
        if ($grupos === []) {
            return null;
        }
        $n = min(self::MAIORES, count($grupos));
        $total = round(array_sum(array_column($grupos, 'total')), 2);
        $clientes = count($grupos);

        return self::item(
            'maiores_vencidos',
            $n === 1 ? 'Cobrar o maior vencido' : sprintf('Cobrar os %d maiores vencidos', $n),
            $n === 1 ? 'Qual é o maior vencido?' : sprintf('Quais são os %d maiores vencidos?', $n),
            sprintf('%s vencido a receber, de %d %s.', self::brl($total), $clientes, $clientes === 1 ? 'cliente' : 'clientes'),
        );
    }

    /** @return array{chave: string, rotulo: string, pergunta: string, detalhe: string}|null */
    private function titulosSuspeitos(int $businessId, CarbonImmutable $hoje): ?array
    {
        $geral = $this->conferencia->conferir($businessId, $hoje)['geral'];
        $n = $geral['quantidade'];
        if ($n <= 0) {
            return null;
        }

        return self::item(
            'conferencia',
            $n === 1 ? 'Conferir 1 título suspeito' : sprintf('Conferir %d títulos suspeitos', $n),
            'Quais títulos estão para conferir?',
            sprintf('%s em aberto que o motor não cobra até você conferir.', self::brl($geral['valor'])),
        );
    }

    /** @return array{chave: string, rotulo: string, pergunta: string, detalhe: string}|null */
    private function vaiAtrasar(int $businessId): ?array
    {
        $n = self::propostas($businessId)->where('acao_tipo', AtrasoPrevistoFonte::ACAO)->count();
        if ($n <= 0) {
            return null;
        }

        return self::item(
            'vai_atrasar',
            'Quem vai atrasar esta semana?',
            'Quem vai atrasar esta semana?',
            $n === 1
                ? '1 cliente que costuma pagar atrasado tem conta vencendo.'
                : sprintf('%d clientes que costumam pagar atrasado têm conta vencendo.', $n),
        );
    }

    /** @return array{chave: string, rotulo: string, pergunta: string, detalhe: string}|null */
    private function decisoes(int $businessId): ?array
    {
        $n = self::propostas($businessId)->count();
        if ($n <= 0) {
            return null;
        }

        return self::item(
            'decisoes',
            'O que decidir primeiro?',
            'O que faço hoje?',
            $n === 1 ? '1 proposta esperando você.' : sprintf('%d propostas esperando você.', $n),
        );
    }

    /** @return array{chave: string, rotulo: string, pergunta: string, detalhe: string}|null */
    private function furoDeCaixa(int $businessId): ?array
    {
        $s = Sinal::query()
            ->where('business_id', $businessId)
            ->where('tipo', 'furo_caixa_30d')
            ->where('chave', 'empresa')
            ->orderByDesc('ciclo_data')
            ->orderByDesc('id')
            ->first();
        if ($s === null || (float) $s->valor <= 0) {
            return null;
        }

        return self::item(
            'furo_caixa',
            'De quanto é o furo de caixa?',
            'Qual o furo previsto para os próximos 30 dias?',
            sprintf('Furo de %s previsto em 30 dias.', self::brl((float) $s->valor)),
        );
    }

    /** @return array{chave: string, rotulo: string, pergunta: string, detalhe: string}|null */
    private function resultado(int $businessId, CarbonImmutable $hoje): ?array
    {
        $base = Resultado::query()
            ->where('business_id', $businessId)
            ->whereDate('medido_em', '>=', $hoje->subDays(30)->toDateString());
        $tratado = (clone $base)->where('grupo', Tarefa::GRUPO_TRATADO)->where('contou_para_peso', true)->count();
        $controle = (clone $base)->where('grupo', Tarefa::GRUPO_CONTROLE)->count();
        if ($tratado + $controle === 0) {
            return null;
        }

        return self::item(
            'resultado',
            'Quanto o motor rendeu contra o controle?',
            'Quanto o motor rendeu contra o grupo de controle?',
            sprintf('%d %s nos últimos 30 dias.', $tratado + $controle, $tratado + $controle === 1 ? 'caso medido' : 'casos medidos'),
        );
    }

    // ---------------------------------------------------------------- apoio

    /**
     * Propostas que o dono vê: status proposta, grupo tratado, só da empresa.
     *
     * @return \Illuminate\Database\Eloquent\Builder<Tarefa>
     */
    private static function propostas(int $businessId): \Illuminate\Database\Eloquent\Builder
    {
        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO);
    }

    /** @return array{chave: string, rotulo: string, pergunta: string, detalhe: string} */
    private static function item(string $chave, string $rotulo, string $pergunta, string $detalhe): array
    {
        return [
            'chave'    => $chave,
            'rotulo'   => mb_substr($rotulo, 0, self::LIMITE_ROTULO),
            'pergunta' => mb_substr($pergunta, 0, ConversaComDono::LIMITE_CARACTERES),
            'detalhe'  => $detalhe,
        ];
    }

    private static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
