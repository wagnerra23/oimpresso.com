<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

use App\Contracts\Ia\LimiteDeIa;
use App\User;
use Illuminate\Support\Facades\DB;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;
use Modules\OficinaAuto\Services\OficinaAutoAcesso;

/**
 * Quem cuida da plataforma liga as funções da oficina empresa por empresa (US-OFICINA-050). Antes de ligar, cada
 * função é conferida nos dados da empresa: a que prenderia OS em andamento, ou não tem o cadastro de que
 * precisa, fica desligada e diz o motivo. Recebe a empresa por parâmetro: não usa a da sessão.
 */
final class AntesDeLigar
{
    public function __construct(
        private readonly RecursosDaOficina $recursos,
        private readonly EntregaDaOs $entrega,
        private readonly FichaDaOs $ficha,
        private readonly OficinaAutoAcesso $acesso,
    ) {}

    /** Empresas com o pacote da oficina ou com alguma função ligada; com `$busca`, a que tiver esse número ou nome. @return list<array<string,mixed>> */
    public function empresas(?string $busca = null): array
    {
        $busca = trim((string) $busca);

        return DB::table('business')->where('is_active', 1)->orderBy('name')
            ->when($busca !== '', fn ($q) => $q->where(fn ($w) => $w->where('id', ctype_digit($busca) ? (int) $busca : 0)->orWhere('name', 'like', '%'.addcslashes($busca, '%_\\').'%'))->limit(10))
            ->pluck('id')->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $busca !== '' || $this->recursos->ligados($id) !== [] || $this->acesso->pacoteAtivo($id))
            ->map(fn (int $id) => $this->empresa($id))->values()->all();
    }

    /** @return array<string,mixed> */
    public function empresa(int $businessId): array
    {
        $motivos = $this->motivos($businessId);
        $ligados = $this->recursos->ligados($businessId);
        $ultima = $this->ficha->eventos($businessId, ['tipo' => 'funcoes_mudadas'])->last();

        return [
            'id' => $businessId,
            'nome' => (string) DB::table('business')->where('id', $businessId)->value('name'),
            'pacote' => $this->acesso->pacoteAtivo($businessId),
            'pessoas' => DB::table('users')->where('business_id', $businessId)->whereNull('deleted_at')->where('allow_login', 1)->where('status', 'active')->count(),
            'os_abertas' => DB::table('service_orders')->where('business_id', $businessId)->whereNull('deleted_at')->whereNotIn('status', ['entregue', 'cancelada'])->count(),
            'funcoes' => array_map(fn (string $chave, string $efeito) => ['chave' => $chave, 'efeito' => $efeito,
                'ligada' => in_array($chave, $ligados, true), 'motivo' => $motivos[$chave] ?? null],
                array_keys(RecursosDaOficina::RECURSOS), RecursosDaOficina::RECURSOS),
            'mudou_em' => $ultima?->created_at,
        ];
    }

    /** O que fica desligado e por quê. @return array<string,string> */
    public function motivos(int $businessId): array
    {
        $unidades = DB::table('business_locations')->where('business_id', $businessId)->where('is_active', 1)->whereNull('deleted_at')->count();
        $m = [];
        if ($unidades === 0) {
            $m = array_fill_keys(['venda', 'pecas', 'cobranca'], 'A empresa não tem local de estoque ativo.');
        }
        if ($unidades < 2) {
            $m['unidades'] = 'A empresa tem uma unidade só.';
        }
        $presas = $this->entregasPresas($businessId);
        if ($presas > 0) {
            $m['entrega'] = $presas === 1 ? 'Há 1 carro pronto com valor a receber: a entrega dele ficaria presa.' : "Há {$presas} carros prontos com valor a receber: a entrega deles ficaria presa.";
        }
        $semPreco = $this->deixariamDeVerPreco($businessId);
        if ($semPreco > 0) {
            $m['equipe'] = $semPreco === 1 ? '1 pessoa deixaria de ver preço: dê a ela a permissão de ver valores antes.' : "{$semPreco} pessoas deixariam de ver preço: dê a elas a permissão de ver valores antes.";
        }
        if (app(LimiteDeIa::class)->estado($businessId)['parada']) {
            $m['ia'] = 'A empresa está sem respostas de IA: falta o limite ou ele acabou.';
        }

        return $m;
    }

    /**
     * @param list<string> $ligar
     * @param list<string> $desligar
     */
    public function mudar(int $businessId, array $ligar, array $desligar): void
    {
        $antes = $this->recursos->ligados($businessId);
        $novas = array_values(array_diff($ligar, $antes, $desligar));
        foreach (array_intersect_key($novas === [] ? [] : $this->motivos($businessId), array_flip($novas)) as $chave => $motivo) {
            throw new RegraDaOficina("A função \"{$chave}\" fica desligada. {$motivo}");
        }
        $depois = array_values(array_diff([...$antes, ...$novas], $desligar));
        if (array_diff($depois, $antes) === [] && array_diff($antes, $depois) === []) {
            return;
        }
        DB::transaction(function () use ($businessId, $antes, $depois): void {
            $this->recursos->definir($businessId, $depois);
            $this->ficha->evento($businessId, 'funcoes_mudadas', ['antes' => $antes, 'depois' => $depois]);
        });
    }

    private function entregasPresas(int $businessId): int
    {
        return ServiceOrder::withoutGlobalScopes()->where('business_id', $businessId)->whereNull('deleted_at')->where('status', 'concluida') // SUPERADMIN: empresa escolhida na tela da plataforma
            ->get()->filter(fn (ServiceOrder $os) => $this->entrega->prenderia($os))->count();
    }

    /** `equipe` esconde preço de quem não tem `oficinaauto.valores.view`; quem administra a empresa vê sempre. */
    private function deixariamDeVerPreco(int $businessId): int
    {
        return User::query()->where('business_id', $businessId)->where('allow_login', 1)->where('status', 'active')->with(['roles.permissions', 'permissions'])->get()
            ->filter(function (User $u) use ($businessId): bool {
                if ($u->roles->contains('name', 'Admin#'.$businessId)) {
                    return false;
                }
                $tem = $u->getAllPermissions()->pluck('name');

                return $tem->contains(fn (string $p) => str_starts_with($p, 'oficinaauto.')) && ! $tem->contains(ValoresDaOs::PERMISSAO) && ! $tem->contains('superadmin');
            })->count();
    }
}
