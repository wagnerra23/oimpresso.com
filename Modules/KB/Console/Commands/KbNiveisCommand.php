<?php

declare(strict_types=1);

namespace Modules\KB\Console\Commands;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\KB\Entities\KbNode;
use Modules\KB\Services\AcessoDaKb;

/**
 * kb:niveis — quantos documentos cada pessoa lê hoje e quantos lerá com os níveis de acesso ligados.
 *
 * Sem `--apply` só mostra. `--ligar` ou `--desligar` com `--apply` muda a função da empresa. `--business` é obrigatório (ADR 0093: não há sessão no terminal).
 */
class KbNiveisCommand extends Command
{
    protected $signature = 'kb:niveis
        {--business= : empresa (obrigatório)}
        {--ligar : liga os níveis de acesso na empresa}
        {--desligar : volta ao acesso de antes}
        {--apply : grava (sem ela, só mostra)}';

    protected $description = 'Mostra o que cada pessoa lê na /kb hoje e com os níveis de acesso; liga ou desliga com --apply.';

    public function handle(AcessoDaKb $acesso, FuncoesDaEmpresa $funcoes, ModuleUtil $modulos): int
    {
        $businessId = (int) $this->option('business');
        if ($businessId <= 0) {
            $this->error('Informe --business=N.');

            return self::FAILURE;
        }
        if ($this->option('ligar') && $this->option('desligar')) {
            $this->error('Escolha --ligar ou --desligar.');

            return self::FAILURE;
        }

        $this->info("kb:niveis · empresa {$businessId} · níveis ".($acesso->ligado($businessId) ? 'LIGADOS' : 'desligados'));

        $categorias = DB::table('kb_categories')->where('business_id', $businessId)->orderBy('sort_order')->pluck('label', 'id')->all() + ['' => 'Sem categoria'];
        $linhas = [];
        $pessoas = User::query()->where('business_id', $businessId)->where('user_type', 'user')->where('allow_login', 1)->where('status', 'active')->orderBy('id')->get();
        foreach ($pessoas as $pessoa) {
            $hoje = $acesso->podeLer($pessoa, $businessId) ? $this->contar($businessId, $pessoa, false) : [];
            $depois = $acesso->leitor($pessoa) ? $this->contar($businessId, $pessoa, true) : [];
            $linhas[] = ["{$pessoa->id} {$pessoa->username}", 'TOTAL', array_sum($hoje), array_sum($depois)];
            foreach ($categorias as $id => $nome) {
                if (($hoje[$id] ?? 0) + ($depois[$id] ?? 0) > 0) {
                    $linhas[] = ['', $nome, $hoje[$id] ?? 0, $depois[$id] ?? 0];
                }
            }
        }
        // O atendimento consulta os artigos da empresa sem pessoa na conversa (robô, página de ajuda).
        $linhas[] = ['Atendimento', 'Artigos', array_sum($this->contar($businessId, null, false, true)), array_sum($this->contar($businessId, null, true, true))];

        $this->table(['Pessoa', 'Categoria', 'Lê hoje', 'Lê com os níveis'], $linhas);

        if ($this->option('ligar') || $this->option('desligar')) {
            $ligar = (bool) $this->option('ligar');
            // Fora do pacote o item não aparece no menu. Desligar não depende do pacote.
            if ($ligar && ! $modulos->hasThePermissionInSubscription($businessId, 'kb_module', 'superadmin_package')) {
                $this->error("A empresa {$businessId} não tem a Base de Conhecimento (kb_module) no pacote. Inclua no Superadmin antes de ligar. Nada foi gravado.");

                return self::FAILURE;
            }
            if (! $this->option('apply')) {
                $this->comment('Nada foi gravado. Rode com --apply para '.($ligar ? 'ligar.' : 'desligar.'));

                return self::SUCCESS;
            }
            $funcoes->definir($businessId, AcessoDaKb::AREA, AcessoDaKb::FUNCAO, $ligar);
            $this->info('Níveis de acesso '.($ligar ? 'ligados' : 'desligados')." na empresa {$businessId}.");
        }

        return self::SUCCESS;
    }

    /** @return array<int|string, int> categoria => documentos */
    private function contar(int $businessId, ?User $pessoa, bool $comNiveis, bool $soArtigos = false): array
    {
        // SUPERADMIN: comando sem sessão, empresa explícita na consulta.
        return KbNode::query()->withoutGlobalScopes()->where('kb_nodes.business_id', $businessId)->active()
            ->when($soArtigos, fn ($q) => $q->where('type', 'article')->where('status', 'ok')->whereNull('source_doc_id'))
            ->acessivelPara($pessoa, $comNiveis)
            ->selectRaw('category_id, count(*) as n')->groupBy('category_id')->toBase()->get()
            ->mapWithKeys(fn ($l) => [(string) $l->category_id => (int) $l->n])->all();
    }
}
