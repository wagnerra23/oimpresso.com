<?php

namespace Database\Seeders;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Jornada da associada e da gestão, de ponta a ponta, para o e2e-gate (e2e/portal-associada/jornada-associado.spec.ts
 * e e2e/associacao/gestao-jornada.spec.ts).
 *
 * POR QUE DUAS EMPRESAS NOVAS (e não o biz=1 do VisregAssociacoesPortalSeeder):
 *  - o biz=1 guarda várias fichas de associação, então é a "empresa da plataforma" (AssociacoesAcesso::
 *    ehEmpresaDaPlataforma): lá a lista de associadas só aparece para representante, e o admin do E2E não vê
 *    ninguém. As telas da gestão precisam de uma empresa que É a associação (uma ficha só);
 *  - o biz=1 é o dono do SaaS (config app.saas_owner_business_id): a mensalidade não vira título no Financeiro lá;
 *  - a próxima assembleia do portal é a mais cedo da ficha: a que a associada confirma (93) não pode ser a mesma
 *    que a gestão convoca no teste (94).
 *
 *  - biz 93 · "Associação Exemplo Jornada (fictícia)": associada com link + PIN da área, mensalidade gerada pelo
 *    Service real e uma assembleia marcada para o portal; e outra associada com o link do app do paciente
 *    (ADR 0488, LinkDoAppDaAssociada), sem mexer na chave `associacoes.portal.link_do_nucleo`;
 *  - biz 94 · "Associação Exemplo Gestão (fictícia)": três associadas que os testes da gestão usam — uma ganha o
 *    link pela tela Associadas, as outras duas já têm link + PIN para ver a mensalidade e confirmar presença.
 *    Valor da mensalidade e conta bancária na ficha; nada gerado aqui (o teste gera pela tela).
 *
 * A empresa, o papel Admin#N e a assinatura (pacote Associações + espaço da associação) vêm do
 * VisregEspacoAssociacaoSeeder. Rode depois dele. O PIN sai em claro uma vez do Service (o banco guarda o hash):
 * vai para `storage/app/e2e/jornada-associado.json` (gitignored, só no runner). Sem a área no código, não grava
 * nada e os specs se pulam. Re-rodar não duplica associadas nem assembleia; os links são emitidos de novo.
 *
 * Nenhum dado real: "Pessoa Fictícia Jornada …", celulares 48 90000-2XXX. Nunca roda em produção.
 */
class VisregJornadaAssociadoSeeder extends VisregEspacoAssociacaoSeeder
{
    public const BIZ_ASSOCIADA = 93;

    public const BIZ_GESTAO = 94;

    private const ARQUIVO = 'e2e/jornada-associado.json';

    private const PORTAL = 'Modules\\Associacoes\\Services\\PortalAssociadaService';

    private const APP = 'Modules\\Associacoes\\Services\\LinkDoAppDaAssociada';

    private const MENSALIDADES = 'Modules\\Associacoes\\Services\\MensalidadesDaAssociada';

    private const MODELO = 'Modules\\Associacoes\\Entities\\Associada';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException(static::class.': seeder de fixture com senha publica NAO roda em producao (APP_ENV=production).');
        }
        if (! class_exists(self::PORTAL) || ! Schema::hasTable('assoc_portal_tokens') || ! Schema::hasTable('assoc_assembleias')
            || ! class_exists(\App\Services\Espaco\EspacoDaEmpresa::class)) {
            $this->command?->info('Jornada da associada ausente: sem fixture.');

            return;
        }
        if (! DB::table('system')->where('key', 'associacoes_version')->exists()) {
            DB::table('system')->insert(['key' => 'associacoes_version', 'value' => '0.1.0']);
        }

        $jornada = $this->empresa(self::BIZ_ASSOCIADA, 'Associação Exemplo Jornada (fictícia)', 'visreg_assoc_jornada');
        $gestao = $this->empresa(self::BIZ_GESTAO, 'Associação Exemplo Gestão (fictícia)', 'visreg_assoc_gestao');
        foreach ([[self::BIZ_ASSOCIADA, $jornada], [self::BIZ_GESTAO, $gestao]] as [$biz, $e]) {
            $this->regraDaMensalidade($biz, $e['ficha'], $e['user']);
        }

        // ── biz 93: a associada pelo link da área e a associada pelo app do paciente ──
        $area = $this->associada(self::BIZ_ASSOCIADA, $jornada['ficha'], $jornada['user'], 'Pessoa Fictícia Jornada Área', 1);
        $mensalidade = $this->gerarMensalidade($area);
        $assembleia = $this->assembleiaNoPortal(self::BIZ_ASSOCIADA, $jornada['ficha'], $jornada['user']);
        $doApp = $this->associada(self::BIZ_ASSOCIADA, $jornada['ficha'], $jornada['user'], 'Pessoa Fictícia Jornada App', 2);

        // ── biz 94: as três associadas da gestão ──
        $link = $this->associada(self::BIZ_GESTAO, $gestao['ficha'], $gestao['user'], 'Pessoa Fictícia Gestão Link', 3);
        $mensal = $this->associada(self::BIZ_GESTAO, $gestao['ficha'], $gestao['user'], 'Pessoa Fictícia Gestão Mensalidade', 4);
        $convocada = $this->associada(self::BIZ_GESTAO, $gestao['ficha'], $gestao['user'], 'Pessoa Fictícia Gestão Assembleia', 5);

        $saida = [
            'area' => $this->linkDaArea($area, $jornada['user']) + ['mensalidade' => $mensalidade, 'assembleia' => $assembleia],
            'gestao' => [
                'user_id' => $gestao['user'],
                'financeiro' => $this->temFinanceiro(self::BIZ_GESTAO),
                'link' => ['nome' => $this->nome($link), 'associada_id' => (int) $link->id],
                'mensalidade' => $this->linkDaArea($mensal, $gestao['user']),
                'assembleia' => $this->linkDaArea($convocada, $gestao['user']),
            ],
        ];
        $app = $this->linkDoApp($doApp);
        if ($app !== null) {
            $saida['app'] = $app + ['associacao' => 'Associação Exemplo Jornada (fictícia)'];
        }

        $destino = storage_path('app/'.self::ARQUIVO);
        File::ensureDirectoryExists(dirname($destino));
        File::put($destino, json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /** Valor e dia da mensalidade na ficha, e uma conta bancária no Financeiro para a baixa (UC-ASSOCM-02). */
    private function regraDaMensalidade(int $biz, int $ficha, int $user): void
    {
        if (Schema::hasColumn('assoc_associacoes', 'mensalidade_valor')) {
            DB::table('assoc_associacoes')->where('id', $ficha)->update(['mensalidade_valor' => 30, 'mensalidade_dia' => 10]);
        }
        if (! Schema::hasTable('fin_contas_bancarias') || ! Schema::hasTable('accounts')
            || DB::table('fin_contas_bancarias')->where('business_id', $biz)->whereNull('deleted_at')->exists()) {
            return;
        }
        $conta = DB::table('accounts')->insertGetId([
            'business_id' => $biz, 'name' => 'Conta da associação (fictícia)', 'account_number' => 'E2E-'.$biz,
            'created_by' => $user, 'is_closed' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('fin_contas_bancarias')->insert([
            'business_id' => $biz, 'account_id' => $conta, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112',
            'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — CNPJ fixture de teste (nao-PII real)
            'beneficiario_razao_social' => 'Associação Exemplo (fictícia)', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Mesmo teste do AssociacoesGestaoTelasContratoTest (assoctFinanceiro): sem ele a gestão não gera nem dá baixa. */
    private function temFinanceiro(int $biz): bool
    {
        return Schema::hasTable('rb_subscriptions') && Schema::hasTable('fin_titulos')
            && app()->bound(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)
            && Schema::hasTable('fin_contas_bancarias')
            && DB::table('fin_contas_bancarias')->where('business_id', $biz)->whereNull('deleted_at')->exists();
    }

    /** Associada ativa (contato fictício), achada pelo nome se já existir. */
    private function associada(int $biz, int $ficha, int $user, string $nome, int $n): object
    {
        $modelo = self::MODELO;
        $contato = DB::table('contacts')->where('business_id', $biz)->where('name', $nome)->value('id');
        if ($contato === null) {
            $contato = DB::table('contacts')->insertGetId([
                'business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => sprintf('48900002%03d', $n),
                'city' => 'Florianópolis', 'contact_status' => 'active', 'created_by' => $user, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // SUPERADMIN: fixture do CI grava na empresa fictícia da própria associada.
        $existente = $modelo::withoutGlobalScopes()->where('business_id', $biz)->where('contact_id', $contato)->first();
        if ($existente === null) {
            // SUPERADMIN: idem.
            $existente = $modelo::withoutGlobalScopes()->create([
                'business_id' => $biz, 'associacao_id' => $ficha, 'contact_id' => $contato,
                'entrou_em' => now()->subYear()->toDateString(), 'situacao' => 'ativa',
            ]);
        }

        // SUPERADMIN: recarrega com a situação do banco.
        return $modelo::withoutGlobalScopes()->findOrFail($existente->id);
    }

    /** @return array{token: string, pin: string, nome: string, associada_id: int} */
    private function linkDaArea(object $associada, int $user): array
    {
        $l = app(self::PORTAL)->emitir($associada, $user);

        return ['token' => $l['token'], 'pin' => $l['pin'], 'nome' => $this->nome($associada), 'associada_id' => (int) $associada->id];
    }

    /** Link do app do paciente (ADR 0488 D1), emitido pelo núcleo. Null quando o núcleo ou o Fisio não estão no código. */
    private function linkDoApp(object $associada): ?array
    {
        if (! class_exists(self::APP) || ! Schema::hasTable('np_pacientes') || ! Schema::hasTable('fisio_portal_tokens')) {
            return null;
        }
        try {
            $r = app(self::APP)->emitir($associada);
        } catch (Throwable $e) {
            $this->command?->warn('Link do app do paciente não emitido: '.$e->getMessage());

            return null;
        }
        $marca = '/paciente/';

        return [
            'token' => substr($r['link'], strrpos($r['link'], $marca) + strlen($marca)),
            'pin' => $r['pin'],
            'nome' => $this->nome($associada),
        ];
    }

    /** Mensalidade pelo Service real (Cobrança Recorrente + título no Financeiro). False se a empresa não consegue gerar. */
    private function gerarMensalidade(object $associada): bool
    {
        if (! class_exists(self::MENSALIDADES) || ! $this->temFinanceiro((int) $associada->business_id)) {
            return false;
        }
        try {
            return app(self::MENSALIDADES)->gerar($associada)['titulos'] > 0;
        } catch (Throwable $e) {
            $this->command?->warn('Mensalidade não gerada: '.$e->getMessage());

            return false;
        }
    }

    /** Uma assembleia convocada, futura e marcada para o portal da associada. */
    private function assembleiaNoPortal(int $biz, int $ficha, int $user): bool
    {
        $existe = DB::table('assoc_assembleias')->where('business_id', $biz)->where('associacao_id', $ficha)
            ->where('situacao', 'convocada')->where('data', '>=', now()->startOfDay())->exists();
        if (! $existe) {
            $linha = [
                'business_id' => $biz, 'associacao_id' => $ficha, 'tipo' => 'ordinaria', 'data' => now()->addDays(12)->setTime(14, 0),
                'local' => 'Sede da associação (fictícia)', 'pauta' => "Prestação de contas\nPlanejamento do ano", 'situacao' => 'convocada',
                'created_by' => $user, 'created_at' => now(), 'updated_at' => now(),
            ];
            if (Schema::hasColumn('assoc_assembleias', 'mostrar_no_portal')) {
                $linha['mostrar_no_portal'] = 1;
            }
            DB::table('assoc_assembleias')->insert($linha);
        }

        return true;
    }

    private function nome(object $associada): string
    {
        return (string) DB::table('contacts')->where('id', $associada->contact_id)->value('name');
    }
}
