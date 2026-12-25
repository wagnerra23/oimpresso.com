---
module: Juridico
purpose: "Ferramenta do advogado da associação na linha de cuidado da fibromialgia: caixa de casos que o próprio associado autorizou (consentimento LGPD revogável, com registro de acesso), procuração e contrato de honorários com assinatura ICP-Brasil, leitura do CNIS, exportação para a ferramenta de cálculo do advogado e prazos. Não aproxima advogado e cliente e não promete resultado. Planejado pela ADR 0461; lote J1 em Modules/Juridico."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
  - "Caixa de casos do advogado e perfil OAB — CasosController"
  - "Autorização do associado (consentimento revogável) e registro de acesso — AutorizacoesController, Autorizacoes, RegistroDeAcesso"
  - "Procuração e contrato de honorários com assinatura ICP-Brasil conferida — DocumentosController, ModelosJuridicos, AssinaturasDoCaso"
  - "Leitura do extrato do CNIS e exportação para Cálculo Jurídico e Previdenciarista — CnisController, LeitorCnis, ExportacaoParaCalculo"
  - "CalculoController — cálculo previdenciário próprio: tempo, regras da EC 103, LC 142 e RMI estimada com memória (US-JURIDICO-009, ADR 0489), com Services/Calculo e LeitorRemuneracoesCnis"
  - "Prazos processuais e administrativos — PrazosController, CalculadoraDePrazo"
  - "Instalação 1-clique, pacote e menu — InstallController, DataController"
  - "PortalAssociadoController — Meu advogado no app do paciente: o próprio associado autoriza, revoga e pede aviso das datas; PortalDoAssociado, CartaoMeuAdvogado (US-JURIDICO-011)"
  - "Aviso de prazo ao associado pelo WhatsApp, só se ele pediu — AvisosDePrazo, juridico:avisar-prazos (US-JURIDICO-007)"
  - "RelatorioController — relatório para a associação, só contagens e sem identificar ninguém; RelatorioDaAssociacao (US-JURIDICO-008)"
  - "Peças pré-preenchidas com o que o advogado pode ver (requerimento ao INSS, recurso ao CRPS, petição inicial) — PecasDoCaso, ModelosJuridicos (US-JURIDICO-010)"
  - "Prazos e perícias na agenda da associação, só data e título genérico — AgendaDaAssociacao, DataController::calendarEvents (US-JURIDICO-012)"
  - "Modo escritório (AdvPerícia, lote J2): caso do escritório, recebimento do histórico pelo NucleoPaciente, provas com OCR, matriz prova × quesito, lacunas, dossiê em PDF e plano — EscritorioController, ADR 0468"
  - "EscritorioProvasController — provas do caso do escritório: envio com sha256 e download com registro de acesso (US-JURIDICO-016)"
  - "EscritorioRecebimentoController — importar pacote: convite e recebimento aceito do NucleoPaciente (US-JURIDICO-015)"
  - "EscritorioQuesitosController — catálogo de quesitos, sugestão da IA na matriz e pedidos das lacunas (US-JURIDICO-017/018)"
  - "EscritorioDossieController — prévia e PDF do dossiê da perícia (US-JURIDICO-019)"
  - "EscritorioGestaoController — plano, equipe e auditoria do escritório (US-JURIDICO-020/021)"
  - "EscritorioEncerramentoController — encerrar o caso com resultado e exportar o caso inteiro em .zip, sem apagar nada; EncerramentoDoCaso (US-JURIDICO-021)"
  - "EscritorioPainelController — gestão do escritório em /juridico/escritorio/gestao: as telas de processo, publicações, prazos, honorários, peças, equipe e unidades — US-JURIDICO-030"
  - "EscritorioAcoesController — as gravações dessa gestão, uma ação por rota, com permissão e função ligada conferidas — US-JURIDICO-030"
  - "PortasDoEscritorioController — páginas por link em /j: acompanhamento do cliente, pré-cadastro e diligência do correspondente — US-JURIDICO-030"
not_contains:
  - "Revisões e cálculo de atrasados → ferramenta de cálculo do advogado (Cálculo Jurídico, Previdenciarista)"
  - "Dossiê, pedidos, documentos do associado e simulador LC 142 → Direitos (lidos pelo Model do dono)"
  - "Laudo conjunto → ServicoSocial (lido pelo Model do dono)"
  - "Vitrine, ranking, avaliação ou indicação de advogados; preço, desconto ou divisão de honorários (OAB)"
  - "Liquidação de sentença"
  - "Recebimento do pacote FHIR, caixa de entrada e convites do paciente → Modules/NucleoPaciente (Models Recebimento e RecursoFhir, apoio CaixaEntrada, Convites e HistoricoLegivel, e as constantes de pacote e permissão do DataController do dono)"
  - "Título dos honorários do caso → Modules/Financeiro: o Jurídico só PEDE pelas portas públicas CriaTituloAReceber e RecebeTituloDaOrigem; saldo, baixa e caixa são de lá"
  - "Assinatura e pacote do escritório → Modules/Superadmin (Package, Subscription, RotuloAssinatura e a formatação de moeda do SubscriptionController do dono)"
  - "Aviso de dado oficial do cálculo vencido → Modules/Jana (HitlEscalationService, pendência no brief; usado pelo VerificarDadosDoCalculoCommand)"
depends_on:
  - "LinhaCuidado"
  - "Direitos"
  - "ServicoSocial"
  - "Fisio"
owner: W
status: ativo
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0489-calculo-previdenciario-proprio-do-juridico-emenda-0461
---

# Juridico

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da
fibromialgia é atendida por módulos separados sobre o núcleo LinhaCuidado. O Juridico é o do advogado da associação: recebe o
dossiê que o associado autorizou, lê o CNIS, gera procuração e contrato, exporta para a ferramenta de cálculo e controla prazos.

## Contém

- Caixa de casos do advogado e perfil OAB — CasosController
- Autorização do associado (consentimento revogável) e registro de acesso — AutorizacoesController, Autorizacoes, RegistroDeAcesso
- Procuração e contrato de honorários com assinatura ICP-Brasil conferida — DocumentosController, ModelosJuridicos, AssinaturasDoCaso
- Leitura do extrato do CNIS e exportação para Cálculo Jurídico e Previdenciarista — CnisController, LeitorCnis, ExportacaoParaCalculo
- Cálculo previdenciário próprio: tempo, regras da EC 103, LC 142 e RMI estimada com memória (US-JURIDICO-009, [ADR 0489](../../decisions/0489-calculo-previdenciario-proprio-do-juridico-emenda-0461.md)) — CalculoController, Services/Calculo, LeitorRemuneracoesCnis
- Prazos processuais e administrativos — PrazosController, CalculadoraDePrazo
- Instalação 1-clique, pacote e menu — InstallController, DataController
- Meu advogado no app do paciente: o próprio associado autoriza, revoga e pede aviso das datas — PortalAssociadoController, PortalDoAssociado, CartaoMeuAdvogado (US-JURIDICO-011)
- Aviso de prazo ao associado pelo WhatsApp, só se ele pediu — AvisosDePrazo, `juridico:avisar-prazos` (US-JURIDICO-007)
- Relatório para a associação, só contagens e sem identificar ninguém — RelatorioController, RelatorioDaAssociacao (US-JURIDICO-008)
- Peças pré-preenchidas com o que o advogado pode ver (requerimento ao INSS, recurso ao CRPS, petição inicial) — PecasDoCaso, ModelosJuridicos (US-JURIDICO-010)
- Prazos e perícias na agenda da associação, só data e título genérico — AgendaDaAssociacao, `DataController::calendarEvents` (US-JURIDICO-012)
- Modo escritório (AdvPerícia, lote J2): caso do escritório, recebimento do histórico pelo NucleoPaciente, provas com OCR, matriz prova × quesito, lacunas, dossiê em PDF e plano — [ADR 0468](../../decisions/0468-advpericia-juridico-para-escritorios-emenda-0461.md) e [LOTE-J2](LOTE-J2.md)

## Não contém

- Revisões e cálculo de atrasados → ferramenta de cálculo do advogado (Cálculo Jurídico, Previdenciarista)
- Dossiê, pedidos, documentos do associado e simulador LC 142 → Direitos (lidos pelo Model do dono)
- Laudo conjunto → ServicoSocial (lido pelo Model do dono)
- Vitrine, ranking, avaliação ou indicação de advogados; preço, desconto ou divisão de honorários (OAB)
- Liquidação de sentença

## Fronteira

- **OAB (obrigatório):** consultoria jurídica é privativa de advogado (Lei 8.906/94 art. 1º II). O sistema não aproxima advogado
  e cliente nem capta clientela (Provimento 205/2021; TED OAB/SP, abr/2025). Quem escolhe o advogado é o associado; a lista de
  advogados é cadastro em ordem alfabética, só com nome e OAB. Nenhum texto promete resultado.
- **LGPD:** o advogado só vê o que o associado liberou, parte por parte, para a finalidade gravada; revogar corta o acesso na
  próxima requisição; todo acesso fica em `jr_acessos` (só inclusão).
- **Sigilo profissional:** o caso só abre para o advogado escolhido. Nem o superadmin nem a carteira do LinhaCuidado veem o caso.
- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).

## Models e serviços de outro módulo que este módulo usa

Só estes, e só para ler (nenhuma escrita em tabela alheia):

| Dono | Model / serviço | Para quê |
|---|---|---|
| LinhaCuidado | `Modules\LinhaCuidado\Entities\Plano` | o plano de cuidado do associado: o caso nasce dele |
| LinhaCuidado | `Modules\LinhaCuidado\Services\LinhaCuidadoAcesso` | pacote do LinhaCuidado e alcance de quem registra a autorização |
| LinhaCuidado | `Modules\LinhaCuidado\Services\PacientesDaLinha` | nome do associado (o LinhaCuidado lê pelo Model do Fisio) |
| Direitos | `Modules\Direitos\Entities\Pedido` · `Modules\Direitos\Entities\Documento` · `Modules\Direitos\Services\ModelosDeDocumento::modelo` | pedidos e documentos do dossiê (e o título do modelo), quando o associado libera `dossie` e `documentos` |
| Direitos | `Modules\Direitos\Services\SimuladorLc142::simular` | o simulador LC 142 sobre o CNIS do caso (US-JURIDICO-006): a regra fica só no Direitos |
| ServicoSocial | `Modules\ServicoSocial\Entities\Laudo` | laudos conjuntos concluídos do plano, quando o associado libera `laudo_conjunto` |
| NucleoPaciente | `Modules\NucleoPaciente\Services\Portal\AcessoDoPortal::resolver` · `Modules\NucleoPaciente\Services\Portal\SessaoDoPortal::pinAceito` · `Modules\NucleoPaciente\Entities\Paciente` | portões do app do paciente (link e PIN) na tela "Meu advogado" (US-JURIDICO-011) |
| NucleoPaciente | `Modules\NucleoPaciente\Contracts\CartaoDoPortal` (implementado por `CartaoMeuAdvogado`) | o cartão "Meu advogado" no app do paciente, registrado em `nucleopaciente.portal_extensoes` |
| LinhaCuidado | `Modules\LinhaCuidado\Services\PacientesDaLinha::contato` | o contato do associado para o aviso de prazo (US-JURIDICO-007) |
| núcleo | `App\Contracts\Atendimento\AvisaClienteWhatsapp` | o envio do aviso de prazo: canal, consentimento e celular conferidos pelo Whatsapp (US-JURIDICO-007) |
| ServicoSocial | `Modules\ServicoSocial\Services\AssinaturaIcpBrasil::verificar` | a mesma conferência ICP-Brasil do sistema para o .p7s da procuração e do contrato |

As tabelas `jr_*` guardam `plano_id` e `paciente_id` sem FK para `lc_planos` nem para o paciente (ADR 0461 D5).

## O que este módulo expõe a outro módulo

Nada por enquanto.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
