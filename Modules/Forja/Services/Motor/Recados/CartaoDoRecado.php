<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Recados;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;

/**
 * Cria o CARTÃO de um recado a fornecedor, funcionário ou parceiro (`mensagem_a_pessoa`, onda B
 * parte 3). Quem chama: a conversa ({@see RecadoPedidoPeloDono}) e as ações do motor que geram texto
 * para quem não é cliente ({@see RecadoAoFornecedorDoRascunho}).
 *
 * Regras de casa:
 * - Só cria a proposta (status `proposta`, grupo `tratado`). Nunca aprova e nunca envia.
 * - Não é aposta do motor: não tem R$ em jogo, chance nem peso; `pedido_do_dono` diz se veio da
 *   conversa. Não entra no aprendizado (nenhuma fonte do ciclo mede `mensagem_a_pessoa`).
 * - Idempotente pela chave: se já há cartão vivo (proposta ou aprovado ainda não executado) com a
 *   mesma chave, devolve esse e não cria outro.
 * - Objetivo: fornecedor e funcionário caem em `entrega` (compras e produção); parceiro em `vendas`.
 */
class CartaoDoRecado
{
    /** Dias em que um cartão igual ainda conta como "o mesmo pedido". */
    public const DIAS_VIVO = 7;

    /**
     * @param  array<string, mixed>  $explicacao  origem, verbo, conteudo, destinatario|candidatos, corpos...
     * @return array{tarefa: Tarefa, nova: bool}
     */
    public function criar(int $businessId, CarbonImmutable $hoje, string $chave, string $titulo, array $explicacao): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no recado.');
        }
        $viva = $this->vivo($businessId, $chave, $hoje);
        if ($viva !== null) {
            return ['tarefa' => $viva, 'nova' => false];
        }

        $tipos = self::tiposDoRecado($explicacao);
        $objetivo = $tipos === [DestinatariosDaEmpresa::PARCEIRO] ? 'vendas' : 'entrega';

        $tarefa = Tarefa::query()->create([
            'business_id'  => $businessId,
            'ciclo_data'   => $hoje->toDateString(),
            'objetivo'     => $objetivo,
            'acao_tipo'    => MensagemAPessoaAcao::ACAO,
            'acao_chave'   => MensagemAPessoaAcao::ACAO.':'.($tipos[0] ?? 'pessoa'),
            'chave'        => mb_substr($chave, 0, 80),
            'titulo'       => mb_substr($titulo, 0, 255),
            'explicacao'   => $explicacao + ['conta' => 'Recado: não é aposta do motor (sem R$ em jogo, sem chance, fora do aprendizado).'],
            'rs_em_jogo'   => 0,
            'chance'       => 1,
            'urgencia'     => 1,
            'minutos_dono' => 1,
            'risco'        => 0,
            'pontuacao'    => 0,
            'grupo'        => Tarefa::GRUPO_TRATADO,
            'aviso'        => 'lista',
            'status'       => Tarefa::PROPOSTA,
        ]);

        return ['tarefa' => $tarefa, 'nova' => true];
    }

    /** Cartão vivo com a mesma chave: proposta, ou aprovado que ainda não saiu. */
    public function vivo(int $businessId, string $chave, CarbonImmutable $hoje): ?Tarefa
    {
        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('acao_tipo', MensagemAPessoaAcao::ACAO)
            ->where('chave', mb_substr($chave, 0, 80))
            ->whereDate('ciclo_data', '>', $hoje->subDays(self::DIAS_VIVO)->toDateString())
            ->where(function ($q): void {
                $q->where('status', Tarefa::PROPOSTA)
                    ->orWhere(function ($q): void {
                        $q->where('status', Tarefa::APROVADA)->whereNull('executada_em');
                    });
            })
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Título do cartão: "Mensagem ao fornecedor Lonas Sul" ou "Mensagem a escolher: João Lima ou João Souza".
     *
     * @param  list<array{tipo: string, nome: string}>  $pessoas
     */
    public static function titulo(array $pessoas, string $assunto): string
    {
        $assunto = trim($assunto);
        $sufixo = $assunto !== '' ? ': '.mb_substr($assunto, 0, 120) : '';
        if (count($pessoas) === 1) {
            $p = $pessoas[0];

            return 'Mensagem '.self::aoTipo($p['tipo']).' '.$p['nome'].$sufixo;
        }
        $nomes = array_map(static fn (array $p): string => $p['nome'], array_slice($pessoas, 0, 3));

        return 'Mensagem a escolher ('.implode(' ou ', $nomes).')'.$sufixo;
    }

    /** "ao fornecedor" | "ao funcionário" | "ao parceiro". */
    public static function aoTipo(string $tipo): string
    {
        return 'ao '.mb_strtolower(DestinatariosDaEmpresa::ROTULOS[$tipo] ?? 'contato');
    }

    /**
     * @param  array<string, mixed>  $explicacao
     * @return list<string>
     */
    private static function tiposDoRecado(array $explicacao): array
    {
        $tipos = [];
        $dest = $explicacao['destinatario'] ?? null;
        if (is_array($dest) && isset($dest['tipo'])) {
            $tipos[] = (string) $dest['tipo'];
        }
        foreach ((array) ($explicacao['candidatos'] ?? []) as $c) {
            if (is_array($c) && isset($c['tipo']) && ! in_array((string) $c['tipo'], $tipos, true)) {
                $tipos[] = (string) $c['tipo'];
            }
        }

        return $tipos;
    }
}
