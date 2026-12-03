<?php

declare(strict_types=1);

namespace Modules\Associacoes\Console;

use App\User;
use App\Utils\BusinessUtil;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\Consentimentos;
use Modules\Associacoes\Services\EmpresaDaAssociacao;

/**
 * Demonstração dos lotes T1/T2 (ADR 0464 · ADR 0469): a PLATAFORMA e duas associações, CADA UMA UMA
 * EMPRESA, com associadas e planos de cuidado FICTÍCIOS. Serve para ver o painel da plataforma
 * (agregado, só superadmin, sem nome de pessoa) e o isolamento entre associações num ambiente de
 * teste. Não existe mais "rede": a empresa da plataforma só guarda as fichas e o dossiê.
 * (O nome do comando, `associacoes:demo-rede`, ficou o mesmo para não quebrar quem já o chama.)
 *
 *  - NUNCA em produção: recusa quando `app()->environment('production')`.
 *  - Sem `--aplicar` é só simulação.
 *  - Idempotente: se a plataforma de demonstração já existe, não cria nada de novo.
 *  - A empresa de cada associação nasce pelo caminho único `EmpresaDaAssociacao::criar` (o mesmo
 *    do botão no dossiê), que já grava o vínculo `empresa_id` e assina o pacote Associações — por
 *    isso precisa de um pacote ativo com o módulo. A plataforma nasce pelo cadastro padrão
 *    (User::create_user → BusinessUtil::createNewBusiness → newBusinessDefaultResources → addLocation).
 *  - Nome e celular são fictícios (prefixo "Demo"; celular 48 90000-00NN). Nenhuma pessoa real.
 */
class DemoRedeCommand extends Command
{
    public const PLATAFORMA = 'Demo VivaFibro · Plataforma (teste)';

    /** @var list<array{nome:string, sigla:string, cidade:string}> */
    public const ASSOCIACOES = [
        ['nome' => 'Demo VivaFibro · Associação Norte (teste)', 'sigla' => 'ADN', 'cidade' => 'Joinville'],
        ['nome' => 'Demo VivaFibro · Associação Sul (teste)', 'sigla' => 'ADS', 'cidade' => 'Criciúma'],
    ];

    protected $signature = 'associacoes:demo-rede {--aplicar : grava de verdade; sem isto é só simulação}';

    protected $description = 'Associações: cria plataforma + 2 associações (cada uma uma empresa) com pacientes fictícios — só fora de produção';

    public function handle(BusinessUtil $businessUtil, EmpresaDaAssociacao $empresas, Consentimentos $consentimentos): int
    {
        if (app()->environment('production')) {
            $this->error('Recusado: a demonstração nunca roda em produção.');

            return self::FAILURE;
        }
        if (! Schema::hasColumn('assoc_associacoes', 'vinculada_em')) {
            $this->error('Rode as migrations do Modules/Associacoes antes.');

            return self::FAILURE;
        }
        if (DB::table('business')->where('name', self::PLATAFORMA)->exists()) {
            $this->info('A demonstração já existe — nada a fazer.');

            return self::SUCCESS;
        }

        $aplicar = (bool) $this->option('aplicar');
        $this->info($aplicar ? 'APLICANDO' : 'SIMULAÇÃO (nada será gravado)');
        $this->line('  + empresa '.self::PLATAFORMA);
        foreach (self::ASSOCIACOES as $a) {
            $this->line("  + empresa {$a['nome']} · ficha na plataforma · 3 associadas fictícias · 2 planos");
        }
        if (! $aplicar) {
            $this->info('Rode de novo com --aplicar.');

            return self::SUCCESS;
        }

        if (EmpresaDaAssociacao::pacoteAssociacoes() === null) {
            $this->error('Nenhum pacote ativo com o módulo Associações. Crie um no Superadmin antes.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($businessUtil, $empresas, $consentimentos) {
            [$plataforma, $donoPlataforma] = $this->empresa($businessUtil, self::PLATAFORMA);
            foreach (self::ASSOCIACOES as $i => $dados) {
                // SUPERADMIN: CLI sem sessão; a ficha nasce na empresa da plataforma, explícita.
                $ficha = Associacao::withoutGlobalScopes()->create([
                    'business_id' => $plataforma, 'nome' => $dados['nome'], 'sigla' => $dados['sigla'],
                    'cidade' => $dados['cidade'], 'situacao' => 'ativa',
                ]);
                $usuario = 'demo_'.Str::lower(Str::random(10));
                $empresa = $empresas->criar($plataforma, (int) $ficha->id, [
                    'nome' => 'Demo Responsável', 'email' => $usuario.'@exemplo.invalid',
                    'usuario' => $usuario, 'senha' => Str::random(32),
                ], $donoPlataforma);
                $dono = (int) DB::table('business')->where('id', $empresa)->value('owner_id');
                // SUPERADMIN: CLI sem sessão; a ficha própria foi criada na empresa da associação.
                $propria = Associacao::withoutGlobalScopes()->where('business_id', $empresa)->firstOrFail();
                for ($n = 1; $n <= 3; $n++) {
                    $associada = $this->associada($empresa, (int) $propria->id, $dono, $dados['cidade'], ($i * 10) + $n);
                    $consentimentos->conceder($associada, Consentimentos::ASSOCIADA, 'cadastro');
                }
                $this->planos($empresa, $dono, 2);
            }
        });

        $this->info('Pronto. Como superadmin, entre na plataforma para ver o painel da plataforma (só números); em cada associação, cada uma vê só os seus.');

        return self::SUCCESS;
    }

    /** @return array{0:int, 1:int} id da empresa e do dono */
    private function empresa(BusinessUtil $businessUtil, string $nome): array
    {
        $usuario = 'demo_'.Str::lower(Str::random(10));
        $dono = User::create_user([
            'surname' => null, 'first_name' => 'Demo', 'last_name' => 'Responsável', 'username' => $usuario,
            'email' => $usuario.'@exemplo.invalid', 'password' => Str::random(32), 'language' => 'pt',
        ]);
        $business = $businessUtil->createNewBusiness([
            'name' => $nome, 'currency_id' => (int) (DB::table('currencies')->where('code', 'BRL')->value('id') ?? DB::table('currencies')->value('id')),
            'time_zone' => 'America/Sao_Paulo', 'fy_start_month' => 1, 'accounting_method' => 'fifo',
            'owner_id' => $dono->id, 'start_date' => now()->toDateString(),
            'enabled_modules' => ['purchases', 'add_sale', 'pos_sale', 'stock_transfers', 'stock_adjustment', 'expenses'],
        ]);
        $dono->business_id = $business->id;
        $dono->save();
        $businessUtil->newBusinessDefaultResources($business->id, $dono->id);
        $businessUtil->addLocation($business->id, ['name' => $nome, 'country' => 'Brasil', 'state' => 'SC', 'city' => 'Demo', 'zip_code' => '00000-000', 'landmark' => '']);

        return [(int) $business->id, (int) $dono->id];
    }

    private function associada(int $empresa, int $associacaoId, int $dono, string $cidade, int $n): Associada
    {
        $contato = (int) DB::table('contacts')->insertGetId([
            'business_id' => $empresa, 'type' => 'customer', 'name' => sprintf('Demo Associada %02d', $n),
            'mobile' => sprintf('489000000%02d', $n), 'city' => $cidade, 'contact_status' => 'active',
            'created_by' => $dono, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // SUPERADMIN: CLI sem sessão; empresa explícita.
        return Associada::withoutGlobalScopes()->create([
            'business_id' => $empresa, 'associacao_id' => $associacaoId, 'contact_id' => $contato,
            'entrou_em' => now()->toDateString(), 'situacao' => 'ativa',
        ]);
    }

    private function planos(int $empresa, int $dono, int $quantos): void
    {
        if (! Schema::hasTable('lc_planos')) {
            return;
        }
        $linha = (int) DB::table('lc_linhas')->insertGetId([
            'business_id' => $empresa, 'codigo' => 'fibromialgia', 'nome' => 'Fibromialgia', 'created_at' => now(), 'updated_at' => now(),
        ]);
        for ($i = 1; $i <= $quantos; $i++) {
            DB::table('lc_planos')->insert([
                'business_id' => $empresa, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha,
                'paciente_id' => 900000 + $i, 'titulo' => "Plano demo {$i}", 'situacao' => 'ativo',
                'inicio' => now()->toDateString(), 'created_by' => $dono, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
