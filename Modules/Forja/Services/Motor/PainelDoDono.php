<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Forja\Entities\Motor\Resumo;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Acoes\OrcamentoPelaConversaAcao;

/**
 * O que a tela /forja/motor mostra além da lista: o resumo da manhã do dia e as
 * contagens por objetivo (ADR 0496 itens 3 e 6). Separado do controller para ser
 * testado sem HTTP. Toda consulta filtra `business_id` explícito além do escopo global.
 */
class PainelDoDono
{
    /** Quantas propostas vão para a tela de uma vez. */
    public const LIMITE_PROPOSTAS = 50;

    /** Rótulos dos objetivos, na ordem da tela. */
    public const ROTULOS = [
        'caixa'   => 'Caixa',
        'vendas'  => 'Vendas',
        'entrega' => 'Entrega',
        'margem'  => 'Margem',
        'fiscal'  => 'Fiscal',
    ];

    /**
     * As decisões em aberto. Com `$soDoDono` (o usuário que olha), sem as que estão com outra pessoa: é o
     * que a Jana mostra (ADR 0516). Sem ele, a empresa inteira: a lista de /forja/motor.
     *
     * @return Builder<Tarefa>
     */
    public function emAberto(int $businessId, ?int $soDoDono = null): Builder
    {
        $consulta = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO);

        return $soDoDono === null ? $consulta : app(ResponsaveisDoMotor::class)->soAsDoDono($consulta, $businessId, $soDoDono, now());
    }

    /**
     * Propostas do grupo tratado por objetivo, sempre os 5, na ordem da tela.
     * Controle e já decididas não contam (o dono não vê nem decide controle).
     *
     * @return list<array{chave: string, rotulo: string, total: int, hoje: int, rs_em_jogo: float}>
     */
    public function objetivos(int $businessId, ?int $soDoDono = null): array
    {
        $contagens = $this->emAberto($businessId, $soDoDono)
            ->groupBy('objetivo')
            // "Para hoje" é o que o motor marcou para avisar agora ou no resumo: acende a bolinha da barra da Jana.
            ->selectRaw("objetivo, COUNT(*) as total, SUM(rs_em_jogo) as rs, SUM(CASE WHEN aviso IN ('imediato', 'resumo') THEN 1 ELSE 0 END) as hoje")
            ->get()
            ->keyBy('objetivo');

        $saida = [];
        foreach (CicloDoMotor::OBJETIVOS as $chave) {
            $linha = $contagens->get($chave);
            $saida[] = [
                'chave'      => $chave,
                'rotulo'     => self::ROTULOS[$chave],
                'total'      => (int) ($linha?->getAttribute('total') ?? 0),
                'hoje'       => (int) ($linha?->getAttribute('hoje') ?? 0),
                'rs_em_jogo' => round((float) ($linha?->getAttribute('rs') ?? 0), 2),
            ];
        }

        return $saida;
    }

    /**
     * As propostas que a tela mostra, na ordem dela: recado e orçamento pedidos pelo dono (não têm
     * nota: não são aposta do motor), depois as de hoje, depois o resto; dentro de cada parte, pela nota.
     * As de hoje vêm antes do corte: pela nota pura, com a fila grande, elas ficavam de fora e a Jana
     * falava de menos coisas para hoje do que `objetivos` conta.
     *
     * @return Collection<int, Tarefa>
     */
    public function propostas(int $businessId, int $limite = self::LIMITE_PROPOSTAS, ?int $soDoDono = null): Collection
    {
        return $this->emAberto($businessId, $soDoDono)
            ->orderByRaw('CASE WHEN acao_tipo IN (?, ?) THEN 0 ELSE 1 END', [MensagemAPessoaAcao::ACAO, OrcamentoPelaConversaAcao::ACAO])
            ->orderByRaw("CASE WHEN aviso IN ('imediato', 'resumo') THEN 0 ELSE 1 END")
            ->orderByDesc('pontuacao')
            ->orderBy('id')
            ->limit($limite)
            ->get();
    }

    /**
     * Resumo da manhã do dia (data de America/Sao_Paulo, a mesma do comando).
     * Quando quem abre é o dono, marca como lido; o superadmin olhando não marca.
     *
     * @return array{data: string, texto: string, redigido_por: string, notificado_em: string|null, lido_em: string|null, novo: bool}|null
     */
    public function resumoDoDia(int $businessId, bool $abertoPeloDono, ?CarbonImmutable $hoje = null): ?array
    {
        $data = ($hoje ?? CarbonImmutable::now('America/Sao_Paulo'))->toDateString();
        $resumo = Resumo::query()->where('business_id', $businessId)->whereDate('data', $data)->first();
        if ($resumo === null) {
            return null;
        }

        $novo = $resumo->lido_em === null;
        if ($novo && $abertoPeloDono) {
            Resumo::query()->where('business_id', $businessId)->whereKey($resumo->id)->whereNull('lido_em')->update(['lido_em' => now()]);
            $resumo->refresh();
        }

        return [
            'data'          => $resumo->data->toDateString(),
            'texto'         => $resumo->texto,
            'redigido_por'  => $resumo->redigido_por,
            'notificado_em' => $resumo->notificado_em?->toIso8601String(),
            'lido_em'       => $resumo->lido_em?->toIso8601String(),
            'novo'          => $novo,
        ];
    }
}
