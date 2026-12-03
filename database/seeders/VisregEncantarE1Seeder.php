<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Fixture do e2e-gate para o PR E1 · ADR 0478 (`e2e/vivafibro-e1-encantar.spec.ts`).
 *
 * POR QUE EXISTE: o spec mede no celular, com cronômetro, o cadastro pelo QR da associação (E1-01)
 * e o remarcar de um toque pelo link do lembrete (E1-06). O código da associação e o link assinado
 * da consulta nascem dos Services reais e vão para `storage/app/e2e/encantar-e1.json` (gitignored,
 * só existe no runner). Sem o arquivo, ou sem a parte do código que cada teste precisa, o spec se pula.
 *
 * DADO: tudo fictício, no biz=1 do VisregTenantSeeder. O profissional é o admin do tenant (Admin#1
 * pode tudo, então entra na equipe da agenda). Rode depois do VisregAssociacoesPortalSeeder: este
 * acrescenta `fisio_module` à MESMA assinatura ativa (uma segunda assinatura esconderia as outras).
 *
 * Nunca roda em produção (mesma trava dos outros seeders Visreg).
 */
class VisregEncantarE1Seeder extends Seeder
{
    private const ARQUIVO = 'e2e/encantar-e1.json';

    private const CADASTRO = 'Modules\\Associacoes\\Services\\CadastroPeloLink';

    private const ASSOCIACAO = 'Modules\\Associacoes\\Entities\\Associacao';

    private const TRES_TOQUES = 'Modules\\Fisio\\Services\\Agenda\\AgendaEmTresToques';

    /** Paciente fictício do E1-06 (lembrete e portal). */
    private ?\Modules\Fisio\Entities\Patient $paciente = null;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class . ': seeder de fixture NAO roda em producao (APP_ENV=production).');
        }
        if (! DB::table('business')->where('id', 1)->exists()) {
            throw new RuntimeException(static::class . ': biz=1 ausente — rode o VisregTenantSeeder antes.');
        }

        $saida = [];

        if (class_exists(self::CADASTRO) && Schema::hasColumn('assoc_associacoes', 'cadastro_codigo')) {
            $this->ligarPacote('associacoes_module', 'associacoes_version');
            $modelo = self::ASSOCIACAO;
            // SUPERADMIN: fixture do CI no biz=1 do VisregTenantSeeder, fora de request.
            $associacao = $modelo::withoutGlobalScopes()->create(['business_id' => 1, 'nome' => 'Associação E2E Encantar', 'cidade' => 'Cidade Fixture']);
            // O cartaz com o QR (tela da equipe) entra na grade do E1-10. No biz=1 (empresa da plataforma)
            // o admin só alcança a associação de que é representante (AssociacoesAcesso::associacoesVisiveis).
            // SUPERADMIN: fixture do CI no biz=1.
            \Modules\Associacoes\Entities\Representante::withoutGlobalScopes()->firstOrCreate(['business_id' => 1, 'associacao_id' => $associacao->id, 'user_id' => 1]);
            $saida['cadastro'] = ['codigo' => app(self::CADASTRO)->codigo($associacao), 'cartaz' => '/associacoes/'.$associacao->id.'/cadastro-pelo-link'];
        }

        if (class_exists(self::TRES_TOQUES) && Schema::hasTable('fisio_appointments') && Schema::hasTable('fisio_booking_settings')) {
            $this->ligarPacote('fisio_module', 'fisio_version');
            $saida['confirmacao'] = ['link' => $this->consultaParaRemarcar()];
            // E1-06 · UC-FPP-71: o mesmo paciente no app (token + PIN do portal) para contar os 3 toques do agendar.
            try {
                $saida['portal'] = $this->portalDoPaciente();
            } catch (\Throwable $e) {
                $this->command?->warn('portal E1 sem acesso: '.$e->getMessage());
            }
        }

        // E1-10 · grade visual no HEAD: as telas que o PR mudou, com dado fictício. Cada parte é
        // independente — se uma falhar, a grade sai sem ela (e o log diz qual).
        foreach (['confirmarCadastro', 'telasDaClinica', 'rubrica', 'laudo'] as $parte) {
            try {
                $saida['grade'][$parte] = $this->{$parte}($saida);
            } catch (\Throwable $e) {
                $this->command?->warn("grade E1 sem {$parte}: ".$e->getMessage());
            }
        }

        $destino = storage_path('app/' . self::ARQUIVO);
        File::ensureDirectoryExists(dirname($destino));
        File::put($destino, json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Ficha que já existia + pedido pendente com token e PIN conhecidos: a tela "confirmar" (E1-02). */
    private function confirmarCadastro(array $saida): array
    {
        $modelo = self::ASSOCIACAO;
        // SUPERADMIN: fixture do CI no biz=1.
        $associacao = $modelo::withoutGlobalScopes()->where('business_id', 1)->where('nome', 'Associação E2E Encantar')->latest('id')->firstOrFail();
        $contato = DB::table('contacts')->insertGetId([
            'business_id' => 1, 'type' => 'customer', 'name' => 'Ficha E2E Já Existia '.uniqid(), 'mobile' => '48999990011',
            'contact_status' => 'active', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $token = str_pad(\Illuminate\Support\Str::random(36), 40, 'A');
        DB::table('assoc_cadastros_pendentes')->insert([
            'business_id' => 1, 'associacao_id' => $associacao->id, 'contact_id' => $contato,
            'token_hash' => hash('sha256', $token), 'pin_hash' => \Illuminate\Support\Facades\Hash::make('2468'), 'tentativas' => 0,
            'expires_at' => now()->addHours(48), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['link' => '/associacoes/confirmar/'.$token, 'pin' => '2468'];
    }

    /** Preparo da consulta, prontuário que vai e volta e as escalas: a consulta semeada acima. */
    private function telasDaClinica(array $saida): array
    {
        // SUPERADMIN: fixture do CI no biz=1.
        $base = \Modules\Fisio\Entities\Appointment::withoutGlobalScopes()->where('business_id', 1)->latest('id')->firstOrFail();
        // Uma sessão só da grade, daqui a 4 dias (a do E1-06 é remarcada pelo próprio teste).
        $consulta = app(\Modules\Fisio\Services\Agenda\AgendaService::class)->marcar(1, [
            'patient_id' => $base->patient_id, 'professional_id' => 1, 'type_id' => $base->type_id,
            'starts_at' => Carbon::now()->addDays(4)->setTime(14, 0),
        ]);

        return [
            'preparo' => '/fisio/agenda/atendimentos/'.$consulta->id.'/preparo',
            'prontuario' => '/fisio/prontuario/'.$consulta->patient_id,
            'escalas' => app(\Modules\Fisio\Services\Jornada\EscalasPreConsulta::class)->link($consulta),
            'lembrete' => app(\Modules\Fisio\Services\Agenda\ConfirmacaoDaConsulta::class)->link($consulta),
        ];
    }

    /** Projeto com a rubrica de tecnologia pela tabela aprovada (E1-08): projeto e prestação (selo). */
    private function rubrica(array $saida): array
    {
        $this->ligarPacote('captacao_module', 'captacao_version');
        // SUPERADMIN: fixture do CI no biz=1.
        $projeto = \Modules\Captacao\Entities\Projeto::withoutGlobalScopes()->create([
            'business_id' => 1, 'titulo' => 'Projeto E2E Encantar', 'proponente_nome' => 'Associação E2E Encantar', 'tipo' => 'edital_estadual', 'situacao' => 'elaboracao',
        ]);
        app(\Modules\Captacao\Services\RubricaDeTecnologia::class)->incluir($projeto, 'associacao', 12, \App\User::query()->findOrFail(1));

        return ['projeto' => '/captacao/projetos/'.$projeto->id.'?aba=prestacao', 'prestacao' => '/captacao/prestacao?projeto='.$projeto->id];
    }

    /** Laudo conjunto com a seção do fisioterapeuta em revisão (texto fictício "da Jana"): E1-04/E1-05. */
    private function laudo(array $saida): array
    {
        $this->ligarPacote('linhacuidado_module', 'linhacuidado_version');
        $this->ligarPacote('servicosocial_module', 'servicosocial_version');
        // SUPERADMIN: fixture do CI no biz=1.
        $consulta = \Modules\Fisio\Entities\Appointment::withoutGlobalScopes()->where('business_id', 1)->latest('id')->firstOrFail();
        // SUPERADMIN: idem.
        $linha = \Modules\LinhaCuidado\Entities\Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => 1, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
        // SUPERADMIN: idem.
        $plano = \Modules\LinhaCuidado\Entities\Plano::withoutGlobalScopes()->create([
            'business_id' => 1, 'fhir_id' => (string) \Illuminate\Support\Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $consulta->patient_id,
            'titulo' => 'Plano E2E Encantar', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
        ]);
        foreach (['assistente_social' => 'CRESS', 'fisioterapeuta' => 'CREFITO'] as $papel => $conselho) {
            // SUPERADMIN: idem.
            \Modules\LinhaCuidado\Entities\Membro::withoutGlobalScopes()->create([
                'business_id' => 1, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => 1,
                'conselho' => $conselho, 'registro' => '1234', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
            ]);
        }
        // SUPERADMIN: idem.
        $laudo = \Modules\ServicoSocial\Entities\Laudo::withoutGlobalScopes()->create([
            'business_id' => 1, 'fhir_id' => (string) \Illuminate\Support\Str::uuid(), 'plano_id' => $plano->id,
            'paciente_id' => $consulta->patient_id, 'created_by' => 1,
        ]);
        $texto = 'Texto fictício da Jana: avaliação registrada na consulta; escore calculado no app antes da sessão.';
        foreach (['assistente_social', 'fisioterapeuta'] as $p) {
            // SUPERADMIN: idem.
            $secao = \Modules\ServicoSocial\Entities\Secao::withoutGlobalScopes()->create([
                'business_id' => 1, 'laudo_id' => $laudo->id, 'profissao' => $p, 'texto' => $p === 'fisioterapeuta' ? $texto : null,
            ]);
            if ($p === 'fisioterapeuta') {
                DB::table('ss_rascunhos_ia')->insert([
                    'business_id' => 1, 'laudo_id' => $laudo->id, 'secao_id' => $secao->id, 'texto' => $texto, 'texto_anterior' => null,
                    'fontes' => json_encode(['Resumo do módulo da seção', 'Linha do tempo (consultas e etapas)']), 'modelo' => 'fixture',
                    'situacao' => 'em_revisao', 'gerado_por' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        return ['laudo' => '/servico-social/laudos/'.$laudo->id];
    }

    /**
     * Acesso ao app do paciente do lembrete. Um segundo tipo de sessão marcável pelo app: o "Marcar" abre
     * com o tipo da última sessão já escolhido, então os 3 toques valem com mais de um tipo.
     *
     * @return array{link: string, pin: string}
     */
    private function portalDoPaciente(): array
    {
        if ($this->paciente === null) {
            throw new RuntimeException('sem o paciente do lembrete');
        }
        // SUPERADMIN: fixture do CI no biz=1.
        \Modules\Fisio\Entities\AppointmentType::withoutGlobalScopes()->create([
            'business_id' => 1, 'name' => 'Avaliação E2E', 'duration_min' => 60, 'online_bookable' => true,
        ]);
        $acesso = app(\Modules\Fisio\Services\PortalTokenService::class)->emitir($this->paciente);

        return ['link' => '/fisio/p/'.$acesso['token'], 'pin' => $acesso['pin']];
    }

    /** Uma sessão daqui a 3 dias, com horários livres nos dias seguintes: o link do lembrete. */
    private function consultaParaRemarcar(): string
    {
        $contato = DB::table('contacts')->insertGetId([
            'business_id' => 1, 'type' => 'customer', 'name' => 'Maria Fictícia Encantar',
            'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // SUPERADMIN: fixture do CI no biz=1.
        $paciente = \Modules\Fisio\Entities\Patient::withoutGlobalScopes()->create([
            'business_id' => 1, 'contact_id' => $contato, 'main_complaint' => 'Queixa fictícia E2E',
            'goals' => [], 'sessions_per_week' => 1, 'status' => 'ativo', 'condition_flags' => [],
            'responsible_user_id' => 1,
        ]);
        $this->paciente = $paciente;
        foreach (['teleatendimento', 'whatsapp'] as $finalidade) {
            DB::table('fisio_consents')->insert([
                'business_id' => 1, 'patient_id' => $paciente->id, 'purpose' => $finalidade,
                'version' => (string) config("fisio.consent_versions.{$finalidade}"), 'granted_at' => now(),
                'ip' => '127.0.0.1', 'channel' => 'clinica', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // SUPERADMIN: fixture do CI no biz=1.
        $tipo = \Modules\Fisio\Entities\AppointmentType::withoutGlobalScopes()->create([
            'business_id' => 1, 'name' => 'Sessão E2E', 'duration_min' => 50, 'online_bookable' => true,
        ]);
        $horas = ['09:00', '10:00', '14:00', '15:00'];
        \Modules\Fisio\Entities\BookingSettings::daEmpresa(1)->forceFill([
            'online_enabled' => true, 'who_can_book' => 'todos', 'cancel_min_hours' => 12,
            'open_slots' => array_fill_keys(['0', '1', '2', '3', '4', '5', '6'], $horas),
        ])->save();

        $consulta = app(\Modules\Fisio\Services\Agenda\AgendaService::class)->marcar(1, [
            'patient_id' => $paciente->id, 'professional_id' => 1, 'type_id' => $tipo->id,
            'starts_at' => Carbon::now()->addDays(3)->setTime(10, 0),
        ]);

        return app(\Modules\Fisio\Services\Agenda\ConfirmacaoDaConsulta::class)->link($consulta);
    }

    /** Liga o pacote na assinatura ativa do biz=1 e marca o módulo como instalado (par do InstallController). */
    private function ligarPacote(string $pacote, string $chaveInstalado): void
    {
        if (! DB::table('system')->where('key', $chaveInstalado)->exists()) {
            DB::table('system')->insert(['key' => $chaveInstalado, 'value' => '0.1.0']);
        }
        $assinatura = DB::table('subscriptions')
            ->where('business_id', 1)
            ->whereDate('start_date', '<=', now()->toDateString())
            ->whereDate('end_date', '>=', now()->toDateString())
            ->where('status', 'approved')
            ->whereNull('deleted_at')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();
        if ($assinatura === null) {
            throw new RuntimeException(static::class . ': biz=1 sem assinatura ativa — rode o VisregPontoSubscriptionSeeder antes.');
        }
        $detalhes = (array) json_decode((string) $assinatura->package_details, true);
        $detalhes[$pacote] = '1';
        DB::table('subscriptions')->where('id', $assinatura->id)->update(['package_details' => json_encode($detalhes)]);
    }
}
