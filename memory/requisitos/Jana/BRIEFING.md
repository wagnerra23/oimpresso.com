---
id: requisitos-jana-briefing
module: Jana
status: producao
updated_at: "2026-12-30"
distilled_at: "2026-10-14"
distilled_by: jana:distill-module-truth
---

# BRIEFING — Jana (verdade destilada)

## Estado atual
O módulo Jana opera como a camada de inteligência artificial do Oimpresso, providenciando um chat com memória persistente, briefs diários, sugestões de metas e avaliações. Está atualmente em produção, com controle de qualidade ativo e melhorias na interface, incluindo uma nova tela de superadmin e reorganização do código. Desde dezembro de 2026 tem a **tela única** (`/ia/unica`), em que o dono conversa, decide e acompanha as tarefas da Jana sem sair da conversa; desde 2026-12-17 (decisão [W]) ela e as partes dela (Assuntos, Registro, Artefatos, telas e rascunho ao lado, orçamento pela conversa e a Jana no WhatsApp do dono) valem para toda empresa, sem chave, e `/ia` leva a ela.

## Capacidades
- Chat com memória persistente, interagindo com `MemoriaContrato` e `MeilisearchDriver`.
- Disponibilidade de diversos agents para sugestões de metas.
- Geração automatizada de briefs diários e decisões por meio do `HitlEscalationService`.
- Avaliações regulares (RAGAS) e sistema de telemetria implementados.
- Telas Inertia em funcionamento: Index, Chat, Memoria, Alertas, Ações, Pro e TelaUnica.
- Tela única (`/ia/unica`, charter `TelaUnica.charter.md`, casos UC-JUNICA): a conversa fica no centro, com a **lista de assuntos** ao lado (decisões, tarefas, avisos, chamados e conversas por dia, com módulo, importância e estado; filtro por estado e módulo; divisa de 200 a 480 px); a decisão chega como mensagem, uma por vez, com Sim, Editar e Depois, e Ctrl+Enter aprova a que está à vista; "Desfazer" aparece também na conversa; uma dica dentro do campo até a pessoa falar (o Tab preenche sem enviar) e o aviso de que a IA pode errar; Tarefas em duas listas (Com você, Com a Jana), com "Você deixou para depois" trazendo de volta a decisão adiada "Peça uma tarefa" entregando o pedido à conversa e "Avisos da Jana" com os desvios de meta, cada um com "Perguntar" na conversa, e "Sugestões da Jana" (clientes parados, quem deve, OS atrasadas) com "Pode fazer" que vira tarefa pela conversa; o registro que a decisão usou abre ao lado, em até três abas; no detalhe da tarefa, a janela **Ao vivo** mostra o que a Jana está lendo (só no trabalho longo, o único que lê dados), e o dono **orienta** a Jana (o texto entra nas etapas) e **assume** a tarefa ou a devolve. As peças e as rotas são as do motor da Forja (`/forja/motor`): nada sai para cliente sem o sim.
- Conectar meu Claude (`/ia/conectar-claude`, em Sistema, US-COPI-155): o dono liga o próprio Claude Desktop, vê as conexões e desliga. Só leitura e só a empresa dele (US-COPI-154).
- Conexões de IA (`/superadmin/conexoes-ia`, em Plataforma › Manutenção, US-COPI-156): só o superadmin vê quem ligou o Claude em cada empresa, o uso em 30 dias, e corta uma conexão ou todas da empresa.

## Gaps
- Aprimoramento necessário na função `context_recall`, que ainda não atende plenamente às expectativas.
- Expansão da cobertura de testes para minimizar a ocorrência de falsos positivos.
- Tela única, o que ainda falta do protótipo (inventário `TelaUnica-visual-comparison.md`): Prontos e assuntos (etapa 6), voz e o menu "+" do campo (etapa 7), comandos na conversa como "lembre que…" e "pare" (etapa 5), aprender depois do sim ("escrever sempre assim"), o resto do Plano / Jana Pro em Ajustes ("Comprar mais" e "Ver equipe"; o uso do mês entrou no #12584), escolher o destinatário na decisão e "Usar outro contato" no registro. Nenhuma linha do inventário foi medida ainda: os vereditos são de leitura do protótipo e do código.

## Última mudança
Desde a destilação anterior (2026-10-02): o chat da Jana chegou ao app (tela 25, #8596), e as telas 39 e 25 passaram a falar com a Jana por contrato do núcleo (#8614); a Jana passou a sugerir tributação no NfeBrasil (#8997), com a catraca de acoplamento NfeBrasil/Jana fechada (#9052); o SPEC das sessões CC fixou que `cc.read.team` vê só as próprias sessões (#9091); e o `FonteApuraRecorteCorretoTest` deixou de depender do dia do mês (#8613). Os contratos Pest das telas de governança Custos e QualidadeIa, que testam `CustosService` e `MemoriaMetrica`, passaram a morar em `Modules/Jana/Tests/Feature/Governance/` e rodam na lane `jana-pest` (#9368).

Atualização manual em 2026-12-16 (o destilador não rodou desde 2026-10-14): a tela única ganhou perguntas prontas, o aviso de que a IA pode errar e Ctrl+Enter no Sim (#12577), o "Desfazer" do prazo também na conversa (#12574), "Você deixou para depois" em Tarefas (#12580), "Peça uma tarefa" em Com a Jana (#12581), "Avisos da Jana" em Tarefas (#12586), "Sugestões da Jana" em Tarefas (#12594) e, no detalhe da tarefa, ao vivo, orientar e assumir (#12590).

Atualização manual em 2026-12-30: na tela única, o botão Tarefas segue contando as decisões em aberto e ganhou uma bolinha quando o motor marcou alguma para hoje (UC-JUNICA-87). Os títulos repetidos de uma cobrança ficam num botão só, "Ver os N títulos", com a lista ao lado (UC-JUNICA-97).

Atualização manual em 2026-12-31: as decisões de hoje chegam à tela antes das outras, então a frase "N coisas precisam de você hoje" conta o mesmo que o botão Tarefas, mesmo com a fila maior que 50 (UC-MOTOR-545). A mesma ordem vale em Decisões (`/forja/motor`).

Atualização manual em 2026-12-31: a cobrança e o lembrete ao cliente dizem "Mensalidade de julho" no lugar do código, quando a observação do título diz o mês, e só "Mensalidade", com o vencimento, quando o mês não é confiável (UC-MOTOR-546). Fora disso, segue "Título N", com o texto igual ao de antes (UC-MOTOR-547).

Atualização manual em 2026-12-30 (faixa do alto): com o menu por ramo, Memória, Metas, Conectar meu Claude e Jana Pro deixaram de ser abas e ficam em Ajustes da tela única; Decisões fica em Tarefas, e a mesa da equipe, no botão "Aprovar" da Equipe. As telas seguem abrindo pelo endereço e pela busca. Desde 2026-12-31, com a lista de assuntos, Painel, Alertas e Ações também saíram: a Conversa fica sozinha, sem faixa.

Atualização manual em 2026-12-31: em Tarefas, no celular e nas telas do trabalho, o cartão mostra primeiro o título, o valor, o atraso e a mensagem, com chance e conta em "Ver detalhes"; "Parquear" virou "Deixar para depois", também no celular (UC-MOTOR-551 a 553).

Atualização manual em 2026-12-31: na tela única, a frase ao lado do nome da Jana diz "Esperando você" ou "Nada esperando você" quando ela não tem nada andando (UC-JUNICA-98), e os botões Todas e Arquivadas não encolhem mais com a lista cheia (UC-JCHAT-20).

Atualização manual em 2026-12-31: o lembrete de orçamento, o contato com o cliente parado e o aviso de atraso seguem o tom que o dono escolheu para o cliente, como a cobrança (UC-MOTOR-548). No dia do prazo, o aviso diz que o pedido vai atrasar, não que já atrasou (UC-MOTOR-549).

Atualização manual em 2026-12-31 (Painel): os números do Painel passaram para a Visão geral (US-DASH-007) e a tela saiu, por decisão do [W]. `/ia`, com ou sem `?classico=1`, leva à tela única (UC-JUNICA-99). As metas ficam ao lado da conversa, e as ações sugeridas, em `/ia/acoes`.

Atualização manual em 2026-12-31 (assistente pessoal): a Jana mostra só o que é de quem a abre ([ADR 0516](../../decisions/0516-jana-assistente-pessoal-de-cada-usuario-emenda-0506.md)). A lista "Com a equipe" saiu de Tarefas; a decisão que está com outra pessoa não aparece nem conta, no botão ou no menu, até voltar para o dono depois de um dia sem resposta (UC-JUNICA-86).

## Proveniência (destilado de)

- audit `requisitos/Jana/AUDIT-GAPS-2026-08-10.md` — AUDIT-GAPS-2026-08-10.md
- audit `requisitos/Jana/AUDIT-SENIOR-2026-05-25.md` — AUDIT-SENIOR-2026-05-25.md
- audit `requisitos/Jana/AUDITORIA-IA-OS-2026-06-06.md` — AUDITORIA-IA-OS-2026-06-06.md
- audit `requisitos/Jana/AUDITORIA-KNOWLEDGE-ARCHITECTURE-2026-05-13.md` — AUDITORIA-KNOWLEDGE-ARCHITECTURE-2026-05-13.md
- audit `requisitos/Jana/AUDITORIA-MODO-C-2026-05-09.md` — AUDITORIA-MODO-C-2026-05-09.md
- audit `requisitos/Jana/AUDITORIA-SESSION-HANDOFF-2026-05-13.md` — AUDITORIA-SESSION-HANDOFF-2026-05-13.md
- audit `requisitos/Jana/AUDITORIA-design-as-code-token-driven-2026-06-22.md` — AUDITORIA-design-as-code-token-driven-2026-06-22.md
- audit `requisitos/Jana/AUDITORIA-fidelidade-anti-drift-codegen-2026-06-22.md` — AUDITORIA-fidelidade-anti-drift-codegen-2026-06-22.md
- audit `requisitos/Jana/AUDITORIA-reconciliacao-tripla-analise-por-setor-2026-06-22.md` — AUDITORIA-reconciliacao-tripla-analise-por-setor-2026-06-22.md
- handoff `handoffs/2026-09-21-1730-grade-analises-3-colunas-e-a-tabela-que-mentia.md` (2026-09-21) — 2026-09-21-1730-grade-analises-3-colunas-e-a-tabela-que-mentia.md
- handoff `handoffs/2026-09-21-1815-ponteiros-de-fechamento-no-doc-de-paridade-da-jana.md` (2026-09-21) — 2026-09-21-1815-ponteiros-de-fechamento-no-doc-de-paridade-da-jana.md
- session `sessions/2026-09-18-triagem-uc-orfaos-de-lane.md` (2026-09-18) — 2026-09-18-triagem-uc-orfaos-de-lane.md
- handoff `handoffs/2026-09-15-1915-distiller-freshness-uniao-e-floor-zero.md` (2026-09-15) — 2026-09-15-1915-distiller-freshness-uniao-e-floor-zero.md
