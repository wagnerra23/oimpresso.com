<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Facades\DB;

/**
 * Chaves por empresa das funções novas da gráfica (US-COMVIS-024). Toda função nasce DESLIGADA: sem linha em
 * `comvis_recursos`, ou com `ligado` = 0, a empresa trabalha como antes e a rota da função responde 404.
 *
 * Quem liga é quem cuida do cadastro da gráfica (`comvis.material.manage`), na tela Materiais.
 * Tier 0 (ADR 0093): o `$businessId` é sempre recebido e filtrado.
 */
final class RecursosDaGrafica
{
    /** @var array<string, array{0: string, 1: string}> chave => [nome na tela, o que passa a acontecer] */
    public const CATALOGO = [
        'mudar_instalacao' => ['Remarcar e cancelar instalação', 'A instalação pode ser remarcada, cancelada ou marcada como "não deu", com motivo. A equipe volta a ficar livre.'],
        'cancelar_os' => ['Cancelar OS', 'Mostra o que já foi gasto antes de cancelar e guarda quanto cobrar.'],
        'mudar_aceito' => ['Mudar pedido já aceito', 'Cria uma nova versão do orçamento. A OS só muda quando o cliente aceita.'],
        'repetir_orcamento' => ['Repetir orçamento', 'Copia medidas, acabamentos e cliente, com o preço de hoje.'],
        'aceite_parcial' => ['Cliente aceita só parte', 'No link, o cliente escolhe os itens. O resto vira outro orçamento em aberto.'],
        'perder_orcamento' => ['Orçamento perdido com motivo', 'Encerra o orçamento e guarda por que não fechou.'],
        'terceiros' => ['Serviço de terceiro', 'Registra o que foi para fora, custo e prazo. A OS não sai para entrega com serviço pendente.'],
        'entregas' => ['Entrega em partes', 'Registra o que saiu, quem recebeu e o que falta, com etiqueta por volume.'],
        'pendencias' => ['Pendências antes de instalar', 'Local, documento, segurança e carga: o que faltar trava o agendamento ou a saída da equipe.'],
        'regras_preco' => ['Regras de preço', 'Faixas, contrato por cliente, urgência, dificuldade, pedido mínimo, margem mínima, chapa e instalação por componente.'],
        'custo_com_perda' => ['Custo com a perda do material', 'O custo previsto soma a perda % do cadastro do material, a mesma que já entra no preço. A margem mostrada fica menor e mais perto da real. Vale para o que for calculado depois de ligar.'],
        'espera_cliente' => ['Parar esperando o cliente', 'A OS para enquanto falta arte, sinal ou material do cliente; ao voltar, o prazo anda os mesmos dias.'],
        'alteracao_arte' => ['Alterações de arte contadas', 'Conta cada rodada de alteração e, acima do combinado, guarda o valor a cobrar.'],
        'retalhos' => ['Retalhos', 'Guarda a sobra de bobina ou chapa com a medida e mostra a que serve na OS.'],
        'pecas_do_cliente' => ['Peça do cliente', 'Registra o estado da peça ou do veículo na entrada, o dano e a devolução.'],
        'conferir_arquivo' => ['Conferir a arte antes de imprimir', 'Mostra se a imagem tem qualidade para o tamanho da peça, se a proporção bate e se a cor é de tela.'],
        'garantia' => ['Garantia por material', 'Mostra na OS entregue até quando vale a garantia e avisa quando já passou.'],
        'painel_producao' => ['Painel da produção', 'Fila do que falta imprimir com urgência e previsão, prazo por peça, pontualidade, refugo, lote e produção por máquina.'],
        'compra_das_os' => ['Compra somando as OS', 'Mostra quanto comprar de cada material para todas as OS abertas.'],
        'rota_do_dia' => ['Rota do dia', 'Entregas e instalações do dia, por horário e com o endereço.'],
        'andamento_link' => ['Link de andamento', 'O cliente vê em que etapa está o pedido, sem valor nem dado pessoal.'],
        'combinado_cliente' => ['Combinado com o cliente', 'Quem pode aprovar, padrão de cor com prova, multa por atraso, quem recebe e o pedido de compra.'],
        'aprovacao_dupla' => ['Duas aprovações', 'Acima do valor escolhido, o orçamento espera o comercial e o financeiro, uma pessoa para cada.'],
        'laudo' => ['Laudo de qualidade', 'Registra a conferência da OS e gera o laudo para mandar com o lote.'],
        'dado_variavel' => ['Dado variável', 'Confere nome, número ou código repetido e separa só os que falharam para reimprimir.'],
        'manutencao_maquina' => ['Manutenção da máquina', 'A máquina parada para manutenção não recebe etapa naquele horário.'],
        'faturar_partes' => ['Faturar por entrega', 'Cada entrega em partes pode virar uma venda; a venda final cobra só o que falta.'],
        'meta_equipe' => ['Meta da equipe', 'Mostra o vendido de cada equipe contra a meta e a comissão do supervisor.'],
        'limite_cliente' => ['Limite do cliente', 'Orçamento de cliente com conta vencida ou acima do limite do cadastro não vira OS.'],
        'empenho' => ['Empenho do governo', 'Controla o saldo do empenho por material, com preço e validade. O cadastro fica no Painel, em Empenhos.'],
        'outra_unidade' => ['Produzir em outra unidade', 'A OS vendida numa unidade é produzida em outra, e a fila mostra a de cada uma.'],
        'pedido_internet' => ['Pedido pela internet', 'O cliente pede pelo link da gráfica com o preço na hora; entra como rascunho para conferir.'],
        'automacao' => ['Avisos e contas automáticas', 'Aprende o ritmo da máquina, avisa o que vai atrasar ou acabar, sugere juntar material, mostra o preço de trabalho parecido e deixa pronto o texto de retorno.'],
        'ia_arte' => ['IA revisa o texto da arte', 'Aponta erro de escrita, telefone ou data antes de imprimir. Usa o limite de IA do mês; custa poucos centavos por arquivo.'],
        'ia_pedido' => ['IA lê o pedido do cliente', 'Cole o texto ou mande foto ou PDF e a calculadora vem preenchida para conferir. Usa o limite de IA do mês; custa poucos centavos por pedido.'],
        'liberar_producao' => ['Só produzir com arte e sinal', 'A OS fica parada até o cliente aprovar a arte e pagar o sinal. Quando os dois chegam ela volta sozinha e o prazo anda os mesmos dias.'],
        'comecar_avanca' => ['Começar o trabalho muda a etapa', 'Quando a produção começa, a OS que está em Arte passa sozinha para Produção. Desligado, a etapa só muda no botão.'],
        'ilhos_automatico' => ['Ilhós a cada 50 cm', 'Ilhós sem número conta um a cada 50 cm na volta da peça. Desligado, conta um por peça.'],
        'baixa_estoque' => ['Tirar o material do estoque', 'O impresso e o perdido saem do estoque ao terminar a impressão; o que ninguém apontou sai na entrega.'],
        'reserva_material' => ['Guardar o material para a OS', 'Quando o cliente aprova, o material fica guardado para aquela OS e o que falta aparece na lista de compra. Outra OS não começa com o que está guardado. Cancelar solta.'],
        'metro_da_bobina' => ['Metro real da bobina', 'Quem imprime diz quantos metros saíram do rolo e quanto sobrou. É esse metro que sai do estoque, dividido entre as OS impressas juntas, e a ficha mostra previsto e real.'],
        'faturar_os' => ['Venda da OS entregue', 'A OS entregue vira venda com o valor do orçamento, a comissão do vendedor e as parcelas combinadas. Não emite nota nem boleto.'],
        'faturar_por_loja' => ['Cobrar por loja da campanha', 'A OS de cada loja da rede vira uma venda. Precisa da venda da OS ligada e da regra do contador sobre em nome de quem cobrar.'],
        'aviso_pronto' => ['Avisar que está pronto', 'Manda WhatsApp ao cliente quando a OS chega à etapa Entrega.'],
        'proposta_com_opcoes' => ['Proposta com opções', 'Até três opções no mesmo link: o cliente compara, escolhe uma e as outras se encerram sozinhas.'],
        'envelopamento' => ['Envelopamento de veículo', 'Vistoria com fotos e assinatura antes de começar, vaga sem choque, data de devolver, mapa dos painéis e histórico pela placa.'],
        'visitas' => ['Visita técnica', 'Agenda por técnico, roteiro de perguntas, medidas e fotos no local. As medidas vão para o orçamento sem digitar de novo.'],
        'equipe_de_rua' => ['Equipe de rua', 'O dia de cada instalador no celular, hora de chegada e de saída, ocorrência, diário e material gasto no local.'],
        'extras_no_local' => ['Serviço a mais no local', 'O cliente aceita pelo link antes de a equipe fazer, e o valor entra na venda da OS.'],
        'manutencao' => ['Manutenção e contratos', 'Chamado com prazo, garantia de cada parte, contrato que gera a visita do período e os serviços do mês conferidos pelo cliente.'],
        'rede_de_lojas' => ['Rede de lojas', 'Uma campanha em muitas lojas: planilha, medida e endereço de cada uma, loja piloto, ondas, andamento por link e relatório com fotos.'],
        'pontos_instalados' => ['Pontos instalados', 'Cada placa com número, planta, conferência, histórico e etiqueta com QR que abre o pedido de manutenção.'],
        'terceirizados' => ['Instalador terceirizado', 'Instalador de outra cidade, com documento em dia, que abre só o serviço dele por um link e recebe por serviço.'],
        'saldo_da_os' => ['Sinal e saldo da OS', 'Registra o sinal e as parcelas que o cliente já pagou, mostra quanto falta e avisa quando a obra instalada ainda tem saldo.'],
        'portfolio' => ['Portfólio com o sim do cliente', 'A foto do trabalho só entra no portfólio depois que o cliente autoriza pelo link.'],
        'atencao_do_dia' => ['Atenção do dia', 'O que a equipe tem hoje, a instalação ameaçada, o que vence, o terceiro atrasado, o lembrete da véspera com o texto pronto e a sugestão de dia e equipe.'],
        'simular_arte' => ['Simular a arte na foto', 'Põe a arte em cima da foto da fachada, só para mostrar ao cliente.'],
        'ia_da_rua' => ['IA na visita, na arte e na campanha', 'Estima medida pela foto, confere os textos da arte, monta o relatório da visita, compara a foto da instalação e lê planilha e edital. Usa o limite de IA da empresa.'],
        'robo_whatsapp' => ['Assistente virtual no WhatsApp', 'Responde sozinho o cliente com preço de tabela e andamento do pedido, só no canal escolhido, e chama uma pessoa quando não sabe. Usa o limite de IA do mês.'],
        'treinamentos' => ['Treinamento da equipe', 'Trabalho em altura ou elétrica só aceita quem está com o treinamento em dia.'],
    ];

    /** Só o administrador do sistema liga: a venda entra no financeiro e no fiscal da empresa. */
    public const SO_ADMINISTRADOR = ['faturar_os', 'faturar_por_loja'];

    /** O número que a função deixa escolher: chave no `config_json`, rótulo na tela, unidade e limite de cima. */
    public const AJUSTES = [
        'liberar_producao' => ['campo' => 'sinal_pct', 'rotulo' => 'Sinal para produzir, em % do valor (o do cadastro do cliente vale antes)', 'maximo' => 100],
        'aprovacao_dupla' => ['campo' => 'limite', 'rotulo' => 'Pedir as duas aprovações acima de (R$)', 'maximo' => 999999999],
    ];

    public function ligado(int $businessId, string $recurso): bool
    {
        return isset(self::CATALOGO[$recurso]) && DB::table('comvis_recursos')
            ->where('business_id', $businessId)->where('recurso', $recurso)->where('ligado', true)->exists();
    }

    /** O apontamento pergunta o que se perdeu: interessa aos números do painel e à baixa do estoque. */
    public function anotaPerda(int $businessId): bool
    {
        return $this->ligado($businessId, 'painel_producao') || $this->ligado($businessId, 'baixa_estoque');
    }

    /** Este acabamento, sem número digitado, conta um a cada 50 cm na volta da peça (UC-CVACB-07). */
    public function ilhosAutomatico(int $businessId, string $nome): bool
    {
        return preg_match('/ilh[oó]s/iu', $nome) === 1 && $this->ligado($businessId, 'ilhos_automatico');
    }

    /** @return array<string, mixed> ajustes da função nesta empresa (ex.: m² por dia, valor que pede duas aprovações) */
    public function config(int $businessId, string $recurso): array
    {
        return json_decode((string) DB::table('comvis_recursos')->where('business_id', $businessId)->where('recurso', $recurso)->value('config_json'), true) ?: [];
    }

    /** @param array<string, mixed> $config só a função já ligada se ajusta */
    public function ajustar(int $businessId, string $recurso, array $config): void
    {
        $this->ligado($businessId, $recurso) || throw new \DomainException('Ligue a função antes de ajustar.');
        DB::table('comvis_recursos')->where('business_id', $businessId)->where('recurso', $recurso)->update(['config_json' => json_encode($config), 'updated_at' => now()]);
    }

    /** @return array<string, bool> todas as chaves, ligadas ou não */
    public function daEmpresa(int $businessId): array
    {
        $ligados = DB::table('comvis_recursos')->where('business_id', $businessId)->where('ligado', true)->pluck('recurso')->all();

        return array_map(fn ($chave) => in_array($chave, $ligados, true), array_combine(array_keys(self::CATALOGO), array_keys(self::CATALOGO)));
    }

    /** @return list<array{recurso: string, nome: string, efeito: string, ligado: bool, so_administrador: bool, aviso: string|null, ajuste: array{campo: string, rotulo: string, valor: float|null}|null}> */
    public function paraTela(int $businessId): array
    {
        $ligados = $this->daEmpresa($businessId);
        $ajuste = function (string $chave) use ($businessId, $ligados): ?array {
            $a = $ligados[$chave] ? (self::AJUSTES[$chave] ?? null) : null;
            $valor = $a === null ? null : ($this->config($businessId, $chave)[$a['campo']] ?? null);

            return $a === null ? null : ['campo' => $a['campo'], 'rotulo' => $a['rotulo'], 'valor' => $valor === null ? null : (float) $valor];
        };

        return array_map(fn (string $chave) => [
            'recurso' => $chave, 'nome' => self::CATALOGO[$chave][0], 'efeito' => self::CATALOGO[$chave][1], 'ligado' => $ligados[$chave],
            'so_administrador' => in_array($chave, self::SO_ADMINISTRADOR, true), 'aviso' => $this->aviso($businessId, $chave), 'ajuste' => $ajuste($chave),
        ], array_keys(self::CATALOGO));
    }

    /** O que falta na empresa para a função servir, dito antes e depois de ligar. */
    private function aviso(int $businessId, string $recurso): ?string
    {
        if ($recurso === 'aprovacao_dupla' && ! app(DuasAprovacoes::class)->temDuasPessoas($businessId)) {
            return 'Hoje só uma pessoa da empresa pode aprovar, ou nenhuma. As duas aprovações são de pessoas diferentes: sem uma segunda com acesso ao comercial ou ao financeiro, todo orçamento acima do valor fica parado.';
        }
        if ($recurso === 'baixa_estoque' && ($sem = app(MaterialComEstoque::class)->faltam($businessId)) !== []) {
            return (count($sem) === 1 ? "{$sem[0]} não controla estoque e não vai sair dele." : count($sem).' materiais não controlam estoque e não vão sair dele: '.implode(', ', array_slice($sem, 0, 4)).(count($sem) > 4 ? ' e outros.' : '.')).' Ligue em cada um na lista de materiais, no alto desta tela.';
        }

        if (in_array($recurso, ['reserva_material', 'metro_da_bobina'], true) && ! $this->ligado($businessId, 'baixa_estoque')) {
            return 'Ligue também "Tirar o material do estoque": sem ela esta função não muda nada.';
        }
        if ($recurso === 'metro_da_bobina' && ! DB::table('comvis_materiais')->where('business_id', $businessId)->whereNull('deleted_at')->where('largura_bobina_m', '>', 0)->whereNotNull('product_id')->exists()) {
            return 'Nenhum material tem a largura da bobina e um produto do estoque. Preencha na lista de materiais, no alto desta tela.';
        }

        return null;
    }

    public function definir(int $businessId, string $recurso, bool $ligado, ?int $userId): void
    {
        if (! isset(self::CATALOGO[$recurso])) {
            throw new \DomainException('Função desconhecida.');
        }
        if ($ligado && $recurso === 'faturar_os') { // sem os dois produtos a OS entregue não teria como virar venda
            foreach (app(ProdutosDoFaturamento::class)->garantir($businessId) as $p) {
                if ($p['controla_estoque']) {
                    throw new \DomainException("O produto {$p['sku']} controla estoque e a venda da OS não pode usar. Desligue o controle nele e ligue de novo.");
                }
            }
        }
        DB::table('comvis_recursos')->upsert(
            [['business_id' => $businessId, 'recurso' => $recurso, 'ligado' => $ligado, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]],
            ['business_id', 'recurso'],
            ['ligado', 'user_id', 'updated_at'],
        );
        if (! $ligado && in_array($recurso, ['reserva_material', 'baixa_estoque'], true)) { // ninguém mais consumiria a reserva
            app(ReservaDeMaterialDaOs::class)->soltarTodas($businessId);
        }
        // Desligou as duas funções que param a OS: a que ficou esperando arte ou sinal volta, senão não haveria botão para isso.
        if (! $ligado && in_array($recurso, ['liberar_producao', 'espera_cliente'], true) && ! $this->ligado($businessId, 'liberar_producao') && ! $this->ligado($businessId, 'espera_cliente')) {
            foreach (DB::table('comvis_os')->where('business_id', $businessId)->whereNull('deleted_at')->where('status_etapa', 'arte')->whereNotNull('parada_desde')->whereIn('parada_motivo', ['arte', 'sinal'])->pluck('id') as $os) {
                app(EsperaDoCliente::class)->retomar($businessId, (int) $os, $userId);
            }
        }
    }
}
