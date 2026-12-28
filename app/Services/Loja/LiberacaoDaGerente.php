<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Services\Sells\AlcadaDaVenda;
use App\Transaction;
use App\User;
use App\Utils\TransactionUtil;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A gerente libera, no próprio aviso, a venda recusada pelo limite de desconto (UC-VLOJ-235 e 236). Vale com a chave
 * `desconto_do_item_no_limite`, que é quem faz o limite pegar o desconto do item.
 *
 *  - Libera quem poderia ter feito esta venda: mesma empresa, com acesso, vende nesta loja e com o limite dela cobrindo o
 *    desconto. Não existe "senha de gerente" à parte.
 *  - Libera SÓ esta venda: a marca junta cliente, loja, peças, quantidades, preços e descontos. Mudou um deles, pede de novo.
 *    Vale uma vez e por 10 minutos.
 *  - Só o limite de desconto. Total que não bate e perfil sem permissão continuam recusados.
 *
 * A senha não sai daqui: não vai para sessão, banco, log nem resposta. No log de tentativa errada também não vai o usuário
 * digitado, porque é comum digitar a senha no campo errado.
 */
final class LiberacaoDaGerente
{
    private const PEDIDO = 'liberacao_de_desconto';

    private const MINUTOS = 10;

    private const TENTATIVAS = 5;

    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly AlcadaDaVenda $alcada,
        private readonly TransactionUtil $util,
    ) {}

    public function ligada(int $businessId): bool
    {
        return $this->regras->ligada($businessId, 'desconto_do_item_no_limite');
    }

    /**
     * A venda foi recusada: já há liberação para ela? Sem liberação, guarda o pedido para a gerente e devolve o número dele.
     *
     * @param  array<string, mixed>  $input  a venda como a vendedora digitou (a mesma que a alçada mediu)
     * @return array{recusa: ?string, pedido: ?string, liberacao: ?int}
     */
    public function conferir(User $vendedora, int $businessId, array $input, string $recusa, Session $sessao): array
    {
        if (! $this->ligada($businessId) || ! AlcadaDaVenda::ehLimiteDeDesconto($recusa)) {
            return ['recusa' => $recusa, 'pedido' => null, 'liberacao' => null];
        }
        // Tirando o limite, a venda passa? A liberação não cobre outra recusa.
        $semTeto = clone $vendedora;
        $semTeto->max_sales_discount_percent = null;
        $outra = $this->alcada->recusa($semTeto, $businessId, $input);
        if ($outra !== null) {
            return ['recusa' => $outra, 'pedido' => null, 'liberacao' => null];
        }

        $marca = $this->marca($vendedora, $businessId, $input);
        $liberacao = DB::table('loja_liberacoes_de_desconto')->where('business_id', $businessId)->where('user_id', $vendedora->id)
            ->where('marca', $marca)->whereNull('transaction_id')->where('created_at', '>=', now()->subMinutes(self::MINUTOS))->orderByDesc('id')->first();
        if ($liberacao !== null) {
            return ['recusa' => null, 'pedido' => null, 'liberacao' => (int) $liberacao->id];
        }

        $pedido = bin2hex(random_bytes(8));
        $sessao->put(self::PEDIDO, ['id' => $pedido, 'marca' => $marca, 'business_id' => $businessId, 'quando' => now()->timestamp, 'venda' => $this->soODesconto($input)]);

        return ['recusa' => $recusa, 'pedido' => $pedido, 'liberacao' => null];
    }

    /**
     * A gerente digitou usuário e senha.
     *
     * @return array{ok: bool, mensagem: string, gerente: ?string}
     */
    public function liberar(User $vendedora, int $businessId, string $pedido, string $usuario, #[\SensitiveParameter] string $senha, Session $sessao): array
    {
        $nao = fn (string $m) => ['ok' => false, 'mensagem' => $m, 'gerente' => null];
        $p = $sessao->get(self::PEDIDO);
        if (! is_array($p) || ! hash_equals((string) $p['id'], $pedido) || (int) $p['business_id'] !== $businessId || $p['quando'] < now()->subMinutes(self::MINUTOS)->timestamp) {
            return $nao('Este pedido venceu. Salve a venda de novo para pedir a liberação.');
        }

        // Dois contadores: por quem está no caixa e por conta que está sendo tentada.
        $chaves = ['liberacao-desconto:v:'.$vendedora->id, 'liberacao-desconto:g:'.$businessId.':'.hash('sha256', mb_strtolower(trim($usuario)))];
        foreach ($chaves as $chave) {
            if (RateLimiter::tooManyAttempts($chave, self::TENTATIVAS)) {
                return $nao('Muitas tentativas. Espere '.max(1, (int) ceil(RateLimiter::availableIn($chave) / 60)).' min e tente de novo.');
            }
        }

        $gerente = User::query()->where('business_id', $businessId)->where('username', trim($usuario))->where('status', 'active')->where('allow_login', 1)->first();
        // Sem o usuário, confere contra um hash qualquer: o tempo de resposta não conta quem existe.
        $confere = Hash::check($senha, $gerente !== null ? (string) $gerente->password : '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');
        if ($gerente === null || ! $confere) {
            foreach ($chaves as $chave) {
                RateLimiter::hit($chave, self::MINUTOS * 60);
            }
            Log::warning('venda.liberacao.recusada', ['business_id' => $businessId, 'user_id' => $vendedora->id]);

            return $nao('Usuário ou senha não conferem.');
        }

        $venda = (array) $p['venda'];
        $lojas = $gerente->permitted_locations($businessId);
        if (! $gerente->canAny(['sell.create', 'direct_sell.access']) || ($lojas !== 'all' && ! in_array((int) ($venda['location_id'] ?? 0), array_map('intval', (array) $lojas), true))) {
            return $nao('Esta pessoa não vende nesta loja, então não pode liberar.');
        }
        $recusa = $this->alcada->recusa($gerente, $businessId, $venda, libera: true);
        if ($recusa !== null) {
            return $nao(AlcadaDaVenda::ehLimiteDeDesconto($recusa) ? 'O desconto passa também do limite de quem está liberando.' : $recusa);
        }

        foreach ($chaves as $chave) {
            RateLimiter::clear($chave);
        }
        DB::table('loja_liberacoes_de_desconto')->insert(['business_id' => $businessId, 'user_id' => $vendedora->id, 'gerente_id' => $gerente->id, 'marca' => (string) $p['marca'],
            'limite' => (float) $vendedora->max_sales_discount_percent, 'created_at' => now(), 'updated_at' => now()]);
        $sessao->forget(self::PEDIDO);

        return ['ok' => true, 'mensagem' => 'Liberado.', 'gerente' => $this->nome($gerente)];
    }

    /** Dentro da transação da venda: a liberação fica presa a ela e não serve para outra. */
    public function gastar(Transaction $venda, int $liberacaoId): void
    {
        $gastou = DB::table('loja_liberacoes_de_desconto')->where('id', $liberacaoId)->where('business_id', $venda->business_id)->whereNull('transaction_id')
            ->update(['transaction_id' => $venda->id, 'updated_at' => now()]);
        if ($gastou !== 1) {
            throw new LiberacaoUsadaException('Esta liberação de desconto já foi usada em outra venda. Peça de novo.');
        }
        $gerente = User::query()->where('business_id', $venda->business_id)->whereKey(DB::table('loja_liberacoes_de_desconto')->where('id', $liberacaoId)->value('gerente_id'))->first();
        $this->util->activityLog($venda, 'Desconto liberado por '.($gerente !== null ? $this->nome($gerente) : 'gerente'), null, [], false);
    }

    /** @param array<string, mixed> $input */
    private function marca(User $vendedora, int $businessId, array $input): string
    {
        $venda = $this->soODesconto($input);
        // A ordem das peças na tela não muda a venda.
        usort($venda['products'], fn (array $a, array $b) => strcmp((string) json_encode($a), (string) json_encode($b)));

        return hash('sha256', (string) json_encode([$businessId, $vendedora->id, $venda]));
    }

    /**
     * Só o que entra na conta do desconto, em número. É também o que fica na sessão: nada da cliente além do id.
     *
     * @param  array<string, mixed>  $input
     * @return array{products: list<array<string, mixed>>, ...}
     */
    private function soODesconto(array $input): array
    {
        $n = fn (mixed $v) => round((float) $this->util->num_uf($v ?? 0), 4); // @phpstan-ignore argument.type
        $numeros = ['quantity', 'unit_price', 'unit_price_inc_tax', 'line_discount_amount', 'item_tax'];
        $itens = [];
        foreach (array_filter((array) ($input['products'] ?? []), 'is_array') as $item) {
            $linha = array_intersect_key($item, array_flip(['variation_id', 'line_discount_type', 'discount_id', 'sub_unit_id', 'product_unit_id', 'base_unit_multiplier']));
            foreach ($numeros as $campo) {
                if (array_key_exists($campo, $item)) {
                    $linha[$campo] = $n($item[$campo]);
                }
            }
            if (array_key_exists('discount', $item)) {
                $linha['discount'] = 1; // a alçada só olha se o campo veio
            }
            ksort($linha);
            $itens[] = $linha;
        }
        $venda = array_intersect_key($input, array_flip(['location_id', 'contact_id', 'discount_type', 'origem_tela', 'price_group', 'default_price_group']));
        // Material por medida tem preço próprio: só importa quais linhas são.
        $venda['producao_linhas'] = array_map(fn ($l) => ! empty($l), array_values((array) ($input['producao_linhas'] ?? [])));
        foreach (['discount_amount', 'rp_redeemed_amount', 'final_total'] as $campo) {
            if (array_key_exists($campo, $input)) {
                $venda[$campo] = $n($input[$campo]);
            }
        }
        ksort($venda);

        return $venda + ['products' => $itens];
    }

    private function nome(User $u): string
    {
        return trim($u->first_name.' '.$u->last_name) ?: (string) $u->username;
    }
}
