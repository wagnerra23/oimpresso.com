<?php

declare(strict_types=1);

namespace App\Domain\Fsm\Modelos;

/**
 * Casos de uso prontos de cada ramo (gráfica, comunicação visual, oficina, loja de roupa, clínica, associação e
 * escritório de advocacia) e os comuns a quem vende, que a aba Casos de uso de /fluxos mostra junto dos 38 do protótipo (CasosDoPrototipo).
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
            ['tests/Feature/Purchase/PurchaseGradeMatrixTest.php', 'UC-PURCRE-02'],
            ['tests/Feature/Purchase/PurchaseGradeMatrixTest.php', 'UC-PURCRE-10'],
            ['tests/Feature/Domain/Loja/PassosQueTravavamTest.php', 'UC-VLOJ-757'],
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
            ['tests/Feature/Domain/Devolucao/DevolucaoAlcadaInspecaoOnda5Test.php', 'UC-DVREG-25'],
        ]],
        'UC-FLX-108' => ['Crediário: venda a prazo recebida em partes', 'financeiro', 'Vencido', 'Vira conta a receber e quita com as baixas', 'micro', ['roupa'], '', [
            ['tests/Feature/Sells/JornadaLojaDeRoupaTest.php', 'UC-VREM-11'],
            ['tests/Feature/Domain/Loja/ReceberDividaDoClienteTest.php', 'UC-VLOJ-10'],
            ['tests/Feature/Domain/Loja/ReceberDividaDoClienteTest.php', 'UC-VLOJ-11'],
            ['tests/Feature/Domain/Loja/ReceberDividaDoClienteTest.php', 'UC-VLOJ-12'],
            ['tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php', 'UC-VLOJ-623'],
            ['tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php', 'UC-VLOJ-624'],
        ]],
        'UC-FLX-109' => ['Devolver peça do crediário abate a parcela', 'financeiro', 'Vencido', 'Abate a próxima parcela aberta ou a que você escolher', 'micro', ['roupa'], '', [
            ['tests/Feature/Domain/Devolucao/DevolucaoAbaterParcelaEscolhidaTest.php', 'UC-MM-03'],
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-FDEV-08'],
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-FDEV-09'],
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-FDEV-20'],
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-FDEV-22'],
        ]],
        'UC-FLX-110' => ['Remarcar preços em lote, com prévia', 'venda', 'Atendimento', 'Mostra o antes e o depois; dá para desfazer', 'pequena', ['roupa'], 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Vestuario/Tests/Feature/RemarcacaoContratoTest.php', 'UC-VREM-01'],
            ['Modules/Vestuario/Tests/Feature/RemarcacaoContratoTest.php', 'UC-VREM-03'],
            ['Modules/Vestuario/Tests/Feature/RemarcacaoContratoTest.php', 'UC-VREM-02'],
            ['tests/Feature/Sells/JornadaLojaDeRoupaTest.php', 'UC-VREM-09'],
        ]],
        'UC-FLX-111' => ['Consignado com revendedora', 'venda', 'Atendimento', 'A remessa sai da loja; no acerto o vendido vira venda e o resto volta', 'micro', ['roupa'], 'Nasce desligado; o suporte liga para a empresa', [
            ['tests/Feature/Domain/Devolucao/ConsignacaoOnda8Test.php', 'UC-CONS-01'],
            ['tests/Feature/Domain/Devolucao/ConsignacaoOnda8Test.php', 'UC-CONSAC-01'],
        ]],
        'UC-FLX-112' => ['Vender pelo celular andando pela loja', 'venda', 'Atendimento', 'Grava a venda com Pix e baixa o estoque', 'media', ['roupa'], '', [
            ['tests/Feature/Sells/AppVendaRapidaCriarApiContratoTest.php', 'UC-APPVR-10'],
            ['tests/Feature/Sells/AppVendaRapidaProdutosApiContratoTest.php', 'UC-APPVR-03'],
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
            ['tests/Feature/Domain/Devolucao/DevolucaoVendaTelasContratoTest.php', 'UC-DVREG-06'],
        ]],
        'UC-FLX-122' => ['Receber o pedido de compra em partes', 'compra', 'Recebido', 'Soma o que chegou e deixa o resto a receber', 'pequena', self::TODAS, '', [
            ['Modules/Compras/Tests/Feature/RecebimentoParcialPedidoTest.php', 'UC-PURCRE-12'],
            ['tests/Feature/Purchase/PedidosCompraContratoTest.php', 'UC-PEDC-15'],
        ]],
        'UC-FLX-123' => ['Conferir a mercadoria no recebimento', 'compra', 'Conferido', 'Tira do estoque o reprovado e abre a devolução ao fornecedor', 'pequena', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Compras/Tests/Feature/InspecaoDoRecebimentoTest.php', 'UC-PURSHW-10'],
        ]],
        'UC-FLX-124' => ['Devolver ao fornecedor em partes', 'compra', 'Conferido', 'Baixa o estoque e abate do valor a pagar', 'micro', self::TODAS, '', [
            ['tests/Feature/Domain/Devolucao/DevolucaoCompraOnda5Test.php', 'UC-DCREG-04'],
            ['tests/Feature/Purchase/DevolucaoCompraStoreBaselineTest.php', 'UC-DEVC-08'],
            ['tests/Feature/Domain/Devolucao/DevolucaoCompraOnda5Test.php', 'UC-DCREG-05'],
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
            ['Modules/Connector/Tests/Feature/ConnectorWebhookSaidaContratoTest.php', 'US-CONN-021'],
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
        'UC-FLX-172' => ['Reabrir OS concluída com controle', 'venda', 'Pronto', 'Reabrir desfaz venda, título e estoque; concluir de novo cobra o valor certo uma vez', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P36 e P40 ·'],
        ]],
        'UC-FLX-173' => ['Cliente acompanha o andamento por link', 'venda', 'Pronto', 'Cliente acompanha pelo link, sem ver valor, e link mexido ou função desligada não abre', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função acompanhamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P38 ·'],
        ]],
        'UC-FLX-174' => ['Preço ou quantidade maior que o aprovado pede novo sim', 'venda', 'Aguardando peça', 'Derruba a aprovação quando o valor passa do aprovado', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P13 e P39 ·'],
        ]],
        'UC-FLX-175' => ['Desfazer uma OS já concluída: cobrança e estoque', 'venda', 'Pronto', 'Excluir OS já cobrada é recusado, e excluir OS aberta continua valendo', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P40 ·'],
        ]],
        'UC-FLX-176' => ['Cliente desiste com o carro desmontado: cobrar o que foi feito', 'venda', 'Pronto', 'Cliente desiste com o carro desmontado: cobra só o que foi feito', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P41 ·'],
        ]],
        'UC-FLX-177' => ['Reclamação de dano ou objeto sumido, com foto de entrada e saída', 'venda', 'Entregue', 'Reclamação de dano guarda as fotos de entrada e saída e o que foi anotado na chegada', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P42 ·'],
        ]],
        'UC-FLX-178' => ['Retorno que não é garantia vira serviço cobrado', 'venda', 'Entregue', 'Cobra o serviço quando o retorno não é garantia', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função garantia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P26, P27 e P43 ·'],
        ]],
        'UC-FLX-179' => ['Avisar quando a peça custa mais do que o orçado', 'venda', 'Aguardando peça', 'Avisa quando a peça custa mais do que o orçado', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P45 ·'],
        ]],
        'UC-FLX-180' => ['Dizer se a peça é original, paralela, recondicionada ou usada', 'venda', 'Aguardando peça', 'Mostra a condição da peça antes de o cliente aprovar', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P46 e P47 ·'],
        ]],
        'UC-FLX-181' => ['Registrar o destino da peça trocada', 'venda', 'Em serviço', 'Imprime o destino da peça antiga na OS', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P46 e P47 ·'],
        ]],
        'UC-FLX-182' => ['Recusa de item de segurança com ciência do cliente', 'venda', 'Diagnóstico', 'Recusar item de segurança exige o nome de quem está ciente', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P48 ·'],
        ]],
        'UC-FLX-183' => ['Quem deixou, quem aprovou, quem paga e quem retirou', 'venda', 'Entregue', 'Guarda os quatro nomes na OS e no papel', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P03 e P49 ·'],
        ]],
        'UC-FLX-184' => ['Cobrar óleo a granel e material de consumo', 'venda', 'Em serviço', 'Óleo por litro baixa a fração, e o material de consumo entra com teto, numa linha só', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P50 ·'],
        ]],
        'UC-FLX-185' => ['Descontar a taxa da maquininha do lucro da OS', 'venda', 'Entregue', 'Tira a taxa do cartão do lucro', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P60 e P51 ·'],
        ]],
        'UC-FLX-186' => ['Registrar o teste de rua', 'venda', 'Diagnóstico', 'Teste de rua guarda quem dirigiu e quanto rodou', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P53 ·'],
        ]],
        'UC-FLX-187' => ['Conferir a placa antiga e a Mercosul, e km menor que o da última visita', 'venda', 'Diagnóstico', 'Placa antiga e Mercosul são o mesmo carro, e km menor pede confirmação', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'P54 ·'],
        ]],
        'UC-FLX-188' => ['Avisar o cliente quando o carro fica pronto', 'venda', 'Pronto', 'Avisa o cliente que o carro está pronto, uma vez, e diz quando não saiu', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P55 ·'],
        ]],
        'UC-FLX-189' => ['Serviço terceirizado: fornecedor, custo, prazo e margem', 'venda', 'Em serviço', 'Guarda fornecedor, custo e prazo do terceiro', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P56 e P57 ·'],
        ]],
        'UC-FLX-190' => ['Terceiro atrasa ou cobra diferente', 'venda', 'Em serviço', 'Mostra o atraso e leva a diferença para o lucro', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P56 e P57 ·'],
        ]],
        'UC-FLX-191' => ['Controlar o casco da peça à base de troca', 'venda', 'Em serviço', 'Casco da peça à base de troca fica pendente até voltar', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P59 ·'],
        ]],
        'UC-FLX-192' => ['Ver o lucro da OS antes de fechar', 'venda', 'Em serviço', 'Compara o que a OS cobra com o que ela custa', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaPecasTest.php', 'P60 e P51 ·'],
        ]],
        'UC-FLX-193' => ['Registrar o descarte de óleo e resíduos', 'venda', 'Entregue', 'Descarte de óleo e resíduo com coletor e comprovante', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaEntregaTest.php', 'P62 ·'],
        ]],
        'UC-FLX-194' => ['Agenda por box e mecânico, sem dois no mesmo box', 'venda', 'Diagnóstico', 'Dois carros não ficam no mesmo box nem com o mesmo mecânico na mesma hora', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M01 ·'],
        ]],
        'UC-FLX-195' => ['Cliente falta ou remarca', 'venda', 'Diagnóstico', 'Remarcar leva para o dia novo com a mesma checagem, e a falta fica registrada', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M02 ·'],
        ]],
        'UC-FLX-196' => ['Lotação dos boxes e dos mecânicos no dia', 'venda', 'Diagnóstico', 'Conta as horas marcadas por box e por mecânico', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M05 e G30 ·'],
        ]],
        'UC-FLX-197' => ['Um mecânico por serviço na mesma OS', 'venda', 'Em serviço', 'Cada serviço da OS tem o seu mecânico', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M06, M07, M08 e G15 ·'],
        ]],
        'UC-FLX-198' => ['Mecânico marca início, pausa e fim', 'venda', 'Em serviço', 'Cada mecânico tem o seu relógio', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M06, M07, M08 e G15 ·'],
        ]],
        'UC-FLX-199' => ['Tempo padrão por serviço, previsto contra feito', 'venda', 'Em serviço', 'Compara o tempo previsto com o marcado', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M06, M07, M08 e G15 ·'],
        ]],
        'UC-FLX-200' => ['Comissão do mecânico', 'venda', 'Entregue', 'Calcula com o percentual de cada mecânico', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M09 e M10 ·'],
        ]],
        'UC-FLX-201' => ['Compra de peça ligada à OS, com o custo real', 'venda', 'Aguardando peça', 'Compra ligada à OS traz o custo real para o lucro', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M17 ·'],
        ]],
        'UC-FLX-202' => ['Cotar a peça com vários fornecedores', 'venda', 'Aguardando peça', 'Cotação com vários fornecedores nasce da OS', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M18 ·'],
        ]],
        'UC-FLX-203' => ['Margem automática por faixa de custo', 'venda', 'Aguardando peça', 'Preço sugerido pela faixa de custo', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M22 ·'],
        ]],
        'UC-FLX-204' => ['Peça aprovada fica reservada para a OS', 'venda', 'Aguardando peça', 'Peça aprovada fica reservada: o balcão não a vê, e quantidade menor ou item tirado a devolve', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M24 ·'],
        ]],
        'UC-FLX-205' => ['Quem retirou a peça no estoque', 'venda', 'Aguardando peça', 'Guarda quem retirou a peça no estoque', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M26 ·'],
        ]],
        'UC-FLX-206' => ['Conferência de qualidade antes de entregar', 'venda', 'Pronto', 'Sem conferência de qualidade não entrega', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M27 ·'],
        ]],
        'UC-FLX-207' => ['Índice de retorno por mecânico', 'venda', 'Entregue', 'Índice de retorno por mecânico', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M28 ·'],
        ]],
        'UC-FLX-208' => ['Mecânico não vê preço nem custo', 'venda', 'Em serviço', 'Mecânico não recebe preço nem custo em nenhuma resposta', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M29 ·'],
        ]],
        'UC-FLX-209' => ['Desconto acima do limite pede gerente', 'venda', 'Aguardando peça', 'Desconto acima do limite pede gerente', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'M30 ·'],
        ]],
        'UC-FLX-210' => ['Taxa de aprovação e valor médio da OS', 'venda', 'Aguardando peça', 'Taxa de aprovação e valor médio da OS', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'M31 ·'],
        ]],
        'UC-FLX-211' => ['Pesquisa de satisfação da OS, dois dias depois da entrega', 'venda', 'Entregue', 'Uma pergunta por OS, só quando a empresa liga', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função entrega', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M33 ·'],
        ]],
        'UC-FLX-212' => ['Duas pessoas mexendo na mesma OS', 'venda', 'Em serviço', 'Duas pessoas na mesma OS: quem salvou por último com a tela velha é avisado', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'M34 ·'],
        ]],
        'UC-FLX-213' => ['Saber quem mudou preço, item e situação da OS', 'venda', 'Diagnóstico', 'Dá para saber quem mudou preço, item e situação da OS', 'pequena', ['oficina'], '', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M37 ·'],
        ]],
        'UC-FLX-214' => ['Seguradora paga uma parte e o cliente a franquia', 'venda', 'Pronto', 'Seguradora paga a parte dela e o cliente paga a franquia, na soma da OS', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função cobranca', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M40 ·'],
        ]],
        'UC-FLX-215' => ['Avisar na hora quando o serviço estoura o tempo', 'venda', 'Em serviço', 'Avisa enquanto o serviço ainda está rodando que ele estourou o tempo', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M41 ·'],
        ]],
        'UC-FLX-216' => ['Estornar a comissão em retorno ou cancelamento', 'venda', 'Entregue', 'Cancelamento e retorno em garantia estornam a comissão', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M42 ·'],
        ]],
        'UC-FLX-217' => ['Conversa do WhatsApp presa à OS', 'venda', 'Diagnóstico', 'Conversa do WhatsApp fica presa à OS, e só a da própria empresa', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função acompanhamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M43 ·'],
        ]],
        'UC-FLX-218' => ['Peça com defeito: recuperar o custo com o fornecedor', 'venda', 'Em serviço', 'Peça com defeito: o que o fornecedor devolve volta para o lucro da OS', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função pecas', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M47 ·'],
        ]],
        'UC-FLX-219' => ['Avisar que o cliente deve ou passou do limite, ao abrir a OS', 'venda', 'Diagnóstico', 'Ao abrir a OS, avisa que o cliente deve ou passou do limite', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php', 'M48 ·'],
        ]],
        'UC-FLX-220' => ['Cliente empresa com vários carros', 'venda', 'Diagnóstico', 'Frota se acha pelo nome da empresa dona', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função controle', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaPecasCobrancaTest.php', 'M49 ·'],
        ]],
        'UC-FLX-221' => ['Uma fatura no mês juntando várias OS', 'venda', 'Entregue', 'Uma fatura no mês juntando as OS; a contestada fica de fora até ter resposta', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'M50 e G32 ·'],
        ]],
        'UC-FLX-222' => ['Várias unidades, cada usuário na sua', 'venda', 'Diagnóstico', 'Cada um só vê e mexe nas OS da sua unidade', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função unidades', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeUnidadesTest.php', 'G01 ·'],
        ]],
        'UC-FLX-223' => ['Comparar as unidades', 'venda', 'Entregue', 'Comparar unidades é de quem vê todas', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função unidades', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeUnidadesTest.php', 'G03 ·'],
        ]],
        'UC-FLX-224' => ['Atender numa unidade o carro da outra, com o histórico', 'venda', 'Diagnóstico', 'A outra unidade atende o carro com o histórico completo na mão', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função unidades', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeUnidadesTest.php', 'G04 ·'],
        ]],
        'UC-FLX-225' => ['Tabela de preço por contrato', 'venda', 'Diagnóstico', 'Preço do contrato entra no item, uma vez só, e não mexe em cliente sem contrato', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G06 ·'],
        ]],
        'UC-FLX-226' => ['Até um valor segue sem pedir; acima pede ao gestor da frota', 'venda', 'Aguardando peça', 'Segue sem pedir até o limite do contrato e segura o que passa', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G07 e G08 ·'],
        ]],
        'UC-FLX-227' => ['Só o gestor da frota aprova; o motorista só deixa e retira', 'venda', 'Aguardando peça', 'Recusa a aprovação de quem não é o gestor', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G07 e G08 ·'],
        ]],
        'UC-FLX-228' => ['Número do pedido do cliente na OS e na cobrança', 'venda', 'Pronto', 'Número do pedido é exigido e sai na cobrança, com o prazo do contrato', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G10 ·'],
        ]],
        'UC-FLX-229' => ['Plano de manutenção por km, horas ou data', 'venda', 'Entregue', 'Calcula a próxima manutenção pelo que vencer primeiro', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G11, G12 e G19 ·'],
        ]],
        'UC-FLX-230' => ['Lista dos carros vencidos no plano', 'venda', 'Entregue', 'Lista os carros da frota com manutenção vencida', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G11, G12 e G19 ·'],
        ]],
        'UC-FLX-231' => ['Custo por carro e por km', 'venda', 'Entregue', 'Custo por carro e por km rodado', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G13 ·'],
        ]],
        'UC-FLX-232' => ['Página da frota com carros, OS e documentos', 'venda', 'Entregue', 'Mostra só os carros daquela frota', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G14, G32 e G34 ·'],
        ]],
        'UC-FLX-233' => ['Várias equipes em paralelo na mesma OS', 'venda', 'Em serviço', 'Duas pessoas trabalham na mesma OS ao mesmo tempo', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M06, M07, M08 e G15 ·'],
        ]],
        'UC-FLX-234' => ['Pneu e peça por posição e número de série', 'venda', 'Em serviço', 'Guarda a posição e a série na OS', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G17 e G18 ·'],
        ]],
        'UC-FLX-235' => ['Socorro fora da oficina: deslocamento e horário', 'venda', 'Diagnóstico', 'Guarda local, km e horário do socorro', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G17 e G18 ·'],
        ]],
        'UC-FLX-236' => ['Horímetro para máquinas', 'venda', 'Diagnóstico', 'Conta a manutenção por horas de uso', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G11, G12 e G19 ·'],
        ]],
        'UC-FLX-237' => ['Fila de recepção por consultor', 'venda', 'Diagnóstico', 'Fila da recepção por consultor, na ordem de chegada', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'G21 ·'],
        ]],
        'UC-FLX-238' => ['Mesma tabela de serviços em todas as unidades', 'venda', 'Aguardando peça', 'O mesmo serviço pronto vale para todas as unidades', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função orcamento', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/PequenaOrcamentoTest.php', 'P07 e G26 ·'],
        ]],
        'UC-FLX-239' => ['Receber dados do sistema da frota ou do rastreador', 'venda', 'Entregue', 'Km e horas chegam da planilha ou do sistema da frota e refazem a manutenção, só nos carros daquele cliente', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G28 ·'],
        ]],
        'UC-FLX-240' => ['Turnos e escala da equipe', 'venda', 'Diagnóstico', 'A lotação só conta quem está na escala do dia', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função equipe', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php', 'M05 e G30 ·'],
        ]],
        'UC-FLX-241' => ['Frota contesta uma OS da fatura', 'venda', 'Entregue', 'A OS contestada sai da fatura até ter resposta', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G14, G32 e G34 ·'],
        ]],
        'UC-FLX-242' => ['Defeito relatado pelo motorista vira pedido de serviço', 'venda', 'Diagnóstico', 'O motorista relata pela página e a oficina recebe o pedido', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G14, G32 e G34 ·'],
        ]],
        'UC-FLX-243' => ['Tempo parado por causa: peça, aprovação ou box', 'venda', 'Entregue', 'Tempo parado por causa: box, aprovação e peça', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função frota', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/GrandeFrotaTest.php', 'G35 ·'],
        ]],
        'UC-FLX-244' => ['Ditar a queixa e o laudo em vez de digitar', 'venda', 'Diagnóstico', 'Ditar devolve o texto e não grava nada', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I01 ·'],
        ]],
        'UC-FLX-245' => ['Anotação do mecânico em texto que o cliente entende', 'venda', 'Aguardando peça', 'Texto para o cliente sai sem nome, placa nem telefone, e número inventado vem apontado', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I02 ·'],
        ]],
        'UC-FLX-246' => ['Sugerir os serviços do orçamento pela queixa e pela vistoria', 'venda', 'Diagnóstico', 'Serviço sugerido só passa se for da casa, com o preço da casa', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I03 ·'],
        ]],
        'UC-FLX-247' => ['Causas possíveis do defeito, com o que conferir', 'venda', 'Diagnóstico', 'Causas possíveis vêm com o que conferir, e sem queixa não gasta chamada', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I04 ·'],
        ]],
        'UC-FLX-248' => ['Resumo do histórico do carro na chegada', 'venda', 'Diagnóstico', 'Resumo do carro usa só o histórico dele, e carro novo não gasta chamada', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I05 ·'],
        ]],
        'UC-FLX-249' => ['Resumo do dia: o que tem alguém esperando', 'venda', 'qualquer etapa', 'O resumo do dia mostra só o que tem alguém esperando', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A01 ·'],
        ]],
        'UC-FLX-250' => ['Mensagem pronta para orçamento parado, carro pronto e agenda', 'venda', 'Aguardando peça', 'Deixa pronta a mensagem de orçamento parado, carro pronto e agenda de amanhã, e não envia nada', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A02 ·'],
        ]],
        'UC-FLX-251' => ['Lembrar o serviço recusado depois de um mês', 'venda', 'Aguardando peça', 'Lembra o serviço recusado depois de um mês, com o de segurança primeiro', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A03 ·'],
        ]],
        'UC-FLX-252' => ['Perguntar sobre as OS em linguagem comum', 'venda', 'qualquer etapa', 'Pergunta em linguagem comum vira consulta da própria empresa', 'micro', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I09 ·'],
        ]],
        'UC-FLX-253' => ['Foto da peça sugere a situação e o serviço', 'venda', 'Diagnóstico', 'Foto da peça sugere a situação e o serviço; foto ruim pede outra', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I07 ·'],
        ]],
        'UC-FLX-254' => ['Vistoria falada vira itens para confirmar', 'venda', 'Diagnóstico', 'Fala da vistoria vira itens para confirmar, sem categoria inventada', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I06 ·'],
        ]],
        'UC-FLX-255' => ['Plano de 12 meses do carro', 'venda', 'Entregue', 'Monta o plano pelo uso do carro', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A04 ·'],
        ]],
        'UC-FLX-256' => ['Achar horário livre por box, mecânico e turno', 'venda', 'Diagnóstico', 'Acha horário livre respeitando turno, box e o que já está marcado', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A05 ·'],
        ]],
        'UC-FLX-257' => ['Resposta sugerida para a pergunta do cliente', 'venda', 'Em serviço', 'Resposta sugerida para o cliente leva a situação da OS e não envia nada', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I08 ·'],
        ]],
        'UC-FLX-258' => ['Avisar OS com tempo, custo ou margem fora do normal', 'venda', 'Em serviço', 'Avisa OS com margem baixa, custo faltando ou tempo estourado, sem mostrar dinheiro a quem não pode ver', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A07 ·'],
        ]],
        'UC-FLX-259' => ['Cliente pede horário por link', 'venda', 'Diagnóstico', 'O cliente pede horário pelo link; a agenda só muda quando a oficina aceita', 'pequena', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A06 ·'],
        ]],
        'UC-FLX-260' => ['Prever a data da manutenção pelo uso do carro', 'venda', 'Entregue', 'Calcula a data pelo km rodado entre as visitas', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A04 ·'],
        ]],
        'UC-FLX-261' => ['Mostrar o defeito que volta no carro ou no modelo', 'venda', 'Entregue', 'Mostra o defeito que volta no mesmo carro e no mesmo modelo', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função automacao', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AutomacaoTest.php', 'A08 ·'],
        ]],
        'UC-FLX-262' => ['Resumo do mês escrito para o gestor da frota', 'venda', 'Entregue', 'Relatório da frota sai sem placa para a IA e volta com ela', 'media', ['oficina'], 'Nasce desligado; o suporte liga a função ia', [
            ['Modules/OficinaAuto/Tests/Feature/Casos/AssistenteIaTest.php', 'I10 ·'],
        ]],
        'UC-FLX-263' => ['Trabalho urgente passa na frente, cobra taxa e mostra quem atrasa', 'producao', 'Impressão', 'Vai para o começo da fila, soma a taxa de urgência e diz quem passa a atrasar', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php', 'UC-CVPNL-03'],
            ['Modules/ComunicacaoVisual/Tests/Feature/RegrasDePrecoContratoTest.php', 'UC-CVREG-05'],
        ]],
        'UC-FLX-264' => ['Mensagem, foto ou PDF do cliente vira peças para conferir', 'venda', 'Orçamento', 'A IA lê o pedido e devolve peças para conferir, sem gravar e sem material de outra empresa', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-08'],
        ]],
        'UC-FLX-265' => ['IA revisa o texto da arte antes de imprimir', 'producao', 'Arte', 'A IA aponta o erro de texto da arte, paga uma vez por arquivo e para no limite', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-07'],
        ]],
        'UC-FLX-266' => ['Mostrar por quanto já vendeu trabalho parecido', 'venda', 'Orçamento', 'Preço de trabalho parecido é o do meio, do mesmo material e tamanho, e só da empresa', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-05'],
        ]],
        'UC-FLX-267' => ['Orçamento sem resposta gera o texto de retorno', 'venda', 'Enviado', 'Orçamento parado vem com o texto pronto, e o sistema não manda nada', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-06'],
        ]],
        'UC-FLX-268' => ['Aviso do dia: o que atrasa, o que acaba e o que parou', 'producao', 'qualquer etapa', 'Vai uma vez por dia para o sino de quem cuida da gráfica', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-02'],
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-03'],
        ]],
        'UC-FLX-269' => ['Agência compra e o cliente final recebe: cobra um, entrega ao outro', 'venda', 'Enviado', 'O nome e o endereço de quem recebe saem no documento e na OS; a cobrança segue no comprador', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php', 'UC-CVMGR-04'],
        ]],
        'UC-FLX-270' => ['Cliente devedor ou sem limite não abre pedido novo', 'venda', 'Enviado', 'Conta vencida ou limite estourado segura o pedido; pelo link, o cliente não lê o que deve', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php', 'UC-CVPNL-16'],
        ]],
        'UC-FLX-271' => ['Refugo por motivo, máquina e operador', 'producao', 'Impressão', 'O apontamento guarda o motivo da perda, a máquina e quem operou', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php', 'UC-CVPNL-05'],
        ]],
        'UC-FLX-272' => ['Itens do mesmo pedido com prazos diferentes', 'producao', 'Impressão', 'Peças do mesmo pedido com prazos diferentes: o da peça ganha do prazo da OS', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php', 'UC-CVPNL-04'],
        ]],
        'UC-FLX-273' => ['Lista de compra somando as OS abertas', 'producao', 'Impressão', 'A compra soma o que falta de todas as OS, com a perda e o mínimo, menos o que tem', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php', 'UC-CVPNL-08'],
        ]],
        'UC-FLX-274' => ['Avaria de material baixa com motivo', 'producao', 'Impressão', 'O ajuste com motivo baixa a quantidade só do local escolhido', 'media', self::GRAFICAS, '', [
            ['tests/Feature/Estoque/EstoqueAjusteStoreTest.php', 'UC-AJCRT-03'],
        ]],
        'UC-FLX-275' => ['Trocar por material parecido na OS, com o custo novo', 'producao', 'Impressão', 'A troca leva o custo do material novo para a OS', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php', 'UC-CVPNL-11'],
        ]],
        'UC-FLX-276' => ['Rota do dia com entregas e instalações', 'entrega', 'Em campo', 'A rota junta instalações e entregas do dia, com horário, quem recebe e endereço', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php', 'UC-CVPNL-09'],
        ]],
        'UC-FLX-277' => ['Lucro por cliente, vendedor e tipo de trabalho', 'financeiro', 'Fechamento do mês', 'O total do mês fecha com a conta à mão; OS sem custo fica fora e é avisada', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php', 'UC-CVPNL-11'],
        ]],
        'UC-FLX-278' => ['Cliente da gráfica acompanha o pedido por link', 'producao', 'qualquer etapa', 'Mostra a etapa, sem valor, nome nem endereço', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php', 'UC-CVAND-01'],
        ]],
        'UC-FLX-279' => ['Porcentagem de entregas no prazo', 'financeiro', 'Fechamento do mês', 'Pontualidade: a instalação que o cliente remarcou não conta como atraso', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php', 'UC-CVPNL-07'],
        ]],
        'UC-FLX-280' => ['Só pessoa autorizada pelo cliente aprova orçamento e arte', 'venda', 'Enviado', 'Só a pessoa autorizada pelo cliente aprova pelo link, e o nome fica guardado', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php', 'UC-CVMGR-01'],
        ]],
        'UC-FLX-281' => ['Pedido grande usa bobinas do mesmo lote ou avisa a mistura', 'producao', 'Impressão', 'Lote misturado na mesma OS aparece no apontamento', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php', 'UC-CVPNL-05'],
        ]],
        'UC-FLX-282' => ['Secagem e cura entram no prazo', 'producao', 'Impressão', 'As horas de espera do material somam na previsão de término', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php', 'UC-CVPNL-02'],
        ]],
        'UC-FLX-283' => ['Dado variável repetido ou com falha', 'producao', 'Impressão', 'Dado variável: acha vazio e repetido, e devolve só os que falharam', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php', 'UC-CVMGR-06'],
        ]],
        'UC-FLX-284' => ['Cliente faturado dispensa o sinal', 'producao', 'Impressão', 'Com o sinal zerado no cadastro do cliente, a OS libera sem pagar', 'media', self::GRAFICAS, '', [
            ['Modules/Producao/Tests/Feature/ProducaoSinalPagoLiberaContratoTest.php', 'UC-PCLIB-04'],
        ]],
        'UC-FLX-285' => ['Aprender quantos m² a máquina faz por dia e usar na previsão', 'producao', 'Impressão', 'O ritmo sai dos dias trabalhados e vale na previsão até alguém informar outro', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-01'],
        ]],
        'UC-FLX-286' => ['Avisar em quantos dias cada material acaba', 'producao', 'Impressão', 'Calcula pelo consumo dos trabalhos e avisa antes de faltar', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-02'],
        ]],
        'UC-FLX-287' => ['Sugerir juntar o mesmo material sem atrasar ninguém', 'producao', 'Impressão', 'Juntar o mesmo material diminui a troca de bobina e nunca cria atraso', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-04'],
        ]],
        'UC-FLX-288' => ['Avisar perda fora do normal e OS que gasta demais', 'producao', 'Impressão', 'Compara a perda e o material gasto com o que foi previsto', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-02'],
        ]],
        'UC-FLX-289' => ['Vender numa unidade e produzir em outra', 'producao', 'Impressão', 'A OS vendida numa unidade entra na fila da que produz, e a venda não muda de lugar', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php', 'UC-CVPNL-14'],
        ]],
        'UC-FLX-290' => ['Modelos e preços iguais em todas as unidades', 'venda', 'Orçamento', 'Materiais, preços e regras são os mesmos em todas as unidades da empresa', 'grande', self::GRAFICAS, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php', 'UC-CVPNL-15'],
        ]],
        'UC-FLX-291' => ['Resultado por unidade e somado', 'financeiro', 'Fechamento do mês', 'O lucro por unidade e o total batem com a conta à mão', 'grande', self::GRAFICAS, '', [
            ['tests/Feature/Relatorios/LucroAbasReportPageTest.php', 'UC-RLA-01'],
        ]],
        'UC-FLX-292' => ['Faturar por etapa ou lote concluído', 'entrega', 'Pronto', 'A soma das vendas por entrega e da final é o total do orçamento, ao centavo', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/FaturaPorEntregaContratoTest.php', 'UC-CVFPE-01'],
        ]],
        'UC-FLX-293' => ['Produtividade por máquina e operador', 'producao', 'Impressão', 'O m² e as horas de cada máquina e de cada pessoa saem do apontamento', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php', 'UC-CVPNL-05'],
        ]],
        'UC-FLX-294' => ['Venda com aprovação do comercial e do financeiro', 'venda', 'Enviado', 'Orçamento grande espera duas aprovações de pessoas diferentes, para aquele total', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php', 'UC-CVMGR-05'],
        ]],
        'UC-FLX-295' => ['Padrão de cor e prova física por marca', 'producao', 'Arte', 'Padrão de cor do cliente aparece na OS e avisa prova que falta ou venceu', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php', 'UC-CVMGR-02'],
        ]],
        'UC-FLX-296' => ['Multa por atraso calculada pelo contrato', 'entrega', 'Pronto', 'Multa do contrato por dia de atraso, até o teto, e só para quem vê valor', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php', 'UC-CVMGR-03'],
        ]],
        'UC-FLX-297' => ['Manutenção preventiva da máquina bloqueia a agenda', 'producao', 'Impressão', 'Manutenção marcada segura a máquina: não aceita etapa, e não entra por cima de etapa', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php', 'UC-CVPNL-10'],
        ]],
        'UC-FLX-298' => ['Pedido pela internet com preço por medida na hora', 'venda', 'Orçamento', 'O cliente escolhe o material, digita a medida e vê o preço calculado pela gráfica', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php', 'UC-CVPED-01'],
        ]],
        'UC-FLX-299' => ['Laudo de qualidade entregue com o lote', 'entrega', 'Pronto', 'Laudo só aprova o lote com tudo certo e sai em PDF', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/CombinadoMediaEGrandeContratoTest.php', 'UC-CVMGR-07'],
        ]],
        'UC-FLX-300' => ['Comissão com supervisor e meta de equipe', 'financeiro', 'Fechamento do mês', 'Equipe soma o vendido, compara com a meta e muda o percentual do supervisor ao bater', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php', 'UC-CVPNL-12'],
        ]],
        'UC-FLX-301' => ['Venda ao governo: empenho com saldo por item e vigência', 'venda', 'Enviado', 'O empenho segura o pedido fora do saldo, do preço, do prazo ou do material', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/GraficaGrandeContratoTest.php', 'UC-CVPNL-13'],
        ]],
        'UC-FLX-302' => ['Avisar que a semana tem mais trabalho que a capacidade', 'producao', 'Impressão', 'Soma o m² da semana e compara com o ritmo das máquinas', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AutomacaoDaGraficaContratoTest.php', 'UC-CVAUT-02'],
        ]],
        'UC-FLX-303' => ['Marcar a visita técnica com data, hora e endereço', 'venda', 'Visita técnica', 'Fica na agenda com o dia, a hora e o endereço do cadastro', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-01'],
        ]],
        'UC-FLX-304' => ['Medidas de cada peça e fotos do local pelo celular', 'venda', 'Visita técnica', 'Cada peça guarda largura, altura e foto, com as cotas em cima', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-04'],
        ]],
        'UC-FLX-305' => ['Registrar parede, altura, ponto de energia e acesso', 'venda', 'Visita técnica', 'Só conclui a visita com tudo respondido e medido', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-04'],
        ]],
        'UC-FLX-306' => ['As medidas da visita entram no orçamento sem digitar de novo', 'venda', 'Visita técnica', 'As medidas viram orçamento sem digitar, ao preço do material', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-06'],
        ]],
        'UC-FLX-307' => ['Medida da visita diferente da orçada refaz o preço e pede novo aceite', 'venda', 'Visita técnica', 'Refaz o preço combinado por m² e fecha o link antigo do cliente', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-07'],
        ]],
        'UC-FLX-308' => ['Cobrar a taxa da visita e abater quando o cliente fecha', 'venda', 'Visita técnica', 'A taxa paga da visita é abatida uma vez só, e nunca passa do total', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-09'],
        ]],
        'UC-FLX-309' => ['Cliente ausente na visita: remarca e guarda o motivo', 'venda', 'Visita técnica', 'Cliente ausente pede motivo, guarda o histórico e volta para a agenda', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-03'],
        ]],
        'UC-FLX-310' => ['Letra caixa: preço por altura, material e quantidade de letras', 'venda', 'Orçamento', 'Letra caixa cobra por letra, pela altura, e a proposta não mostra m²', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php', 'UC-CVFAC-01'],
        ]],
        'UC-FLX-311' => ['Luminoso: LED e fonte calculados pelo tamanho', 'venda', 'Orçamento', 'Luminoso calcula os módulos pela área e a fonte mais barata que aguenta com folga', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php', 'UC-CVFAC-04'],
        ]],
        'UC-FLX-312' => ['A proposta diz o que fica por conta do cliente (energia, andaime, licença)', 'venda', 'Orçamento', 'A proposta diz o que fica por conta do cliente, na página e no PDF', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php', 'UC-CVFAC-07'],
        ]],
        'UC-FLX-313' => ['Envelopamento com preço por tipo de veículo e parte (capô, lateral, inteiro)', 'venda', 'Orçamento', 'Envelopamento cobra pelo tipo do veículo e pela parte', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php', 'UC-CVFAC-05'],
        ]],
        'UC-FLX-314' => ['Três opções na mesma proposta e o cliente escolhe uma', 'venda', 'Orçamento', 'Três opções no mesmo link: o cliente troca, aceita uma e as outras se encerram', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php', 'UC-CVFAC-08'],
        ]],
        'UC-FLX-315' => ['Marcar a instalação com data, hora e endereço da obra', 'entrega', 'Agendado', 'Vale o endereço informado, depois o da visita e, por fim, o do cadastro', 'pequena', self::INSTALAM, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/InstalacaoAgendaContratoTest.php', 'UC-CVAG-08'],
        ]],
        'UC-FLX-316' => ['Pedido que ainda não ficou pronto não é instalado', 'entrega', 'Agendado', 'Só deixa começar quando a produção terminou', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-01'],
        ]],
        'UC-FLX-317' => ['Folha da instalação com endereço, contato, medidas e arte, sem preço', 'entrega', 'Agendado', 'Quem é da rua vê peças, medidas, material e arte, e nenhum preço', 'pequena', self::INSTALAM, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/InstalacaoTelaContratoTest.php', 'UC-CVCEL-13'],
        ]],
        'UC-FLX-318' => ['Abrir o endereço no mapa e ligar para o cliente pelo celular', 'entrega', 'Agendado', 'O dia vem na ordem da hora, com o caminho e o telefone', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-05'],
        ]],
        'UC-FLX-319' => ['Instalação que leva mais de um dia ou mais de uma ida', 'entrega', 'Em campo', 'Cada chegada e saída soma, até concluir', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-02'],
        ]],
        'UC-FLX-320' => ['Sem internet no local, foto e assinatura não se perdem', 'entrega', 'Em campo', 'Fica guardado no celular e sobe quando a internet volta', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['tests/js/cv-visita-e-rua.test.tsx', 'UC-CVRUA-14'],
        ]],
        'UC-FLX-321' => ['Vistoria na entrada: placa, quilometragem e avarias com foto', 'producao', 'OS criada', 'A vistoria guarda quilometragem, avaria com foto e a assinatura, e depois não muda', 'pequena', ['cv'], 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EnvelopamentoContratoTest.php', 'UC-CVENV-01'],
        ]],
        'UC-FLX-322' => ['Cliente assina a vistoria antes de começar', 'producao', 'OS criada', 'Sem a assinatura do cliente a aplicação não começa', 'pequena', ['cv'], 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EnvelopamentoContratoTest.php', 'UC-CVENV-02'],
        ]],
        'UC-FLX-323' => ['Data combinada para devolver o veículo, com aviso de atraso', 'producao', 'OS criada', 'Mostra o que está atrasado para devolver', 'pequena', ['cv'], 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EnvelopamentoContratoTest.php', 'UC-CVENV-04'],
        ]],
        'UC-FLX-324' => ['Devolução com conferência e orientação de cuidado', 'producao', 'OS criada', 'Confere quilometragem e avarias e entrega os cuidados', 'pequena', ['cv'], 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EnvelopamentoContratoTest.php', 'UC-CVENV-04'],
        ]],
        'UC-FLX-325' => ['Defeito na garantia: a equipe volta sem cobrar e o custo fica no pedido original', 'entrega', 'Entregue', 'Não gera cobrança, e o gasto da volta pesa no lucro do pedido', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php', 'UC-CVMAN-02'],
        ]],
        'UC-FLX-326' => ['Garantia separada: LED, fonte, adesivo e mão de obra, cada um com seu prazo', 'entrega', 'Entregue', 'Cada parte tem o seu prazo, fixado no dia da entrega', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php', 'UC-CVMAN-01'],
        ]],
        'UC-FLX-327' => ['Cobrar o saldo depois de instalado', 'entrega', 'Instalado', 'Tira o sinal pago e soma o que foi combinado depois', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/SaldoDaOsContratoTest.php', 'UC-CVSDO-01'],
        ]],
        'UC-FLX-328' => ['Foto da fachada vira estimativa de medida, para conferir no local', 'venda', 'Visita técnica', 'A foto vira medida estimada, com o grau de confiança', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php', 'UC-CVIA-01'],
        ]],
        'UC-FLX-329' => ['Simular a arte em cima da foto da fachada', 'producao', 'Arte', 'A arte encosta nos quatro cantos, com a perspectiva da foto', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['tests/js/cv-rede-e-atencao.test.tsx', 'UC-CVSIM-01'],
        ]],
        'UC-FLX-330' => ['Lembrete da véspera da visita e da instalação, com o texto pronto', 'entrega', 'Agendado', 'O lembrete da véspera sai com o texto pronto, e ninguém envia', 'pequena', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-05'],
        ]],
        'UC-FLX-331' => ['IA confere telefone, endereço e nome escritos na arte com o cadastro', 'producao', 'Arte', 'O que está diferente do cadastro é avisado antes de imprimir', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php', 'UC-CVIA-03'],
        ]],
        'UC-FLX-332' => ['Perguntar em português o que tem para instalar e o que atrasou', 'entrega', 'Agendado', 'Responde só o que a pessoa tem permissão de ver', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-10'],
        ]],
        'UC-FLX-333' => ['Orçamento falado: o áudio vira as peças para conferir', 'venda', 'Orçamento', 'O orçamento falado vira texto para conferir e depois peças na calculadora, sem gravar nada', 'pequena', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php', 'UC-CVIA-11'],
        ]],
        'UC-FLX-334' => ['Agenda de visitas por técnico, sem choque de horário', 'venda', 'Visita técnica', 'O técnico não fica em dois lugares, nem entre visitas nem com instalação', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-02'],
        ]],
        'UC-FLX-335' => ['Marcar as cotas e observações em cima da foto', 'venda', 'Visita técnica', 'Foto do local com cotas em cima, sem mudar a foto', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-10'],
        ]],
        'UC-FLX-336' => ['Lista de perguntas da visita por tipo de trabalho', 'venda', 'Visita técnica', 'Fachada, vitrine e veículo têm cada um as suas perguntas', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-04'],
        ]],
        'UC-FLX-337' => ['Quem mediu, quando, e o que mudou na medida', 'venda', 'Visita técnica', 'Medida corrigida guarda a antiga, com quem mediu e quando', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-05'],
        ]],
        'UC-FLX-338' => ['Visita feita e sem orçamento aparece para cobrar', 'venda', 'Visita técnica', 'Visita feita sem orçamento aparece para cobrar, e some quando vira orçamento', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/VisitaTecnicaContratoTest.php', 'UC-CVVIS-11'],
        ]],
        'UC-FLX-339' => ['Estrutura calculada em barras inteiras, com a sobra', 'venda', 'Orçamento', 'Conta barras inteiras e mostra o que sobra', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php', 'UC-CVFAC-03'],
        ]],
        'UC-FLX-340' => ['Diária de munck, andaime ou plataforma no preço', 'venda', 'Orçamento', 'Entra por dia de uso, somada ao preço da instalação', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php', 'UC-CVFAC-06'],
        ]],
        'UC-FLX-341' => ['Adicional de noite, fim de semana ou horário de shopping', 'venda', 'Orçamento', 'Soma o adicional no horário escolhido', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php', 'UC-CVFAC-06'],
        ]],
        'UC-FLX-342' => ['Outra cidade: viagem, diária e hospedagem no preço', 'venda', 'Orçamento', 'Soma o quilômetro, a diária e a hospedagem da equipe', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OrcamentoDaFachadaContratoTest.php', 'UC-CVFAC-06'],
        ]],
        'UC-FLX-343' => ['Licença, ART e autorização do local, com número, responsável e arquivo', 'entrega', 'Agendado', 'Guarda também o horário permitido e avisa quando vence', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-18'],
        ]],
        'UC-FLX-344' => ['Rota do dia com instalações, visitas e manutenções', 'entrega', 'Agendado', 'Junta tudo na ordem da hora, com o caminho e o telefone', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-05'],
        ]],
        'UC-FLX-345' => ['Treinamento de altura e elétrica vencido não deixa escalar o instalador', 'entrega', 'Agendado', 'Sem treinamento em dia a pessoa não é escalada, nem ao remarcar', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-10'],
        ]],
        'UC-FLX-346' => ['Semana por equipe, com o que está cheio e o que está livre', 'entrega', 'Agendado', 'A visita técnica também ocupa a pessoa na semana', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AgendaTelaContratoTest.php', 'UC-CVAG-09'],
        ]],
        'UC-FLX-347' => ['O instalador vê no celular só o que é dele, sem preço', 'entrega', 'Em campo', 'Quem é da rua abre só as instalações da equipe dele, e nenhuma traz preço', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-06'],
        ]],
        'UC-FLX-348' => ['Hora de chegada e de saída viram horas reais no custo', 'entrega', 'Em campo', 'Os minutos de cada ida entram no custo da OS', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-02'],
        ]],
        'UC-FLX-349' => ['Serviço extra no local só começa com o sim do cliente', 'entrega', 'Em campo', 'Serviço a mais só é cobrado com o sim do cliente pelo link, e entra na venda', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-11'],
        ]],
        'UC-FLX-350' => ['Dano no local: fotos, responsável, custo e acerto', 'entrega', 'Em campo', 'Dano no local guarda foto, responsável, custo e acerto; só o da gráfica pesa no custo', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-07'],
        ]],
        'UC-FLX-351' => ['Material gasto no local (parafuso, silicone, fita) sai do estoque', 'entrega', 'Em campo', 'Material gasto no local sai do estoque, ao custo do lote', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-09'],
        ]],
        'UC-FLX-352' => ['Peça em painéis: numeração, sobreposição e mapa de montagem', 'producao', 'OS criada', 'Peça maior que a bobina vira painéis numerados, com sobreposição e o lugar de cada um', 'media', ['cv'], 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EnvelopamentoContratoTest.php', 'UC-CVENV-05'],
        ]],
        'UC-FLX-353' => ['Etapas próprias: limpar, desmontar, aplicar, montar e conferir', 'producao', 'OS criada', 'O veículo que chega troca a OS para as etapas dele', 'media', ['cv'], 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/OsRoteiroPadraoContratoTest.php', 'UC-CVENV-09'],
        ]],
        'UC-FLX-354' => ['Vaga da oficina de aplicação sem dois veículos no mesmo dia', 'producao', 'OS criada', 'Dois veículos não ficam na mesma vaga no mesmo horário', 'media', ['cv'], 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EnvelopamentoContratoTest.php', 'UC-CVENV-03'],
        ]],
        'UC-FLX-355' => ['Achar pela placa tudo o que já foi feito no veículo', 'producao', 'OS criada', 'A placa acha tudo o que já foi feito, só desta empresa', 'media', ['cv'], 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EnvelopamentoContratoTest.php', 'UC-CVENV-06'],
        ]],
        'UC-FLX-356' => ['Chamado de manutenção com prazo de atendimento', 'entrega', 'Entregue', 'O chamado nasce com prazo e o que estourou aparece', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php', 'UC-CVMAN-04'],
        ]],
        'UC-FLX-357' => ['Manutenção fora da garantia vira orçamento', 'entrega', 'Entregue', 'Fora da garantia vira orçamento, ao preço do contrato quando houver', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php', 'UC-CVMAN-03'],
        ]],
        'UC-FLX-358' => ['Contrato de manutenção gera a visita de cada período', 'entrega', 'Entregue', 'O contrato gera a visita de cada período, sem repetir', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php', 'UC-CVMAN-05'],
        ]],
        'UC-FLX-359' => ['Instalador ganha por instalação feita; refação não conta', 'entrega', 'Instalado', 'Conta uma vez por instalação concluída', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-12'],
        ]],
        'UC-FLX-360' => ['Instalações no prazo, remarcadas e com retorno, por equipe', 'entrega', 'Instalado', 'Mostra por equipe o que saiu no prazo, o que mudou de data e o que voltou', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-12'],
        ]],
        'UC-FLX-361' => ['Foto antes e depois vai para o portfólio só com o sim do cliente', 'entrega', 'Instalado', 'A foto só entra no portfólio com o sim do cliente', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php', 'UC-CVMAN-09'],
        ]],
        'UC-FLX-362' => ['Sugerir dia e equipe para a instalação, com o motivo', 'entrega', 'Agendado', 'A sugestão de dia e equipe vem com o motivo, foge de choque e respeita terceiro, documento e treinamento', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-06'],
        ]],
        'UC-FLX-363' => ['Avisar que uma instalação marcada está ameaçada pela produção', 'entrega', 'Agendado', 'Diz a causa e o que fazer; com folga, não avisa', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-02'],
        ]],
        'UC-FLX-364' => ['O áudio ou texto do técnico vira o relatório da visita', 'venda', 'Visita técnica', 'O áudio ou o texto do técnico vira relatório para ele conferir, sem gravar nada', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php', 'UC-CVIA-04'],
        ]],
        'UC-FLX-365' => ['IA compara a foto da instalação com a arte aprovada', 'entrega', 'Instalado', 'A foto da instalação é comparada com a arte, e a dúvida é dita como dúvida', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php', 'UC-CVIA-05'],
        ]],
        'UC-FLX-366' => ['Licença, ART, autorização ou contrato perto de vencer avisa sozinho', 'entrega', 'Agendado', 'Licença, treinamento, documento e contrato avisam antes de vencer, uma linha cada', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-03'],
        ]],
        'UC-FLX-367' => ['Terceiro que não devolveu no prazo avisa sozinho', 'entrega', 'Agendado', 'O terceiro que não devolveu no prazo avisa, com o texto de cobrança pronto', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-04'],
        ]],
        'UC-FLX-368' => ['Resumo da manhã com instalações, pendências e atrasos', 'entrega', 'Agendado', 'Mostra só o que está gravado', 'media', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-01'],
        ]],
        'UC-FLX-369' => ['Limite de gasto com IA por empresa, com o custo antes de usar', 'financeiro', 'qualquer etapa', 'No limite, ou sem limite definido, a IA nem é chamada', 'media', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php', 'UC-CVIA-09'],
        ]],
        'UC-FLX-370' => ['Uma campanha, muitas lojas, cada uma com medida e endereço', 'producao', 'OS criada', 'Cada loja vira a sua OS, com a medida dela e o preço calculado', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-03'],
        ]],
        'UC-FLX-371' => ['Importar a planilha de lojas e itens, com os erros por linha', 'producao', 'OS criada', 'Acha as colunas pelo título e não grava nada antes de conferir', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-01'],
        ]],
        'UC-FLX-372' => ['Modelo de loja (pequena, média, grande) preenche os itens', 'producao', 'OS criada', 'O tamanho da loja escolhe as peças e as medidas', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-03'],
        ]],
        'UC-FLX-373' => ['Andamento por loja, com foto de comprovação', 'producao', 'OS criada', 'Cada loja mostra a etapa e a foto da instalação', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-09'],
        ]],
        'UC-FLX-374' => ['Problema numa loja não trava as outras', 'producao', 'OS criada', 'A loja com problema fica marcada e as demais seguem', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-04'],
        ]],
        'UC-FLX-375' => ['Trocar a arte ou cancelar atinge só as lojas não impressas', 'producao', 'OS criada', 'O que já foi impresso não muda', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-06'],
        ]],
        'UC-FLX-376' => ['Visita de medição em todas as lojas com o mesmo formulário', 'producao', 'OS criada', 'A visita de medição sai para todas as lojas com o mesmo roteiro, e as medidas entram nos itens', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-07'],
        ]],
        'UC-FLX-377' => ['Loja piloto aprovada libera as demais', 'producao', 'OS criada', 'As outras lojas só entram em produção depois da aprovação', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-05'],
        ]],
        'UC-FLX-378' => ['Ondas por região, com data e equipe', 'producao', 'OS criada', 'Ondas por região, com data e equipe, e o endereço de cada loja na instalação', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-08'],
        ]],
        'UC-FLX-379' => ['O cliente da rede acompanha tudo por um link', 'producao', 'OS criada', 'Vê loja a loja, sem preço nem dado interno', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-09'],
        ]],
        'UC-FLX-380' => ['A loja instala sozinha e confirma por foto num link', 'producao', 'OS criada', 'A foto enviada pelo link conclui a instalação daquela loja', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-10'],
        ]],
        'UC-FLX-381' => ['Volumes por loja, com etiqueta de destino', 'producao', 'OS criada', 'Cada volume sai com o nome e o endereço da loja', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-11'],
        ]],
        'UC-FLX-382' => ['Relatório final com as fotos de cada loja', 'producao', 'OS criada', 'Sai em PDF, com todas as lojas da campanha', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-11'],
        ]],
        'UC-FLX-383' => ['Histórico de cada ponto: o quê, quando e com qual material', 'entrega', 'Entregue', 'A ficha do ponto guarda cada serviço feito', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVPTO-04'],
        ]],
        'UC-FLX-384' => ['Etiqueta com QR no ponto abre a ficha e o pedido de manutenção', 'entrega', 'Entregue', 'O QR abre a ficha sem login e o pedido vira chamado do ponto', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVPTO-03'],
        ]],
        'UC-FLX-385' => ['Planta do prédio com os pontos numerados', 'entrega', 'Entregue', 'Cada placa ganha o número seguinte e o lugar na planta', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVPTO-01'],
        ]],
        'UC-FLX-386' => ['Lista de placas com texto, tipo e local, com revisão aprovada', 'entrega', 'Entregue', 'Mudar o texto depois de aprovado pede nova revisão', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVPTO-02'],
        ]],
        'UC-FLX-387' => ['Acessibilidade e segurança conferidas por placa (braile, altura, rota de fuga)', 'entrega', 'Entregue', 'A lista só é aprovada com tudo conferido; mudar o texto desfaz a aprovação', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVPTO-02'],
        ]],
        'UC-FLX-388' => ['Peça perto do fim da vida útil sugere a troca', 'entrega', 'Entregue', 'A data sai da vida útil do material', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVPTO-04'],
        ]],
        'UC-FLX-389' => ['Ponto que quebra sempre aparece no relatório', 'entrega', 'Entregue', 'Mostra os pontos com mais chamados', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVPTO-04'],
        ]],
        'UC-FLX-390' => ['Prazo de atendimento por contrato, com o que estourou', 'financeiro', 'Faturado', 'O chamado nasce com o prazo do contrato', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php', 'UC-CVMAN-04'],
        ]],
        'UC-FLX-391' => ['Serviços do mês conferidos pelo cliente antes de faturar', 'financeiro', 'Faturado', 'Os serviços do mês só viram fatura depois que o cliente confere', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php', 'UC-CVMAN-06'],
        ]],
        'UC-FLX-392' => ['Preço de tabela do contrato por serviço, com vigência', 'financeiro', 'Faturado', 'O preço do contrato vale pela data em que o serviço foi feito', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/ManutencaoContratoTest.php', 'UC-CVMAN-08'],
        ]],
        'UC-FLX-393' => ['Instalador terceirizado em outra cidade, pago por serviço feito', 'entrega', 'Em campo', 'Cada serviço feito é pago uma vez só', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVTER-04'],
        ]],
        'UC-FLX-394' => ['O terceirizado abre só o serviço dele por um link, sem preço', 'entrega', 'Em campo', 'O link mostra só aquele serviço e conclui com fotos e assinatura', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVTER-03'],
        ]],
        'UC-FLX-395' => ['Documento do terceirizado vencido impede de escalar', 'entrega', 'Em campo', 'Documento vencido no dia do serviço, ou nenhum, impede de escalar', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVTER-01'],
        ]],
        'UC-FLX-396' => ['Várias equipes na mesma obra, com um responsável', 'entrega', 'Em campo', 'A obra tem um responsável só', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-08'],
        ]],
        'UC-FLX-397' => ['Diário de obra com equipe, clima, avanço e foto', 'entrega', 'Em campo', 'Um registro por dia, preso à obra', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-08'],
        ]],
        'UC-FLX-398' => ['Análise de risco e permissão de trabalho assinadas no dia', 'entrega', 'Em campo', 'Análise de risco assinada no dia libera o começo, e a de ontem não vale', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-04'],
        ]],
        'UC-FLX-399' => ['Frota: cada veículo com data, situação e fotos', 'entrega', 'Em campo', 'A frota do cliente mostra cada placa com data, situação e fotos', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-09'],
        ]],
        'UC-FLX-400' => ['Equipe de outra filial faz a instalação', 'entrega', 'Em campo', 'A instalação guarda a filial da equipe', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-08'],
        ]],
        'UC-FLX-401' => ['Custo de campo por obra: previsto e real', 'entrega', 'Em campo', 'As horas de campo e os gastos entram no custo da OS', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/EquipeDeRuaContratoTest.php', 'UC-CVRUA-02'],
        ]],
        'UC-FLX-402' => ['Quem mudou data, medida ou situação, e quando', 'entrega', 'Em campo', 'Mostra quem mudou data, medida e situação, e quando', 'grande', self::INSTALAM, '', [
            ['Modules/ComunicacaoVisual/Tests/Feature/PontosETerceirizadosContratoTest.php', 'UC-CVTER-05'],
        ]],
        'UC-FLX-403' => ['IA acha as colunas da planilha da rede e mostra antes de gravar', 'producao', 'OS criada', 'A IA acha as colunas da planilha, e o que ela inventa é descartado antes de a pessoa ver', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php', 'UC-CVIA-07'],
        ]],
        'UC-FLX-404' => ['Sugerir a sequência de lojas por região e dia', 'entrega', 'Agendado', 'Agrupa por região, com data e equipe', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-08'],
        ]],
        'UC-FLX-405' => ['Prever quando a campanha termina, pelo ritmo real', 'producao', 'qualquer etapa', 'A previsão sai do ritmo real, em dias úteis, e avisa quando passa do prazo', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/RedeDeLojasContratoTest.php', 'UC-CVRED-13'],
        ]],
        'UC-FLX-406' => ['IA confere a foto de cada loja com o padrão da campanha', 'entrega', 'Instalado', 'A foto de cada loja é conferida com o padrão da campanha, e o parecer fica na loja', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php', 'UC-CVIA-06'],
        ]],
        'UC-FLX-407' => ['IA tira do edital ou memorial a lista de placas', 'venda', 'Orçamento', 'A lista de placas sai do edital para conferir, sem criar ponto', 'grande', self::INSTALAM, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php', 'UC-CVIA-08'],
        ]],
        'UC-FLX-408' => ['Responder onde está o pedido, com o texto pronto', 'entrega', 'Agendado', 'Diz a etapa e o que falta, com a permissão de quem pergunta', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/AtencaoDoDiaContratoTest.php', 'UC-CVATE-10'],
        ]],
        'UC-FLX-409' => ['Gasto de IA por campanha e por pessoa', 'financeiro', 'qualquer etapa', 'Mostra quanto cada pessoa e cada campanha usaram', 'grande', self::GRAFICAS, 'Nasce desligado; liga em Comunicação visual › Materiais › Funções da gráfica', [
            ['Modules/ComunicacaoVisual/Tests/Feature/IaDaRuaContratoTest.php', 'UC-CVIA-10'],
        ]],
        'UC-FLX-410' => ['Cadastrar peça com grade cor × tamanho de uma vez, cada combinação com código e estoque próprios', 'compra', 'Recebido', 'Cruza os tamanhos e as cores já usados na loja e cria todas as combinações de uma vez', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/GradeCruzadaTest.php', 'UC-VLOJ-170'],
            ['tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php', 'UC-VLOJ-710'],
        ]],
        'UC-FLX-411' => ['Usar grades prontas (PP a GG, 36 a 48, infantil, único) e acrescentar tamanho depois', 'compra', 'Recebido', 'PP a GG, 36 a 48, infantil e único já vêm prontos; tamanho novo entra sem refazer a peça', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/GradeCruzadaTest.php', 'UC-VLOJ-170'],
            ['tests/Feature/Domain/Loja/GradeNaLojaTest.php', 'UC-VLOJ-70'],
        ]],
        'UC-FLX-412' => ['Marcar coleção e estação na peça e ver margem por coleção', 'compra', 'Recebido', 'Coleção e estação entram no cadastro e na edição, com sugestão das já usadas na empresa', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ColecaoDaPecaTest.php', 'UC-VLOJ-160'],
            ['tests/Feature/Domain/Loja/ColecaoDaPecaTest.php', 'UC-VLOJ-162'],
            ['tests/Feature/Domain/Loja/DesempenhoDaColecaoTest.php', 'UC-VLOJ-163'],
        ]],
        'UC-FLX-413' => ['Trazer o cadastro de milhares de peças por planilha', 'compra', 'Recebido', 'Planilha com 200 modelos e 5 tamanhos cria 1000 variações com código, preço e estoque certos', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/GradeNaLojaTest.php', 'UC-VLOJ-60'],
            ['tests/Feature/Domain/Loja/ColecaoDaPecaTest.php', 'UC-VLOJ-162'],
        ]],
        'UC-FLX-414' => ['Entrada pelo XML da nota: cria a peça nova, casa a que já existe e não entra duas vezes', 'compra', 'Recebido', 'Casa pelo código de barras, cria a peça que falta e confere estoque, custo e conta a pagar com a nota', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/EntradaXmlTest.php', 'UC-VLOJ-300'],
            ['tests/Feature/Domain/Loja/EntradaXmlTest.php', 'UC-VLOJ-301'],
            ['tests/Feature/Domain/Loja/EntradaXmlTest.php', 'UC-VLOJ-302'],
            ['tests/Feature/Domain/Loja/EntradaXmlTest.php', 'UC-VLOJ-304'],
            ['tests/Feature/Domain/Loja/EntradaXmlTest.php', 'UC-VLOJ-305'],
            ['tests/Feature/Domain/Loja/EntradaXmlTest.php', 'UC-VLOJ-306'],
            ['tests/Feature/Domain/Loja/EntradaXmlTest.php', 'UC-VLOJ-534'],
        ]],
        'UC-FLX-415' => ['XML que vem com uma linha só ("vestido, 12 un."): abrir por cor e tamanho', 'compra', 'Recebido', 'Linha única de 12 peças só entra quando a soma por cor e tamanho dá 12; nada é gravado pela metade', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/EntradaXmlTest.php', 'UC-VLOJ-303'],
        ]],
        'UC-FLX-416' => ['Preço de venda sugerido por markup sobre o custo', 'compra', 'Recebido', 'O preço é o custo mais o markup, subindo até o próximo final ,90', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/MarkupNaCompraTest.php', 'UC-VLOJ-310'],
            ['tests/Feature/Domain/Loja/MarkupNaCompraTest.php', 'UC-VLOJ-311'],
            ['tests/Feature/Domain/Loja/MarkupNaCompraTest.php', 'UC-VLOJ-312'],
            ['tests/Feature/Domain/Loja/MarkupNaCompraTest.php', 'UC-VLOJ-313'],
        ]],
        'UC-FLX-417' => ['Parcelas a pagar do fornecedor nascidas da compra (30/60/90)', 'compra', 'Recebido', '100,00 em 30/60/90 vira três contas a pagar que somam o total; plano que não fecha recusa a compra', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CompraEmParcelasTest.php', 'UC-VLOJ-145'],
            ['tests/Feature/Domain/Loja/CompraEmParcelasTest.php', 'UC-VLOJ-146'],
            ['tests/Feature/Domain/Loja/CompraEmParcelasTest.php', 'UC-VLOJ-147'],
            ['tests/Feature/Domain/Loja/CompraEmParcelasTest.php', 'UC-VLOJ-148'],
            ['tests/Feature/Domain/Loja/CompraEmParcelasTest.php', 'UC-VLOJ-149'],
        ]],
        'UC-FLX-418' => ['Mercadoria consignada pelo fornecedor: paga só o que vendeu e devolve o resto', 'compra', 'Recebido', 'Entra no estoque sem dívida; vender gera o que pagar; o acerto vira conta a pagar só do vendido', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php', 'UC-VLOJ-325'],
            ['tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php', 'UC-VLOJ-326'],
            ['tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php', 'UC-VLOJ-327'],
            ['tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php', 'UC-VLOJ-328'],
            ['tests/Feature/Domain/Loja/ConsignadoDoFornecedorTest.php', 'UC-VLOJ-329'],
            ['tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php', 'UC-VLOJ-622'],
        ]],
        'UC-FLX-419' => ['Etiqueta com código de barras, preço e tamanho, na quantidade recebida, e reimpressão após remarcar', 'compra', 'Recebido', 'Etiqueta aberta pela compra vem com uma por peça recebida de cada tamanho', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/GradeNaLojaTest.php', 'UC-VLOJ-61'],
            ['tests/Feature/Domain/Loja/GradeNaLojaTest.php', 'UC-VLOJ-62'],
            ['tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php', 'UC-VLOJ-711'],
        ]],
        'UC-FLX-420' => ['Peça sem etiqueta ou com etiqueta trocada: achar por referência e corrigir o tamanho', 'compra', 'Recebido', 'Peça sem etiqueta: a referência traz todos os tamanhos dela, e só ela', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/GradeNaLojaTest.php', 'UC-VLOJ-63'],
        ]],
        'UC-FLX-421' => ['Ver no balcão que tamanhos e cores restam', 'venda', 'Atendimento', 'A busca do caixa mostra o saldo de cada tamanho na loja da venda, não a soma nem o da outra', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/GradeNaLojaTest.php', 'UC-VLOJ-64'],
            ['tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php', 'UC-VLOJ-723'],
        ]],
        'UC-FLX-422' => ['Limite de desconto por vendedora, com liberação do gerente', 'venda', 'Atendimento', 'Passou do limite, a venda é recusada; a gerente libera só aquela venda e fica registrado', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/LimiteDeDescontoNoItemTest.php', 'UC-VLOJ-50'],
            ['tests/Feature/Domain/Loja/LimiteDeDescontoNoItemTest.php', 'UC-VLOJ-51'],
            ['tests/Feature/Domain/Loja/LimiteDeDescontoNoItemTest.php', 'UC-VLOJ-52'],
            ['tests/Feature/Domain/Loja/LiberacaoDaGerenteTest.php', 'UC-VLOJ-235'],
            ['tests/Feature/Domain/Loja/LiberacaoDaGerenteTest.php', 'UC-VLOJ-236'],
            ['tests/Feature/Domain/Loja/LimiteDeDescontoNoItemTest.php', 'UC-VLOJ-53'],
            ['tests/Feature/Domain/Loja/LimiteDeDescontoNoItemTest.php', 'UC-VLOJ-54'],
            ['tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php', 'UC-VLOJ-634'],
            ['tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php', 'UC-VLOJ-635'],
            ['tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php', 'UC-VLOJ-636'],
            ['tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php', 'UC-VLOJ-637'],
            ['tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php', 'UC-VLOJ-638'],
            ['tests/Feature/Domain/Loja/PrecoDigitadoNoLimiteTest.php', 'UC-VLOJ-639'],
            ['tests/Feature/Domain/Loja/LimiteNaTabelaENaIntegracaoTest.php', 'UC-VLOJ-779'],
            ['tests/Feature/Domain/Loja/LimiteNaTabelaENaIntegracaoTest.php', 'UC-VLOJ-780'],
        ]],
        'UC-FLX-423' => ['Vender sem estoque avisa ou bloqueia, conforme a loja', 'venda', 'Atendimento', 'A tela mostra o saldo da loja e avisa; bloqueia só na loja que não aceita vender sem estoque', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php', 'UC-VLOJ-608'],
            ['tests/Feature/Domain/Loja/CaixaPorLojaTest.php', 'UC-VLOJ-32'],
        ]],
        'UC-FLX-424' => ['Vendedora em cada venda, com comissão que volta atrás na devolução', 'financeiro', 'Fechamento do mês', 'A venda devolvida ou reembolsada sai da comissão', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ComissaoDescontaDevolucaoTest.php', 'UC-VLOJ-13'],
            ['tests/Feature/Domain/Loja/ComissaoDescontaDevolucaoTest.php', 'UC-VLOJ-14'],
        ]],
        'UC-FLX-425' => ['Cupom de presente, sem preço', 'venda', 'Atendimento', 'O cupom de presente tem a peça, o número e o código de barras, e nada de preço nem de quem comprou', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/TrocaDePresenteTest.php', 'UC-VLOJ-215'],
            ['tests/Feature/Domain/Loja/TrocaDePresenteTest.php', 'UC-VLOJ-217'],
        ]],
        'UC-FLX-426' => ['Vender quando a internet cai', 'venda', 'Atendimento', 'A venda fica guardada no computador e entra uma vez só quando a internet volta', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/VendaSemInternetTest.php', 'UC-VLOJ-368'],
            ['tests/Feature/Domain/Loja/VendaSemInternetTest.php', 'UC-VLOJ-369'],
            ['tests/Feature/Domain/Loja/VendaSemInternetTest.php', 'UC-VLOJ-370'],
            ['tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php', 'UC-VLOJ-540'],
            ['tests/Feature/Domain/Loja/VendaSemInternetTest.php', 'UC-VLOJ-371'],
            ['tests/Feature/Domain/Loja/VendaSemInternetTest.php', 'UC-VLOJ-549'],
            ['tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php', 'UC-VLOJ-713'],
            ['tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php', 'UC-VLOJ-714'],
        ]],
        'UC-FLX-427' => ['Pix e cartão confirmados no caixa antes de entregar a peça', 'venda', 'Pago', 'Sem o banco confirmar a venda não grava; confirmado, grava uma vez e o recebimento é um só', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php', 'UC-VLOJ-372'],
            ['tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php', 'UC-VLOJ-373'],
            ['tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php', 'UC-VLOJ-374'],
            ['tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php', 'UC-VLOJ-375'],
            ['tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php', 'UC-VLOJ-539'],
            ['tests/Feature/Domain/Loja/PixConfirmadoNoCaixaTest.php', 'UC-VLOJ-541'],
        ]],
        'UC-FLX-428' => ['Reservar peça com sinal', 'venda', 'Atendimento', 'Recebe o sinal, tira a peça da venda e guarda o prazo', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-350'],
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-351'],
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-352'],
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-353'],
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-354'],
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-357'],
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-542'],
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-543'],
        ]],
        'UC-FLX-429' => ['Pedido do WhatsApp ou Instagram até o fim: catálogo, reserva, pagamento, entrega', 'venda', 'Entregue', 'A mensagem do catálogo vira pedido: acha as peças pelo código e cadastra quem só existe na conversa', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-355'],
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-356'],
            ['tests/Feature/Domain/Loja/ReservasEPedidosTest.php', 'UC-VLOJ-357'],
            ['tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php', 'UC-VLOJ-538'],
        ]],
        'UC-FLX-430' => ['Compra da funcionária com desconto próprio, limite e abatimento', 'financeiro', 'Fechamento do mês', 'O desconto dela não soma com a promoção, e só a gerente define', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php', 'UC-VLOJ-363'],
            ['tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php', 'UC-VLOJ-364'],
            ['tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php', 'UC-VLOJ-365'],
            ['tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php', 'UC-VLOJ-366'],
            ['tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php', 'UC-VLOJ-367'],
            ['tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php', 'UC-VLOJ-536'],
            ['tests/Feature/Domain/Loja/CompraDaFuncionariaTest.php', 'UC-VLOJ-537'],
        ]],
        'UC-FLX-431' => ['Ajuste e bainha: ordem para a costureira, prazo, valor e aviso de pronto', 'venda', 'Entregue', 'Nasce da peça vendida, com prazo e costureira', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/AjusteEBainhaTest.php', 'UC-VLOJ-358'],
            ['tests/Feature/Domain/Loja/AjusteEBainhaTest.php', 'UC-VLOJ-359'],
            ['tests/Feature/Domain/Loja/AjusteEBainhaTest.php', 'UC-VLOJ-360'],
            ['tests/Feature/Domain/Loja/AjusteEBainhaTest.php', 'UC-VLOJ-361'],
            ['tests/Feature/Domain/Loja/AjusteEBainhaTest.php', 'UC-VLOJ-362'],
        ]],
        'UC-FLX-432' => ['Registrar a saída para provar em casa, com prazo; a peça sai do disponível', 'venda', 'Atendimento', 'A peça sai do saldo de venda, com prazo de volta', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-100'],
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-101'],
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-102'],
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-103'],
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-104'],
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-105'],
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-113'],
        ]],
        'UC-FLX-433' => ['Volta parte das peças e o que ficou vira venda', 'venda', 'Atendimento', 'Volta parte e o resto vira venda pelo preço da saída, com a comissão de quem atendeu', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-106'],
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-114'],
            ['tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php', 'UC-VLOJ-721'],
        ]],
        'UC-FLX-434' => ['Comprovante para a cliente assinar', 'venda', 'Atendimento', 'O comprovante sai em A4 e 80 mm com peças, tamanho, valores, prazo e assinatura, e escapa o que foi digitado', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-109'],
        ]],
        'UC-FLX-435' => ['Lista de vencidas e aviso', 'venda', 'Atendimento', 'Vencidas têm aba e contador, a mais antiga primeiro, e o lembrete vem pronto sem ser enviado', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-110'],
        ]],
        'UC-FLX-436' => ['Recusar devolver mais do que levou', 'venda', 'Atendimento', 'Não acerta mais do que o cliente levou', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-107'],
        ]],
        'UC-FLX-437' => ['Recusar converter a mesma condicional duas vezes', 'venda', 'Atendimento', 'Condicional já acertada não aceita segundo acerto: nem outra venda, nem estoque de volta', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/TrocaECondicionalTest.php', 'UC-VLOJ-66'],
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-108'],
        ]],
        'UC-FLX-438' => ['Impedir vender no balcão a peça que está fora', 'venda', 'Atendimento', 'A última peça que saiu em condicional não vende no balcão; quando volta, vende', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/TrocaECondicionalTest.php', 'UC-VLOJ-67'],
            ['tests/Feature/Domain/Loja/CondicionalTest.php', 'UC-VLOJ-102'],
        ]],
        'UC-FLX-439' => ['Vender em N parcelas com vencimentos e carnê', 'venda', 'Pago', '100,00 com 10,00 de entrada em 4 parcelas: quatro títulos de 22,50, um por mês', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php', 'UC-VLOJ-130'],
            ['tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php', 'UC-VLOJ-131'],
            ['tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php', 'UC-VLOJ-132'],
            ['tests/Feature/Domain/Loja/CrediarioNoBalcaoTest.php', 'UC-VLOJ-133'],
            ['tests/Feature/Domain/Loja/EditarVendaComCarneTest.php', 'UC-VLOJ-597'],
            ['tests/Feature/Domain/Loja/EditarVendaComCarneTest.php', 'UC-VLOJ-598'],
            ['tests/Feature/Domain/Loja/EditarVendaComCarneTest.php', 'UC-VLOJ-599'],
        ]],
        'UC-FLX-440' => ['Juros e multa no atraso', 'financeiro', 'Vencido', 'Receber 110 de um título de 100 vencido grava 100 no título e 10 de multa e juros', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php', 'UC-VLOJ-139'],
            ['tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php', 'UC-VLOJ-140'],
            ['tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php', 'UC-VLOJ-141'],
            ['tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php', 'UC-VLOJ-142'],
            ['tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php', 'UC-VLOJ-143'],
            ['tests/Feature/Domain/Loja/JurosEMultaNoBalcaoTest.php', 'UC-VLOJ-144'],
            ['tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php', 'UC-VLOJ-590'],
            ['tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php', 'UC-VLOJ-591'],
            ['tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php', 'UC-VLOJ-592'],
            ['tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php', 'UC-VLOJ-593'],
            ['tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php', 'UC-VLOJ-594'],
            ['tests/Feature/Domain/Loja/JurosNaFichaENaVendaTest.php', 'UC-VLOJ-595'],
            ['tests/Feature/Domain/Loja/MultaEmTodaPortaTest.php', 'UC-VLOJ-626'],
            ['tests/Feature/Domain/Loja/MultaEmTodaPortaTest.php', 'UC-VLOJ-627'],
            ['tests/Feature/Domain/Loja/MultaEmTodaPortaTest.php', 'UC-VLOJ-628'],
            ['tests/Feature/Domain/Loja/MultaEmTodaPortaTest.php', 'UC-VLOJ-629'],
            ['tests/Feature/Domain/Loja/MultaEmTodaPortaTest.php', 'UC-VLOJ-630'],
            ['tests/Feature/Domain/Loja/MudarPrazoNaoApagaMultaTest.php', 'UC-VLOJ-781'],
            ['tests/Feature/Domain/Loja/MudarPrazoNaoApagaMultaTest.php', 'UC-VLOJ-782'],
        ]],
        'UC-FLX-441' => ['Limite de crédito e bloqueio de quem está em atraso, com liberação', 'financeiro', 'Vencido', 'Limite e prazo ficam na ficha; quem está em atraso só compra a prazo com liberação', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/FichaLimiteEPrazoTest.php', 'UC-VLOJ-01'],
            ['tests/Feature/Domain/Loja/LimiteDeCreditoTest.php', 'UC-VLOJ-04'],
            ['tests/Feature/Domain/Loja/LimiteDeCreditoTest.php', 'UC-VLOJ-05'],
            ['tests/Feature/Domain/Loja/BloqueioPorAtrasoTest.php', 'UC-VLOJ-07'],
            ['tests/Feature/Domain/Loja/BloqueioPorAtrasoTest.php', 'UC-VLOJ-08'],
            ['tests/Feature/Domain/Loja/BloqueioPorAtrasoTest.php', 'UC-VLOJ-09'],
            ['tests/Feature/Domain/Loja/LimiteDeCreditoTest.php', 'UC-VLOJ-06'],
        ]],
        'UC-FLX-442' => ['Estornar recebimento lançado errado', 'financeiro', 'Vencido', 'Desfaz o recebimento com motivo: volta a receber, a venda volta a dever e nada é apagado', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php', 'UC-VLOJ-150'],
            ['tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php', 'UC-VLOJ-151'],
            ['tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php', 'UC-VLOJ-152'],
            ['tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php', 'UC-VLOJ-153'],
            ['tests/Feature/Domain/Loja/EstornoPeloComputadorTest.php', 'UC-VLOJ-241'],
            ['tests/Feature/Domain/Loja/CrediarioComGavetaEEstornoTest.php', 'UC-VLOJ-760'],
        ]],
        'UC-FLX-443' => ['Pagar parcela por Pix ou boleto com baixa automática', 'venda', 'Pago', 'A 2ª parcela é paga pelo Pix do link e a venda é atualizada, uma vez só', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/PagarParcelaPeloLinkTest.php', 'UC-VLOJ-376'],
            ['tests/Feature/Domain/Loja/PagarParcelaPeloLinkTest.php', 'UC-VLOJ-377'],
            ['tests/Feature/Domain/Loja/PagarParcelaPeloLinkTest.php', 'UC-VLOJ-378'],
        ]],
        'UC-FLX-444' => ['Renegociar a dívida', 'financeiro', 'Vencido', '120,00 + 10,00 de juros − 30,00 de entrada = 100,00 em três, com a composição guardada', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/RenegociarParcelasTest.php', 'UC-VLOJ-154'],
            ['tests/Feature/Domain/Loja/RenegociarParcelasTest.php', 'UC-VLOJ-155'],
            ['tests/Feature/Domain/Loja/RenegociarParcelasTest.php', 'UC-VLOJ-156'],
            ['tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php', 'UC-VLOJ-610'],
            ['tests/Feature/Domain/Loja/RenegociarParcelasTest.php', 'UC-VLOJ-157'],
            ['tests/Feature/Domain/Loja/RenegociarParcelasTest.php', 'UC-VLOJ-158'],
            ['tests/Feature/Domain/Loja/AcordoNoBalcaoTest.php', 'UC-VLOJ-631'],
            ['tests/Feature/Domain/Loja/AcordoNoBalcaoTest.php', 'UC-VLOJ-632'],
            ['tests/Feature/Domain/Loja/AcordoNoBalcaoTest.php', 'UC-VLOJ-633'],
        ]],
        'UC-FLX-445' => ['Quem pode comprar na ficha, com documento', 'venda', 'Pago', 'Guarda só os quatro últimos dígitos do documento de cada pessoa', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/AutorizadosNaFichaTest.php', 'UC-VLOJ-136'],
            ['tests/Feature/Domain/Loja/AutorizadosNaFichaTest.php', 'UC-VLOJ-137'],
            ['tests/Feature/Domain/Loja/AutorizadosNaFichaTest.php', 'UC-VLOJ-138'],
        ]],
        'UC-FLX-446' => ['Trocar por outro tamanho do mesmo preço', 'venda', 'Troca', 'Troca o M pelo P do mesmo preço: o vale paga a peça nova inteira e nada fica sobrando', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/TrocaECondicionalTest.php', 'UC-VLOJ-68'],
            ['tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php', 'UC-VLOJ-719'],
        ]],
        'UC-FLX-447' => ['Troca de presente ou sem cupom', 'venda', 'Troca', 'Quem trouxe o presente recebe o vale no nome dela, pelo valor pago, e a compradora não', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/TrocaDePresenteTest.php', 'UC-VLOJ-216'],
            ['tests/Feature/Domain/Loja/TrocaDePresenteTest.php', 'UC-VLOJ-218'],
            ['tests/Feature/Domain/Loja/TrocaDePresenteTest.php', 'UC-VLOJ-219'],
            ['tests/Feature/Domain/Loja/TrocaDePresenteTest.php', 'UC-VLOJ-239'],
        ]],
        'UC-FLX-448' => ['Troca vale o preço efetivamente pago (promoção, cupom, leve 3 pague 2)', 'venda', 'Troca', 'Troca de peça com desconto na linha, gravada com o preço já líquido: o crédito é o que a cliente pagou', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/TrocaECondicionalTest.php', 'UC-VLOJ-69'],
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-201'],
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-204'],
            ['tests/Feature/Domain/Loja/TrocaDePresenteTest.php', 'UC-VLOJ-239'],
        ]],
        'UC-FLX-449' => ['Ficha da cliente com tamanhos, aniversário e histórico', 'venda', 'Atendimento', 'Guarda o tamanho de blusa, calça e calçado', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/TamanhosDaClienteTest.php', 'UC-VLOJ-238'],
        ]],
        'UC-FLX-450' => ['Listar aniversariantes e clientes sumidos para chamar', 'venda', 'Atendimento', 'O aniversário da ficha e a última compra montam a lista', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/AniversarioESumidosTest.php', 'UC-VLOJ-17'],
            ['tests/Feature/Domain/Loja/AniversarioESumidosTest.php', 'UC-VLOJ-19'],
        ]],
        'UC-FLX-451' => ['Consentimento e exclusão de dados (LGPD)', 'venda', 'Atendimento', 'A resposta do cliente fica registrada, com a data e por onde veio, e tirar a permissão vale na hora', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/DadosDoClienteTest.php', 'UC-VLOJ-379'],
            ['tests/Feature/Domain/Loja/DadosDoClienteTest.php', 'UC-VLOJ-380'],
            ['tests/Feature/Domain/Loja/DadosDoClienteTest.php', 'UC-VLOJ-381'],
            ['tests/Feature/Domain/Loja/DadosDoClienteTest.php', 'UC-VLOJ-382'],
            ['tests/Feature/Domain/Loja/DadosDoClienteTest.php', 'UC-VLOJ-530'],
            ['tests/Feature/Domain/Loja/DadosDoClienteTest.php', 'UC-VLOJ-531'],
        ]],
        'UC-FLX-452' => ['Remarcação com início e fim, e volta do preço', 'venda', 'Atendimento', '25% no caixa: 80,00 sai a 60,00, e no fim o preço volta sozinho', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php', 'UC-VLOJ-40'],
            ['tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php', 'UC-VLOJ-41'],
            ['tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php', 'UC-VLOJ-42'],
            ['tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php', 'UC-VLOJ-43'],
            ['tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php', 'UC-VLOJ-44'],
            ['tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php', 'UC-VLOJ-45'],
            ['tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php', 'UC-VLOJ-46'],
            ['tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php', 'UC-VLOJ-48'],
            ['tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php', 'UC-VLOJ-715'],
        ]],
        'UC-FLX-453' => ['Leve 3 pague 2', 'venda', 'Atendimento', 'Leve 3 pague 2: a peça de 60 sai de graça, a venda fecha em 180,00 e cada linha guarda o valor pago', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-200'],
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-202'],
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-203'],
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-204'],
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-205'],
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-206'],
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-207'],
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-208'],
        ]],
        'UC-FLX-454' => ['Cupom de desconto', 'venda', 'Atendimento', 'Cupom de 10% na venda: 160,00 sai por 144,00, gasta um uso, e a devolução de uma peça credita 72,00', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CupomNaVendaTest.php', 'UC-VLOJ-209'],
            ['tests/Feature/Domain/Loja/CupomNaVendaTest.php', 'UC-VLOJ-210'],
            ['tests/Feature/Domain/Loja/CupomNaVendaTest.php', 'UC-VLOJ-211'],
            ['tests/Feature/Domain/Loja/CupomEValeDoisCaixasTest.php', 'UC-VLOJ-213'],
            ['tests/Feature/Domain/Loja/CupomNaVendaTest.php', 'UC-VLOJ-212'],
            ['tests/Feature/Domain/Loja/CupomNaVendaTest.php', 'UC-VLOJ-213'],
            ['tests/Feature/Domain/Loja/CupomNaVendaTest.php', 'UC-VLOJ-214'],
        ]],
        'UC-FLX-455' => ['Vale-presente', 'venda', 'Pago', 'O dinheiro entra no caixa sem contar como venda duas vezes; o saldo fica no vale', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ValePresenteTest.php', 'UC-VLOJ-220'],
            ['tests/Feature/Domain/Loja/ValePresenteTest.php', 'UC-VLOJ-221'],
            ['tests/Feature/Domain/Loja/ValePresenteTest.php', 'UC-VLOJ-222'],
            ['tests/Feature/Domain/Loja/CupomEValeDoisCaixasTest.php', 'UC-VLOJ-226'],
            ['tests/Feature/Domain/Loja/CupomEValeDoisCaixasTest.php', 'UC-VLOJ-604'],
            ['tests/Feature/Domain/Loja/ValePresenteTest.php', 'UC-VLOJ-223'],
            ['tests/Feature/Domain/Loja/ValePresenteTest.php', 'UC-VLOJ-224'],
            ['tests/Feature/Domain/Loja/ValePresenteTest.php', 'UC-VLOJ-225'],
            ['tests/Feature/Domain/Loja/ValePresenteTest.php', 'UC-VLOJ-600'],
            ['tests/Feature/Domain/Loja/ValePresenteTest.php', 'UC-VLOJ-604'],
        ]],
        'UC-FLX-456' => ['Contagem com leitor e ajuste da diferença', 'compra', 'Conferido', 'Só abre para quem conta ou aprova, e a diferença vira ajuste', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-116'],
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-117'],
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-120'],
        ]],
        'UC-FLX-457' => ['Perda, furto e avaria com motivo', 'compra', 'Conferido', 'Perda, furto e avaria: o motivo fica gravado e aparece no detalhe e na lista do ajuste', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/GradeNaLojaTest.php', 'UC-VLOJ-65'],
            ['tests/Feature/Domain/Loja/MotivoDoAjusteTest.php', 'UC-VLOJ-237'],
        ]],
        'UC-FLX-458' => ['Mais vendidos e encalhados por tamanho e cor', 'venda', 'Atendimento', 'Mais vendidas e encalhadas por tamanho e cor, sem o que voltou e sem chamar de encalhe o que chegou agora', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php', 'UC-VLOJ-460'],
        ]],
        'UC-FLX-459' => ['Aviso de reposição por tamanho', 'compra', 'Pedido', 'Avisa do tamanho zerado, mesmo com sobra nos outros', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/AlertaPorTamanhoTest.php', 'UC-VLOJ-34'],
            ['tests/Feature/Domain/Loja/AlertaPorTamanhoTest.php', 'UC-VLOJ-35'],
        ]],
        'UC-FLX-460' => ['Meta por vendedora com percentual atingido', 'financeiro', 'Fechamento do mês', 'Vendido líquido, % da meta, quanto falta por dia, ticket médio e peças por atendimento', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/MetasDaLojaTest.php', 'UC-VLOJ-227'],
            ['tests/Feature/Domain/Loja/MetasDaLojaTest.php', 'UC-VLOJ-228'],
            ['tests/Feature/Domain/Loja/MetasDaLojaTest.php', 'UC-VLOJ-229'],
        ]],
        'UC-FLX-461' => ['Devolver peça de uma dívida já renegociada', 'financeiro', 'Vencido', 'Devolver peça de uma dívida já renegociada: o acordo segue, a devolução abate, e no fim a cliente pagou só a peça que ficou', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php', 'UC-VLOJ-610'],
        ]],
        'UC-FLX-462' => ['Fechar o caixa do dia com vale-presente e crediário recebido', 'financeiro', 'Fechamento do dia', 'Fechar o dia: abertura, vendas, vale, crediário atrasado com multa e juros, carnê e devolução batem com a gaveta', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php', 'UC-VLOJ-611'],
            ['tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php', 'UC-VLOJ-596'],
            ['tests/Feature/Domain/Loja/ValePresenteTest.php', 'UC-VLOJ-600'],
            ['tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php', 'UC-VLOJ-716'],
            ['tests/Feature/Domain/Loja/ConsertosDoPercursoTest.php', 'UC-VLOJ-717'],
            ['tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php', 'UC-VLOJ-730'],
            ['tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php', 'UC-VLOJ-731'],
            ['tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php', 'UC-VLOJ-732'],
            ['tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php', 'UC-VLOJ-733'],
            ['tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php', 'UC-VLOJ-734'],
            ['tests/Feature/Domain/Loja/TurnoDaLojaDaVendaTest.php', 'UC-VLOJ-735'],
            ['tests/Feature/Domain/Loja/CrediarioComGavetaEEstornoTest.php', 'UC-VLOJ-761'],
            ['tests/Feature/Domain/Loja/CrediarioComGavetaEEstornoTest.php', 'UC-VLOJ-762'],
        ]],
        'UC-FLX-463' => ['Estoque por loja e consulta do tamanho nas outras lojas', 'venda', 'Atendimento', 'Quem vende na loja A vê o saldo do tamanho nas outras lojas, só com nome e quantidade', 'media', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/OutraLojaTest.php', 'UC-VLOJ-36'],
            ['tests/Feature/Domain/Loja/OutraLojaTest.php', 'UC-VLOJ-37'],
            ['tests/Feature/Domain/Loja/PassosQueTravavamTest.php', 'UC-VLOJ-750'],
            ['tests/Feature/Domain/Loja/PassosQueTravavamTest.php', 'UC-VLOJ-751'],
            ['tests/Feature/Domain/Loja/PassosQueTravavamTest.php', 'UC-VLOJ-752'],
        ]],
        'UC-FLX-464' => ['Transferência entre lojas com envio, trânsito e recebimento', 'compra', 'Em trânsito', 'Em trânsito baixa a origem na hora; receber só soma no destino', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/TransferenciaEmTransitoTest.php', 'UC-VLOJ-26'],
            ['tests/Feature/Domain/Loja/TransferenciaEmTransitoTest.php', 'UC-VLOJ-27'],
            ['tests/Feature/Domain/Loja/TransferenciaEmTransitoTest.php', 'UC-VLOJ-28'],
            ['tests/Feature/Domain/Loja/TransferenciaEmTransitoTest.php', 'UC-VLOJ-29'],
            ['tests/Feature/Domain/Loja/ValoresDoPercursoTest.php', 'UC-VLOJ-744'],
        ]],
        'UC-FLX-465' => ['Transferência que chega com falta', 'compra', 'Em trânsito', 'Conta peça por peça: entra o que chegou, e a falta fica fora das duas lojas até a decisão', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ReceberConferindoTest.php', 'UC-VLOJ-400'],
            ['tests/Feature/Domain/Loja/ReceberConferindoTest.php', 'UC-VLOJ-401'],
            ['tests/Feature/Domain/Loja/ReceberConferindoTest.php', 'UC-VLOJ-402'],
            ['tests/Feature/Domain/Loja/ReceberConferindoTest.php', 'UC-VLOJ-403'],
        ]],
        'UC-FLX-466' => ['Vender ou reservar peça que está em outra loja, com retirada ou entrega', 'venda', 'Atendimento', 'Vende na A a peça da B: a venda é da A, o saldo sai da B, e a B separa e entrega', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php', 'UC-VLOJ-408'],
            ['tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php', 'UC-VLOJ-409'],
            ['tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php', 'UC-VLOJ-410'],
            ['tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php', 'UC-VLOJ-411'],
            ['tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php', 'UC-VLOJ-412'],
            ['tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php', 'UC-VLOJ-413'],
            ['tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php', 'UC-VLOJ-532'],
            ['tests/Feature/Domain/Loja/PecaDeOutraLojaTest.php', 'UC-VLOJ-533'],
        ]],
        'UC-FLX-467' => ['Trocar em uma loja o que comprou em outra', 'venda', 'Troca', 'Comprou na loja A, devolve na loja B e leva outra peça em B com o vale', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/OutraLojaTest.php', 'UC-VLOJ-38'],
            ['tests/Feature/Domain/Loja/TrocaDeOutraLojaTest.php', 'UC-VLOJ-405'],
            ['tests/Feature/Domain/Loja/TrocaDeOutraLojaTest.php', 'UC-VLOJ-406'],
            ['tests/Feature/Domain/Loja/TrocaDeOutraLojaTest.php', 'UC-VLOJ-407'],
            ['tests/Feature/Domain/Loja/PassosQueTravavamTest.php', 'UC-VLOJ-753'],
        ]],
        'UC-FLX-468' => ['Preço por loja ou tabela (varejo, atacado)', 'venda', 'Atendimento', 'Cada loja vende pela tabela dela, e a pessoa só vê a que pode usar', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/TabelaPorLojaTest.php', 'UC-VLOJ-55'],
            ['tests/js/sells-tabela-por-loja.test.ts', 'UC-VLOJ-56'],
            ['tests/Feature/Domain/Loja/TabelaPorLojaTest.php', 'UC-VLOJ-57'],
        ]],
        'UC-FLX-469' => ['Cliente, limite e crediário únicos na rede, recebendo em qualquer loja', 'venda', 'Pago', 'O dinheiro entra no caixa da loja que recebeu, e o limite é um só', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/FecharODiaDaLojaTest.php', 'UC-VLOJ-609'],
        ]],
        'UC-FLX-470' => ['Fechamento do dia de todas as lojas, com pendências', 'financeiro', 'Fechamento do dia', 'Fechamento por loja: vendas do dia e turnos abertos, com a soma igual ao total da tela', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CaixaPorLojaTest.php', 'UC-VLOJ-33'],
            ['tests/Feature/Domain/Loja/FechamentoDaRedeTest.php', 'UC-VLOJ-420'],
            ['tests/Feature/Domain/Loja/FechamentoDaRedeTest.php', 'UC-VLOJ-421'],
            ['tests/Feature/Domain/Loja/FechamentoDaRedeTest.php', 'UC-VLOJ-422'],
            ['tests/Feature/Domain/Loja/ValoresDoPercursoTest.php', 'UC-VLOJ-742'],
        ]],
        'UC-FLX-471' => ['Pedido de atacado por grade e preço por quantidade', 'venda', 'Atendimento', '12 peças digitadas na grade saem pelo preço da faixa, e o estoque baixa por tamanho e cor', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/PedidoPorGradeTest.php', 'UC-VLOJ-500'],
            ['tests/Feature/Domain/Loja/PedidoPorGradeTest.php', 'UC-VLOJ-501'],
            ['tests/Feature/Domain/Loja/PedidoPorGradeTest.php', 'UC-VLOJ-502'],
            ['tests/Feature/Domain/Loja/PedidoPorGradeTest.php', 'UC-VLOJ-503'],
            ['tests/Feature/Domain/Loja/PedidoPorGradeTest.php', 'UC-VLOJ-504'],
            ['tests/Feature/Domain/Loja/PedidoPorGradeTest.php', 'UC-VLOJ-505'],
        ]],
        'UC-FLX-472' => ['Compra por pack (caixa 1P-2M-2G-1GG) que abre em peças', 'compra', 'Recebido', 'A caixa fechada abre em peças por tamanho na entrada', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/PackNaCompraTest.php', 'UC-VLOJ-315'],
            ['tests/Feature/Domain/Loja/PackNaCompraTest.php', 'UC-VLOJ-316'],
            ['tests/Feature/Domain/Loja/PackNaCompraTest.php', 'UC-VLOJ-317'],
        ]],
        'UC-FLX-473' => ['Curva de tamanho sugerida na compra, por loja', 'compra', 'Pedido', 'A curva de compra pode ser de uma loja só; sem escolher, segue somando as que a pessoa vê', 'media', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/GradeNaLojaTest.php', 'UC-VLOJ-73'],
            ['tests/Feature/Domain/Loja/DistribuirCompraTest.php', 'UC-VLOJ-330'],
        ]],
        'UC-FLX-474' => ['Recebimento diferente do pedido', 'compra', 'Recebido', '5 P + 5 M pedidos e 7 P + 3 M recebidos: parcial, faltam 2 M; com os 2 M, concluído', 'media', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/PedidoDeCompraLinhaALinhaTest.php', 'UC-VLOJ-30'],
            ['tests/Feature/Domain/Loja/PedidoDeCompraLinhaALinhaTest.php', 'UC-VLOJ-31'],
        ]],
        'UC-FLX-475' => ['Alçada na compra', 'compra', 'Recebido', 'Define os limites pela tela, e o pedido acima deles só é recebido depois que o gerente aprova', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/AlcadaDaCompraTest.php', 'UC-VLOJ-320'],
            ['tests/Feature/Domain/Loja/AlcadaDaCompraTest.php', 'UC-VLOJ-321'],
            ['tests/Feature/Domain/Loja/AlcadaDaCompraTest.php', 'UC-VLOJ-322'],
        ]],
        'UC-FLX-476' => ['Giro (vendido sobre recebido) por coleção e loja', 'financeiro', 'Fechamento do mês', 'Recebido, vendido, saldo, giro, receita e margem por coleção, loja, tamanho e cor, conferidos por dois caminhos', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/DesempenhoDaColecaoTest.php', 'UC-VLOJ-163'],
        ]],
        'UC-FLX-477' => ['Sugestão de remanejar sobras entre lojas', 'compra', 'Em trânsito', 'Sugere mandar da loja com sobra para a que vende e está zerada, e gera a transferência pendente', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/RemanejamentoTest.php', 'UC-VLOJ-166'],
            ['tests/Feature/Domain/Loja/RemanejamentoTest.php', 'UC-VLOJ-167'],
        ]],
        'UC-FLX-478' => ['Reposição automática por mínimo e máximo', 'compra', 'Pedido', 'Define por loja e tamanho, e monta a transferência ou a compra', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/MinimoEMaximoTest.php', 'UC-VLOJ-175'],
            ['tests/Feature/Domain/Loja/MinimoEMaximoTest.php', 'UC-VLOJ-176'],
            ['tests/Feature/Domain/Loja/MinimoEMaximoTest.php', 'UC-VLOJ-177'],
            ['tests/Feature/Domain/Loja/MinimoEMaximoTest.php', 'UC-VLOJ-178'],
        ]],
        'UC-FLX-479' => ['Contagem por setor sem fechar a loja, com conferência e aprovação', 'compra', 'Conferido', 'Conta uma categoria, marca ou coleção por vez; peça de fora é recusada na leitura', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-118'],
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-119'],
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-121'],
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-122'],
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-123'],
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-124'],
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-125'],
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-128'],
        ]],
        'UC-FLX-480' => ['Recolher a coleção no fim da estação', 'compra', 'Em trânsito', 'Recolher a coleção gera uma transferência pendente por loja com todo o saldo livre, e nada fora da coleção', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/RemanejamentoTest.php', 'UC-VLOJ-168'],
            ['tests/js/loja-colecao.test.tsx', 'UC-VLOJ-168'],
        ]],
        'UC-FLX-481' => ['Regra de promoções: prioridade, não acumular, por loja', 'venda', 'Atendimento', 'Vale a de maior prioridade, sem acumular, na loja e no período dela', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/RegraDePromocoesTest.php', 'UC-VLOJ-469'],
            ['tests/Feature/Domain/Loja/PromocaoNoCaixaTest.php', 'UC-VLOJ-43'],
            ['tests/Feature/Domain/Loja/LevePagueTest.php', 'UC-VLOJ-205'],
        ]],
        'UC-FLX-482' => ['Fidelidade: acumula, resgata, vence, estorna', 'venda', 'Atendimento', 'O ponto vencido sai uma vez só e o saldo nunca fica negativo', 'media', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/PontosDeFidelidadeTest.php', 'UC-VLOJ-15'],
            ['tests/Feature/Domain/Loja/PontosDeFidelidadeTest.php', 'UC-VLOJ-16'],
        ]],
        'UC-FLX-483' => ['Permissão por função e por loja', 'venda', 'Atendimento', 'Quem só tem uma loja não grava venda, compra, transferência nem ajuste na outra', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/GravarSoNaPropriaLojaTest.php', 'UC-VLOJ-20'],
            ['tests/Feature/Domain/Loja/GravarSoNaPropriaLojaTest.php', 'UC-VLOJ-21'],
            ['tests/Feature/Domain/Loja/GravarSoNaPropriaLojaTest.php', 'UC-VLOJ-22'],
            ['tests/Feature/Domain/Loja/CaixaPorLojaTest.php', 'UC-VLOJ-32'],
            ['tests/Feature/Domain/Loja/GravarSoNaPropriaLojaTest.php', 'UC-VLOJ-23'],
            ['tests/Feature/Domain/Loja/GravarSoNaPropriaLojaTest.php', 'UC-VLOJ-24'],
            ['tests/Feature/Domain/Loja/PagamentoDeOutraLojaTest.php', 'UC-VLOJ-640'],
            ['tests/Feature/Domain/Loja/PagamentoDeOutraLojaTest.php', 'UC-VLOJ-641'],
            ['tests/Feature/Domain/Loja/OutrasPortasDaLojaTest.php', 'UC-VLOJ-776'],
            ['tests/Feature/Domain/Loja/OutrasPortasDaLojaTest.php', 'UC-VLOJ-777'],
            ['tests/Feature/Domain/Loja/OutrasPortasDaLojaTest.php', 'UC-VLOJ-778'],
        ]],
        'UC-FLX-484' => ['Meta por loja e comissão por faixa de meta', 'financeiro', 'Fechamento do mês', 'Comissão pela faixa, e a folha paga o mesmo que o painel mostra', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/MetasDaLojaTest.php', 'UC-VLOJ-229'],
            ['tests/Feature/Domain/Loja/MetasDaLojaTest.php', 'UC-VLOJ-230'],
            ['tests/Feature/Domain/Loja/ValoresDoPercursoTest.php', 'UC-VLOJ-740'],
        ]],
        'UC-FLX-485' => ['Lista da vez com motivo de não venda', 'venda', 'Atendimento', 'A fila anda: atende a primeira, quem termina vai para o fim, pausa sai da vez e volta por último', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ListaDaVezTest.php', 'UC-VLOJ-231'],
            ['tests/Feature/Domain/Loja/ListaDaVezTest.php', 'UC-VLOJ-232'],
            ['tests/Feature/Domain/Loja/ListaDaVezTest.php', 'UC-VLOJ-233'],
            ['tests/Feature/Domain/Loja/ListaDaVezTest.php', 'UC-VLOJ-234'],
            ['tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php', 'UC-VLOJ-625'],
        ]],
        'UC-FLX-486' => ['Comissão em venda cruzada (link da vendedora, venda dividida, outra loja)', 'financeiro', 'Fechamento do mês', 'A venda dividida paga a cada uma a sua parte, no relatório, no app e nas metas', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/VendaDivididaTest.php', 'UC-VLOJ-425'],
            ['tests/Feature/Domain/Loja/VendaDivididaTest.php', 'UC-VLOJ-426'],
            ['tests/Feature/Domain/Loja/VendaDivididaTest.php', 'UC-VLOJ-427'],
            ['tests/Feature/Domain/Loja/LinkDaVendedoraTest.php', 'UC-VLOJ-560'],
            ['tests/Feature/Domain/Loja/LinkDaVendedoraTest.php', 'UC-VLOJ-561'],
            ['tests/Feature/Domain/Loja/VendaDivididaTest.php', 'UC-VLOJ-428'],
        ]],
        'UC-FLX-487' => ['Auditoria e alerta de desconto, cancelamento e devolução fora do padrão', 'financeiro', 'Fechamento do dia', 'Avisa quem passou do dobro da rede em desconto, cancelamento ou devolução, por vendedora e por loja', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ForaDoPadraoTest.php', 'UC-VLOJ-430'],
            ['tests/Feature/Domain/Loja/ForaDoPadraoTest.php', 'UC-VLOJ-431'],
            ['tests/Feature/Domain/Loja/ForaDoPadraoTest.php', 'UC-VLOJ-432'],
            ['tests/Feature/Domain/Loja/ValoresDoPercursoTest.php', 'UC-VLOJ-741'],
        ]],
        'UC-FLX-488' => ['Loja virtual e marketplace com estoque único', 'venda', 'Atendimento', 'A loja virtual recebe cada tamanho com a conta nova, num lote só', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/SaldoDoCanalTest.php', 'UC-VLOJ-436'],
            ['tests/Feature/Domain/Loja/SaldoDoCanalTest.php', 'UC-VLOJ-437'],
            ['tests/Feature/Domain/Loja/SaldoDoCanalTest.php', 'UC-VLOJ-438'],
            ['tests/Feature/Domain/Loja/SaldoDoCanalTest.php', 'UC-VLOJ-439'],
            ['tests/Feature/Domain/Loja/SaldoDoCanalTest.php', 'UC-VLOJ-547'],
        ]],
        'UC-FLX-489' => ['Última peça disputada por dois caixas ou canais', 'venda', 'Atendimento', 'Dois caixas vendem a última peça ao mesmo tempo: a segunda venda é recusada', 'media', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/UltimaPecaDoisCaixasTest.php', 'UC-VLOJ-25'],
        ]],
        'UC-FLX-490' => ['Comprar no site e retirar na loja', 'venda', 'Entregue', 'A loja separa e entrega sem baixar o estoque duas vezes', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php', 'UC-VLOJ-418'],
            ['tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php', 'UC-VLOJ-419'],
        ]],
        'UC-FLX-491' => ['Devolver ou trocar na loja, ou de volta pelo correio, o que comprou no site', 'venda', 'Troca', 'Compra do site devolvida na loja volta ao estoque da loja que atendeu', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/TrocaECondicionalTest.php', 'UC-VLOJ-72'],
            ['tests/Feature/Domain/Loja/DevolucaoPeloCorreioTest.php', 'UC-VLOJ-440'],
            ['tests/Feature/Domain/Loja/DevolucaoPeloCorreioTest.php', 'UC-VLOJ-441'],
            ['tests/Feature/Domain/Loja/DevolucaoPeloCorreioTest.php', 'UC-VLOJ-442'],
            ['tests/Feature/Domain/Loja/DevolucaoPeloCorreioTest.php', 'UC-VLOJ-443'],
        ]],
        'UC-FLX-492' => ['Conferir repasse do marketplace (comissão, frete, não pago)', 'financeiro', 'Fechamento do dia', 'Lê o extrato pelas colunas que a pessoa aponta, guarda a escolha e não repete a mesma linha', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/RepasseDoMarketplaceTest.php', 'UC-VLOJ-562'],
            ['tests/Feature/Domain/Loja/RepasseDoMarketplaceTest.php', 'UC-VLOJ-563'],
            ['tests/Feature/Domain/Loja/RepasseDoMarketplaceTest.php', 'UC-VLOJ-564'],
            ['tests/Feature/Domain/Loja/RepasseDoMarketplaceTest.php', 'UC-VLOJ-565'],
        ]],
        'UC-FLX-493' => ['Foto por cor', 'compra', 'Recebido', 'A foto de cada cor grava na cor certa e volta no detalhe do produto', 'media', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/GradeNaLojaTest.php', 'UC-VLOJ-71'],
            ['tests/Feature/Domain/Loja/GradeCruzadaTest.php', 'UC-VLOJ-171'],
        ]],
        'UC-FLX-494' => ['Distribuir a compra por loja e grade a partir do centro', 'compra', 'Recebido', 'Sugere pela venda de cada loja e pelo mínimo, só com o que a compra trouxe', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/DistribuirCompraTest.php', 'UC-VLOJ-330'],
            ['tests/Feature/Domain/Loja/DistribuirCompraTest.php', 'UC-VLOJ-331'],
            ['tests/Feature/Domain/Loja/DistribuirCompraTest.php', 'UC-VLOJ-332'],
            ['tests/Feature/Domain/Loja/DistribuirCompraTest.php', 'UC-VLOJ-333'],
        ]],
        'UC-FLX-495' => ['Conferir qualidade no recebimento, com amostra e lote reprovado', 'compra', 'Recebido', 'A amostra diz quantas olhar; lote reprovado sai inteiro do estoque e só os defeitos saem quando o lote passa', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/QualidadeNoRecebimentoTest.php', 'UC-VLOJ-335'],
            ['tests/Feature/Domain/Loja/QualidadeNoRecebimentoTest.php', 'UC-VLOJ-336'],
            ['tests/Feature/Domain/Loja/QualidadeNoRecebimentoTest.php', 'UC-VLOJ-337'],
            ['tests/Feature/Domain/Loja/QualidadeNoRecebimentoTest.php', 'UC-VLOJ-338'],
        ]],
        'UC-FLX-496' => ['Tamanho que está no depósito da loja e não no salão', 'venda', 'Atendimento', 'Lista o que falta no salão e tem no depósito; levar e vender atualizam a conta sozinhos, sem mexer no estoque', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ReposicaoDoSalaoTest.php', 'UC-VLOJ-445'],
            ['tests/Feature/Domain/Loja/ReposicaoDoSalaoTest.php', 'UC-VLOJ-446'],
            ['tests/Feature/Domain/Loja/ReposicaoDoSalaoTest.php', 'UC-VLOJ-447'],
            ['tests/Feature/Domain/Loja/ValoresDoPercursoTest.php', 'UC-VLOJ-743'],
        ]],
        'UC-FLX-497' => ['Sortimento por grupo de lojas', 'venda', 'Atendimento', 'Cada loja fica num grupo só', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/GruposEComparacaoTest.php', 'UC-VLOJ-478'],
            ['tests/Feature/Domain/Loja/GruposEComparacaoTest.php', 'UC-VLOJ-479'],
        ]],
        'UC-FLX-498' => ['Orçamento de compra por coleção (open-to-buy)', 'compra', 'Pedido', 'Quanto ainda pode comprar = verba menos o recebido menos o comprometido, sem contar o pedido duas vezes', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php', 'UC-VLOJ-474'],
        ]],
        'UC-FLX-499' => ['Previsão de demanda', 'compra', 'Pedido', 'A previsão usa só os dias em que havia peça, e desconta o saldo e o que já vem', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php', 'UC-VLOJ-475'],
            ['tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php', 'UC-VLOJ-476'],
            ['tests/Feature/Domain/Loja/ValoresDoPercursoTest.php', 'UC-VLOJ-738'],
            ['tests/Feature/Domain/Loja/ValoresDoPercursoTest.php', 'UC-VLOJ-739'],
        ]],
        'UC-FLX-500' => ['Remarcação programada pelo giro', 'venda', 'Atendimento', 'Sugere só a peça parada, pela faixa de desconto que ela alcança', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/RemarcacaoProgramadaTest.php', 'UC-VLOJ-470'],
            ['tests/Feature/Domain/Loja/RemarcacaoProgramadaTest.php', 'UC-VLOJ-471'],
            ['tests/Feature/Domain/Loja/RemarcacaoProgramadaTest.php', 'UC-VLOJ-472'],
            ['tests/Feature/Domain/Loja/RemarcacaoProgramadaTest.php', 'UC-VLOJ-473'],
        ]],
        'UC-FLX-501' => ['Enviar da loja o pedido do site, escolhendo a melhor loja', 'venda', 'Entregue', 'Sugere a loja que tem a peça e mais saldo; a escolhida guarda, separa e só baixa na entrega', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php', 'UC-VLOJ-415'],
            ['tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php', 'UC-VLOJ-416'],
            ['tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php', 'UC-VLOJ-417'],
            ['tests/Feature/Domain/Loja/PedidoDoSiteNaLojaTest.php', 'UC-VLOJ-419'],
        ]],
        'UC-FLX-502' => ['Estoque de segurança por canal', 'venda', 'Atendimento', 'O canal vê o saldo menos as guardadas e as reservadas; a reserva do próprio pedido do site não desconta', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/SaldoDoCanalTest.php', 'UC-VLOJ-435'],
            ['tests/Feature/Domain/Loja/SaldoDoCanalTest.php', 'UC-VLOJ-436'],
        ]],
        'UC-FLX-503' => ['Inventário por RFID', 'compra', 'Conferido', 'Cada etiqueta conta uma vez, mesmo em leituras repetidas, e as desconhecidas aparecem para ligar', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/InventarioPorRfidTest.php', 'UC-VLOJ-566'],
            ['tests/Feature/Domain/Loja/InventarioPorRfidTest.php', 'UC-VLOJ-567'],
            ['tests/Feature/Domain/Loja/InventarioPorRfidTest.php', 'UC-VLOJ-568'],
        ]],
        'UC-FLX-504' => ['Contagem rotativa por curva ABC', 'compra', 'Conferido', 'A lista do dia segue a curva ABC, começa pela mais atrasada e volta quando o prazo da classe vence', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ContagemRotativaTest.php', 'UC-VLOJ-468'],
            ['tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php', 'UC-VLOJ-126'],
        ]],
        'UC-FLX-505' => ['Comparar lojas na mesma base', 'financeiro', 'Fechamento do mês', 'O crescimento da rede só conta loja que já vendia no ano passado', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/GruposEComparacaoTest.php', 'UC-VLOJ-481'],
            ['tests/Feature/Domain/Loja/GruposEComparacaoTest.php', 'UC-VLOJ-482'],
        ]],
        'UC-FLX-506' => ['Segmentos e campanhas', 'venda', 'Atendimento', 'O segmento por tempo, valor, tamanho, categoria e coleção traz só quem atende a tudo', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CampanhasDaLojaTest.php', 'UC-VLOJ-520'],
            ['tests/Feature/Domain/Loja/CampanhasDaLojaTest.php', 'UC-VLOJ-521'],
            ['tests/Feature/Domain/Loja/CampanhasDaLojaTest.php', 'UC-VLOJ-522'],
            ['tests/Feature/Domain/Loja/CampanhasDaLojaTest.php', 'UC-VLOJ-525'],
            ['tests/Feature/Domain/Loja/CampanhasDaLojaTest.php', 'UC-VLOJ-526'],
        ]],
        'UC-FLX-507' => ['Fidelidade por nível', 'venda', 'Atendimento', 'O nível multiplica os pontos da venda, e a compra que faz subir conta na próxima', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/FidelidadePorNivelTest.php', 'UC-VLOJ-510'],
            ['tests/Feature/Domain/Loja/FidelidadePorNivelTest.php', 'UC-VLOJ-511'],
            ['tests/Feature/Domain/Loja/FidelidadePorNivelTest.php', 'UC-VLOJ-512'],
            ['tests/Feature/Domain/Loja/FidelidadePorNivelTest.php', 'UC-VLOJ-513'],
            ['tests/Feature/Domain/Loja/FidelidadePorNivelTest.php', 'UC-VLOJ-514'],
        ]],
        'UC-FLX-508' => ['Contagem de pessoas e conversão por hora', 'venda', 'Atendimento', 'Digita as entradas por hora e vê a conversão de cada hora; venda sem contagem e pedido do site ficam fora', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/EntradasNaLojaTest.php', 'UC-VLOJ-569'],
            ['tests/Feature/Domain/Loja/EntradasNaLojaTest.php', 'UC-VLOJ-570'],
            ['tests/Feature/Domain/Loja/EntradasNaLojaTest.php', 'UC-VLOJ-571'],
        ]],
        'UC-FLX-509' => ['Confecção própria: ficha técnica, corte e facção', 'venda', 'Atendimento', 'Ficha por tamanho, ordem na facção sem mexer no estoque, e o retorno com perda dá entrada no que voltou, com o custo certo', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ConfeccaoPropriaTest.php', 'UC-VLOJ-340'],
            ['tests/Feature/Domain/Loja/ConfeccaoPropriaTest.php', 'UC-VLOJ-341'],
            ['tests/Feature/Domain/Loja/FaccaoTest.php', 'UC-VLOJ-572'],
            ['tests/Feature/Domain/Loja/FaccaoTest.php', 'UC-VLOJ-573'],
            ['tests/Feature/Domain/Loja/FaccaoTest.php', 'UC-VLOJ-574'],
            ['tests/Feature/Domain/Loja/FaccaoTest.php', 'UC-VLOJ-575'],
            ['tests/Feature/Domain/Loja/FaccaoTest.php', 'UC-VLOJ-576'],
            ['tests/Feature/Domain/Loja/PassosQueTravavamTest.php', 'UC-VLOJ-755'],
            ['tests/Feature/Domain/Loja/PassosQueTravavamTest.php', 'UC-VLOJ-756'],
        ]],
        'UC-FLX-510' => ['Descrição da peça e legenda de post prontas a partir da foto e do cadastro; a pessoa revisa antes de usar', 'venda', 'Atendimento', 'Escreve descrição e legenda da peça e só grava a descrição que a pessoa aprovou, sem HTML dela', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/IaDaLojaTest.php', 'UC-VLOJ-456'],
        ]],
        'UC-FLX-511' => ['Cadastrar a peça nova a partir da foto: nome, categoria e descrição sugeridos; preço e grade a pessoa preenche', 'compra', 'Recebido', 'Sugere a peça nova pela foto, só com categoria que a empresa tem', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/IaDaLojaTest.php', 'UC-VLOJ-457'],
        ]],
        'UC-FLX-512' => ['Foto da nota ou do pedido do fornecedor vira rascunho de compra, com tamanho e quantidade casados com o cadastro, para conferir', 'compra', 'Recebido', 'Lê a nota do fornecedor, casa o que tem certeza e grava a compra pendente sem mexer no estoque', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/IaDaLojaTest.php', 'UC-VLOJ-458'],
            ['tests/Feature/Domain/Loja/IaDaLojaTest.php', 'UC-VLOJ-535'],
        ]],
        'UC-FLX-513' => ['Resposta sugerida para a cliente que pergunta tamanho ou se tem a peça; a pessoa lê, ajusta e manda', 'venda', 'Atendimento', 'Sugere a resposta com o que tem e o que acabou, sem mandar dado pessoal; no limite a IA não é chamada', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/IaDaLojaTest.php', 'UC-VLOJ-459'],
        ]],
        'UC-FLX-514' => ['Perguntar em português sobre a loja ("o que mais vendeu no fim de semana?") e receber a resposta', 'venda', 'Atendimento', '"o que mais vendeu no fim de semana, por tamanho" responde com a venda e o estoque de verdade, só das lojas da pessoa', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Loja/PerguntarSobreALojaTest.php', 'UC-VLOJ-577'],
            ['tests/Feature/Domain/Loja/PerguntarSobreALojaTest.php', 'UC-VLOJ-578'],
        ]],
        'UC-FLX-515' => ['Resumo do dia ou da semana da loja, montado sozinho, com o que pede atenção', 'financeiro', 'Fechamento do dia', 'O resumo do dia é o vendido menos o devolvido, contra o mesmo dia da semana passada', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php', 'UC-VLOJ-462'],
        ]],
        'UC-FLX-516' => ['Aviso interno automático de tamanho acabando ou zerado, com o pedido de reposição já montado para aprovar', 'compra', 'Pedido', 'Avisa o tamanho que vende e acabou, com a reposição que desconta o que já foi pedido', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php', 'UC-VLOJ-463'],
            ['tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php', 'UC-VLOJ-464'],
            ['tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php', 'UC-VLOJ-465'],
        ]],
        'UC-FLX-517' => ['Arrumar a foto da peça: tirar o fundo, recortar e clarear', 'venda', 'Atendimento', 'A foto aprovada vira a do cadastro, a original fica guardada e volta quando a pessoa quer', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/FotoDaPecaTest.php', 'UC-VLOJ-579'],
            ['tests/Feature/Domain/Loja/FotoDaPecaTest.php', 'UC-VLOJ-580'],
            ['tests/Feature/Domain/Loja/FotoDaPecaTest.php', 'UC-VLOJ-581'],
        ]],
        'UC-FLX-518' => ['Peça que combina: sugerir no atendimento o que costuma sair junto e tem saldo', 'venda', 'Atendimento', 'Mostra o que sai junto em 2 vendas ou mais e tem saldo; sem histórico, a mesma coleção de outra categoria', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/AjudaNoAtendimentoTest.php', 'UC-VLOJ-466'],
        ]],
        'UC-FLX-519' => ['Lista do dia de clientes a chamar, com o motivo e o texto pronto; a pessoa manda', 'venda', 'Atendimento', 'A lista do dia traz o motivo e o texto: aniversário, peça nova do tamanho, crédito e quem sumiu', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/CampanhasDaLojaTest.php', 'UC-VLOJ-523'],
            ['tests/Feature/Domain/Loja/CampanhasDaLojaTest.php', 'UC-VLOJ-524'],
        ]],
        'UC-FLX-520' => ['Sugerir o tamanho da cliente pelo que ela já comprou e não devolveu', 'venda', 'Atendimento', 'Diz o tamanho pelo que a cliente levou e não devolveu na mesma categoria; sem compra, o da ficha', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/AjudaNoAtendimentoTest.php', 'UC-VLOJ-467'],
        ]],
        'UC-FLX-521' => ['Prever peça nova a partir de uma peça parecida que já vendeu', 'compra', 'Pedido', 'Peça nova pela parecida: o que ela vendeu nos primeiros dias, por tamanho e loja, com o ajuste da compradora', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php', 'UC-VLOJ-477'],
        ]],
        'UC-FLX-522' => ['Apontar a peça que veste diferente do tamanho, pelas trocas de tamanho', 'venda', 'Troca', 'Aponta a peça que as clientes trocam pelo tamanho de cima, e ignora troca de cor e cliente do balcão', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php', 'UC-VLOJ-461'],
        ]],
        'UC-FLX-523' => ['Agrupar sozinho as lojas que vendem parecido, para compra e sortimento', 'venda', 'Atendimento', 'Sugere juntar as lojas que vendem a mesma mistura, mesmo de tamanhos diferentes', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/GruposEComparacaoTest.php', 'UC-VLOJ-480'],
        ]],
        'UC-FLX-524' => ['Subir o certificado A1, com senha guardada em cofre e aviso antes de vencer', 'financeiro', 'NF-e · Validar', 'Guarda o certificado criptografado e avisa quando o vencimento chega perto', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/ConfigControllerTest.php', 'UC-FCFG-01'],
            ['Modules/NfeBrasil/Tests/Feature/UploadCertificadoRequestTest.php', 'UC-FCFG-19'],
        ]],
        'UC-FLX-525' => ['Trocar de homologação para produção só com confirmação digitada e motivo', 'financeiro', 'NF-e · Validar', 'Sem a confirmação digitada e o motivo, o ambiente não muda', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/TrocaAmbienteCerimoniaTest.php', 'UC-FCFG-07'],
        ]],
        'UC-FLX-526' => ['Cadastrar série e próximo número e conferir na tela', 'financeiro', 'NF-e · Validar', 'Cada empresa tem a sua série e o seu próximo número, e a tela mostra os dois', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/ConfigControllerTest.php', 'UC-FCFG-18'],
            ['Modules/Fiscal/Tests/Feature/ConfigControllerTest.php', 'UC-FCFG-15'],
        ]],
        'UC-FLX-527' => ['Escolher um modelo de tributação pronto pelo regime, estado e atividade', 'financeiro', 'NF-e · Validar', 'Sugere o modelo pelo regime, pelo estado e pela atividade e grava sem apagar as regras já feitas', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/TributacaoTemplateSugestaoTest.php', 'UC-NFTR-15'],
            ['Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php', 'UC-NFTR-03'],
        ]],
        'UC-FLX-528' => ['Ver antes de emitir o que vai virar recusa: NCM, CFOP e CST faltando', 'financeiro', 'NF-e · Validar', 'Lista o que falta em cada produto; o aviso some quando o cadastro é corrigido', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/SaudeFiscalTest.php', 'UC-NFTR-24'],
            ['Modules/NfeBrasil/Tests/Feature/SaudeFiscalTest.php', 'UC-NFTR-25'],
        ]],
        'UC-FLX-529' => ['Código de barras e CEST do produto vão para a nota', 'financeiro', 'NF-e · Validar', 'O XML leva o código de barras e o CEST gravados no produto', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeCestGtinNoXmlTest.php', 'UC-FNFE-61'],
            ['Modules/NfeBrasil/Tests/Feature/NfeCestGtinNoXmlTest.php', 'UC-FNFE-62'],
        ]],
        'UC-FLX-530' => ['Cadastrar o CSC da empresa para a NFC-e', 'financeiro', 'NF-e · Validar', 'O código da empresa vai na montagem do QR Code da NFC-e', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfceCscConfigTest.php', 'UC-FNFE-53'],
        ]],
        'UC-FLX-531' => ['Importar as regras de imposto por planilha, com conferência antes de gravar', 'financeiro', 'NF-e · Validar', 'Mostra o que vai entrar e só grava depois de aplicar; importar de novo não duplica', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/TributacaoGatesContratoTest.php', 'UC-NFIM-01'],
            ['Modules/NfeBrasil/Tests/Feature/ImportRegrasCsvReimportTest.php', 'UC-NFIM-08'],
        ]],
        'UC-FLX-532' => ['Naturezas de operação próprias, com a conferência do servidor', 'financeiro', 'NF-e · Validar', 'O servidor confere CFOP e CST da natureza antes de aceitar', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/ConferenciaNaturezaServiceTest.php', 'UC-NFTR-44'],
            ['Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php', 'UC-NFTR-53'],
        ]],
        'UC-FLX-533' => ['Filial com CNPJ, série e regime próprios', 'financeiro', 'NF-e · Validar', 'A nota da filial sai com o CNPJ, o endereço, a numeração e o regime dela', 'grande', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeRegimePorLocalTest.php', 'P-155 · local com regime normal emite com CRT 3'],
            ['Modules/NfeBrasil/Tests/Feature/NfeFilialNumeracaoTest.php', 'R-NFE-031 · filial cadastrada emite com a UF, o CNPJ e o endereço dela'],
        ]],
        'UC-FLX-534' => ['CNPJ com letras aceito na nota', 'financeiro', 'NF-e · Validar', 'Confere o dígito do CNPJ com letras pela regra da Receita', 'grande', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/CnpjAlfanumericoTest.php', 'R-NFE-033 · DV do CNPJ alfanumérico confere com o exemplo da Receita'],
        ]],
        'UC-FLX-535' => ['Emitir a NF-e da venda com um clique', 'financeiro', 'NF-e · Transmitir', 'Monta uma linha por item da venda, com o NCM de cada produto', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeEmissaoPorItemTest.php', 'R-NFE-023 · um det por linha com NCM do produto'],
        ]],
        'UC-FLX-536' => ['O cliente do cadastro vira o destinatário, com inscrição estadual', 'financeiro', 'NF-e · Transmitir', 'CNPJ, inscrição estadual e estado vêm do cadastro do cliente', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeDestinatarioDaVendaTest.php', 'UC-FNFE-32'],
        ]],
        'UC-FLX-537' => ['Uma nota só por venda, mesmo com dois cliques', 'financeiro', 'NF-e · Transmitir', 'O segundo clique não começa outra emissão; se a SEFAZ já autorizou, só grava o protocolo', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/EmissaoTravaDaVendaContratoTest.php', 'CU-NFE-01 · venda com emissão em andamento não começa outra'],
            ['Modules/NfeBrasil/Tests/Feature/DuplicidadeSefazContratoTest.php', 'CU-NFE-01 · duplicidade (204) com a nota autorizada na SEFAZ grava autorizada, com protocolo'],
        ]],
        'UC-FLX-538' => ['Desconto e frete rateados nos itens e o total fecha', 'financeiro', 'NF-e · Transmitir', 'Rateia o desconto pelo valor de cada item, e o total da nota é o da venda', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/SeparacaoNotasDaVendaContratoTest.php', 'UC-FNFSE-07'],
            ['Modules/NfeBrasil/Tests/Feature/NfeEmissaoPorItemTest.php', 'R-NFE-023 · um det por linha com NCM do produto'],
        ]],
        'UC-FLX-539' => ['A forma de pagamento real vai na nota: Pix, cartão, boleto, prazo', 'financeiro', 'NF-e · Transmitir', 'Leva dinheiro com troco, cartão, Pix e o que ficou a prazo', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/VendaNaNotaTest.php', 'UC-FNFE-123'],
        ]],
        'UC-FLX-540' => ['As parcelas e vencimentos da venda aparecem na nota', 'financeiro', 'NF-e · Transmitir', 'A nota leva a fatura e as parcelas a prazo, com os vencimentos do Financeiro', 'pequena', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/FuncoesDaNotaTest.php', 'UC-FNFE-105'],
        ]],
        'UC-FLX-541' => ['Frete por conta de quem, transportadora, volumes e peso', 'financeiro', 'NF-e · Transmitir', 'Copia da venda o frete, a transportadora, o veículo e os volumes', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/VendaNaNotaTest.php', 'UC-FNFE-101'],
        ]],
        'UC-FLX-542' => ['Valor aproximado dos tributos ao consumidor (Lei 12.741)', 'financeiro', 'NF-e · Transmitir', 'Mostra quanto do preço é imposto na nota ao consumidor', 'pequena', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/FuncoesDaNotaTest.php', 'UC-FNFE-107'],
        ]],
        'UC-FLX-543' => ['Observação da venda e do cliente na nota', 'financeiro', 'NF-e · Transmitir', 'O texto escrito na venda vai para as informações da nota', 'pequena', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/FuncoesDaNotaTest.php', 'UC-FNFE-106'],
        ]],
        'UC-FLX-544' => ['Mandar DANFE, XML e boleto ao cliente por e-mail', 'financeiro', 'NF-e · Transmitir', 'O e-mail sai com o DANFE, o XML e os boletos em aberto anexados', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDaVendaLevaBoletoTest.php', 'UC-FNFE-83'],
        ]],
        'UC-FLX-545' => ['Reimprimir o DANFE e baixar o XML da nota autorizada', 'financeiro', 'NF-e · Transmitir', 'A linha da nota autorizada oferece o DANFE e o XML; sem XML guardado, não oferece', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/CockpitAcoesDaLinhaTest.php', 'UC-FCKP-26'],
        ]],
        'UC-FLX-546' => ['Ver por que a SEFAZ recusou e o que fazer', 'financeiro', 'NF-e · Transmitir', 'Mostra o motivo oficial da SEFAZ e o item ou o cliente que causou', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/NfeCockpitMultiTenantTest.php', 'UC-FNFE-03'],
            ['Modules/Fiscal/Tests/Feature/NotaDetalheGavetaTest.php', 'UC-FNFE-95'],
        ]],
        'UC-FLX-547' => ['Informar outro destinatário e outro CFOP na emissão', 'financeiro', 'NF-e · Transmitir', 'O destinatário informado na emissão vale no lugar do cliente da venda', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeDestinatarioExternoCfopTest.php', 'UC-FNFE-55'],
            ['Modules/NfeBrasil/Tests/Feature/NfeDestinatarioExternoCfopTest.php', 'UC-FNFE-56'],
        ]],
        'UC-FLX-548' => ['Pedido de compra do cliente em cada item da nota', 'financeiro', 'NF-e · Transmitir', 'O número do pedido do cliente vai em cada item da nota', 'media', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/FuncoesDaNotaTest.php', 'UC-FNFE-108'],
        ]],
        'UC-FLX-549' => ['Emitir várias notas de uma vez, com o resultado de cada uma', 'financeiro', 'NF-e · Transmitir', 'Emite cada venda escolhida e mostra o resultado de cada uma', 'media', self::TODAS, '', [
            ['tests/js/sells-emitir-nota-lote.test.tsx', 'UC-SIDX-41'],
        ]],
        'UC-FLX-550' => ['Baixar XMLs e DANFEs em lote e reenviar por e-mail', 'financeiro', 'NF-e · Transmitir', 'Junta os arquivos escolhidos num só; nota de outra empresa não entra', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeLoteControllerTest.php', 'UC-FCKP-22'],
            ['Modules/NfeBrasil/Tests/Feature/NfeLoteControllerTest.php', 'UC-FCKP-23'],
            ['Modules/NfeBrasil/Tests/Feature/NfeLoteControllerTest.php', 'UC-FCKP-24'],
        ]],
        'UC-FLX-551' => ['Venda pela internet: presença e intermediador (marketplace) na nota', 'financeiro', 'NF-e · Transmitir', 'Pedido de marketplace leva quem intermediou; loja virtual própria sai sem intermediador', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/VendaNaNotaTest.php', 'UC-FNFE-102'],
        ]],
        'UC-FLX-552' => ['Autorizar o contador e a transportadora a baixar o XML', 'financeiro', 'NF-e · Transmitir', 'Até dez CNPJ ou CPF autorizados baixam o XML no portal', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/FuncoesDaNotaTest.php', 'UC-FNFE-109'],
        ]],
        'UC-FLX-553' => ['A NFC-e sai sozinha ao fechar a venda do balcão', 'financeiro', 'NF-e · Transmitir', 'Fechou a venda paga, a NFC-e entra na fila; empresa com a emissão automática desligada não emite', 'pequena', self::TODAS, 'Nasce desligado; liga em Tributação › Emissão automática NFC-e', [
            ['Modules/NfeBrasil/Tests/Feature/EmitirNfceAoFinalizarVendaTest.php', 'flag ON + venda elegível paid → Job dispatched com (biz_id, tx_id)'],
        ]],
        'UC-FLX-554' => ['Pagamento da NFC-e em mais de uma forma, com troco', 'financeiro', 'NF-e · Transmitir', 'A soma das formas de pagamento, com o troco, fecha com o total da nota', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/VendaNaNotaTest.php', 'UC-FNFE-99'],
        ]],
        'UC-FLX-555' => ['CPF do consumidor na nota', 'financeiro', 'NF-e · Transmitir', 'Leva o CPF informado no caixa ou o do cadastro, só quando ele é válido', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/VendaNaNotaTest.php', 'UC-FNFE-100'],
        ]],
        'UC-FLX-556' => ['QR Code e cupom de 80 mm', 'financeiro', 'NF-e · Transmitir', 'A nota autorizada gera o cupom em PDF, com o consumidor e a consulta', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/DanfeNfceEContingenciaTest.php', 'UC-FNFE-103'],
            ['Modules/NfeBrasil/Tests/Feature/NfceCscConfigTest.php', 'UC-FNFE-53'],
        ]],
        'UC-FLX-557' => ['Venda sem nota mostra "ainda não emitida", e a tela acompanha até autorizar', 'financeiro', 'NF-e · Transmitir', 'Diz que a nota ainda não saiu e atualiza até a resposta da SEFAZ', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeStatusContratoTest.php', 'UC-NFST-01'],
            ['Modules/NfeBrasil/Tests/Feature/NfeStatusContratoTest.php', 'UC-NFST-04'],
        ]],
        'UC-FLX-558' => ['Bonificação não sai em NFC-e', 'financeiro', 'NF-e · Transmitir', 'Recusa antes de montar e pede a NF-e', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeBonificacaoTest.php', 'UC-FNFE-58'],
        ]],
        'UC-FLX-559' => ['NF-e e NFC-e com numeração separada', 'financeiro', 'NF-e · Transmitir', 'Cada modelo segue a sua sequência, mesmo com a mesma série', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/QaFiscalCasosTest.php', 'NF-e e NFC-e da mesma série'],
        ]],
        'UC-FLX-560' => ['Ligar a emissão automática por empresa, sem emitir as antigas', 'financeiro', 'NF-e · Transmitir', 'Ligar vale das próximas vendas em diante e só para aquela empresa', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php', 'UC-NFTR-01'],
            ['Modules/NfeBrasil/Tests/Feature/TributacaoIndexContratoTest.php', 'UC-NFTR-07'],
        ]],
        'UC-FLX-561' => ['Emitir a NFS-e nacional com retorno do número', 'financeiro', 'NFS-e · Enviar DPS', 'Transmite a nota de serviço e guarda o número e a situação', 'pequena', [...self::GRAFICAS, 'oficina'], '', [
            ['tests/Feature/Modules/NFSe/NfseEmissaoServiceTest.php', 'emite NFSe com sucesso e persiste status emitida'],
        ]],
        'UC-FLX-562' => ['Simples: regime e alíquota efetiva na nota de serviço', 'financeiro', 'NFS-e · Enviar DPS', 'A alíquota gravada na empresa vai na nota, no leiaute oficial', 'pequena', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NFSe/Tests/Feature/NfseConfiguracaoContratoTest.php', 'UC-FCFG-22'],
            ['Modules/NfeBrasil/Tests/Feature/NfseDpsXmlTest.php', 'R-NFSE-005 a DPS assinada é válida no XSD oficial da versão do ambiente (produção 1.01 · homologação 1.02) e a assinatura confere'],
        ]],
        'UC-FLX-563' => ['Uma NFS-e por venda, sem duplicar na virada do mês', 'financeiro', 'NFS-e · Enviar DPS', 'A mesma venda não ganha uma segunda NFS-e quando o mês vira', 'pequena', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NfeBrasil/Tests/Feature/QaFiscalCasosTest.php', 'a virada do mês não deixa'],
        ]],
        'UC-FLX-564' => ['Competência da nota é o mês do serviço', 'financeiro', 'NFS-e · Enviar DPS', 'Usa o mês da venda, não o dia em que o botão foi apertado', 'pequena', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NfeBrasil/Tests/Feature/QaFiscalCasosTest.php', 'a competência da NFS-e é o mês da venda'],
        ]],
        'UC-FLX-565' => ['Mandar a NFS-e ao cliente com PDF e XML', 'financeiro', 'NFS-e · Enviar DPS', 'O e-mail leva o PDF, o XML e o boleto em aberto', 'pequena', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NFSe/Tests/Feature/NfseEnviadaAoTomadorTest.php', 'UC-FNFSE-20 · nota da venda no boleto vai ao e-mail de NF-e com PDF, XML e o boleto em aberto anexados'],
        ]],
        'UC-FLX-566' => ['Cancelar a NFS-e com motivo, e só marcar depois do aceite', 'financeiro', 'NFS-e · Enviar DPS', 'Pede o motivo e só marca cancelada quando a prefeitura confirma', 'pequena', [...self::GRAFICAS, 'oficina'], '', [
            ['tests/Feature/Modules/NFSe/NfseTelasContratoTest.php', 'UC-NFSD-02'],
            ['tests/Feature/Modules/NFSe/NfseCancelamentoHonestoTest.php', 'cancela no ambiente e com o certificado da empresa da nota quando o provedor confirma'],
        ]],
        'UC-FLX-567' => ['Retenção de PIS, Cofins e CSLL do regime normal', 'financeiro', 'NFS-e · Enviar DPS', 'Calcula o que o cliente retém e marca a retenção na nota', 'media', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NfeBrasil/Tests/Feature/NfseRetencoesDpsTest.php', 'UC-NFSEM-04'],
            ['Modules/NfeBrasil/Tests/Feature/NfseRetencoesTest.php', 'R-NFSE-001 serviço de 1.500 reais pra PJ, prestador normal → retém 69,75 reais (bateria C21)'],
        ]],
        'UC-FLX-568' => ['ISS retido pelo tomador, com a alíquota exigida do Simples', 'financeiro', 'NFS-e · Enviar DPS', 'Empresa do Simples informa a alíquota dela; nos outros casos quem diz é o município', 'media', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NFSe/Tests/Feature/NfseCidadeERetencaoTest.php', 'UC-NFSEM-10'],
        ]],
        'UC-FLX-569' => ['Serviço prestado em outra cidade: imposto e município certos', 'financeiro', 'NFS-e · Enviar DPS', 'A nota leva a cidade onde o serviço foi feito; quem emite continua o município da empresa', 'media', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NFSe/Tests/Feature/NfseCidadeERetencaoTest.php', 'UC-NFSEM-09'],
        ]],
        'UC-FLX-570' => ['Substituir a NFS-e errada por outra', 'financeiro', 'NFS-e · Cancelar', 'A nota nova cita a antiga, e a antiga só é cancelada com a nova autorizada', 'media', [...self::GRAFICAS, 'oficina'], 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['tests/Feature/Modules/NFSe/NfseSubstituicaoTest.php', 'UC-NFSD-10'],
        ]],
        'UC-FLX-571' => ['Nota de parte do serviço, até o total da venda', 'financeiro', 'NFS-e · Enviar DPS', 'A soma das notas de serviço da venda não passa do total dela', 'media', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NfeBrasil/Tests/Feature/QaFiscalCasosTest.php', 'pelo formulário, a soma das NFS-e da venda não passa do total dela'],
        ]],
        'UC-FLX-572' => ['NFS-e da mensalidade, sem digitar', 'financeiro', 'NFS-e · Enviar DPS', 'A fatura paga gera uma nota só, com o serviço e a descrição do plano', 'media', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NFSe/Tests/Feature/NfseDaFaturaRecorrenteContratoTest.php', 'UC-RB-NFSE-01'],
        ]],
        'UC-FLX-573' => ['Cancelar a NF-e com motivo, só a nota ou a venda junto', 'financeiro', 'NF-e · Cancelar', 'Exige o motivo e pergunta se cancela só a nota ou também a venda', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesContratoTest.php', 'UC-FNFE-04'],
            ['Modules/Fiscal/Tests/Feature/AcoesCancelarEscopoTest.php', 'UC-FNFE-51'],
            ['Modules/Fiscal/Tests/Feature/AcoesCancelarEscopoTest.php', 'UC-FNFE-52'],
        ]],
        'UC-FLX-574' => ['Venda com dinheiro recebido não cancela por engano', 'financeiro', 'NF-e · Cancelar', 'Com recebimento lançado, nada é cancelado, nem a nota', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesCancelarEscopoTest.php', 'UC-FNFE-54'],
        ]],
        'UC-FLX-575' => ['O prazo de cancelar é o do estado e do modelo', 'financeiro', 'NF-e · Cancelar', 'Mostra o prazo que ainda resta conforme o estado e o modelo', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesContratoTest.php', 'UC-FNFE-02'],
        ]],
        'UC-FLX-576' => ['Carta de correção, com o número certo e o limite de 20', 'financeiro', 'NF-e · Carta de correção (CC-e)', 'Numera a carta em sequência e confere o tamanho do texto', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesContratoTest.php', 'UC-FNFE-05'],
            ['Modules/Fiscal/Tests/Feature/OndaETelasFiscaisTest.php', 'UC-FNFE-84'],
        ]],
        'UC-FLX-577' => ['A carta de correção avisa o que ela não pode corrigir', 'financeiro', 'NF-e · Carta de correção (CC-e)', 'Avisa quando o texto trata de valor, imposto ou destinatário; quem confirma segue', 'pequena', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/FuncoesDaNotaTest.php', 'UC-FNFE-110'],
        ]],
        'UC-FLX-578' => ['Inutilizar números que pularam, com conferência', 'financeiro', 'NF-e · Inutilizar número', 'Pede a faixa e o motivo e confere a empresa antes de enviar', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesContratoTest.php', 'UC-FNFE-06'],
            ['Modules/Fiscal/Tests/Feature/AcoesEscritaEntreEmpresasTest.php', 'UC-FNFE-64'],
        ]],
        'UC-FLX-579' => ['Cancelamento que a SEFAZ fez e a resposta se perdeu é reconhecido', 'financeiro', 'NF-e · Cancelar', 'Na segunda tentativa, reconhece o que a SEFAZ já registrou', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/QaFiscalCasosTest.php', 'cancelamento que a SEFAZ registrou'],
        ]],
        'UC-FLX-580' => ['Emitir de novo depois de cancelar, sem duplicar o faturamento', 'financeiro', 'NF-e · Cancelar', 'Guarda as duas notas, e a venda conta uma vez no faturamento', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/QaFiscalCasosTest.php', 'reemitir depois de cancelar a nota'],
        ]],
        'UC-FLX-581' => ['O sistema acha sozinho os números que pularam', 'financeiro', 'NF-e · Inutilizar número', 'Mostra os números que faltam, sem contar os já inutilizados', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/ConferenciaDasNotasTest.php', 'UC-FNFE-121'],
        ]],
        'UC-FLX-582' => ['Nota de estorno quando o prazo acabou', 'financeiro', 'NF-e · Cancelar', 'Só libera depois do prazo de cancelar, com os valores da nota original', 'media', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-118'],
        ]],
        'UC-FLX-583' => ['Linha do tempo de eventos com exportação', 'financeiro', 'NF-e · Cancelar', 'Mostra cancelamentos, cartas e inutilizações da empresa e exporta o que está filtrado', 'media', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/EventosCockpitMultiTenantTest.php', 'UC-FEVT-01'],
            ['Modules/Fiscal/Tests/Feature/EventosCockpitMultiTenantTest.php', 'UC-FEVT-06'],
        ]],
        'UC-FLX-584' => ['Devolução da venda com a nota de origem e o imposto dela', 'financeiro', 'Devolução · Emitir', 'A quantidade devolvida vira item da nota, com o imposto da nota de origem', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesDevolucaoDaVendaTest.php', 'UC-FNFE-73'],
            ['Modules/Fiscal/Tests/Feature/AcoesDevolucaoDaVendaTest.php', 'UC-FNFE-78'],
            ['Modules/NfeBrasil/Tests/Feature/NfeDevolucaoTest.php', 'R-NFE-026'],
            ['Modules/NfeBrasil/Tests/Feature/NfeDevolucaoTest.php', 'UC-NFE-DEV2-11'],
        ]],
        'UC-FLX-585' => ['Devolução parcial só do saldo que falta', 'financeiro', 'Devolução · Emitir', 'Declara só o que ainda não foi devolvido em outra nota', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesDevolucaoDaVendaTest.php', 'UC-FNFE-74'],
        ]],
        'UC-FLX-586' => ['Devolução ao fornecedor com o IPI e a ST da nota dele', 'financeiro', 'Devolução · Emitir', 'Escolhe o CFOP pela finalidade da compra e devolve o IPI e a ST da nota dele', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeDevolucaoCompraTest.php', 'Onda 6 · CFOP da devolução de compra pela finalidade, com e sem ST (protótipo cfopDev)'],
        ]],
        'UC-FLX-587' => ['Nota de bonificação e brinde', 'financeiro', 'Devolução · Emitir', 'Sai sem cobrança, com o CFOP de bonificação de dentro ou de fora do estado', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeBonificacaoTest.php', 'UC-FNFE-57'],
            ['Modules/NfeBrasil/Tests/Feature/NfeBonificacaoSemStTest.php', 'UC-FNFE-59'],
        ]],
        'UC-FLX-588' => ['Remessa e retorno de conserto, demonstração e feira', 'financeiro', 'Devolução · Emitir', 'Sai sem cobrança e com o CFOP do destino; o retorno cita a remessa', 'media', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-111'],
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-112'],
        ]],
        'UC-FLX-589' => ['Remessa para industrialização e retorno', 'financeiro', 'Devolução · Emitir', 'Emite a remessa, o retorno e a volta do material que foi trabalhado fora', 'media', self::GRAFICAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-113'],
        ]],
        'UC-FLX-590' => ['Consignação: remessa, venda e devolução', 'financeiro', 'Devolução · Emitir', 'A remessa destaca o ICMS, a venda cobra sem destacar de novo e a volta estorna', 'media', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-114'],
        ]],
        'UC-FLX-591' => ['Venda para entrega futura, com a remessa depois', 'financeiro', 'Devolução · Emitir', 'A fatura cobra sem ICMS e a remessa destaca, sem cobrar outra vez', 'media', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-115'],
        ]],
        'UC-FLX-592' => ['Nota de transferência entre filiais', 'financeiro', 'Devolução · Emitir', 'Vai para a filial da mesma empresa que tem CNPJ próprio', 'media', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-116'],
        ]],
        'UC-FLX-593' => ['Nota complementar de preço ou de imposto', 'financeiro', 'Devolução · Emitir', 'Leva só a diferença, com o CFOP da nota original', 'media', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-117'],
        ]],
        'UC-FLX-594' => ['Notas de crédito e de débito da reforma', 'financeiro', 'Devolução · Emitir', 'Leva o valor abatido e o IBS e a CBS na proporção', 'grande', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeCreditoDevolucaoTest.php', 'UC-DVREG-16'],
        ]],
        'UC-FLX-595' => ['SEFAZ fora do ar: a NFC-e sai em contingência e é enviada depois', 'financeiro', 'NF-e · Retorno de rejeição', 'Imprime na hora com o motivo e envia sozinho quando a SEFAZ volta', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/ContingenciaAgendamentoTest.php', 'UC-FNFE-15'],
            ['Modules/NfeBrasil/Tests/Feature/ContingenciaAgendamentoTest.php', 'UC-FNFE-17'],
        ]],
        'UC-FLX-596' => ['O impresso da nota diz que saiu em contingência', 'financeiro', 'NF-e · Retorno de rejeição', 'O impresso avisa que a nota saiu em contingência', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/DanfeNfceEContingenciaTest.php', 'UC-FNFE-104'],
        ]],
        'UC-FLX-597' => ['Resposta perdida: consulta antes de emitir outra', 'financeiro', 'NF-e · Retorno de rejeição', 'Pergunta à SEFAZ antes de repetir; se já autorizou, grava o protocolo', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/DuplicidadeSefazContratoTest.php', 'CU-NFE-01 · duplicidade (204) com a nota autorizada na SEFAZ grava autorizada, com protocolo'],
        ]],
        'UC-FLX-598' => ['Reenviar a nota recusada sem apagar a antiga', 'financeiro', 'NF-e · Corrigir e revalidar', 'A nota recusada fica guardada e a nova tentativa entra ao lado', 'media', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesContratoTest.php', 'UC-FNFE-09'],
            ['Modules/Fiscal/Tests/Feature/AcoesEscritaEntreEmpresasTest.php', 'UC-FNFE-65'],
        ]],
        'UC-FLX-599' => ['O painel mostra a situação real da SEFAZ do estado', 'financeiro', 'NF-e · Retorno de rejeição', 'Mostra a última verificação do estado da empresa e avisa quando ainda não verificou', 'media', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/SituacaoDaSefazTest.php', 'UC-FCKP-28'],
        ]],
        'UC-FLX-600' => ['Simples: nota sem ICMS próprio e sem erro de código', 'financeiro', 'NF-e · Validar', 'Usa o código do Simples e deixa o ICMS zerado', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeAliquotaPercentualTest.php', 'UC-FNFE-43'],
            ['Modules/NfeBrasil/Tests/Feature/ConfigDefaultContratoTest.php', 'UC-NFCD-06'],
        ]],
        'UC-FLX-601' => ['Simples que dá crédito de ICMS ao cliente (CSOSN 101)', 'financeiro', 'NF-e · Validar', 'A nota leva o percentual da empresa e o valor do crédito', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/SimplesEReformaNaRegraTest.php', 'UC-NFTR-96'],
        ]],
        'UC-FLX-602' => ['Fora do estado: CFOP e alíquota certos, 4% no importado', 'financeiro', 'NF-e · Validar', 'Escolhe a alíquota pelo estado de destino e pela origem do produto', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php', 'UC-NFTR-54'],
            ['Modules/Fiscal/Tests/Feature/SpedMotorTributarioIntegrationTest.php', 'UC-FSPED-04'],
        ]],
        'UC-FLX-603' => ['MEI emite com o código de regime dele', 'financeiro', 'NF-e · Validar', 'A nota do MEI sai com o código de regime do MEI', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/SimplesEReformaNaRegraTest.php', 'UC-NFTR-92'],
        ]],
        'UC-FLX-604' => ['Regime normal: base cheia e alíquota da regra', 'financeiro', 'NF-e · Validar', 'O item e o total saem com a base inteira e a alíquota da regra', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeAliquotaPercentualTest.php', 'UC-FNFE-42'],
        ]],
        'UC-FLX-605' => ['Substituição tributária com MVA, e o total soma', 'financeiro', 'NF-e · Validar', 'Calcula a ST do item e soma no total da nota', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeIcmsStNoXmlTest.php', 'UC-FNFE-49'],
            ['Modules/NfeBrasil/Tests/Feature/NfeStDentroDoEstadoTest.php', 'P-153 · contribuinte da mesma UF: a interna da própria UF vai ao motor'],
        ]],
        'UC-FLX-606' => ['DIFAL e FCP para consumidor de outro estado', 'financeiro', 'NF-e · Validar', 'Calcula a diferença para o estado do consumidor e põe no total', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NfeDifalNoXmlTest.php', 'UC-FNFE-34'],
            ['Modules/NfeBrasil/Tests/Feature/NfeDifalNoXmlTest.php', 'UC-FNFE-36'],
        ]],
        'UC-FLX-607' => ['ICMS fora da base do PIS e da Cofins', 'financeiro', 'NF-e · Validar', 'Tira o ICMS próprio da base do PIS e da Cofins quando a natureza pede', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NaturezaTelaMotorTest.php', 'base'],
        ]],
        'UC-FLX-608' => ['IPI com enquadramento', 'financeiro', 'NF-e · Validar', 'O item leva o enquadramento, a base e o valor, e o IPI entra no total', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/IpiNaturezaXmlTest.php', 'UC-NFTR-66'],
        ]],
        'UC-FLX-609' => ['Redução de base e benefício do estado (cBenef)', 'financeiro', 'NF-e · Validar', 'Aplica a redução e o código do benefício no item', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/MotorTributarioServiceTest.php', 'R-NFE-030'],
        ]],
        'UC-FLX-610' => ['Fator R: Anexo III ou V do mês', 'financeiro', 'NF-e · Validar', 'Divide a folha pela receita de 12 meses e diz o anexo do mês', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/FatorRTest.php', 'R-NFE-029 folha 84.000 / receita 280.000 = 30% → Anexo III (bateria C26)'],
        ]],
        'UC-FLX-611' => ['Apuração prévia do DAS', 'financeiro', 'NF-e · Validar', 'Calcula o valor pelo anexo e pela receita de 12 meses, antes da guia', 'media', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/DasControllerTest.php', 'UC-FDAS-04'],
            ['Modules/NfeBrasil/Tests/Feature/ApuracaoDasTest.php', 'UC-DAS-01 Anexo I, RBT12 500.000, mês 50.000 → faixa 3, efetiva 6,728%, DAS 3.364,00'],
        ]],
        'UC-FLX-612' => ['Simples puro: a nota não muda até março de 2027', 'financeiro', 'NF-e · Validar', 'A nota do Simples sai igual, sem os campos novos', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/SerializacaoIbsCbsTest.php', 'UC-FNFE-48'],
        ]],
        'UC-FLX-613' => ['NFS-e do Simples com a classificação da reforma', 'financeiro', 'NF-e · Validar', 'Leva a classificação a partir da data de cada serviço', 'pequena', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NFSe/Tests/Feature/NfseCidadeERetencaoTest.php', 'UC-NFSEM-11'],
        ]],
        'UC-FLX-614' => ['Regime normal leva IBS e CBS em toda nota', 'financeiro', 'NF-e · Validar', 'Os dois impostos vão na nota sem ninguém ligar nada', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/SerializacaoIbsCbsTest.php', 'UC-FNFE-47'],
        ]],
        'UC-FLX-615' => ['Alíquotas de 2027 entram sozinhas em 1º de janeiro', 'financeiro', 'NF-e · Validar', 'O padrão do ano acompanha a data da nota; alíquota digitada pela empresa fica', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php', 'UC-NFTR-88'],
        ]],
        'UC-FLX-616' => ['IBS separado entre estado e município em 2027', 'financeiro', 'NF-e · Validar', 'Divide o IBS entre o estado e o município e aplica a CBS do ano', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php', 'UC-NFTR-91'],
        ]],
        'UC-FLX-617' => ['Base do IBS e da CBS sem ICMS, PIS e Cofins', 'financeiro', 'NF-e · Validar', 'Tira da base só o que a própria nota destaca', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php', 'UC-NFTR-89'],
        ]],
        'UC-FLX-618' => ['Alíquota reduzida mostra a cheia e a redução', 'financeiro', 'NF-e · Validar', 'A nota leva a alíquota inteira e a redução, uma ao lado da outra', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php', 'UC-NFTR-86'],
        ]],
        'UC-FLX-619' => ['Classificação e CST que não combinam são barrados antes', 'financeiro', 'NF-e · Validar', 'A conferência acusa o erro antes de gravar a regra', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/SimplesEReformaNaRegraTest.php', 'UC-NFTR-93'],
            ['Modules/NfeBrasil/Tests/Feature/RegraTributariaIbsCbsValidacaoTest.php', 'UC-NFRF-14'],
        ]],
        'UC-FLX-620' => ['Regra do regime normal sem classificação aparece na conferência', 'financeiro', 'NF-e · Validar', 'Aponta a regra sem o código novo, só para o regime normal', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/SimplesEReformaNaRegraTest.php', 'UC-NFTR-94'],
        ]],
        'UC-FLX-621' => ['Virada de março de 2027: PIS e Cofins saem na data certa', 'financeiro', 'NF-e · Validar', 'PIS e Cofins saem da nota pela data dela, sem mexer na regra gravada', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/IbsCbsDaNota2027Test.php', 'UC-NFTR-99'],
        ]],
        'UC-FLX-622' => ['Buscar sozinho as notas emitidas contra o CNPJ', 'compra', 'Recebido', 'Consulta a SEFAZ pelo CNPJ da empresa e guarda as notas recebidas', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/DfeCnpjEAlarmeTest.php', 'UC-FDFE-11'],
        ]],
        'UC-FLX-623' => ['Manifestar ciência, confirmação, desconhecimento ou não realizada', 'compra', 'Recebido', 'Envia a manifestação escolhida e recusa opção que a SEFAZ não aceita', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesContratoTest.php', 'UC-FDFE-03'],
            ['Modules/Fiscal/Tests/Feature/AcoesContratoTest.php', 'UC-FDFE-04'],
        ]],
        'UC-FLX-624' => ['Dar entrada da compra pelo XML do fornecedor', 'compra', 'Recebido', 'Lê o código, a unidade, a origem e o imposto de cada item da nota', 'pequena', [...self::GRAFICAS, 'oficina'], '', [
            ['Modules/NfeBrasil/Tests/Feature/EntradaXmlUploadContratoTest.php', 'UC-NFENT-01 · o leitor tira de cada item o código do fornecedor, EAN, unidade, CST com origem e ICMS destacado'],
        ]],
        'UC-FLX-625' => ['Prazo de manifestar em três cores', 'compra', 'Recebido', 'A cor sai da data limite que a SEFAZ informou', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/DfeControllerTest.php', 'UC-FDFE-14'],
        ]],
        'UC-FLX-626' => ['Manifestar em lote, dizendo quais falharam', 'compra', 'Recebido', 'As notas boas passam, e o resultado diz o nome de cada uma que falhou', 'media', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesDfeLoteTest.php', 'UC-FDFE-09'],
        ]],
        'UC-FLX-627' => ['Falha da busca vira alerta', 'compra', 'Recebido', 'A falha gera um aviso por dia para a empresa', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/DfeCnpjEAlarmeTest.php', 'UC-FDFE-13'],
        ]],
        'UC-FLX-628' => ['Avisar se o fornecedor cancelou a nota depois da entrada', 'compra', 'Recebido', 'O cancelamento aparece na nota recebida, uma vez só', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDoFornecedorTest.php', 'UC-FDFE-20'],
        ]],
        'UC-FLX-629' => ['Pacote mensal de XML ao contador, uma vez por mês', 'financeiro', 'NF-e · Retorno 100', 'Junta as notas autorizadas e canceladas do mês e manda uma vez', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/EnviarXmlContadorTest.php', 'UC-FNFE-37'],
            ['Modules/NfeBrasil/Tests/Feature/EnviarXmlContadorTest.php', 'UC-FNFE-38'],
        ]],
        'UC-FLX-630' => ['Nota de teste não vai ao contador', 'financeiro', 'NF-e · Retorno 100', 'A nota de teste vem marcada e fica fora do pacote do mês', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/ContabilidadeEnvioTest.php', 'UC-FNFE-98'],
        ]],
        'UC-FLX-631' => ['Acesso do contador sem ver venda nem dinheiro', 'financeiro', 'NF-e · Retorno 100', 'O papel Contador abre o fiscal, sem venda, financeiro nem cadastro de cliente', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/ContadorCadastroTest.php', 'UC-FCFG-09'],
        ]],
        'UC-FLX-632' => ['Fechamento do mês: o que falta resolver antes de fechar', 'financeiro', 'NF-e · Retorno 100', 'Conta as autorizadas, canceladas e recusadas e mostra o que ainda pede ação', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/FechamentoContadorTest.php', 'UC-NFTR-26'],
        ]],
        'UC-FLX-633' => ['Guardar o XML por cinco anos, sem apagar', 'financeiro', 'NF-e · Retorno 100', 'Guarda o arquivo com o protocolo, fora da pasta pública', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/XmlAutorizadoComProtocoloContratoTest.php', 'R-NFE-010 · o XML guardado da nota autorizada é o nfeProc, com NF-e e protocolo'],
            ['Modules/NfeBrasil/Tests/Feature/ArquivoFiscalPrivadoContratoTest.php', 'CU-NFE-12 · o disco fiscal fica fora da pasta pública'],
        ]],
        'UC-FLX-634' => ['O contador aceita ou pede ajuste na regra por um link', 'financeiro', 'NF-e · Retorno 100', 'O contador abre o link, aceita ou escreve o ajuste, e a resposta fica gravada', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/AceiteContadorTest.php', 'UC-NFTR-20'],
            ['Modules/NfeBrasil/Tests/Feature/RevisaoContadorLinkTest.php', 'UC-NFTR-22'],
        ]],
        'UC-FLX-635' => ['Saber quando a empresa passa do sublimite do Simples', 'financeiro', 'NF-e · Retorno 100', 'Soma a receita de 12 meses e avisa quando chega perto do limite', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/FechamentoContadorTest.php', 'UC-NFTR-27'],
        ]],
        'UC-FLX-636' => ['SPED ICMS/IPI gerado e com os totais certos', 'financeiro', 'NF-e · Retorno 100', 'Gera os blocos obrigatórios na ordem do guia, com as notas do mês', 'media', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/SpedEstruturaLeiauteTest.php', 'UC-FSPED-12'],
            ['Modules/Fiscal/Tests/Feature/SpedBlocosNoArquivoTest.php', 'UC-FSPED-16'],
        ]],
        'UC-FLX-637' => ['SPED com o leiaute de 2027', 'financeiro', 'NF-e · Retorno 100', 'O arquivo sai com a versão do leiaute do ano', 'media', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/SpedControllerTest.php', 'UC-FSPED-11'],
        ]],
        'UC-FLX-638' => ['Relatório de notas por período, com o imposto de cada uma', 'financeiro', 'NF-e · Retorno 100', 'Mostra o imposto de cada nota do período e exporta para planilha', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/ConferenciaDasNotasTest.php', 'UC-FNFE-122'],
        ]],
        'UC-FLX-639' => ['Montar o MDF-e com as notas da viagem, em rascunho', 'financeiro', 'NF-e · Transmitir', 'Entram só as notas autorizadas da viagem que ainda não têm MDF-e aberto', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/TransporteRascunhoTest.php', 'UC-FTX-01'],
            ['Modules/NfeBrasil/Tests/Feature/TransporteRascunhoTest.php', 'UC-FTX-02'],
        ]],
        'UC-FLX-640' => ['Só quem tem permissão emite, cancela ou inutiliza', 'financeiro', 'NF-e · Validar', 'Sem a permissão, a ação é recusada e nenhuma nota nasce', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/EmitirPermissaoContratoTest.php', '3.1 · sem nfebrasil.emit.manage a emissão devolve 403 e nenhuma nota nasce'],
            ['Modules/NfeBrasil/Tests/Feature/GatesAcoesFiscaisContratoTest.php', '3.2 · ligar a emissão automática exige nfe.tributacao.manage'],
        ]],
        'UC-FLX-641' => ['Uma empresa nunca vê nem mexe na nota da outra', 'financeiro', 'NF-e · Validar', 'Ação sobre nota de outra empresa é recusada', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/AcoesEscritaEntreEmpresasTest.php', 'UC-FNFE-63'],
        ]],
        'UC-FLX-642' => ['Painel do mês com os números que batem com as notas', 'financeiro', 'NF-e · Validar', 'Os totais do painel são os mesmos das notas gravadas', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/CockpitMultiTenantTest.php', 'UC-FCKP-16'],
            ['Modules/Fiscal/Tests/Feature/CockpitControllerTest.php', 'UC-FCKP-03'],
        ]],
        'UC-FLX-643' => ['Achar a nota pelo número, chave ou cliente', 'financeiro', 'NF-e · Validar', 'Filtra por situação e busca pelo número, pela chave ou pelo cliente', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/NfeCockpitMultiTenantTest.php', 'UC-FNFE-66'],
        ]],
        'UC-FLX-644' => ['Venda com nota autorizada não é apagada', 'financeiro', 'NF-e · Validar', 'A exclusão é recusada; a venda, o estoque e a nota ficam', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/QaFiscalCasosTest.php', 'venda com nota autorizada não é excluída'],
        ]],
        'UC-FLX-645' => ['Quem fez o quê: regra, ambiente e emissão com autor', 'financeiro', 'NF-e · Validar', 'Grava quem criou, mudou ou apagou cada regra, e quando', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/TributacaoAuditLogContratoTest.php', 'UC-NFRF-13'],
            ['Modules/NfeBrasil/Tests/Feature/TributacaoAuditLogContratoTest.php', 'UC-NFTR-83'],
        ]],
        'UC-FLX-646' => ['Situação de cobrança da venda na própria nota', 'financeiro', 'NF-e · Validar', 'A nota mostra se a venda foi paga ou está em aberto', 'media', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/NotaDetalheGavetaTest.php', 'UC-FNFE-97'],
        ]],
        'UC-FLX-647' => ['IA sugere NCM, CEST e tributação do produto, e só grava com aceite', 'financeiro', 'NF-e · Validar', 'Mostra a sugestão e só grava quando a pessoa aceita', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/SugestaoFiscalTest.php', 'UC-NFTR-10'],
            ['Modules/NfeBrasil/Tests/Feature/ProdutoFiscalToolTest.php', 'UC-NFTR-11'],
        ]],
        'UC-FLX-648' => ['Se a IA cair, a emissão segue', 'financeiro', 'NF-e · Validar', 'A nota sai igual, sem a sugestão', 'pequena', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/SugestaoFiscalTest.php', 'UC-NFTR-13'],
        ]],
        'UC-FLX-649' => ['Explicar a recusa em português, com o botão que resolve', 'financeiro', 'NF-e · Validar', 'Diz o que a SEFAZ recusou e aponta o cliente ou o produto a corrigir', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/NotaDetalheGavetaTest.php', 'UC-FNFE-95'],
        ]],
        'UC-FLX-650' => ['Aviso do dia: recusadas, prazo de cancelar e certificado', 'financeiro', 'NF-e · Validar', 'Junta num aviso o que vence hoje e o que foi recusado', 'pequena', self::TODAS, '', [
            ['Modules/Fiscal/Tests/Feature/CockpitControllerTest.php', 'UC-FCKP-04'],
            ['Modules/Fiscal/Tests/Feature/CockpitControllerTest.php', 'UC-FCKP-10'],
        ]],
        'UC-FLX-651' => ['Achar nota duplicada ou de valor fora do comum antes de emitir', 'financeiro', 'NF-e · Validar', 'A prévia avisa nota repetida e preço fora do que a empresa costuma cobrar', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/ConferenciaDasNotasTest.php', 'UC-VSHOW-41'],
        ]],
        'UC-FLX-652' => ['Revisar o cadastro inteiro e listar NCM vencido ou incoerente', 'financeiro', 'NF-e · Validar', 'Aponta o NCM que saiu da tabela oficial e o que vai sair', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/NcmOficialTest.php', 'UC-NFTR-97'],
        ]],
        'UC-FLX-653' => ['Simular o preço e a margem com a reforma', 'financeiro', 'NF-e · Validar', 'Diz por quanto vender para sobrar o mesmo', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/PrecoNaReformaTest.php', 'UC-NFTR-98'],
        ]],
        'UC-FLX-654' => ['Corrigir e reenviar sozinho a recusa de cadastro, com prévia', 'financeiro', 'NF-e · Corrigir e revalidar', 'Mostra o que muda no cadastro do cliente e só reenvia com o sim', 'media', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/CorrecaoDaRecusaTest.php', 'UC-FNFE-124'],
            ['Modules/NfeBrasil/Tests/Feature/CorrecaoDaRecusaTest.php', 'UC-FNFE-125'],
        ]],
        'UC-FLX-655' => ['Conferir notas emitidas contra o SPED antes de entregar', 'financeiro', 'NF-e · Validar', 'Diz a nota e o campo que não batem com o arquivo', 'media', self::TODAS, '', [
            ['Modules/NfeBrasil/Tests/Feature/ConferenciaDasNotasTest.php', 'UC-FSPED-18'],
        ]],
        'UC-FLX-656' => ['Do primeiro contato ao dinheiro recebido na clínica', 'atendimento', 'Percurso completo', 'Agenda, avaliação, evolução assinada, pacote, pagamento e recibo, numa demonstração inteira', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/JornadaClinicaTest.php', 'UC-CLIJOR-01'],
        ]],
        'UC-FLX-657' => ['Marcar consulta', 'atendimento', 'Agenda', 'Escolhe paciente, profissional e horário livre', 'pequena', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/UsabilidadeU2ContratoTest.php', 'UC-CLICON-01'],
        ]],
        'UC-FLX-658' => ['Dois pacientes no mesmo horário', 'atendimento', 'Agenda', 'Recusa o segundo, mesmo com dois cliques ao mesmo tempo', 'pequena', ['saude'], '', [
            ['tests/Feature/Concorrencia/CliquesJuntosTest.php', 'UC-JUNTOS-01'],
            ['tests/Feature/Concorrencia/CliquesJuntosTest.php', 'UC-JUNTOS-02'],
        ]],
        'UC-FLX-659' => ['Remarcar ou cancelar a consulta', 'atendimento', 'Agenda', 'Guarda quem fez, quando e o motivo', 'pequena', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-26'],
        ]],
        'UC-FLX-660' => ['Falta do paciente', 'atendimento', 'Agenda', 'Registra, conta e segue a regra de cobrança da clínica', 'pequena', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-08'],
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-30'],
        ]],
        'UC-FLX-661' => ['Horário de trabalho, intervalo, feriado e férias', 'atendimento', 'Agenda', 'Bloqueia a marcação fora do horário', 'pequena', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-02'],
        ]],
        'UC-FLX-662' => ['Encaixe na agenda', 'atendimento', 'Agenda', 'Só entra quando a clínica deixa, e fica marcado como encaixe', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioAgendaRegrasTest.php', 'mesmo horário só como encaixe confirmado (A1, A4)'],
        ]],
        'UC-FLX-663' => ['Paciente responde pelo link', 'atendimento', 'Agenda', 'Confirma, remarca ou cancela sem a senha da clínica', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioJornadaE1ContratoTest.php', 'UC-FCF-07'],
            ['Modules/Fisio/Tests/Feature/FisioJornadaE1ContratoTest.php', 'UC-FCF-08'],
        ]],
        'UC-FLX-664' => ['Lembrete da consulta', 'atendimento', 'Agenda', 'Sai uma vez só, para quem aceitou, e nunca de consulta cancelada', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioConfirmacaoConsultaTest.php', 'UC-FCF-01'],
            ['Modules/Fisio/Tests/Feature/FisioConfirmacaoConsultaTest.php', 'UC-FCF-02'],
        ]],
        'UC-FLX-665' => ['Sessões repetidas numa marcação só', 'atendimento', 'Agenda', 'Marca a série toda e pula o feriado', 'pequena', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-03'],
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-31'],
        ]],
        'UC-FLX-666' => ['Cadastrar paciente sem repetir', 'atendimento', 'Paciente', 'Busca por nome, telefone e CPF antes de criar', 'pequena', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-28'],
        ]],
        'UC-FLX-667' => ['Paciente menor ou dependente', 'atendimento', 'Paciente', 'Identifica o responsável legal', 'pequena', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-05'],
        ]],
        'UC-FLX-668' => ['Anamnese preenchida antes da consulta', 'atendimento', 'Paciente', 'O que o paciente respondeu chega ao prontuário', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioPreAnamneseTest.php', 'UC-FPP-52'],
            ['Modules/Fisio/Tests/Feature/FisioPreAnamneseTest.php', 'UC-FPP-53 · fora das listas'],
        ]],
        'UC-FLX-669' => ['Evolução de cada sessão', 'atendimento', 'Prontuário', 'Guarda data, autor e número do conselho', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioProntuarioTest.php', 'UC-FPS-03'],
        ]],
        'UC-FLX-670' => ['Registro clínico assinado', 'atendimento', 'Prontuário', 'Não muda nem se apaga; a correção é um adendo', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioEsquemaContratoTest.php', 'UC-FPS-04'],
            ['Modules/Fisio/Tests/Feature/FisioProntuarioTest.php', 'UC-FPS-04'],
            ['Modules/Fisio/Tests/Feature/FisioProntuarioTest.php', 'UC-FPS-05'],
        ]],
        'UC-FLX-671' => ['Rascunho do atendimento', 'atendimento', 'Prontuário', 'Não se perde quando a tela fecha', 'pequena', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/UsabilidadeU2ContratoTest.php', 'UC-CLIPAC-07'],
        ]],
        'UC-FLX-672' => ['Avaliação inicial', 'atendimento', 'Prontuário', 'Leva queixa, exame, diagnóstico do profissional e plano', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioProntuarioTest.php', 'UC-FPS-03'],
            ['Modules/Fisio/Tests/Feature/FisioProntuarioCifTest.php', 'UC-FPS-51'],
            ['Modules/Fisio/Tests/Unit/CifDorGeneralizadaTest.php', 'UC-FPS-51'],
        ]],
        'UC-FLX-673' => ['Escala de dor e questionários', 'atendimento', 'Prontuário', 'Faz a conta certa e mostra a evolução em gráfico', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioQuestionarioTest.php', 'UC-FPS-13'],
            ['Modules/Fisio/Tests/Unit/PontuacaoQuestionarioTest.php', 'UC-FPS-13'],
            ['Modules/Medicina/Tests/Feature/MedicinaProntuarioContratoTest.php', 'UC-MEDP-06'],
            ['Modules/Medicina/Tests/Unit/MedicinaQuestionariosTest.php', 'UC-MEDP-06'],
            ['Modules/Psicologia/Tests/Feature/PsicologiaEscalasContratoTest.php', 'UC-PSIP-07'],
        ]],
        'UC-FLX-674' => ['Exame e foto no prontuário', 'atendimento', 'Prontuário', 'Só aparece para quem pode ver', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioDocumentosPacienteTest.php', 'UC-FER-05'],
            ['Modules/Ponto/Tests/Feature/FeriadoApuracaoContratoTest.php', 'UC-FER-05'],
            ['Modules/Fisio/Tests/Feature/FisioPortalDocumentosTest.php', 'UC-FER-19'],
        ]],
        'UC-FLX-675' => ['Alergias e medicamentos em uso', 'atendimento', 'Prontuário', 'Ficam à vista durante o atendimento', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioMedicamentosPacienteTest.php', 'UC-FER-11'],
            ['Modules/Medicina/Tests/Feature/MedicinaEsquemaContratoTest.php', 'UC-MEDP-05'],
            ['Modules/Medicina/Tests/Feature/MedicinaProntuarioContratoTest.php', 'UC-MEDP-05'],
        ]],
        'UC-FLX-676' => ['Cópia do prontuário para o paciente', 'atendimento', 'Prontuário', 'Entrega o que é dele', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioJornadaE1ContratoTest.php', 'UC-FPO-01'],
            ['Modules/NucleoPaciente/Tests/Feature/HistoricoFisioPdfTest.php', 'UC-FPP-64'],
        ]],
        'UC-FLX-677' => ['Tempo mínimo de guarda do prontuário', 'atendimento', 'Prontuário', 'Recusa excluir antes do prazo do conselho', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioEsquemaContratoTest.php', 'UC-FPS-07'],
            ['Modules/Fisio/Tests/Feature/FisioModuloContratoTest.php', 'UC-FPS-07'],
            ['Modules/Psicologia/Tests/Feature/PsicologiaProntuarioContratoTest.php', 'UC-PSIP-05'],
        ]],
        'UC-FLX-678' => ['Recepção sem acesso ao prontuário', 'atendimento', 'Sigilo', 'Marca a consulta e não abre o conteúdo clínico', 'pequena', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/ClinicaNiveisContratoTest.php', 'UC-CLIHOJ-02'],
            ['Modules/Clinica/Tests/Feature/UsabilidadeU2ContratoTest.php', 'UC-CLIHOJ-02'],
            ['Modules/Fisio/Tests/Feature/FisioRecepcaoComparecimentoTest.php', 'UC-FRC-01'],
        ]],
        'UC-FLX-679' => ['Paciente de outra clínica', 'atendimento', 'Sigilo', 'Não aparece, não abre pelo endereço e não se altera', 'pequena', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/UsabilidadeU2ContratoTest.php', 'UC-CLIHOJ-06'],
            ['Modules/NucleoPaciente/Tests/Feature/PacienteComumN2ContratoTest.php', 'UC-NP2-05'],
        ]],
        'UC-FLX-680' => ['Quem abriu o prontuário', 'atendimento', 'Sigilo', 'Registra pessoa, dia e o que foi visto', 'pequena', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-17'],
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-08'],
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-10'],
        ]],
        'UC-FLX-681' => ['Consentimento do paciente por finalidade', 'atendimento', 'Sigilo', 'A retirada vale na hora', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioPortalAcessoTest.php', 'UC-FPP-05'],
            ['tests/Browser/Fisio/PortalBrowserTest.php', 'UC-FPP-05'],
            ['Modules/Fisio/Tests/Feature/FisioPortalAcessoTest.php', 'UC-FPP-06'],
        ]],
        'UC-FLX-682' => ['Texto clínico cifrado', 'atendimento', 'Sigilo', 'Guarda o conteúdo cifrado no banco', 'pequena', ['saude'], 'Nasce desligado; liga em Fisioterapia › Gestão', [
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-07'],
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-09'],
        ]],
        'UC-FLX-683' => ['Conselho da profissão conferido', 'atendimento', 'Sigilo', 'Só escreve no prontuário quem tem o conselho informado', 'pequena', ['saude'], '', [
            ['Modules/LinhaCuidado/Tests/Feature/ConselhoConferidoContratoTest.php', 'UC-LCPR-04'],
            ['Modules/LinhaCuidado/Tests/Feature/ConselhoConferidoContratoTest.php', 'UC-LCPR-05'],
        ]],
        'UC-FLX-684' => ['Link do paciente com prazo e PIN', 'atendimento', 'Sigilo', 'Expira, trava depois de PIN errado e pode ser cancelado', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioPortalAcessoTest.php', 'UC-FPP-02'],
            ['tests/Browser/Fisio/PortalBrowserTest.php', 'UC-FPP-02'],
            ['Modules/Fisio/Tests/Feature/FisioPortalAcessoTest.php', 'UC-FPP-03'],
            ['Modules/Fisio/Tests/Feature/FisioPortalLinkTest.php', 'UC-FPS-33'],
        ]],
        'UC-FLX-685' => ['Atestado, declaração e encaminhamento', 'atendimento', 'Documentos', 'Saem em PDF com o número do conselho', 'pequena', ['saude'], '', [
            ['Modules/Financeiro/Tests/Feature/BaixaPorDescontoTest.php', 'UC-FDC-01'],
            ['Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php', 'UC-FDC-01'],
            ['Modules/Financeiro/Tests/Feature/BaixaPorDescontoTest.php', 'UC-FDC-04'],
            ['Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php', 'UC-FDC-04'],
        ]],
        'UC-FLX-686' => ['Documento clínico com assinatura digital', 'atendimento', 'Documentos', 'Mudar depois de assinado invalida a assinatura', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioDocumentosClinicaTest.php', 'UC-FDC-11'],
            ['Modules/Fisio/Tests/Unit/AssinaturaPdfTest.php', 'UC-FDC-11'],
            ['Modules/LinhaCuidado/Tests/Feature/AssinaturaIcpBrasilContratoTest.php', 'C3-05'],
        ]],
        'UC-FLX-687' => ['Programa de exercícios em casa', 'atendimento', 'Fisioterapia', 'Leva séries, repetições e vídeo ou foto', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioProgramaEditorTest.php', 'UC-FPS-06'],
            ['Modules/Fisio/Tests/Feature/FisioBibliotecaMidiaTest.php', 'UC-FBI-05'],
        ]],
        'UC-FLX-688' => ['Exercício contraindicado', 'atendimento', 'Fisioterapia', 'Avisa antes de prescrever', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioProgramaEditorTest.php', 'UC-FPS-10'],
        ]],
        'UC-FLX-689' => ['Paciente marca o que fez e a dor', 'atendimento', 'Fisioterapia', 'A clínica vê quem parou', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioCheckinTest.php', 'UC-FPP-08'],
            ['Modules/Fisio/Tests/Feature/FisioPainelTest.php', 'UC-FPN-02'],
            ['Modules/Fisio/Tests/Unit/AdesaoCalculatorTest.php', 'UC-FPN-02'],
        ]],
        'UC-FLX-690' => ['Dor que piora', 'atendimento', 'Fisioterapia', 'Gera aviso ao fisioterapeuta', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioPainelTest.php', 'UC-FPN-03'],
            ['Modules/Fisio/Tests/Unit/AtencaoDetectorTest.php', 'UC-FPN-03'],
            ['Modules/Fisio/Tests/Feature/FisioCheckinTest.php', 'UC-FPN-04'],
            ['Modules/Fisio/Tests/Feature/FisioPainelTest.php', 'UC-FPN-04'],
        ]],
        'UC-FLX-691' => ['Anotação privada do psicólogo', 'atendimento', 'Psicologia', 'Não aparece para a equipe, o dono nem o suporte', 'pequena', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/ClinicaNiveisContratoTest.php', 'UC-CLIPAC-04'],
            ['Modules/LinhaCuidado/Tests/Feature/NotaPrivadaContinuaIlegivelContratoTest.php', 'C3-06'],
        ]],
        'UC-FLX-692' => ['Consulta atendida vira valor a receber', 'atendimento', 'Cobrança', 'Lança uma vez só', 'pequena', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-06'],
        ]],
        'UC-FLX-693' => ['Pacote de sessões', 'atendimento', 'Cobrança', 'O saldo baixa a cada sessão e não fica negativo', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-01'],
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-03'],
        ]],
        'UC-FLX-694' => ['Cancelar o pacote de sessões', 'atendimento', 'Cobrança', 'Devolve o saldo e estorna o que for devido', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-05'],
        ]],
        'UC-FLX-695' => ['Falta com aviso e falta sem aviso', 'atendimento', 'Cobrança', 'Com aviso não gasta sessão; sem aviso segue a regra da clínica', 'pequena', ['saude'], 'Nasce desligado; liga em Fisioterapia › Gestão', [
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-02'],
        ]],
        'UC-FLX-696' => ['Recibo do atendimento e Receita Saúde', 'atendimento', 'Cobrança', 'Separa o que falta informar e monta os dados', 'pequena', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioFiscalFilaTest.php', 'UC-FFI-01'],
            ['Modules/Fisio/Tests/Feature/FisioPlanosTest.php', 'UC-FFI-07'],
            ['Modules/Fisio/Tests/Feature/FisioLoteReceitaSaudeLayoutTest.php', 'UC-FFI-08'],
            ['Modules/Fisio/Tests/Feature/FisioLoteReceitaSaudeTest.php', 'UC-FFI-08'],
        ]],
        'UC-FLX-697' => ['Pagar a consulta em Pix, cartão ou dinheiro', 'atendimento', 'Cobrança', 'O recebimento baixa a consulta', 'pequena', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-06'],
        ]],
        'UC-FLX-698' => ['Agenda da equipe lado a lado', 'atendimento', 'Agenda', 'Mostra cada profissional e cada sala', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-04'],
        ]],
        'UC-FLX-699' => ['Sala ou equipamento já ocupado', 'atendimento', 'Agenda', 'Não recebe dois atendimentos juntos', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-04'],
        ]],
        'UC-FLX-700' => ['Turma com limite de vagas', 'atendimento', 'Agenda', 'Controla presença e lista de espera', 'media', ['saude'], '', [
            ['Modules/EducacaoFisica/Tests/Feature/EducacaoFisicaTurmasContratoTest.php', 'UC-EFA-08'],
        ]],
        'UC-FLX-701' => ['Vaga que abriu vai para a lista de espera', 'atendimento', 'Agenda', 'Oferece sem dar a mesma vaga a dois', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-11'],
        ]],
        'UC-FLX-702' => ['Paciente marca sozinho pela internet', 'atendimento', 'Agenda', 'Só nos horários que a clínica abriu', 'media', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioJornadaE1ContratoTest.php', 'UC-FPP-71'],
        ]],
        'UC-FLX-703' => ['Trocar o profissional que faltou', 'atendimento', 'Agenda', 'Passa a sessão a outro e mantém o histórico', 'media', ['saude'], 'Nasce desligado; liga em Fisioterapia › Gestão', [
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-06'],
        ]],
        'UC-FLX-704' => ['Plano de cuidado com vários profissionais', 'atendimento', 'Equipe', 'Tem metas e prazo de revisão', 'media', ['saude'], '', [
            ['Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoEquipeMetasContratoTest.php', 'UC-LCP-04'],
            ['Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoInstrumentosContratoTest.php', 'UC-LCP-09'],
        ]],
        'UC-FLX-705' => ['Passar o paciente a outro profissional', 'atendimento', 'Equipe', 'Vai com resumo e espera o aceite', 'media', ['saude'], '', [
            ['Modules/EducacaoFisica/Tests/Feature/EducacaoFisicaAcompanhamentoContratoTest.php', 'UC-EFA-02'],
        ]],
        'UC-FLX-706' => ['Cada profissão vê só o que precisa', 'atendimento', 'Equipe', 'O resto do prontuário fica fechado', 'media', ['saude'], '', [
            ['Modules/LinhaCuidado/Tests/Feature/ConselhoConferidoContratoTest.php', 'UC-LCPR-05'],
            ['Modules/Clinica/Tests/Feature/ClinicaNiveisContratoTest.php', 'UC-CLINEQ-01'],
        ]],
        'UC-FLX-707' => ['Profissional que sai da clínica', 'atendimento', 'Equipe', 'Perde o acesso na hora e os registros ficam', 'media', ['saude'], '', [
            ['Modules/LinhaCuidado/Tests/Feature/ProfissionalVariasAssociacoesContratoTest.php', 'UC-LCPR-03'],
            ['Modules/ServicoSocial/Tests/Feature/ServicoSocialSigilosoContratoTest.php', 'UC-SSC-03'],
        ]],
        'UC-FLX-708' => ['Paciente escolhe o que cada profissional vê', 'atendimento', 'Equipe', 'Pode retirar quando quiser', 'media', ['saude'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociadoJornadaCompletaContratoTest.php', 'UC-AMPROF-03'],
            ['Modules/Clinica/Tests/Feature/ClinicaCompartilhamentoContratoTest.php', 'UC-AMPROF-03'],
            ['Modules/Associacoes/Tests/Feature/AssociadoJornadaCompletaContratoTest.php', 'UC-AMPROF-04'],
            ['Modules/Clinica/Tests/Feature/ClinicaCompartilhamentoContratoTest.php', 'UC-AMPROF-04'],
        ]],
        'UC-FLX-709' => ['Prontuário próprio de cada profissão', 'atendimento', 'Prontuário', 'Médico, nutrição, terapia ocupacional, educação física e serviço social', 'media', ['saude'], '', [
            ['Modules/Medicina/Tests/Feature/MedicinaProntuarioContratoTest.php', 'UC-MEDP-01'],
            ['Modules/Nutricao/Tests/Feature/NutricaoProntuarioContratoTest.php', 'UC-NUTP-02'],
            ['Modules/TerapiaOcupacional/Tests/Feature/TerapiaOcupacionalProntuarioContratoTest.php', 'UC-TOP-02'],
        ]],
        'UC-FLX-710' => ['Laudo feito por vários profissionais', 'atendimento', 'Prontuário', 'Cada um assina a sua parte', 'media', ['saude'], '', [
            ['Modules/ServicoSocial/Tests/Feature/ServicoSocialLaudoConjuntoContratoTest.php', 'UC-SSL-02'],
            ['Modules/ServicoSocial/Tests/Feature/ServicoSocialLaudoConjuntoContratoTest.php', 'UC-SSL-04'],
        ]],
        'UC-FLX-711' => ['Plano alimentar', 'atendimento', 'Prontuário', 'Calcula pela tabela de alimentos', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Nutricao/Tests/Feature/NutricaoCalculoDoPlanoTest.php', 'UC-NUTC-01'],
        ]],
        'UC-FLX-712' => ['Modelos de anamnese e evolução da clínica', 'atendimento', 'Prontuário', 'A própria clínica edita', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-19'],
        ]],
        'UC-FLX-713' => ['Repasse ao profissional', 'atendimento', 'Cobrança', 'Por porcentagem ou valor, conferido em cada atendimento', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-09'],
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-29'],
        ]],
        'UC-FLX-714' => ['Glosa do convênio', 'atendimento', 'Cobrança', 'Registra a recusa e o recurso', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-10'],
        ]],
        'UC-FLX-715' => ['Pacote vencido ou acabando', 'atendimento', 'Cobrança', 'Avisa e renova pela venda', 'media', ['saude'], 'Nasce desligado; liga em Fisioterapia › Gestão', [
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-04'],
        ]],
        'UC-FLX-716' => ['Paciente que falta muito ou deve', 'atendimento', 'Cobrança', 'Aparece na agenda para a recepção', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-08'],
        ]],
        'UC-FLX-717' => ['Fechamento do dia da clínica', 'atendimento', 'Cobrança', 'Soma por profissional e por forma de pagamento', 'media', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-06'],
        ]],
        'UC-FLX-718' => ['Painel da clínica', 'atendimento', 'Gestão', 'Mostra ocupação, faltas, pacientes ativos e abandono', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-16'],
        ]],
        'UC-FLX-719' => ['Material usado no atendimento', 'atendimento', 'Gestão', 'Baixa o estoque e avisa a validade', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-14'],
        ]],
        'UC-FLX-720' => ['Pesquisa de satisfação do paciente', 'atendimento', 'Gestão', 'Pergunta depois do atendimento', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-12'],
        ]],
        'UC-FLX-721' => ['Atendimento por vídeo', 'atendimento', 'Teleconsulta', 'Pede o termo aceito e registra no prontuário', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-13'],
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-33'],
        ]],
        'UC-FLX-722' => ['Rascunho da evolução por ditado ou IA', 'atendimento', 'Automação', 'Só vale depois de revisado', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-20'],
        ]],
        'UC-FLX-723' => ['IA da clínica dentro do limite', 'atendimento', 'Automação', 'Não manda nome nem CPF do paciente para fora', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-20'],
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-32'],
        ]],
        'UC-FLX-724' => ['Resumo do histórico antes da consulta', 'atendimento', 'Automação', 'Junta o que já está no prontuário', 'media', ['saude'], '', [
            ['Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoDossieContratoTest.php', 'UC-DOS-01'],
            ['Modules/LinhaCuidado/Tests/Feature/LinhaCuidadoDossieContratoTest.php', 'UC-DOS-03'],
        ]],
        'UC-FLX-725' => ['Paciente que sumiu', 'atendimento', 'Automação', 'Entra numa lista com a mensagem pronta para a clínica enviar', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-16'],
        ]],
        'UC-FLX-726' => ['Várias unidades com paciente único', 'atendimento', 'Rede', 'Cada unidade tem a sua agenda', 'grande', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-16'],
        ]],
        'UC-FLX-727' => ['Números de todas as unidades', 'atendimento', 'Rede', 'O gestor vê os totais sem abrir prontuário', 'grande', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-16'],
        ]],
        'UC-FLX-728' => ['Levar o histórico para outra clínica', 'atendimento', 'Rede', 'Só com a ordem do paciente, em formato FHIR', 'grande', ['saude'], '', [
            ['Modules/NucleoPaciente/Tests/Feature/NpTransferenciaTest.php', 'US-NP-007'],
            ['Modules/NucleoPaciente/Tests/Feature/NpCaixaEntradaTest.php', 'UC-NPR-05'],
        ]],
        'UC-FLX-729' => ['Central de marcação', 'atendimento', 'Rede', 'Organiza a fila e mede o tempo de resposta', 'grande', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-15'],
        ]],
        'UC-FLX-730' => ['Relatório de acessos ao prontuário', 'atendimento', 'Segurança', 'Serve ao encarregado de dados', 'grande', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-17'],
            ['Modules/Fisio/Tests/Feature/GestaoDaFisioterapiaTest.php', 'UC-FGES-10'],
        ]],
        'UC-FLX-731' => ['Pedido do titular dos dados', 'atendimento', 'Segurança', 'Atende acesso, correção e exportação no prazo', 'grande', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-18'],
        ]],
        'UC-FLX-732' => ['Dois profissionais no mesmo prontuário', 'atendimento', 'Segurança', 'Um não apaga o trabalho do outro', 'grande', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-24'],
        ]],
        'UC-FLX-733' => ['Agenda com 20 mil pacientes', 'atendimento', 'Escala', 'A lista e a busca seguem rápidas', 'grande', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-25'],
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-27'],
            ['Modules/Fisio/Tests/Feature/FisioPacienteCrudTest.php', 'UC-FPI-23'],
        ]],
        'UC-FLX-734' => ['Importar pacientes de outro sistema', 'atendimento', 'Escala', 'Mostra a prévia e não repete', 'grande', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-21'],
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-34'],
        ]],
        'UC-FLX-735' => ['Estudo com pacientes', 'atendimento', 'Pesquisa', 'Pede consentimento próprio e usa dado sem identificação', 'grande', ['saude'], '', [
            ['Modules/Fisio/Tests/Feature/FisioEstudoTest.php', 'UC-FES-02'],
            ['Modules/Fisio/Tests/Feature/FisioExportacaoEstudoTest.php', 'UC-FES-13'],
        ]],
        'UC-FLX-736' => ['Estorno que chega ao repasse', 'atendimento', 'Dinheiro', 'Desconta do profissional, e receber de novo não dobra', 'media', ['saude'], 'Nasce desligado; liga em Clínica › Gestão › Funções', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-29'],
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-30'],
        ]],
        'UC-FLX-737' => ['O mesmo paciente duas vezes na mesma hora', 'atendimento', 'Agenda', 'Recusa a marcação igual', 'media', ['saude'], '', [
            ['Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php', 'UC-CLIGES-35'],
        ]],
        'UC-FLX-738' => ['Do cadastro pelo QR à prestação de contas', 'atendimento', 'Percurso completo', 'Cadastro, mensalidade recebida, projeto e contas, numa demonstração inteira', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/JornadaAssociacaoTest.php', 'UC-ASSJOR-01'],
        ]],
        'UC-FLX-739' => ['Cadastrar associado sem repetir', 'atendimento', 'Associado', 'Compara CPF, telefone e nome antes de criar', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php', 'UC-ASSOCI-01'],
            ['Modules/Associacoes/Tests/Feature/CadastroPeloLinkE1ContratoTest.php', 'UC-ACAD-06'],
        ]],
        'UC-FLX-740' => ['Pessoa se cadastra pelo link ou QR', 'atendimento', 'Associado', 'A diretoria aprova', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-03'],
        ]],
        'UC-FLX-741' => ['Importar associados de planilha', 'atendimento', 'Associado', 'Mostra a prévia e não repete quem já existe', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php', 'UC-IMPORT-01'],
        ]],
        'UC-FLX-742' => ['Categorias de associado', 'atendimento', 'Associado', 'Cada uma com direitos e valor próprios', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-08'],
        ]],
        'UC-FLX-743' => ['Carteirinha com QR', 'atendimento', 'Associado', 'Confere se a pessoa está ativa', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php', 'UC-AMB-11'],
        ]],
        'UC-FLX-744' => ['Carteirinha vencida', 'atendimento', 'Associado', 'Mostra quando o associado saiu ou deixou de pagar, conforme a regra', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-13'],
        ]],
        'UC-FLX-745' => ['Pedido de desligamento', 'atendimento', 'Associado', 'Encerra a cobrança e mantém o histórico', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-04'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-11'],
        ]],
        'UC-FLX-746' => ['Área do associado', 'atendimento', 'Associado', 'Mostra dados, mensalidade, documentos e avisos', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php', 'UC-AMB-04'],
            ['Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php', 'UC-AMB-29'],
        ]],
        'UC-FLX-747' => ['Consentimento do associado por finalidade', 'atendimento', 'Associado', 'A retirada vale na hora', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php', 'UC-ASSOCI-08'],
            ['Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php', 'UC-AMB-05'],
        ]],
        'UC-FLX-748' => ['Mensalidade de todos os ativos', 'atendimento', 'Mensalidade', 'Gera uma vez por mês, sem repetir', 'pequena', ['associacao'], '', [
            ['tests/Feature/Concorrencia/CliquesJuntosTest.php', 'UC-JUNTOS-03'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-35'],
        ]],
        'UC-FLX-749' => ['Isento e desconto social', 'atendimento', 'Mensalidade', 'Não recebem cobrança errada', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-08'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-10'],
        ]],
        'UC-FLX-750' => ['Receber a mensalidade', 'atendimento', 'Mensalidade', 'Baixa em Pix, dinheiro ou boleto e dá recibo', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-07'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-38'],
        ]],
        'UC-FLX-751' => ['Associados em atraso', 'atendimento', 'Mensalidade', 'Lista com a mensagem pronta para enviar', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-27'],
        ]],
        'UC-FLX-752' => ['Mensalidade no Financeiro', 'atendimento', 'Mensalidade', 'Entra uma vez só, com o mesmo valor', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociacoesMensalidadeContratoTest.php', 'UC-ASSOCI-12'],
        ]],
        'UC-FLX-753' => ['Mudar o valor da mensalidade', 'atendimento', 'Mensalidade', 'Vale para os próximos meses e não mexe nos já lançados', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-09'],
        ]],
        'UC-FLX-754' => ['Cargos e mandato da diretoria', 'atendimento', 'Diretoria', 'Avisa antes de vencer', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-32'],
        ]],
        'UC-FLX-755' => ['Ata em modelo', 'atendimento', 'Diretoria', 'Guarda a presença e a versão assinada', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php', 'UC-ASSOCG-03'],
        ]],
        'UC-FLX-756' => ['Documentos da entidade', 'atendimento', 'Diretoria', 'Mostra a validade e avisa', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php', 'UC-ASSOCD-09'],
            ['Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php', 'UC-ASSOCD-11'],
        ]],
        'UC-FLX-757' => ['Convocar assembleia', 'atendimento', 'Diretoria', 'Leva pauta, prazo do estatuto e quem pode votar', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-18'],
        ]],
        'UC-FLX-758' => ['Votação da assembleia', 'atendimento', 'Diretoria', 'Um voto por associado, com apuração conferível', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-21'],
        ]],
        'UC-FLX-759' => ['Atividade com lista de presença', 'atendimento', 'Atividade', 'Gera o relatório', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociacoesAtividadesContratoTest.php', 'UC-ASSOCA-01'],
            ['Modules/Associacoes/Tests/Feature/AssociacoesAtividadesContratoTest.php', 'UC-ASSOCA-02'],
            ['Modules/Associacoes/Tests/Feature/AssociacoesAtividadesContratoTest.php', 'UC-ASSOCA-03'],
        ]],
        'UC-FLX-760' => ['Evento com inscrição', 'atendimento', 'Atividade', 'Respeita o limite de vagas', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-24'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-25'],
        ]],
        'UC-FLX-761' => ['Cadastrar projeto', 'atendimento', 'Captação', 'Leva proponente, objetivo, prazo e valor', 'pequena', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php', 'UC-CAPTP-01'],
            ['Modules/Captacao/Tests/Feature/CaptacaoFontesProjetosContratoTest.php', 'UC-CAPTP-02'],
        ]],
        'UC-FLX-762' => ['Editais e fontes de recurso', 'atendimento', 'Captação', 'Mostra a data limite e avisa', 'pequena', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-09'],
        ]],
        'UC-FLX-763' => ['O que a associação já pode pedir', 'atendimento', 'Captação', 'Diz o que falta, pelo tempo de CNPJ e pelos documentos', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php', 'UC-PAINEL-05'],
            ['Modules/Ponto/Tests/Feature/PontoDashboardContratoTest.php', 'UC-PAINEL-05'],
            ['Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php', 'UC-ENTDOS-02'],
        ]],
        'UC-FLX-764' => ['Receber doação', 'atendimento', 'Captação', 'Registra e dá recibo', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-29'],
        ]],
        'UC-FLX-765' => ['Dinheiro do projeto separado', 'atendimento', 'Dinheiro', 'Não se mistura com o da associação', 'pequena', ['associacao'], 'Nasce desligado; liga em Projetos › Gestão › Funções', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-05'],
        ]],
        'UC-FLX-766' => ['Despesa do projeto', 'atendimento', 'Dinheiro', 'Só entra com nota, comprovante e item do plano', 'pequena', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-04'],
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-12'],
        ]],
        'UC-FLX-767' => ['Prestação de contas do projeto', 'atendimento', 'Dinheiro', 'O PDF fecha com o que foi lançado', 'pequena', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php', 'UC-CAPTC-08'],
        ]],
        'UC-FLX-768' => ['Entradas, saídas e saldo do mês', 'atendimento', 'Dinheiro', 'Resumo para mostrar aos associados', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-26'],
        ]],
        'UC-FLX-769' => ['Associado de outra associação', 'atendimento', 'Sigilo', 'Não aparece, nem os documentos dele', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php', 'UC-INICIO-04'],
            ['Modules/Associacoes/Tests/Feature/AssociacoesTelaContratoTest.php', 'UC-ASSOC-03'],
        ]],
        'UC-FLX-770' => ['Dado de saúde do associado', 'atendimento', 'Sigilo', 'A diretoria só vê com autorização', 'pequena', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AssociadoJornadaCompletaContratoTest.php', 'UC-AMB-13'],
            ['Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php', 'UC-AMB-13'],
            ['Modules/Associacoes/Tests/Feature/AssociacoesAtividadesContratoTest.php', 'UC-ASSOCA-07'],
        ]],
        'UC-FLX-771' => ['Quem sai da diretoria', 'atendimento', 'Sigilo', 'Perde o acesso que tinha pelo cargo', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-32'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-40'],
        ]],
        'UC-FLX-772' => ['Perfis de acesso da associação', 'atendimento', 'Associado', 'Secretaria, tesouraria, projetos e saúde', 'media', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-33'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-41'],
        ]],
        'UC-FLX-773' => ['Exclusão de associado', 'atendimento', 'Associado', 'Registra motivo, defesa e recurso', 'media', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-14'],
        ]],
        'UC-FLX-774' => ['Dependentes do associado', 'atendimento', 'Associado', 'Ficam ligados ao titular', 'media', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-15'],
        ]],
        'UC-FLX-775' => ['Separar associados para um comunicado', 'atendimento', 'Associado', 'Por cidade, situação ou interesse', 'media', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-16'],
        ]],
        'UC-FLX-776' => ['Mensalidade por boleto ou Pix automático', 'atendimento', 'Mensalidade', 'Baixa sozinha, uma vez só', 'media', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-37'],
        ]],
        'UC-FLX-777' => ['Acordo de mensalidades atrasadas', 'atendimento', 'Mensalidade', 'As parcelas somam o valor certo', 'media', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-12'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-39'],
            ['tests/Feature/Concorrencia/CliquesJuntosTest.php', 'UC-JUNTOS-05'],
        ]],
        'UC-FLX-778' => ['Reativar quem saiu', 'atendimento', 'Mensalidade', 'Mantém o histórico e não cobra o período fora', 'media', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-05'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-06'],
        ]],
        'UC-FLX-779' => ['Previsão de receita e inadimplência', 'atendimento', 'Mensalidade', 'Mostra o que deve entrar no mês', 'media', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-27'],
        ]],
        'UC-FLX-780' => ['Assembleia pela internet', 'atendimento', 'Diretoria', 'Tem presença, voto e ata', 'media', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-22'],
        ]],
        'UC-FLX-781' => ['Quórum e segunda convocação', 'atendimento', 'Diretoria', 'Calcula pelos associados aptos', 'media', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-19'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-20'],
        ]],
        'UC-FLX-782' => ['Conselho fiscal aprova as contas', 'atendimento', 'Diretoria', 'Registra quem e quando', 'media', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-28'],
        ]],
        'UC-FLX-783' => ['Frequência do beneficiário', 'atendimento', 'Atividade', 'Conta por oficina e por meta do projeto', 'media', ['associacao'], 'Nasce desligado; liga em Projetos › Gestão › Funções', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-07'],
        ]],
        'UC-FLX-784' => ['Voluntário', 'atendimento', 'Atividade', 'Guarda termo, horas e certificado', 'media', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-30'],
        ]],
        'UC-FLX-785' => ['Emenda parlamentar', 'atendimento', 'Captação', 'Acompanha da indicação ao pagamento, com pendências e prazo', 'media', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoEmendasContratoTest.php', 'UC-CAPTE-03'],
            ['Modules/Captacao/Tests/Feature/CaptacaoEmendasContratoTest.php', 'UC-CAPTE-04'],
        ]],
        'UC-FLX-786' => ['Exigências do edital', 'atendimento', 'Captação', 'Anexa o arquivo de cada uma e mostra o que falta', 'media', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php', 'UC-CAPTG-04'],
            ['Modules/Captacao/Tests/Feature/CaptacaoGestaoProjetoContratoTest.php', 'UC-CAPTG-09'],
        ]],
        'UC-FLX-787' => ['Plano de trabalho do projeto', 'atendimento', 'Captação', 'Compara o previsto com o realizado', 'media', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php', 'UC-CAPTC-01'],
            ['Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php', 'UC-CAPTC-06'],
        ]],
        'UC-FLX-788' => ['Remanejar valor entre itens do plano', 'atendimento', 'Captação', 'Pede aprovação e guarda o histórico', 'media', ['associacao'], 'Nasce desligado; liga em Projetos › Gestão › Funções', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-02'],
        ]],
        'UC-FLX-789' => ['Doador de todo mês', 'atendimento', 'Captação', 'Avisa a falha e dá o recibo anual', 'media', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-29'],
        ]],
        'UC-FLX-790' => ['Aporte aprovado', 'atendimento', 'Captação', 'Vira título a receber uma vez só', 'media', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-06'],
        ]],
        'UC-FLX-791' => ['Resultado por projeto', 'atendimento', 'Dinheiro', 'Mostra recebido, gasto, saldo e a devolver', 'media', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-08'],
        ]],
        'UC-FLX-792' => ['Despesa acima do item do plano', 'atendimento', 'Dinheiro', 'Avisa ou barra', 'media', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-04'],
        ]],
        'UC-FLX-793' => ['Estornar despesa do projeto', 'atendimento', 'Dinheiro', 'O saldo volta e o estorno fica no relatório', 'media', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php', 'UC-CAPTC-05'],
            ['Modules/Captacao/Tests/Feature/CaptacaoPrestacaoContratoTest.php', 'UC-CAPTC-06'],
        ]],
        'UC-FLX-794' => ['Avisos de prazo da associação', 'atendimento', 'Automação', 'Edital, certidão, mandato e prestação de contas', 'media', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-32'],
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-09'],
        ]],
        'UC-FLX-795' => ['IA ajuda a escrever o projeto', 'atendimento', 'Automação', 'Entrega sempre como rascunho', 'media', ['associacao'], 'Nasce desligado; liga em Projetos › Gestão › Funções', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-11'],
        ]],
        'UC-FLX-796' => ['Página de transparência', 'atendimento', 'Automação', 'Publica o que a lei pede', 'media', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-32'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-42'],
        ]],
        'UC-FLX-797' => ['Federação vê só números somados', 'atendimento', 'Rede', 'Nenhum nome de associado aparece', 'grande', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/AgregadoDaPlataformaContratoTest.php', 'UC-PAINEL-06'],
            ['Modules/Ponto/Tests/Feature/PontoDashboardContratoTest.php', 'UC-PAINEL-06'],
            ['Modules/Associacoes/Tests/Feature/AgregadoDaPlataformaContratoTest.php', 'UC-PAINEL-08'],
            ['Modules/Ponto/Tests/Feature/PontoDashboardContratoTest.php', 'UC-PAINEL-08'],
        ]],
        'UC-FLX-798' => ['Contribuição da associação filiada', 'atendimento', 'Rede', 'Lança o valor devido à rede', 'grande', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-31'],
        ]],
        'UC-FLX-799' => ['Rateio de despesa entre projetos', 'atendimento', 'Rede', 'Divide a despesa comum sem sobrar centavo', 'grande', ['associacao'], 'Nasce desligado; liga em Projetos › Gestão › Funções', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-03'],
        ]],
        'UC-FLX-800' => ['Indicadores de impacto', 'atendimento', 'Rede', 'Por período e por financiador', 'grande', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-08'],
        ]],
        'UC-FLX-801' => ['Histórico de mudanças da associação', 'atendimento', 'Segurança', 'Diz quem mudou valor, documento ou associado', 'grande', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-34'],
        ]],
        'UC-FLX-802' => ['Mensalidade de 10 mil associados', 'atendimento', 'Escala', 'Gera sem travar nem repetir', 'grande', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-35'],
        ]],
        'UC-FLX-803' => ['Lista com 10 mil associados', 'atendimento', 'Escala', 'Tem página, filtro e exportação', 'grande', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-16'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-36'],
        ]],
        'UC-FLX-804' => ['Prestação de contas com centenas de despesas', 'atendimento', 'Escala', 'Fecha centavo por centavo', 'grande', ['associacao'], '', [
            ['Modules/Captacao/Tests/Feature/CaptacaoExecucaoContratoTest.php', 'UC-CAPTX-10'],
        ]],
        'UC-FLX-805' => ['Eleição com chapas', 'atendimento', 'Eleição', 'Voto secreto e resultado conferível', 'grande', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-22'],
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-23'],
        ]],
        'UC-FLX-806' => ['Cargo da diretoria ligado ao usuário', 'atendimento', 'Diretoria', 'O acesso acompanha o cargo da pessoa', 'pequena', ['associacao'], 'Nasce desligado; liga em Associações › Gestão › Funções', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-40'],
        ]],
        'UC-FLX-807' => ['Saldo da associação sem o dinheiro dos projetos', 'atendimento', 'Dinheiro', 'Mostra os dois separados', 'media', ['associacao'], '', [
            ['Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php', 'UC-ASSOCV-43'],
        ]],
        'UC-FLX-808' => ['Do primeiro contato ao honorário recebido', 'atendimento', 'Percurso completo', 'Conflito, caso, prazo, honorário e pagamento, numa demonstração inteira', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JornadaEscritorioTest.php', 'UC-JURJOR-01'],
        ]],
        'UC-FLX-809' => ['Cadastrar cliente e parte contrária', 'atendimento', 'Cliente', 'Não repete quem já existe', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-04'],
        ]],
        'UC-FLX-810' => ['Conflito de interesse', 'atendimento', 'Cliente', 'Avisa antes de abrir o caso com a mesma pessoa dos dois lados', 'pequena', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-04'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-40'],
        ]],
        'UC-FLX-811' => ['Pré-cadastro do cliente pelo link', 'atendimento', 'Cliente', 'Recebe os dados e os documentos', 'pequena', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-33'],
        ]],
        'UC-FLX-812' => ['Cadastrar processo', 'atendimento', 'Processo', 'Confere o número CNJ e guarda vara, partes, valor e responsável', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-03'],
        ]],
        'UC-FLX-813' => ['Processo repetido', 'atendimento', 'Processo', 'O mesmo número não entra duas vezes', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-03'],
        ]],
        'UC-FLX-814' => ['Caso sem processo', 'atendimento', 'Processo', 'Serve a consulta, administrativo e INSS', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoEscritorioContratoTest.php', 'UC-ESCRIT-03'],
        ]],
        'UC-FLX-815' => ['Histórico do caso', 'atendimento', 'Processo', 'Mostra os andamentos lançados à mão, em ordem', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-06'],
        ]],
        'UC-FLX-816' => ['Recurso e incidente', 'atendimento', 'Processo', 'Ficam ligados ao processo principal', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-03'],
        ]],
        'UC-FLX-817' => ['Prazo em dias úteis', 'atendimento', 'Prazo', 'Pula sábado, domingo e feriado', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoCnisPrazosContratoTest.php', 'US-JURIDICO-005 · prazo processual em dias úteis'],
        ]],
        'UC-FLX-818' => ['Recesso de 20/12 a 20/01', 'atendimento', 'Prazo', 'Suspende o prazo', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoCnisPrazosContratoTest.php', 'US-JURIDICO-005 · prazo processual em dias úteis'],
        ]],
        'UC-FLX-819' => ['Começo e vencimento do prazo', 'atendimento', 'Prazo', 'Exclui o primeiro dia e passa o vencimento para o próximo dia útil', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoCnisPrazosContratoTest.php', 'US-JURIDICO-005 · prazo administrativo em dias corridos passa'],
            ['Modules/Juridico/Tests/Feature/JuridicoCnisPrazosContratoTest.php', 'US-JURIDICO-005 · prazo processual em dias úteis'],
        ]],
        'UC-FLX-820' => ['Prazo pelo Diário eletrônico', 'atendimento', 'Prazo', 'Conta a publicação no dia útil seguinte à disponibilização', 'pequena', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-18'],
        ]],
        'UC-FLX-821' => ['Prazo administrativo', 'atendimento', 'Prazo', 'Conta em dias corridos', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoCasoContratoTest.php', 'UC-JURC-07'],
            ['Modules/Juridico/Tests/Feature/JuridicoCnisPrazosContratoTest.php', 'US-JURIDICO-005 · prazo administrativo em dias corridos'],
        ]],
        'UC-FLX-822' => ['Feriado do estado e do município', 'atendimento', 'Prazo', 'Entra na conta do prazo', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-07'],
        ]],
        'UC-FLX-823' => ['Aviso antes do prazo', 'atendimento', 'Prazo', 'Vai ao responsável até alguém marcar como cumprido', 'pequena', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-11'],
        ]],
        'UC-FLX-824' => ['Prazo vencido e não cumprido', 'atendimento', 'Prazo', 'Fica no topo da lista e não some', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoEscritorioContratoTest.php', 'UC-ESCRIT-04'],
        ]],
        'UC-FLX-825' => ['Cumprir o prazo', 'atendimento', 'Prazo', 'Guarda quem, quando e o comprovante', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-08'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-09'],
        ]],
        'UC-FLX-826' => ['Audiência e perícia', 'atendimento', 'Agenda', 'Leva local, link e o aviso ao cliente', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-12'],
        ]],
        'UC-FLX-827' => ['Compromissos do escritório', 'atendimento', 'Agenda', 'Aparecem no calendário', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-12'],
        ]],
        'UC-FLX-828' => ['Documentos por caso', 'atendimento', 'Documento', 'Guarda com tipo e busca', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoEscritorioContratoTest.php', 'UC-ESCAS-07'],
        ]],
        'UC-FLX-829' => ['Procuração e contrato por modelo', 'atendimento', 'Documento', 'Preenche com os dados do caso', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoCasoContratoTest.php', 'UC-JURC-05'],
        ]],
        'UC-FLX-830' => ['Conferir assinatura ICP-Brasil', 'atendimento', 'Documento', 'Diz se a assinatura vale', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoCasoContratoTest.php', 'UC-JURC-06'],
        ]],
        'UC-FLX-831' => ['Dossiê do caso', 'atendimento', 'Documento', 'Sai num PDF, com a versão guardada', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/Escritorio/DossieContratoTest.php', 'UC-ESCDOS-02'],
        ]],
        'UC-FLX-832' => ['Contrato de honorários', 'atendimento', 'Honorário', 'Aceita valor fixo, por mês, por êxito ou por hora', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-23'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-24'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-25'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-26'],
        ]],
        'UC-FLX-833' => ['Parcelas do honorário', 'atendimento', 'Honorário', 'Entram no Financeiro uma vez e somam o contrato', 'pequena', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-23'],
        ]],
        'UC-FLX-834' => ['Honorário de êxito', 'atendimento', 'Honorário', 'Calcula sobre o que o cliente recebeu, com o limite do contrato', 'pequena', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-25'],
        ]],
        'UC-FLX-835' => ['Despesa do caso a reembolsar', 'atendimento', 'Honorário', 'Cobra do cliente', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-27'],
        ]],
        'UC-FLX-836' => ['Dinheiro do cliente', 'atendimento', 'Honorário', 'Fica separado, com prestação de contas ao encerrar', 'pequena', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-28'],
        ]],
        'UC-FLX-837' => ['Caso de outro escritório', 'atendimento', 'Sigilo', 'Não aparece, nem documento nem cliente', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoEscritorioContratoTest.php', 'UC-ESCAS-01'],
            ['Modules/Juridico/Tests/Feature/Escritorio/GestaoContratoTest.php', 'UC-ESCAUD-00'],
        ]],
        'UC-FLX-838' => ['Caso sigiloso', 'atendimento', 'Sigilo', 'Só aparece para quem está nele, também na busca', 'pequena', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-13'],
        ]],
        'UC-FLX-839' => ['Acesso ao caso e ao documento', 'atendimento', 'Sigilo', 'Fica registrado', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoConsentimentoContratoTest.php', 'UC-JUR-03'],
            ['Modules/Juridico/Tests/Feature/Escritorio/DossieContratoTest.php', 'UC-ESCDOS-03'],
        ]],
        'UC-FLX-840' => ['Documento de saúde do cliente', 'atendimento', 'Sigilo', 'O cliente autoriza cada um e pode retirar', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoCasoContratoTest.php', 'UC-JURC-01'],
            ['Modules/Juridico/Tests/Feature/JuridicoAssociadoAppContratoTest.php', 'UC-JURP-04'],
        ]],
        'UC-FLX-841' => ['Ler o CNIS', 'atendimento', 'Previdenciário', 'Mostra os vínculos e o que não foi lido', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/JuridicoCasoContratoTest.php', 'UC-JURC-03'],
            ['Modules/Juridico/Tests/Feature/JuridicoCnisPrazosContratoTest.php', 'US-JURIDICO-004'],
        ]],
        'UC-FLX-842' => ['Tempo e valor do benefício', 'atendimento', 'Previdenciário', 'Calcula e mostra a memória de cálculo', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Unit/Calculo/CalculoCasosReferenciaTest.php', 'CALC-NN'],
            ['Modules/Juridico/Tests/Unit/Calculo/CalculoPropriedadesTest.php', 'CALC-P3'],
        ]],
        'UC-FLX-843' => ['Índice ou tabela vencida', 'atendimento', 'Previdenciário', 'Avisa ou para a conta', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Unit/Calculo/ValidadeDosDadosTest.php', 'CALC-V1'],
            ['Modules/Juridico/Tests/Unit/Calculo/ValidadeDosDadosTest.php', 'CALC-V2'],
            ['Modules/Juridico/Tests/Unit/Calculo/ValidadeDosDadosTest.php', 'CALC-V3'],
            ['Modules/Juridico/Tests/Unit/Calculo/ValidadeDosDadosTest.php', 'CALC-V4'],
            ['Modules/Juridico/Tests/Unit/Calculo/ValidadeDosDadosTest.php', 'CALC-V5'],
            ['Modules/Juridico/Tests/Unit/Calculo/ValidadeDosDadosTest.php', 'CALC-V6'],
        ]],
        'UC-FLX-844' => ['Buscar processos pela OAB ou pelo número', 'atendimento', 'Processo', 'Traz o que o Diário publicou', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-18'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-19'],
        ]],
        'UC-FLX-845' => ['Andamento novo do tribunal', 'atendimento', 'Processo', 'Entra sozinho, sem repetir', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-21'],
        ]],
        'UC-FLX-846' => ['Publicação do Diário', 'atendimento', 'Processo', 'Vira tarefa de tratar, sem perder nenhuma', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-18'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-19'],
        ]],
        'UC-FLX-847' => ['Quadro do escritório', 'atendimento', 'Processo', 'Mostra os casos por etapa', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-22'],
        ]],
        'UC-FLX-848' => ['Distribuir casos e prazos', 'atendimento', 'Equipe', 'Passa ao substituto na ausência do responsável', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-11'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-17'],
        ]],
        'UC-FLX-849' => ['Prazo com dupla conferência', 'atendimento', 'Equipe', 'Só fecha depois de outra pessoa conferir', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-10'],
        ]],
        'UC-FLX-850' => ['Advogado que sai do escritório', 'atendimento', 'Equipe', 'Perde o acesso e os prazos vão para outro', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-17'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-41'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-43'],
        ]],
        'UC-FLX-851' => ['Estagiário', 'atendimento', 'Equipe', 'Vê e prepara, mas não encerra prazo nem caso', 'media', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-16'],
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-42'],
        ]],
        'UC-FLX-852' => ['Horas trabalhadas no caso', 'atendimento', 'Equipe', 'Viram cobrança', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-26'],
        ]],
        'UC-FLX-853' => ['Honorário mensal', 'atendimento', 'Honorário', 'Cobra todo mês, sem repetir', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-24'],
        ]],
        'UC-FLX-854' => ['Honorário vencido', 'atendimento', 'Honorário', 'Avisa, sem protesto da fatura', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-23'],
        ]],
        'UC-FLX-855' => ['Dividir o honorário entre advogados', 'atendimento', 'Honorário', 'Segue a parte de cada um no caso', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-29'],
        ]],
        'UC-FLX-856' => ['Resultado por caso e por cliente', 'atendimento', 'Honorário', 'Compara o recebido com o gasto', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-29'],
        ]],
        'UC-FLX-857' => ['Versões da peça', 'atendimento', 'Documento', 'A anterior nunca se perde', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-30'],
        ]],
        'UC-FLX-858' => ['Encerrar o caso', 'atendimento', 'Documento', 'Registra o resultado e exporta tudo', 'media', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/Escritorio/EncerramentoContratoTest.php', 'UC-ESCAS-09'],
            ['Modules/Juridico/Tests/Feature/Escritorio/EncerramentoContratoTest.php', 'UC-ESCAS-10'],
        ]],
        'UC-FLX-859' => ['Cliente acompanha o caso pelo link', 'atendimento', 'Cliente', 'Lê em linguagem simples', 'media', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-32'],
        ]],
        'UC-FLX-860' => ['Mensagem de andamento ao cliente', 'atendimento', 'Cliente', 'Fica pronta para o advogado enviar', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-06'],
        ]],
        'UC-FLX-861' => ['Prova por quesito', 'atendimento', 'Prova', 'Mostra a lacuna e o que falta pedir', 'media', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/Escritorio/LacunasContratoTest.php', 'UC-ESQUE-05'],
            ['Modules/Juridico/Tests/Feature/JuridicoEscritorioContratoTest.php', 'UC-ESCAS-03'],
        ]],
        'UC-FLX-862' => ['Documento lido por OCR', 'atendimento', 'Prova', 'É rascunho até o advogado conferir', 'media', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/Escritorio/ProvasOcrContratoTest.php', 'UC-ESPROV-02'],
            ['Modules/Juridico/Tests/Feature/Escritorio/ProvasOcrContratoTest.php', 'UC-ESPROV-04'],
        ]],
        'UC-FLX-863' => ['Rascunho de peça por IA', 'atendimento', 'Automação', 'Cita a fonte e só vale depois de aceito', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-31'],
        ]],
        'UC-FLX-864' => ['IA do escritório com limite', 'atendimento', 'Automação', 'Limita por empresa e usa provedor que não treina com o conteúdo', 'media', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/Escritorio/QuesitosContratoTest.php', 'UC-ESQUE-07'],
            ['Modules/Jana/Tests/Feature/LimiteDeIaTest.php', 'UC-IALIM-01'],
        ]],
        'UC-FLX-865' => ['Próximo passo do caso', 'atendimento', 'Automação', 'Nasce ao mudar a etapa', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-22'],
        ]],
        'UC-FLX-866' => ['Painel do escritório', 'atendimento', 'Gestão', 'Mostra prazos, casos por etapa, tempo parado e carteira', 'media', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-22'],
        ]],
        'UC-FLX-867' => ['Importar mil processos', 'atendimento', 'Processo', 'Mostra a prévia e não repete', 'grande', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-35'],
        ]],
        'UC-FLX-868' => ['Valor em risco do caso', 'atendimento', 'Processo', 'Separa provável, possível e remoto', 'grande', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-35'],
        ]],
        'UC-FLX-869' => ['Áreas e unidades do escritório', 'atendimento', 'Equipe', 'Cada uma com o seu acesso', 'grande', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-15'],
        ]],
        'UC-FLX-870' => ['Correspondente', 'atendimento', 'Equipe', 'Recebe a diligência e presta contas', 'grande', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-34'],
        ]],
        'UC-FLX-871' => ['Barreira entre equipes', 'atendimento', 'Equipe', 'Separa quem tem conflito', 'grande', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-14'],
        ]],
        'UC-FLX-872' => ['Aprovar a peça antes de protocolar', 'atendimento', 'Documento', 'Quem escreveu não aprova', 'grande', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-30'],
        ]],
        'UC-FLX-873' => ['Relatório periódico do cliente', 'atendimento', 'Cliente', 'Leva a carteira e os resultados', 'grande', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-36'],
        ]],
        'UC-FLX-874' => ['Exportar os registros de acesso', 'atendimento', 'Segurança', 'Serve à auditoria', 'grande', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/Escritorio/GestaoContratoTest.php', 'UC-ESCAUD-02'],
        ]],
        'UC-FLX-875' => ['Lista com 20 mil casos', 'atendimento', 'Escala', 'A busca segue rápida', 'grande', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-37'],
        ]],
        'UC-FLX-876' => ['Mil publicações num dia', 'atendimento', 'Escala', 'Trata em lote sem perder prazo', 'grande', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-20'],
        ]],
        'UC-FLX-877' => ['Prazo criminal', 'atendimento', 'Prazo', 'Conta em dias corridos, com a pausa de 20/12 a 20/01 e as exceções', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-46'],
        ]],
        'UC-FLX-878' => ['Prazo em dobro', 'atendimento', 'Prazo', 'Vale para Fazenda, Ministério Público e Defensoria', 'pequena', ['juridico'], '', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-46'],
        ]],
        'UC-FLX-879' => ['Corrigir lançamento do caso', 'atendimento', 'Dinheiro', 'Conserta hora, despesa e dinheiro do cliente sem apagar', 'pequena', ['juridico'], 'Nasce desligado; liga em Jurídico › Gestão › Funções', [
            ['Modules/Juridico/Tests/Feature/GestaoDoEscritorioContratoTest.php', 'UC-JURG-44'],
        ]],
        'UC-FLX-880' => ['Desfazer só uma parte do que foi recebido', 'financeiro', 'Vencido', 'O pedaço volta a ficar em aberto, e receber o total depois não deixa nada a cobrar', 'pequena', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Financeiro/Tests/Feature/ReprovadosDaQuintaAvaliacaoContratoTest.php', 'US-FIN-107 · P11'],
            ['Modules/Financeiro/Tests/Feature/ReprovadosDoAvaliadorContratoTest.php', 'US-FIN-106 · P11'],
            ['Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php', 'UC-FUNI-35 · desfazer na tela'],
        ]],
        'UC-FLX-881' => ['Cada pessoa só vê e recebe as contas da própria loja', 'financeiro', 'Vencido', 'Quem tem uma loja não vê nem recebe a dívida da outra, na ficha, no app e nos totais', 'grande', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Financeiro/Tests/Feature/ReprovadosDaQuintaAvaliacaoContratoTest.php', 'US-FIN-107 · G24'],
            ['Modules/Financeiro/Tests/Feature/ReprovadosDoAvaliadorContratoTest.php', 'US-FIN-106 · G24'],
            ['Modules/Financeiro/Tests/Feature/RotinasDeIntegracaoContratoTest.php', 'contas só da própria loja'],
        ]],
        'UC-FLX-882' => ['Registro do financeiro que acusa alteração', 'financeiro', 'Fechamento do mês', 'Linha apagada ou mudada aparece na conferência', 'grande', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Financeiro/Tests/Feature/ReprovadosDaQuintaAvaliacaoContratoTest.php', 'US-FIN-107 · G25'],
            ['Modules/Financeiro/Tests/Feature/ReprovadosDoAvaliadorContratoTest.php', 'US-FIN-106 · G25'],
            ['Modules/Financeiro/Tests/Feature/RotinasDaEmpresaGrandeContratoTest.php', 'US-FIN-101 · trilha'],
        ]],
        'UC-FLX-883' => ['Dividir a conta entre centros de custo', 'financeiro', 'Fechamento do mês', 'Cria o centro pela tela e reparte por percentual, com a soma fechando no centavo', 'media', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Financeiro/Tests/Feature/ReprovadosDaQuintaAvaliacaoContratoTest.php', 'US-FIN-107 · centros de custo'],
            ['Modules/Financeiro/Tests/Feature/ReprovadosDoAvaliadorContratoTest.php', 'US-FIN-106 · M01'],
            ['Modules/Financeiro/Tests/Feature/RotinasDoFinanceiroContratoTest.php', 'dividir entre centros'],
        ]],
        'UC-FLX-884' => ['Trocar o fornecedor da compra ou o cliente da venda troca a conta', 'financeiro', 'Vencido', 'A conta passa para a pessoa nova; o nome escrito à mão fica e o valor não muda', 'pequena', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Financeiro/Tests/Feature/ReprovadosDaQuintaAvaliacaoContratoTest.php', 'US-FIN-107 · G02'],
        ]],
        'UC-FLX-885' => ['Dívida antiga paga em dinheiro entra no caixa aberto', 'financeiro', 'Fechamento do dia', 'Entra uma vez e inteira no esperado do caixa, e a despesa paga em dinheiro sai', 'pequena', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Financeiro/Tests/Feature/ReprovadosDaQuintaAvaliacaoContratoTest.php', 'UC-SCAIXA-23 · gaveta'],
            ['Modules/Financeiro/Tests/Feature/NumerosQueBatemContratoTest.php', 'UC-SCAIXA-23 · gaveta'],
        ]],
        'UC-FLX-886' => ['Separar contas para protesto com aprovação', 'financeiro', 'Vencido', 'Uma pessoa separa e outra aprova; nada é enviado ao cartório pelo sistema', 'grande', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Financeiro/Tests/Feature/RotinasDaEmpresaGrandeContratoTest.php', 'US-FIN-101 · protesto'],
        ]],
        'UC-FLX-887' => ['Mês fechado não aceita mudança', 'financeiro', 'Fechamento do mês', 'Lançar, cancelar ou mudar conta de mês fechado é recusado com o motivo, na tela e no app', 'media', self::TODAS, 'Nasce desligado; o suporte liga para a empresa', [
            ['Modules/Financeiro/Tests/Feature/ReprovadosDaQuintaAvaliacaoContratoTest.php', 'US-FIN-107 · M59'],
            ['Modules/Financeiro/Tests/Feature/ReprovadosDoAvaliadorContratoTest.php', 'US-FIN-106 · M59'],
            ['Modules/Financeiro/Tests/Feature/RotinasDoFinanceiroContratoTest.php', 'mês fechado não aceita'],
        ]],
        'UC-FLX-888' => ['Nota de remessa e retorno da condicional', 'financeiro', 'NF-e · Validar', 'A saída para provar leva nota sem cobrança, e a volta cita a nota de ida', 'pequena', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/NotaDaCondicionalTest.php', 'UC-VLOJ-650'],
            ['tests/Feature/Domain/Loja/NotaDaCondicionalTest.php', 'UC-VLOJ-651'],
            ['tests/Feature/Domain/Loja/NotaDaCondicionalTest.php', 'UC-VLOJ-652'],
            ['tests/Feature/Domain/Loja/NotaDaCondicionalTest.php', 'UC-VLOJ-653'],
            ['tests/Feature/Domain/Loja/NotaDaCondicionalTest.php', 'UC-VLOJ-654'],
            ['tests/Feature/Domain/Loja/NotaDaCondicionalTest.php', 'UC-VLOJ-655'],
            ['tests/Feature/Domain/Loja/NotaDaCondicionalTest.php', 'UC-VLOJ-656'],
            ['tests/Feature/Domain/Loja/NotaDaCondicionalTest.php', 'UC-VLOJ-657'],
            ['tests/Feature/Domain/Loja/NotaDaCondicionalTest.php', 'UC-VLOJ-658'],
            ['tests/Feature/Domain/Loja/NotaDaCondicionalTest.php', 'UC-VLOJ-659'],
        ]],
        'UC-FLX-889' => ['Lista de quem está em atraso e cobrança por mensagem', 'financeiro', 'Vencido', 'Mostra quem deve e há quantos dias, com o lembrete pronto', 'pequena', ['roupa'], '', [
            ['Modules/Financeiro/Tests/Feature/UnificadoQuemMeDeveContratoTest.php', 'UC-FUNI-17'],
            ['Modules/Financeiro/Tests/Feature/ReguaCobrancaContratoTest.php', 'UC-CRREG-01'],
            ['Modules/Financeiro/Tests/Feature/ReguaCobrancaWhatsappContratoTest.php', 'UC-CRREG-13'],
        ]],
        'UC-FLX-890' => ['Devolver o dinheiro pelo mesmo meio, com saída no caixa', 'venda', 'Troca', 'Dinheiro sai do caixa aberto; cartão e Pix voltam pelo próprio meio', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-FDEV-17'],
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-FDEV-14'],
        ]],
        'UC-FLX-891' => ['Vale de troca não se usa duas vezes', 'venda', 'Troca', 'Usa o que precisa e guarda o saldo', 'pequena', ['roupa'], '', [
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-FDEV-11'],
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-FDEV-12'],
            ['tests/Feature/Domain/Devolucao/DevolucaoFinanceiroOnda3Test.php', 'UC-FDEV-16'],
            ['tests/Feature/Sells/ValeTrocaContratoTest.php', 'UC-SRETVT-03'],
            ['tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php', 'UC-VLOJ-620'],
            ['tests/Feature/Domain/Loja/DuasPessoasAoMesmoTempoTest.php', 'UC-VLOJ-621'],
            ['tests/Feature/Domain/Loja/CarneRascunhoECreditoVencidoTest.php', 'UC-VLOJ-644'],
            ['tests/Feature/Domain/Loja/CarneRascunhoECreditoVencidoTest.php', 'UC-VLOJ-645'],
        ]],
        'UC-FLX-892' => ['Acerto entre lojas de CNPJ diferente', 'financeiro', 'Fechamento do dia', 'Vale, troca ou parcela de uma loja feita em outra vira acerto entre as duas', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/AcertoEntreLojasTest.php', 'UC-VLOJ-670'],
            ['tests/Feature/Domain/Loja/AcertoEntreLojasTest.php', 'UC-VLOJ-671'],
            ['tests/Feature/Domain/Loja/AcertoEntreLojasTest.php', 'UC-VLOJ-672'],
            ['tests/Feature/Domain/Loja/AcertoEntreLojasTest.php', 'UC-VLOJ-673'],
            ['tests/Feature/Domain/Loja/AcertoEntreLojasTest.php', 'UC-VLOJ-674'],
            ['tests/Feature/Domain/Loja/AcertoEntreLojasTest.php', 'UC-VLOJ-675'],
            ['tests/Feature/Domain/Loja/AcertoEntreLojasTest.php', 'UC-VLOJ-676'],
            ['tests/Feature/Domain/Loja/AcertoEntreLojasTest.php', 'UC-VLOJ-677'],
            ['tests/Feature/Domain/Loja/AcertoEntreLojasTest.php', 'UC-VLOJ-678'],
            ['tests/Feature/Domain/Loja/AcertoEntreLojasTest.php', 'UC-VLOJ-679'],
            ['tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php', 'UC-VLOJ-770'],
            ['tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php', 'UC-VLOJ-771'],
            ['tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php', 'UC-VLOJ-772'],
            ['tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php', 'UC-VLOJ-773'],
            ['tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php', 'UC-VLOJ-774'],
            ['tests/Feature/Domain/Loja/AcertoDoAcordoEDoAdiantamentoTest.php', 'UC-VLOJ-775'],
        ]],
        'UC-FLX-893' => ['Transferir entre lojas de CNPJ diferente com nota', 'compra', 'Em trânsito', 'A nota acompanha a mercadoria, e a outra loja recebe pela nota', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/TransferenciaComNotaTest.php', 'UC-VLOJ-660'],
            ['tests/Feature/Domain/Loja/TransferenciaComNotaTest.php', 'UC-VLOJ-661'],
            ['tests/Feature/Domain/Loja/TransferenciaComNotaTest.php', 'UC-VLOJ-662'],
            ['tests/Feature/Domain/Loja/TransferenciaComNotaTest.php', 'UC-VLOJ-663'],
            ['tests/Feature/Domain/Loja/TransferenciaComNotaTest.php', 'UC-VLOJ-664'],
            ['tests/Feature/Domain/Loja/TransferenciaComNotaTest.php', 'UC-VLOJ-665'],
            ['tests/Feature/Domain/Loja/TransferenciaComNotaTest.php', 'UC-VLOJ-666'],
            ['tests/Feature/Domain/Loja/TransferenciaComNotaTest.php', 'UC-VLOJ-667'],
        ]],
        'UC-FLX-894' => ['Matriz define catálogo e preço', 'compra', 'Recebido', 'A loja vende pelo catálogo e pelo preço da matriz, sem alterar', 'media', ['roupa'], '', [
            ['tests/Feature/Sells/JornadaLojaDeRoupaTest.php', 'UC-VREM-10'],
            ['tests/Feature/Sells/QaVendasCasosTest.php', 'UC-VALC-03'],
        ]],
        'UC-FLX-895' => ['Ticket médio e peças por atendimento', 'venda', 'Atendimento', 'Mostra os dois por vendedora e por loja', 'media', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/MetasDaLojaTest.php', 'UC-VLOJ-227'],
        ]],
        'UC-FLX-896' => ['Autoatendimento', 'venda', 'Atendimento', 'A cliente lê as peças e paga; a pessoa da loja libera o que pede atenção', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/AutoatendimentoTest.php', 'UC-VLOJ-680'],
            ['tests/Feature/Domain/Loja/AutoatendimentoTest.php', 'UC-VLOJ-681'],
            ['tests/Feature/Domain/Loja/AutoatendimentoTest.php', 'UC-VLOJ-682'],
            ['tests/Feature/Domain/Loja/AutoatendimentoTest.php', 'UC-VLOJ-683'],
            ['tests/Feature/Domain/Loja/AutoatendimentoTest.php', 'UC-VLOJ-684'],
            ['tests/Feature/Domain/Loja/AutoatendimentoTest.php', 'UC-VLOJ-685'],
            ['tests/Feature/Domain/Loja/AutoatendimentoTest.php', 'UC-VLOJ-686'],
            ['tests/Feature/Domain/Loja/AutoatendimentoTest.php', 'UC-VLOJ-687'],
            ['tests/Feature/Domain/Loja/AutoatendimentoAoMesmoTempoTest.php', 'UC-VLOJ-783'],
            ['tests/Feature/Domain/Loja/AutoatendimentoAoMesmoTempoTest.php', 'UC-VLOJ-784'],
            ['tests/Feature/Domain/Loja/AutoatendimentoAoMesmoTempoTest.php', 'UC-VLOJ-785'],
        ]],
        'UC-FLX-897' => ['Franquia: loja de terceiro, pedido e royalties', 'compra', 'Em trânsito', 'A franqueada pede, a matriz atende, e os royalties saem sobre a venda', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/FranquiaTest.php', 'UC-VLOJ-688'],
            ['tests/Feature/Domain/Loja/FranquiaTest.php', 'UC-VLOJ-689'],
            ['tests/Feature/Domain/Loja/FranquiaTest.php', 'UC-VLOJ-690'],
            ['tests/Feature/Domain/Loja/FranquiaTest.php', 'UC-VLOJ-691'],
            ['tests/Feature/Domain/Loja/FranquiaTest.php', 'UC-VLOJ-692'],
            ['tests/Feature/Domain/Loja/FranquiaTest.php', 'UC-VLOJ-693'],
            ['tests/Feature/Domain/Loja/FranquiaTest.php', 'UC-VLOJ-694'],
            ['tests/Feature/Domain/Loja/FranquiaTest.php', 'UC-VLOJ-695'],
            ['tests/Feature/Domain/Loja/FranquiaTest.php', 'UC-VLOJ-696'],
            ['tests/Feature/Domain/Loja/FranquiaTest.php', 'UC-VLOJ-697'],
        ]],
        'UC-FLX-898' => ['Escala e ponto da equipe da loja', 'venda', 'Atendimento', 'Monta a escala por turno', 'grande', ['roupa'], '', [
            ['Modules/Ponto/Tests/Feature/EscalaTurnosContratoTest.php', 'UC-ESCF-04'],
        ]],
        'UC-FLX-899' => ['Tendência de moda lida das fotos', 'compra', 'Pedido', 'A IA lê as fotos que a pessoa escolhe e aponta cor, peça e estampa que se repetem', 'grande', ['roupa'], 'Nasce desligado; o dono liga em Loja › Regras da loja', [
            ['tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php', 'UC-VLOJ-698'],
            ['tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php', 'UC-VLOJ-699'],
            ['tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php', 'UC-VLOJ-700'],
            ['tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php', 'UC-VLOJ-701'],
            ['tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php', 'UC-VLOJ-702'],
            ['tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php', 'UC-VLOJ-703'],
            ['tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php', 'UC-VLOJ-704'],
            ['tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php', 'UC-VLOJ-705'],
            ['tests/Feature/Domain/Loja/TendenciasPelasFotosTest.php', 'UC-VLOJ-706'],
        ]],
        'UC-FLX-900' => ['INSS e imposto de renda retidos na nota de serviço', 'financeiro', 'NFS-e · Enviar DPS', 'Calcula as duas retenções, e o Financeiro cobra o valor líquido', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NFSe/Tests/Feature/NfseInssIrrfEObraTest.php', 'UC-NFSEM-12'],
            ['Modules/NFSe/Tests/Feature/NfseInssIrrfEObraTest.php', 'UC-NFSEM-14'],
        ]],
        'UC-FLX-901' => ['Nota de serviço de obra', 'financeiro', 'NFS-e · Enviar DPS', 'Leva os dados da obra e tira o material da base do ISS', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NFSe/Tests/Feature/NfseInssIrrfEObraTest.php', 'UC-NFSEM-13'],
        ]],
        'UC-FLX-902' => ['Nota de entrada de produtor rural', 'financeiro', 'NF-e · Transmitir', 'Cita a nota do produtor', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-130'],
        ]],
        'UC-FLX-903' => ['Venda para a Zona Franca', 'financeiro', 'NF-e · Transmitir', 'Desconta o ICMS do preço e mostra o que foi dispensado', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-129'],
        ]],
        'UC-FLX-904' => ['Guia do imposto do outro estado (GNRE)', 'financeiro', 'NF-e · Retorno 100', 'Mostra o valor e gera o arquivo da guia', 'media', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/Fiscal/Tests/Feature/GuiaEPedidoTest.php', 'UC-FNFE-132'],
            ['Modules/Fiscal/Tests/Feature/GuiaEPedidoTest.php', 'UC-FNFE-133'],
        ]],
        'UC-FLX-905' => ['Conferir a nota do fornecedor com o pedido', 'compra', 'Conferido', 'Aponta quantidade, preço e item que ninguém pediu', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/Fiscal/Tests/Feature/GuiaEPedidoTest.php', 'UC-FDFE-22'],
        ]],
        'UC-FLX-906' => ['Diferença de ICMS na compra de outro estado', 'financeiro', 'Fechamento do mês', 'Estimativa item por item, para o contador confirmar', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/Fiscal/Tests/Feature/DifalDaCompraTest.php', 'UC-FDFE-23'],
            ['Modules/Fiscal/Tests/Feature/DifalDaCompraTest.php', 'UC-FDFE-24'],
        ]],
        'UC-FLX-907' => ['Transmitir, encerrar e cancelar o MDF-e', 'financeiro', 'NF-e · Transmitir', 'Sai das notas da viagem e troca o motorista, por enquanto só no ambiente de teste da SEFAZ', 'media', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/TransporteEmissaoTest.php', 'UC-FTX-20'],
            ['Modules/NfeBrasil/Tests/Feature/TransporteEmissaoTest.php', 'UC-FTX-21'],
            ['Modules/NfeBrasil/Tests/Feature/TransporteEmissaoTest.php', 'UC-FTX-22'],
            ['Modules/NfeBrasil/Tests/Feature/TransporteEmissaoTest.php', 'UC-FTX-24'],
            ['Modules/Fiscal/Tests/Feature/TransporteTransmitirTest.php', 'UC-FTX-29'],
        ]],
        'UC-FLX-908' => ['Emitir o CT-e de quem transporta', 'financeiro', 'NF-e · Transmitir', 'Confere antes de enviar e cancela no prazo, por enquanto só no ambiente de teste da SEFAZ', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/TransporteEmissaoTest.php', 'UC-FTX-25'],
            ['Modules/NfeBrasil/Tests/Feature/TransporteEmissaoTest.php', 'UC-FTX-26'],
            ['Modules/NfeBrasil/Tests/Feature/TransporteEmissaoTest.php', 'UC-FTX-27'],
        ]],
        'UC-FLX-909' => ['O CT-e do frete contratado chega sozinho', 'financeiro', 'NF-e · Validar', 'Entra uma vez, com o valor, as notas e quem paga', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/TransporteEmissaoTest.php', 'UC-FTX-28'],
            ['Modules/Fiscal/Tests/Feature/TransporteTransmitirTest.php', 'UC-FTX-31'],
        ]],
        'UC-FLX-910' => ['Nota de exportação', 'financeiro', 'NF-e · Transmitir', 'Sai sem ICMS, com o destinatário no exterior e o local de embarque', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-127'],
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-131'],
        ]],
        'UC-FLX-911' => ['Nota de entrada da importação', 'financeiro', 'NF-e · Transmitir', 'Leva a declaração de importação, DI ou Duimp', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-128'],
            ['Modules/NfeBrasil/Tests/Feature/NotaDeOperacaoTest.php', 'UC-FNFE-131'],
        ]],
        'UC-FLX-912' => ['SPED Contribuições, de PIS e Cofins', 'financeiro', 'NF-e · Validar', 'Junta produto, balcão e serviço do mês; só para o Lucro Presumido', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/Fiscal/Tests/Feature/SpedContribuicoesTest.php', 'UC-FSPED-26'],
            ['Modules/Fiscal/Tests/Feature/SpedContribuicoesTest.php', 'UC-FSPED-27'],
        ]],
        'UC-FLX-913' => ['Inventário no SPED', 'financeiro', 'NF-e · Validar', 'Em fevereiro leva o saldo de 31/12, com o custo das últimas entradas', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/Fiscal/Tests/Feature/SpedDasNotasTest.php', 'UC-FSPED-24'],
        ]],
        'UC-FLX-914' => ['Outro sistema emite e consulta a nota', 'financeiro', 'NF-e · Transmitir', 'Vê só as notas da própria empresa, e pedir de novo não repete a nota', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/Fiscal/Tests/Feature/OutroSistemaTest.php', 'UC-FNFE-134'],
            ['Modules/Fiscal/Tests/Feature/OutroSistemaTest.php', 'UC-FNFE-135'],
        ]],
        'UC-FLX-915' => ['Avisar o outro sistema quando a nota muda', 'financeiro', 'NF-e · Retorno 100', 'Vai uma vez só, sem nome nem valor', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/Fiscal/Tests/Feature/OutroSistemaTest.php', 'UC-FCFG-29'],
        ]],
        'UC-FLX-916' => ['Avisar quando a regra oficial muda', 'financeiro', 'NF-e · Validar', 'Mostra os produtos afetados, a partir de 60 dias antes', 'grande', self::TODAS, 'Nasce desligado; liga em Fiscal › Configuração › Funções da nota', [
            ['Modules/Fiscal/Tests/Feature/MudancasDeRegraTest.php', 'UC-NFTR-103'],
            ['Modules/Fiscal/Tests/Feature/MudancasDeRegraTest.php', 'UC-FCKP-30'],
        ]],
    ];
}
