<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Onde os módulos guardam nome, telefone, documento e recado de pessoa fora da ficha (UC-VLOJ-381 e UC-SAASS-25). Uma lista
 * só serve ao pedido de uma pessoa (`daPessoa`) e ao fim do contrato da empresa (`daEmpresa`); o teste que lê o banco
 * acusa a tabela nova que ninguém classificou.
 *
 * O caminho diz como chegar à ficha: `coluna` é a própria ficha; `coluna>tabela` passa por outra. Sem caminho, a linha não
 * diz de quem é: só sai com a empresa inteira. O que o banco não deixa mudar (documento assinado e trilha do processo
 * jurídico) fica: é a guarda do advogado. Tier 0: a empresa é sempre explícita.
 */
final class PessoasNosModulos
{
    /** Como cada tabela do meio aponta para a ficha. */
    private const MEIO = ['assoc_associadas' => 'contact_id', 'fisio_patients' => 'contact_id', 'np_pacientes' => 'contact_id', 'transactions' => 'contact_id', 'service_orders' => 'contact_id',
        'comvis_orcamentos' => 'contato_id', 'cv_ordens_producao' => 'contato_id', 'vehicles' => 'contact_id', 'crm_deals' => 'contact_id'];

    /** tabela => [caminho, o que fica em cada coluna]. `{id}` vira o número da linha, onde a coluna não pode repetir; `{cifrado}`, um vazio cifrado. */
    public const LIMPA = [
        'clinica_marcacoes' => ['contact_id', ['nome' => 'Pessoa', 'celular' => null]],
        'clinica_responsaveis' => ['contact_id', ['nome' => 'Responsável', 'celular' => null]],
        'clinica_pedidos_titular' => ['contact_id', ['pedido' => null, 'resposta' => null]],
        'assoc_dependentes' => ['associada_id>assoc_associadas', ['nome' => 'Dependente', 'nascimento' => null]],
        'assoc_evento_inscricoes' => ['associada_id>assoc_associadas', ['nome' => 'Pessoa', 'celular' => null, 'pessoa_hash' => 'apagado-{id}']],
        'assoc_negativas' => ['associada_id>assoc_associadas', ['o_que_disseram' => null]],
        'assoc_cadastros_pendentes' => ['contact_id', ['celular_hash' => null, 'celular_cifrado' => null, 'nome_cifrado' => null, 'cidade_cifrada' => null]],
        'assoc_voluntarios' => [null, ['nome' => 'Voluntário']],
        'assoc_familias' => [null, ['nome' => '{cifrado}', 'telefone' => null, 'chave' => 'apagado-{id}']],
        'assoc_cesta_entregas' => [null, ['motivo' => null, 'quem_recebeu' => null]],
        'assoc_alimento_entradas' => ['contact_id', ['doador' => 'Doador']],
        'assoc_associacoes' => [null, ['diretoria' => null, 'notas_internas' => null]],
        'assoc_contrato_operador_aceites' => [null, ['aceito_por_nome' => 'Pessoa']],
        'jr_partes' => ['contact_id', ['nome' => 'Parte', 'nome_chave' => 'parte', 'documento' => null, 'documento_hash' => null]],
        'jr_cadastros' => ['contact_id', ['dados' => '{cifrado}', 'arquivos' => '[]']],
        'jr_casos' => [null, ['titulo' => null]],
        'jr_provas' => [null, ['titulo' => 'Documento', 'texto_lido' => null, 'sugestao' => null]],
        'jr_andamentos' => [null, ['texto' => '', 'para_cliente' => null]],
        'forja_motor_emails' => [null, ['remetente' => null, 'remetente_nome' => null, 'assunto' => null]],
        'forja_motor_memoria' => [null, ['texto' => '', 'pessoa_nome' => null, 'dados' => null]],
        'employee_performance' => [null, ['heuristic_name' => null, 'display_name' => null, 'temas_dominantes' => null]],
        'np_convites_profissional' => ['contact_id', ['nome_paciente' => 'Paciente', 'nome_profissional' => 'Profissional', 'contato_mascara' => '']],
        'loja_auto_pedidos' => ['venda_id>transactions', ['cpf' => null]],
        'loja_nivel_da_venda' => ['contact_id', ['nome' => null]],
        'ponto_colaborador_config' => [null, ['cpf' => null, 'pis' => null]],
        'essentials_attendances' => [null, ['ip_address' => null, 'clock_in_note' => null, 'clock_out_note' => null, 'clock_in_location' => null, 'clock_out_location' => null]],
        'app_entregas' => ['transaction_id>transactions', ['recebido_por' => 'Pessoa', 'documento' => null, 'lat' => null, 'lng' => null]],
        'transaction_orcamento_aceites' => ['transaction_id>transactions', ['nome_cliente' => null, 'comentario' => null, 'ip' => null]],
        'venda_retiradas' => ['transaction_id>transactions', ['nome' => 'Pessoa autorizada', 'parentesco' => null, 'doc_final' => null]],
        'oficina_agendamentos' => ['contact_id', ['observacao' => null]],
        'oficina_os_fichas' => ['service_order_id>service_orders', ['deixado_por' => null, 'retirado_por' => null, 'retirada_autorizada_por' => null, 'objetos_deixados' => null, 'socorro_local' => null]],
        'oficina_os_assinaturas' => ['service_order_id>service_orders', ['recebido_por' => null]],
        'vehicles' => ['contact_id', ['plate' => 'APAGADO', 'secondary_plate' => null, 'chassis' => null, 'secondary_chassis' => null, 'renavam' => null, 'notes' => null]],
        'comvis_autorizados' => ['contato_id', ['nome' => 'Pessoa autorizada']],
        'comvis_chamados' => ['contato_id', ['quem' => null, 'telefone' => null]],
        'comvis_locais' => ['contato_id', ['nome' => 'Local', 'endereco' => null, 'responsavel' => null, 'telefone' => null]],
        'comvis_orcamentos' => ['contato_id', ['entregar_a' => null, 'entregar_endereco' => null, 'instalacao_json' => null]],
        'comvis_visitas' => ['contato_id', ['endereco' => null, 'contato_local' => null, 'telefone_local' => null]],
        'comvis_parceiros' => ['contato_id', ['nome' => 'Parceiro', 'telefone' => null, 'documentos_json' => null]],
        'cv_ordens_producao' => ['contato_id', ['endereco_instalacao_json' => null]],
        'cv_instalacoes' => ['ordem_id>cv_ordens_producao', ['endereco_json' => null, 'lat_lng_inicio' => null, 'lat_lng_fim' => null, 'assinatura_cliente_url' => null]],
        'comvis_entregas' => [null, ['recebido_por' => null]],
        'comvis_portfolio' => [null, ['autorizado_por' => null]],
        'cv_instalacao_comprovantes' => [null, ['assinado_por' => null]],
        'crm_schedules' => ['contact_id', ['title' => 'Atividade', 'description' => null, 'followup_additional_info' => null]],
        'crm_proposals' => ['contact_id', ['subject' => 'Proposta', 'body' => '', 'cc' => null, 'bcc' => null]],
        'crm_deals' => ['contact_id', ['titulo' => 'Negócio', 'metadata' => null]],
        'crm_negocio_pessoas' => ['deal_id>crm_deals', ['nome' => 'Pessoa', 'email' => null, 'telefone' => null]],
        'crm_ofertas' => ['contact_id', ['decidida_por' => null, 'decidida_cargo' => null, 'decidida_ip' => null, 'decidida_navegador' => null]],
        'crm_fechamentos' => ['contact_id', ['aceito_por' => null, 'assinantes' => null]],
        'crm_implantacoes' => ['contact_id', ['aceita_por' => null]],
        'whatsapp_atendimentos' => ['contact_id', ['solucao' => null, 'respostas_do_formulario' => null]],
        'whatsapp_apontamentos' => ['contact_id', ['descricao' => null]],
        'clients_feedbacks' => ['contact_id', ['reporter_name' => null, 'literal' => '', 'contexto' => null, 'signature' => null, 'browser_console_dump' => null, 'screenshot_url' => null, 'url_seen' => null]],
        'whatsapp_reminders' => ['contact_id', ['body' => '']],
        'fin_extrato_lancamentos' => [null, ['contraparte_nome' => null, 'contraparte_documento' => null, 'descricao' => 'Lançamento', 'raw_payload' => '{}']],
        'voz_sinais' => [null, ['autor_nome' => null]],
        'voz_sinal_movimentos' => [null, ['autor_nome' => null]],
        'acesso_revisoes' => [null, ['fechada_por_nome' => null]],
        'janaia_connections' => [null, ['user_name' => '', 'user_email' => '', 'ip_address' => '', 'machine_name' => '']],
        'nfe_contadores' => [null, ['nome' => 'Contador', 'email' => 'apagado@invalido.test', 'crc' => null]],
        'nfe_contador_links' => [null, ['nome' => 'Contador', 'email' => 'apagado@invalido.test', 'crc' => null]],
        'nfe_envios_contador' => [null, ['email' => 'apagado@invalido.test']],
        'nfe_revisoes_contador' => [null, ['aceito_por_nome' => null, 'aceito_por_email' => null]],
        'lc_membros' => [null, ['nome' => null]],
        'veiculos' => [null, ['proprietario_nome' => 'Proprietário', 'proprietario_documento' => '', 'proprietario_ie' => '']],
        'transportadoras' => [null, ['razao_social' => 'Transportadora', 'cnpj_cpf' => '', 'logradouro' => '']],
    ];

    /** A linha inteira é da pessoa e não serve a mais nada. tabela => caminho */
    public const APAGA = ['fisio_patient_social' => 'patient_id>fisio_patients', 'assoc_aposentadoria' => 'associada_id>assoc_associadas', 'clinica_rascunhos' => 'contact_id', 'fin_dados_bancarios' => 'contato_id',
        'loja_chamadas' => 'contact_id', 'crm_rfm_clientes' => 'contact_id', 'whatsapp_lid_pn_map' => null, 'whatsapp_dados_do_cliente' => 'contact_id'];

    /** @return int quantos registros foram limpos */
    public function daPessoa(int $businessId, int $contactId): int
    {
        return $this->fazer($businessId, $contactId);
    }

    /** O contrato acabou e o prazo de guarda venceu: tudo o que a empresa tem, com ficha ou sem. */
    public function daEmpresa(int $businessId): int
    {
        return $this->fazer($businessId, null);
    }

    private function fazer(int $biz, ?int $ficha): int
    {
        $n = 0;
        foreach (self::LIMPA as $tabela => [$caminho, $colunas]) {
            if (($q = $this->linhas($tabela, $caminho, $biz, $ficha)) === null) {
                continue;
            }
            $novo = [];
            foreach (array_intersect_key($colunas, array_flip(Schema::getColumnListing($tabela))) as $coluna => $valor) {
                $novo[$coluna] = match (true) {
                    $valor === '{cifrado}' => Crypt::encryptString('{}'),
                    is_string($valor) && str_contains($valor, '{id}') => DB::raw('CONCAT('.DB::getPdo()->quote(str_replace('{id}', '', $valor)).', id)'),
                    default => $valor,
                };
            }
            $n += $novo === [] ? 0 : $q->update($novo);
        }
        foreach (self::APAGA as $tabela => $caminho) {
            $n += (int) $this->linhas($tabela, $caminho, $biz, $ficha)?->delete();
        }

        return $n;
    }

    /** Nulo quando a tabela não existe nesta base ou a linha não diz de quem é. */
    private function linhas(string $tabela, ?string $caminho, int $biz, ?int $ficha): ?Builder
    {
        if (! Schema::hasTable($tabela) || ($ficha !== null && $caminho === null)) {
            return null;
        }
        $q = DB::table($tabela)->where($tabela.'.business_id', $biz);

        return $ficha === null ? $q : self::daFicha($q, (string) $caminho, $biz, $ficha);
    }

    /** As linhas desta ficha, direto ou por outra tabela. */
    public static function daFicha(Builder $q, string $caminho, int $biz, int $ficha): Builder
    {
        [$coluna, $meio] = array_pad(explode('>', $caminho), 2, null);

        return $meio === null ? $q->where($q->from.'.'.$coluna, $ficha)
            : $q->whereIn($q->from.'.'.$coluna, fn (Builder $s) => $s->select('id')->from($meio)->where('business_id', $biz)->where(self::MEIO[$meio], $ficha));
    }

    /** @return list<string> */
    public static function tabelas(): array
    {
        return [...array_keys(self::LIMPA), ...array_keys(self::APAGA)];
    }
}
