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
        'espera_cliente' => ['Parar esperando o cliente', 'A OS para enquanto falta arte, sinal ou material do cliente; ao voltar, o prazo anda os mesmos dias.'],
        'alteracao_arte' => ['Alterações de arte contadas', 'Conta cada rodada de alteração e, acima do combinado, guarda o valor a cobrar.'],
        'retalhos' => ['Retalhos', 'Guarda a sobra de bobina ou chapa com a medida e mostra a que serve na OS.'],
        'pecas_do_cliente' => ['Peça do cliente', 'Registra o estado da peça ou do veículo na entrada, o dano e a devolução.'],
        'conferir_arquivo' => ['Conferir a arte antes de imprimir', 'Mostra se a imagem tem qualidade para o tamanho da peça, se a proporção bate e se a cor é de tela.'],
        'garantia' => ['Garantia por material', 'Mostra na OS entregue até quando vale a garantia e avisa quando já passou.'],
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
        'portfolio' => ['Portfólio com o sim do cliente', 'A foto do trabalho só entra no portfólio depois que o cliente autoriza pelo link.'],
        'atencao_do_dia' => ['Atenção do dia', 'O que a equipe tem hoje, a instalação ameaçada, o que vence, o terceiro atrasado, o lembrete da véspera com o texto pronto e a sugestão de dia e equipe.'],
        'simular_arte' => ['Simular a arte na foto', 'Põe a arte em cima da foto da fachada, só para mostrar ao cliente.'],
        'ia_da_rua' => ['IA na visita, na arte e na campanha', 'Estima medida pela foto, confere os textos da arte, monta o relatório da visita, compara a foto da instalação e lê planilha e edital. Usa o limite de IA da empresa.'],
        'treinamentos' => ['Treinamento da equipe', 'Trabalho em altura ou elétrica só aceita quem está com o treinamento em dia.'],
    ];

    public function ligado(int $businessId, string $recurso): bool
    {
        return isset(self::CATALOGO[$recurso]) && DB::table('comvis_recursos')
            ->where('business_id', $businessId)->where('recurso', $recurso)->where('ligado', true)->exists();
    }

    /** @return array<string, bool> todas as chaves, ligadas ou não */
    public function daEmpresa(int $businessId): array
    {
        $ligados = DB::table('comvis_recursos')->where('business_id', $businessId)->where('ligado', true)->pluck('recurso')->all();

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
        DB::table('comvis_recursos')->upsert(
            [['business_id' => $businessId, 'recurso' => $recurso, 'ligado' => $ligado, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]],
            ['business_id', 'recurso'],
            ['ligado', 'user_id', 'updated_at'],
        );
    }
}
