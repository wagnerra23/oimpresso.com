<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Tools\Compra;

use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\PlanoDeEstoque;
use App\Services\Suprimentos\PrevisaoDeVenda;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Support\FiliaisDoUsuario;
use App\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Jana\Contracts\DeclaraPermissao;
use Stringable;

/**
 * "O que está acabando?" respondido na conversa (US-ESTOQUE-012, UC-SUPRI-44): só lê, com as mesmas contas de /suprimentos.
 *
 * Acaba primeiro o que dura menos no ritmo de saída; o que não tem ritmo medido entra quando está abaixo do mínimo. Existe
 * só na empresa que ligou o plano de compra, para quem vê compras, e só com as filiais da pessoa. Sem valor em dinheiro.
 * Tier 0: `businessId` e `userId` vêm da conversa, nunca do pedido.
 */
class EstoqueAcabandoTool implements Tool, DeclaraPermissao
{
    private const QUANTOS = 10;

    public function __construct(private readonly int $businessId, private readonly int $userId) {}

    public static function ligada(int $businessId): bool
    {
        return app(RegrasDeSuprimentos::class)->ligada($businessId, 'plano_de_compra_e_producao');
    }

    public function description(): Stringable|string
    {
        return 'Diz quais produtos estão acabando, por filial: o saldo, até quando dura no ritmo de saída, quanto já está a chegar '
            .'e quanto falta. Use quando a pessoa perguntar o que está acabando, o que falta no estoque ou o que precisa comprar. '
            .'Só lê: nada é comprado.';
    }

    public function handle(Request $request): Stringable|string
    {
        return json_encode($this->responder(is_numeric($request['dias'] ?? null) ? (int) $request['dias'] : 15), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    public function responder(int $dias): array
    {
        $usuario = User::query()->where('business_id', $this->businessId)->find($this->userId);
        if (! $usuario?->can($this->permission()) || ! self::ligada($this->businessId)) {
            return ['ok' => false, 'erro' => 'Você não vê o estoque desta empresa por aqui.'];
        }
        $dias = max(1, min(90, $dias));
        $filiais = FiliaisDoUsuario::lista($this->businessId, $usuario);
        $ritmo = app(PrevisaoDeVenda::class)->calcular($this->businessId, $filiais);
        $lista = app(PlanoDeEstoque::class)->calcular($this->businessId, $filiais)->map(function ($x, $k) use ($ritmo) {
            $porDia = ($ritmo[$k]->semana ?? 0) / 7;
            $x->dura = $porDia > 0 ? (int) floor(max(0, $x->previsto) / $porDia) : null;

            return $x;
        })->filter(fn ($x) => $x->falta > 0 || ($x->dura !== null && $x->dura <= $dias))->sortBy(fn ($x) => $x->dura ?? ($x->previsto <= 0 ? 0 : $dias));
        $nomes = Listas::nomes($this->businessId, $lista->take(self::QUANTOS)->pluck('variation_id')->all());
        $locais = DB::table('business_locations')->where('business_id', $this->businessId)->pluck('name', 'id');

        return ['ok' => true, 'dias' => $dias, 'total' => $lista->count(), 'produtos' => $lista->take(self::QUANTOS)->filter(fn ($x) => isset($nomes[$x->variation_id]))->map(fn ($x) => [
            'produto' => $nomes[$x->variation_id], 'filial' => $locais[$x->location_id] ?? '', 'saldo' => $x->saldo, 'a_chegar' => $x->chega, 'prometido' => $x->prometido,
            'dura_ate' => $x->dura === null ? null : now()->addDays($x->dura)->format('d/m/Y'), 'falta' => $x->falta, 'como_repor' => $x->fabricar ? 'fabricar' : 'comprar',
        ] + ($x->bloqueada > 0 ? ['bloqueado_sem_poder_sair' => $x->bloqueada] : []))->values()->all(), 'onde_ver' => '/suprimentos/planejamento/plano'];
    }

    /** O dado é o do estoque visto em Compras. */
    public function permission(): string
    {
        return 'purchase.view';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['dias' => $schema->integer()->description('Prazo em dias que a pessoa falou (ex.: "nesta semana" → 7). Vazio = 15.')->nullable()];
    }
}
