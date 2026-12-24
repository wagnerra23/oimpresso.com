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
    ];
}
