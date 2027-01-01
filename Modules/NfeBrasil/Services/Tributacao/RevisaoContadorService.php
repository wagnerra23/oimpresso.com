<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use App\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\NfeBrasil\Jobs\AvisarAjusteDoContadorJob;
use Modules\NfeBrasil\Models\NfeContadorLink;
use Modules\NfeBrasil\Models\NfeFiscalRule;
use Modules\NfeBrasil\Models\NfeRevisaoContador;
use Throwable;

/**
 * Revisão do contador (playbook Fiscal thread 15a · D-SUPORTE · D-CONTADOR).
 *
 * - Toda versão nova de regra (criada, editada pela tela, aplicada por CSV, aceita da Jana) gera
 *   uma revisão `pendente` com o que mudou. Quem chama não precisa lembrar: o model chama
 *   `registrar()` nos eventos dele e no `novaVersao()`.
 * - Aceitar exige a permissão PRÓPRIA `nfe.tributacao.aceitar`, checada direto no Spatie.
 * - Falta de aceite NÃO bloqueia nada: emissão e motor não consultam esta tabela.
 */
class RevisaoContadorService
{
    /** Campos de regra que entram no de → para. */
    public const CAMPOS = [
        'ncm', 'uf_origem', 'uf_destino', 'operacao_id', 'cfop', 'csosn', 'cst',
        'aliquota_icms', 'aliquota_pis', 'aliquota_cofins', 'aliquota_ipi', 'mva', 'fcp',
        'c_class_trib', 'cst_ibs', 'cst_cbs', 'aliquota_ibs', 'aliquota_cbs', 'valida_de',
    ];

    /** @var list<string> pilha de origem — `comOrigem()` empilha, o padrão é "manual" */
    private static array $origens = [];

    private static ?bool $tabela = null;

    private static bool $calado = false;

    /** Executa `$fn` marcando a origem das versões que ela criar (csv · jana · template). */
    public static function comOrigem(string $origem, Closure $fn): mixed
    {
        self::$origens[] = $origem;
        try {
            return $fn();
        } finally {
            array_pop(self::$origens);
        }
    }

    /** O aceite de uma proposta grava a regra que o contador acabou de aprovar: não nasce outra revisão para ele. */
    public static function semRegistrar(Closure $fn): mixed
    {
        $antes = self::$calado;
        self::$calado = true;
        try {
            return $fn();
        } finally {
            self::$calado = $antes;
        }
    }

    public static function esquecerTabela(): void
    {
        self::$tabela = null;
    }

    /**
     * Registra a revisão pendente de uma versão de regra.
     *
     * @param array<string, mixed>|null $antes atributos da versão anterior (null = regra nova)
     */
    public static function registrar(NfeFiscalRule $regra, ?array $antes, ?int $anteriorId = null): void
    {
        // Sem a migração 2026_10_07_000005 (schema de teste SQLite montado à mão) não há onde gravar.
        if (self::$calado || ! (self::$tabela ??= Schema::hasTable('nfe_revisoes_contador'))) {
            return;
        }

        $diff = [];
        foreach (self::CAMPOS as $c) {
            $de   = $antes === null ? null : self::normalizar($antes[$c] ?? null);
            $para = self::normalizar($regra->getAttribute($c));
            if ($de !== $para) {
                $diff[$c] = [$de, $para];
            }
        }
        if ($diff === []) {
            return; // ex.: só valida_ate/updated_at mudaram — não há o que conferir
        }

        NfeRevisaoContador::query()->create([
            'business_id'       => (int) $regra->business_id,
            'regra_id'          => (int) $regra->id,
            'regra_anterior_id' => $anteriorId,
            'origem'            => self::$origens === [] ? 'manual' : (string) end(self::$origens),
            'autor_id'          => auth()->id(),
            'diff'              => $diff,
            'status'            => 'pendente',
        ]);
    }

    /**
     * A natureza do produto (mercadoria ou serviço, código e fonte) também passa pelo contador: a empresa decide com a
     * nossa proposta, e ele aprova ou pede ajuste na mesma lista. Falta de aceite não trava a nota (UC-NFTR-21).
     *
     * @param array<string,mixed>|null $antes
     * @param array<string,mixed> $depois
     */
    public static function registrarNatureza(int $businessId, int $productId, ?array $antes, array $depois): void
    {
        if (! Schema::hasTable('nfe_revisoes_contador') || ! Schema::hasColumn('nfe_revisoes_contador', 'product_id')) {
            return;
        }
        $diff = [];
        foreach (['natureza', 'codigo_servico', 'fonte'] as $c) {
            $de = self::normalizar($antes[$c] ?? null);
            $para = self::normalizar($depois[$c] ?? null);
            if ($de !== $para) {
                $diff[$c] = [$de, $para];
            }
        }
        if ($diff === []) {
            return;
        }
        // O nome vai junto: a página do contador não consulta produto, venda nem cliente (UC-NFTR-23).
        $diff = ['produto' => [null, (string) DB::table('products')->where('business_id', $businessId)->where('id', $productId)->value('name')]] + $diff;
        // O que ainda esperava o contador sobre este produto ficou velho: sai da lista dele e entra o atual.
        NfeRevisaoContador::query()->withoutGlobalScopes()->where('business_id', $businessId)->where('product_id', $productId)->where('status', '!=', 'aceita')->update(['status' => 'substituida']); // SUPERADMIN: escopo no where explícito
        NfeRevisaoContador::query()->create([
            'business_id' => $businessId, 'product_id' => $productId, 'origem' => 'manual', 'autor_id' => auth()->id(), 'diff' => $diff, 'status' => 'pendente',
        ]);
    }

    /**
     * Pode aceitar? Checa a permissão DIRETO no Spatie (`hasPermissionTo`), não por `can()`.
     *
     * POR QUÊ: o `Gate::before` do `AuthServiceProvider` devolve `true` para qualquer ability
     * quando o usuário tem o papel `Admin#{business_id}`. Com `can()`, o dono da empresa
     * "aceitaria" pelo contador — exatamente o que a D-CONTADOR proíbe. `hasPermissionTo` lê só as
     * permissões do papel/usuário e não passa pelo Gate. O `AuthServiceProvider` não foi tocado.
     */
    public static function podeAceitar(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        try {
            return $user->hasPermissionTo('nfe.tributacao.aceitar');
        } catch (Throwable) {
            return false; // permissão ainda não criada no banco = ninguém tem
        }
    }

    public function aceitar(NfeRevisaoContador $r, User $user, ?string $ip): NfeRevisaoContador
    {
        $this->aceite($r, [
            'aceito_por_nome'    => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: $user->username,
            'aceito_por_email'   => $user->email,
            'aceito_por_user_id' => $user->id,
            'aceito_ip'          => $ip,
        ]);

        activity('nfe.tributacao')->causedBy($user)->performedOn($r)
            ->withProperties(['business_id' => $r->business_id, 'regra_id' => $r->regra_id])
            ->log('aceite.registrado');

        return $r;
    }

    public function pedirAjuste(NfeRevisaoContador $r, User $user, string $comentario): NfeRevisaoContador
    {
        $this->decidir($r, fn (): array => ['status' => 'ajuste_pedido', 'comentario' => $comentario]);

        activity('nfe.tributacao')->causedBy($user)->performedOn($r)
            ->withProperties(['business_id' => $r->business_id, 'regra_id' => $r->regra_id])
            ->log('aceite.ajuste_pedido');
        AvisarAjusteDoContadorJob::dispatch((int) $r->business_id, (int) $r->id, trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')), $comentario, (int) $user->id);

        return $r;
    }

    /**
     * Aceite pelo link de revisão (thread 15b): quem aceita é o contador do link — nome, e-mail e
     * CRC vêm dele, não de um usuário. O controller do link já conferiu o código e o business.
     */
    public function aceitarPeloLink(NfeRevisaoContador $r, NfeContadorLink $link, ?string $ip): NfeRevisaoContador
    {
        $this->aceite($r, [
            'aceito_por_nome'  => $link->nome,
            'aceito_por_email' => $link->email,
            'aceito_por_crc'   => $link->crc,
            'aceito_ip'        => $ip,
        ]);

        activity('nfe.tributacao')->performedOn($r)
            ->withProperties(['business_id' => $r->business_id, 'regra_id' => $r->regra_id, 'link_id' => $link->id])
            ->log('aceite.registrado');

        return $r;
    }

    public function pedirAjustePeloLink(NfeRevisaoContador $r, NfeContadorLink $link, string $comentario): NfeRevisaoContador
    {
        $this->decidir($r, fn (): array => ['status' => 'ajuste_pedido', 'comentario' => $comentario]);

        activity('nfe.tributacao')->performedOn($r)
            ->withProperties(['business_id' => $r->business_id, 'regra_id' => $r->regra_id, 'link_id' => $link->id])
            ->log('aceite.ajuste_pedido');
        AvisarAjusteDoContadorJob::dispatch((int) $r->business_id, (int) $r->id, $link->nome, $comentario, $link->criado_por);

        return $r;
    }

    /** @param array<string,mixed> $quem */
    private function aceite(NfeRevisaoContador $r, array $quem): void
    {
        $this->decidir($r, fn (): array => ['status' => 'aceita', 'aceito_em' => now()] + $quem
            // UC-NFTR-112: a proposta da IA vira regra aqui, e só aqui.
            + ($r->sugestao_id === null ? [] : ['regra_id' => PropostaDeImpostos::aplicar($r)]));
    }

    /** Trava a linha antes de decidir: clique duplo, ou duas telas, decidem uma vez só. */
    private function decidir(NfeRevisaoContador $r, Closure $campos): void
    {
        DB::transaction(function () use ($r, $campos): void {
            $status = DB::table('nfe_revisoes_contador')->where('business_id', $r->business_id)->where('id', $r->id)->lockForUpdate()->value('status');
            $r->setAttribute('status', $status);
            $this->exigirPendente($r);
            $r->forceFill($campos())->save();
        });
    }

    private function exigirPendente(NfeRevisaoContador $r): void
    {
        if ($r->status !== 'pendente') {
            throw ValidationException::withMessages(['status' => 'Esta revisão já foi decidida.']);
        }
    }

    public static function normalizar(mixed $v): mixed
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        if (is_numeric($v) && ! is_string($v)) {
            return round((float) $v, 4);
        }
        if (is_string($v) && is_numeric($v) && str_contains($v, '.')) {
            return round((float) $v, 4);
        }

        return $v === '' ? null : $v;
    }
}
