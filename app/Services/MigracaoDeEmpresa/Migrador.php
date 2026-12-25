<?php

declare(strict_types=1);

namespace App\Services\MigracaoDeEmpresa;

use App\Services\Acesso\RegrasDaEmpresa;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Move os dados de uma empresa do grupo para outra: cada linha troca de `business_id` e mantém o id, então título, baixa,
 * cliente e mensagem continuam ligados e nada se repete. Tudo numa transação só: ou vai inteiro, ou não vai nada.
 *
 * SUPERADMIN: cruza duas empresas de propósito (ADR 0093). Todo UPDATE leva o business_id da origem ou do destino no WHERE;
 * nenhuma outra empresa é lida nem gravada. A lista de volta fica em `empresa_migracao_itens`.
 */
final class Migrador
{
    private const VIVAS = ['trialing', 'active', 'paused', 'past_due'];

    private Mapa $mapa;

    private int $migracaoId = 0;

    /** @var array<string, mixed> */
    private array $regras;

    /**
     * @param array{contatos?: array<int|string, int>, usuarios?: array<int|string, string|null>} $decisoes
     *   contatos: id no destino => id na origem, para o documento que se repete na origem;
     *   usuarios: id do usuário ativo => papel no destino (sem o `#empresa`), ou null para ficar na origem.
     */
    public function __construct(private readonly int $origem, private readonly int $destino, private readonly array $decisoes = [])
    {
        $this->regras = (array) config('migracao_empresa');
        $this->mapa = new Mapa($this->regras);
    }

    /**
     * Só leitura: o que vai, o que fica e o que impede.
     *
     * @return array{tabelas: list<array{tabela: string, origem: int, destino: int, acao: string}>, clientes: int, impedimentos: list<string>, avisos: list<string>}
     */
    public function prever(): array
    {
        $tabelas = $impedimentos = $avisos = [];
        foreach ($this->mapa->tabelas as $t => $pk) {
            $n = $this->da($t, $this->origem)->count();
            if ($n === 0) {
                continue;
            }
            $fica = $this->mapa->fica($t);
            $tabelas[] = ['tabela' => $t, 'origem' => $n, 'destino' => $this->da($t, $this->destino)->count(), 'acao' => $fica ? 'fica' : 'vai'];
            if ($fica) {
                continue;
            }
            if ($pk === null) {
                $impedimentos[] = "{$t}: {$n} linhas sem chave primária simples. Falta dizer se fica.";
            }
            if (isset($this->mapa->travadas[$t])) {
                $impedimentos[] = "{$t}: {$n} linhas, e um gatilho do banco pode recusar a troca de empresa.";
            }
            if ($t !== 'contacts' && ! $this->resolveColisao($t)) {
                foreach ($this->mapa->unicas[$t] as $indice => $colunas) {
                    if (($c = $this->colisoes($t, $colunas)->count()) > 0) {
                        $impedimentos[] = "{$t}: {$c} linhas repetem a chave única {$indice} do destino.";
                    }
                }
            }
        }

        [$pares, $duvidas] = $this->clientesNasDuas();
        array_push($impedimentos, ...$duvidas);

        $ativas = $this->da('rb_subscriptions', $this->origem)->whereNull('deleted_at')->whereIn('status', ['active', 'trialing', 'past_due'])->count();
        if ($ativas > 0) {
            $impedimentos[] = "rb_subscriptions: {$ativas} assinaturas ativas na origem passariam a gerar fatura e boleto no destino. Pause ou encerre antes.";
        }
        foreach ($this->da('users', $this->origem)->where('user_type', 'user')->where('status', 'active')->where('allow_login', 1)->whereNull('deleted_at')->pluck('id') as $id) {
            if (! array_key_exists((int) $id, $this->decisoes['usuarios'] ?? [])) {
                $impedimentos[] = "users: falta o papel do usuário {$id} no destino.";
            }
        }
        foreach ($this->decisoes['usuarios'] ?? [] as $id => $papel) {
            if ($papel !== null && $this->papel((string) $papel) === null) {
                $impedimentos[] = "roles: o papel \"{$papel}\" ainda não existe no destino.";
            }
        }
        if ($this->contasDeBoleto($this->origem)->exists() && $this->contaQueEmite() === null) {
            $impedimentos[] = 'fin_contas_bancarias: o destino não tem conta própria com credencial ativa para emitir boleto.';
        }
        if ((int) config('app.saas_owner_business_id') === $this->destino) {
            $impedimentos[] = 'SAAS_OWNER_BUSINESS_ID aponta para o destino: as mensalidades deixariam de lançar título.';
        }
        if ((int) config('constants.operator_business_id') !== $this->destino) {
            $avisos[] = "No dia, trocar OPERATOR_BUSINESS_ID para {$this->destino} e pôr {$this->origem} em SUPPORT_EXCLUDED_BUSINESS_IDS.";
        }
        if (! app(RegrasDaEmpresa::class)->vale('conferir_leituras', $this->destino)) {
            $avisos[] = 'A regra conferir_leituras está desligada no destino: relatório de itens, estoque e lucro abrem para quem é só do atendimento.';
        }
        $avisos[] = 'As chaves liga/desliga e os ajustes da empresa não vão: conferir business.common_settings, módulos ligados, fin_recursos e as chaves por empresa.';

        return ['tabelas' => $tabelas, 'clientes' => count($pares), 'impedimentos' => array_values(array_unique($impedimentos)), 'avisos' => $avisos];
    }

    /**
     * Move, confere e grava. Com $gravar = false desfaz tudo no fim (ensaio).
     *
     * @return array{migracao: int|null, movidas: array<string, int>, ficaram: array<string, int>, resumo: array<string, int>}
     */
    public function mover(bool $gravar): array
    {
        $previsao = $this->prever();
        if ($previsao['impedimentos'] !== []) {
            throw new MigracaoRecusada($previsao['impedimentos']);
        }

        DB::beginTransaction();
        try {
            // Duas migrações ao mesmo tempo trocariam a lista de volta uma da outra.
            if (DB::table('business')->whereIn('id', [$this->origem, $this->destino])->lockForUpdate()->count() !== 2) {
                throw new MigracaoRecusada(['As duas empresas precisam existir.']);
            }
            $conferencia = new Conferencia($this->mapa, $this->origem, $this->destino);
            $antes = $conferencia->foto();
            $this->migracaoId = (int) DB::table('empresa_migracoes')->insertGetId([
                'origem_id' => $this->origem, 'destino_id' => $this->destino, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $resumo = ['clientes_unidos' => $this->unirClientes()];
            $resumo['assinaturas_repetidas_encerradas'] = $this->encerrarAssinaturasRepetidas();
            $resumo['usuarios_com_papel_novo'] = $this->trocarPapeis();
            $this->prepararBoleto();
            $resumo['chaves_da_carga_trocadas'] = $this->trocarChavesDaCarga();
            $this->seguirNumeracao();
            $this->soMensalidadeNaRegua();

            $movidas = $ficaram = [];
            foreach ($previsao['tabelas'] as ['tabela' => $t, 'acao' => $acao]) {
                if ($acao === 'vai') {
                    $movidas[$t] = $this->moverTabela($t);
                }
                if (($n = $this->da($t, $this->origem)->count()) > 0) {
                    $ficaram[$t] = $n;
                }
            }

            $erros = $conferencia->comparar($antes, $conferencia->foto(), $movidas);
            if ($erros !== []) {
                throw new MigracaoRecusada($erros);
            }
            DB::table('empresa_migracoes')->where('id', $this->migracaoId)->update(['resumo' => json_encode($resumo + ['movidas' => $movidas])]);
            $resumo['de_quem_ficou_para_quem_foi'] = $conferencia->deQuemFicou();
            $gravar ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        return ['migracao' => $gravar ? $this->migracaoId : null, 'movidas' => array_filter($movidas), 'ficaram' => $ficaram, 'resumo' => $resumo];
    }

    private function da(string $tabela, int $empresa): Builder
    {
        return DB::table($tabela)->where("{$tabela}.business_id", $empresa);
    }

    private function resolveColisao(string $tabela): bool
    {
        return in_array($tabela, $this->regras['colisao_fica'], true) || in_array($tabela, $this->regras['colisao_funde'], true)
            || isset($this->regras['colisao_sufixo'][$tabela]) || isset($this->regras['colisao_herda'][$tabela]);
    }

    /** Linhas da origem (o) que repetem, no destino (d), a chave única dada. @param list<string> $colunas */
    private function colisoes(string $tabela, array $colunas): Builder
    {
        return DB::table("{$tabela} as o")->join("{$tabela} as d", function ($j) use ($colunas): void {
            $j->where('d.business_id', $this->destino);
            foreach (array_diff($colunas, ['business_id']) as $c) {
                $j->on("o.{$c}", '=', "d.{$c}");
            }
        })->where('o.business_id', $this->origem);
    }

    private function moverTabela(string $t): int
    {
        $pk = (string) $this->mapa->tabelas[$t];
        $sufixo = $this->regras['colisao_sufixo'][$t] ?? null;
        $ficam = [];
        if ($t === 'contacts') {
            $this->soltarDocumentoDeCadastroApagado();
        }
        foreach ($t === 'contacts' ? [] : $this->mapa->unicas[$t] as $colunas) {
            foreach ($this->colisoes($t, $colunas)->get(["o.{$pk} as o", "d.{$pk} as d"]) as $par) {
                if ($sufixo !== null) {
                    $atual = (string) DB::table($t)->where($pk, $par->o)->value($sufixo);
                    $this->valor($t, $par->o, [$sufixo => "{$atual}-E{$this->origem}"]);

                    continue;
                }
                if (in_array($t, $this->regras['colisao_funde'], true)) {
                    $this->reapontar($t, (int) $par->o, (int) $par->d, $this->origem);
                }
                if (($herda = $this->regras['colisao_herda'][$t] ?? []) !== []) {
                    $daOrigem = (array) DB::table($t)->where($pk, $par->o)->first($herda);
                    $this->valor($t, $par->d, array_filter($daOrigem, static fn (mixed $v): bool => $v !== null));
                }
                $ficam[] = $par->o;
            }
        }
        foreach ($t === 'users' ? array_keys($this->decisoes['usuarios'] ?? [], null, true) : [] as $id) {
            $ficam[] = $id;
        }
        // Um padrão por empresa: vale o do destino.
        if ($this->mapa->tem($t, 'is_default') && $this->da($t, $this->destino)->where('is_default', 1)->exists()) {
            foreach ($this->da($t, $this->origem)->where('is_default', 1)->pluck($pk) as $id) {
                $this->valor($t, $id, ['is_default' => 0]);
            }
        }

        $vao = $this->da($t, $this->origem)->whereNotIn($pk, $ficam);
        DB::table('empresa_migracao_itens')->insertUsing(['migracao_id', 'tipo', 'tabela', 'registro_id'],
            (clone $vao)->selectRaw("?, 'empresa', ?, `{$pk}`", [$this->migracaoId, $t]));

        return $vao->update(['business_id' => $this->destino] + $this->mapa->semMexerNaData($t));
    }

    /**
     * Clientes com o mesmo CPF/CNPJ nas duas empresas.
     *
     * @return array{0: array<int, int>, 1: list<string>} id no destino => id na origem, e o que precisa de decisão
     */
    private function clientesNasDuas(): array
    {
        $porDoc = [];
        foreach ([$this->origem, $this->destino] as $empresa) {
            foreach ($this->da('contacts', $empresa)->whereNull('deleted_at')->select(['id', 'cpf_cnpj', 'tax_number'])->orderBy('id')->cursor() as $c) {
                $doc = preg_replace('/\D/', '', (string) ($c->cpf_cnpj ?: $c->tax_number));
                if (in_array(strlen((string) $doc), [11, 14], true) && ! preg_match('/^(\d)\1+$/', (string) $doc)) {
                    $porDoc[$doc][$empresa][] = (int) $c->id;
                }
            }
        }
        $pares = $duvidas = [];
        foreach ($porDoc as $dos) {
            foreach ($dos[$this->destino] ?? [] as $d) {
                $o = $dos[$this->origem] ?? [];
                $escolhido = $this->decisoes['contatos'][$d] ?? null;
                if ($o === []) {
                    continue;
                }
                if (count($dos[$this->destino]) > 1) {
                    $duvidas[] = "contacts: o documento do cliente {$d} se repete no próprio destino.";
                } elseif ($escolhido !== null && in_array((int) $escolhido, $o, true)) {
                    $pares[$d] = (int) $escolhido;
                } elseif (count($o) === 1) {
                    $pares[$d] = $o[0];
                } else {
                    $duvidas[] = "contacts: o cliente {$d} do destino tem ".count($o).' cadastros na origem ('.implode(', ', $o).'). Falta escolher.';
                }
            }
        }

        return [$pares, $duvidas];
    }

    private function unirClientes(): int
    {
        [$pares] = $this->clientesNasDuas();
        foreach ($pares as $doDestino => $daOrigem) {
            $novo = (array) DB::table('contacts')->where('id', $doDestino)->first();
            $antigo = (array) DB::table('contacts')->where('id', $daOrigem)->first();
            $this->reapontar('contacts', $doDestino, $daOrigem, $this->destino);

            // O cadastro repetido sai de uso, sem ser apagado, e solta o documento, que é único por empresa.
            $this->valor('contacts', $doDestino, ['deleted_at' => now()->toDateTimeString(), 'tax_number' => null, 'legacy_id' => null]);
            $campos = [];
            foreach ($this->regras['cliente_prevalece_destino'] as $c) {
                if (($novo[$c] ?? null) !== null && $novo[$c] !== '') {
                    $campos[$c] = $novo[$c];
                }
            }
            foreach ($this->regras['cliente_completa'] as $c) {
                if (($antigo[$c] ?? null) === null && ($novo[$c] ?? null) !== null) {
                    $campos[$c] = $novo[$c];
                }
            }
            $this->valor('contacts', $daOrigem, $campos);
        }

        return count($pares);
    }

    /** A chave única do documento também conta cadastro apagado. */
    private function soltarDocumentoDeCadastroApagado(): void
    {
        foreach ($this->colisoes('contacts', ['business_id', 'tax_number'])->get(['o.id as o', 'o.deleted_at as ao', 'd.id as d', 'd.deleted_at as ad']) as $par) {
            if ($par->ao === null && $par->ad === null) {
                throw new MigracaoRecusada(["contacts: os clientes {$par->o} e {$par->d} têm o mesmo documento e não foram unidos."]);
            }
            $this->valor('contacts', $par->ao !== null ? $par->o : $par->d, ['tax_number' => null]);
        }
    }

    /** Quem aponta para $de passa a apontar para $para, só dentro de $empresa. */
    private function reapontar(string $pai, int $de, int $para, int $empresa): void
    {
        foreach ($this->mapa->vinculos as ['tabela' => $t, 'coluna' => $c, 'pai' => $p]) {
            if ($p !== $pai) {
                continue;
            }
            // Tabela filha sem business_id: o id apontado já é de uma empresa só.
            $q = DB::table($t)->where($c, $de)->when($this->mapa->tem($t, 'business_id'), fn (Builder $q) => $q->where('business_id', $empresa));
            if ($this->mapa->tem($t, 'id')) {
                foreach ($q->pluck('id') as $id) {
                    $this->valor($t, $id, [$c => $para]);
                }
            } elseif ($q->exists()) {
                throw new MigracaoRecusada(["{$t}.{$c}: sem coluna id, não dá para guardar a volta."]);
            }
        }
        if ($pai === 'contacts') {
            foreach (['media' => 'model', 'document_and_notes' => 'notable'] as $t => $m) {
                foreach ($this->da($t, $empresa)->where("{$m}_type", 'App\\Contact')->where("{$m}_id", $de)->pluck('id') as $id) {
                    $this->valor($t, $id, ["{$m}_id" => $para]);
                }
            }
        }
    }

    /** O mesmo cliente não pode sair com duas assinaturas vivas: vale a do destino, e a da origem vira histórico. */
    private function encerrarAssinaturasRepetidas(): int
    {
        $doDestino = $this->da('rb_subscriptions', $this->destino)->whereNull('deleted_at')->whereIn('status', self::VIVAS)->select('contact_id');
        $ids = $this->da('rb_subscriptions', $this->origem)->whereNull('deleted_at')->whereIn('status', self::VIVAS)->whereIn('contact_id', $doDestino)->pluck('id');
        foreach ($ids as $id) {
            $this->valor('rb_subscriptions', $id, ['status' => 'canceled', 'canceled_at' => now()->toDateTimeString()]);
        }

        return count($ids);
    }

    private function papel(string $nome): ?int
    {
        $id = $this->da('roles', $this->destino)->where('name', "{$nome}#{$this->destino}")->value('id');

        return $id === null ? null : (int) $id;
    }

    /** O papel `Nome#empresa` não vale na outra empresa. Permissão avulsa também cai: só as de loja ficam. */
    private function trocarPapeis(): int
    {
        $n = 0;
        $usuario = \App\User::class;
        foreach ($this->da('users', $this->origem)->pluck('id') as $id) {
            $temDecisao = array_key_exists((int) $id, $this->decisoes['usuarios'] ?? []);
            $papel = $this->decisoes['usuarios'][(int) $id] ?? null;
            if ($temDecisao && $papel === null) {
                continue; // fica na origem
            }
            $avulsas = DB::table('model_has_permissions')->where('model_type', $usuario)->where('model_id', $id)
                ->whereIn('permission_id', DB::table('permissions')->where('name', '<>', 'access_all_locations')->where('name', 'not like', 'location.%')->select('id'));
            foreach (['model_has_roles' => DB::table('model_has_roles')->where('model_type', $usuario)->where('model_id', $id), 'model_has_permissions' => $avulsas] as $t => $q) {
                foreach ((clone $q)->get() as $linha) {
                    $this->item('apagada', $t, $id, null, json_encode($linha));
                }
                $q->delete();
            }
            if ($papel !== null) {
                $linha = ['role_id' => $this->papel((string) $papel), 'model_type' => $usuario, 'model_id' => $id];
                DB::table('model_has_roles')->insert($linha);
                $this->item('criada', 'model_has_roles', $id, null, json_encode($linha));
                $n++;
            }
        }

        return $n;
    }

    private function contasDeBoleto(int $empresa): Builder
    {
        return $this->da('fin_contas_bancarias', $empresa)->where('ativo_para_boleto', 1)->whereNull('deleted_at');
    }

    private function contaQueEmite(): ?int
    {
        $id = $this->contasDeBoleto($this->destino)->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('payment_gateway_credentials as c')
            ->where('c.business_id', $this->destino)->where('c.ativo', 1)
            ->where(fn (Builder $w) => $w->whereColumn('c.conta_bancaria_id', 'fin_contas_bancarias.account_id')->orWhereColumn('c.id', 'fin_contas_bancarias.payment_gateway_credential_id'))
        )->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** `ContaBancaria::paraBoleto()` pega a conta de menor id: as da origem, mais antigas, tomariam o lugar da conta do destino. */
    private function prepararBoleto(): void
    {
        foreach ($this->contasDeBoleto($this->origem)->pluck('id') as $id) {
            $this->valor('fin_contas_bancarias', $id, ['ativo_para_boleto' => 0]);
        }
        foreach ($this->da('payment_gateway_credentials', $this->origem)->where('ativo', 1)->pluck('id') as $id) {
            $this->valor('payment_gateway_credentials', $id, ['ativo' => 0]);
        }
    }

    /**
     * A carga do Delphi (scripts/legacy-migration/import-financeiro.py) reconhece a baixa que já lançou por uma chave que leva o
     * número da empresa. Sem trocar, a próxima carga no destino não acharia as baixas e lançaria de novo.
     */
    private function trocarChavesDaCarga(): int
    {
        $n = 0;
        foreach (['leg', 'est', 'perda'] as $tipo) {
            $linhas = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('b.business_id', $this->origem)
                ->where('b.idempotency_key', 'like', "{$tipo}-{$this->origem}-%")->whereNotNull('t.legacy_id')->select(['b.id', 'b.idempotency_key as chave', 't.legacy_id']);
            foreach ($linhas->lazyById(2000, 'b.id', 'id') as $l) {
                if ($l->chave === self::chaveDaCarga($tipo, $this->origem, (string) $l->legacy_id)) {
                    $this->valor('fin_titulo_baixas', $l->id, ['idempotency_key' => self::chaveDaCarga($tipo, $this->destino, (string) $l->legacy_id)], ['idempotency_key' => $l->chave]);
                    $n++;
                }
            }
        }

        return $n;
    }

    /** Igual a `chave_baixa`, `chave_estorno` e `chave_perda` do importador. */
    public static function chaveDaCarga(string $tipo, int $empresa, string $legacyId): string
    {
        $chave = "{$tipo}-{$empresa}-{$legacyId}";
        $prefixo = "{$tipo}-{$empresa}-h";

        return strlen($chave) <= 36 ? $chave : $prefixo.substr(sha1($legacyId), 0, 36 - strlen($prefixo));
    }

    /** O CNPJ é o mesmo: o destino segue do maior número já usado, senão a Sefaz recusa número repetido. */
    private function seguirNumeracao(): void
    {
        $empresas = DB::table('business')->whereIn('id', [$this->origem, $this->destino])->get()->keyBy('id');
        $campos = [];
        foreach (['ultimo_numero_nfe', 'ultimo_numero_nfce', 'ultimo_numero_cte'] as $c) {
            $da = (int) ($empresas[$this->origem]->{$c} ?? 0);
            if ($this->mapa->tem('business', $c) && $da > (int) ($empresas[$this->destino]->{$c} ?? 0)) {
                $campos[$c] = $da;
            }
        }
        $this->valor('business', $this->destino, $campos);

        foreach ($this->da('reference_counts', $this->origem)->get() as $r) {
            $la = $this->da('reference_counts', $this->destino)->where('ref_type', $r->ref_type)->first();
            if ($la === null) {
                $id = DB::table('reference_counts')->insertGetId(['ref_type' => $r->ref_type, 'ref_count' => $r->ref_count, 'business_id' => $this->destino, 'created_at' => now(), 'updated_at' => now()]);
                $this->item('criada', 'reference_counts', $id, null, json_encode(['id' => $id]));
            } elseif ((int) $r->ref_count > (int) $la->ref_count) {
                $this->valor('reference_counts', $la->id, ['ref_count' => $r->ref_count]);
            }
        }
    }

    /** Os títulos antigos chegam em aberto: sem isto a régua lembraria cliente que é ou foi cobrado pelo Delphi. */
    private function soMensalidadeNaRegua(): void
    {
        $ajustes = (array) json_decode((string) DB::table('business')->where('id', $this->destino)->value('common_settings'), true);
        $ajustes['financeiro_regua_so_mensalidade'] = true;
        $this->valor('business', $this->destino, ['common_settings' => json_encode($ajustes)]);

        // Mensalidade antiga da origem também tem origem `recurring`, e pode já ter sido paga no outro sistema.
        foreach ($this->da('fin_titulos', $this->origem)->where('origem', 'recurring')->whereIn('status', ['aberto', 'parcial'])->get(['id', 'metadata']) as $t) {
            $this->valor('fin_titulos', $t->id, ['metadata' => json_encode(['migrado_da_empresa' => $this->origem] + (array) json_decode((string) $t->metadata, true))], ['metadata' => $t->metadata]);
        }
    }

    /** @param array<string, mixed> $campos @param array<string, mixed>|null $antes */
    private function valor(string $tabela, int|string $id, array $campos, ?array $antes = null): void
    {
        if ($campos === []) {
            return;
        }
        $pk = $this->mapa->tabelas[$tabela] ?? 'id';
        $antes ??= (array) DB::table($tabela)->where($pk, $id)->first(array_keys($campos));
        foreach ($campos as $c => $v) {
            $this->item('valor', $tabela, $id, $c, $antes[$c] === null ? null : (string) $antes[$c], $v === null ? null : (string) $v);
        }
        DB::table($tabela)->where($pk, $id)->update($campos + $this->mapa->semMexerNaData($tabela));
    }

    private function item(string $tipo, string $tabela, int|string $id, ?string $coluna, ?string $antes, ?string $depois = null): void
    {
        DB::table('empresa_migracao_itens')->insert([
            'migracao_id' => $this->migracaoId, 'tipo' => $tipo, 'tabela' => $tabela, 'registro_id' => (string) $id,
            'coluna' => $coluna, 'antes' => $antes, 'depois' => $depois,
        ]);
    }
}
