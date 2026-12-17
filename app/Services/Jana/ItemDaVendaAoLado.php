<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Contracts\Jana\PreencheAoLado;
use App\Http\Controllers\Api\App\PedidosController;
use App\Services\FeatureFlagService;
use App\Services\Sells\TravaDaVenda;
use App\Transaction;
use App\User;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;

/**
 * A Jana propõe a quantidade de um item de uma venda (ou do orçamento dela), e a pessoa salva na edição da
 * venda ao lado da conversa (`/sells/{id}/edit`) · UC-JUNICA-34/35/36.
 *
 * Mesma regra da edição ({@see \App\Services\Sells\AcessoEdicaoVenda}): quem edita venda (pedido de venda
 * pede `so.update`), venda que a pessoa vê na lista de Pedidos, dentro do prazo de edição da empresa e sem
 * devolução. Venda com nota, pagamento ou acerto tem os valores travados ({@see TravaDaVenda}): a Jana
 * responde o motivo da trava.
 *
 * O total novo é do núcleo: o mesmo `calculateInvoiceTotal` e a mesma conta por diferença do Salvar da
 * edição (`SellPosController::totalDaEdicaoReact`). Ele vai no rascunho como o campo `total` (calculado, a
 * tela não preenche) para a tela mostrar o antes → depois; o Salvar confere de novo no servidor.
 * Item com unidade secundária, combo ou modificador fica de fora: a quantidade dele não é a da linha.
 * Não grava nada: devolve a proposta. Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class ItemDaVendaAoLado implements PreencheAoLado
{
    public const TIPO = 'venda';

    /** A chave do rascunho da Jana (`PreencherAoLadoTool::CHAVE`): desligada, a venda não procura rascunho. */
    public const CHAVE = 'useJanaRascunhoAoLado';

    private const ITEM = '/^item_(\d{1,3})_quantidade$/';

    public function __construct(
        private readonly PedidosController $pedidos,
        private readonly ProductUtil $productUtil,
        private readonly TransactionUtil $transactionUtil,
    ) {}

    public function tipo(): string
    {
        return self::TIPO;
    }

    public function campos(): string
    {
        return 'item_N_quantidade: quantidade nova do item N da venda (1 é o primeiro, na ordem da venda), como 3 ou 2,5';
    }

    /** O número da venda como está ("AS0045") ou só os dígitos ("45" casa com "0045"), se houver uma venda só. */
    public function achar(int $businessId, string $referencia): ?int
    {
        $ref = preg_replace('/^(?:venda|pedido|or[çc]amento)?\s*(?:n[ºo°.]*\s*)?#?\s*/iu', '', trim($referencia)) ?? '';
        if ($businessId <= 0 || $ref === '' || preg_match('/^[A-Za-z0-9\/-]{1,30}$/', $ref) !== 1) {
            return null;
        }
        $base = fn () => DB::table('transactions')->where('business_id', $businessId)->whereIn('type', ['sell', 'sales_order']);
        $exato = $base()->where('invoice_no', $ref)->limit(2)->pluck('id');
        if ($exato->count() === 1) {
            return (int) $exato->first();
        }
        if (preg_match('/^\d+$/', $ref) !== 1) {
            return null;
        }
        $semZeros = ltrim($ref, '0');
        $achados = $base()->where('invoice_no', 'like', '%'.$semZeros)->limit(50)->get(['id', 'invoice_no'])
            ->filter(fn ($v) => ltrim((string) $v->invoice_no, '0') === $semZeros)->values();

        return $achados->count() === 1 ? (int) $achados->first()->id : null;
    }

    public function propor(Authorizable $usuario, int $businessId, int $id, array $pedido): array
    {
        $naoAchei = ['ok' => false, 'erro' => 'Não encontrei essa venda para você mudar.'];
        if (! $usuario instanceof User || (int) $usuario->business_id !== $businessId || $businessId <= 0 || $id <= 0
            || ! $this->pedidos->podeVerVendas($usuario)
            || ! $this->pedidos->baseVisivel($usuario, null)->where('t.business_id', $businessId)->where('t.id', $id)->exists()) {
            return $naoAchei;
        }
        $venda = Transaction::where('business_id', $businessId)->whereIn('type', ['sell', 'sales_order'])->find($id);
        $tipo = $venda ? (string) $venda->getRawOriginal('type') : '';
        if ($venda === null || ! ($tipo === 'sales_order' ? $usuario->can('so.update') : ($usuario->can('direct_sell.update') || $usuario->can('so.update')))) {
            return $naoAchei;
        }
        $numero = trim((string) $venda->invoice_no) ?: (string) $id;
        $dias = DB::table('business')->where('id', $businessId)->value('transaction_edit_days');
        if (! $this->transactionUtil->canBeEdited($venda, $dias)) {
            return ['ok' => false, 'erro' => "A venda {$numero} passou do prazo de edição da empresa."];
        }
        if (Transaction::where('business_id', $businessId)->where('return_parent_id', $id)->exists()) {
            return ['ok' => false, 'erro' => "A venda {$numero} tem devolução e não pode mais ser alterada."];
        }
        $trava = app(TravaDaVenda::class)->estado($venda);
        if ($trava['itens_valores']) {
            return ['ok' => false, 'erro' => (string) ($trava['motivo'] ?? TravaDaVenda::MSG_PAGAMENTO)];
        }

        $pedidas = array_values(array_filter(array_keys($pedido), fn ($k) => preg_match(self::ITEM, (string) $k) === 1));
        if ($pedidas === []) {
            return ['ok' => false, 'erro' => 'Nesta venda a Jana preenche a quantidade de um item.'];
        }
        $linhas = DB::table('transaction_sell_lines as l')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'l.product_id')->where('p.business_id', $businessId))
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('l.transaction_id', $id)
            ->whereNull('l.parent_sell_line_id')
            ->orderBy('l.id')
            ->get(['l.id', 'l.quantity', 'l.unit_price_inc_tax', 'l.sub_unit_id', 'l.children_type', 'p.name', 'u.allow_decimal'])
            ->values();
        $comFilhas = DB::table('transaction_sell_lines')->where('transaction_id', $id)->whereNotNull('parent_sell_line_id')
            ->pluck('parent_sell_line_id')->map(fn ($v) => (int) $v)->all();

        $novas = $linhas->mapWithKeys(fn ($l) => [(int) $l->id => (float) $l->quantity])->all();
        $campos = [];
        foreach ($pedidas as $chave) {
            preg_match(self::ITEM, $chave, $m);
            $n = (int) $m[1];
            $linha = $linhas[$n - 1] ?? null;
            if ($n < 1 || $linha === null) {
                return ['ok' => false, 'erro' => "A venda {$numero} não tem o item {$n}: ela tem {$linhas->count()}."];
            }
            if ($linha->sub_unit_id !== null || in_array((int) $linha->id, $comFilhas, true) || (string) $linha->children_type !== '') {
                return ['ok' => false, 'erro' => "O item {$n} ({$linha->name}) tem unidade, combo ou adicional: mude a quantidade dele na tela."];
            }
            $para = self::quantidade($pedido[$chave], (bool) $linha->allow_decimal);
            if ($para === null) {
                return ['ok' => false, 'erro' => (bool) $linha->allow_decimal
                    ? "Diga a quantidade do item {$n} com um número maior que zero, como 3 ou 2,5."
                    : "Diga a quantidade do item {$n} com um número inteiro, como 3."];
            }
            $de = (float) $linha->quantity;
            $novas[(int) $linha->id] = $para;
            $campos[] = [
                'campo' => $chave,
                'linha' => (int) $linha->id,
                'rotulo' => "Item {$n} ({$linha->name}), quantidade",
                'de' => self::numero($de),
                'para' => self::numero($para),
                'de_rotulo' => self::rotulo($de),
                'para_rotulo' => self::rotulo($para),
            ];
        }

        $antes = round((float) $venda->final_total, 2);
        $depois = round($antes + $this->totalDasLinhas($venda, $linhas, $novas) - $this->totalDasLinhas($venda, $linhas, null), 2);
        $campos[0]['sem_volta'] = 'Depois de salvo, a quantidade não volta pelo Desfazer: para voltar, mude o item de novo na venda.';
        $campos[] = [
            'campo' => 'total',
            'calculado' => true,
            'rotulo' => 'Total da venda',
            'de' => number_format($antes, 2, '.', ''),
            'para' => number_format($depois, 2, '.', ''),
            'de_rotulo' => self::reais($antes),
            'para_rotulo' => self::reais($depois),
        ];

        return ['ok' => true, 'campos' => $campos];
    }

    /**
     * UC-JUNICA-36: o rascunho aberto desta pessoa para a venda, recalculado agora, para a edição ao lado mostrar
     * o antes → depois. `null` sem rascunho. Vencido quando a quantidade gravada já não é a que a Jana viu (ou a
     * venda travou): a tela não troca nada. O total é o de agora: se mudou desde a conversa, a tela já mostra o novo.
     *
     * @phpstan-impure
     *
     * @return array{id: int, itens: list<array{linha: int, rotulo: string, de: string, para: string}>, total: array{de: string, para: string}|null, vencido: bool, erro: string|null}|null
     */
    public function paraTela(Authorizable $usuario, int $businessId, int $id): ?array
    {
        if (! $usuario instanceof User) {
            return null;
        }
        $rascunho = $this->rascunhoAberto($businessId, (int) $usuario->id, $id);
        if ($rascunho === null) {
            return null;
        }
        $itens = array_values(array_filter($rascunho['campos'], fn ($c) => preg_match(self::ITEM, (string) ($c['campo'] ?? '')) === 1));
        $agora = $itens === []
            ? ['ok' => false, 'erro' => 'Nesta venda a Jana preenche a quantidade de um item.']
            : $this->propor($usuario, $businessId, $id, array_column($itens, 'para', 'campo'));
        $porCampo = $agora['ok'] ? array_column($agora['campos'], null, 'campo') : [];
        $vencido = ! $agora['ok'];
        foreach ($itens as $c) {
            // O contrato não declara `linha`; este módulo a põe em cada item (propor acima).
            /** @var array<string, mixed>|null $atual */
            $atual = $porCampo[$c['campo']] ?? null;
            if ($atual === null || (int) $atual['linha'] !== (int) ($c['linha'] ?? 0) || (string) $atual['de'] !== (string) ($c['de'] ?? '')) {
                $vencido = true;
            }
        }

        return [
            'id' => $rascunho['id'],
            'itens' => array_map(fn (array $c) => [
                'linha' => (int) ($c['linha'] ?? 0), 'rotulo' => (string) ($c['rotulo'] ?? ''),
                'de' => (string) ($c['de'] ?? ''), 'para' => (string) ($c['para'] ?? ''),
            ], $itens),
            'total' => $vencido ? null : ['de' => (string) $porCampo['total']['de'], 'para' => (string) $porCampo['total']['para']],
            'vencido' => $vencido,
            'erro' => $agora['ok'] ? null : (string) $agora['erro'],
        ];
    }

    /**
     * O rascunho aberto desta pessoa nesta venda, só com a chave ligada na empresa: desligada, nem consulta.
     *
     * @phpstan-impure
     *
     * @return array{id: int, campos: list<array<string, mixed>>, motivo: string|null}|null
     */
    public function rascunhoAberto(int $businessId, int $userId, int $id): ?array
    {
        if (! app(FeatureFlagService::class)->isOn(self::CHAVE, ['business_id' => $businessId])) {
            return null;
        }

        return app(RascunhosAoLado::class)->aberto($businessId, $userId, self::TIPO, $id);
    }

    /**
     * O total das linhas pelo `calculateInvoiceTotal` do núcleo, com o imposto e o desconto da venda. Com
     * `$novas` null, as quantidades gravadas. A diferença entre os dois é o que o Salvar soma ao total.
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $linhas
     * @param  array<int, float>|null  $novas  id da linha => quantidade
     */
    private function totalDasLinhas(Transaction $venda, $linhas, ?array $novas): float
    {
        $produtos = $linhas->map(fn ($l) => [
            'unit_price_inc_tax' => (float) $l->unit_price_inc_tax,
            'quantity' => $novas === null ? (float) $l->quantity : ($novas[(int) $l->id] ?? (float) $l->quantity),
        ])->all();
        $calc = $this->productUtil->calculateInvoiceTotal(
            $produtos,
            $venda->tax_id,
            ['discount_type' => $venda->discount_type ?: 'fixed', 'discount_amount' => (float) $venda->discount_amount],
            false,
        );

        return $calc ? (float) $calc['final_total'] : 0.0;
    }

    /** "3", "2,5", "0.75": maior que zero, até 4 casas; inteiro quando a unidade não aceita fração. */
    private static function quantidade(mixed $valor, bool $fracao): ?float
    {
        $t = is_scalar($valor) ? trim((string) $valor) : '';
        $padrao = $fracao ? '/^\d{1,6}(?:[.,]\d{1,4})?$/' : '/^\d{1,6}$/';
        if (preg_match($padrao, $t) !== 1) {
            return null;
        }
        $v = round((float) str_replace(',', '.', $t), 4);

        return $v > 0 ? $v : null;
    }

    private static function numero(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.');
    }

    private static function rotulo(float $v): string
    {
        return str_replace('.', ',', self::numero($v));
    }

    private static function reais(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
