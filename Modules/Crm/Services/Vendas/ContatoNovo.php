<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Illuminate\Support\Facades\DB;

/**
 * O que acontece quando um negócio nasce (US-CRM-103): rodízio entre os vendedores, tarefa de primeiro
 * retorno com prazo e regras automáticas. Tudo desligado = nada muda no que já existia.
 */
final class ContatoNovo
{
    public function __construct(
        private readonly RecursosDeVendas $recursos,
        private readonly AjustesDeVendas $ajustes,
        private readonly TarefasDoNegocio $tarefas,
        private readonly RegrasDeVendas $regras,
    ) {}

    /** @param bool $distribuir verdadeiro para contato que chegou sozinho (site, WhatsApp, planilha) */
    public function nasceu(int $businessId, int $dealId, bool $distribuir): void
    {
        $deal = DB::table('crm_deals')->where('business_id', $businessId)->where('id', $dealId)->first();
        if ($deal === null) {
            return;
        }
        $dono = (int) $deal->owner_user_id;
        if ($distribuir && $this->recursos->ligado($businessId, 'distribuir_contatos')) {
            $dono = $this->proximo($businessId, $deal) ?? $dono;
            if ($dono !== (int) $deal->owner_user_id) {
                DB::table('crm_deals')->where('id', $dealId)->update(['owner_user_id' => $dono]);
                HistoriaDoNegocio::anotar($businessId, $dealId, 'responsavel', 'Distribuído pelo rodízio', ['de' => (int) $deal->owner_user_id, 'para' => $dono]);
            }
        }
        if ($this->recursos->ligado($businessId, 'negocio_completo') || $this->recursos->ligado($businessId, 'distribuir_contatos')) {
            $this->tarefas->pelaRegra($businessId, $dealId, 'primeiro_retorno', 'retorno', 'Primeiro retorno', PrazoDeRetorno::calcular(now(), $this->ajustes->ler($businessId, 'retorno')), $dono);
        }
        $this->regras->aconteceu($businessId, $dealId, $dono, 'criado');
    }

    /** O próximo da vez, entre quem atende o ramo, a região e o porte do contato. Dois contatos ao mesmo tempo não caem no mesmo. */
    private function proximo(int $businessId, object $deal): ?int
    {
        return DB::transaction(function () use ($businessId, $deal) {
            DB::table('business')->where('id', $businessId)->lockForUpdate()->value('id');
            $a = $this->ajustes->ler($businessId, 'rodizio');
            $q = (array) json_decode((string) ($deal->qualificacao ?? ''), true);
            $contato = DB::table('contacts')->where('business_id', $businessId)->where('id', $deal->contact_id)->first(['city', 'state']);
            $limpo = fn ($s) => mb_strtolower(trim((string) $s));
            $serve = function (array $regra, array $valores) use ($limpo): bool {
                return $regra === [] || array_intersect(array_map($limpo, $regra), array_filter(array_map($limpo, $valores))) !== [];
            };
            $ativos = DB::table('users')->where('business_id', $businessId)->whereNull('deleted_at')->where('allow_login', 1)->where('status', 'active')->pluck('id')->map(fn ($i) => (int) $i)->all();
            $vivos = array_values(array_filter($a['quem'], fn ($p) => in_array((int) $p['user_id'], $ativos, true)));
            $servem = array_values(array_filter($vivos, fn ($p) => $serve($p['ramos'], [$q['ramo'] ?? '']) && $serve($p['regioes'], [$contato->state ?? '', $contato->city ?? '']) && $serve($p['portes'], [$q['porte'] ?? ''])));
            // Ninguém atende este perfil: vai para quem não tem restrição, ou para todos.
            $servem = $servem ?: (array_values(array_filter($vivos, fn ($p) => $p['ramos'] === [] && $p['regioes'] === [] && $p['portes'] === [])) ?: $vivos);
            if ($servem === []) {
                return null;
            }
            $ids = array_map(fn ($p) => (int) $p['user_id'], $servem);
            $ordem = array_map(fn ($p) => (int) $p['user_id'], $a['quem']);
            $onde = $a['ultimo'] === null ? -1 : (int) array_search((int) $a['ultimo'], $ordem, true);
            $escolhido = $ids[0];
            for ($i = 1; $i <= count($ordem); $i++) {
                $id = $ordem[($onde + $i) % count($ordem)];
                if (in_array($id, $ids, true)) {
                    $escolhido = $id;
                    break;
                }
            }
            $a['ultimo'] = $escolhido;
            DB::table('crm_vendas_ajustes')->where('business_id', $businessId)->where('chave', 'rodizio')->update(['valor' => json_encode($a, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);

            return $escolhido;
        });
    }
}
