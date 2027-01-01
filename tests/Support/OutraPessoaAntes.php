<?php

declare(strict_types=1);

namespace Tests\Support;

use App\User;
use Illuminate\Cache\ArrayStore;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Throwable;

/**
 * Antes de cada gravação que um teste faz, faz a MESMA gravação como outras pessoas, e desfaz:
 *  - controle: uma cópia da pessoa, com as mesmas permissões. Tem de gravar; sem isso a recusa das outras não prova nada;
 *  - sem permissão: a cópia sem nenhuma permissão;
 *  - de outra empresa: a pessoa com permissão, com cada registro citado no pedido passado para a empresa 99;
 *  - sem superadmin: só nas ações de AbertasDeProposito em que o superadmin alcança todas, a cópia com a permissão comum.
 * Só liga quando tests/Feature/Architecture/RotaQueGravaTest.php roda os testes com GRAVACOES_DE_OUTRA_PESSOA no ambiente.
 * O pedido vem pronto do teste que já existe: rota nova com teste entra sozinha.
 */
trait OutraPessoaAntes
{
    /** Só registro de uso, ou da própria pessoa: não é dado da empresa. */
    private const REGISTRO = ['sessions', 'cache', 'cache_locks', 'jobs', 'activity_log', 'oauth_access_tokens', 'licenca_log', 'error_groups', 'notifications', 'voz_sinais',
        'acesso_aparelhos', 'acesso_uso', 'acesso_entradas', 'acesso_leituras', 'mcp_audit_log', 'usabilidade_eventos'];

    private const VEZES = 2;

    /** @var array<string, int> */
    private static array $provadas = [];

    private static bool $repetindo = false;

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $pedido = fn () => parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        $onde = getenv('GRAVACOES_DE_OUTRA_PESSOA');
        if ($onde === false || $onde === '' || self::$repetindo || in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $pedido();
        }
        self::$repetindo = true;
        try {
            $r = $this->comOutrasPessoas($pedido, strtoupper($method), (string) $uri, (array) $parameters, (string) $content);
        } catch (Throwable $e) {
            $r = ['nao_provou' => 'a repetição falhou: '.$e->getMessage()];
        } finally {
            self::$repetindo = false;
        }
        if ($r !== null) {
            file_put_contents($onde, json_encode($r + ['arquivo' => $this->arquivoDoTeste(), 'teste' => method_exists($this, 'getPrintableTestCaseMethodName') ? $this->getPrintableTestCaseMethodName() : $this->name()], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR).PHP_EOL, FILE_APPEND | LOCK_EX);
        }

        return $pedido();
    }

    private function arquivoDoTeste(): string
    {
        $arquivo = property_exists(static::class, '__filename') ? (string) (new \ReflectionClass($this))->getStaticPropertyValue('__filename') : (string) (new \ReflectionClass($this))->getFileName();

        return str_replace(base_path().'/', '', $arquivo);
    }

    /** @return ?array<string, mixed> */
    private function comOutrasPessoas(\Closure $pedido, string $metodo, string $uri, array $envio, string $corpo): ?array
    {
        $rota = $this->rotaDoPedido($metodo === 'POST' && is_string($envio['_method'] ?? null) ? strtoupper($envio['_method']) : $metodo, $uri);
        $api = app('auth')->guard('api')->hasUser();
        $eu = $api ? app('auth')->guard('api')->user() : app('auth')->guard('web')->user();
        if ($rota === null || in_array('GET', $rota->methods(), true) || preg_grep('/^auth(:|$)/', array_filter($rota->gatherMiddleware(), is_string(...))) === [] || ! $eu instanceof User || DB::connection()->getDriverName() !== 'mysql') {
            return null;
        }
        $quem = (in_array($metodo, $rota->methods(), true) ? $metodo : $rota->methods()[0]).' '.$rota->uri();
        if ((self::$provadas[$quem] ?? 0) >= self::VEZES) {
            return null;
        }
        $r = ['rota' => $quem, 'acao' => ltrim($rota->getActionName(), '\\')];
        if ((int) $eu->business_id !== 98) {
            return $r + ['nao_provou' => 'a pessoa do teste não é da empresa 98'];
        }
        $ids = $this->idsDoPedido($rota, $envio + (array) json_decode($corpo, true));

        $citados = [];
        $controle = $this->repetir($pedido, $eu, $api, true, null, $ids, $citados);
        if ($controle['mudou'] === []) {
            return $r + ['nao_provou' => "com permissão não gravou ({$controle['situacao']})"];
        }
        self::$provadas[$quem] = (self::$provadas[$quem] ?? 0) + 1;
        $r += ['gravou' => array_keys($controle['mudou']), 'sem_permissao' => array_diff_key($this->repetir($pedido, $eu, $api, false), ['mexidas' => 1]), 'de_outra_empresa' => []];
        $deProposito = AbertasDeProposito::LISTA[$r['acao']] ?? [];
        $comum = $deProposito['com'] ?? null;
        if ($comum !== null) {
            $r['superadmin'] = $eu->can('superadmin');
            $r['sem_superadmin'] = ['na_propria' => [], 'de_outra' => []];
        }
        // O próprio pedido do teste já aponta registro de outra empresa, e gravou: é a rota aberta, sem precisar passar nada.
        foreach ($citados as $c) {
            $dela = $this->empresaDe($c['tabela'], $c['id']);
            if ($dela !== null && $dela !== 98 && $dela !== 0 && ($c['campo'][0] === '{' || $this->usaODaOutra($controle['mexidas'], [[$c['tabela'], $c['id']], $this->dona($c['tabela'], $c['id'])]))) {
                $r['de_outra_empresa'][$c['campo']] = ['tabela' => $c['tabela'], 'situacao' => $controle['situacao'], 'mudou' => $controle['mudou']];
                if ($comum !== null && $c['campo'] === $deProposito['achado']) {
                    $r['sem_superadmin']['de_outra'][$c['campo']] = $this->repetir($pedido, $eu, $api, $comum)['mudou'];
                }
            }
        }
        // O que só existiu dentro do ensaio não conta: o número era de uma linha que o próprio pedido criou.
        $citados = array_filter($citados, fn (array $c): bool => $this->empresaDe($c['tabela'], $c['id']) === 98);
        foreach (array_column($citados, null, 'chave') as $citado) {
            $volta = array_diff_key($this->repetir($pedido, $eu, $api, true, $citado), ['mexidas' => 1]);
            // Número repetido em duas tabelas (o plano 3 e a assinatura 3): se passar uma delas para a 99 já basta para recusar, era essa.
            if (($r['de_outra_empresa'][$citado['campo']]['mudou'] ?? null) !== []) {
                $r['de_outra_empresa'][$citado['campo']] = ['tabela' => $citado['tabela']] + $volta;
            }
            if ($comum !== null && $citado['campo'] === $deProposito['achado']) {
                $r['sem_superadmin']['na_propria'] += $this->repetir($pedido, $eu, $api, $comum)['mudou'];
                $r['sem_superadmin']['de_outra'][$citado['campo']] = ($r['sem_superadmin']['de_outra'][$citado['campo']] ?? []) + $this->repetir($pedido, $eu, $api, $comum, $citado)['mudou'];
            }
        }

        return $r;
    }

    private function rotaDoPedido(string $metodo, string $uri): ?Route
    {
        try {
            $pedido = \Illuminate\Http\Request::create($this->prepareUrlForRequest($uri), $metodo);

            // Uma cópia da rota: a original guarda os parâmetros do último pedido.
            return (clone app('router')->getRoutes()->match($pedido));
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, list<int>> campo => números, os da URL com {} */
    private function idsDoPedido(Route $rota, array $envio): array
    {
        $ids = [];
        foreach ($rota->parameters() as $nome => $valor) {
            is_numeric($valor) && $ids['{'.$nome.'}'][] = (int) $valor;
        }
        array_walk_recursive($envio, function ($valor, $chave) use (&$ids): void {
            if (is_numeric($valor) && (int) $valor > 0 && preg_match('/(^|_)ids?$/', (string) $chave)) {
                $ids[(string) $chave][] = (int) $valor;
            }
        });
        foreach ($envio as $chave => $valor) {
            // ids[], a lista "3,7,9" de uma seleção, e produtos[7][preço], em que o número é a chave.
            $lista = match (true) {
                is_array($valor) && (bool) preg_match('/(^|_)ids$/', (string) $chave) => $valor,
                is_array($valor) => array_keys(array_filter($valor, is_array(...))),
                is_string($valor) && (bool) preg_match('/^(selected_\w+|\w*ids)$/', (string) $chave) => explode(',', $valor),
                default => [],
            };
            $lista = array_values(array_filter(array_map(intval(...), array_filter($lista, is_numeric(...)))));
            $lista !== [] && $ids[(string) $chave] = [...$ids[(string) $chave] ?? [], ...$lista];
        }

        return array_map(array_unique(...), $ids);
    }

    /**
     * @param  bool|string  $permissao  true: as mesmas da pessoa; false: nenhuma; o nome de uma: só ela
     * @param  ?array{tabela: string, id: int, campo: string}  $deOutra  registro que passa para a 99 antes do pedido
     * @param  array<string, list<int>>  $ids
     * @param  list<array{tabela: string, id: int, campo: string, chave: string}>  $citados  sai com os registros da 98 que o sistema buscou por esses números
     * @return array{situacao: string, mudou: array<string, string>, mexidas: list<array{string, array<string, mixed>}>}
     */
    private function repetir(\Closure $pedido, User $eu, bool $api, bool|string $permissao, ?array $deOutra = null, array $ids = [], array &$citados = []): array
    {
        $sessao = app('session')->driver();
        $guardada = $sessao->all();
        $memoria = $this->memoria();
        $segue = $this->followRedirects;
        $this->followRedirects = false;
        $nivel = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $alheias = $deOutra === null ? [] : $this->passarParaA99($deOutra['tabela'], $deOutra['id'], $deOutra['campo']);
            $outra = $this->copiaDaPessoa($eu, $permissao);
            $this->entrar($outra, $api, $guardada);
            $buscas = [];
            $ouvindo = true;
            DB::listen(function ($q) use (&$buscas, &$ouvindo): void {
                $ouvindo && $buscas[] = [$q->sql, $q->bindings];
            });
            $gravadas = FotoDoBanco::gravadas(function () use ($pedido, &$situacao): void {
                ob_start();
                try {
                    $situacao = (string) $pedido()->getStatusCode();
                } catch (Throwable $e) {
                    $situacao = $e::class;
                } finally {
                    ob_end_clean();
                }
            });
            $ouvindo = false;
            $gravadas = array_values(array_diff($gravadas, self::REGISTRO));
            $depois = $gravadas === [] || DB::transactionLevel() <= $nivel ? null : FotoDoBanco::tirar($gravadas);
            $citados = $ids === [] ? [] : $this->registrosCitados($ids, $buscas);
        } finally {
            DB::transactionLevel() > $nivel && DB::rollBack($nivel);
            $this->followRedirects = $segue;
            $this->memoria($memoria);
            // A permissão criada no ensaio foi desfeita com ele: guardada, o número dela não existe mais.
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
            $this->entrar($eu, $api, $guardada, true);
        }
        $antes = null;
        if ($depois !== null) {
            DB::beginTransaction();
            $deOutra !== null && $this->passarParaA99($deOutra['tabela'], $deOutra['id'], $deOutra['campo']);
            $antes = FotoDoBanco::tirar($gravadas);
            DB::rollBack($nivel);
        }
        $mudou = $antes === null ? [] : $antes->mudancas($depois);
        // A pessoa e a empresa do ensaio nascem dentro dele.
        $mudou = array_filter($mudou, fn (string $m): bool => ! str_starts_with($m, "users#{$outra->id}:"));
        // Número de outra empresa no corpo do pedido: ignorar e gravar só o que é da 98 também serve. Usar, não.
        if ($mudou !== [] && $deOutra !== null && $deOutra['campo'][0] !== '{' && ! $this->usaODaOutra($antes->linhasMexidas($depois), $alheias)) {
            $mudou = [];
        }

        return ['situacao' => $situacao ?? '', 'mudou' => $mudou, 'mexidas' => $antes === null ? [] : $antes->linhasMexidas($depois)];
    }

    private function copiaDaPessoa(User $eu, bool|string $permissao): User
    {
        $outra = User::query()->withoutGlobalScopes()->findOrFail($eu->id)->replicate()->forceFill(['username' => 'outra'.uniqid(), 'email' => uniqid().'@example.com', 'user_type' => 'user']);
        $outra->saveQuietly();
        $de = ['model_type' => $eu->getMorphClass(), 'model_id' => $eu->id];
        if ($permissao === true) {
            foreach (['model_has_roles', 'model_has_permissions'] as $t) {
                DB::table($t)->insert(DB::table($t)->where($de)->get()->map(fn ($l) => ['model_id' => $outra->id] + (array) $l)->all());
            }
        } else {
            // Loja não é a permissão da ação: sem ela, a recusa poderia vir daí e esconder a falta da outra.
            $outra->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('access_all_locations', 'web'));
            is_string($permissao) && $outra->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($permissao, 'web'));
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return User::query()->withoutGlobalScopes()->findOrFail($outra->id);
    }

    private function entrar(User $quem, bool $api, array $guardada, bool $aMesma = false): void
    {
        $sessao = app('session')->driver();
        $sessao->flush();
        app('auth')->forgetGuards();
        foreach ($guardada as $chave => $valor) {
            if ($aMesma || ! preg_match('/^(login_|password_hash_)/', (string) $chave)) {
                $sessao->put($chave, ! $aMesma && $chave === 'user' && isset($valor['id']) ? ['id' => $quem->id] + $valor : $valor);
            }
        }
        $api ? Passport::actingAs($quem, ['*']) : $this->actingAs($quem, 'web');
    }

    /** O cache em memória também volta: sem isso, a chave de "já enviado" do ensaio recusaria o pedido do teste. */
    private function memoria(?array $volta = null): array
    {
        $loja = cache()->store()->getStore();
        if (! $loja instanceof ArrayStore) {
            return [];
        }
        $partes = fn (ArrayStore $l): array => [(fn () => $this->storage)->call($l), $l->locks];
        if ($volta !== null && $volta !== []) {
            (function () use ($volta) {
                [$this->storage, $this->locks] = $volta;
            })->call($loja);
        }

        return $partes($loja);
    }

    /** @return list<array{tabela: string, id: int, campo: string, chave: string}> */
    private function registrosCitados(array $ids, array $buscas): array
    {
        $citados = [];
        foreach ($buscas as [$sql, $valores]) {
            if (! preg_match('/^\s*select\b.*?\bfrom\s+`?(\w+)`?(?:\s+as\s+`?(\w+)`?)?/is', $sql, $m) || in_array($m[1], ['users', 'business', 'roles', 'permissions'], true)) {
                continue;
            }
            // id = ?  ou  id in (?, ?), da própria tabela
            $eu = '(?:`?(?:'.$m[1].'|'.($m[2] ?? $m[1]).')`?\.)?`?id`?';
            if (! preg_match_all('/\?|(?<![\w.`])'.$eu.'\s*(?:=\s*(\d+|\?)|in\s*\(([\d,\s?]+)\))/i', $sql, $n, PREG_SET_ORDER)) {
                continue;
            }
            $i = 0;
            foreach ($n as $p) {
                if ($p[0] === '?') {
                    $i++;

                    continue;
                }
                foreach (preg_split('/\s*,\s*/', trim($p[2] ?? $p[1] ?: $p[1])) as $v) {
                    $v = (int) ($v === '?' ? ($valores[$i++] ?? 0) : $v);
                    foreach ($ids as $campo => $numeros) {
                        if (in_array($v, $numeros, true) && $this->campoFalaDaTabela($campo, $m[1])) {
                            $citados["{$campo} {$m[1]} {$v}"] = ['tabela' => $m[1], 'id' => $v, 'campo' => $campo, 'chave' => "{$campo} {$m[1]}"];
                        }
                    }
                }
            }
        }

        return array_values($citados);
    }

    /** Número repetido engana (o contato 7 e a loja 7): no corpo do pedido, o nome do campo tem de combinar com a tabela. */
    private function campoFalaDaTabela(string $campo, string $tabela): bool
    {
        if ($campo[0] === '{' || in_array($campo, ['id', 'ids'], true)) {
            return true;
        }
        $nome = Str::singular(preg_replace(['/_ids?$/', '/^selected_/'], '', $campo));
        if ($nome === 'row') {
            return true;
        }
        $outros = ['customer' => 'contacts', 'supplier' => 'contacts', 'cliente' => 'contacts', 'fornecedor' => 'contacts', 'location' => 'business_locations', 'transfer_location' => 'business_locations',
            'venda' => 'transactions', 'sale' => 'transactions', 'sell' => 'transactions', 'purchase' => 'transactions', 'conta_bancaria' => 'fin_contas_bancarias', 'conta' => 'accounts', 'tax' => 'tax_rates', 'produto' => 'products'];

        return ($outros[$nome] ?? null) === $tabela || str_ends_with($tabela, Str::plural($nome)) || str_ends_with($tabela, $nome.'s');
    }

    private function empresaDe(string $tabela, int $id): ?int
    {
        [$t, $i] = $this->dona($tabela, $id) ?? [null, 0];

        return $t === null ? null : (int) DB::table($t)->where('id', $i)->value('business_id');
    }

    /** A linha que diz de que empresa é: a própria, ou a que a linha pertence (item da venda → venda). @return ?array{string, int} */
    private function dona(string $tabela, int $id): ?array
    {
        $esquema = DB::getSchemaBuilder();
        if ($esquema->hasColumn($tabela, 'business_id')) {
            return DB::table($tabela)->where('id', $id)->exists() ? [$tabela, $id] : null;
        }
        foreach ($this->pais($tabela) as [$coluna, $pai]) {
            $doPai = (int) DB::table($tabela)->where('id', $id)->value($coluna);
            if ($doPai > 0 && $esquema->hasColumn($pai, 'business_id')) {
                return [$pai, $doPai];
            }
        }

        return null;
    }

    /** @return list<array{string, string}> coluna e tabela de quem esta linha é parte (apaga junto) */
    private function pais(string $tabela): array
    {
        static $pais = [];

        return $pais[$tabela] ??= array_map(fn ($l) => [$l->c, $l->p], DB::select("select k.column_name c, k.referenced_table_name p from information_schema.key_column_usage k
            join information_schema.referential_constraints r on r.constraint_schema = k.constraint_schema and r.constraint_name = k.constraint_name and r.table_name = k.table_name
            where k.table_schema = database() and k.table_name = ? and r.delete_rule = 'CASCADE' and k.referenced_table_name not in ('business', 'users', 'contacts', 'business_locations')
            order by k.column_name = 'transaction_id' desc, k.referenced_table_name in ('products', 'variations')", [$tabela]));
    }

    /** @return list<array{string, int}> as linhas que passaram a ser da 99 */
    private function passarParaA99(string $tabela, int $id, string $campo): array
    {
        $this->seededSupportClientTenant();
        [$t, $i] = $this->dona($tabela, $id);
        DB::table($t)->where('id', $i)->update(['business_id' => 99]);
        $alheias = [[$tabela, $id], [$t, $i]];
        foreach ($this->pais($t) as [$coluna, $pai]) {
            $doPai = (int) DB::table($t)->where('id', $i)->value($coluna);
            if ($doPai > 0 && DB::getSchemaBuilder()->hasColumn($pai, 'business_id')) {
                DB::table($pai)->where('id', $doPai)->update(['business_id' => 99]);
                $alheias[] = [$pai, $doPai];
            }
        }

        // O registro da URL vai com o que é dele (o cliente com as contas dele): sozinho, seria um caso que não existe.
        foreach ($campo[0] === '{' ? $this->colunasDeLigacao() : [] as [$filha, $coluna]) {
            $dele = $this->campoFalaDaTabela($coluna, $t) || str_ends_with(Str::plural(substr($coluna, 0, -3)), "_{$t}") || ($filha === $t && preg_match('/(^|_)(parent|pai)_id$/', $coluna));
            // Tabela que só aceita linha nova (trilha de auditoria) fica como está.
            $dele && rescue(fn () => DB::table($filha)->where($coluna, $i)->where('business_id', 98)->update(['business_id' => 99]), null, false);
        }

        return $alheias;
    }

    /** @return list<array{string, string}> tabela com empresa e a coluna que liga a outra */
    private function colunasDeLigacao(): array
    {
        static $todas = null; // o esquema não muda no meio dos testes

        return $todas ??= array_map(fn ($l) => [$l->t, $l->c], DB::select("select c.table_name t, c.column_name c from information_schema.columns c
            join information_schema.columns e on e.table_schema = c.table_schema and e.table_name = c.table_name and e.column_name = 'business_id'
            join information_schema.tables b on b.table_schema = c.table_schema and b.table_name = c.table_name and b.table_type = 'BASE TABLE'
            where c.table_schema = database() and c.column_name like '%\\_id' and c.column_name <> 'business_id' and c.data_type in ('int', 'bigint') and c.table_name not in ('users', 'roles')"));
    }

    /**
     * @param  list<array{string, array<string, mixed>}>  $mexidas
     * @param  list<array{string, int}>  $alheias
     */
    private function usaODaOutra(array $mexidas, array $alheias): bool
    {
        foreach ($mexidas as [$tabela, $linha]) {
            foreach ($alheias as [$dela, $id]) {
                if ($tabela === $dela && (int) ($linha['id'] ?? 0) === $id) {
                    return true;
                }
                foreach ($linha as $coluna => $valor) {
                    if (str_ends_with($coluna, '_id') && (int) $valor === $id && $this->campoFalaDaTabela($coluna, $dela)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }
}
