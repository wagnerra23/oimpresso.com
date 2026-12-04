<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Três empresas de ASSOCIAÇÃO fictícias para o E2E do espaço da associação (PR U1 · ADR 0475).
 *
 *  - biz 97 · "Associação Exemplo Viva (fictícia)": diretoria, estatuto, 12 associados fictícios com
 *    etapas da carteirinha, aceites, um link de portal e uma assembleia marcada — para a grade de telas
 *    com dado (U1-08/U1-10) e para a ficha única;
 *  - biz 96 · "Associação Exemplo Nova (fictícia)": só a ficha, sem ninguém — para o cadastro cronometrado
 *    (U1-05) e a importação (U1-04), que gravam associados nela;
 *  - biz 95 · "Associação Exemplo Recém-criada (fictícia)": só a ficha, sem ninguém, e nenhum teste grava
 *    nela — para as telas vazias (U1-07) e o primeiro uso guiado (U1-03). Separada da 96 para esses dois
 *    não dependerem da ordem: no retry do grupo serial a 96 já tem os associados que U1-05/U1-04 gravaram.
 *
 * As três têm assinatura com o pacote Associações E a flag `espaco_associacao` (a configuração que liga
 * o espaço, sem `if` de empresa no código). Os ids dos usuários vão para
 * `storage/app/e2e/espaco-associacao.json` (gitignored, só no runner), lido por
 * e2e/associacao/espaco-associacao.spec.ts. Sem o módulo (antes do PR U1) não grava nada e o spec se pula.
 *
 * Nenhum dado real: nomes "Pessoa Fictícia NN" e celulares 48 90000-XXXX. Nunca roda em produção.
 * Idempotente: re-rodar não duplica.
 */
class VisregEspacoAssociacaoSeeder extends Seeder
{
    public const BIZ_CHEIA = 97;

    public const BIZ_VAZIA = 96;

    public const BIZ_RECEM = 95;

    private const ARQUIVO = 'e2e/espaco-associacao.json';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': seeder de fixture com senha publica NAO roda em producao (APP_ENV=production).');
        }
        if (! Schema::hasTable('assoc_associacoes') || ! class_exists(\App\Services\Espaco\EspacoDaEmpresa::class)) {
            $this->command?->info('Espaço da associação ausente: sem fixture.');

            return;
        }
        if (! DB::table('system')->where('key', 'associacoes_version')->exists()) {
            DB::table('system')->insert(['key' => 'associacoes_version', 'value' => '0.1.0']);
        }

        $cheia = $this->empresa(self::BIZ_CHEIA, 'Associação Exemplo Viva (fictícia)', 'visreg_assoc_viva');
        $vazia = $this->empresa(self::BIZ_VAZIA, 'Associação Exemplo Nova (fictícia)', 'visreg_assoc_nova');
        $recem = $this->empresa(self::BIZ_RECEM, 'Associação Exemplo Recém-criada (fictícia)', 'visreg_assoc_recem');
        $associado = $this->povoar($cheia['ficha']);

        $destino = storage_path('app/'.self::ARQUIVO);
        File::ensureDirectoryExists(dirname($destino));
        File::put($destino, json_encode([
            'cheia' => ['user_id' => $cheia['user'], 'associado_id' => $associado],
            'vazia' => ['user_id' => $vazia['user']],
            'nova' => ['user_id' => $recem['user']],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * `protected` (com papelAdmin e assinatura): o VisregJornadaAssociadoSeeder reusa a mesma empresa
     * fictícia de associação, em vez de copiar o cadastro.
     *
     * @return array{user: int, ficha: int}
     */
    protected function empresa(int $biz, string $nome, string $usuario): array
    {
        if (! DB::table('business')->where('id', $biz)->exists()) {
            $moeda = DB::table('currencies')->where('code', 'BRL')->value('id') ?? DB::table('currencies')->min('id');
            DB::statement('SET FOREIGN_KEY_CHECKS = 0');
            try {
                DB::table('business')->insert(['id' => $biz, 'name' => $nome, 'currency_id' => $moeda, 'owner_id' => $biz, 'time_zone' => 'America/Sao_Paulo']);
                DB::table('users')->insert([
                    'id' => $biz, 'user_type' => 'user', 'surname' => '', 'first_name' => 'Diretoria', 'last_name' => 'Fictícia',
                    'username' => $usuario, 'email' => $usuario.'@example.test', 'password' => Hash::make('visreg-secret-not-for-prod'),
                    'language' => 'pt', 'business_id' => $biz, 'status' => 'active', 'allow_login' => 1,
                ]);
                DB::table('invoice_schemes')->insert(['id' => $biz, 'business_id' => $biz, 'name' => 'Default', 'scheme_type' => 'blank']);
                DB::table('invoice_layouts')->insert(['id' => $biz, 'business_id' => $biz, 'name' => 'Default']);
                DB::table('business_locations')->insert([
                    'id' => $biz, 'business_id' => $biz, 'name' => $nome, 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Florianópolis',
                    'zip_code' => '88000000', 'invoice_scheme_id' => $biz, 'invoice_layout_id' => $biz,
                ]);
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1');
            }
        }
        $this->papelAdmin($biz);
        $this->assinatura($biz);

        $ficha = DB::table('assoc_associacoes')->where('business_id', $biz)->value('id');
        if ($ficha === null) {
            $ficha = DB::table('assoc_associacoes')->insertGetId([
                'business_id' => $biz, 'nome' => $nome, 'sigla' => [self::BIZ_CHEIA => 'AEV', self::BIZ_VAZIA => 'AEN'][$biz] ?? 'AER',
                'cidade' => 'Florianópolis', 'uf' => 'SC', 'situacao' => 'ativa', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return ['user' => $biz, 'ficha' => (int) $ficha];
    }

    protected function papelAdmin(int $biz): void
    {
        $nome = 'Admin#'.$biz;
        $papel = DB::table('roles')->where('name', $nome)->where('guard_name', 'web')->value('id')
            ?? DB::table('roles')->insertGetId(['name' => $nome, 'guard_name' => 'web', 'business_id' => $biz]);
        if (! DB::table('model_has_roles')->where('role_id', $papel)->where('model_id', $biz)->where('model_type', \App\User::class)->exists()) {
            DB::table('model_has_roles')->insert(['role_id' => $papel, 'model_type' => \App\User::class, 'model_id' => $biz]);
        }
    }

    protected function assinatura(int $biz): void
    {
        $detalhes = ['location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'associacoes_module' => '1', 'espaco_associacao' => '1'];
        $pacote = DB::table('packages')->where('name', 'E2E Espaço da associação (fixture CI)')->value('id')
            ?? DB::table('packages')->insertGetId([
                'name' => 'E2E Espaço da associação (fixture CI)', 'description' => 'Fixture do e2e-gate: pacote Associações com o espaço da associação.',
                'location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years', 'interval_count' => 10,
                'trial_days' => 0, 'price' => 0, 'custom_permissions' => json_encode(['associacoes_module' => '1', 'espaco_associacao' => '1']),
                'created_by' => 1, 'is_active' => 1, 'is_private' => 1,
            ]);
        if (DB::table('subscriptions')->where('business_id', $biz)->where('package_id', $pacote)->whereNull('deleted_at')->exists()) {
            return;
        }
        DB::table('subscriptions')->insert([
            'business_id' => $biz, 'package_id' => $pacote, 'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addYears(10)->toDateString(), 'package_price' => 0, 'package_details' => json_encode($detalhes),
            'created_id' => 1, 'paid_via' => 'offline', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** 12 associados fictícios, aceites, etapas da carteirinha, um portal e uma assembleia. */
    private function povoar(int $ficha): int
    {
        $biz = self::BIZ_CHEIA;
        $primeiro = DB::table('assoc_associadas')->where('business_id', $biz)->orderBy('id')->value('id');
        if ($primeiro !== null) {
            return (int) $primeiro;
        }
        DB::table('assoc_associacoes')->where('id', $ficha)->update([
            'diretoria' => json_encode([['cargo' => 'Presidente', 'nome' => 'Pessoa Fictícia Presidente'], ['cargo' => 'Tesoureira', 'nome' => 'Pessoa Fictícia Tesoureira']]),
            'diretoria_atualizada_em' => now()->subMonths(3)->toDateString(),
        ]);
        DB::table('assoc_documentos')->insert([
            'business_id' => $biz, 'associacao_id' => $ficha, 'tipo' => 'estatuto', 'descricao' => 'Estatuto (fictício)',
            'enviado_em' => now()->subMonths(3), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $cidades = ['Florianópolis', 'São José', 'Palhoça', 'Biguaçu'];
        $ids = [];
        for ($i = 1; $i <= 12; $i++) {
            $contato = DB::table('contacts')->insertGetId([
                'business_id' => $biz, 'type' => 'customer', 'name' => sprintf('Pessoa Fictícia %02d', $i),
                'mobile' => sprintf('4890000%04d', 1000 + $i), 'city' => $cidades[$i % 4], 'contact_status' => 'active',
                'created_by' => $biz, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids[$i] = DB::table('assoc_associadas')->insertGetId([
                'business_id' => $biz, 'associacao_id' => $ficha, 'contact_id' => $contato,
                'entrou_em' => now()->subMonths(13 - $i)->toDateString(), 'situacao' => $i === 12 ? 'desligada' : 'ativa',
                'desligada_em' => $i === 12 ? now()->subWeek()->toDateString() : null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            // 9 dos 11 ativos já deram o aceite; 2 ficam com o aceite pendente.
            if ($i <= 9) {
                foreach (['associada', 'whatsapp'] as $f) {
                    DB::table('assoc_consentimentos')->insert([
                        'business_id' => $biz, 'associada_id' => $ids[$i], 'finalidade' => $f,
                        'versao' => (string) config("associacoes.consentimento_versoes.{$f}", '1'), 'concedido_em' => now()->subMonths(2),
                        'canal' => 'cadastro', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
        if (Schema::hasTable('assoc_carteirinhas')) {
            foreach ([1 => 1, 2 => 2, 3 => 2, 4 => 4, 5 => 5, 6 => 6] as $i => $etapa) {
                app(\Modules\Associacoes\Services\PedidoDeCarteirinha::class)->registrar($biz, $ids[$i], $etapa, $i === 4 ? 'Avaliação marcada (fictícia).' : null);
            }
        }
        if (class_exists(\Modules\Associacoes\Services\PortalAssociadaService::class) && Schema::hasTable('assoc_portal_tokens')) {
            $modelo = \Modules\Associacoes\Entities\Associada::class;
            // SUPERADMIN: fixture do CI grava na empresa fictícia 97.
            app(\Modules\Associacoes\Services\PortalAssociadaService::class)->emitir($modelo::withoutGlobalScopes()->findOrFail($ids[1]), $biz);
        }
        if (Schema::hasTable('assoc_assembleias')) {
            DB::table('assoc_assembleias')->insert([
                'business_id' => $biz, 'associacao_id' => $ficha, 'tipo' => 'ordinaria', 'data' => now()->addDays(10)->setTime(14, 0),
                'local' => 'Sede da associação (fictícia)', 'pauta' => 'Prestação de contas e planejamento.', 'situacao' => 'convocada',
                'created_by' => $biz, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return (int) $ids[1];
    }
}
