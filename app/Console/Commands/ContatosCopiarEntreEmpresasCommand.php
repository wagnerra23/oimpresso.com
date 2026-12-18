<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Utils\Util;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Copia o CADASTRO de contatos (clientes) de uma empresa para outra.
 *
 * Origem: [W] 2026-12-18 decidiu criar uma empresa nova para a cobrança da mensalidade pela
 * Recorrência, porque a empresa 1 é usada pelo time em testes e no acesso aos clientes. Decisão
 * textual: "Copiar os clientes". Tier 0 (ADR 0093): dado de uma empresa nunca aparece na outra,
 * então a cópia cria contatos NOVOS no destino e a origem não é alterada.
 *
 * O que copia: só os campos de cadastro em {@see self::CAMPOS_DE_CADASTRO} (nome, fantasia,
 * CPF/CNPJ, IE/IM, endereço, e-mails, telefones, tipo, consentimento LGPD, campos fiscais).
 * NÃO copia saldo, limite, prazo, pontos, grupo/tabela de preço, vínculos com outros contatos
 * ou usuários, legado, vendas, títulos nem histórico.
 *
 * Idempotência: a tabela `contato_copias_entre_empresas` guarda (origem, destino) com unique.
 * Rodar de novo não cria nada. Se o CPF/CNPJ (só dígitos) já existe no destino, o contato
 * de origem é LIGADO ao que existe, sem criar outro. Sem CPF/CNPJ válido (11 ou 14 dígitos),
 * o contato é pulado e aparece no relatório com o motivo.
 *
 * Sem `--aplicar` é simulação: nada é gravado. Com `--aplicar`, uma transação por lote.
 * O código do contato (`contact_id`) sai da sequência da empresa destino.
 *
 * LGPD: o log e a saída têm só contagens e ids, nunca nome, documento, e-mail ou telefone.
 *
 * Cross-business por natureza (CLI de operação, sem sessão): toda leitura e escrita usa
 * `DB::table` com `business_id` explícito, origem e destino separados.
 */
class ContatosCopiarEntreEmpresasCommand extends Command
{
    protected $signature = 'contatos:copiar-entre-empresas
        {--de= : Empresa (business_id) de origem}
        {--para= : Empresa (business_id) de destino}
        {--ids= : Ids de contatos da origem, separados por vírgula}
        {--todos-clientes : Todos os clientes ativos da origem}
        {--aplicar : Grava. Sem esta opção é simulação}
        {--lote=100 : Contatos por transação}';

    protected $description = 'Copia o cadastro de contatos (clientes) de uma empresa para outra. Simulação por padrão; idempotente.';

    public const TABELA_PONTE = 'contato_copias_entre_empresas';

    /** Campos de cadastro copiados. Qualquer coluna fora desta lista fica com o padrão do banco. */
    public const CAMPOS_DE_CADASTRO = [
        // identificação
        'type', 'tipo', 'is_customer', 'is_supplier', 'primary_role', 'contact_type',
        'name', 'supplier_business_name', 'fantasia', 'nome_fantasia', 'contato', 'cargo',
        'dob', 'nascimento', 'aniversario_mmdd',
        // documentos e fiscal
        'cpf_cnpj', 'tax_number', 'ie_rg', 'rg', 'ie', 'inscricao_estadual', 'inscricao_municipal',
        'indicador_ie', 'ind_ie_dest', 'suframa', 'consumidor_final', 'contribuinte', 'regime',
        'iss_retido',
        // endereço
        'city_id', 'city', 'state', 'city_code', 'country', 'zip_code', 'cep', 'rua', 'numero',
        'bairro', 'neighborhood', 'complemento', 'address', 'address_line_1', 'address_line_2',
        'street_name', 'building_number', 'additional_number', 'land_mark', 'shipping_address',
        // contato
        'email', 'email_billing', 'email_nfe', 'mobile', 'landline', 'alternate_number', 'tel2',
        'site_url', 'canal_preferido', 'canal_cobranca',
        // LGPD
        'email_consent', 'consent_updated_at', 'whatsapp_consent', 'whatsapp_opt_in_at',
    ];

    private const MOTIVOS = [
        'sem_cpf_cnpj' => 'sem CPF/CNPJ',
        'cpf_cnpj_invalido' => 'CPF/CNPJ sem 11 ou 14 dígitos',
        'contato_padrao' => 'cliente padrão da empresa (balcão)',
        'nao_encontrado' => 'id não existe na origem (ou foi apagado)',
        'apagado_no_destino' => 'mesmo CPF/CNPJ está num contato apagado no destino',
    ];

    public function handle(Util $util): int
    {
        $de = (int) $this->option('de');
        $para = (int) $this->option('para');
        $aplicar = (bool) $this->option('aplicar');
        $lote = max(1, (int) $this->option('lote'));
        $idsOpt = trim((string) $this->option('ids'));
        $todos = (bool) $this->option('todos-clientes');

        if ($de <= 0 || $para <= 0) {
            $this->error('Informe --de e --para.');

            return self::FAILURE;
        }
        if ($de === $para) {
            $this->error('Origem e destino precisam ser empresas diferentes.');

            return self::FAILURE;
        }
        foreach (['origem' => $de, 'destino' => $para] as $papel => $id) {
            if (! DB::table('business')->where('id', $id)->exists()) {
                $this->error("Empresa de {$papel} {$id} não existe.");

                return self::FAILURE;
            }
        }
        if (($idsOpt === '') === ! $todos) {
            $this->error('Use --ids=1,2,3 ou --todos-clientes (um dos dois).');

            return self::FAILURE;
        }
        if (! Schema::hasTable(self::TABELA_PONTE)) {
            $this->error('Tabela '.self::TABELA_PONTE.' ausente: rode as migrations.');

            return self::FAILURE;
        }

        $donoDestino = (int) DB::table('business')->where('id', $para)->value('owner_id');
        $colunas = array_values(array_intersect(self::CAMPOS_DE_CADASTRO, Schema::getColumnListing('contacts')));

        $pedidos = [];
        $query = DB::table('contacts')->where('business_id', $de)->whereNull('deleted_at');
        if ($todos) {
            $query->where(function ($q) {
                $q->whereIn('type', ['customer', 'both']);
                if (Schema::hasColumn('contacts', 'is_customer')) {
                    $q->orWhere('is_customer', 1);
                }
            });
        } else {
            $pedidos = array_values(array_unique(array_filter(array_map('intval', explode(',', $idsOpt)))));
            $query->whereIn('id', $pedidos);
        }
        $origens = $query->orderBy('id')->get(array_merge(['id', 'is_default'], $colunas));

        $resultado = [
            'criar' => 0, 'ligar' => 0, 'ja_copiado' => 0,
            'pulados' => array_fill_keys(array_keys(self::MOTIVOS), 0),
            'pares' => [],
        ];
        $resultado['pulados']['nao_encontrado'] = count(array_diff($pedidos, $origens->pluck('id')->all()));

        // CPF/CNPJ do destino (só dígitos) → id do contato. Lido uma vez; atualizado ao criar.
        // Contato APAGADO no destino com o mesmo documento: não liga (estaria apagado) e não cria
        // (o unique business_id+tax_number recusaria). Vai para o relatório.
        $docsDestino = [];
        $docsApagados = [];
        DB::table('contacts')->where('business_id', $para)
            ->orderBy('id')->get(['id', 'cpf_cnpj', 'tax_number', 'deleted_at'])
            ->each(function ($c) use (&$docsDestino, &$docsApagados) {
                foreach ([$c->cpf_cnpj, $c->tax_number] as $doc) {
                    $d = self::digitos($doc);
                    if ($d === '') {
                        continue;
                    }
                    if ($c->deleted_at !== null) {
                        $docsApagados[$d] = true;
                    } elseif (! isset($docsDestino[$d])) {
                        $docsDestino[$d] = (int) $c->id;
                    }
                }
            });

        $jaCopiados = DB::table(self::TABELA_PONTE)
            ->where('origem_business_id', $de)->where('business_id', $para)
            ->pluck('contact_id', 'origem_contact_id')->all();

        foreach ($origens->chunk($lote) as $bloco) {
            $trabalho = function () use ($bloco, $de, $para, $aplicar, $colunas, $donoDestino, $util, $docsApagados, &$docsDestino, &$jaCopiados, &$resultado) {
                foreach ($bloco as $origem) {
                    if (isset($jaCopiados[$origem->id])) {
                        $resultado['ja_copiado']++;

                        continue;
                    }
                    if ((int) ($origem->is_default ?? 0) === 1) {
                        $resultado['pulados']['contato_padrao']++;

                        continue;
                    }
                    $doc = self::digitos($origem->cpf_cnpj ?? null) ?: self::digitos($origem->tax_number ?? null);
                    if ($doc === '') {
                        $resultado['pulados']['sem_cpf_cnpj']++;

                        continue;
                    }
                    if (! in_array(strlen($doc), [11, 14], true)) {
                        $resultado['pulados']['cpf_cnpj_invalido']++;

                        continue;
                    }

                    if (! isset($docsDestino[$doc]) && isset($docsApagados[$doc])) {
                        $resultado['pulados']['apagado_no_destino']++;

                        continue;
                    }

                    $modo = isset($docsDestino[$doc]) ? 'ligado' : 'criado';
                    $resultado[$modo === 'ligado' ? 'ligar' : 'criar']++;
                    if (! $aplicar) {
                        // Simulação: o mesmo documento repetido na origem vira "ligar" na próxima.
                        $docsDestino[$doc] ??= 0;

                        continue;
                    }

                    $destinoId = $modo === 'ligado'
                        ? $docsDestino[$doc]
                        : $this->criarNoDestino($origem, $para, $colunas, $donoDestino, $util);
                    $docsDestino[$doc] = $destinoId;

                    DB::table(self::TABELA_PONTE)->insert([
                        'business_id' => $para,
                        'contact_id' => $destinoId,
                        'origem_business_id' => $de,
                        'origem_contact_id' => (int) $origem->id,
                        'modo' => $modo,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $jaCopiados[$origem->id] = $destinoId;
                    $resultado['pares'][] = [(int) $origem->id, $destinoId, $modo];
                }
            };

            $aplicar ? DB::transaction($trabalho) : $trabalho();
        }

        $this->relatar($resultado, $de, $para, $aplicar, $origens->count());

        Log::info('contatos.copiar_entre_empresas', [
            'de' => $de,
            'para' => $para,
            'aplicar' => $aplicar,
            'lidos' => $origens->count(),
            'criar' => $resultado['criar'],
            'ligar' => $resultado['ligar'],
            'ja_copiado' => $resultado['ja_copiado'],
            'pulados' => $resultado['pulados'],
            // [origem_id, destino_id, modo] — só ids, nunca dado pessoal.
            'pares' => $resultado['pares'],
        ]);

        return self::SUCCESS;
    }

    /** @param  list<string>  $colunas */
    private function criarNoDestino(object $origem, int $para, array $colunas, int $donoDestino, Util $util): int
    {
        $dados = [];
        foreach ($colunas as $col) {
            $dados[$col] = $origem->{$col};
        }
        $dados['mobile'] ??= '';

        do {
            $seq = $util->setAndGetReferenceCount('contacts', $para);
            $codigo = $util->generateReferenceNumber('contacts', $seq, $para);
        } while (DB::table('contacts')->where('business_id', $para)->where('contact_id', $codigo)->exists());

        return (int) DB::table('contacts')->insertGetId(array_merge($dados, [
            'business_id' => $para,
            'contact_id' => $codigo,
            'contact_status' => 'active',
            'created_by' => $donoDestino,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    /** @param  array<string, mixed>  $r */
    private function relatar(array $r, int $de, int $para, bool $aplicar, int $lidos): void
    {
        $this->info(($aplicar ? 'APLICADO' : 'SIMULAÇÃO (nada gravado; use --aplicar)')." · empresa {$de} → {$para}");
        $linhas = [
            ['Contatos lidos na origem', $lidos],
            [$aplicar ? 'Criados no destino' : 'Seriam criados', $r['criar']],
            [$aplicar ? 'Ligados a contato existente (mesmo CPF/CNPJ)' : 'Seriam ligados (CPF/CNPJ já existe no destino)', $r['ligar']],
            ['Já copiados antes', $r['ja_copiado']],
        ];
        foreach (self::MOTIVOS as $chave => $texto) {
            $linhas[] = ["Pulados: {$texto}", $r['pulados'][$chave]];
        }
        $this->table(['', 'Quantidade'], $linhas);
    }

    private static function digitos(mixed $valor): string
    {
        return preg_replace('/\D+/', '', (string) $valor) ?? '';
    }
}
