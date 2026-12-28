<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Business;
use App\User;
use App\Utils\Util;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Contracts\Role as RoleContract;

/** Grava na auditoria o que mudou no acesso e na configuração da empresa, com antes e depois. */
final class RegistroDeAcesso
{
    /** Chaves que a auditoria nunca guarda; vira "alterado". */
    private const SEGREDO = '/senha|password|secret|segredo|token|api_?key|pin|auth|certificad/i';

    /** Marca no pedido que a exportação já foi registrada, para não sair duas vezes. */
    public const EXPORTACAO = 'acesso.exportacao_registrada';

    public function __construct(private readonly Util $util) {}

    /** @return array<string, mixed> */
    public function daPessoa(User $u): array
    {
        $u = User::query()->with('roles')->find($u->id) ?? $u;
        $lojas = $u->permitted_locations((int) $u->business_id);

        return [
            'situacao' => (string) $u->status,
            'entra_no_sistema' => (bool) $u->allow_login,
            'usuario' => (string) $u->username,
            'funcao' => (string) preg_replace('/#\d+$/', '', (string) optional($u->roles->first())->name),
            'lojas' => $lojas === 'all' ? 'todas' : implode(',', (array) $lojas),
        ];
    }

    /** @return array<string, mixed> */
    public function daFuncao(RoleContract $r): array
    {
        return [
            'nome' => (string) preg_replace('/#\d+$/', '', (string) DB::table('roles')->where('id', $r->id)->value('name')),
            'permissoes' => DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('rp.role_id', $r->id)->orderBy('p.name')->pluck('p.name')->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $antes
     * @param  array<string, mixed>  $depois
     */
    public function mudou(Model|RoleContract $sobre, string $acao, array $antes, array $depois, int $businessId): void
    {
        [$velho, $novo] = $this->diferenca($antes, $depois);
        if ($velho === [] && $novo === []) {
            return;
        }

        $this->util->activityLog($sobre, $acao, null, ['old' => $velho, 'attributes' => $novo], false, $businessId);
    }

    /**
     * Fato sem antes e depois (link gerado, cópia baixada, planilha exportada).
     *
     * @param  array<string, mixed>  $detalhe
     */
    public function aconteceu(Model $sobre, string $acao, int $businessId, array $detalhe = []): void
    {
        if ($acao === 'dados_exportados') {
            request()->attributes->set(self::EXPORTACAO, true);
        }
        $this->util->activityLog($sobre, $acao, null, $detalhe === [] ? [] : ['attributes' => $detalhe], false, $businessId);
    }

    /** O que o cadastro era quando foi excluído. */
    public function excluiu(Model $registro): void
    {
        $era = $this->abrirJson(array_filter($registro->getAttributes(), fn ($v) => $v !== null && $v !== ''));
        unset($era['created_at'], $era['updated_at'], $era['deleted_at']);
        foreach (array_keys($era) as $campo) {
            if (preg_match(self::SEGREDO, (string) $campo)) {
                $era[$campo] = 'oculto';
            }
        }
        $this->util->activityLog($registro, 'excluido', null, ['old' => $era], false, (int) $registro->getAttribute('business_id') ?: null);
    }

    /** Configuração da empresa: chame depois do save(), com os atributos de antes. */
    public function daEmpresa(Business $empresa, array $antes): void
    {
        $antes = $this->abrirJson($antes);
        $depois = $this->abrirJson($empresa->getAttributes());
        unset($antes['updated_at'], $depois['updated_at']);

        $this->mudou($empresa, 'configuracao_alterada', $antes, $depois, (int) $empresa->id);
    }

    /**
     * @param  array<string, mixed>  $atributos
     * @return array<string, mixed>
     */
    private function abrirJson(array $atributos): array
    {
        $plano = [];
        foreach ($atributos as $campo => $valor) {
            $json = is_string($valor) && in_array($valor[0] ?? '', ['{', '['], true) ? json_decode($valor, true) : null;
            if (is_array($json) && ! array_is_list($json)) {
                foreach ($json as $k => $v) {
                    $plano[$campo.'.'.$k] = $v;
                }
            } else {
                $plano[$campo] = is_array($json) ? $json : $valor;
            }
        }

        return $plano;
    }

    /**
     * @param  array<string, mixed>  $antes
     * @param  array<string, mixed>  $depois
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function diferenca(array $antes, array $depois): array
    {
        $velho = $novo = [];
        foreach (array_keys($antes + $depois) as $k) {
            $a = $antes[$k] ?? null;
            $d = $depois[$k] ?? null;
            if ($this->igual($a, $d)) {
                continue;
            }
            $segredo = (bool) preg_match(self::SEGREDO, (string) $k);
            $velho[$k] = $segredo ? 'oculto' : $a;
            $novo[$k] = $segredo ? 'alterado' : $d;
        }

        return [$velho, $novo];
    }

    /** null, '' e 0 vindos do formulário não são mudança; número é comparado como número. */
    private function igual(mixed $a, mixed $b): bool
    {
        if (is_array($a) || is_array($b)) {
            return json_encode($a) === json_encode($b);
        }
        if (is_numeric($a) && is_numeric($b)) {
            return (float) $a === (float) $b;
        }

        return (string) $a === (string) $b;
    }
}
