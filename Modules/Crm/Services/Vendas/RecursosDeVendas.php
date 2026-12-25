<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Illuminate\Support\Facades\DB;

/**
 * Chaves por empresa das funções de venda e implantação (US-CRM-099). Toda função nasce DESLIGADA: sem
 * linha em `crm_recursos`, ou com `ligado` = 0, o CRM trabalha como antes e a rota da função responde 404.
 *
 * Quem liga é quem tem `crm.vendas.gerir`. Tier 0 (ADR 0093): o `$businessId` é sempre recebido e filtrado.
 */
final class RecursosDeVendas
{
    /** @var array<string, array{0: string, 1: string}> chave => [nome na tela, o que passa a acontecer] */
    public const CATALOGO = [
        'negocio_completo' => ['Negócio completo', 'O negócio ganha página própria, com história, tarefas e pessoas. Perder pede o motivo, e um engano pode ser reaberto.'],
        'funis_proprios' => ['Funis e etapas da empresa', 'A empresa define seus funis, as etapas, a chance de fechar, o prazo e o que precisa estar preenchido.'],
        'visao_por_vendedor' => ['Cada vendedor vê os seus', 'Vendedor vê só os próprios negócios; quem gerencia a equipe vê os da equipe; quem gerencia vendas vê todos.'],
        'distribuir_contatos' => ['Distribuir contatos novos', 'Contato que chega pelo site vai para o próximo vendedor da vez, com tarefa de primeiro retorno.'],
        'formulario_do_site' => ['Formulário do site', 'Um formulário para colar no site: quem preenche vira contato e negócio no funil, com a origem da campanha.'],
        'metas_e_relatorios' => ['Metas e relatórios de venda', 'Meta por vendedor, motivos de perda, tempo por etapa, origem das vendas e previsão.'],
        'proposta_com_itens' => ['Proposta com itens e aceite', 'Proposta com mensalidade e implantação, validade, versões, PDF e link em que o cliente aceita ou recusa.'],
        'tabela_de_precos' => ['Preço só da tabela', 'O item da proposta sai da tabela de preços. O vendedor dá desconto, mas não inventa valor.'],
        'aprovar_desconto' => ['Aprovar desconto alto', 'Proposta com desconto acima do limite espera aprovação antes de ir ao cliente.'],
        'fechamento' => ['Fechar com contrato', 'Só é ganho com cliente e proposta aceita ou valor confirmado. O contrato guarda o que foi vendido e o que foi prometido.'],
        'mensalidade_do_contrato' => ['Mensalidade a partir do contrato', 'O contrato vira mensalidade com o valor aceito, na data escolhida.'],
        'implantacao' => ['Implantação', 'Negócio ganho vira implantação com tarefas, prazos, horas, treinamentos, riscos e aceite.'],
        'link_da_implantacao' => ['Cliente acompanha a implantação', 'Um link mostra ao cliente o andamento e as tarefas que são dele, sem entrar no sistema.'],
        'primeiros_90_dias' => ['Primeiros 90 dias', 'Contatos de 7, 30, 60 e 90 dias, satisfação, alerta de quem não usa e reunião a cada três meses.'],
        'fila_de_migracao' => ['Fila de migração', 'Clientes do programa instalado em fila, com ondas, conferência, dia da virada e volta.'],
        'regras_automaticas' => ['Regras automáticas', 'Quando o negócio muda, cria uma tarefa ou um aviso para a equipe.'],
        'ajuda_da_ia' => ['Ajuda da IA na venda', 'A IA resume o negócio e escreve rascunhos para o vendedor revisar, dentro do limite de IA da empresa.'],
        'importar_contatos' => ['Importar lista de contatos', 'Traz contatos de uma planilha com a origem, mostra o que ficou de fora e permite desfazer.'],
        'contato_sem_repetir' => ['Não repetir contato', 'Contato novo precisa de telefone ou e-mail, e é recusado quando o telefone, o e-mail ou o documento já é de outro. Desligado, o sistema só avisa.'],
        'permissao_de_vendas' => ['Só cria contato e manda proposta quem tem a permissão', 'Criar lead pede a permissão de ver leads, e mandar proposta por e-mail pede a de propostas. Desligado, quem entra em Vendas faz os dois.'],
        'esquecer_contatos' => ['Apagar dados de contato parado', 'Todo mês, quem deixou contato e em dois anos não virou cliente perde nome, telefone, e-mail, documento, endereço, campos livres, retornos, notas e anexos, também na proposta. Não dá para desfazer.'],
    ];

    public function ligado(int $businessId, string $recurso): bool
    {
        return isset(self::CATALOGO[$recurso]) && DB::table('crm_recursos')
            ->where('business_id', $businessId)->where('recurso', $recurso)->where('ligado', true)->exists();
    }

    /** A rota da função desligada não existe para a empresa. */
    public function exigir(int $businessId, string $recurso): void
    {
        abort_unless($this->ligado($businessId, $recurso), 404);
    }

    /** @return array<string, bool> todas as chaves, ligadas ou não */
    public function daEmpresa(int $businessId): array
    {
        $ligados = DB::table('crm_recursos')->where('business_id', $businessId)->where('ligado', true)->pluck('recurso')->all();

        return array_map(fn ($chave) => in_array($chave, $ligados, true), array_combine(array_keys(self::CATALOGO), array_keys(self::CATALOGO)));
    }

    /** @return list<array{recurso: string, nome: string, efeito: string, ligado: bool}> */
    public function paraTela(int $businessId): array
    {
        $ligados = $this->daEmpresa($businessId);

        return array_map(fn (string $chave) => [
            'recurso' => $chave, 'nome' => self::CATALOGO[$chave][0], 'efeito' => self::CATALOGO[$chave][1], 'ligado' => $ligados[$chave],
        ], array_keys(self::CATALOGO));
    }

    public function definir(int $businessId, string $recurso, bool $ligado, ?int $userId): void
    {
        if (! isset(self::CATALOGO[$recurso])) {
            throw new \DomainException('Função desconhecida.');
        }
        if ($recurso === 'fila_de_migracao' && $ligado && ! EmpresaOperadora::e($businessId)) {
            throw new \DomainException('A fila de migração é só da empresa que opera o sistema.');
        }
        if ($recurso === 'funis_proprios' && ! $ligado) {
            $n = DB::table('crm_deals')->where('business_id', $businessId)->whereNotNull('funil_id')->whereNull('deleted_at')->whereNotIn('stage', ['ganho', 'perdido'])->count();
            if ($n > 0) {
                throw new \DomainException("Há {$n} negócio(s) em aberto nos funis próprios. Eles sumiriam da tela.");
            }
        }
        DB::table('crm_recursos')->upsert(
            [['business_id' => $businessId, 'recurso' => $recurso, 'ligado' => $ligado, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]],
            ['business_id', 'recurso'],
            ['ligado', 'user_id', 'updated_at'],
        );
    }
}
