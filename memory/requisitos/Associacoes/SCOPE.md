---
module: Associacoes
purpose: "Rede de associações (primeira: Uniafibro-SC, associações de pessoas com fibromialgia de SC): cadastro das associações-membro e da documentação delas, das associadas com consentimento LGPD por finalidade, e o painel da plataforma. Desde a ADR 0464 (2026-12-02) cada associação é uma empresa própria; desde a ADR 0469 (mesmo dia) não existe papel de rede: só a plataforma (superadmin) vê o agregado, sem nome de pessoa nem dado clínico, e o detalhe só entrando na empresa da associação, com registro de acesso."
migracao_ui: "n/a — módulo novo, nasce Inertia (sem Blade)"
contains:
  - "ProcessosController — motor de processos (US-ASSOC-008/009/012)"
  - "ProcessosController"
  - "ConferenciaDoLaudoController — conferência dos 7 itens do laudo (US-ASSOC-013)"
  - "ConferenciaDoLaudoController"
  - "PortalDocumentosController — documentos e negativas da associada pelo link + PIN (US-ASSOC-007/014)"
  - "PortalDocumentosController"
  - "ParaOAssociadoController — parceiros de exame (um a um ou a tabela colada de uma vez) e aulas do Premium (US-ASSOC-044/046/050)"
  - "ParaOAssociadoController"
  - "PortalExtrasController — descontos, pesquisas e aulas da associada pelo link + PIN (US-ASSOC-044/045/046)"
  - "PortalExtrasController"
  - "PainelDaParceriaController — painel do gabinete por link assinado, só agregados (US-ASSOC-011)"
  - "PainelDaParceriaController"
  - "ContratoOperadorController — termo de operador LGPD versionado e aceite (US-ASSOC-006)"
  - "ContratoOperadorController"
  - "CadastroPeloLinkController — cadastro em 30 s pelo link/QR da associação e o cartaz com QR (E1-01 · ADR 0478)"
  - "DataController"
  - "InstallController"
  - "PortalProfissionaisController — \"Meus profissionais\" na área do associado: convidar o profissional, 4 permissões por profissional, revogar e ver quem abriu (PR C4 · ADR 0474 · US-ASSOC-029)"
  - "ProfissionaisDoAssociadoController — a ficha da associação vê os profissionais indicados e só o fato do que escreveram no plano (ADR 0474 D5)"
  - "FonteDoAssociado — entrega ao NucleoPaciente, em FHIR, as etapas do pedido da carteirinha e a lista de documentos que o associado libera (ADR 0474 D4)"
  - "AssociacoesAcesso + AssociacoesLiberado — regra única de acesso: pacote, associacoes.access e alcance por associação (empresa da associação: ela inteira; empresa da plataforma: superadmin vê todas, os demais só onde são representantes em assoc_representantes) — ADR 0451 D4 · ADR 0469"
  - "Associações-membro (assoc_associacoes) e documentos delas que não se apagam (assoc_documentos) — US-ASSOC-001"
  - "AssociacoesController — lista PT-01 e ficha das associações, representantes e mudança de diretoria (US-ASSOC-002)"
  - "DocumentosAssociacaoController + DocumentosDaAssociacao — documentos com arquivo no Arquivos, tirar da lista com motivo (US-ASSOC-002)"
  - "PendenciaDiretoria — cálculo único da pendência de ata da diretoria (em dia, pendente, atrasada) — ADR 0451 D7"
  - "Associadas como contacts do núcleo, sem CPF (assoc_associadas) e consentimento LGPD por finalidade que o banco não deixa apagar (assoc_consentimentos) — US-ASSOC-001"
  - "AssociadasController — lista de associadas com celular mascarado, cadastro pelo contato do núcleo, desligamento e retirar autorização opcional (onda 4) — US-ASSOC-003"
  - "Consentimentos — conceder, revogar e vigente por finalidade e versão da config; usado pelo cadastro e pelo app da onda 6 — US-ASSOC-003"
  - "PainelController + PendenciasDaRede — painel da associação em /associacoes e painel da plataforma em /associacoes/plataforma (só superadmin): números por situação, cidades, associadas ativas, planos, plano associacao/premium, módulos ligados e pendências de documentação — US-ASSOC-004 · US-ASSOC-026"
  - "PortalLinkController + PortalAssociadaService — a diretoria gera e revoga o link + PIN da área da associada (só os hashes ficam no banco) — US-ASSOC-005"
  - "VinculoDaAssociacao + EmpresasDaRedeController — ficha da plataforma aponta a empresa da associação (empresa_id, único; só este serviço grava); só o superadmin vincula (a adesão por código saiu na ADR 0469); tela /associacoes/empresas — ADR 0464, US-ASSOC-006 · US-ASSOC-026"
  - "EmpresaDaAssociacao — único caminho para criar a empresa da associação (dossiê e demonstração), termina no VinculoDaAssociacao — #11766, ADR 0463 D1 / 0464 D3"
  - "AgregadoDaPlataforma — ÚNICO leitor entre empresas, só para o superadmin: associadas ativas, contagem de planos ativos, plano e módulos ligados por associação; nenhum nome de pessoa, nada clínico — ADR 0464 D4 · ADR 0469"
  - "DemoRedeCommand (associacoes:demo-rede) — plataforma + 2 associações fictícias, cada uma uma empresa; recusa em produção — lotes T1/T2"
  - "PortalAssociadaController — área da associada por link + PIN, no site uniafibro.com.br e no endereço do app: ver os dados e revogar consentimento — ADR 0451 D6, US-ASSOC-005"
  - "MensalidadesDaAssociada — mensalidade das associadas no financeiro único: plano + assinatura na RecurringBilling, título no Financeiro pela porta CriaTituloAReceber (origem recurring:<fatura>), no Financeiro da própria empresa (cada associação é uma empresa), situação em dia/atrasada/sem — ADR 0470, US-ASSOC-024"
  - "AssembleiasController + AssembleiasDaAssociacao + Assembleia/PresencaAssembleia — assembleias da empresa em /associacoes/assembleias (assoc_assembleias, assoc_assembleia_presencas): convocar, presença das associadas ativas, quórum, realizada e ata em PDF guardada como documento ata_assembleia — ADR 0470, US-ASSOC-025"
  - "AtividadesController + AtividadesDaAssociacao + Atividade — atividades realizadas em /associacoes/atividades (assoc_atividades): registrar, lista de presença como documento lista_presenca e relatório de atividades em PDF A4 guardado como relatorio_anual — US-ASSOC-035"
  - "RelatoriosController — /associacoes/relatorios: só contagens e os caminhos para os relatórios que cada tela já gera, sem valor nem nome — US-ASSOC-036"
  - "MensalidadesController + GestaoDaAssociacaoController + Lembrete/ConfirmacaoAssembleia — telas da gestão da associação: /associacoes/mensalidades (KPIs, lote, CSV), lembretes (assoc_lembretes, só config), documentos e diretoria, regra da mensalidade, confirmação de presença no portal (assoc_assembleia_confirmacoes) — ADR 0470, US-ASSOC-024/025"
  - "DossieController — dossiê da associação (leis, verbas, documentos, projetos e a parte interna) — US-ASSOC-015/016"
  - "RedePrivadaController — biblioteca de leis, mapeamento e tarefas da administração do sistema (só superadmin) — US-ASSOC-015"
  - "PacienteDossieController — página da associada / ficha única do associado (/associacoes/associados/{id}) e o atalho do paciente da Saúde para a ficha — US-ASSOC-020 · US-ASSOC-028"
  - "CarteirinhaController + PedidoDeCarteirinha — a associação marca a etapa do pedido da carteirinha (6 etapas); etapa nova avisa o associado pelo WhatsApp com aceite; os documentos da carteirinha e a mensagem \"Pedir documentos que faltam\" moram aqui desde a ADR 0485 D2 — US-ASSOC-019, US-ASSOC-027, US-ASSOC-037"
  - "ConferirVoucherController + VouchersDosParceiros — voucher dos parceiros: o associado pede pelo app, imprime com QR e o parceiro confere em /associacoes/voucher/{codigo} (só iniciais) e marca o uso com o código de 6 números do associado — US-ASSOC-048/049"
  - "PortalDoAssociado + CarteirinhaConferivel + ConferirCarteirinhaController — na área do associado: carteirinha digital com QR conferível em /associacoes/carteirinha/{codigo}, laudo da equipe (só situação e profissões que assinaram), guia de direitos e documentos — C2, US-ASSOC-027"
  - "AvisosDoAssociado + AvisosDoAssociadoCommand (associacoes:avisos-whatsapp) — avisos por WhatsApp (prazos do Direitos, consultas, etapa do laudo) só com o aceite whatsapp, pelo contrato AvisaClienteWhatsapp; desligado por padrão — C2, US-ASSOC-027"
  - "GestaoDaAssociacaoController — Documentos e diretoria, regra da mensalidade, lembretes e entrada do Dossiê da associação (ADR 0470)"
  - "EntidadeDossieController + DossieDaEntidade — dossiê de uma entidade do mapeamento (assoc_mapa) que ainda não é cliente, na tela e em PDF A4; só o superadmin, só a linha da empresa da sessão (US-ASSOC-031)"
  - "InicioDaAssociacao + InicioController — Início da associação em /associacoes/inicio: associados ativos, laudos por etapa, prazos de direitos da semana, pendências da diretoria e próximos encontros, cada número levando à lista filtrada, e o primeiro uso em 4 passos que marcam sozinhos — PR U1, US-ASSOC-028 · ADR 0475"
  - "ImportarAssociados + ImportarAssociadosController — importar associados de planilha (.xlsx/.csv, modelo pronto) e de lista colada do WhatsApp, com prévia, deduplicação pelo celular e aceite pendente; nada de arquivo guardado — PR U1, US-ASSOC-028"
  - "AssociadosNaBusca — fonte da busca global de pessoas no espaço da associação (nome, CPF ou telefone; leva à ficha única; mesmo portão e alcance da lista) — PR U2, ADR 0479"
  - "FichaDoAssociado — ficha única do associado (/associacoes/associados/{id}): Dados · Saúde · Direitos · Jurídico · Documentos · Autorizações, cada aba pela porta do módulo dono (LinhaCuidado, Direitos, Juridico), com a autorização da pessoa; Pacientes e Linha de cuidado abrem a ficha pelo mesmo contato — PR U1, US-ASSOC-028"
  - "CadastroVivaFibro + CadastroVivaFibroController — a associação cria a conta sozinha em /cadastro/vivafibro: ficha na empresa vendedora, empresa pelo EmpresaDaAssociacao, aceites versionados (vivafibro_aceites) e assinatura em teste — ADR 0476, US-ASSOC-033"
  - "CobrancaVivaFibro::virarCiclo + VivaFibroCicloCommand (vivafibro:ciclo, 02:30) — fim do teste vira cobrança pré-paga e a faixa é conferida antes de faturar; preços só via App\\Services\\VivaFibro\\Planos — ADR 0476"
  - "EmitirNfseDaMensalidadeVivaFibro — InvoicePaid de assinatura VivaFibro despacha a NFS-e (uma por fatura) — ADR 0476"
  - "PortalAposentadoriaController + MinhaAposentadoria — \"Minha aposentadoria\" na área do associado: extrato do CNIS em PDF lido no servidor (só os vínculos ficam, em assoc_aposentadoria), data da deficiência e quanto falta pela LC 142 como estimativa; só o associado vê e apaga — US-ASSOC-038 · ADR 0486 D3"
  - "GestaoAssociativaController — gestão da associação em /associacoes/gestao: as telas das funções que cada associação liga (categorias, acordo, assembleia, votação, eventos, contas, doações, voluntários) — US-ASSOC-060"
  - "GestaoAssociativaAcoesController — as gravações dessa gestão, uma ação por rota, com permissão e função ligada conferidas — US-ASSOC-060"
  - "PortasDaAssociacaoController — páginas por link, que abrem sem login, para votação, inscrição em evento, termo do voluntário, conferência de certificado e transparência — US-ASSOC-060"
  - "AlimentosDoadosController + AlimentosDoados — alimento doado com validade, cesta, família (nome cifrado) e prestação de contas ao doador, em /associacoes/gestao/alimentos — US-ASSOC-061"
  - "EmprestimosController + EmprestimosAoAssociado — bem do Patrimônio emprestado a associado ativo, em /associacoes/gestao/emprestimos — US-ASSOC-062"
not_contains:
  - "Saldo e lote do alimento doado → núcleo (App\\Services\\Suprimentos\\MovimentoInterno); o módulo só guarda doador, cesta, família e entrega (US-ASSOC-061)"
  - "Cadastro e saldo dos bens emprestados → Modules/AssetManagement, pelo contrato App\\Contracts\\Patrimonio\\EmprestimoDeBens (US-ASSOC-062)"
  - "Prontuário, laudo e programa de exercícios → Modules/Fisio e módulos da linha de cuidado (ADR 0461), sempre na empresa da associação; a plataforma nunca lê (só a contagem de planos pelo AgregadoDaPlataforma); o superadmin em suporte dentro da empresa da associação fica marcado no registro de acesso (App\\Support\\Plataforma\\AcessoDaPlataforma)"
  - "Empresa que não é de associação (plataforma, clínica, outra vertical) → cadastro do superadmin (/superadmin/business/create)"
  - "Site público uniafibro.com.br → resources/uniafibro + routes/web.php (HTML estático, sem banco); só a área da associada (/associacoes/m/{token}) é rota do módulo nesse domínio"
  - "Arquivo do documento (estatuto, ata, certidão) → Modules/Arquivos (chamado, não duplicado)"
  - "Dossiê do paciente → Modules/LinhaCuidado (ADR 0485 D2): a ficha do associado lê a camada da associação (Saúde, Documentos e a seção de Direitos) por DossieDoPaciente::camadaDaAssociacao e o bloco de saúde por saudeDaAssociacao; sem o aceite dossie_saude, CID, dor e laudo não saem do servidor (ADR 0463 D6). O Associacoes não monta dossiê do paciente próprio"
  - "Emissão da NFS-e → Modules/NFSe; o listener só monta o payload e despacha (EmitirNfseDaMensalidadeVivaFibro, ADR 0476 D2)"
  - "Razão financeiro próprio, repasse de dinheiro e votação eletrônica → fora (ADR 0451 §Fora; a mensalidade entrou pela ADR 0470 SEM tabela financeira nova: cobrança na RecurringBilling, título no Financeiro)"
  - "Pedidos e guia de direitos do associado → Modules/Direitos (a ficha e o Início leem o Model Pedido e usam DireitosAcesso e GuiaDireitos do dono; os avisos de prazo leem dr_pedidos pelo mesmo Model — D5 · ADR 0485)"
  - "Caso e autorização do advogado → Modules/Juridico (a ficha do associado lê Caso e Autorizacao pelo Model do dono, com JuridicoAcesso)"
  - "Dossiê, plano e acesso da linha de cuidado → Modules/LinhaCuidado (a ficha usa DossieDoPaciente, PacientesDaLinha, LinhaCuidadoAcesso e RegistroDeAcesso do dono; dossiê único na ADR 0485 D2)"
  - "Compartilhamento com profissional, convite e fonte do paciente → Modules/NucleoPaciente (Models Compartilhamento e ConviteProfissional e apoio Compartilhamentos e ConvitesProfissionais do dono; o Associacoes implementa o contrato FonteDoPaciente)"
  - "Laudo conjunto → Modules/ServicoSocial (o portal da associada lê Laudo e Secao pelo Model do dono)"
  - "Pacote da associação → Modules/Superadmin (EmpresaDaAssociacao lê o Package pelo Model do dono)"
  - "Projetos e emendas da Captação → lidos pelo contrato do núcleo App\\Contracts\\Rede\\ProjetosDaCaptacao, sem depender do módulo da Captação: a dependência entre os dois fica num sentido só (D5 · ADR 0485)"
  - "Leitura do CNIS e conta da LC 142 → Modules/Juridico (LeitorCnis e SimulacaoDoCaso::simularDesde do dono) e Modules/Direitos (SimuladorLc142); a área do associado só guarda o que ele enviou e mostra (US-ASSOC-038)"
depends_on:
  - Arquivos
  - RecurringBilling
  - Financeiro
  - NFSe
owner: wagner
status: em construção
url_prefixes:
  - /associacoes/install (instalação 1-clique)
  - /cadastro/vivafibro (cadastro público da associação, visitante — US-ASSOC-033)
  - /associacoes/lista (lista e ficha das associações, documentos — US-ASSOC-002)
  - /associacoes/associadas (associadas e consentimentos — US-ASSOC-003)
  - /associacoes (painel da associação — onda 5, US-ASSOC-004)
  - /associacoes/plataforma (painel da plataforma, só superadmin — lote T2, US-ASSOC-026)
  - /associacoes/empresas (empresa de cada associação, só superadmin — lote T1, US-ASSOC-006 · US-ASSOC-026)
  - /associacoes/m/{token} (área da associada por link + PIN, no app e em uniafibro.com.br — onda 6, US-ASSOC-005)
  - /associacoes/carteirinha/{codigo} (conferência pública da carteirinha digital pelo QR — C2, US-ASSOC-027)
  - /associacoes/inicio (Início da associação — PR U1, US-ASSOC-028)
  - /associacoes/associados/importar (importar associados — PR U1, US-ASSOC-028)
  - /associacoes/associados/{id} (ficha única do associado — PR U1, US-ASSOC-028)
---

# Modules/Associacoes

## Por que existe

[W] pediu em 2026-11-12 a área de membros da Uniafibro-SC: associações-membro, associadas e a
visão da rede. A [ADR 0451](../../decisions/0451-associacoes-rede-uniafibro-area-de-membros.md)
fixou o modelo (uma empresa só) e as decisões D1–D7. A [ADR 0463](../../decisions/0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos.md)
e a [ADR 0464](../../decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md) trocaram a
D1: cada associação é uma empresa (controladora LGPD dos seus associados). A [ADR 0469](../../decisions/0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464.md)
tirou o papel de rede: só a plataforma (operadora) vê o agregado. A [ADR 0475](../../decisions/0475-espaco-por-tipo-de-empresa-associacao.md)
(PR U1) dá à empresa de associação um espaço próprio — só o menu dela, sem Vendas, Fiscal, Estoque nem Produção.

## Fronteira

O módulo é dono do cadastro da rede. Arquivo pertence ao `Modules/Arquivos`; dado clínico fica
nos módulos da linha de cuidado, na empresa da associação. Entre empresas, só o `AgregadoDaPlataforma`
lê, só para o superadmin, e só contagem (ADR 0464 D4 · ADR 0469).

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0451](../../decisions/0451-associacoes-rede-uniafibro-area-de-membros.md) · [ADR 0464](../../decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md) · [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)

## E1 · Encantar e vender (ADR 0478 · PR E1)

- Dentro: o que a US do PR E1 deste módulo descreve no SPEC — dado entra uma vez, tudo anda sozinho, a IA só no rascunho com revisão.
- Fora: preço digitado, IA que conclua ou assine, qualquer dado real nos testes e telas.
