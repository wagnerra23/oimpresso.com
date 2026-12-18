<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Orcamentos;

use App\Contracts\Motor\OrcamentoNaConversa;
use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;
use Modules\ComunicacaoVisual\Services\Jana\OrcamentoNovoDaJana;
use Modules\ComunicacaoVisual\Services\OrcamentoPelaConversa;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\OrcamentoPelaConversaAcao;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Celular\PedidoPeloWhatsapp;
use Modules\Forja\Services\Motor\CobrancaPedidaPeloDono;
use Modules\Jana\Ai\Tools\Rascunho\PreencherAoLadoTool;

/**
 * Implementação da Forja de {@see OrcamentoNaConversa} (RUNBOOK-tela-unica, etapa 7): o orçamento de
 * gráfica pedido na conversa vira um CARTÃO do motor (`orcamento_pela_conversa`), que espera o sim.
 *
 * Regras de casa:
 * - Só o dono (papel `Admin#<empresa>`, ativo e com login: {@see DonoDaEmpresa::confere}), só com a
 *   empresa válida (a chave por empresa saiu em 2026-12-17, decisão [W]) e só com o pacote da Comunicação
 *   Visual ativo ({@see ComunicacaoVisualLiberado::pacoteAtivo}).
 * - O cliente é achado entre os clientes da PRÓPRIA empresa, pela mesma regra do "cobra o João"
 *   ({@see CobrancaPedidaPeloDono::contatosComONome}): nenhum ou mais de um = pergunta, sem cartão.
 * - Material, acabamento, medida e quantidade: {@see OrcamentoPelaConversa::resolver}. Dúvida = pergunta.
 * - O valor é o do OrcamentoCalculator ({@see OrcamentoPelaConversaAcao::preparar}); a resposta à Jana
 *   traz o mesmo texto do cartão. Nada é gravado aqui: o orçamento nasce só no sim do dono.
 * - Idempotente: o mesmo pedido (mesmo cliente, mesmos itens) enquanto o cartão está vivo não cria outro.
 * - Pedido do dono não entra no aprendizado do motor (`pedido_do_dono = true`, sem chance nem peso).
 */
class OrcamentoPedidoPeloDono implements OrcamentoNaConversa
{
    /** Dias em que um cartão igual ainda conta como "o mesmo pedido". */
    public const DIAS_VIVO = 7;

    public function disponivelPara(int $businessId, int $userId): bool
    {
        if ($businessId <= 0 || $userId <= 0) {
            return false;
        }

        return self::chaveLigada($businessId) && app(DonoDaEmpresa::class)->confere($businessId, $userId);
    }

    public static function chaveLigada(int $businessId): bool
    {
        // Sem chave por empresa desde 2026-12-17 (decisão [W]: "retire a chave e ligue para todos"). O pacote da Comunicação Visual segue valendo.
        return $businessId > 0;
    }

    public function montar(int $businessId, int $userId, array $pedido): array
    {
        if ($businessId <= 0 || $userId <= 0 || ! app(DonoDaEmpresa::class)->confere($businessId, $userId)) {
            return self::naoAtendida('Só o dono da empresa pode pedir orçamento pela conversa.');
        }
        if (! self::chaveLigada($businessId)) {
            return self::naoAtendida('O orçamento pela conversa não está ligado na sua empresa.');
        }
        if (! class_exists(ComunicacaoVisualLiberado::class) || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return self::naoAtendida('O módulo Comunicação Visual não está ativo na sua empresa: sem ele eu não monto orçamento de gráfica.');
        }

        return app(ContextoEmpresa::class)->comEmpresa($businessId, fn (): array => $this->montarNaEmpresa($businessId, $userId, $pedido));
    }

    /**
     * @param  array<string, mixed>  $pedido
     * @return array{resposta: string, atendida: bool, cartoes: list<int>}
     */
    private function montarNaEmpresa(int $businessId, int $userId, array $pedido): array
    {
        $nome = trim((string) ($pedido['cliente'] ?? ''));
        if ($nome === '') {
            return self::pergunta('Para quem é o orçamento? Diga o nome do cliente como está no cadastro.');
        }
        $palavras = CobrancaPedidaPeloDono::palavrasDoNome($nome);
        $clientes = $palavras === [] ? [] : app(CobrancaPedidaPeloDono::class)->contatosComONome($businessId, $palavras);
        if ($clientes === []) {
            return self::pergunta('Não achei o cliente "'.$nome.'" entre os seus clientes. Escreva o nome como está no cadastro.');
        }
        if (count($clientes) > 1) {
            $nomes = array_map(static fn (array $c): string => $c['nome'], array_slice($clientes, 0, 6));

            return self::pergunta('Achei '.count($clientes).' clientes com esse nome: '.implode(', ', $nomes).'. Para qual deles é o orçamento?');
        }
        $cliente = $clientes[0];

        $itens = array_values(array_filter((array) ($pedido['itens'] ?? []), 'is_array'));
        $r = app(OrcamentoPelaConversa::class)->resolver($businessId, $itens);
        if (! $r['ok']) {
            return self::pergunta($r['pergunta']);
        }

        // UC-JUNICA-39: com a calculadora ao lado ligada, a mudança é o formulário, não o cartão. A Jana guarda o
        // rascunho e a conversa abre a calculadora preenchida; o valor é o da tela e nada é gravado até o Salvar.
        // Pelo WhatsApp do dono não há tela ao lado: vale o cartão, que se aprova pelo código (UC-JUNICA-64).
        if (! PedidoPeloWhatsapp::ativo() && self::calculadoraAoLado($businessId)) {
            $rascunho = app(OrcamentoNovoDaJana::class)->guardar($businessId, $userId, (int) $cliente['id'], $r['itens'], 'Pedido na conversa');

            return [
                'resposta' => 'Preenchi o orçamento para '.$cliente['nome'].' na calculadora ao lado: '
                    .implode(', ', array_map(static fn (array $i): string => $i['quantidade'].'× '.$i['descricao'], $r['itens'])).'. '
                    .'Nada foi gravado: o valor é o que a calculadora mostra. Confira e toque em Salvar orçamento.',
                'atendida' => true,
                'cartoes'  => [],
                'abrir'    => ['tipo' => OrcamentoNovoDaJana::TIPO, 'id' => $rascunho],
            ];
        }

        $hoje = CarbonImmutable::now('America/Sao_Paulo');
        $chave = 'orcamento:'.substr(sha1($cliente['id'].'|'.json_encode($r['itens'])), 0, 24);
        $viva = $this->vivo($businessId, $chave, $hoje);
        if ($viva !== null) {
            PedidoPeloWhatsapp::registrar((int) $viva->id);

            return ['resposta' => sprintf('Este orçamento já está esperando o seu sim no cartão (tarefa #%d). Não criei outro.', $viva->id), 'atendida' => true, 'cartoes' => [(int) $viva->id]];
        }

        $tarefa = Tarefa::query()->create([
            'business_id'  => $businessId,
            'ciclo_data'   => $hoje->toDateString(),
            'objetivo'     => 'vendas',
            'acao_tipo'    => OrcamentoPelaConversaAcao::ACAO,
            'acao_chave'   => OrcamentoPelaConversaAcao::ACAO,
            'chave'        => $chave,
            'titulo'       => mb_substr('Orçamento para '.$cliente['nome'].': '.implode(', ', array_map(static fn (array $i): string => $i['quantidade'].'× '.$i['descricao'], $r['itens'])), 0, 255),
            'explicacao'   => [
                'origem'         => 'conversa',
                'pedido_do_dono' => true,
                'cliente'        => ['id' => (int) $cliente['id'], 'nome' => $cliente['nome']],
                'itens'          => $r['itens'],
                'vendedor_id'    => $userId,
                'conta'          => 'Orçamento pedido na conversa: não é aposta do motor (sem chance, fora do aprendizado). O valor é o do cálculo da Comunicação Visual.',
            ],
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

        $preparado = app(OrcamentoPelaConversaAcao::class)->preparar($businessId, $tarefa);
        if (($preparado['status'] ?? null) !== 'pronto') {
            $tarefa->update(['status' => Tarefa::EXPIRADA, 'decidida_em' => now(), 'motivo' => (string) ($preparado['motivo'] ?? '')]);

            return self::pergunta((string) ($preparado['motivo'] ?? 'Não deu para calcular o orçamento agora.'));
        }
        // O R$ do cartão é o total do Calculator (nunca da IA).
        $tarefa->update(['rs_em_jogo' => (float) $preparado['campos']['total']]);
        PedidoPeloWhatsapp::registrar((int) $tarefa->id);

        return [
            'resposta' => implode("\n", [
                sprintf('Montei o orçamento no cartão (tarefa #%d). Só gravo depois do seu sim no cartão:', $tarefa->id),
                (string) $preparado['mensagem'],
            ]),
            'atendida' => true,
            'cartoes'  => [(int) $tarefa->id],
        ];
    }

    /**
     * A calculadora preenchida abre ao lado da conversa em vez do cartão (UC-JUNICA-39), para toda empresa desde
     * 2026-12-17 (decisão [W]: sem chave). Sem a Jana, sem a tabela dos rascunhos ou na dúvida, o cartão de sempre.
     */
    public static function calculadoraAoLado(int $businessId): bool
    {
        try {
            return class_exists(PreencherAoLadoTool::class) && PreencherAoLadoTool::ligada($businessId)
                && Schema::hasTable('jana_rascunhos');
        } catch (\Throwable $e) {
            Log::warning('forja.motor.orcamento_conversa.ao_lado_falhou', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * O sim do dono no cartão grava na hora (ação interna, sem janela de desfazer): o executor confere
     * o recibo e o hash do que ele viu. Devolve o `execucao` (status e motivo) para a tela dizer.
     *
     * @return array<string, mixed>
     */
    public function gravarAposSim(int $businessId, Tarefa $tarefa, int $userId): array
    {
        return app(ContextoEmpresa::class)->comEmpresa($businessId, fn (): array => app(ExecutorDeAcoes::class)->executar($businessId, $tarefa, $userId));
    }

    /** Cartão vivo com a mesma chave: proposta, ou aprovado que ainda não gravou. */
    private function vivo(int $businessId, string $chave, CarbonImmutable $hoje): ?Tarefa
    {
        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('acao_tipo', OrcamentoPelaConversaAcao::ACAO)
            ->where('chave', $chave)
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

    /** @return array{resposta: string, atendida: bool, cartoes: list<int>} */
    private static function pergunta(string $texto): array
    {
        return ['resposta' => $texto, 'atendida' => true, 'cartoes' => []];
    }

    /** @return array{resposta: string, atendida: bool, cartoes: list<int>} */
    private static function naoAtendida(string $texto): array
    {
        return ['resposta' => $texto, 'atendida' => false, 'cartoes' => []];
    }
}
