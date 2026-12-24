<?php

declare(strict_types=1);

namespace App\Domain\Fsm\Modelos;

/**
 * Casos de uso prontos de cada ramo (gráfica, comunicação visual, oficina, loja de roupa) e os comuns
 * a todos, que a aba Casos de uso de /fluxos mostra junto dos 38 do protótipo (CasosDoPrototipo).
 *
 * O ESTADO SAI DO TESTE: só entra caso com prova. `CasosDosRamosTest` abre cada arquivo de prova e
 * recusa o caso cujo teste sumiu, mudou de nome ou está em quarentena. Por isso aqui não há coluna
 * de estado: estar na lista é estar em produção.
 *
 * Caso igual a um dos 38 não entra de novo: ganha a prova lá. Número não se reaproveita: caso que
 * sai deixa o número vago, caso novo pega o próximo.
 *
 * `liga` diz onde a função é ligada quando ela nasce desligada (vazio = vale para todos).
 * Só dado: nada aqui executa, nem muda processo de empresa.
 */
final class CasosDosRamos
{
    private const GRAFICAS = ['cv', 'rapida', 'offset', 'brindes', 'textil', 'instal'];

    private const INSTALAM = ['cv', 'instal'];

    private const TODAS = [...self::GRAFICAS, 'oficina', 'roupa'];

    /**
     * id => [título, processo, etapa, o que faz, porte a partir de, atividades, onde liga, provas]
     * prova = [arquivo de teste, trecho do nome do teste]
     *
     * @var array<string, array{0:string, 1:string, 2:string, 3:string, 4:string, 5:list<string>, 6:string, 7:list<array{0:string, 1:string}>}>
     */
    public const CASOS = [
        'UC-FLX-39' => ['Preço por m² com metragem mínima', 'venda', 'Orçamento', 'Calcula largura × altura × quantidade e cobra o mínimo da peça pequena', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoCalculatorTest.php', 'UC-CV-01'],
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoMinimoAcabamentoContratoTest.php', 'UC-CVPRC-01'],
        ]],
        'UC-FLX-40' => ['Medida zero ou negativa é recusada', 'venda', 'Orçamento', 'Avisa o campo errado e não calcula', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoCalculatorTest.php', 'UC-CV-02'],
        ]],
        'UC-FLX-41' => ['Perda e emenda entram na conta', 'venda', 'Orçamento', 'Soma a perda do material e a emenda da peça maior que a bobina', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoPerdaEmendaContratoTest.php', 'UC-CVPRC-03'],
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoPerdaEmendaContratoTest.php', 'UC-CVPRC-04'],
        ]],
        'UC-FLX-42' => ['Acabamento soma na sua unidade', 'venda', 'Orçamento', 'Ilhós por peça, bainha por metro e laminação por m² entram no total', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoMinimoAcabamentoContratoTest.php', 'UC-CVPRC-02'],
        ]],
        'UC-FLX-43' => ['Várias peças diferentes numa proposta só', 'venda', 'Aprovado', 'Cria uma OS com todos os itens e o mesmo total', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CasosReaisExtremeTest.php', 'CR-EXT-06'],
        ]],
        'UC-FLX-44' => ['Fachada em ACM, do aceite à instalação em altura', 'venda', 'Aprovado', 'Cria a OS da placa e deixa a instalação em altura pronta para agendar', 'micro', self::INSTALAM, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CasosReaisExtremeTest.php', 'CR-EXT-05'],
        ]],
        'UC-FLX-45' => ['Plotagem de vitrine com recorte e aplicação', 'venda', 'Orçamento', 'Soma o adesivo, o recorte e a aplicação por m²', 'micro', self::INSTALAM, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CasosReaisExtremeTest.php', 'CR-EXT-04'],
        ]],
        'UC-FLX-46' => ['Link vencido ou já respondido não aceita de novo', 'venda', 'Enviado', 'Recusa a segunda resposta; dois cliques fazem um pedido só', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoAceiteLinkContratoTest.php', 'UC-CVACE-02'],
        ]],
        'UC-FLX-47' => ['Cliente pede ajuste em vez de aceitar', 'venda', 'Enviado', 'Volta o orçamento a rascunho com o comentário do cliente', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoAceitePublicoContratoTest.php', 'UC-CVACEP-04'],
        ]],
        'UC-FLX-48' => ['Cliente aceita só uma parte do orçamento', 'venda', 'Enviado', 'O que ficou de fora vira outro orçamento em aberto; as partes somam o total', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VersoesDoOrcamentoContratoTest.php', 'UC-CVACEP-09'],
        ]],
        'UC-FLX-49' => ['Cliente muda um pedido já aceito', 'venda', 'Aprovado', 'Abre a versão 2; a OS só muda quando o cliente aceita', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VersoesDoOrcamentoContratoTest.php', 'UC-CVVER-02'],
        ]],
        'UC-FLX-50' => ['Orçamento perdido guarda o motivo', 'venda', 'Perdido', 'Pede o motivo e fecha o link do cliente', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VersoesDoOrcamentoContratoTest.php', 'UC-CVVER-05'],
            ['tests/Feature/Sells/FsmMarcarPerdidoContratoTest.php', 'sem motivo o motor recusa'],
        ]],
        'UC-FLX-51' => ['Repetir um pedido antigo com o preço de hoje', 'venda', 'Orçamento', 'Copia medidas, acabamentos, arte e cliente e mostra o antes e o depois', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VersoesDoOrcamentoContratoTest.php', 'UC-CVVER-01'],
            ['tests/Feature/Sells/SellsDuplicarContratoTest.php', 'UC-SDUP-13'],
        ]],
        'UC-FLX-52' => ['Arquivo do cliente segue do orçamento para a OS', 'venda', 'Aprovado', 'Leva os arquivos anexados para a OS', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoArquivosContratoTest.php', 'UC-CVARQ-01'],
        ]],
        'UC-FLX-53' => ['Mensagem do cliente vira rascunho de orçamento', 'venda', 'Orçamento', 'A Jana monta o cartão com medidas e preço; nada é gravado antes do seu sim', 'micro', self::GRAFICAS, '', [
            ['Modules/Jana/Tests/Feature/OrcamentoPelaConversaTest.php', 'UC-JUNICA-28'],
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoNovoDaJanaTest.php', 'UC-JUNICA-39'],
        ]],
        'UC-FLX-54' => ['Folha da OS para a produção, sem preço', 'producao', 'Liberada', 'Mostra medida, material e acabamento, sem valor', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OsFichaContratoTest.php', 'UC-CVOSF-02'],
            ['Modules/Producao/Tests/Feature/ProducaoEtiquetaOsContratoTest.php', 'UC-PCV-37'],
        ]],
        'UC-FLX-55' => ['O que é para hoje e o que atrasou', 'producao', 'qualquer etapa', 'Lista as atrasadas primeiro, com o mesmo número no painel e no quadro', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PrazoPrometidoContratoTest.php', 'UC-CVPRZ-03'],
            ['Modules/Producao/Tests/Feature/ProducaoQuadroContratoTest.php', 'UC-PCV-03'],
        ]],
        'UC-FLX-56' => ['Quadro da produção: mover o trabalho de setor', 'producao', 'qualquer etapa', 'Move a OS e guarda quem moveu', 'micro', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoQuadroContratoTest.php', 'UC-PCV-07'],
        ]],
        'UC-FLX-57' => ['Trocar o arquivo aprovado reabre a aprovação', 'producao', 'Aprovação do cliente', 'Gera link novo; a produção segue com a última versão aprovada', 'micro', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoAprovacaoArteContratoTest.php', 'UC-PCV-11'],
            ['Modules/Producao/Tests/Feature/ProducaoApontamentoTelaTest.php', 'UC-PCAPA-01'],
        ]],
        'UC-FLX-58' => ['Prova sem resposta vira lembrete', 'producao', 'Aprovação do cliente', 'Depois de 2 dias aparece para cobrar o cliente', 'pequena', self::GRAFICAS, '', [
            ['Modules/Forja/Tests/Feature/Motor/Fontes/OndaDProducaoFiscalPontoFontesTest.php', 'UC-MOTOR-361'],
        ]],
        'UC-FLX-59' => ['Fila da arte mostra o que o cliente respondeu', 'producao', 'Arte', 'Põe os ajustes pedidos primeiro', 'pequena', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoQuadroContratoTest.php', 'UC-PCV-04'],
        ]],
        'UC-FLX-60' => ['Cada peça do pedido com a sua OS e o seu roteiro', 'producao', 'OS criada', 'Cria uma OS por item, com as etapas do produto e as medidas', 'pequena', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoOsDaVendaV3ContratoTest.php', 'UC-PCROT-09'],
        ]],
        'UC-FLX-61' => ['Programar o trabalho por máquina e dia', 'producao', 'Liberada', 'Mostra a carga de cada máquina e avisa quando passa do turno', 'media', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoLinhaContratoTest.php', 'UC-PCV-08'],
        ]],
        'UC-FLX-62' => ['Passar o trabalho para outra máquina', 'producao', 'Impressão', 'Muda máquina e horário no mesmo setor e recusa choque', 'media', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoLinhaContratoTest.php', 'UC-PCV-30'],
        ]],
        'UC-FLX-63' => ['Juntar trabalhos da mesma mídia', 'producao', 'Impressão', 'Sugere o horário logo depois do outro para não trocar o rolo', 'media', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoLinhaContratoTest.php', 'UC-PCLIN-01'],
        ]],
        'UC-FLX-64' => ['Pausar a OS com motivo e retomar', 'producao', 'Pausada', 'Guarda o motivo e o tempo parado', 'pequena', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoSituacaoDaOrdemContratoTest.php', 'Pausar com motivo leva a Pausada'],
        ]],
        'UC-FLX-65' => ['Qualidade reprova e o trabalho volta de etapa', 'producao', 'Controle', 'Volta para a etapa de origem e segura as outras', 'pequena', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoSituacaoDaOrdemContratoTest.php', 'Reprovar no controle'],
        ]],
        'UC-FLX-66' => ['Venda cancelada solta o material reservado', 'producao', 'Cancelado', 'Libera a reserva; o que já foi usado fica no custo', 'pequena', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoReservaInsumoContratoTest.php', 'UC-PCRES-06'],
            ['Modules/Producao/Tests/Feature/ProducaoReservaInsumoContratoTest.php', 'UC-PCCAN-01'],
        ]],
        'UC-FLX-67' => ['Cancelar com a produção começada', 'producao', 'Cancelado', 'Mostra o que já foi gasto e sugere cobrar a parte feita', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-07'],
        ]],
        'UC-FLX-68' => ['Serviço feito por terceiro', 'producao', 'Acabamento', 'Entra no custo da OS e segura a saída enquanto não volta', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-09'],
        ]],
        'UC-FLX-69' => ['Refazer em garantia ou cobrando', 'producao', 'Entregue', 'Abre a OS de retrabalho; cobrada, cria também a venda em rascunho', 'micro', self::GRAFICAS, '', [
            ['tests/Feature/Domain/Devolucao/DevolucaoRefazerAbaterOnda4Test.php', 'UC-DVREG-15'],
        ]],
        'UC-FLX-70' => ['Etapas próprias para envelopamento', 'producao', 'OS criada', 'A OS nasce com o roteiro que a empresa desenhou', 'pequena', self::INSTALAM, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OsRoteiroPadraoContratoTest.php', 'UC-CVOS-09'],
        ]],
        'UC-FLX-71' => ['Instalação em data passada é recusada', 'entrega', 'Agendado', 'Aceita de hoje em diante', 'micro', self::INSTALAM, '', [
            ['tests/Feature/Sells/JornadaGraficaComunicacaoVisualTest.php', 'UC-CVJOR-06'],
        ]],
        'UC-FLX-72' => ['Remarcar a instalação com motivo', 'entrega', 'Agendado', 'Guarda o motivo e confere data e equipe de novo', 'micro', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-02'],
        ]],
        'UC-FLX-73' => ['Cancelar a instalação', 'entrega', 'Agendado', 'Libera a equipe e o horário', 'micro', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-03'],
        ]],
        'UC-FLX-74' => ['A equipe foi e não conseguiu instalar', 'entrega', 'Em campo', 'Cobra a visita só quando a causa foi do cliente e segura a entrega', 'micro', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-04'],
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-06'],
        ]],
        'UC-FLX-75' => ['Instalação incompleta', 'entrega', 'Em campo', 'Guarda o que faltou para a próxima ida', 'micro', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-05'],
        ]],
        'UC-FLX-76' => ['Pendência do local ou documento vencido', 'entrega', 'Agendado', 'Trava o agendamento; segurança e carga travam a conclusão', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-11'],
        ]],
        'UC-FLX-77' => ['Protocolo da instalação para imprimir ou mandar', 'entrega', 'Instalado', 'Junta endereço, horário, equipe, fotos e assinatura', 'micro', self::INSTALAM, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/InstalacaoProtocoloContratoTest.php', 'UC-CVCEL-07'],
        ]],
        'UC-FLX-78' => ['Entrega em partes', 'entrega', 'Entregue', 'Nunca passa do que falta e só conclui com tudo entregue', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-10'],
        ]],
        'UC-FLX-79' => ['Peça pronta que ninguém busca', 'entrega', 'Pronto', 'Mostra há quantos dias espera, a mais antiga primeiro', 'micro', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-14'],
        ]],
        'UC-FLX-80' => ['Retirada com saldo em aberto', 'entrega', 'Entregue', 'Cobra só o que falta, com Pix copia e cola', 'micro', self::GRAFICAS, '', [
            ['tests/Feature/Sells/SellsEmitirCobrancaSaldoContratoTest.php', 'UC-VCOB-01'],
            ['tests/Feature/Sells/SellsEmitirCobrancaSaldoContratoTest.php', 'UC-VCOB-05'],
        ]],
        'UC-FLX-81' => ['Chamado de garantia com prazo', 'entrega', 'Entregue', 'Abre o chamado ligado à venda, com prazo e responsável', 'pequena', self::GRAFICAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Crm/Tests/Feature/CrmChamadoGarantiaSlaContratoTest.php', 'UC-GAR-01'],
        ]],
        'UC-FLX-82' => ['Saída e devolução de ferramenta e veículo', 'entrega', 'Agendado', 'Registra quem levou, quanto e quando', 'media', self::INSTALAM, '', [
            ['Modules/AssetManagement/Tests/Feature/AlocacoesFormContratoTest.php', 'UC-ALOC-06'],
        ]],
        'UC-FLX-83' => ['Custo da instalação entra no lucro da OS', 'financeiro', 'Fechamento do mês', 'Separa máquina, pessoa e instalação no lucro de cada OS', 'pequena', self::INSTALAM, '', [
            ['Modules/Producao/Tests/Feature/ProducaoRelatorioLucroPorOsContratoTest.php', 'UC-LOS-02'],
        ]],
        'UC-FLX-84' => ['OS concluída vira venda e conta a receber', 'financeiro', 'Faturado', 'Gera a venda com o total aceito e o título do cliente', 'micro', self::GRAFICAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OsViraVendaContratoTest.php', 'UC-CVFAT-01'],
            ['Modules/ComunicacaoVisual/Tests/Feature/CasosReaisExtremeTest.php', 'CR-EXT-12'],
        ]],
        'UC-FLX-85' => ['Veículo pela placa, com cavalo e reboque', 'venda', 'Diagnóstico', 'Uma placa não se repete e o conjunto fica num cadastro só', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/VehicleCrudTest.php', 'UC-OVC-01'],
            ['Modules/OficinaAuto/Tests/Feature/VehicleCrudTest.php', 'UC-OVC-02'],
        ]],
        'UC-FLX-86' => ['Agenda da oficina por dia e hora', 'venda', 'Diagnóstico', 'Lista quem vem, em ordem, e guarda à vista quem não veio', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/AgendaDaOficinaTest.php', 'UC-OAG-01'],
        ]],
        'UC-FLX-87' => ['Agendamento vira OS sem digitar de novo', 'venda', 'Diagnóstico', 'O botão Chegou abre a OS preenchida', 'pequena', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/AgendaDaOficinaTest.php', 'UC-OAG-04'],
        ]],
        'UC-FLX-88' => ['Como o carro entrou', 'venda', 'Diagnóstico', 'Guarda combustível e avarias da entrada', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/ServiceOrderCheckinTest.php', 'UC-OSH-05'],
        ]],
        'UC-FLX-89' => ['Vistoria com semáforo', 'venda', 'Diagnóstico', 'Põe os itens críticos no topo', 'pequena', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/DviInspectionItemTest.php', 'UC-OSH-06'],
        ]],
        'UC-FLX-90' => ['Item reprovado na vistoria vira orçamento', 'venda', 'Diagnóstico', 'Leva o item e o valor para o orçamento, uma vez só', 'pequena', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/ServiceOrderDviToOrcamentoTest.php', 'UC-OSH-07'],
        ]],
        'UC-FLX-91' => ['Cliente aprova o conserto pelo link, com senha', 'venda', 'Aguardando peça', 'Só mostra itens e valor depois da senha', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/AprovacaoPublicaOrcamentoContratoTest.php', 'UC-OAP-09'],
        ]],
        'UC-FLX-92' => ['Item novo depois do sim pede outro sim', 'venda', 'Em serviço', 'Derruba a aprovação e segura a conclusão', 'micro', ['oficina'], '', [
            ['tests/Feature/Sells/JornadaOficinaTest.php', 'UC-OBD-17'],
        ]],
        'UC-FLX-93' => ['Orçamento da oficina parado sem resposta', 'venda', 'Aguardando peça', 'Mostra quem espera há mais tempo e o valor parado', 'pequena', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/AprovacoesDaOficinaTest.php', 'UC-OAS-01'],
            ['Modules/OficinaAuto/Tests/Feature/AprovacoesDaOficinaTest.php', 'UC-OAS-02'],
        ]],
        'UC-FLX-94' => ['Peças que servem no carro', 'venda', 'Diagnóstico', 'Sugere só as peças da marca, do modelo e do ano', 'media', ['oficina'], 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/OficinaAuto/Tests/Feature/PecasCompativeisContratoTest.php', 'UC-OSPECA-01'],
        ]],
        'UC-FLX-95' => ['Quadro do pátio por etapa', 'venda', 'qualquer etapa', 'Mostra cada carro na etapa dele, com quilometragem e valor', 'pequena', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/ServiceOrderBoardTest.php', '5. board()'],
        ]],
        'UC-FLX-96' => ['OS que passou da promessa de entrega', 'venda', 'Em serviço', 'Destaca o prazo vencido enquanto a OS está aberta', 'pequena', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/DetalheDaOsTest.php', 'UC-OSH-31'],
        ]],
        'UC-FLX-97' => ['Concluir baixa a peça e cobra uma vez só', 'venda', 'Pronto', 'Gera a venda e baixa as peças; repetir não dobra', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/ConclusaoPeloFluxoContratoTest.php', 'UC-OED-14'],
            ['Modules/OficinaAuto/Tests/Feature/ConclusaoPeloFluxoContratoTest.php', 'UC-OED-15'],
        ]],
        'UC-FLX-98' => ['Lista de OS por situação e valor a receber', 'venda', 'qualquer etapa', 'Conta cada situação e soma o que falta receber', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/ListaDeOrdensTest.php', 'UC-OOS-01'],
            ['Modules/OficinaAuto/Tests/Feature/ListaDeOrdensTest.php', 'UC-OOS-04'],
        ]],
        'UC-FLX-99' => ['Imprimir a OS e o orçamento', 'venda', 'Entregue', 'Sai com itens e total', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/ServiceOrderPrintTest.php', 'includes correct total in receipt HTML'],
        ]],
        'UC-FLX-100' => ['Retorno em garantia ligado à OS original', 'venda', 'Entregue', 'Abre a OS de garantia sem cobrar', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/OsDeGarantiaDaDevolucaoContratoTest.php', 'abre a OS de garantia ligada à original'],
        ]],
        'UC-FLX-101' => ['Lembrar a revisão por data ou quilometragem', 'venda', 'Entregue', 'Avisa perto da data ou do km; só quem autorizou recebe', 'micro', ['oficina'], 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/OficinaAuto/Tests/Feature/LembreteRevisaoContratoTest.php', 'UC-OVREV-01'],
            ['Modules/OficinaAuto/Tests/Feature/LembreteRevisaoContratoTest.php', 'UC-OVREV-02'],
        ]],
        'UC-FLX-102' => ['Entrada da compra por tamanho e cor', 'compra', 'Recebido', 'Abre a grade da peça e soma cada tamanho e cor no estoque', 'micro', ['roupa', 'textil', 'brindes'], '', [
            ['tests/Feature/Purchase/PurchaseGradeMatrixTest.php', 'UC-PURCRE-04'],
            ['tests/Feature/Sells/JornadaLojaDeRoupaTest.php', 'UC-VREM-09'],
        ]],
        'UC-FLX-103' => ['Ler o código cai no tamanho e na cor certos', 'venda', 'Atendimento', 'Traz só a peça daquela etiqueta e baixa dela', 'micro', ['roupa'], '', [
            ['tests/Feature/Sells/JornadaLojaDeRoupaTest.php', 'UC-VREM-09'],
        ]],
        'UC-FLX-104' => ['Trocar por peça mais cara, pagando a diferença', 'venda', 'Troca', 'Usa o vale e cobra só o que falta', 'micro', ['roupa'], '', [
            ['tests/Feature/Sells/JornadaLojaDeRoupaTest.php', 'UC-VREM-09'],
        ]],
        'UC-FLX-105' => ['Trocar por peça mais barata vira vale', 'venda', 'Troca', 'Guarda o saldo do cliente, com a validade da loja', 'micro', ['roupa'], '', [
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-FDEV-11'],
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-DVDES-04'],
        ]],
        'UC-FLX-106' => ['Prazo de troca vencido', 'venda', 'Troca', 'Recusa a troca por desistência fora do prazo; defeito passa', 'micro', ['roupa'], 'Nasce sem prazo; a empresa define os dias nas configurações de devolução', [
            ['tests/Feature/Domain/Devolucao/DevolucaoSetoresOnda4Test.php', 'UC-DVREG-21'],
        ]],
        'UC-FLX-107' => ['Peça com defeito não volta para a venda', 'venda', 'Troca', 'Vai para o depósito de avarias', 'micro', ['roupa'], 'Nasce desligado; a empresa escolhe o destino por motivo nas configurações de devolução', [
            ['tests/Feature/Domain/Devolucao/DestinoDaDevolucaoTest.php', 'motivo → depósito'],
        ]],
        'UC-FLX-108' => ['Crediário: venda a prazo recebida em partes', 'financeiro', 'Vencido', 'Vira conta a receber e quita com as baixas', 'micro', ['roupa'], '', [
            ['tests/Feature/Sells/JornadaLojaDeRoupaTest.php', 'UC-VREM-11'],
        ]],
        'UC-FLX-109' => ['Devolver peça do crediário abate a parcela', 'financeiro', 'Vencido', 'Abate a próxima parcela aberta ou a que você escolher', 'micro', ['roupa'], '', [
            ['tests/Feature/Domain/Devolucao/DevolucaoAbaterParcelaEscolhidaTest.php', 'UC-MM-03'],
        ]],
        'UC-FLX-110' => ['Remarcar preços em lote, com prévia', 'venda', 'Atendimento', 'Mostra o antes e o depois; dá para desfazer', 'pequena', ['roupa'], 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Vestuario/Tests/Feature/RemarcacaoContratoTest.php', 'UC-VREM-01'],
            ['Modules/Vestuario/Tests/Feature/RemarcacaoContratoTest.php', 'UC-VREM-03'],
        ]],
        'UC-FLX-111' => ['Consignado com revendedora', 'venda', 'Atendimento', 'A remessa sai da loja; no acerto o vendido vira venda e o resto volta', 'micro', ['roupa'], 'Nasce desligado; o suporte liga para a empresa', [
            ['tests/Feature/Domain/Devolucao/ConsignacaoOnda8Test.php', 'UC-CONS-01'],
            ['tests/Feature/Domain/Devolucao/ConsignacaoOnda8Test.php', 'UC-CONSAC-01'],
        ]],
        'UC-FLX-112' => ['Vender pelo celular andando pela loja', 'venda', 'Atendimento', 'Grava a venda com Pix e baixa o estoque', 'media', ['roupa'], '', [
            ['tests/Feature/Sells/AppVendaRapidaCriarApiContratoTest.php', 'UC-APPVR-10'],
        ]],
        'UC-FLX-113' => ['Tabela de preço por tipo de cliente', 'venda', 'Orçamento', 'Aplica o preço do grupo do cliente', 'pequena', self::TODAS, '', [
            ['tests/Feature/Sells/BuscaProdutoPrecoDeGrupoContratoTest.php', 'UC-S04'],
        ]],
        'UC-FLX-114' => ['Funil de vendas por etapa', 'venda', 'Orçamento', 'Soma os negócios por etapa e prevê o fechamento do mês', 'pequena', self::TODAS, '', [
            ['Modules/Crm/Tests/Feature/CrmFunilContratoTest.php', 'UC-CRMFN-05'],
        ]],
        'UC-FLX-115' => ['Meta de venda por vendedor', 'venda', 'Faturado', 'Guarda a faixa e a comissão de cada pessoa', 'pequena', self::TODAS, '', [
            ['Modules/Essentials/Tests/Feature/HrmMetasTest.php', 'UC-METAS-02'],
        ]],
        'UC-FLX-116' => ['Desconto acima do limite do vendedor', 'venda', 'Orçamento', 'Recusa acima do limite dele', 'pequena', self::TODAS, '', [
            ['tests/Feature/Sells/QaVendasCasosTest.php', 'UC-VALC-02'],
        ]],
        'UC-FLX-117' => ['Pix no balcão', 'venda', 'Pago', 'Grava a venda com ou sem o código da transação', 'micro', self::TODAS, '', [
            ['tests/Feature/Sells/JornadaLojaDeRoupaTest.php', 'UC-VREM-12'],
        ]],
        'UC-FLX-118' => ['Fechar o turno do caixa', 'financeiro', 'Fechamento do dia', 'Conta venda, troco e reembolso do turno', 'micro', self::TODAS, '', [
            ['tests/Feature/Sells/TurnoDoCaixaTest.php', 'UC-SCAIXA-16'],
            ['tests/Feature/Sells/TurnoDoCaixaTest.php', 'UC-SCAIXA-18'],
            ['tests/Feature/Sells/TurnoDoCaixaTest.php', 'UC-SCAIXA-19'],
        ]],
        'UC-FLX-119' => ['Venda já paga não se exclui', 'venda', 'Pago', 'Pede para remover o pagamento antes', 'micro', self::TODAS, '', [
            ['tests/Feature/Sells/QaVendasCasosTest.php', 'UC-VEXC-06'],
        ]],
        'UC-FLX-120' => ['Venda cancelada não devolve o estoque duas vezes', 'venda', 'Cancelado', 'Repetir a exclusão não soma de novo', 'micro', self::TODAS, '', [
            ['tests/Feature/Sells/QaVendasCasosTest.php', 'UC-VEXC-01'],
        ]],
        'UC-FLX-121' => ['Devolver mais do que foi vendido é recusado', 'venda', 'Troca', 'Confere o que já voltou antes de aceitar', 'micro', self::TODAS, '', [
            ['tests/Feature/Estoque/DevolucaoGuardaContratoTest.php', 'CU-DEV-08'],
        ]],
        'UC-FLX-122' => ['Receber o pedido de compra em partes', 'compra', 'Recebido', 'Soma o que chegou e deixa o resto a receber', 'pequena', self::TODAS, '', [
            ['Modules/Compras/Tests/Feature/RecebimentoParcialPedidoTest.php', 'UC-PURCRE-12'],
        ]],
        'UC-FLX-123' => ['Conferir a mercadoria no recebimento', 'compra', 'Conferido', 'Tira do estoque o reprovado e abre a devolução ao fornecedor', 'pequena', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Compras/Tests/Feature/InspecaoDoRecebimentoTest.php', 'UC-PURSHW-10'],
        ]],
        'UC-FLX-124' => ['Devolver ao fornecedor em partes', 'compra', 'Conferido', 'Baixa o estoque e abate do valor a pagar', 'micro', self::TODAS, '', [
            ['tests/Feature/Domain/Devolucao/DevolucaoCompraOnda5Test.php', 'UC-DCREG-04'],
        ]],
        'UC-FLX-125' => ['Comparar preço de vários fornecedores', 'compra', 'Requisição', 'Escolhe o menor preço e, no empate, o menor prazo', 'media', self::TODAS, '', [
            ['Modules/Compras/Tests/Feature/CotacaoDeCompraTest.php', 'compara as respostas'],
        ]],
        'UC-FLX-126' => ['Compra acima do limite pede aprovação', 'compra', 'Pedido', 'Fica pendente até o gerente ou a diretoria aprovar', 'media', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Compras/Tests/Feature/AlcadaDoPedidoTest.php', 'pedido do comprador acima do limite'],
        ]],
        'UC-FLX-127' => ['Transferir estoque entre lojas', 'compra', 'Em trânsito', 'Tira da origem e soma no destino ao concluir', 'grande', self::TODAS, '', [
            ['tests/Feature/Estoque/EstoqueTransferenciaEditTest.php', 'UC-TREDT-03'],
        ]],
        'UC-FLX-128' => ['Arquivo para o contador', 'financeiro', 'Fechamento do mês', 'Gera os lançamentos no leiaute do sistema contábil', 'pequena', self::TODAS, '', [
            ['Modules/Financeiro/Tests/Feature/ExportacaoContabilContratoTest.php', 'UC-EXPC-01'],
        ]],
        'UC-FLX-129' => ['Quem mudou a venda e quando', 'venda', 'qualquer etapa', 'Guarda o antes, o depois e a pessoa', 'media', self::TODAS, '', [
            ['tests/Feature/Auditoria/TransactionLogsActivityTest.php', 'cenario 2'],
        ]],
        'UC-FLX-130' => ['Limite de IA por empresa', 'financeiro', 'qualquer etapa', 'No limite a IA para e avisa quando volta; o resto do sistema segue', 'micro', self::TODAS, '', [
            ['Modules/Jana/Tests/Feature/LimiteDeIaTest.php', 'UC-IALIM-02'],
        ]],
        'UC-FLX-131' => ['Preço por peça que cai com a quantidade', 'venda', 'Orçamento', '100, 500 ou 1.000 cartões: usa o preço da faixa', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-04'],
        ]],
        'UC-FLX-132' => ['Preço que cai por volume de m²', 'venda', 'Orçamento', 'Vale a maior faixa alcançada; preço digitado ganha da faixa', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-02'],
        ]],
        'UC-FLX-133' => ['Preço de contrato por cliente', 'venda', 'Orçamento', 'Vale enquanto o contrato vigora; vencido, volta a tabela', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-03'],
        ]],
        'UC-FLX-134' => ['Preparo, dificuldade, tinta e urgência no preço', 'venda', 'Orçamento', 'Somam na peça, e o pedido mínimo completa o valor', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-05'],
        ]],
        'UC-FLX-135' => ['Orçamento abaixo da margem mínima', 'venda', 'Orçamento', 'Só salva quem cuida do custo; os outros não veem o custo', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-06'],
        ]],
        'UC-FLX-136' => ['Cliente traz o material', 'venda', 'Orçamento', 'Cobra só a impressão ou a aplicação', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-07'],
        ]],
        'UC-FLX-137' => ['Material em chapa', 'venda', 'Orçamento', 'Cobra as chapas inteiras e mostra a sobra', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-08'],
        ]],
        'UC-FLX-138' => ['Orçamento da instalação por componente', 'venda', 'Orçamento', 'Soma deslocamento, equipe, altura e andaime', 'micro', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-09'],
        ]],
        'UC-FLX-139' => ['Serviço próprio no orçamento', 'venda', 'Orçamento', 'Retirar adesivo velho ou descartar entra por m² ou valor fixo e vai para a OS', 'micro', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-15'],
        ]],
        'UC-FLX-140' => ['Medida digitada em centímetro avisa', 'venda', 'Orçamento', 'Mostra o aviso e deixa seguir', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-10'],
        ]],
        'UC-FLX-141' => ['Modelo de fachada pronto', 'venda', 'Orçamento', 'Vira lona, estrutura e elétrica com a medida do trabalho', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-11'],
        ]],
        'UC-FLX-142' => ['Cliente muda o pedido com parte já feita', 'venda', 'Aprovado', 'A versão nova não pode ter menos do que já foi impresso ou entregue', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VersoesDoOrcamentoContratoTest.php', 'UC-CVVER-03'],
        ]],
        'UC-FLX-143' => ['Prazo para enquanto espera o cliente', 'producao', 'Arte', 'Arte ou sinal pendente empurra a data os mesmos dias', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php', 'UC-CVDIA-01'],
        ]],
        'UC-FLX-144' => ['Pedido parado há mais de 30 dias', 'producao', 'Arte', 'Pede para rever o preço antes de seguir', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php', 'UC-CVDIA-02'],
        ]],
        'UC-FLX-145' => ['Alteração de arte além do combinado', 'producao', 'Arte', 'Guarda o valor e soma na venda da OS', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php', 'UC-CVDIA-03'],
        ]],
        'UC-FLX-146' => ['Conferir o arquivo antes de imprimir', 'producao', 'Arte', 'Compara qualidade, proporção e cor com a medida da peça', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php', 'UC-CVDIA-07'],
        ]],
        'UC-FLX-147' => ['Retalho guardado e usado depois', 'producao', 'Impressão', 'Aparece na OS em que serve e sai do estoque uma vez só', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php', 'UC-CVDIA-04'],
        ]],
        'UC-FLX-148' => ['Peça ou veículo do cliente na gráfica', 'producao', 'OS criada', 'Registra o estado e as avarias; a OS só conclui depois de devolver', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php', 'UC-CVDIA-05'],
        ]],
        'UC-FLX-149' => ['Garantia com prazo por material', 'entrega', 'Entregue', 'Conta da entrega e avisa quando venceu', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/DiaADiaDaOsContratoTest.php', 'UC-CVDIA-06'],
        ]],
        'UC-FLX-150' => ['Avisar que está pronto', 'entrega', 'Pronto', 'Guarda desde quando está pronta e avisa o cliente', 'micro', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/MudancasDoCombinadoContratoTest.php', 'UC-CVMUD-12'],
        ]],
        'UC-FLX-151' => ['Objetos deixados no carro', 'venda', 'Diagnóstico', 'Guarda o que ficou no carro e quem deixou, na OS e no papel', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P03 e P49 ·'],
        ]],
        'UC-FLX-152' => ['Cobrar o diagnóstico quando o cliente recusa o serviço', 'venda', 'Diagnóstico', 'Orçamento recusado com diagnóstico cobrado', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P05 ·'],
        ]],
        'UC-FLX-153' => ['Orçar peça e mão de obra em linhas separadas, com desconto', 'venda', 'Aguardando peça', 'Desconto é repartido entre os itens, no centavo, e zero devolve o preço cheio', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P06 ·'],
        ]],
        'UC-FLX-154' => ['Lançar um serviço pronto (peças e mão de obra) de uma vez', 'venda', 'Aguardando peça', 'Lança peça, mão de obra, tempo e garantia de uma vez', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P07 e G26 ·'],
        ]],
        'UC-FLX-155' => ['Cliente aprova só parte do orçamento', 'venda', 'Aguardando peça', 'Só o aprovado entra na conta; vale no balcão e no link', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P10 e P12 ·'],
        ]],
        'UC-FLX-156' => ['Cliente recusa: nada é cobrado nem baixado', 'venda', 'Aguardando peça', 'Orçamento recusado: nada cobrado nem baixado, situação cancelada e carro livre', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P11 ·'],
        ]],
        'UC-FLX-157' => ['Guardar o serviço recusado e lembrar na próxima visita', 'venda', 'Aguardando peça', 'O recusado fica no carro e volta na próxima visita', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P10 e P12 ·'],
        ]],
        'UC-FLX-158' => ['Orçamento vencido não pode ser aprovado', 'venda', 'Aguardando peça', 'Link vencido não aprova', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P14 ·'],
        ]],
        'UC-FLX-159' => ['Registrar aprovação por telefone ou no balcão', 'venda', 'Aguardando peça', 'Aprovação por telefone ou balcão guarda quem, por onde, quando e o valor', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P15 ·'],
        ]],
        'UC-FLX-160' => ['Baixar a peça uma vez e avisar quando falta', 'venda', 'Em serviço', 'Avisa quando falta peça, e a conclusão baixa uma vez só', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P16 ·'],
        ]],
        'UC-FLX-161' => ['Peça trazida pelo cliente: não cobra nem baixa', 'venda', 'Em serviço', 'Peça trazida pelo cliente fica na OS sem cobrar nem baixar', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P17 ·'],
        ]],
        'UC-FLX-162' => ['Peça encomendada para a OS, com previsão', 'venda', 'Aguardando peça', 'Guarda a peça pedida e a data em que chega', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P18 e P19 ·'],
        ]],
        'UC-FLX-163' => ['Peça que não chega no prazo aparece como atrasada', 'venda', 'Aguardando peça', 'Destaca a encomenda que passou da data', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P18 e P19 ·'],
        ]],
        'UC-FLX-164' => ['Tirar a peça não usada antes de fechar', 'venda', 'Em serviço', 'Peça não usada, tirada antes de fechar, não é cobrada nem baixada', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P20 ·'],
        ]],
        'UC-FLX-165' => ['Entregar sem receber só com autorização', 'venda', 'Pronto', 'Entregar sem receber só com liberação do gerente', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P23 ·'],
        ]],
        'UC-FLX-166' => ['Prazo de garantia por serviço e por peça, no papel', 'venda', 'Pronto', 'Guarda o prazo de cada item e imprime na OS', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função garantia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P25 e P27 ·'],
        ]],
        'UC-FLX-167' => ['Avisar que a garantia venceu', 'venda', 'Entregue', 'Compara a data e o km da volta com o prazo do item', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função garantia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P25 e P27 ·'],
        ]],
        'UC-FLX-168' => ['Histórico completo pela placa', 'venda', 'Diagnóstico', 'Mostra todas as OS do carro', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P28 e P29 ·'],
        ]],
        'UC-FLX-169' => ['Carro mudou de dono: o serviço antigo fica com o dono antigo', 'venda', 'Diagnóstico', 'O dono novo não vê o que foi feito para o antigo', 'micro', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P28 e P29 ·'],
        ]],
        'UC-FLX-170' => ['Cancelar OS aberta', 'venda', 'Entregue', 'Cancelar OS aberta fecha a situação e solta o carro', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P32 ·'],
        ]],
        'UC-FLX-171' => ['Carro pronto que ninguém retira: dias parado', 'venda', 'Pronto', 'Carro pronto que ninguém retira aparece com os dias', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P33 ·'],
        ]],
        'UC-FLX-172' => ['Nota de serviço e nota de peças saindo da OS', 'venda', 'Pronto', 'A venda da OS leva a peça com quantidade e preço, no mesmo total de antes', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função venda', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P34 ·'],
        ]],
        'UC-FLX-173' => ['Reabrir OS concluída com controle', 'venda', 'Pronto', 'Reabrir desfaz venda, título e estoque; concluir de novo cobra o valor certo uma vez', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P36 e P40 ·'],
        ]],
        'UC-FLX-174' => ['Cliente acompanha o andamento por link', 'venda', 'Pronto', 'Cliente acompanha pelo link, sem ver valor, e link mexido ou função desligada não abre', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função acompanhamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P38 ·'],
        ]],
        'UC-FLX-175' => ['Preço ou quantidade maior que o aprovado pede novo sim', 'venda', 'Aguardando peça', 'Derruba a aprovação quando o valor passa do aprovado', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P13 e P39 ·'],
        ]],
        'UC-FLX-176' => ['Desfazer uma OS já concluída: cobrança e estoque', 'venda', 'Pronto', 'Excluir OS já cobrada é recusado, e excluir OS aberta continua valendo', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P40 ·'],
        ]],
        'UC-FLX-177' => ['Cliente desiste com o carro desmontado: cobrar o que foi feito', 'venda', 'Pronto', 'Cliente desiste com o carro desmontado: cobra só o que foi feito', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P41 ·'],
        ]],
        'UC-FLX-178' => ['Reclamação de dano ou objeto sumido, com foto de entrada e saída', 'venda', 'Entregue', 'Reclamação de dano guarda as fotos de entrada e saída e o que foi anotado na chegada', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P42 ·'],
        ]],
        'UC-FLX-179' => ['Retorno que não é garantia vira serviço cobrado', 'venda', 'Entregue', 'Cobra o serviço quando o retorno não é garantia', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função garantia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P26, P27 e P43 ·'],
        ]],
        'UC-FLX-180' => ['Avisar quando a peça custa mais do que o orçado', 'venda', 'Aguardando peça', 'Avisa quando a peça custa mais do que o orçado', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P45 ·'],
        ]],
        'UC-FLX-181' => ['Dizer se a peça é original, paralela, recondicionada ou usada', 'venda', 'Aguardando peça', 'Mostra a condição da peça antes de o cliente aprovar', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P46 e P47 ·'],
        ]],
        'UC-FLX-182' => ['Registrar o destino da peça trocada', 'venda', 'Em serviço', 'Imprime o destino da peça antiga na OS', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P46 e P47 ·'],
        ]],
        'UC-FLX-183' => ['Recusa de item de segurança com ciência do cliente', 'venda', 'Diagnóstico', 'Recusar item de segurança exige o nome de quem está ciente', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P48 ·'],
        ]],
        'UC-FLX-184' => ['Quem deixou, quem aprovou, quem paga e quem retirou', 'venda', 'Entregue', 'Guarda os quatro nomes na OS e no papel', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P03 e P49 ·'],
        ]],
        'UC-FLX-185' => ['Cobrar óleo a granel e material de consumo', 'venda', 'Em serviço', 'Óleo por litro baixa a fração, e o material de consumo entra com teto, numa linha só', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P50 ·'],
        ]],
        'UC-FLX-186' => ['Descontar a taxa da maquininha do lucro da OS', 'venda', 'Entregue', 'Tira a taxa do cartão do lucro', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P60 e P51 ·'],
        ]],
        'UC-FLX-187' => ['Registrar o teste de rua', 'venda', 'Diagnóstico', 'Teste de rua guarda quem dirigiu e quanto rodou', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P53 ·'],
        ]],
        'UC-FLX-188' => ['Conferir a placa antiga e a Mercosul, e km menor que o da última visita', 'venda', 'Diagnóstico', 'Placa antiga e Mercosul são o mesmo carro, e km menor pede confirmação', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P54 ·'],
        ]],
        'UC-FLX-189' => ['Avisar o cliente quando o carro fica pronto', 'venda', 'Pronto', 'Avisa o cliente que o carro está pronto, uma vez, e diz quando não saiu', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P55 ·'],
        ]],
        'UC-FLX-190' => ['Serviço terceirizado: fornecedor, custo, prazo e margem', 'venda', 'Em serviço', 'Guarda fornecedor, custo e prazo do terceiro', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P56 e P57 ·'],
        ]],
        'UC-FLX-191' => ['Terceiro atrasa ou cobra diferente', 'venda', 'Em serviço', 'Mostra o atraso e leva a diferença para o lucro', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P56 e P57 ·'],
        ]],
        'UC-FLX-192' => ['Controlar o casco da peça à base de troca', 'venda', 'Em serviço', 'Casco da peça à base de troca fica pendente até voltar', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P59 ·'],
        ]],
        'UC-FLX-193' => ['Ver o lucro da OS antes de fechar', 'venda', 'Em serviço', 'Compara o que a OS cobra com o que ela custa', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P60 e P51 ·'],
        ]],
        'UC-FLX-194' => ['Registrar o descarte de óleo e resíduos', 'venda', 'Entregue', 'Descarte de óleo e resíduo com coletor e comprovante', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P62 ·'],
        ]],
        'UC-FLX-195' => ['Agenda por box e mecânico, sem dois no mesmo box', 'venda', 'Diagnóstico', 'Dois carros não ficam no mesmo box nem com o mesmo mecânico na mesma hora', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M01 ·'],
        ]],
        'UC-FLX-196' => ['Cliente falta ou remarca', 'venda', 'Diagnóstico', 'Remarcar leva para o dia novo com a mesma checagem, e a falta fica registrada', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M02 ·'],
        ]],
        'UC-FLX-197' => ['Lotação dos boxes e dos mecânicos no dia', 'venda', 'Diagnóstico', 'Conta as horas marcadas por box e por mecânico', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M05 e G30 ·'],
        ]],
        'UC-FLX-198' => ['Um mecânico por serviço na mesma OS', 'venda', 'Em serviço', 'Cada serviço da OS tem o seu mecânico', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M06, M07, M08 e G15 ·'],
        ]],
        'UC-FLX-199' => ['Mecânico marca início, pausa e fim', 'venda', 'Em serviço', 'Cada mecânico tem o seu relógio', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M06, M07, M08 e G15 ·'],
        ]],
        'UC-FLX-200' => ['Tempo padrão por serviço, previsto contra feito', 'venda', 'Em serviço', 'Compara o tempo previsto com o marcado', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M06, M07, M08 e G15 ·'],
        ]],
        'UC-FLX-201' => ['Produtividade por mecânico e ocupação dos boxes', 'venda', 'Entregue', 'Soma as horas de cada um a partir da OS', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M09 e M10 ·'],
        ]],
        'UC-FLX-202' => ['Comissão do mecânico', 'venda', 'Entregue', 'Calcula com o percentual de cada mecânico', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M09 e M10 ·'],
        ]],
        'UC-FLX-203' => ['Compra de peça ligada à OS, com o custo real', 'venda', 'Aguardando peça', 'Compra ligada à OS traz o custo real para o lucro', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M17 ·'],
        ]],
        'UC-FLX-204' => ['Cotar a peça com vários fornecedores', 'venda', 'Aguardando peça', 'Cotação com vários fornecedores nasce da OS', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M18 ·'],
        ]],
        'UC-FLX-205' => ['Margem automática por faixa de custo', 'venda', 'Aguardando peça', 'Preço sugerido pela faixa de custo', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M22 ·'],
        ]],
        'UC-FLX-206' => ['Peça aprovada fica reservada para a OS', 'venda', 'Aguardando peça', 'Peça aprovada fica reservada: o balcão não a vê, e quantidade menor ou item tirado a devolve', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M24 ·'],
        ]],
        'UC-FLX-207' => ['Quem retirou a peça no estoque', 'venda', 'Aguardando peça', 'Guarda quem retirou a peça no estoque', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M26 ·'],
        ]],
        'UC-FLX-208' => ['Conferência de qualidade antes de entregar', 'venda', 'Pronto', 'Sem conferência de qualidade não entrega', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M27 ·'],
        ]],
        'UC-FLX-209' => ['Índice de retorno por mecânico', 'venda', 'Entregue', 'Índice de retorno por mecânico', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M28 ·'],
        ]],
        'UC-FLX-210' => ['Mecânico não vê preço nem custo', 'venda', 'Em serviço', 'Mecânico não recebe preço nem custo em nenhuma resposta', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M29 ·'],
        ]],
        'UC-FLX-211' => ['Desconto acima do limite pede gerente', 'venda', 'Aguardando peça', 'Desconto acima do limite pede gerente', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'M30 ·'],
        ]],
        'UC-FLX-212' => ['Taxa de aprovação e valor médio da OS', 'venda', 'Aguardando peça', 'Taxa de aprovação e valor médio da OS', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'M31 ·'],
        ]],
        'UC-FLX-213' => ['Pesquisa de satisfação da OS, dois dias depois da entrega', 'venda', 'Entregue', 'Uma pergunta por OS, só quando a empresa liga', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M33 ·'],
        ]],
        'UC-FLX-214' => ['Duas pessoas mexendo na mesma OS', 'venda', 'Em serviço', 'Duas pessoas na mesma OS: quem salvou por último com a tela velha é avisado', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'M34 ·'],
        ]],
        'UC-FLX-215' => ['Saber quem mudou preço, item e situação da OS', 'venda', 'Diagnóstico', 'Dá para saber quem mudou preço, item e situação da OS', 'pequena', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M37 ·'],
        ]],
        'UC-FLX-216' => ['Seguradora paga uma parte e o cliente a franquia', 'venda', 'Pronto', 'Seguradora paga a parte dela e o cliente paga a franquia, na soma da OS', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função cobranca', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M40 ·'],
        ]],
        'UC-FLX-217' => ['Avisar na hora quando o serviço estoura o tempo', 'venda', 'Em serviço', 'Avisa enquanto o serviço ainda está rodando que ele estourou o tempo', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M41 ·'],
        ]],
        'UC-FLX-218' => ['Estornar a comissão em retorno ou cancelamento', 'venda', 'Entregue', 'Cancelamento e retorno em garantia estornam a comissão', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M42 ·'],
        ]],
        'UC-FLX-219' => ['Conversa do WhatsApp presa à OS', 'venda', 'Diagnóstico', 'Conversa do WhatsApp fica presa à OS, e só a da própria empresa', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função acompanhamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M43 ·'],
        ]],
        'UC-FLX-220' => ['Seguradora pede complemento ou paga a menos', 'venda', 'Aguardando peça', 'Complemento é cobrado da seguradora, e a glosa vai para o cliente ou fica com a oficina', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função cobranca', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M44 ·'],
        ]],
        'UC-FLX-221' => ['Cobrar OS longa por etapa', 'venda', 'Pronto', 'OS longa cobrada por etapa: nada em dobro e a soma é o total', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função cobranca', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M46 ·'],
        ]],
        'UC-FLX-222' => ['Peça com defeito: recuperar o custo com o fornecedor', 'venda', 'Em serviço', 'Peça com defeito: o que o fornecedor devolve volta para o lucro da OS', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M47 ·'],
        ]],
        'UC-FLX-223' => ['Avisar que o cliente deve ou passou do limite, ao abrir a OS', 'venda', 'Diagnóstico', 'Ao abrir a OS, avisa que o cliente deve ou passou do limite', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'M48 ·'],
        ]],
        'UC-FLX-224' => ['Cliente empresa com vários carros', 'venda', 'Diagnóstico', 'Frota se acha pelo nome da empresa dona', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M49 ·'],
        ]],
        'UC-FLX-225' => ['Uma fatura no mês juntando várias OS', 'venda', 'Entregue', 'Uma fatura no mês juntando as OS; a contestada fica de fora até ter resposta', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'M50 e G32 ·'],
        ]],
        'UC-FLX-226' => ['Várias unidades, cada usuário na sua', 'venda', 'Diagnóstico', 'Cada um só vê e mexe nas OS da sua unidade', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função unidades', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeUnidadesTest.php', 'G01 ·'],
        ]],
        'UC-FLX-227' => ['Comparar as unidades', 'venda', 'Entregue', 'Comparar unidades é de quem vê todas', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função unidades', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeUnidadesTest.php', 'G03 ·'],
        ]],
        'UC-FLX-228' => ['Atender numa unidade o carro da outra, com o histórico', 'venda', 'Diagnóstico', 'A outra unidade atende o carro com o histórico completo na mão', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função unidades', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeUnidadesTest.php', 'G04 ·'],
        ]],
        'UC-FLX-229' => ['Tabela de preço por contrato', 'venda', 'Diagnóstico', 'Preço do contrato entra no item, uma vez só, e não mexe em cliente sem contrato', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G06 ·'],
        ]],
        'UC-FLX-230' => ['Até um valor segue sem pedir; acima pede ao gestor da frota', 'venda', 'Aguardando peça', 'Segue sem pedir até o limite do contrato e segura o que passa', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G07 e G08 ·'],
        ]],
        'UC-FLX-231' => ['Só o gestor da frota aprova; o motorista só deixa e retira', 'venda', 'Aguardando peça', 'Recusa a aprovação de quem não é o gestor', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G07 e G08 ·'],
        ]],
        'UC-FLX-232' => ['Número do pedido do cliente na OS e na cobrança', 'venda', 'Pronto', 'Número do pedido é exigido e sai na cobrança, com o prazo do contrato', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G10 ·'],
        ]],
        'UC-FLX-233' => ['Plano de manutenção por km, horas ou data', 'venda', 'Entregue', 'Calcula a próxima manutenção pelo que vencer primeiro', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G11, G12 e G19 ·'],
        ]],
        'UC-FLX-234' => ['Lista dos carros vencidos no plano', 'venda', 'Entregue', 'Lista os carros da frota com manutenção vencida', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G11, G12 e G19 ·'],
        ]],
        'UC-FLX-235' => ['Custo por carro e por km', 'venda', 'Entregue', 'Custo por carro e por km rodado', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G13 ·'],
        ]],
        'UC-FLX-236' => ['Página da frota com carros, OS e documentos', 'venda', 'Entregue', 'Mostra só os carros daquela frota', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G14, G32 e G34 ·'],
        ]],
        'UC-FLX-237' => ['Várias equipes em paralelo na mesma OS', 'venda', 'Em serviço', 'Duas pessoas trabalham na mesma OS ao mesmo tempo', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M06, M07, M08 e G15 ·'],
        ]],
        'UC-FLX-238' => ['Pneu e peça por posição e número de série', 'venda', 'Em serviço', 'Guarda a posição e a série na OS', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G17 e G18 ·'],
        ]],
        'UC-FLX-239' => ['Socorro fora da oficina: deslocamento e horário', 'venda', 'Diagnóstico', 'Guarda local, km e horário do socorro', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G17 e G18 ·'],
        ]],
        'UC-FLX-240' => ['Horímetro para máquinas', 'venda', 'Diagnóstico', 'Conta a manutenção por horas de uso', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G11, G12 e G19 ·'],
        ]],
        'UC-FLX-241' => ['Fila de recepção por consultor', 'venda', 'Diagnóstico', 'Fila da recepção por consultor, na ordem de chegada', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'G21 ·'],
        ]],
        'UC-FLX-242' => ['Mesma tabela de serviços em todas as unidades', 'venda', 'Aguardando peça', 'O mesmo serviço pronto vale para todas as unidades', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P07 e G26 ·'],
        ]],
        'UC-FLX-243' => ['Receber dados do sistema da frota ou do rastreador', 'venda', 'Entregue', 'Km e horas chegam da planilha ou do sistema da frota e refazem a manutenção, só nos carros daquele cliente', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G28 ·'],
        ]],
        'UC-FLX-244' => ['Turnos e escala da equipe', 'venda', 'Diagnóstico', 'A lotação só conta quem está na escala do dia', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M05 e G30 ·'],
        ]],
        'UC-FLX-245' => ['Frota contesta uma OS da fatura', 'venda', 'Entregue', 'A OS contestada sai da fatura até ter resposta', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G14, G32 e G34 ·'],
        ]],
        'UC-FLX-246' => ['Defeito relatado pelo motorista vira pedido de serviço', 'venda', 'Diagnóstico', 'O motorista relata pela página e a oficina recebe o pedido', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G14, G32 e G34 ·'],
        ]],
        'UC-FLX-247' => ['Tempo parado por causa: peça, aprovação ou box', 'venda', 'Entregue', 'Tempo parado por causa: box, aprovação e peça', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G35 ·'],
        ]],
        'UC-FLX-248' => ['Ditar a queixa e o laudo em vez de digitar', 'venda', 'Diagnóstico', 'Ditar devolve o texto e não grava nada', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I01 ·'],
        ]],
        'UC-FLX-249' => ['Anotação do mecânico em texto que o cliente entende', 'venda', 'Aguardando peça', 'Texto para o cliente sai sem nome, placa nem telefone, e número inventado vem apontado', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I02 ·'],
        ]],
        'UC-FLX-250' => ['Sugerir os serviços do orçamento pela queixa e pela vistoria', 'venda', 'Diagnóstico', 'Serviço sugerido só passa se for da casa, com o preço da casa', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I03 ·'],
        ]],
        'UC-FLX-251' => ['Causas possíveis do defeito, com o que conferir', 'venda', 'Diagnóstico', 'Causas possíveis vêm com o que conferir, e sem queixa não gasta chamada', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I04 ·'],
        ]],
        'UC-FLX-252' => ['Resumo do histórico do carro na chegada', 'venda', 'Diagnóstico', 'Resumo do carro usa só o histórico dele, e carro novo não gasta chamada', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I05 ·'],
        ]],
        'UC-FLX-253' => ['Resumo do dia: o que tem alguém esperando', 'venda', 'qualquer etapa', 'O resumo do dia mostra só o que tem alguém esperando', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A01 ·'],
        ]],
        'UC-FLX-254' => ['Mensagem pronta para orçamento parado, carro pronto e agenda', 'venda', 'Aguardando peça', 'Deixa pronta a mensagem de orçamento parado, carro pronto e agenda de amanhã, e não envia nada', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A02 ·'],
        ]],
        'UC-FLX-255' => ['Lembrar o serviço recusado depois de um mês', 'venda', 'Aguardando peça', 'Lembra o serviço recusado depois de um mês, com o de segurança primeiro', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A03 ·'],
        ]],
        'UC-FLX-256' => ['Perguntar sobre as OS em linguagem comum', 'venda', 'qualquer etapa', 'Pergunta em linguagem comum vira consulta da própria empresa', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I09 ·'],
        ]],
        'UC-FLX-257' => ['Foto da peça sugere a situação e o serviço', 'venda', 'Diagnóstico', 'Foto da peça sugere a situação e o serviço; foto ruim pede outra', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I07 ·'],
        ]],
        'UC-FLX-258' => ['Vistoria falada vira itens para confirmar', 'venda', 'Diagnóstico', 'Fala da vistoria vira itens para confirmar, sem categoria inventada', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I06 ·'],
        ]],
        'UC-FLX-259' => ['Plano de 12 meses do carro', 'venda', 'Entregue', 'Monta o plano pelo uso do carro', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A04 ·'],
        ]],
        'UC-FLX-260' => ['Achar horário livre por box, mecânico e turno', 'venda', 'Diagnóstico', 'Acha horário livre respeitando turno, box e o que já está marcado', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A05 ·'],
        ]],
        'UC-FLX-261' => ['Resposta sugerida para a pergunta do cliente', 'venda', 'Em serviço', 'Resposta sugerida para o cliente leva a situação da OS e não envia nada', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I08 ·'],
        ]],
        'UC-FLX-262' => ['Avisar OS com tempo, custo ou margem fora do normal', 'venda', 'Em serviço', 'Avisa OS com margem baixa, custo faltando ou tempo estourado, sem mostrar dinheiro a quem não pode ver', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A07 ·'],
        ]],
        'UC-FLX-263' => ['Cliente pede horário por link', 'venda', 'Diagnóstico', 'O cliente pede horário pelo link; a agenda só muda quando a oficina aceita', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A06 ·'],
        ]],
        'UC-FLX-264' => ['Prever a data da manutenção pelo uso do carro', 'venda', 'Entregue', 'Calcula a data pelo km rodado entre as visitas', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A04 ·'],
        ]],
        'UC-FLX-265' => ['Mostrar o defeito que volta no carro ou no modelo', 'venda', 'Entregue', 'Mostra o defeito que volta no mesmo carro e no mesmo modelo', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A08 ·'],
        ]],
        'UC-FLX-266' => ['Resumo do mês escrito para o gestor da frota', 'venda', 'Entregue', 'Relatório da frota sai sem placa para a IA e volta com ela', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I10 ·'],
        ]],
    ];
}
