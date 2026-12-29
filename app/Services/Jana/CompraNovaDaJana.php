<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Product;
use App\User;
use Illuminate\Support\Facades\DB;

/**
 * A compra nova que a Jana preencheu pela conversa, aberta na tela de compra (`/purchases/create`) para a pessoa
 * conferir e salvar (UC-JUNICA-36: estoque). É a decisão "Comprar 2 rolos de lona" do protótipo
 * (`prototipo-ui/cowork/Wagner/jana-unica-page.jsx`, Compras › Pedidos). A mudança é o formulário: a tela é a de
 * sempre e o Salvar é o mesmo `POST /purchases`.
 *
 * O rascunho fica em `jana_rascunhos` (tipo {@see self::TIPO}, `registro_id` 0: a compra ainda não existe), com UM
 * campo `compra`: o fornecedor e os itens (produto e quantidade). Nenhum valor vem do rascunho: o custo entra pelo
 * mesmo caminho da busca de produtos da tela (UC-PURCRE-09), e o total é o que a tela calcula (regra mestre de valor
 * e estoque). O estoque só muda no Salvar, pela situação que a pessoa escolher na tela.
 *
 * Só a empresa e a pessoa do rascunho (Tier 0, ADR 0093): fornecedor e produto são relidos na empresa com a regra da
 * tela (produto ativo e com controle de estoque, como `getProducts`); o que saiu do cadastro não entra.
 */
final class CompraNovaDaJana
{
    public const TIPO = 'compra_nova';

    /**
     * Guarda a compra que a Jana preencheu, substituindo o rascunho aberto anterior desta pessoa. Só ids e quantidades.
     * Devolve o id, que abre a tela em `/purchases/create?rascunho={id}`.
     *
     * @param  list<array<string, mixed>>  $itens  produto (`product_id`) e quantidade (`quantidade`)
     */
    public function guardar(int $businessId, int $userId, ?int $fornecedorId, array $itens, ?string $motivo): int
    {
        return app(RascunhosAoLado::class)->guardar($businessId, $userId, self::TIPO, 0, self::campos($fornecedorId, $itens), $motivo);
    }

    /**
     * O rascunho de pedido que o motor abre com o sim do dono no cartão de reposição (`repor_estoque`, etapa 5 da tela
     * única, chave `janaSimPedidoCompra`): um por fornecedor, `registro_id` = a tarefa, sem fechar os outros abertos
     * (cada fornecedor é um pedido) nem o da conversa (`registro_id` 0). Só ids e quantidades, como {@see guardar()}.
     *
     * @param  list<array<string, mixed>>  $itens  produto (`product_id`) e quantidade (`quantidade`)
     */
    public function guardarDoMotor(int $businessId, int $userId, int $tarefaId, ?int $fornecedorId, array $itens, string $marca): int
    {
        return (int) DB::table('jana_rascunhos')->insertGetId([
            'business_id' => $businessId, 'user_id' => $userId, 'tipo' => self::TIPO, 'registro_id' => $tarefaId,
            'campos' => json_encode(self::campos($fornecedorId, $itens), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'motivo' => mb_substr($marca, 0, 280), 'estado' => 'aberto', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return list<int> os rascunhos que o motor já abriu com esta marca nesta empresa, em qualquer estado */
    public function doMotor(int $businessId, string $marca): array
    {
        return DB::table('jana_rascunhos')->where('business_id', $businessId)->where('tipo', self::TIPO)
            ->where('motivo', mb_substr($marca, 0, 280))->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> produtos que já estão num rascunho de pedido do motor ainda aberto nesta empresa */
    public function produtosEmRascunhoDoMotor(int $businessId): array
    {
        $ids = [];
        foreach (DB::table('jana_rascunhos')->where('business_id', $businessId)->where('tipo', self::TIPO)
            ->where('registro_id', '>', 0)->where('estado', 'aberto')->pluck('campos') as $campos) {
            $compra = collect((array) json_decode((string) $campos, true))->firstWhere('campo', 'compra') ?? [];
            foreach ((array) ($compra['itens'] ?? []) as $i) {
                $ids[] = (int) ($i['product_id'] ?? 0);
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<array<string, mixed>>  $itens
     * @return list<array<string, mixed>>
     */
    private static function campos(?int $fornecedorId, array $itens): array
    {
        $soIds = array_values(array_map(fn (array $i): array => [
            'product_id' => (int) ($i['product_id'] ?? 0),
            'quantidade' => round(max(0.0, (float) ($i['quantidade'] ?? 0)), 4),
        ], array_filter($itens, 'is_array')));

        return [['campo' => 'compra', 'fornecedor_id' => (int) ($fornecedorId ?? 0), 'itens' => $soIds]];
    }

    /**
     * O rascunho aberto desta pessoa, no formato que a tela preenche, ou `null` se o id não é o rascunho aberto dela
     * nesta empresa. Item com produto fora da regra da tela ou sem quantidade fica de fora.
     *
     * @phpstan-impure
     *
     * @return array{id: int, motivo: string|null, fornecedor: array{id: int, nome: string}|null, itens: list<array{product_id: int, label: string, quantidade: float}>}|null
     */
    public function paraTela(int $businessId, int $userId, int $rascunhoId): ?array
    {
        if ($businessId <= 0 || $userId <= 0 || $rascunhoId <= 0) {
            return null;
        }
        // O da conversa (`registro_id` 0, um aberto por pessoa) ou um do motor (`registro_id` = a tarefa): pelo id,
        // sempre desta pessoa, desta empresa e ainda aberto.
        $registro = DB::table('jana_rascunhos')->where('id', $rascunhoId)->where('business_id', $businessId)
            ->where('user_id', $userId)->where('tipo', self::TIPO)->where('estado', 'aberto')->value('registro_id');
        $r = $registro === null ? null : app(RascunhosAoLado::class)->abertoPorId($businessId, $userId, $rascunhoId, self::TIPO, (int) $registro);
        if ($r === null) {
            return null;
        }
        $compra = collect($r['campos'])->firstWhere('campo', 'compra') ?? [];
        $pedidos = array_values(array_filter((array) ($compra['itens'] ?? []), fn ($i) => is_array($i) && (float) ($i['quantidade'] ?? 0) > 0));
        $nomes = Product::where('business_id', $businessId)
            ->active()
            ->where('enable_stock', 1)
            ->whereIn('id', array_map(fn (array $i) => (int) ($i['product_id'] ?? 0), $pedidos))
            ->pluck('name', 'id')
            ->all();

        $itens = [];
        foreach ($pedidos as $i) {
            $id = (int) ($i['product_id'] ?? 0);
            if (isset($nomes[$id])) {
                $itens[] = ['product_id' => $id, 'label' => (string) $nomes[$id], 'quantidade' => round((float) $i['quantidade'], 4)];
            }
        }

        return [
            'id' => $r['id'],
            'motivo' => $r['motivo'],
            'fornecedor' => $this->fornecedor($businessId, (int) ($compra['fornecedor_id'] ?? 0)),
            'itens' => $itens,
        ];
    }

    /**
     * O pedido de compra que a pessoa fez na conversa ("compra 2 rolos de lona da Lonas do Sul"): acha o fornecedor e
     * os produtos pelo nome, na empresa e com a regra da tela, e guarda o rascunho. Nome que não acha ou que acha
     * mais de um volta como pergunta, sem rascunho. O fornecedor é opcional: sem ele, a pessoa escolhe na tela.
     * Nenhum preço entra: a IA só passa nomes e quantidades.
     *
     * @param  list<array<string, mixed>>  $itens  `produto` (nome falado) e `quantidade`
     * @return array{ok: false, pergunta: string}|array{ok: true, id: int, fornecedor: string|null, itens: list<string>}
     */
    public function pelaConversa(User $usuario, int $businessId, string $fornecedor, array $itens, ?string $motivo): array
    {
        if ($businessId <= 0 || (int) $usuario->business_id !== $businessId || ! $usuario->can('purchase.create')) {
            return ['ok' => false, 'pergunta' => 'Você não tem permissão para criar compra nesta empresa.'];
        }
        $fornecedorId = null;
        $nomeFornecedor = null;
        if (trim($fornecedor) !== '') {
            $achados = $this->exato($this->fornecedoresComONome($businessId, $fornecedor), $fornecedor);
            if (count($achados) !== 1) {
                return ['ok' => false, 'pergunta' => $this->pergunta('fornecedor', $fornecedor, $achados)];
            }
            $fornecedorId = (int) array_key_first($achados);
            $nomeFornecedor = (string) reset($achados);
        }
        $guardados = [];
        $resumo = [];
        foreach (array_slice(array_values(array_filter($itens, 'is_array')), 0, 20) as $i) {
            $nome = trim((string) ($i['produto'] ?? ''));
            $quantidade = round((float) ($i['quantidade'] ?? 1), 4);
            if ($nome === '' || $quantidade <= 0) {
                return ['ok' => false, 'pergunta' => 'Qual produto e quantas unidades?'];
            }
            $achados = $this->exato($this->produtosComONome($businessId, $nome), $nome);
            if (count($achados) !== 1) {
                return ['ok' => false, 'pergunta' => $this->pergunta('produto', $nome, $achados)];
            }
            $guardados[] = ['product_id' => (int) array_key_first($achados), 'quantidade' => $quantidade];
            $resumo[] = str_replace('.', ',', (string) $quantidade).' × '.(string) reset($achados);
        }
        if ($guardados === []) {
            return ['ok' => false, 'pergunta' => 'O que é para comprar? Diga o produto e a quantidade.'];
        }

        return [
            'ok' => true,
            'id' => $this->guardar($businessId, (int) $usuario->id, $fornecedorId, $guardados, $motivo),
            'fornecedor' => $nomeFornecedor,
            'itens' => $resumo,
        ];
    }

    /** @return array<int, string> produto ativo e com controle de estoque, como a busca da tela */
    private function produtosComONome(int $businessId, string $nome): array
    {
        return Product::where('business_id', $businessId)->active()->where('enable_stock', 1)
            ->where('name', 'like', '%'.addcslashes($nome, '%_\\').'%')
            ->orderBy('name')->limit(7)->pluck('name', 'id')->all();
    }

    /** @return array<int, string> */
    private function fornecedoresComONome(int $businessId, string $nome): array
    {
        $like = '%'.addcslashes($nome, '%_\\').'%';

        return DB::table('contacts')->where('business_id', $businessId)->whereIn('type', ['supplier', 'both'])
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('supplier_business_name', 'like', $like))
            ->orderBy('id')->limit(7)->get(['id', 'name', 'supplier_business_name'])
            ->mapWithKeys(fn ($c) => [(int) $c->id => trim((string) ($c->supplier_business_name ?: $c->name))])
            ->all();
    }

    /**
     * Entre vários parecidos, o de nome igual ao falado (sem caixa nem espaços nas pontas) decide sozinho.
     *
     * @param  array<int, string>  $achados
     * @return array<int, string>
     */
    private function exato(array $achados, string $falado): array
    {
        $iguais = array_filter($achados, fn (string $n) => mb_strtolower(trim($n)) === mb_strtolower(trim($falado)));

        return count($iguais) === 1 ? $iguais : $achados;
    }

    /** @param  array<int, string>  $achados */
    private function pergunta(string $o, string $falado, array $achados): string
    {
        return $achados === []
            ? "Não achei o {$o} \"{$falado}\" no cadastro. Escreva o nome como está cadastrado."
            : 'Achei '.count($achados)." com \"{$falado}\": ".implode(', ', array_slice($achados, 0, 6)).'. Qual deles?';
    }

    /** @return array{id: int, nome: string}|null */
    private function fornecedor(int $businessId, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $id)
            ->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')->first(['id', 'name', 'supplier_business_name']);
        if ($c === null) {
            return null;
        }
        $nome = trim((string) ($c->supplier_business_name ?: $c->name));

        return ['id' => (int) $c->id, 'nome' => $nome];
    }
}
