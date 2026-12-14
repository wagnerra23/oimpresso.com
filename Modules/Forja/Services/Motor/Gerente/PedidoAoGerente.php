<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhosLongos;

/**
 * O pedido ao gerente que chega pela conversa ("me lembra sexta...", "todo dia 5 me mostra...",
 * "avisa se a lona baixar de 10 rolos", "cobra todos os vencidos acima de 30 dias").
 *
 * - Lido por regra ({@see InterpretadorDePedidos}); a frase é dado, nunca comando.
 * - Só cria quando o canal permite (`$podeCriar`: a tela e a Jana sim, o MCP de leitura não) e
 *   quando quem pede é o DONO ({@see DonoDaEmpresa::confere}: papel Admin#empresa, ativo, com
 *   login). Superadmin olhando a empresa não cria nada em nome do dono.
 * - Devolve a resposta no formato das intenções da {@see \Modules\Forja\Services\Motor\ConversaComDono}:
 *   texto e fontes (`trabalho`, `rotina` e os cartões montados, que viram botão "ver o cartão").
 * - Nada aqui envia: a cobrança em lote só MONTA cartões que o dono aprova.
 */
class PedidoAoGerente
{
    public const INTENCOES = ['tarefa', 'lembrete', 'rotina', 'vigia', 'trabalho_longo'];

    public function __construct(
        private readonly TrabalhosDoGerente $trabalhos,
        private readonly RotinasDoDono $rotinas,
        private readonly DonoDaEmpresa $dono,
    ) {}

    /**
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    public function atender(int $businessId, string $pergunta, ?int $userId, bool $podeCriar, ?CarbonImmutable $agora = null): array
    {
        $agora ??= CarbonImmutable::now();
        if (! $podeCriar) {
            return ['Por aqui eu só leio o motor. Peça lembretes, rotinas, vigias e tarefas ao gerente em "Pergunte ao motor", na tela do motor, ou pela Jana.', []];
        }
        if ($userId === null || ! $this->dono->confere($businessId, $userId)) {
            return ['Só o dono da empresa pede lembretes, rotinas, vigias e tarefas ao gerente.', []];
        }
        if (! (bool) config('projectmgmt.motor.gerente_ligado', true)) {
            return ['O gerente está desligado nesta instalação: não crio lembretes, rotinas, vigias nem tarefas agora.', []];
        }
        $leitura = InterpretadorDePedidos::ler($pergunta, $agora);
        if ($leitura === null) {
            return ['Não entendi o pedido. Exemplos: "me lembra sexta de ligar pro fornecedor", "todo dia 5 me mostra quem está devendo", "avisa se a lona baixar de 10 rolos".', []];
        }

        if ($leitura['tipo'] === 'tarefa') {
            return $this->tarefa($businessId, $userId, $pergunta, (int) ($leitura['dias_minimos'] ?? 0), $agora);
        }
        if ($leitura['tipo'] === 'trabalho_longo') {
            return $this->trabalhoLongo($businessId, $userId, $pergunta, $leitura, $agora);
        }

        $r = $this->rotinas->criar($businessId, $userId, $pergunta, $leitura, $agora);

        return [$r['resposta'], $r['rotina'] !== null ? [['tipo' => 'rotina', 'id' => (int) $r['rotina']->id]] : []];
    }

    /** @return array{0: string, 1: list<array{tipo: string, id: int|string}>} */
    private function tarefa(int $businessId, int $userId, string $pergunta, int $dias, CarbonImmutable $agora): array
    {
        $r = $this->trabalhos->criarCobrancaDeVencidos($businessId, $userId, $pergunta, $dias, $agora);
        $t = $r['trabalho'];
        $fontes = [['tipo' => 'trabalho', 'id' => (int) $t->id]];
        $cartoes = [];
        foreach ((array) $t->passos as $p) {
            if (($p['chave'] ?? '') === 'aprovar') {
                $cartoes = array_map('intval', (array) ($p['cartoes'] ?? []));
            }
        }
        $propostas = $cartoes === [] ? [] : Tarefa::query()->where('business_id', $businessId)->whereIn('id', $cartoes)
            ->where('status', Tarefa::PROPOSTA)->orderByDesc('rs_em_jogo')->limit(4)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        foreach ($propostas as $id) {
            $fontes[] = ['tipo' => 'tarefa', 'id' => $id];
        }

        if ($r['status'] === 'ja_existe') {
            return ['Já estou nessa tarefa: '.$t->titulo.'. Próximo passo: '.self::semPonto($t->proxima_acao).'.', $fontes];
        }
        if ($t->estado === Trabalho::FEITO) {
            return ['Olhei os vencidos. '.(string) $t->resultado, $fontes];
        }
        $montados = '';
        foreach ((array) $t->passos as $p) {
            if (($p['chave'] ?? '') === 'montar' && ($p['resultado'] ?? null) !== null) {
                $montados = ' '.(string) $p['resultado'];
            }
        }

        return ['Combinado. Tarefa “'.$t->titulo.'”:'.$montados.' Agora é com você: '.mb_strtolower(self::semPonto($t->proxima_acao)).'. Nada sai para o cliente sem a sua aprovação; depois eu acompanho os pagamentos.', $fontes];
    }

    /**
     * Trabalho longo (onda C, US-FORJA-017): cria a tarefa, que roda num job na fila, e responde numa
     * linha o que o gerente vai fazer primeiro. O resultado fica no cartão da tarefa.
     *
     * @param  array<string, mixed>  $leitura
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    private function trabalhoLongo(int $businessId, int $userId, string $pergunta, array $leitura, CarbonImmutable $agora): array
    {
        $r = app(TrabalhosLongos::class)->criar($businessId, $userId, $pergunta, $leitura, $agora);
        $t = $r['trabalho'];
        $fontes = $t !== null ? [['tipo' => 'trabalho', 'id' => (int) $t->id]] : [];

        return match ($r['status']) {
            'criado'    => ['Combinado: primeiro vou '.self::semPonto($r['primeiro']).'. O resultado fica no cartão da tarefa “'.$t?->titulo.'”; só te chamo se houver algo para você decidir.', $fontes],
            'ja_existe' => ['Já estou nesse trabalho: “'.$t?->titulo.'”. '.self::semPonto((string) $t?->proxima_acao).'.', $fontes],
            'limite'    => ['Já tenho '.max(1, (int) config('projectmgmt.motor.trabalho_longo_max_abertos', 3)).' trabalhos longos abertos. Espere um terminar, ou cancele um na página Tarefas, e peça de novo.', []],
            'sem_ia'    => ['Esse levantamento eu só faria com a IA, que está desligada aqui. Sei fazer sozinho: clientes que pararam de comprar, compras por fornecedor, o que cobrar esta semana e as OS atrasadas.', []],
            default     => ['Só o dono da empresa pede trabalhos ao gerente.', []],
        };
    }

    private static function semPonto(string $t): string
    {
        return rtrim($t, '. ');
    }
}
