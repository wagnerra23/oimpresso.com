<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Fixture do E2E C4-08 (PR C4 · ADR 0474): o paciente convida pelo celular, o profissional aceita,
 * registra o primeiro atendimento e o paciente vê a etapa atualizada.
 *
 * Cria, no biz=1 do VisregTenantSeeder: um associado fictício com link + PIN da área (pelo Service
 * real, que só devolve o PIN em claro uma vez) e o pedido da carteirinha na etapa 3. Liga o plano
 * Grátis da clínica (pacote de preço zero com `clinica_module`, `linhacuidado_module` e
 * `nucleopaciente_module`) e marca os três módulos como instalados — a clínica nasce no próprio
 * E2E, pelo cadastro público. Grava token, PIN e se o C3 (conselho conferido) está presente em
 * `storage/app/e2e/clinica-c4.json` (gitignored). Sem o C3, ninguém escreve no prontuário: o spec
 * se pula até o #11838 entrar.
 *
 * Rode depois do VisregAssociacoesPortalSeeder (que liga `associacoes_module` no biz=1). Nunca em produção.
 */
class VisregClinicaC4Seeder extends Seeder
{
    private const ARQUIVO = 'e2e/clinica-c4.json';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': seeder de fixture NAO roda em producao (APP_ENV=production).');
        }
        if (! Schema::hasTable('np_convites_profissional') || ! Schema::hasTable('clinica_clinicas') || ! Schema::hasTable('assoc_portal_tokens')) {
            $this->command?->info('C4 ausente: sem fixture.');

            return;
        }
        if (! DB::table('business')->where('id', 1)->exists()) {
            throw new RuntimeException(static::class.': biz=1 ausente — rode o VisregTenantSeeder antes.');
        }

        // A clínica nasce pelo cadastro padrão de empresa, que dá ao papel Caixa estas permissões.
        foreach (['sell.view', 'sell.create', 'sell.update', 'sell.delete', 'access_all_locations', 'view_cash_register', 'close_cash_register'] as $p) {
            \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
        }
        foreach (['clinica', 'nucleopaciente', 'linhacuidado', 'associacoes'] as $modulo) {
            if (! DB::table('system')->where('key', $modulo.'_version')->exists()) {
                DB::table('system')->insert(['key' => $modulo.'_version', 'value' => '0.1.0']);
            }
        }
        if (! DB::table('packages')->where('name', 'Clínica Grátis (E2E)')->exists()) {
            DB::table('packages')->insert([
                'name' => 'Clínica Grátis (E2E)', 'description' => 'fixture do E2E C4', 'location_count' => 0, 'user_count' => 0,
                'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years', 'interval_count' => 99, 'trial_days' => 0,
                'price' => 0, 'created_by' => 1, 'is_active' => 1, 'sort_order' => 99, 'is_private' => 0,
                'custom_permissions' => json_encode(['clinica_module' => '1', 'linhacuidado_module' => '1', 'nucleopaciente_module' => '1']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $associacao = DB::table('assoc_associacoes')->insertGetId([
            'business_id' => 1, 'nome' => 'Associação E2E C4 '.uniqid(), 'cidade' => 'Cidade E2E', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $contato = DB::table('contacts')->insertGetId([
            'business_id' => 1, 'type' => 'customer', 'name' => 'Paciente E2E Indica '.substr(uniqid(), -4),
            'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $modelo = 'Modules\\Associacoes\\Entities\\Associada';
        // SUPERADMIN: fixture do CI grava no biz=1 do VisregTenantSeeder.
        $associada = $modelo::withoutGlobalScopes()->create([
            'business_id' => 1, 'associacao_id' => $associacao, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
        ]);
        DB::table('assoc_consentimentos')->insert([
            'business_id' => 1, 'associada_id' => $associada->id, 'finalidade' => 'associada',
            'versao' => (string) config('associacoes.consentimento_versoes.associada'), 'concedido_em' => now()->subMonth(), 'canal' => 'cadastro',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        app('Modules\\Associacoes\\Services\\PedidoDeCarteirinha')->registrar(1, (int) $associada->id, 3, null);
        // SUPERADMIN: idem — recarrega com a situação default do banco (ativa).
        $link = app('Modules\\Associacoes\\Services\\PortalAssociadaService')->emitir($modelo::withoutGlobalScopes()->findOrFail($associada->id), 1);

        $destino = storage_path('app/'.self::ARQUIVO);
        File::ensureDirectoryExists(dirname($destino));
        File::put($destino, json_encode([
            'token' => $link['token'],
            'pin' => $link['pin'],
            'c3' => class_exists('Modules\\LinhaCuidado\\Services\\Profissional\\ConferenciaDoConselho'),
        ], JSON_PRETTY_PRINT));
    }
}