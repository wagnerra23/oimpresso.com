<?php

declare(strict_types=1);

namespace App\Services\Loja\Ia;

use App\Category;
use App\Events\ProductsCreatedOrModified;
use App\Product;
use App\Services\Loja\GravarCompra;
use App\Services\Loja\LojaException;
use App\Services\Loja\NotaRepetida;
use App\Services\Loja\TamanhoECor;
use App\Support\Privacy\PiiRedactor;
use App\Transaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Files\Image;

/**
 * As quatro funções de IA paga da loja (IA-P01 a P04): texto da peça, cadastro pela foto, compra pela foto e resposta
 * sugerida. Cada uma monta o pedido com o mínimo de dado, confere o que voltou contra o cadastro da empresa e devolve
 * para a pessoa revisar. Só `salvarDescricao` e `gravarCompra` gravam, e sem IA: recebem o que a pessoa aprovou.
 */
final class FuncoesDeIa
{
    private const FOTO_MAXIMA = 5 * 1024 * 1024;

    public function __construct(private readonly IaDaLoja $ia, private readonly GravarCompra $compras, private readonly PiiRedactor $semDadoPessoal, private readonly NotaRepetida $repetida) {}

    /** @return array{descricao: string, legenda: string, com_foto: bool} */
    public function textoDaPeca(int $businessId, int $userId, int $produtoId): array
    {
        $p = $this->peca($businessId, $produtoId);
        $foto = $this->fotoDaPeca($p);
        $r = $this->ia->pedir($businessId, $userId, 'texto_da_peca', new TextoDaPecaAgent($businessId), "Cadastro da peça:\n".$this->ficha($p), $foto === null ? [] : [$foto]);
        $descricao = IaDaLoja::texto($r, 'descricao', 1500);
        $legenda = IaDaLoja::texto($r, 'legenda', 1000);
        if ($descricao === null || $legenda === null) {
            throw new LojaException('A IA devolveu um texto vazio. Tente de novo.');
        }

        return ['descricao' => $descricao, 'legenda' => $legenda, 'com_foto' => $foto !== null];
    }

    /** O texto que a pessoa revisou vira a descrição da peça. As telas antigas mostram HTML: aqui entra só texto escapado. */
    public function salvarDescricao(int $businessId, int $produtoId, string $texto): void
    {
        $p = $this->peca($businessId, $produtoId);
        $paragrafos = preg_split('/\R{2,}/u', trim($texto)) ?: [];
        $p->product_description = implode('', array_map(fn ($t) => '<p>'.preg_replace('/\R/u', '<br>', e(trim($t))).'</p>', $paragrafos));
        $p->save();
        event(new ProductsCreatedOrModified($p, 'updated'));
    }

    /** @return array{nome: string, category_id: int|null, categoria: string|null, cores: list<string>, descricao: string} */
    public function pecaPelaFoto(int $businessId, int $userId, UploadedFile $foto): array
    {
        $categorias = Category::query()->where('business_id', $businessId)->where('category_type', 'product')->where('parent_id', 0)->orderBy('name')->limit(200)->pluck('name', 'id');
        $r = $this->ia->pedir($businessId, $userId, 'peca_pela_foto', new PecaPelaFotoAgent($businessId),
            'Categorias da loja: '.($categorias->isEmpty() ? '(nenhuma)' : $categorias->implode('; ')), [self::imagem($foto)]);
        $nome = IaDaLoja::texto($r, 'nome', 120);
        if ($nome === null) {
            throw new LojaException('Não reconheci uma peça de roupa nesta foto. Tente outra, de frente e com luz.');
        }
        // A categoria só vale se for uma da empresa, com o mesmo nome.
        $pedida = mb_strtolower((string) IaDaLoja::texto($r, 'categoria', 120));
        $id = $categorias->search(fn ($n) => mb_strtolower((string) $n) === $pedida);
        $cores = is_array($r['cores'] ?? null) ? $r['cores'] : [];

        return ['nome' => $nome, 'category_id' => $id === false ? null : (int) $id, 'categoria' => $id === false ? null : (string) $categorias[$id],
            'cores' => array_slice(array_values(array_filter(array_map(fn ($c) => is_string($c) ? mb_substr(trim($c), 0, 30) : '', $cores))), 0, 3),
            'descricao' => (string) IaDaLoja::texto($r, 'descricao', 1500)];
    }

    /** @return array<string, mixed> o que está no papel, com cada linha casada (ou não) com o cadastro */
    public function lerCompra(int $businessId, int $userId, UploadedFile $foto): array
    {
        $r = $this->ia->pedir($businessId, $userId, 'compra_pela_foto', new NotaDaCompraAgent($businessId), 'Copie os itens do papel da foto anexa.', [self::imagem($foto)]);
        $itens = [];
        foreach (array_slice(is_array($r['itens'] ?? null) ? $r['itens'] : [], 0, 200) as $i) {
            if (($descricao = IaDaLoja::texto($i, 'descricao', 200)) === null) {
                continue;
            }
            $item = ['descricao' => $descricao, 'referencia' => IaDaLoja::texto($i, 'referencia', 60), 'codigo_barras' => IaDaLoja::texto($i, 'codigo_barras', 60),
                'tamanho' => IaDaLoja::texto($i, 'tamanho', 30), 'cor' => IaDaLoja::texto($i, 'cor', 40),
                'quantidade' => self::numero($i['quantidade'] ?? null, 3), 'custo' => self::numero($i['custo_unitario'] ?? null, 4)];
            $itens[] = $item + ['peca' => $this->casar($businessId, $item)];
        }
        if ($itens === []) {
            throw new LojaException('Não consegui ler os itens desta foto. Tire outra, de frente e com luz.');
        }
        $fornecedor = IaDaLoja::texto($r, 'fornecedor', 191);

        return ['fornecedor' => $fornecedor, 'contact_id' => $fornecedor === null ? null : $this->fornecedor($businessId, $fornecedor),
            'numero' => IaDaLoja::texto($r, 'numero', 60), 'total' => self::numero($r['total'] ?? null, 2), 'itens' => $itens];
    }

    /**
     * Grava a compra conferida como PENDENTE: nada entra no estoque até alguém receber. O total é a soma das linhas.
     *
     * @param  list<array{variation_id: int, quantidade: float|string, custo: float|string}>  $itens
     * @param  string|null  $chave  a da foto lida: o mesmo envio de novo devolve a compra que já gravou, com ou sem número
     */
    public function gravarCompra(int $businessId, int $userId, int $fornecedorId, int $lojaId, ?string $numero, array $itens, ?string $chave = null, bool $confirmouRepetida = false): Transaction
    {
        $gravar = fn () => $this->novaCompra($businessId, $userId, $fornecedorId, $lojaId, trim((string) $numero), $itens, $confirmouRepetida);
        if ($chave === null) {
            return $gravar();
        }
        $envio = "loja:compra-pela-foto:{$businessId}:{$chave}";

        return Cache::lock($envio.':trava', 30)->block(10, function () use ($envio, $businessId, $gravar) {
            $ja = Cache::get($envio);
            $feita = $ja === null ? null : Transaction::query()->where('business_id', $businessId)->where('type', 'purchase')->find($ja);
            if ($feita !== null) {
                return $feita;
            }
            $compra = $gravar();
            Cache::put($envio, (int) $compra->id, now()->addDays(2));

            return $compra;
        });
    }

    /** @param  list<array{variation_id: int, quantidade: float|string, custo: float|string}>  $itens */
    private function novaCompra(int $businessId, int $userId, int $fornecedorId, int $lojaId, string $numero, array $itens, bool $confirmouRepetida): Transaction
    {
        return DB::transaction(function () use ($businessId, $userId, $fornecedorId, $lojaId, $numero, $itens, $confirmouRepetida) {
            $this->repetida->conferir($businessId, $fornecedorId, $numero, $confirmouRepetida);
            $pecas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
                ->whereIn('v.id', array_column($itens, 'variation_id'))->whereNull('v.deleted_at')->whereNull('p.deleted_at')->pluck('v.product_id', 'v.id');
            $linhas = [];
            $total = 0.0;
            foreach ($itens as $i) {
                if (! isset($pecas[$i['variation_id']])) {
                    throw new LojaException('Uma das peças escolhidas não existe mais. Abra a foto de novo.');
                }
                $linhas[] = ['product_id' => (int) $pecas[$i['variation_id']], 'variation_id' => (int) $i['variation_id'], 'quantidade' => (float) $i['quantidade'], 'custo' => (float) $i['custo']];
                $total += (float) $i['quantidade'] * (float) $i['custo'];
            }
            $total = round($total, 2);

            return $this->compras->gravar($businessId, $userId, ['contact_id' => $fornecedorId, 'location_id' => $lojaId, 'status' => 'pending', 'total_before_tax' => $total,
                'final_total' => $total, 'additional_notes' => 'Lida da foto do papel do fornecedor e conferida antes de gravar.'] + ($numero === '' ? [] : ['ref_no' => $numero]), $linhas);
        });
    }

    /** @param  list<int>  $lojas */
    public function respostaParaCliente(int $businessId, int $userId, string $pergunta, int $produtoId, array $lojas): string
    {
        $p = $this->peca($businessId, $produtoId);
        $saldos = DB::table('variation_location_details')->where('product_id', $produtoId)->whereIn('location_id', $lojas)->selectRaw('variation_id, SUM(qty_available) as q')
            ->groupBy('variation_id')->pluck('q', 'variation_id');
        $tem = $acabou = [];
        foreach ($p->variations()->orderBy('id')->get(['id', 'name', 'sell_price_inc_tax']) as $v) {
            $nome = $v->name === 'DUMMY' ? 'tamanho único' : $v->name;
            $preco = 'R$ '.number_format((float) $v->sell_price_inc_tax, 2, ',', '.');
            (float) ($saldos[$v->id] ?? 0) > 0 || ! $p->enable_stock ? $tem[] = "{$nome} ({$preco})" : $acabou[] = $nome;
        }
        // Nada da cliente além da pergunta, e ela sem CPF, telefone, e-mail e CEP.
        $pedido = "Peça:\n".$this->ficha($p, false)."\nTem agora: ".(implode(', ', $tem) ?: 'nada')."\nAcabou: ".(implode(', ', $acabou) ?: 'nada')
            ."\n\nPergunta da cliente:\n".$this->semDadoPessoal->redact(mb_substr(trim($pergunta), 0, 1000));

        return IaDaLoja::texto($this->ia->pedir($businessId, $userId, 'resposta_sugerida', new RespostaParaClienteAgent($businessId), $pedido), 'resposta', 1000)
            ?? throw new LojaException('A IA devolveu uma resposta vazia. Tente de novo.');
    }

    private function peca(int $businessId, int $produtoId): Product
    {
        return Product::query()->where('business_id', $businessId)->findOrFail($produtoId);
    }

    private function nomeDo(Product $p, string $tabela, string $campo): ?string
    {
        $nome = DB::table($tabela)->where('business_id', $p->business_id)->where('id', $p->getAttribute($campo))->value('name');

        return $nome === null ? null : (string) $nome;
    }

    private function ficha(Product $p, bool $grade = true): string
    {
        $tamanhos = $cores = [];
        foreach ($grade && $p->type === 'variable' ? $p->variations()->orderBy('id')->pluck('name') : [] as $nome) {
            [$t, $c] = TamanhoECor::separar((string) $nome);
            $tamanhos[$t] = $cores[$c] = true;
        }
        $linhas = ['Nome' => $p->name, 'Categoria' => $this->nomeDo($p, 'categories', 'category_id'), 'Marca' => $this->nomeDo($p, 'brands', 'brand_id'), 'Coleção' => $p->getAttribute('colecao'),
            'Tamanhos' => implode(', ', array_filter(array_map('strval', array_keys($tamanhos)))), 'Cores' => implode(', ', array_filter(array_map('strval', array_keys($cores)))),
            'Descrição atual' => mb_substr(trim(html_entity_decode(strip_tags((string) $p->product_description))), 0, 800)];

        return implode("\n", array_map(fn ($k, $v) => "{$k}: {$v}", array_keys($linhas = array_filter($linhas)), $linhas));
    }

    private function fotoDaPeca(Product $p): mixed
    {
        $caminho = $p->image_path;
        if ($caminho === null || ! is_file($caminho) || filesize($caminho) > self::FOTO_MAXIMA) {
            return null;
        }
        $tipo = (string) mime_content_type($caminho);

        return in_array($tipo, ['image/jpeg', 'image/png', 'image/webp'], true) ? Image::fromBase64(base64_encode((string) file_get_contents($caminho)), $tipo) : null;
    }

    private static function imagem(UploadedFile $foto): mixed
    {
        return Image::fromBase64(base64_encode((string) $foto->get()), (string) $foto->getMimeType());
    }

    private static function numero(mixed $v, int $casas): ?float
    {
        return is_numeric($v) && (float) $v > 0 ? round((float) $v, $casas) : null;
    }

    /** Só casa quando sobra uma peça: na dúvida a pessoa escolhe. @param array<string, mixed> $i @return array{variation_id: int, nome: string}|null */
    private function casar(int $businessId, array $i): ?array
    {
        $base = fn () => DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
            ->whereNull('v.deleted_at')->whereNull('p.deleted_at')->where('p.type', '!=', 'modifier')->select('v.id', 'v.name', 'v.sub_sku', 'p.name as peca')->limit(500);
        foreach (array_filter([$i['codigo_barras'], $i['referencia']]) as $codigo) {
            $achou = $base()->where(fn ($q) => $q->where('v.sub_sku', $codigo)->orWhere('v.ean', $codigo))->get();
            if ($achou->count() === 1) {
                return self::escrita($achou[0]);
            }
        }
        $grade = null;
        if ($i['referencia'] !== null) {
            $grade = $base()->where('p.sku', $i['referencia'])->get();
        }
        if ($grade === null || $grade->isEmpty()) {
            $grade = $base()->where('p.name', $i['descricao'])->get();
        }
        $igual = fn (?string $a, string $b): bool => $a === null || mb_strtolower(trim($a)) === mb_strtolower($b);
        if ($grade->count() > 1) {
            if ($i['tamanho'] === null) {
                return null;
            }
            $grade = $grade->filter(function (object $v) use ($i, $igual) {
                [$t, $c] = TamanhoECor::separar((string) $v->name);

                return $igual($i['tamanho'], $t) && ($c === '' || $igual($i['cor'], $c));
            })->values();
        }

        return $grade->count() === 1 ? self::escrita($grade[0]) : null;
    }

    /** @return array{variation_id: int, nome: string} */
    private static function escrita(object $v): array
    {
        return ['variation_id' => (int) $v->id, 'nome' => $v->peca.($v->name === 'DUMMY' ? '' : ' '.$v->name)." ({$v->sub_sku})"];
    }

    private function fornecedor(int $businessId, string $nome): ?int
    {
        $ids = DB::table('contacts')->where('business_id', $businessId)->whereIn('type', ['supplier', 'both'])->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('name', $nome)->orWhere('supplier_business_name', $nome))->limit(2)->pluck('id');

        return $ids->count() === 1 ? (int) $ids[0] : null;
    }
}
