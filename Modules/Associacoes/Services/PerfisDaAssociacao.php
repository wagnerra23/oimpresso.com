<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        'secretaria' => ['rotulo' => 'Secretaria', 'abre' => ['associacoes/associadas', 'associacoes/assembleias', 'associacoes/documentos', 'associacoes/processos', 'associacoes/associados', 'associacoes/gestao/associados', 'associacoes/gestao/associados.csv', 'associacoes/gestao/categorias', 'associacoes/gestao/dependentes', 'associacoes/gestao/exclusoes', 'associacoes/gestao/assembleias', 'associacoes/gestao/votacoes', 'associacoes/gestao/eventos', 'associacoes/gestao/inscricoes', 'associacoes/gestao/mandato', 'associacoes/gestao/cargos', 'associacoes/gestao/alimentos', 'associacoes/gestao/emprestimos', 'associacoes/gestao/contatos.json']],
        'tesouraria' => ['rotulo' => 'Tesouraria', 'abre' => ['associacoes/mensalidades', 'associacoes/gestao/contas', 'associacoes/gestao/atrasados', 'associacoes/gestao/acordos', 'associacoes/gestao/pareceres', 'associacoes/gestao/contribuicoes', 'associacoes/gestao/transparencia', 'associacoes/gestao/parcerias', 'associacoes/gestao/doacoes', 'associacoes/gestao/doadores', 'associacoes/gestao/contatos.json']],
        'projetos' => ['rotulo' => 'Projetos', 'abre' => ['captacao', 'associacoes/atividades', 'associacoes/relatorios', 'associacoes/gestao/voluntarios', 'associacoes/gestao/alimentos', 'associacoes/gestao/emprestimos', 'associacoes/gestao/parcerias', 'associacoes/gestao/contatos.json']],
        'saude' => ['rotulo' => 'Saúde', 'abre' => ['associacoes/associadas', 'associacoes/para-o-associado']],
    ];

    /** Partes de dinheiro e de saúde dentro da lista de associados: só do perfil dono. */
    private const SO_DO_DONO = ['#^associacoes/associadas/[^/]+/mensalidade#' => 'tesouraria', '#^associacoes/gestao/associados/[^/]+/(acordo|parar_mensalidade)$#D' => 'tesouraria',
        '#^associacoes/associadas/[^/]+/(laudo|dossie|profissionais|carteirinha)#' => 'saude', '#^associacoes/associados/(\d+|do-paciente)(/|$)#' => 'saude'];

    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    public function barra(?Authenticatable $u, Request $r): bool
    {
        $biz = (int) $r->session()->get('user.business_id');
        if ($u === null || ! $this->funcoes->ligada($biz, 'associacoes', 'perfis') || $u->hasRole('Admin#'.$biz)) {
            return false;
        }
        $meus = array_values(array_filter(array_keys(self::PERFIS), fn ($p) => $u->checkPermissionTo(self::permissao($p), 'web')));
        $caminho = trim($r->decodedPath(), '/');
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
     * Quem estava na diretoria e saiu. O usuário vem do cargo, quando foi ligado a ele, ou do nome igual.
     * Com a função ligada perde a entrada; sem ela, só é mostrado. Nome apenas parecido nunca corta: vira
     * aviso para alguém conferir, e quem não foi achado também é dito. Nunca corta quem está gravando nem o
     * dono da empresa.
     *
     * @param  list<array{cargo?: string, nome?: string, user_id?: int|null}>  $antes
     * @return array{cortados: list<string>, ficaram: list<string>, conferir: list<string>}
     */
    public function aoTrocarDiretoria(Associacao $a, array $antes, int $autorId): array
    {
        $chave = self::nomeSimples(...);
        $agora = (array) $a->diretoria;
        $nomes = array_map(fn ($m) => $chave(data_get($m, 'nome', '')), $agora);
        $ficou = array_filter(array_map(fn ($m) => (int) data_get($m, 'user_id', 0), $agora));
        $out = ['cortados' => [], 'ficaram' => [], 'conferir' => []];
        $saiu = array_values(array_filter($antes, fn ($m) => $chave($m['nome'] ?? '') !== '' && ! in_array($chave($m['nome'] ?? ''), $nomes, true)));
        if ($saiu === []) {
            return $out;
        }
        $biz = (int) $a->business_id;
        $dono = (int) DB::table('business')->where('id', $biz)->value('owner_id');
        $corta = $this->funcoes->ligada($biz, 'associacoes', 'corta_acesso');
        $entram = User::query()->where('business_id', $biz)->where('allow_login', 1)->get(['id', 'first_name', 'last_name'])->map(fn ($u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)])
            ->reject(fn ($u) => in_array($u['id'], $ficou, true) || in_array($chave($u['nome']), $nomes, true));
        $vistos = [];
        foreach ($saiu as $m) {
            $ligado = (int) ($m['user_id'] ?? 0);
            $certos = $entram->filter(fn ($u) => $ligado > 0 ? $u['id'] === $ligado : $chave($u['nome']) === $chave($m['nome']));
            foreach ($certos as $u) {
                if (isset($vistos[$u['id']])) {
                    continue;
                }
                $vistos[$u['id']] = true;
                if ($corta && ! in_array($u['id'], [$autorId, $dono], true)) {
                    User::query()->whereKey($u['id'])->update(['allow_login' => 0]);
                    Trilha::registrar($biz, (int) $a->id, 'usuario', $u['id'], 'perdeu_acesso', null, ['motivo' => 'saiu da diretoria'], $autorId);
                    $out['cortados'][] = $u['nome'];
                } else {
                    $out['ficaram'][] = $u['nome'];
                }
            }
            if ($ligado === 0 && $certos->isEmpty()) {
                $quase = $entram->filter(fn ($u) => ! isset($vistos[$u['id']]) && self::parecidos($u['nome'], (string) $m['nome']))->pluck('nome')->all();
                $out['conferir'][] = trim((string) $m['nome']).($quase === [] ? ' (não achei o usuário)' : ' (pode ser o usuário '.implode(' ou ', $quase).')');
            }
        }

        return $out;
    }

    /** Quem entra no sistema desta empresa, para ligar a um cargo. @return array<int, string> id → nome */
    public function usuariosQueEntram(int $businessId): array
    {
        return User::query()->where('business_id', $businessId)->where('allow_login', 1)->orderBy('first_name')->limit(500)->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($u) => [(int) $u->id => trim($u->first_name.' '.$u->last_name)])->all();
    }

    /** Mesmo primeiro nome e pelo menos um sobrenome em comum, ou um nome contido no outro. */
    public static function parecidos(string $a, string $b): bool
    {
        [$x, $y] = array_map(fn ($n) => array_values(array_filter(explode(' ', self::nomeSimples($n)), fn ($p) => ! in_array($p, ['', 'da', 'de', 'do', 'das', 'dos', 'e'], true))), [$a, $b]);
        if ($x === [] || $y === [] || $x[0] !== $y[0]) {
            return false;
        }

        return count($x) === 1 || count($y) === 1 || array_intersect(array_slice($x, 1), array_slice($y, 1)) !== [];
    }

    private static function nomeSimples(mixed $n): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii((string) $n))));
    }
}
