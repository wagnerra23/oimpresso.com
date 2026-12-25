<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

/**
 * Regras automáticas (US-CRM-108): quando o negócio muda, criar uma tarefa para o responsável ou um aviso
 * para quem gerencia. Nada sai para o cliente. A mesma regra não repete enquanto a tarefa dela está aberta.
 */
final class RegrasDeVendas
{
    public const QUANDO = ['criado' => 'O negócio é criado', 'etapa' => 'O negócio chega à etapa', 'perdido' => 'O negócio é perdido', 'ganho' => 'O negócio é ganho',
        'proposta_aberta' => 'O cliente abre a proposta', 'proposta_aceita' => 'O cliente aceita a proposta', 'proposta_recusada' => 'O cliente recusa a proposta'];

    public const FAZER = ['tarefa' => 'Criar tarefa para o responsável', 'aviso' => 'Avisar o gerente da equipe'];

    public function __construct(
        private readonly RecursosDeVendas $recursos,
        private readonly AjustesDeVendas $ajustes,
        private readonly TarefasDoNegocio $tarefas,
    ) {}

    public function aconteceu(int $businessId, int $dealId, int $donoId, string $quando, ?string $etapa = null): void
    {
        if (! $this->recursos->ligado($businessId, 'regras_automaticas')) {
            return;
        }
        foreach ($this->ajustes->ler($businessId, 'regras')['regras'] as $r) {
            if ($r['quando'] !== $quando || ($quando === 'etapa' && $r['etapa'] !== $etapa)) {
                continue;
            }
            $para = $r['fazer'] === 'aviso' ? $this->gerente($businessId, $donoId) : $donoId;
            $this->tarefas->pelaRegra($businessId, $dealId, substr(sha1(json_encode($r)), 0, 20), $r['fazer'] === 'aviso' ? 'aviso' : 'retorno', $r['titulo'], now()->addDays((int) $r['dias']), $para);
        }
    }

    private function gerente(int $businessId, int $donoId): int
    {
        foreach ($this->ajustes->ler($businessId, 'equipes')['equipes'] as $e) {
            if (in_array($donoId, array_map('intval', $e['membros']), true)) {
                return (int) $e['gerente_id'];
            }
        }

        return $donoId;
    }
}
