<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Services\Recursos\RecursosDoAtendimento;
use RuntimeException;

/**
 * Atendimento fictício para e2e/atendimento-painel.spec.ts (US-WA-335): um canal, uma fila, quatro
 * conversas, um contrato e um mês de números, na empresa do runner (biz=1 do VisregTenantSeeder).
 *
 * Só na lane e2e-gate, nunca em produção. O canal não tem endereço nem chave: nada sai dele. Idempotente.
 */
class VisregAtendimentoSeeder extends Seeder
{
    private const BIZ = 1;

    private const CANAL = 'Suporte (fixture CI)';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': seeder de fixture NAO roda em producao.');
        }
        // SUPERADMIN: seeder de console, empresa explícita.
        if (! Schema::hasTable('whatsapp_atendimentos') || Channel::query()->withoutGlobalScopes()->where('business_id', self::BIZ)->where('label', self::CANAL)->exists()) {
            return;
        }
        $eu = (int) DB::table('users')->where('business_id', self::BIZ)->orderBy('id')->value('id');
        $agora = now();
        $canal = Channel::query()->withoutGlobalScopes()->forceCreate(['business_id' => self::BIZ, 'channel_uuid' => (string) Str::uuid(), 'label' => self::CANAL,
            'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'display_identifier' => '+55 48 3000-0000', 'config_json' => []]);
        DB::table('channel_user_access')->insert(['business_id' => self::BIZ, 'channel_id' => $canal->id, 'user_id' => $eu, 'created_at' => $agora, 'updated_at' => $agora]);
        DB::table('whatsapp_queues')->updateOrInsert(['business_id' => self::BIZ, 'slug' => 'suporte-tecnico'],
            ['label' => 'Suporte técnico e implantação', 'trigger_tags' => '[]', 'members' => json_encode([$eu]), 'sort_order' => 9, 'created_at' => $agora, 'updated_at' => $agora]);
        $recursos = app(RecursosDoAtendimento::class);
        $recursos->definir(self::BIZ, ['contratos', 'agendar', 'prazos']);
        $recursos->ajustar(self::BIZ, ['assuntos' => ['Nota fiscal', 'Impressão'], 'formularios' => ['Nota fiscal' => ['Número da rejeição']]]);

        foreach (['Gráfica Modelo Fictícia Comunicação Visual Ltda', 'Loja Exemplo', 'Oficina Amostra', 'Cliente Fictício'] as $i => $nome) {
            $contato = DB::table('contacts')->insertGetId(['business_id' => self::BIZ, 'type' => 'customer', 'name' => $nome, 'mobile' => '', 'created_by' => $eu, 'created_at' => $agora, 'updated_at' => $agora]);
            $quando = $agora->copy()->subHours($i * 5 + 1);
            $resolvida = $i === 3;
            $c = DB::table('conversations')->insertGetId(['business_id' => self::BIZ, 'channel_id' => $canal->id, 'contact_id' => $contato, 'customer_external_id' => '9900000000000'.$i.'@lid', 'contact_name' => $nome,
                'status' => $resolvida ? 'resolved' : 'open', 'is_blocked' => false, 'queue_override' => 'suporte-tecnico', 'assigned_user_id' => $i === 1 ? $eu : null,
                'last_message_at' => $quando, 'last_inbound_at' => $quando, 'last_message_preview' => 'A nota não sai desde ontem', 'last_message_direction' => 'inbound', 'created_at' => $quando, 'updated_at' => $quando]);
            DB::table('messages')->insert(['business_id' => self::BIZ, 'conversation_id' => $c, 'direction' => 'inbound', 'provider' => 'whatsmeow', 'type' => 'text', 'body' => 'A nota não sai desde ontem', 'status' => 'received', 'created_at' => $quando]);
            DB::table('messages')->insert(['business_id' => self::BIZ, 'conversation_id' => $c, 'direction' => 'outbound', 'provider' => 'whatsmeow', 'type' => 'text', 'body' => 'Vou conferir para você.', 'status' => 'failed', 'created_at' => $quando->copy()->addMinutes(4)]);
            DB::table('whatsapp_atendimentos')->insert(['business_id' => self::BIZ, 'conversation_id' => $c, 'contact_id' => $contato, 'channel_id' => $canal->id, 'fila' => 'suporte-tecnico', 'aberto_em' => $quando,
                'responsavel_id' => $eu, 'responder_ate' => $quando->copy()->addHour(), 'resolvido_em' => $resolvida ? $agora : null, 'assunto' => $resolvida ? 'Nota fiscal' : null, 'created_at' => $quando, 'updated_at' => $quando]);
            if ($i === 0) {
                DB::table('whatsapp_contratos_de_suporte')->insert(['business_id' => self::BIZ, 'contact_id' => $contato, 'nome' => 'Suporte mensal', 'minutos_por_mes' => 600, 'prazo_minutos' => 60, 'inicio' => $agora->copy()->startOfYear()->toDateString(), 'ativo' => true, 'created_at' => $agora, 'updated_at' => $agora]);
            }
        }
    }
}
