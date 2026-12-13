<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Recados;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Motor\ConversaComDono;

/**
 * Quem pode receber um rascunho do motor que não é cliente final (US-FORJA-014, onda B parte 3).
 *
 * Três tipos, todos da PRÓPRIA empresa (`business_id` em toda consulta, Tier 0):
 * - `fornecedor`: contato de fornecedor do UltimatePOS (`contacts.type` supplier ou both, ou a flag
 *   `is_supplier` da ADR 0188);
 * - `funcionario`: usuário do negócio (`users` da empresa, ativo, não apagado, `user_type = user`);
 * - `parceiro`: contato marcado como representante (`type = representative` ou `is_representative`)
 *   e, quando nenhum marcado bate com o nome, contato livre da empresa. Cliente e fornecedor nunca
 *   entram como parceiro: cliente final só recebe pelas ações ao cliente, com a chave dele.
 *
 * A busca por nome é feita em PHP sobre os cadastros da empresa (o texto do dono nunca entra em SQL),
 * do jeito da {@see \Modules\Forja\Services\Motor\CobrancaPedidaPeloDono}: nome exato primeiro; senão,
 * todas as palavras; para fornecedor, o produto que ele vende ("o fornecedor da lona" = quem vendeu
 * lona para a empresa); por fim, só as palavras que existem em algum nome ("o João da produção"
 * = os Joões, quando ninguém se chama "produção"). O sistema infere: um só candidato basta.
 */
class DestinatariosDaEmpresa
{
    public const FORNECEDOR = 'fornecedor';

    public const FUNCIONARIO = 'funcionario';

    public const PARCEIRO = 'parceiro';

    public const TIPOS = [self::FORNECEDOR, self::FUNCIONARIO, self::PARCEIRO];

    public const ROTULOS = [
        self::FORNECEDOR  => 'Fornecedor',
        self::FUNCIONARIO => 'Funcionário',
        self::PARCEIRO    => 'Parceiro',
    ];

    /** Quantos candidatos o cartão mostra para o dono escolher. Mais que isso: pede o nome completo. */
    public const LIMITE_CANDIDATOS = 6;

    /** @var array<string, list<array{tipo: string, id: int, nome: string, variantes: list<string>}>> cadastros lidos, por empresa e tipo */
    private array $cadastros = [];

    /**
     * Candidatos com o nome pedido, nos tipos pedidos, em ordem de tipo e de cadastro.
     *
     * @param  list<string>  $tipos
     * @param  list<string>  $palavras  palavras do nome, já normalizadas (ConversaComDono::normalizar)
     * @return list<array{tipo: string, id: int, nome: string, por: string}>  `por`: nome | produto
     */
    public function procurar(int $businessId, array $tipos, array $palavras): array
    {
        if ($businessId <= 0 || $palavras === []) {
            return [];
        }
        $tipos = array_values(array_intersect(self::TIPOS, $tipos));

        $porNome = $this->peloNome($businessId, $tipos, $palavras);
        if ($porNome !== []) {
            return $porNome;
        }
        if (in_array(self::FORNECEDOR, $tipos, true)) {
            $porProduto = $this->fornecedoresDoProduto($businessId, $palavras);
            if ($porProduto !== []) {
                return $porProduto;
            }
        }
        // Só as palavras que existem em algum nome dos cadastros pedidos.
        $conhecidas = [];
        foreach ($tipos as $tipo) {
            foreach ($this->cadastro($businessId, $tipo) as $c) {
                foreach ($c['variantes'] as $v) {
                    foreach (explode(' ', $v) as $p) {
                        $conhecidas[$p] = true;
                    }
                }
            }
        }
        $relaxadas = array_values(array_filter($palavras, static fn (string $p): bool => isset($conhecidas[$p])));
        if ($relaxadas === [] || $relaxadas === $palavras) {
            return [];
        }

        return $this->peloNome($businessId, $tipos, $relaxadas);
    }

    /**
     * A pessoa como o cartão e o envio precisam dela, relida agora do cadastro da empresa. Nunca devolve
     * o celular inteiro: só os 4 últimos dígitos, para o dono reconhecer.
     *
     * @return array{tipo: string, id: int, nome: string, saudacao: string, celular_final: ?string, opt_out: bool}|null
     */
    public function pessoa(int $businessId, string $tipo, int $id): ?array
    {
        if ($businessId <= 0 || $id <= 0 || ! in_array($tipo, self::TIPOS, true)) {
            return null;
        }
        if ($tipo === self::FUNCIONARIO) {
            return $this->funcionario($businessId, $id);
        }
        if (! Schema::hasTable('contacts')) {
            return null;
        }

        $colunas = ['id', 'name'];
        foreach (['mobile', 'whatsapp_consent', 'supplier_business_name', 'deleted_at'] as $c) {
            if (Schema::hasColumn('contacts', $c)) {
                $colunas[] = $c;
            }
        }
        $q = DB::table('contacts')->where('business_id', $businessId)->where('id', $id);
        $this->filtrarTipoDeContato($q, $tipo, false);
        $c = $q->first($colunas);
        if ($c === null || isset($c->deleted_at)) {
            return null;
        }
        $nome = trim((string) $c->name);
        $fantasia = trim((string) ($c->supplier_business_name ?? ''));
        $digitos = preg_replace('/\D+/', '', (string) ($c->mobile ?? '')) ?? '';

        return [
            'tipo'          => $tipo,
            'id'            => (int) $c->id,
            'nome'          => $nome !== '' ? $nome : $fantasia,
            'saudacao'      => self::ehEmpresa($nome) ? '' : $nome,
            'celular_final' => strlen($digitos) >= 8 ? substr($digitos, -4) : null,
            'opt_out'       => property_exists($c, 'whatsapp_consent') && $c->whatsapp_consent !== null && ! (bool) $c->whatsapp_consent,
        ];
    }

    /**
     * Os candidatos guardados no cartão que continuam no cadastro da empresa, com o nome de agora.
     *
     * @param  list<mixed>  $guardados
     * @return list<array{tipo: string, id: int, nome: string, rotulo: string}>
     */
    public function confirmar(int $businessId, array $guardados): array
    {
        $saida = [];
        foreach ($guardados as $g) {
            if (! is_array($g)) {
                continue;
            }
            $p = $this->pessoa($businessId, (string) ($g['tipo'] ?? ''), (int) ($g['id'] ?? 0));
            if ($p !== null) {
                $saida[] = ['tipo' => $p['tipo'], 'id' => $p['id'], 'nome' => $p['nome'], 'rotulo' => self::ROTULOS[$p['tipo']]];
            }
        }

        return array_slice($saida, 0, self::LIMITE_CANDIDATOS);
    }

    /**
     * Fornecedor de quem a empresa comprou por último esta variação (compras `purchase` da própria
     * empresa). Null quando nunca comprou ou o fornecedor saiu do cadastro.
     */
    public function ultimoFornecedor(int $businessId, int $variationId): ?int
    {
        if ($businessId <= 0 || $variationId <= 0 || ! Schema::hasTable('purchase_lines') || ! Schema::hasTable('transactions')) {
            return null;
        }
        $contato = DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', 'purchase')
            ->whereNotNull('t.contact_id')
            ->where('pl.variation_id', $variationId)
            ->orderByDesc('t.transaction_date')
            ->orderByDesc('t.id')
            ->value('t.contact_id');

        return $contato !== null && $this->pessoa($businessId, self::FORNECEDOR, (int) $contato) !== null ? (int) $contato : null;
    }

    /** Nome de empresa ("Lonas Sul Ltda"): a saudação fica sem nome em vez de "Olá, Lonas!". */
    public static function ehEmpresa(string $nome): bool
    {
        return preg_match('/\b(ltda|me|epp|eireli|sa|s a|cia|comercio|industria|distribuidora|atacado|atacadista|importadora|representacoes)\b/', ConversaComDono::normalizar($nome)) === 1;
    }

    // ── busca ─────────────────────────────────────────────────────────────

    /**
     * @param  list<string>  $tipos
     * @param  list<string>  $palavras
     * @return list<array{tipo: string, id: int, nome: string, por: string}>
     */
    private function peloNome(int $businessId, array $tipos, array $palavras): array
    {
        $procurado = implode(' ', $palavras);
        $exatos = [];
        $parecidos = [];
        foreach ($tipos as $tipo) {
            $lista = $this->cadastro($businessId, $tipo);
            $achados = $this->comAsPalavras($lista, $palavras, $procurado);
            // Parceiro: o contato livre só entra quando nenhum marcado bate com o nome.
            if ($tipo === self::PARCEIRO && $achados['exatos'] === [] && $achados['parecidos'] === []) {
                $achados = $this->comAsPalavras($this->cadastro($businessId, 'parceiro_livre'), $palavras, $procurado);
            }
            $exatos = array_merge($exatos, $achados['exatos']);
            $parecidos = array_merge($parecidos, $achados['parecidos']);
        }

        return $exatos !== [] ? $exatos : $parecidos;
    }

    /**
     * @param  list<array{tipo: string, id: int, nome: string, variantes: list<string>}>  $lista
     * @param  list<string>  $palavras
     * @return array{exatos: list<array{tipo: string, id: int, nome: string, por: string}>, parecidos: list<array{tipo: string, id: int, nome: string, por: string}>}
     */
    private function comAsPalavras(array $lista, array $palavras, string $procurado): array
    {
        $exatos = [];
        $parecidos = [];
        $pedidas = array_flip($palavras);
        foreach ($lista as $c) {
            $item = ['tipo' => $c['tipo'], 'id' => $c['id'], 'nome' => $c['nome'], 'por' => 'nome'];
            foreach ($c['variantes'] as $v) {
                if ($v === $procurado) {
                    $exatos[] = $item;
                    continue 2;
                }
            }
            foreach ($c['variantes'] as $v) {
                if (array_diff_key($pedidas, array_flip(explode(' ', $v))) === []) {
                    $parecidos[] = $item;
                    break;
                }
            }
        }

        return ['exatos' => $exatos, 'parecidos' => $parecidos];
    }

    /**
     * Fornecedores que venderam à empresa um produto com todas as palavras no nome.
     *
     * @param  list<string>  $palavras
     * @return list<array{tipo: string, id: int, nome: string, por: string}>
     */
    private function fornecedoresDoProduto(int $businessId, array $palavras): array
    {
        if (! Schema::hasTable('products') || ! Schema::hasTable('purchase_lines') || ! Schema::hasTable('transactions')) {
            return [];
        }
        $pedidas = array_flip($palavras);
        $produtos = [];
        $q = DB::table('products')->where('business_id', $businessId)->select(['id', 'name']);
        foreach ($q->orderBy('id')->lazy(500) as $p) {
            if (array_diff_key($pedidas, array_flip(explode(' ', ConversaComDono::normalizar((string) $p->name)))) === []) {
                $produtos[] = (int) $p->id;
                if (count($produtos) >= 200) {
                    break;
                }
            }
        }
        if ($produtos === []) {
            return [];
        }
        $contatos = DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('t.type', 'purchase')
            ->whereNotNull('t.contact_id')
            ->whereIn('pl.product_id', $produtos)
            ->distinct()
            ->orderBy('t.contact_id')
            ->pluck('t.contact_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $saida = [];
        foreach ($contatos as $id) {
            $p = $this->pessoa($businessId, self::FORNECEDOR, $id);
            if ($p !== null) {
                $saida[] = ['tipo' => self::FORNECEDOR, 'id' => $p['id'], 'nome' => $p['nome'], 'por' => 'produto'];
            }
        }

        return $saida;
    }

    /**
     * Cadastro da empresa para um tipo, lido uma vez por requisição: id, nome e as variantes
     * normalizadas do nome (nome, nome fantasia).
     *
     * @return list<array{tipo: string, id: int, nome: string, variantes: list<string>}>
     */
    private function cadastro(int $businessId, string $tipo): array
    {
        $chave = $businessId.':'.$tipo;
        if (isset($this->cadastros[$chave])) {
            return $this->cadastros[$chave];
        }
        $lista = $tipo === self::FUNCIONARIO ? $this->funcionarios($businessId) : $this->contatos($businessId, $tipo);

        return $this->cadastros[$chave] = $lista;
    }

    /** @return list<array{tipo: string, id: int, nome: string, variantes: list<string>}> */
    private function contatos(int $businessId, string $tipo): array
    {
        if (! Schema::hasTable('contacts')) {
            return [];
        }
        $temFantasia = Schema::hasColumn('contacts', 'supplier_business_name');
        $colunas = $temFantasia ? ['id', 'name', 'supplier_business_name'] : ['id', 'name'];
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('contacts')->where('business_id', $businessId)->select($colunas);
        $livre = $tipo === 'parceiro_livre';
        $this->filtrarTipoDeContato($q, $livre ? self::PARCEIRO : $tipo, $livre);
        if (Schema::hasColumn('contacts', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        $saida = [];
        foreach ($q->orderBy('id')->lazy(500) as $c) {
            $nome = trim((string) $c->name);
            $fantasia = $temFantasia ? trim((string) ($c->supplier_business_name ?? '')) : '';
            $variantes = array_values(array_unique(array_filter([ConversaComDono::normalizar($nome), ConversaComDono::normalizar($fantasia)], static fn (string $v): bool => $v !== '')));
            if ($variantes !== []) {
                $saida[] = ['tipo' => $livre ? self::PARCEIRO : $tipo, 'id' => (int) $c->id, 'nome' => $nome !== '' ? $nome : $fantasia, 'variantes' => $variantes];
            }
        }

        return $saida;
    }

    /**
     * Restringe a consulta de `contacts` ao tipo. Parceiro livre: qualquer contato que não seja cliente
     * nem fornecedor. Na leitura de uma pessoa (`$livre = false` para parceiro), vale o marcado OU o
     * livre, porque o cartão pode guardar qualquer um dos dois.
     */
    private function filtrarTipoDeContato(\Illuminate\Database\Query\Builder $q, string $tipo, bool $livre): void
    {
        $temTipo = Schema::hasColumn('contacts', 'type');
        $flag = static fn (string $c): bool => Schema::hasColumn('contacts', $c);

        if ($tipo === self::FORNECEDOR) {
            $q->where(function ($w) use ($temTipo, $flag): void {
                if ($temTipo) {
                    $w->whereIn('type', ['supplier', 'both']);
                }
                if ($flag('is_supplier')) {
                    $w->orWhere('is_supplier', true);
                }
                if (! $temTipo && ! $flag('is_supplier')) {
                    $w->whereRaw('1 = 0');
                }
            });

            return;
        }

        $marcado = function ($w) use ($temTipo, $flag): void {
            if ($temTipo) {
                $w->where('type', 'representative');
            }
            if ($flag('is_representative')) {
                $w->orWhere('is_representative', true);
            }
            if (! $temTipo && ! $flag('is_representative')) {
                $w->whereRaw('1 = 0');
            }
        };
        $semCliente = function ($w) use ($temTipo, $flag): void {
            if ($temTipo) {
                $w->where(fn ($t) => $t->whereNull('type')->orWhereNotIn('type', ['customer', 'both', 'supplier']));
            }
            foreach (['is_customer', 'is_supplier'] as $c) {
                if ($flag($c)) {
                    $w->where(fn ($t) => $t->whereNull($c)->orWhere($c, false));
                }
            }
        };

        if ($livre) {
            $q->where($semCliente);

            return;
        }
        // Leitura de uma pessoa parceira: marcada, ou livre (nunca cliente nem fornecedor).
        $q->where(function ($w) use ($marcado, $semCliente): void {
            $w->where($marcado)->orWhere($semCliente);
        });
    }

    /** @return list<array{tipo: string, id: int, nome: string, variantes: list<string>}> */
    private function funcionarios(int $businessId): array
    {
        if (! Schema::hasTable('users')) {
            return [];
        }
        $colunas = ['id', 'first_name'];
        foreach (['last_name', 'surname'] as $c) {
            if (Schema::hasColumn('users', $c)) {
                $colunas[] = $c;
            }
        }
        $q = $this->usuariosDaEmpresa($businessId)->select($colunas);

        $saida = [];
        foreach ($q->orderBy('id')->lazy(500) as $u) {
            $nome = trim(((string) ($u->first_name ?? '')).' '.((string) ($u->last_name ?? '')));
            $variante = ConversaComDono::normalizar($nome);
            if ($variante !== '') {
                $saida[] = ['tipo' => self::FUNCIONARIO, 'id' => (int) $u->id, 'nome' => $nome, 'variantes' => [$variante]];
            }
        }

        return $saida;
    }

    /** @return array{tipo: string, id: int, nome: string, saudacao: string, celular_final: ?string, opt_out: bool}|null */
    private function funcionario(int $businessId, int $id): ?array
    {
        if (! Schema::hasTable('users')) {
            return null;
        }
        $colunas = ['id', 'first_name'];
        foreach (['last_name', 'contact_number', 'contact_no'] as $c) {
            if (Schema::hasColumn('users', $c)) {
                $colunas[] = $c;
            }
        }
        $u = $this->usuariosDaEmpresa($businessId)->where('id', $id)->first($colunas);
        if ($u === null) {
            return null;
        }
        $nome = trim(((string) ($u->first_name ?? '')).' '.((string) ($u->last_name ?? '')));
        $celular = null;
        foreach ([$u->contact_number ?? null, $u->contact_no ?? null] as $campo) {
            $d = preg_replace('/\D+/', '', (string) $campo) ?? '';
            if (strlen($d) >= 10) {
                $celular = substr($d, -4);
                break;
            }
        }

        return ['tipo' => self::FUNCIONARIO, 'id' => (int) $u->id, 'nome' => $nome, 'saudacao' => $nome, 'celular_final' => $celular, 'opt_out' => false];
    }

    /** Usuários do negócio que podem receber: da empresa, não apagados, ativos e do tipo usuário. */
    private function usuariosDaEmpresa(int $businessId): \Illuminate\Database\Query\Builder
    {
        $q = DB::table('users')->where('business_id', $businessId);
        if (Schema::hasColumn('users', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if (Schema::hasColumn('users', 'status')) {
            $q->where('status', 'active');
        }
        if (Schema::hasColumn('users', 'user_type')) {
            $q->where('user_type', 'user');
        }

        return $q;
    }
}
