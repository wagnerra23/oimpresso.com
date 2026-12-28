<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Prepara uma cópia do banco para ambiente de teste: troca nome, documento, contato, endereço e texto
 * livre por dado inventado, e apaga senha, credencial, sessão e histórico. Só trabalha numa conexão
 * separada: o banco em uso é recusado. O que fica como está é uma lista ({@see self::FICA} e {@see self::NOME_DE_COISA});
 * coluna de texto nova, que ninguém classificou, sai trocada. No fim procura nome, documento, telefone e e-mail que tenham sobrado.
 */
final class CopiaSemDadoPessoalCommand extends Command
{
    protected $signature = 'copia:sem-dado-pessoal {--conexao= : Conexão do banco de teste, com a cópia já restaurada}';

    protected $description = 'Tira os dados pessoais de uma cópia do banco usada para teste';

    /** Tabelas de registro, credencial e conversa: numa cópia de teste não fazem falta. */
    private const ESVAZIAR = '/^(_|activity_log|sessions|jobs|failed_jobs|notifications|password_reset|oauth_|acesso_(apagados|entradas|aparelhos|leituras|credenciais|exportacoes)|support_access|.*_(webhook|entregas|logs?|mensagens|messages|conversas?|conversations?)$|.*(credenc|credential|certificado|token|segredo).*|whatsapp_|jana_|mcp_|copiloto_|media$|.*_trilha$|aiassistance_|customer_memory$|legacy_archive|clients_feedbacks$|forja_motor_)/';

    /** Prontuário, laudo, exame e perfil social: dado de saúde não sai nem trocado. O cadastro do paciente fica, com nome inventado. */
    private const SAUDE = '/^(fisio_(records|laudos|patient_(social|documents|medications)|pre_anamneses|questionnaire|document_transcriptions|issued_documents|health_receipts|consents|study_|progression|jornada|escalas)|med_(registros|alergias|medicamentos|escores|documentos)|(psi|nut|ss|to|dfib|np)_(?!alimentos)|lc_(evolucoes|respostas|metas|assinaturas|consentimentos)|assoc_(aposentadoria|laudo|consentimentos|cadastros_pendentes)|ef_(ajustes|passagens|planos)|clinica_(historicos|rascunhos))/';

    private const GERAL = 'geral';

    /** Coluna de texto => o que entra no lugar. A primeira que casar vale; o que não casa fica. */
    private const TROCAS = [
        '/(senha|password|remember_token|secret|segredo|token|api_?key|pin$|pwd|certificado|pfx|csc)/i' => 'NULL',
        '/e?mail/i' => "CONCAT('pessoa', %ID%, '@exemplo.test')",
        '/^username$/i' => "CONCAT('usuario', %ID%)",
        '/(cpf|cnpj|tax_number|^rg$|_rg$|documento|id_proof_number|passaporte|inscricao|ie_rg|(^|_)(ie|im)$|renavam|chassis|pis|ctps|cnh|cartao_sus|cns)/i' => "LPAD(%ID%, 11, '0')",
        '/(phone|mobile|telefone|celular|fone|whatsapp|landline|alternate_number|contact_number|alt_number|family_number|contact_no$|^tel\d*$|phone_e164)/i' => "CONCAT('0000', LPAD(%ID%, 7, '0'))",
        '/(address|endereco|logradouro|^rua|street|bairro|neighborhood|complemento|zip_code|cep|landmark|shipping_to|delivered_to)/i' => "'Endereço de teste'",
        // Cartão, conta e chave de pagamento: nem inventado fica, para nada parecer cobrável.
        '/(card_(number|security|transaction_number)|card_(month|year)$|bank_account|chave_pix|pix_(emv|qr)|(^|_)agencia|^conta(_dv)?$|cheque_number)/i' => "'0'",
        '/(^|_)(placa|plate)$/i' => "'TST0000'",
        '/^(first_name|last_name|surname|name|nome|nome_.*|.*_nome|card_holder_name|payer_name|contact_name|cliente_descricao|titular|.*_titular|supplier_business_name|fantasia|razao_social|apelido|contato|mae|pai|bank_details|guardian_name|paciente|responsavel|emitente|sacado|beneficiario|favorecido|.*razao_social|nome_fantasia)$/i' => "CONCAT('Nome ', %ID%)",
        // O que veio de banco, loja virtual ou operadora traz nome e documento por dentro: sai inteiro.
        '/(payload|^(request|response|raw)_(json|body|data)$)/i' => "'{}'",
        '/^(gender|genero|sexo|raca|raca_cor|etnia|blood_group|religiao|orientacao_sexual|diagnostico.*|cid|cid10|cid_.*|deficiencia.*)$/i' => 'NULL',
        '/(note|notes|observa|descri..o_livre|anotac|comentario|mensagem|additional_notes|staff_note|prontuario|evolucao|queixa|anamnese|historico|custom_field)/i' => "'Texto de teste'",
        '/(dob|birth|nascimento)/i' => "'1980-01-01'",
        '/(latitude|longitude|^ip$|ip_address|user_agent|fb_link|twitter|social_media)/i' => 'NULL',
    ];

    /**
     * Texto que fica: tipo, situação, código de tabela fiscal, medida, preferência de tela. Nada aqui é escrito à mão sobre alguém.
     * Vale para coluna de texto e, na segunda lista, para coluna estruturada.
     */
    private const FICA = '/^(tipo|type|status|situacao|estado|modelo|mode|modo|modal|modalidade|kind|gateway|provider|driver|engine|method|metodo|canal|origem|source|natureza|papel|fase|etapa|area|turno|nivel|prioridade|priority|severity|escopo|escala|janela|periodo|sentido|direcao|moeda|currency|symbol|country|sortname|language|locale|theme_color|cor|color|slug|sku|sub_sku|sku_prefix|code|codigo|cod|key|numero|serie|versao|unidade|medida|tamanho|marca|bandeira|sigla|image|weight|cest|cbenef|c_benef|c_class_trib|ean|epc|ref_no|invoice_no|guard_name|migration|user_type|short_(name|code)|actual_name|time_zone|date_format|decimal_separator|thousand_separator|mes|ano|year|month|periodo|competencia.*|cfop.*|ncm.*|cst.*|csosn.*|cstat.*|uf|uf_.*|ibscbs_.*|lc116_.*|calcula_.*|vbc.*|tax_label_.*|.*_label|ref_no_prefixes|(tipo|status|situacao|modelo|modo|canal|unidade|papel|fase|etapa|nivel|indice|versao)_.*|.*_(type|tipo|status|unit|unidade|modelo|mode|modo|slug|class|prefix|color|format|version|versao|situacao|etapa|canal|origem|chave_tipo)|enabled_modules|pos_settings|common_settings|keyboard_shortcuts|weighing_scale_setting|custom_labels|(repair|manufacturing|essentials|crm|asset|repair_jobsheet)_settings|package_details|custom_permissions|financial_year|combo_variations|sub_unit_ids|barcode_type|pay_method|payment_status)$/';

    private const FICA_ESTRUTURA = '/^(regras|regras_.*|regra_geral|config_tela|modulos|eventos|variacoes_alvo|colunas|ajustes|precos_json|exige_json|formas|opcoes|etapas|enabled_modules|pos_settings|common_settings|keyboard_shortcuts|weighing_scale_setting|custom_labels|(repair|manufacturing|essentials|crm|asset|repair_jobsheet)_settings|package_details|custom_permissions|ufs_percurso|equipment|steps)$/';

    /** Nome aqui é de coisa, não de gente: fica, para o teste continuar fazendo sentido. */
    private const NOME_DE_COISA = '/^(products?|variations?|product_variations|brands|categories|units|tax_rates|roles|permissions|currencies|migrations|packages|modules|system|invoice_schemes|variation_.*|barcodes|warranties|selling_price_groups|accounts?_types?|expense_categories|.*_(etapas|modelos|tipos|status(es)?|categorias)|natureza_operacaos|nfe_fiscal_rules|nfe_operacoes_fiscais|sale_process.*|sale_stage_action.*|fsm_.*|cest.*|ncm.*|cfop.*|countries|payment_types|res_product_modifier_sets|acesso_regras|assoc_leis)$/';

    /** Quantos nomes do cadastro, e quantos valores por coluna, a busca final compara. */
    private const NOMES_LIDOS = 5000;

    public function handle(): int
    {
        $nome = (string) $this->option('conexao');
        $config = config("database.connections.{$nome}");
        if ($nome === '' || $nome === config('database.default') || ! is_array($config) || ($config['database'] ?? null) === DB::getDatabaseName()) {
            $this->error('Informe em --conexao um banco separado. O banco em uso nunca é tocado.');

            return self::INVALID;
        }
        $c = DB::connection($nome);
        $gente = $this->nomesDeGente($c); // antes de trocar: depois não há mais com o que comparar
        $c->statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $this->limpar($c);
        } finally {
            $c->statement('SET FOREIGN_KEY_CHECKS = 1');
        }
        $sobrou = $this->procurar($c, $gente);
        foreach ($sobrou as $s) {
            $this->error("Ainda parece ter dado pessoal: {$s}");
        }
        $this->line($sobrou === [] ? 'Cópia pronta para teste.' : 'Não use a cópia até tratar as colunas acima.');

        return $sobrou === [] ? self::SUCCESS : self::FAILURE;
    }

    private function limpar(Connection $c): void
    {
        $unicas = $this->unicas($c);
        $sal = bin2hex(random_bytes(16));
        foreach ($this->tabelas($c) as $tabela => $colunas) {
            if (preg_match(self::ESVAZIAR, $tabela) === 1 || preg_match(self::SAUDE, $tabela) === 1) {
                $c->table($tabela)->truncate(); // e não delete: tabela que só recebe linha recusa apagar

                continue;
            }
            $id = isset($colunas['id']) ? '`id`' : '1';
            $sets = [];
            foreach ($colunas as $col => $d) {
                $novo = $this->troca($tabela, $col, $d);
                if ($novo === self::GERAL) {
                    $sets[] = $this->semClassificar($col, $d, $id, isset($unicas[$tabela][$col]) ? $sal : null);
                } elseif ($novo !== null) {
                    // Valor igual em toda linha não cabe em coluna que não se repete: entra um código.
                    $repete = ! str_contains($novo, '%ID%') || $id === '1';
                    $novo = $repete && isset($unicas[$tabela][$col]) && ! ($novo === 'NULL' && $d['nula']) ? self::codigo($sal, $col) : str_replace('%ID%', $id, $novo);
                    $valor = $novo === 'NULL' ? ($d['nula'] ? 'NULL' : "''") : ($d['tamanho'] ? "LEFT({$novo}, {$d['tamanho']})" : $novo);
                    // Texto longo pode ser estrutura guardada como texto, e o banco recusa outra coisa nela.
                    $valor = $d['tipo'] === 'longtext' && $valor !== 'NULL' ? "IF(JSON_VALID(`{$col}`), '{}', {$valor})" : $valor;
                    // Vazio continua vazio: preencher mudaria o que o teste enxerga.
                    $vazio = $d['tamanho'] || str_contains($d['tipo'], 'text') ? " OR `{$col}` = ''" : '';
                    $sets[] = "`{$col}` = IF(`{$col}` IS NULL{$vazio}, `{$col}`, {$valor})";
                }
            }
            if ($sets !== []) {
                $c->statement("UPDATE `{$tabela}` SET ".implode(', ', $sets));
            }
        }
    }

    /**
     * Coluna que ninguém classificou: estrutura vira estrutura vazia, texto vira texto neutro. Em coluna que não se repete,
     * um código sem volta no lugar, para a cópia não falhar por valor repetido.
     *
     * @param  array{tipo: string, nula: bool, tamanho: int|null}  $d
     */
    private function semClassificar(string $col, array $d, string $id, ?string $sal): string
    {
        if (str_contains($d['tipo'], 'blob') || str_contains($d['tipo'], 'binary')) {
            return "`{$col}` = ".($d['nula'] ? 'NULL' : "''");
        }
        $vazia = "IF(LEFT(TRIM(CAST(`{$col}` AS CHAR)), 1) = '[', '[]', '{}')";
        if ($d['tipo'] === 'json') {
            return "`{$col}` = IF(`{$col}` IS NULL, NULL, {$vazia})";
        }
        $texto = $sal === null ? "CONCAT('Texto ', {$id})" : self::codigo($sal, $col);
        $texto = $d['tamanho'] ? "LEFT({$texto}, {$d['tamanho']})" : $texto;
        $cabe = ! $d['tamanho'] || $d['tamanho'] > 20 ? "IF(JSON_VALID(`{$col}`), {$vazia}, {$texto})" : $texto;

        return "`{$col}` = IF(`{$col}` IS NULL OR `{$col}` = '', `{$col}`, {$cabe})";
    }

    /** Código sem volta, diferente para cada valor. Em pedaços de dez: número comprido no meio dele pareceria documento na busca final. */
    private static function codigo(string $sal, string $col): string
    {
        $h = "SHA2(CONCAT('{$sal}', `{$col}`), 256)";

        return "CONCAT_WS('g', LEFT({$h}, 10), SUBSTR({$h}, 11, 10), SUBSTR({$h}, 21, 10))";
    }

    /** @return array<string, array<string, true>> colunas em índice que não aceita repetição, fora a chave da tabela */
    private function unicas(Connection $c): array
    {
        $lista = [];
        foreach ($c->select('SELECT TABLE_NAME t, COLUMN_NAME n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND NON_UNIQUE = 0') as $l) {
            $lista[$l->t][$l->n] = true;
        }

        return $lista;
    }

    /** @param  array{tipo: string, nula: bool, tamanho: int|null}  $d */
    private function troca(string $tabela, string $coluna, array $d): ?string
    {
        $data = in_array($d['tipo'], ['date', 'datetime', 'timestamp'], true);
        $texto = in_array($d['tipo'], ['varchar', 'char', 'text', 'mediumtext', 'longtext', 'tinytext'], true);
        $estrutura = $d['tipo'] === 'json' || str_contains($d['tipo'], 'blob') || str_contains($d['tipo'], 'binary');
        if (! $data && ! $texto && ! $estrutura) {
            return null; // número, data e lista fechada do banco
        }
        // No MariaDB a coluna estruturada aparece como texto longo.
        $fica = $texto && preg_match(self::FICA, $coluna) === 1 || ($estrutura || $d['tipo'] === 'longtext') && preg_match(self::FICA_ESTRUTURA, $coluna) === 1;
        $padrao = $data || $fica || preg_match(self::NOME_DE_COISA, $tabela) === 1 ? null : self::GERAL;
        if ($estrutura) {
            return $padrao;
        }
        foreach (self::TROCAS as $qual => $novo) {
            if (preg_match($qual, $coluna) !== 1) {
                continue;
            }
            if (str_starts_with($novo, "CONCAT('Nome") && preg_match(self::NOME_DE_COISA, $tabela) === 1) {
                return null;
            }

            return str_contains($novo, '1980') === $data ? $novo : $padrao;
        }

        return $padrao;
    }

    /**
     * Nome e último sobrenome de quem está no cadastro, aos pares, para achar gente em coluna que ficou.
     *
     * @return array<string, true>
     */
    private function nomesDeGente(Connection $c): array
    {
        $lista = [];
        foreach (['contacts' => 'name', 'users' => "CONCAT_WS(' ', first_name, last_name)"] as $tabela => $nome) {
            if ($c->getSchemaBuilder()->hasTable($tabela)) {
                foreach ($c->table($tabela)->orderByDesc('id')->limit(self::NOMES_LIDOS)->pluck($c->raw($nome)) as $n) {
                    $partes = $this->palavras((string) $n);
                    if (count($partes) > 1 && ! ctype_digit((string) end($partes))) {
                        $lista[$partes[0].' '.$partes[1]] = $lista[$partes[0].' '.end($partes)] = true;
                    }
                }
            }
        }

        return $lista;
    }

    /** @return array<int, string> palavras de três letras ou mais, sem acento nem maiúscula */
    private function palavras(string $texto): array
    {
        return array_values(array_filter(preg_split('/[^a-z0-9]+/', \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($texto))) ?: [], fn (string $p) => strlen($p) > 2));
    }

    /** @param  array<string, true>  $gente */
    private function temGente(Connection $c, string $tabela, string $coluna, array $gente): bool
    {
        if ($gente === []) {
            return false;
        }
        foreach ($c->table($tabela)->whereNotNull($coluna)->distinct()->limit(self::NOMES_LIDOS)->pluck($coluna) as $v) {
            $p = $this->palavras((string) $v);
            for ($i = 1, $n = count($p); $i < $n; $i++) {
                if (isset($gente[$p[$i - 1].' '.$p[$i]])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Amostra de cada coluna de texto, atrás de e-mail, CPF, CNPJ, telefone e nome de quem estava no cadastro.
     *
     * @param  array<string, true>  $gente
     * @return array<int, string>
     */
    private function procurar(Connection $c, array $gente): array
    {
        $achado = [];
        foreach ($this->tabelas($c) as $tabela => $colunas) {
            foreach ($colunas as $col => $d) {
                if (! in_array($d['tipo'], ['varchar', 'text', 'mediumtext', 'longtext', 'json'], true)) {
                    continue;
                }
                $tem = $c->table($tabela)->where(fn ($q) => $q
                    ->whereRaw("CAST(`{$col}` AS CHAR) REGEXP '[A-Za-z0-9._-]+@[A-Za-z0-9-]+[.][A-Za-z]{2,}' AND CAST(`{$col}` AS CHAR) NOT LIKE '%@exemplo.test%'")
                    ->orWhereRaw("CAST(`{$col}` AS CHAR) REGEXP '[0-9]{3}[.][0-9]{3}[.][0-9]{3}-[0-9]{2}|[0-9]{2}[.][0-9]{3}[.][0-9]{3}/[0-9]{4}-[0-9]{2}|[(][0-9]{2}[)] ?9?[0-9]{4}-?[0-9]{4}'"))->exists();
                if ($tem || $this->temNumeroDeGente($c, $tabela, $col) || preg_match(self::NOME_DE_COISA, $tabela) !== 1 && $this->temGente($c, $tabela, $col, $gente)) {
                    $achado[] = "{$tabela}.{$col}";
                }
            }
        }

        return $achado;
    }

    /** CPF só com números, conferido pelo dígito, e celular com DDD que existe: código de barras não passa por um nem por outro. */
    private function temNumeroDeGente(Connection $c, string $tabela, string $coluna): bool
    {
        $valores = $c->table($tabela)->whereRaw("CAST(`{$coluna}` AS CHAR) REGEXP '(^|[^0-9])(55)?[1-9]{2}[ -]?9[0-9]{4}[ -]?[0-9]{4}([^0-9]|$)|(^|[^0-9])[0-9]{11}([^0-9]|$)'")->whereRaw("CAST(`{$coluna}` AS CHAR) NOT LIKE '000%'")
            ->limit(500)->pluck($coluna);
        foreach ($valores as $v) {
            if (preg_match('/(?<!\d)(55)?(1[1-9]|2[12478]|3[1-578]|4[1-9]|5[1345]|6[1-9]|7[134579]|8[1-9]|9[1-9])[ -]?9\d{4}[ -]?\d{4}(?!\d)/', (string) $v) === 1) {
                return true;
            }
            preg_match_all('/(?<!\d)\d{11}(?!\d)/', (string) $v, $m);
            foreach ($m[0] as $n) {
                if (! str_starts_with($n, '000') && $this->ehCpf($n)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function ehCpf(string $n): bool
    {
        if (preg_match('/^(\d)\1{10}$/', $n) === 1) {
            return false;
        }
        foreach ([9, 10] as $t) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $n[$i] * ($t + 1 - $i);
            }
            if ((int) $n[$t] !== ($soma * 10 % 11) % 10) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, array<string, array{tipo: string, nula: bool, tamanho: int|null}>> */
    private function tabelas(Connection $c): array
    {
        $lista = [];
        foreach ($c->select("SELECT c.TABLE_NAME t, c.COLUMN_NAME n, c.DATA_TYPE d, c.IS_NULLABLE nu, c.CHARACTER_MAXIMUM_LENGTH m FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES tb ON tb.TABLE_SCHEMA = c.TABLE_SCHEMA AND tb.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = DATABASE() AND tb.TABLE_TYPE = 'BASE TABLE' AND c.EXTRA NOT LIKE '%GENERATED%' ORDER BY 1, c.ORDINAL_POSITION") as $l) {
            $lista[$l->t][$l->n] = ['tipo' => strtolower((string) $l->d), 'nula' => $l->nu === 'YES', 'tamanho' => $l->m !== null && $l->m < 65535 ? (int) $l->m : null];
        }

        return $lista;
    }
}
