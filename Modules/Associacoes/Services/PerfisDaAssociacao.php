<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Associacoes\Entities\Associacao;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Perfis prontos da associação. Com a função ligada, quem tem um perfil abre só a parte dele; quem não
 * tem perfil nenhum (a presidência, por exemplo) continua como antes. Também cuida do acesso de quem
 * deixa a diretoria.
 */
final class PerfisDaAssociacao
{
    public const PERFIS = [
        'secretaria' => ['rotulo' => 'Secretaria', 'abre' => ['associacoes/associadas', 'associacoes/assembleias', 'associacoes/documentos', 'associacoes/processos', 'associacoes/gestao/associados', 'associacoes/gestao/assembleias', 'associacoes/gestao/eventos']],
        'tesouraria' => ['rotulo' => 'Tesouraria', 'abre' => ['associacoes/mensalidades', 'associacoes/gestao/contas', 'associacoes/gestao/doacoes']],
        'projetos' => ['rotulo' => 'Projetos', 'abre' => ['captacao', 'associacoes/atividades', 'associacoes/relatorios', 'associacoes/gestao/voluntarios']],
        'saude' => ['rotulo' => 'Saúde', 'abre' => ['associacoes/associadas', 'associacoes/para-o-associado']],
    ];

    /** Partes de dinheiro e de saúde dentro da lista de associados: só do perfil dono. */
    private const SO_DO_DONO = ['#^associacoes/associadas/\d+/mensalidade#' => 'tesouraria', '#^associacoes/associadas/\d+/(laudo|dossie|profissionais|carteirinha)#' => 'saude'];

    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    public function barra(?Authenticatable $u, Request $r): bool
    {
        $biz = (int) $r->session()->get('user.business_id');
        if ($u === null || ! $this->funcoes->ligada($biz, 'associacoes', 'perfis') || $u->hasRole('Admin#'.$biz)) {
            return false;
        }
        $meus = array_values(array_filter(array_keys(self::PERFIS), fn ($p) => $u->checkPermissionTo(self::permissao($p), 'web')));
        $caminho = trim($r->path(), '/');
        if ($meus === [] || $caminho === 'associacoes' || $caminho === 'associacoes/gestao') {
            return false;
        }
        foreach (self::SO_DO_DONO as $padrao => $dono) {
            if (preg_match($padrao, $caminho) === 1) {
                return ! in_array($dono, $meus, true);
            }
        }
        foreach ($meus as $p) {
            foreach (self::PERFIS[$p]['abre'] as $x) {
                if ($caminho === $x || str_starts_with($caminho, $x.'/')) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function permissao(string $perfil): string
    {
        return 'associacoes.perfil.'.$perfil;
    }

    /** Cria os quatro papéis, prontos para dar a alguém em Usuários. Papel que já existe não é mexido. @return int quantos criou */
    public function criarPapeis(int $businessId): int
    {
        $n = 0;
        foreach (self::PERFIS as $p => $d) {
            $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR, self::permissao($p)];
            if ($p === 'projetos') {
                $perms = array_merge($perms, ['captacao.access', 'captacao.editar']);
            }
            foreach ($perms as $x) {
                Permission::findOrCreate($x, 'web');
            }
            $papel = Role::query()->firstOrCreate(['name' => 'Associação '.$d['rotulo'].'#'.$businessId, 'guard_name' => 'web'], ['business_id' => $businessId, 'is_default' => 0]);
            if ($papel->wasRecentlyCreated) {
                $papel->syncPermissions($perms);
                $n++;
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $n;
    }

    /**
     * Quem estava na diretoria e saiu. Com a função ligada perde a entrada; sem ela, só é mostrado.
     * Nunca corta quem está gravando nem o dono da empresa.
     *
     * @param  list<array{cargo?: string, nome?: string}>  $antes
     * @return array{cortados: list<string>, ficaram: list<string>}
     */
    public function aoTrocarDiretoria(Associacao $a, array $antes, int $autorId): array
    {
        $chave = fn ($n) => trim((string) preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii((string) $n))));
        $novos = array_map(fn ($m) => $chave(data_get($m, 'nome', '')), (array) $a->diretoria);
        $saiu = array_values(array_diff(array_filter(array_map(fn ($m) => $chave($m['nome'] ?? ''), $antes)), $novos));
        $out = ['cortados' => [], 'ficaram' => []];
        if ($saiu === []) {
            return $out;
        }
        $biz = (int) $a->business_id;
        $dono = (int) \Illuminate\Support\Facades\DB::table('business')->where('id', $biz)->value('owner_id');
        $corta = $this->funcoes->ligada($biz, 'associacoes', 'corta_acesso');
        foreach (User::query()->where('business_id', $biz)->where('allow_login', 1)->get(['id', 'first_name', 'last_name']) as $u) {
            $nome = trim($u->first_name.' '.$u->last_name);
            if (! in_array($chave($nome), $saiu, true)) {
                continue;
            }
            if ($corta && ! in_array((int) $u->id, [$autorId, $dono], true)) {
                User::query()->whereKey($u->id)->update(['allow_login' => 0]);
                Trilha::registrar($biz, (int) $a->id, 'usuario', (int) $u->id, 'perdeu_acesso', null, ['motivo' => 'saiu da diretoria'], $autorId);
                $out['cortados'][] = $nome;
            } else {
                $out['ficaram'][] = $nome;
            }
        }

        return $out;
    }
}
