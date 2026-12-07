<?php

declare(strict_types=1);

namespace Modules\Clinica\Tests\Support;

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Mockery;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Clinica\Contracts\RegistroProfissional;
use Modules\Clinica\Entities\Membro;
use Modules\Clinica\Services\NiveisDaClinica;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal;
use Modules\Superadmin\Entities\Package;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Fixtures do PR C4 (ADR 0474). Tudo fictício: nomes "Fixture", números de conselho inventados,
 * empresas que nascem e somem com a transação do teste. A associação é a 98 (tenant canônico,
 * ADR 0358); cada clínica é uma empresa NOVA, criada pelo mesmo cadastro público da produção.
 */
final class ClinicaFixtures
{
    public const PACOTES = ['clinica_module', 'linhacuidado_module', 'nucleopaciente_module', 'associacoes_module'];

    /** Pacote do plano Grátis da clínica (preço zero) + permissões que o cadastro padrão de empresa usa. */
    public static function ambiente(): void
    {
        foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        Package::create([
            'name' => 'Clínica Grátis (fixture)', 'description' => 'fixture', 'location_count' => 0, 'user_count' => 0,
            'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years', 'interval_count' => 99, 'trial_days' => 0,
            'price' => 0, 'created_by' => 1, 'is_active' => 1,
            'custom_permissions' => ['clinica_module' => '1', 'linhacuidado_module' => '1', 'nucleopaciente_module' => '1'],
        ]);
        $fake = Mockery::mock(ModuleUtil::class)->makePartial();
        $fake->shouldReceive('hasThePermissionInSubscription')
            ->andReturnUsing(fn ($biz, $perm) => in_array($perm, self::PACOTES, true) && ! in_array((int) $biz, $GLOBALS['clinica_sem_pacote'] ?? [], true));
        app()->instance(ModuleUtil::class, $fake);
    }

    /** Registro do conselho FALSO (sem o C3): conferido para todos, menos os ids em `$GLOBALS['clinica_nao_conferidos']`. */
    public static function conselhoFalso(): void
    {
        app()->instance(RegistroProfissional::class, new class implements RegistroProfissional
        {
            public function cadastrar(int $businessId, Authenticatable $user, string $profissao, string $numero, string $uf): string
            {
                return 'ativo';
            }

            public function podeEscrever(Authenticatable $user, string $profissao, int $businessId): bool
            {
                return ! in_array((int) $user->getAuthIdentifier(), $GLOBALS['clinica_nao_conferidos'] ?? [], true);
            }

            public function motivo(Authenticatable $user, string $profissao, int $businessId): string
            {
                return 'Registro do conselho não conferido (fixture).';
            }
        });
    }

    /** @return array<string, mixed> */
    public static function dadosCadastro(array $o = []): array
    {
        $u = substr(uniqid(), -7);

        return array_replace([
            'clinica' => "Clínica Fixture {$u}", 'cidade' => 'Cidade Fixture', 'uf' => 'SC', 'nome' => 'Profissional Fixture',
            'email' => "prof.{$u}@exemplo.test", 'usuario' => "prof.{$u}", 'senha' => 'senha-fixture-123', 'profissao' => 'medicina',
            'numero' => '000'.random_int(1000, 9999), 'uf_conselho' => 'SC', 'aceite' => true,
        ], $o);
    }

    /** Cria a clínica pelo cadastro público; devolve empresa e dono. */
    public static function cadastrar(TestCase $t, array $o = []): array
    {
        $d = self::dadosCadastro($o);
        $t->post('/cadastro/profissional', $d)->assertSessionHasNoErrors()->assertRedirect(route('login.vivafibro'));
        $user = User::query()->where('username', $d['usuario'])->firstOrFail();

        return ['biz' => (int) $user->business_id, 'user' => $user, 'dados' => $d];
    }

    /** Pessoa da equipe com um nível (direto pelo serviço, sem a tela). */
    public static function membro(int $biz, string $nivel, ?string $profissao = 'medicina', ?int $supervisor = null): User
    {
        $user = User::factory()->create(['business_id' => $biz]);
        // SUPERADMIN: fixture grava na clínica do teste.
        Membro::withoutGlobalScopes()->create(['business_id' => $biz, 'user_id' => $user->id, 'profissao' => $nivel === 'recepcao' ? null : $profissao, 'supervisor_user_id' => $supervisor]);
        app(NiveisDaClinica::class)->garantirPapeis($biz);
        app(NiveisDaClinica::class)->definir($user, $nivel, $biz);

        return User::query()->findOrFail($user->id);
    }

    /**
     * O paciente (no portal, PIN já aceito) convida e o profissional cria a clínica pelo link.
     *
     * @param  array<string, bool>  $permissoes
     * @return array{biz: int, user: User, contato: int, compartilhamento: int, token: string}
     */
    public static function clinicaIndicada(TestCase $t, string $portalToken, array $permissoes = [], array $o = []): array
    {
        $r = $t->postJson("/associacoes/m/{$portalToken}/profissionais/convites", [
            'nome' => 'Dra. Fixture', 'canal' => 'email', 'contato' => 'dra.'.uniqid().'@exemplo.test',
            'permissoes' => $permissoes + ['ver_etapas' => true, 'ver_documentos' => true, 'ver_evolucao' => true, 'escrever_plano' => true],
        ]);
        $r->assertCreated();
        $token = basename((string) $r->json('link'));
        $nova = self::cadastrar($t, ['token' => $token] + $o);
        $comp = DB::table('np_compartilhamentos')->where('destino_business_id', $nova['biz'])->first();

        return ['biz' => $nova['biz'], 'user' => $nova['user'], 'contato' => (int) $comp->destino_contact_id, 'compartilhamento' => (int) $comp->id, 'token' => $token];
    }

    /** Sai do usuário logado (para o próximo cadastro público, que é só para visitante). */
    public static function sair(TestCase $t): void
    {
        auth()->guard('web')->logout();
        app('auth')->forgetGuards();
    }

    public static function como(TestCase $t, User $user, int $biz): void
    {
        $t->actingAs($user);
        session(['user.business_id' => $biz, 'user' => ['business_id' => $biz, 'id' => $user->id]]);
    }

    /**
     * Associado com área na empresa dada, já com o PIN aceito na sessão. A área abre pelo link do app do
     * paciente (ADR 0488; o link antigo da área saiu em 2026-12-05): o token é o do app e o PIN aceito é
     * o do núcleo (`SessaoDoPortal`), o mesmo que o `POST /paciente/{token}/pin` grava.
     *
     * @return array{associada: Associada, token: string, contato: int, pin: string}
     */
    public static function associadoNoPortal(int $biz, int $userId, string $nome = 'Maria Fixture da Silva'): array
    {
        // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
        $assoc = Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Fixture '.uniqid(), 'cidade' => 'Cidade Fixture']);
        $contato = (int) DB::table('contacts')->insertGetId([
            'business_id' => $biz, 'type' => 'customer', 'name' => $nome.' '.substr(uniqid(), -4),
            'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // SUPERADMIN: idem.
        $a = Associada::withoutGlobalScopes()->create(['business_id' => $biz, 'associacao_id' => $assoc->id, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString()]);
        // SUPERADMIN: idem.
        ConsentimentoAssociada::withoutGlobalScopes()->create(['business_id' => $biz, 'associada_id' => $a->id, 'finalidade' => 'associada',
            'versao' => (string) config('associacoes.consentimento_versoes.associada'), 'concedido_em' => now(), 'canal' => 'cadastro']);
        // SUPERADMIN: idem.
        $a = Associada::withoutGlobalScopes()->findOrFail($a->id);
        $emitido = app(LinkDoAppDaAssociada::class)->emitir($a);
        $linha = app(AcessoDoPortal::class)->resolver($emitido['token']);
        if ($linha === null) {
            throw new \RuntimeException('Fixture: o link do app não abriu (pacote do app desligado na empresa?).');
        }
        session([app(SessaoDoPortal::class)->chave($linha) => true]);

        return ['associada' => $a, 'token' => $emitido['token'], 'contato' => $contato, 'pin' => $emitido['pin']];
    }
}