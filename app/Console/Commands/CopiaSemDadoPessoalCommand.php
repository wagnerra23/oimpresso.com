<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Prepara uma cópia do banco para ambiente de teste: troca nome, documento, contato, endereço e texto
 * livre por dado inventado, e apaga senha, credencial, sessão e histórico. Só trabalha numa conexão
 * separada: o banco em uso é recusado. No fim procura documento, telefone e e-mail que tenham sobrado.
 */
final class CopiaSemDadoPessoalCommand extends Command
{
    protected $signature = 'copia:sem-dado-pessoal {--conexao= : Conexão do banco de teste, com a cópia já restaurada}';

    protected $description = 'Tira os dados pessoais de uma cópia do banco usada para teste';

    /** Tabelas de registro, credencial e conversa: numa cópia de teste não fazem falta. */
    private const ESVAZIAR = '/^(activity_log|sessions|jobs|failed_jobs|notifications|password_reset|oauth_|acesso_(apagados|entradas|aparelhos|leituras|credenciais|exportacoes)|support_access|.*_(webhook|entregas|logs?|mensagens|messages|conversas?|conversations?)$|.*(credenc|credential|certificado|token|segredo).*|whatsapp_|jana_|mcp_|media$)/';

    /** Prontuário, laudo, exame e perfil social: dado de saúde não sai nem trocado. O cadastro do paciente fica, com nome inventado. */
    private const SAUDE = '/^(fisio_(records|laudos|patient_(social|documents|medications)|pre_anamneses|questionnaire|document_transcriptions|issued_documents|health_receipts|consents|study_|progression|jornada|escalas)|med_(registros|alergias|medicamentos|escores|documentos)|(psi|nut|ss|to|dfib|np)_(?!alimentos)|lc_(evolucoes|respostas|metas|assinaturas|consentimentos)|assoc_(aposentadoria|laudo|consentimentos|cadastros_pendentes)|ef_(ajustes|passagens|planos)|clinica_(historicos|rascunhos))/';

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

    /** Nome aqui é de coisa, não de gente: fica, para o teste continuar fazendo sentido. */
    private const NOME_DE_COISA = '/^(products?|variations?|product_variations|brands|categories|units|tax_rates|roles|permissions|currencies|migrations|packages|modules|system|invoice_(schemes|layouts)|variation_.*|barcodes|warranties|selling_price_groups|accounts?_types?|expense_categories|.*_(etapas|modelos|tipos|status(es)?|categorias))$/';

    public function handle(): int
    {
        $nome = (string) $this->option('conexao');
        $config = config("database.connections.{$nome}");
        if ($nome === '' || $nome === config('database.default') || ! is_array($config) || ($config['database'] ?? null) === DB::getDatabaseName()) {
            $this->error('Informe em --conexao um banco separado. O banco em uso nunca é tocado.');

            return self::INVALID;
        }
        $c = DB::connection($nome);
        $c->statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $this->limpar($c);
        } finally {
            $c->statement('SET FOREIGN_KEY_CHECKS = 1');
        }
        $sobrou = $this->procurar($c);
        foreach ($sobrou as $s) {
            $this->error("Ainda parece ter dado pessoal: {$s}");
        }
        $this->line($sobrou === [] ? 'Cópia pronta para teste.' : 'Não use a cópia até tratar as colunas acima.');

        return $sobrou === [] ? self::SUCCESS : self::FAILURE;
    }

    private function limpar(Connection $c): void
    {
        foreach ($this->tabelas($c) as $tabela => $colunas) {
            if (preg_match(self::ESVAZIAR, $tabela) === 1 || preg_match(self::SAUDE, $tabela) === 1) {
                $c->table($tabela)->truncate(); // e não delete: tabela que só recebe linha recusa apagar

                continue;
            }
            $id = isset($colunas['id']) ? '`id`' : '1';
            $sets = [];
            foreach ($colunas as $col => $d) {
                $novo = $this->troca($tabela, $col, $d);
                if ($novo !== null) {
                    $novo = str_replace('%ID%', $id, $novo);
                    $valor = $novo === 'NULL' ? ($d['nula'] ? 'NULL' : "''") : ($d['tamanho'] ? "LEFT({$novo}, {$d['tamanho']})" : $novo);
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

    /** @param  array{tipo: string, nula: bool, tamanho: int|null}  $d */
    private function troca(string $tabela, string $coluna, array $d): ?string
    {
        $data = in_array($d['tipo'], ['date', 'datetime', 'timestamp'], true);
        foreach (self::TROCAS as $padrao => $novo) {
            if (preg_match($padrao, $coluna) !== 1) {
                continue;
            }
            if (str_starts_with($novo, "CONCAT('Nome") && preg_match(self::NOME_DE_COISA, $tabela) === 1) {
                return null;
            }
            $ehData = str_contains($novo, '1980');
            if ($novo === "'{}'" && $d['tipo'] === 'json') {
                return $novo;
            }

            return $ehData === $data && ($data || in_array($d['tipo'], ['varchar', 'char', 'text', 'mediumtext', 'longtext', 'tinytext'], true)) ? $novo : null;
        }

        return null;
    }

    /** Amostra de cada coluna de texto, atrás de e-mail, CPF, CNPJ e telefone. @return array<int, string> */
    private function procurar(Connection $c): array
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
                if ($tem || $this->temCpfSemPontuacao($c, $tabela, $col)) {
                    $achado[] = "{$tabela}.{$col}";
                }
            }
        }

        return $achado;
    }

    /** CPF só com números: confere o dígito, para código de barras e telefone não passarem por documento. */
    private function temCpfSemPontuacao(Connection $c, string $tabela, string $coluna): bool
    {
        $valores = $c->table($tabela)->whereRaw("CAST(`{$coluna}` AS CHAR) REGEXP '(^|[^0-9])[0-9]{11}([^0-9]|$)'")->whereRaw("CAST(`{$coluna}` AS CHAR) NOT LIKE '000%'")
            ->limit(500)->pluck($coluna);
        foreach ($valores as $v) {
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
