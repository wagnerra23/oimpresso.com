<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Console;

use App\Contact;
use App\Utils\ContactUtil;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;

/**
 * `nucleopaciente:acesso-revisor {business}` — acesso de teste do app VivaFibro para o revisor das lojas
 * (Google Play, "Detalhes do login"). O app só abre com link + PIN, e o revisor precisa de um acesso que
 * continue valendo depois da revisão; o link comum vale 30 dias.
 *
 * Cria (uma vez) o paciente fictício {@see self::NOME} na empresa pedida e emite um link com validade
 * longa (`--dias`, padrão 5 anos). Rodar de novo reaproveita o paciente e troca link e PIN: o anterior
 * deixa de valer (um link vivo por paciente, ADR 0485 D4). O PIN só aparece nesta saída.
 *
 * Use só numa empresa de DEMONSTRAÇÃO com o pacote do app; nunca numa empresa de cliente.
 */
class AcessoRevisorCommand extends Command
{
    public const NOME = 'Paciente Demonstração (revisão das lojas)';

    protected $signature = 'nucleopaciente:acesso-revisor
        {business : id da empresa de demonstração}
        {--dias=1825 : validade do link, em dias (1 a 3650)}
        {--url= : endereço base do link (padrão: app.url)}';

    protected $description = 'Cria o paciente fictício do revisor das lojas e emite o link do app com validade longa.';

    public function handle(AcessoDoPortal $acesso, ContactUtil $contatos): int
    {
        $biz = (int) $this->argument('business');
        $dias = (int) $this->option('dias');
        if ($dias < 1 || $dias > 3650) {
            $this->error('--dias precisa ficar entre 1 e 3650.');

            return self::FAILURE;
        }

        $dono = DB::table('business')->where('id', $biz)->value('owner_id');
        if ($dono === null) {
            $this->error("Empresa {$biz} não existe.");

            return self::FAILURE;
        }
        if (! $acesso->appLiberado($biz)) {
            $this->error("A empresa {$biz} não tem o pacote do app do paciente. Ligue o pacote antes.");

            return self::FAILURE;
        }

        $paciente = Paciente::garantir($biz, $this->contato($contatos, $biz, (int) $dono));
        $r = $acesso->emitir($paciente, now()->addDays($dias));

        $base = rtrim((string) ($this->option('url') ?: config('app.url')), '/');
        $this->info('Acesso do revisor emitido. O link anterior, se havia, deixou de valer.');
        $this->line('Paciente: '.self::NOME." (empresa {$biz}, paciente {$paciente->id})");
        $this->line('Link:     '.$base.'/paciente/'.$r['token']);
        $this->line('PIN:      '.$r['pin']);
        $this->line('Vale até: '.$r['expires_at']->format('d/m/Y'));

        return self::SUCCESS;
    }

    /** O contato fictício do revisor na empresa, criado na primeira vez. */
    private function contato(ContactUtil $contatos, int $biz, int $dono): int
    {
        $id = Contact::withoutGlobalScopes() // SUPERADMIN: CLI sem sessão; empresa explícita.
            ->where('business_id', $biz)
            ->where('name', self::NOME)
            ->value('id');
        if ($id !== null) {
            return (int) $id;
        }

        $criado = $contatos->createNewContact([
            'business_id' => $biz, 'type' => 'customer', 'is_customer' => 1, 'name' => self::NOME,
            'contact_status' => 'active', 'created_by' => $dono,
        ]);

        return (int) $criado['data']->id;
    }
}
