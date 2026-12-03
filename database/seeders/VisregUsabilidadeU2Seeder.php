<?php

namespace Database\Seeders;

use App\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Modules\Clinica\Contracts\RegistroProfissional;
use Modules\Clinica\Entities\Atendimento;
use Modules\Clinica\Entities\Consulta;
use Modules\Clinica\Entities\Membro;
use Modules\Clinica\Entities\Rascunho;
use Modules\Clinica\Services\CriarClinica;
use Modules\Clinica\Services\NiveisDaClinica;
use RuntimeException;

/**
 * Fixtures do E2E do PR U2 (usabilidade do associado, da clínica e da plataforma). Cada teste tem os
 * SEUS dados, para nenhum depender da ordem nem do que outro gravou:
 *
 *  - `vitrine`  → clínica fictícia com uma pessoa em cada um dos 5 níveis, 6 pacientes, consultas de
 *                 hoje, um atendimento e um rascunho. Só LIDA (menus, busca, grade, axe, letra e toque);
 *  - `agenda`   → clínica só da recepção cronometrada (U2-04 grava consultas nela);
 *  - `registro` → clínica só do profissional cronometrado (U2-05 grava o atendimento e o rascunho);
 *  - `portal`   → associado fictício no biz=1 com link + PIN, pedido na etapa 3 e documentos (U2-03, só lido);
 *  - `plataforma` → usuário `visreg_u2_plataforma` no biz=1, posto em ADMINISTRATOR_USERNAMES só no
 *                 e2e-gate (o visual-regression não muda).
 *
 * As clínicas nascem pelo MESMO serviço do cadastro público ({@see CriarClinica}), no plano Grátis do
 * VisregClinicaC4Seeder (rode depois dele). Nenhum dado real: "Fictícia", celulares 48 90000-XXXX, CPF
 * inventado. Grava os ids em `storage/app/e2e/usabilidade-u2.json` (gitignored). Nunca em produção.
 */
class VisregUsabilidadeU2Seeder extends Seeder
{
    private const ARQUIVO = 'e2e/usabilidade-u2.json';

    private const SENHA = 'visreg-secret-not-for-prod';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': seeder de fixture com senha pública NÃO roda em produção (APP_ENV=production).');
        }
        if (! Schema::hasTable('clinica_consultas') || ! Schema::hasTable('assoc_portal_tokens') || ! class_exists(CriarClinica::class)) {
            $this->command?->info('U2 ausente: sem fixture.');

            return;
        }
        if (! DB::table('packages')->where('name', 'Clínica Grátis (E2E)')->exists()) {
            throw new RuntimeException(static::class.': rode o VisregClinicaC4Seeder antes (plano Grátis da clínica).');
        }

        $vitrine = $this->clinica('Vitrine', ['profissional' => 'fisio', 'supervisionado' => 'medicina', 'recepcao' => null, 'leitura' => 'medicina']);
        $pacientes = $this->pacientes($vitrine['biz'], 6);
        $this->movimento($vitrine, $pacientes);

        $agenda = $this->clinica('Agenda', ['recepcao' => null, 'profissional' => 'psicologia']);
        $this->pacientes($agenda['biz'], 2);

        $registro = $this->clinica('Registro', []);
        $doRegistro = $this->pacientes($registro['biz'], 1);
        // SUPERADMIN: fixture — a consulta de hoje põe o paciente no "Hoje" do profissional.
        Consulta::withoutGlobalScopes()->create(['business_id' => $registro['biz'], 'contact_id' => $doRegistro[0], 'profissional_user_id' => $registro['usuarios']['responsavel_tecnico'],
            'inicio' => now()->addHours(2), 'duracao_min' => 50, 'situacao' => Consulta::MARCADA, 'marcada_por' => $registro['usuarios']['responsavel_tecnico']]);

        $destino = storage_path('app/'.self::ARQUIVO);
        File::ensureDirectoryExists(dirname($destino));
        File::put($destino, json_encode([
            'vitrine' => ['biz' => $vitrine['biz'], 'usuarios' => $vitrine['usuarios'], 'paciente' => $pacientes[0], 'paciente_nome' => 'Pessoa Fictícia U2 01'],
            'agenda' => ['biz' => $agenda['biz'], 'recepcao' => $agenda['usuarios']['recepcao']],
            'registro' => ['biz' => $registro['biz'], 'profissional' => $registro['usuarios']['responsavel_tecnico'], 'paciente' => $doRegistro[0]],
            'portal' => $this->portal(),
            'plataforma' => ['user_id' => $this->plataforma()],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<string, string|null>  $equipe  nível → profissão (null = Recepção)
     * @return array{biz: int, usuarios: array<string, int>}
     */
    private function clinica(string $rotulo, array $equipe): array
    {
        $s = substr(uniqid(), -6);
        $r = app(CriarClinica::class)->cadastrar([
            'clinica' => "Clínica Fictícia {$rotulo}", 'cidade' => 'Florianópolis', 'uf' => 'SC', 'nome' => "Dra. Fictícia {$rotulo}",
            'email' => "u2.rt.{$s}@example.test", 'usuario' => "u2_rt_{$s}", 'senha' => self::SENHA, 'profissao' => 'medicina',
            'numero' => '9'.random_int(10000, 99999), 'uf_conselho' => 'SC', 'aceite' => true,
        ]);
        $biz = (int) $r['business_id'];
        $usuarios = ['responsavel_tecnico' => (int) $r['user_id']];
        $nomes = ['profissional' => 'Profissional', 'supervisionado' => 'Estagiária', 'recepcao' => 'Recepção', 'leitura' => 'Consulta'];
        foreach ($equipe as $nivel => $profissao) {
            $u = User::create_user(['surname' => '', 'first_name' => ($nomes[$nivel] ?? 'Pessoa').' Fictícia', 'last_name' => $rotulo,
                'username' => "u2_{$nivel}_{$s}", 'email' => "u2.{$nivel}.{$s}@example.test", 'password' => self::SENHA, 'language' => 'pt']);
            $u->business_id = $biz;
            $u->save();
            // SUPERADMIN: fixture grava na clínica fictícia que acabou de nascer.
            Membro::withoutGlobalScopes()->create(['business_id' => $biz, 'user_id' => (int) $u->id, 'profissao' => $profissao,
                'supervisor_user_id' => $nivel === 'supervisionado' ? $usuarios['responsavel_tecnico'] : null]);
            app(NiveisDaClinica::class)->definir($u, $nivel, $biz);
            if ($profissao !== null) {
                app(RegistroProfissional::class)->cadastrar($biz, $u, $profissao, '8'.random_int(10000, 99999), 'SC');
            }
            $usuarios[$nivel] = (int) $u->id;
        }

        return ['biz' => $biz, 'usuarios' => $usuarios];
    }

    /** @return list<int> contatos (pacientes) fictícios da clínica */
    private function pacientes(int $biz, int $n): array
    {
        $ids = [];
        for ($i = 1; $i <= $n; $i++) {
            $ids[] = (int) DB::table('contacts')->insertGetId([
                'business_id' => $biz, 'type' => 'customer', 'name' => sprintf('Pessoa Fictícia U2 %02d', $i),
                'mobile' => sprintf('489000%05d', 20000 + $biz * 10 + $i), 'tax_number' => sprintf('000.000.%03d-%02d', $biz % 1000, $i),
                'contact_status' => 'active', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    /** Consultas de hoje, um atendimento e um rascunho na clínica vitrine — a grade com dado de verdade. */
    private function movimento(array $c, array $pacientes): void
    {
        $biz = $c['biz'];
        $u = $c['usuarios'];
        foreach ([[9, 0, $u['profissional']], [10, 1, $u['responsavel_tecnico']], [14, 2, null]] as [$hora, $p, $prof]) {
            // SUPERADMIN: fixture grava na clínica fictícia.
            Consulta::withoutGlobalScopes()->create(['business_id' => $biz, 'contact_id' => $pacientes[$p], 'profissional_user_id' => $prof,
                'inicio' => now()->setTime($hora, 0), 'duracao_min' => 50, 'situacao' => Consulta::MARCADA, 'marcada_por' => $u['recepcao']]);
        }
        // SUPERADMIN: idem.
        Atendimento::withoutGlobalScopes()->create(['business_id' => $biz, 'contact_id' => $pacientes[0], 'user_id' => $u['responsavel_tecnico'],
            'profissao' => 'medicina', 'atendido_em' => now()->subWeek()->toDateString(), 'evolucao' => 'Evolução fictícia da fixture U2.',
            'situacao' => Atendimento::VALIDO]);
        // SUPERADMIN: idem.
        Rascunho::withoutGlobalScopes()->create(['business_id' => $biz, 'user_id' => $u['responsavel_tecnico'], 'contact_id' => $pacientes[1],
            'evolucao' => 'Rascunho fictício da fixture U2.']);
    }

    /** @return array{token: string, pin: string} associado fictício com área no biz=1 (VisregAssociacoesPortalSeeder liga o pacote). */
    private function portal(): array
    {
        $associacao = DB::table('assoc_associacoes')->insertGetId([
            'business_id' => 1, 'nome' => 'Associação Fictícia U2', 'cidade' => 'Florianópolis', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $contato = DB::table('contacts')->insertGetId([
            'business_id' => 1, 'type' => 'customer', 'name' => 'Ana Fictícia U2 '.substr(uniqid(), -4),
            'mobile' => '48900004444', 'contact_status' => 'active', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $modelo = 'Modules\\Associacoes\\Entities\\Associada';
        // SUPERADMIN: fixture do CI grava no biz=1 do VisregTenantSeeder.
        $associada = $modelo::withoutGlobalScopes()->create([
            'business_id' => 1, 'associacao_id' => $associacao, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
        ]);
        foreach (['associada', 'whatsapp'] as $f) {
            DB::table('assoc_consentimentos')->insert([
                'business_id' => 1, 'associada_id' => $associada->id, 'finalidade' => $f,
                'versao' => (string) config('associacoes.consentimento_versoes.'.$f), 'concedido_em' => now()->subMonth(), 'canal' => 'cadastro',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        app('Modules\\Associacoes\\Services\\PedidoDeCarteirinha')->registrar(1, (int) $associada->id, 3, null);
        // SUPERADMIN: idem — recarrega com a situação default do banco (ativa).
        $link = app('Modules\\Associacoes\\Services\\PortalAssociadaService')->emitir($modelo::withoutGlobalScopes()->findOrFail($associada->id), 1);

        return ['token' => $link['token'], 'pin' => $link['pin']];
    }

    /** Usuário da plataforma no biz=1 (a operadora). Superadmin pelo ADMINISTRATOR_USERNAMES do e2e-gate. */
    private function plataforma(): int
    {
        $id = DB::table('users')->where('username', 'visreg_u2_plataforma')->value('id');
        if ($id === null) {
            $id = DB::table('users')->insertGetId([
                'user_type' => 'user', 'surname' => '', 'first_name' => 'Plataforma', 'last_name' => 'Fictícia',
                'username' => 'visreg_u2_plataforma', 'email' => 'visreg_u2_plataforma@example.test', 'password' => Hash::make(self::SENHA),
                'language' => 'pt', 'business_id' => 1, 'status' => 'active', 'allow_login' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $papel = DB::table('roles')->where('name', 'Admin#1')->where('guard_name', 'web')->value('id');
            if ($papel !== null) {
                DB::table('model_has_roles')->insert(['role_id' => $papel, 'model_type' => User::class, 'model_id' => $id]);
            }
        }

        return (int) $id;
    }
}
