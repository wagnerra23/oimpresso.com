<?php

declare(strict_types=1);

namespace Modules\Crm\Console\Commands;

use App\Contact;
use App\DocumentAndNote;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Modules\Crm\Entities\CrmContact;
use Modules\Crm\Entities\Schedule;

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

    /** Tudo que identifica ou localiza a pessoa no cadastro. Ficam só o estado, a origem e as marcas de contagem. */
    private const PESSOAIS = ['supplier_business_name', 'nome_fantasia', 'fantasia', 'contato', 'cargo', 'position', 'email', 'email_nfe', 'email_billing', 'landline', 'alternate_number', 'tel2', 'site_url',
        'tax_number', 'cpf_cnpj', 'rg', 'ie', 'ie_rg', 'inscricao_estadual', 'inscricao_municipal', 'suframa', 'dob', 'nascimento', 'aniversario_mmdd',
        'rua', 'numero', 'complemento', 'bairro', 'cep', 'address', 'address_line_1', 'address_line_2', 'street_name', 'building_number', 'additional_number', 'neighborhood', 'city', 'city_id', 'city_code', 'zip_code', 'land_mark',
        'shipping_address', 'shipping_custom_field_details', 'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4', 'custom_field5', 'custom_field6', 'custom_field7', 'custom_field8', 'custom_field9', 'custom_field10',
        'export_custom_field_1', 'export_custom_field_2', 'export_custom_field_3', 'export_custom_field_4', 'export_custom_field_5', 'export_custom_field_6',
        'obs_comercial', 'mensagem_venda', 'tags', 'legacy_raw', 'tamanho_blusa', 'tamanho_calca', 'tamanho_calcado'];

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
        $vazios = array_fill_keys(array_intersect(self::PESSOAIS, Schema::getColumnListing('contacts')), null);
        foreach ($empresas as $biz) {
            $ids = $this->vencidos($biz, $dias);
            if ($valendo && $ids !== []) {
                foreach (array_chunk($ids, 200) as $p) {
                    $arquivos = DB::transaction(function () use ($biz, $p, $vazios) {
                        DB::table('contacts')->where('business_id', $biz)->whereIn('id', $p)->update(['name' => 'Contato apagado', 'mobile' => '0', 'updated_at' => now()] + $vazios);
                        // O formulário guarda o que a pessoa escreveu, e o título traz o nome dela.
                        DB::table('crm_deals')->where('business_id', $biz)->whereIn('contact_id', $p)->update(['titulo' => 'Negócio de contato apagado', 'metadata' => null, 'updated_at' => now()]);
                        $negocios = DB::table('crm_deals')->where('business_id', $biz)->whereIn('contact_id', $p)->pluck('id');
                        DB::table('crm_negocio_pessoas')->where('business_id', $biz)->whereIn('deal_id', $negocios)->delete();
                        DB::table('crm_negocio_tarefas')->where('business_id', $biz)->whereIn('deal_id', $negocios)->update(['titulo' => 'Tarefa', 'resultado' => null]);
                        DB::table('crm_negocio_eventos')->where('business_id', $biz)->whereIn('deal_id', $negocios)->update(['texto' => 'Apagado pelo prazo de guarda', 'dados' => null]);
                        // A proposta guarda quem respondeu, de onde, o motivo e a cópia do documento com os dados dele.
                        $propostas = DB::table('crm_ofertas')->where('business_id', $biz)->whereIn('deal_id', $negocios)->pluck('id');
                        DB::table('crm_ofertas')->where('business_id', $biz)->whereIn('id', $propostas)->update(['titulo' => 'Proposta de contato apagado', 'texto' => null, 'comparativo' => null, 'decidida_por' => null,
                            'decidida_cargo' => null, 'decidida_ip' => null, 'decidida_navegador' => null, 'motivo' => null, 'retrato' => null, 'retrato_hash' => null, 'token_hash' => null]);
                        DB::table('crm_oferta_itens')->where('business_id', $biz)->whereIn('oferta_id', $propostas)->update(['loja' => null]);
                        // O item da tabela de preços não fala da pessoa; o escrito à mão pode trazer o nome dela.
                        DB::table('crm_oferta_itens')->where('business_id', $biz)->whereIn('oferta_id', $propostas)->whereNull('tabela_id')->update(['descricao' => 'Item']);
                        DB::table('crm_oferta_aprovacoes')->where('business_id', $biz)->whereIn('oferta_id', $propostas)->update(['comentario' => null]);
                        $this->conversas($biz, $p);

                        return $this->anexos($biz, $p);
                    });
                    // Só depois de gravado: arquivo apagado não volta com o banco.
                    foreach ($arquivos as $arquivo) {
                        File::delete(public_path('uploads/media/'.basename($arquivo)));
                    }
                }
            }
            $this->line("empresa {$biz}: ".count($ids).($valendo ? ' apagado(s)' : ' passaram do prazo (nada foi apagado)'));
        }

        return self::SUCCESS;
    }

    /**
     * Retornos, propostas por e-mail e ligações: a linha fica, para as contagens, sem o que fala da pessoa.
     *
     * @param  list<int>  $contatos
     */
    private function conversas(int $biz, array $contatos): void
    {
        $retornos = DB::table('crm_schedules')->where('business_id', $biz)->whereIn('contact_id', $contatos)->pluck('id');
        DB::table('crm_schedules')->whereIn('id', $retornos)->update(['title' => 'Retorno de contato apagado', 'description' => null, 'followup_additional_info' => null]);
        DB::table('crm_schedule_logs')->whereIn('schedule_id', $retornos)->update(['subject' => 'Apagado pelo prazo de guarda', 'description' => null]);
        DB::table('crm_proposals')->where('business_id', $biz)->whereIn('contact_id', $contatos)->update(['subject' => 'Proposta de contato apagado', 'body' => '', 'cc' => null, 'bcc' => null]);
        DB::table('crm_call_logs')->where('business_id', $biz)->whereIn('contact_id', $contatos)->update(['mobile_number' => '', 'mobile_name' => null]);
        // O histórico de alterações guarda os valores antigos: fica quem mexeu e quando.
        $apagado = ['properties' => json_encode(['apagado' => true])];
        DB::table('activity_log')->whereIn('subject_type', [Contact::class, CrmContact::class])->whereIn('subject_id', $contatos)->update($apagado);
        DB::table('activity_log')->where('subject_type', Schedule::class)->whereIn('subject_id', $retornos)->update($apagado);
    }

    /**
     * Notas e documentos da ficha.
     *
     * @param  list<int>  $contatos
     * @return list<string> arquivos do disco para apagar depois de gravar
     */
    private function anexos(int $biz, array $contatos): array
    {
        $donos = [Contact::class, CrmContact::class];
        $notas = DB::table('document_and_notes')->where('business_id', $biz)->whereIn('notable_type', $donos)->whereIn('notable_id', $contatos)->pluck('id');
        $midia = DB::table('media')->where('business_id', $biz)->where(fn ($q) => $q->where(fn ($w) => $w->whereIn('model_type', $donos)->whereIn('model_id', $contatos))
            ->orWhere(fn ($w) => $w->where('model_type', DocumentAndNote::class)->whereIn('model_id', $notas)));
        $nomes = $midia->pluck('file_name')->filter()->map(fn ($n) => (string) $n)->values()->all();
        $midia->delete();
        DB::table('activity_log')->where('subject_type', DocumentAndNote::class)->whereIn('subject_id', $notas)->update(['properties' => json_encode(['apagado' => true])]);
        DB::table('document_and_notes')->whereIn('id', $notas)->delete();

        return $nomes;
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
