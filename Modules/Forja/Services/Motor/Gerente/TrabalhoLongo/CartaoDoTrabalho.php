<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Carbon\CarbonImmutable;
use Modules\Forja\Entities\Motor\Peso;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ChanceComPrior;
use Modules\Forja\Services\Motor\PesosEntreEmpresas;
use Modules\Forja\Services\Motor\Regras;
use Modules\Forja\Services\Motor\RegrasDoDono;

/**
 * Candidata de uma fonte do motor → CARTÃO de proposta, quando o trabalho longo sugere a ação
 * (reativar o cliente parado, lembrar o título que vence, avisar o cliente da OS atrasada).
 *
 * Mesma conta e mesma explicação do ciclo ({@see \Modules\Forja\Services\Motor\CicloDoMotor}):
 * chance pelo peso da empresa com o prior entre empresas, nota, explicação da fonte. Diferenças,
 * as mesmas da cobrança pedida pelo dono ({@see \Modules\Forja\Services\Motor\CobrancaPedidaPeloDono}):
 * grupo tratado (foi o dono quem pediu o trabalho), `pedido_do_dono = true` (não entra no
 * aprendizado) e `trabalho_id` na explicação (o trabalho anda quando o dono decide).
 *
 * Travas: cartão vivo da mesma ação e chave (não cria outro), "não cobrar" nas ações de cobrança e
 * "já falei com ele" do dono. Nunca aprova e nunca envia.
 */
class CartaoDoTrabalho
{
    public function __construct(private readonly RegrasDoDono $regras) {}

    /**
     * @param  array<string, mixed>  $extra
     * @return array{status: string, tarefa: ?Tarefa}
     */
    public function daCandidata(int $businessId, Candidata $c, CarbonImmutable $hoje, array $extra): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório no cartão do trabalho.');
        }
        $hoje = $hoje->startOfDay();
        $viva = $this->viva($businessId, $c->acaoTipo, $c->chave, $hoje);
        if ($viva !== null) {
            return ['status' => (string) $viva->status, 'tarefa' => $viva];
        }
        $cliente = (int) ($c->explicacao['cliente_id'] ?? 0);
        if ($cliente > 0) {
            $silencio = $this->regras->silenciados($businessId, $hoje);
            if (in_array($c->acaoTipo, RegrasDoDono::ACOES_DE_COBRANCA, true) && isset($silencio['nao_cobrar'][$cliente])) {
                return ['status' => 'nao_cobrar', 'tarefa' => null];
            }
            if (isset($silencio['ja_falei'][$c->acaoTipo.'|'.$cliente])) {
                return ['status' => 'ja_falei', 'tarefa' => null];
            }
        }

        $cfg = (array) config('projectmgmt.motor', []);
        $peso = Peso::query()->where('business_id', $businessId)->where('acao_chave', $c->acaoChave)->first();
        $s = (int) ($peso?->sucessos ?? 0);
        $t = (int) ($peso?->tentativas ?? 0);
        $global = PesosEntreEmpresas::globais()[$c->acaoChave] ?? null;
        $kGlobal = (int) ($cfg['pesos_globais_peso'] ?? 4);
        $chance = ChanceComPrior::chance($s, $t, $global['sucessos'] ?? null, $global['tentativas'] ?? null, $kGlobal);
        $nota = Regras::pontuacao($c->rsEmJogo, $chance, $c->urgencia, $c->minutosDono, $c->risco);

        $explicacao = $c->explicacao + [
            'historico'      => ['sucessos' => $s, 'tentativas' => $t],
            'fonte_chance'   => ChanceComPrior::fonte($t, $global['sucessos'] ?? null, $global['tentativas'] ?? null, $kGlobal),
            'conta'          => sprintf('R$ %.2f × chance %.2f × urgência %.1f ÷ %d min × (1 − risco %.2f) = %.2f', $c->rsEmJogo, $chance, $c->urgencia, $c->minutosDono, $c->risco, $nota),
            'origem'         => 'trabalho_longo',
            'pedido_do_dono' => true,
        ];
        $explicacao = $extra + $explicacao;

        $tarefa = Tarefa::query()->create([
            'business_id'  => $businessId,
            'ciclo_data'   => $hoje->toDateString(),
            'objetivo'     => $c->objetivo,
            'acao_tipo'    => $c->acaoTipo,
            'acao_chave'   => $c->acaoChave,
            'chave'        => $c->chave,
            'titulo'       => $c->titulo,
            'explicacao'   => $explicacao,
            'rs_em_jogo'   => $c->rsEmJogo,
            'chance'       => $chance,
            'urgencia'     => $c->urgencia,
            'minutos_dono' => $c->minutosDono,
            'risco'        => $c->risco,
            'pontuacao'    => $nota,
            'grupo'        => Tarefa::GRUPO_TRATADO, // tratado só porque o dono pediu o trabalho (pedido_do_dono)
            'aviso'        => 'lista',
            'status'       => Tarefa::PROPOSTA,
        ]);

        return ['status' => 'criada', 'tarefa' => $tarefa];
    }

    /** Cartão vivo da mesma ação e chave, na mesma janela que o ciclo usa para não repetir. */
    private function viva(int $businessId, string $acao, string $chave, CarbonImmutable $hoje): ?Tarefa
    {
        $janela = (int) config('projectmgmt.motor.janela_resultado_dias', 14);
        $expira = (int) config('projectmgmt.motor.expira_dias', 7);

        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('acao_tipo', $acao)
            ->where('chave', $chave)
            ->where(function ($q) use ($hoje, $janela, $expira): void {
                $q->where(function ($q) use ($hoje, $janela): void {
                    $q->whereIn('status', [Tarefa::PROPOSTA, Tarefa::APROVADA])
                        ->whereDate('ciclo_data', '>', $hoje->subDays($janela)->toDateString());
                })->orWhere(function ($q) use ($hoje, $expira): void {
                    $q->where('status', Tarefa::PARQUEADA)
                        ->whereDate('ciclo_data', '>', $hoje->subDays($expira)->toDateString());
                });
            })
            ->orderByDesc('id')
            ->first();
    }
}
