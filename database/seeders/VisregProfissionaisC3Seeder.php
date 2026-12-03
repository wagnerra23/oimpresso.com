<?php

namespace Database\Seeders;

use App\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fixture do e2e-gate para o C3-07 (ADR 0472 · US-LC-016/017/018): uma profissional que entra pela
 * empresa 1 e foi convidada por uma segunda associação, com um plano de cuidado lá, o CRN conferido
 * e os pacotes do LinhaCuidado e do Nutricao ligados nas duas. Grava ids em
 * `storage/app/e2e/c3-profissionais.json` (gitignored, só existe no runner); sem o arquivo o spec
 * `e2e/c3-profissional-associacoes.spec.ts` se pula.
 *
 * Dado fictício. O convite passa pelo serviço real (VinculosDoProfissional), que cria o usuário da
 * profissional na segunda associação. Nunca roda em produção. Idempotente pelo nome da associação.
 */
class VisregProfissionaisC3Seeder extends Seeder
{
    private const ARQUIVO = 'e2e/c3-profissionais.json';

    private const ASSOCIACAO = 'Associação E2E C3 (fixture)';

    private const LOGIN = 'e2e_c3_profissional';

    private const PACOTES = ['linhacuidado_module', 'nutricao_module'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': seeder de fixture NAO roda em producao (APP_ENV=production).');
        }
        foreach (['lc_vinculos_profissionais', 'lc_registros_conselho', 'nut_registros', 'fisio_patients'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->command?->info("Tabela {$t} ausente: sem fixture do C3.");

                return;
            }
        }
        if (! DB::table('business')->where('id', 1)->exists()) {
            throw new RuntimeException(static::class.': biz=1 ausente — rode o VisregTenantSeeder antes.');
        }

        foreach (['linhacuidado', 'nutricao'] as $modulo) {
            if (! DB::table('system')->where('key', "{$modulo}_version")->exists()) {
                DB::table('system')->insert(['key' => "{$modulo}_version", 'value' => '0.1.0']);
            }
        }

        $biz = $this->associacao();
        $this->ligarPacotes(1);
        $this->ligarPacotes($biz);

        // A profissional entra pela empresa 1 (login de origem).
        $origem = User::query()->where('username', self::LOGIN)->first() ?? $this->usuario(1, self::LOGIN, 'Profissional', 'E2E C3');
        $this->papel($origem, ['nutricao.access']);

        // A associação convida pelo serviço real: nasce lá o usuário da profissional.
        $gestor = User::query()->findOrFail((int) DB::table('business')->where('id', $biz)->value('owner_id'));
        // SUPERADMIN: fixture do CI, leitura do vínculo da associação de teste.
        $vinculo = \Modules\LinhaCuidado\Entities\VinculoProfissional::withoutGlobalScopes()
            ->where('business_id', $biz)->where('origem_user_id', $origem->id)->first()
            ?? app(\Modules\LinhaCuidado\Services\Profissional\VinculosDoProfissional::class)->convidar($biz, self::LOGIN, $gestor);
        $prof = User::query()->findOrFail($vinculo->user_id);
        $this->papel($prof, ['nutricao.access']);

        // Paciente, plano e equipe na associação; CRN conferido.
        $paciente = \Modules\Fisio\Tests\Support\FisioFixtures::paciente($biz, (int) $gestor->id);
        // SUPERADMIN: fixture do CI grava na associação de teste.
        $linha = \Modules\LinhaCuidado\Entities\Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
        // SUPERADMIN: idem.
        $plano = \Modules\LinhaCuidado\Entities\Plano::withoutGlobalScopes()->create([
            'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $paciente->id,
            'titulo' => 'Plano E2E C3', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
        ]);
        // SUPERADMIN: idem.
        \Modules\LinhaCuidado\Entities\Membro::withoutGlobalScopes()->create([
            'business_id' => $biz, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => 'nutricionista',
            'user_id' => $prof->id, 'conselho' => 'CRN', 'registro' => '4321', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
        ]);
        // SUPERADMIN: idem.
        \Modules\LinhaCuidado\Entities\RegistroConselho::withoutGlobalScopes()->updateOrCreate(
            ['business_id' => $biz, 'user_id' => $prof->id, 'conselho' => 'CRN'],
            ['numero' => '4321', 'uf' => 'SC', 'situacao' => 'ativo', 'conferido_em' => now(), 'fonte' => 'https://consulta.exemplo.invalid/crn', 'conferido_via' => 'fixture'],
        );

        $destino = storage_path('app/'.self::ARQUIVO);
        File::ensureDirectoryExists(dirname($destino));
        File::put($destino, json_encode([
            'origem_id' => (int) $origem->id,
            'business_id' => $biz,
            'associacao' => self::ASSOCIACAO,
            'plano_id' => (int) $plano->id,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    private function associacao(): int
    {
        $existe = DB::table('business')->where('name', self::ASSOCIACAO)->value('id');
        if ($existe) {
            return (int) $existe;
        }
        $owner = $this->usuario(null, 'e2e_c3_gestor', 'Gestora', 'E2E C3');
        $id = (int) DB::table('business')->insertGetId([
            'name' => self::ASSOCIACAO, 'currency_id' => (int) (DB::table('currencies')->value('id') ?? 1), 'owner_id' => $owner->id,
            'stop_selling_before' => 0, 'weighing_scale_setting' => '', 'certificado' => '', 'officeimpresso_numerodemaquinas' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('users')->where('id', $owner->id)->update(['business_id' => $id]);
        Role::query()->firstOrCreate(['name' => 'Admin#'.$id, 'guard_name' => 'web'], ['business_id' => $id]);
        User::query()->findOrFail($owner->id)->assignRole('Admin#'.$id);

        return $id;
    }

    private function usuario(?int $biz, string $login, string $nome, string $sobrenome): User
    {
        $u = new User;
        $u->forceFill([
            'surname' => '', 'first_name' => $nome, 'last_name' => $sobrenome, 'username' => $login,
            'email' => $login.'@exemplo.invalid', 'password' => Hash::make(Str::random(32)), 'language' => 'pt',
            'business_id' => $biz, 'user_type' => 'user', 'allow_login' => 1, 'status' => 'active',
        ])->save();

        return $u;
    }

    /** @param list<string> $permissoes */
    private function papel(User $u, array $permissoes): void
    {
        $nome = 'E2E C3#'.$u->business_id;
        $papel = Role::query()->firstOrCreate(['name' => $nome, 'guard_name' => 'web'], ['business_id' => $u->business_id]);
        foreach ($permissoes as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $papel->syncPermissions($permissoes);
        if (! $u->hasRole($nome)) {
            $u->assignRole($papel);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Liga os pacotes na assinatura ativa da empresa; sem assinatura, cria uma só para a fixture. */
    private function ligarPacotes(int $biz): void
    {
        $assinaturas = DB::table('subscriptions')->where('business_id', $biz)->where('status', 'approved')->whereNull('deleted_at')
            ->whereDate('start_date', '<=', now()->toDateString())->whereDate('end_date', '>=', now()->toDateString())->get();
        foreach ($assinaturas as $a) {
            $detalhes = (array) json_decode((string) $a->package_details, true);
            foreach (self::PACOTES as $p) {
                $detalhes[$p] = '1';
            }
            DB::table('subscriptions')->where('id', $a->id)->update(['package_details' => json_encode($detalhes)]);
        }
        if ($assinaturas->isNotEmpty()) {
            return;
        }
        $pacote = DB::table('packages')->insertGetId([
            'name' => 'E2E C3 (fixture CI) '.$biz, 'description' => 'Pacote de fixture do e2e-gate (C3).', 'location_count' => 0,
            'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years', 'interval_count' => 10,
            'trial_days' => 0, 'price' => 0, 'custom_permissions' => json_encode(array_fill_keys(self::PACOTES, '1')),
            'created_by' => 1, 'is_active' => 1, 'is_private' => 1,
        ]);
        DB::table('subscriptions')->insert([
            'business_id' => $biz, 'package_id' => $pacote, 'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addYears(10)->toDateString(), 'package_price' => 0,
            'package_details' => json_encode(['location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'name' => 'E2E C3'] + array_fill_keys(self::PACOTES, '1')),
            'created_id' => 1, 'paid_via' => 'fixture', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}