<?php

declare(strict_types=1);

namespace Modules\Crm\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Apaga os dados pessoais de quem deixou contato e não virou cliente, passado o prazo de
 * `Modules/Crm/Config/retention.php` (US-CRM-113, LGPD art. 16). O registro fica, sem nome, telefone,
 * e-mail, documento nem endereço, para as contagens não mudarem.
 *
 * Sem `--valendo` só conta. Com `--valendo`, só roda se `CRM_RETENTION_ENABLED` estiver ligada.
 * Com `--ligadas` (é o que a agenda roda, todo dia 1º) vale para a empresa que ligou a função `esquecer_contatos` nos ajustes.
 * Nunca toca quem tem venda, título, negócio aberto ou ganho, contrato, implantação ou login no portal.
 */
class EsquecerContatosCommand extends Command
{
    protected $signature = 'crm:esquecer-contatos {--business= : só esta empresa} {--valendo : apaga de verdade} {--ligadas : apaga nas empresas que ligaram "Apagar dados de contato parado"}';

    protected $description = 'Conta (ou apaga, com --valendo) os dados pessoais de contatos que não viraram clientes no prazo';

    public function handle(): int
    {
        $dias = (int) config('crm.retention.entities.lead', 730);
        $valendo = (bool) $this->option('valendo');
        if ($valendo && ! config('crm.retention.enabled', false)) {
            $this->error('A política de retenção está desligada (CRM_RETENTION_ENABLED). Nada foi apagado.');

            return self::FAILURE;
        }
        if ($this->option('ligadas')) {
            $valendo = true;
            $ligadas = DB::table('crm_recursos')->where('recurso', 'esquecer_contatos')->where('ligado', true)->pluck('business_id')->map(fn ($i) => (int) $i)->all();
        }
        $empresas = $ligadas ?? null;
        $empresas ??= $this->option('business') !== null ? [(int) $this->option('business')] : DB::table('business')->where('is_active', 1)->pluck('id')->map(fn ($i) => (int) $i)->all();
        foreach ($empresas as $biz) {
            $ids = $this->vencidos($biz, $dias);
            if ($valendo && $ids !== []) {
                foreach (array_chunk($ids, 200) as $p) {
                    DB::transaction(function () use ($biz, $p) {
                        DB::table('contacts')->where('business_id', $biz)->whereIn('id', $p)->update(['name' => 'Contato apagado', 'supplier_business_name' => null, 'email' => null, 'mobile' => '0', 'landline' => null,
                            'alternate_number' => null, 'tax_number' => null, 'cpf_cnpj' => null, 'rua' => null, 'numero' => null, 'address' => null, 'address_line_1' => null, 'address_line_2' => null, 'dob' => null, 'updated_at' => now()]);
                        // O formulário guarda o que a pessoa escreveu, e o título traz o nome dela.
                        DB::table('crm_deals')->where('business_id', $biz)->whereIn('contact_id', $p)->update(['titulo' => 'Negócio de contato apagado', 'metadata' => null, 'updated_at' => now()]);
                        $negocios = DB::table('crm_deals')->where('business_id', $biz)->whereIn('contact_id', $p)->pluck('id');
                        DB::table('crm_negocio_pessoas')->where('business_id', $biz)->whereIn('deal_id', $negocios)->delete();
                        DB::table('crm_negocio_tarefas')->where('business_id', $biz)->whereIn('deal_id', $negocios)->update(['titulo' => 'Tarefa', 'resultado' => null]);
                        DB::table('crm_negocio_eventos')->where('business_id', $biz)->whereIn('deal_id', $negocios)->update(['texto' => 'Apagado pelo prazo de guarda', 'dados' => null]);
                    });
                }
            }
            $this->line("empresa {$biz}: ".count($ids).($valendo ? ' apagado(s)' : ' passaram do prazo (nada foi apagado)'));
        }

        return self::SUCCESS;
    }

    /** @return list<int> */
    private function vencidos(int $biz, int $dias): array
    {
        $sem = fn (string $tabela, string $coluna = 'contact_id') => fn ($q) => $q->selectRaw('1')->from($tabela.' as x')->where('x.business_id', $biz)->whereColumn('x.'.$coluna, 'c.id');

        return DB::table('contacts as c')->where('c.business_id', $biz)->where('c.is_default', 0)->where('c.name', '!=', 'Contato apagado')
            ->where(fn ($q) => $q->where('c.type', 'lead')->orWhere('c.contact_id', 'like', 'CAP%')->orWhere('c.contact_id', 'like', 'IMP%'))
            ->where('c.updated_at', '<', now()->subDays($dias))
            ->whereNotExists($sem('transactions'))->whereNotExists($sem('fin_titulos', 'cliente_id'))->whereNotExists($sem('crm_implantacoes'))->whereNotExists($sem('crm_fechamentos'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('crm_deals as d')->where('d.business_id', $biz)->whereColumn('d.contact_id', 'c.id')->whereNull('d.deleted_at')->where('d.stage', '!=', 'perdido'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('crm_schedules as s')->where('s.business_id', $biz)->whereColumn('s.contact_id', 'c.id')->where('s.updated_at', '>=', now()->subDays($dias)))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('users as u')->whereColumn('u.crm_contact_id', 'c.id'))
            ->orderBy('c.id')->pluck('c.id')->map(fn ($i) => (int) $i)->all();
    }
}
