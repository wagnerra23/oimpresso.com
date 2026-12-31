---
id: cowork-producao-cv-casos
casos: Painel de produção (comunicação visual) · rota pcv / pcv-* no protótipo
irmaos: producao-cv-page.jsx · producao-cv-os.jsx · producao-cv-campo.jsx · producao-cv-data.jsx · producao-cv.css (forma)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então) + o teste que prova + se o protótipo já resolve
por_que: as telas existem só no protótipo. Sem os casos, o Code constrói pela aparência e testa o que renderiza, não o que a gráfica precisa.
owner: wagner
base: wagnerra23/oimpresso.com@main 0c29a8505b8b — memory/requisitos/Pcp/{SPEC,ADR-PROPOSAL,ROADMAP}.md · memory/research/2026-05-prospeccao/33-grade-producao-concorrentes.md
estado: protótipo pronto (2026-10-15) · backend inexistente · PCP autorizado e D1–D5 aprovados por [W] em 2026-10-15 (_DECISOES-W-2026-10-15.md) — módulo Modules/Producao
---

# Casos de uso — Painel de produção (OS como projeto)

> **Estatuto.** Derivados do protótipo e do SPEC do Pcp, **nunca de um `.tsx`** (não existe). Viram casos do
> `main` nas threads do playbook da Produção. Os caminhos de
> teste abaixo usam `Modules/Producao/` (D1 decidido em 2026-10-15).
>
> **Personas:** Wagner (gestor/PCP, 1440px) · operador de máquina (celular, toque ≥ 44px) · Larissa (balcão,
> 1280px) · instalador (celular, em campo).
>
> **Regras que valem para todos os UC:** `business_id` em toda leitura e escrita (ADR 0093) · apontamento é
> append-only (`pcp_appointments`, SPEC do Pcp) · horas e valores em PT-BR (vírgula decimal) · nenhum custo ou
> produtividade individual sem permissão (`producao.desempenho.ver`, LGPD Art. 7º).

## Como provar

| Camada | O que roda | Onde |
|---|---|---|
| **Contrato** | Pest, um `it('UC-PCV-NN · …')` por UC, tenant 98 × 99. Molde: `Modules/Crm/Tests/Feature/CrmPedidosContratoTest.php`. | `Modules/Producao/Tests/Feature/Producao<Vista>ContratoTest.php` (nome final = D1) |
| **Discriminante** | Todo teste semeia ao menos dois registros que só o critério certo separa (duas OS, uma atrasada e uma pronta; duas máquinas, uma acima do turno). | dentro do `it` |
| **Valor** | UC de custo e refugo provam a conta por dois caminhos: o número semeado conhecido e a soma devolvida (regra mestre de valor). Mudar fórmula de custo = aprovação [W]. | UC-PCV-15..18 |
| **Controle negativo** | Mutação citada no recibo: tirar o filtro de "pronto" e ver o UC-PCV-03 falhar. | `_saida-NN.md` |
| **Forma** | `design-diff --compare --check` contra o protótipo, escuro + claro, 1440 (gestor) / 1280 (balcão) / 390 (celular). | recibo da thread |
| **A11y** | A1–A12: alvo ≥ 44px no celular, foco visível, nada clicável sem nome, "Mover para…" sem arrastar, `role="timer"` no cronômetro. | recibo da thread |

**Legenda de estado:** ✅ o protótipo resolve (forma e regra visíveis) · 🟡 resolve em parte (diz o que falta) · ⬜ não resolve ainda.
Nenhum UC tem backend: ✅ quer dizer "pronto para virar Page", não "pronto em produção".

## Rastreabilidade

| UC | Caso de uso | Persona | Vista | Prio | Protótipo |
|----|-------------|---------|-------|------|-----------|
| UC-PCV-01 | Vejo o que trava a produção hoje e ajo dali | Gestor | Painel | must | ✅ |
| UC-PCV-02 | Os indicadores levam ao quadro já filtrado | Gestor | Painel | should | ✅ |
| UC-PCV-03 | "Atrasadas ou vencendo" é o mesmo número em toda a tela | Gestor | Painel · Quadro · Linha | must | ✅ |
| UC-PCV-04 | Fila de aprovação de arte com reenvio do link | Balcão | Painel · Ficha · Arte | must | ✅ |
| UC-PCV-54 | Manutenção preventiva por máquina, com aviso no Painel | Gestor | Postos · Painel | could | ✅ |
| UC-PCV-05 | Quadro por setor ou por máquina, com a etapa atual | Gestor · Balcão | Quadro | must | ✅ |
| UC-PCV-06 | Filtro por texto, situação e responsável, igual no quadro e na linha | Gestor · Balcão | Quadro · Linha | must | ✅ |
| UC-PCV-07 | O PCP move uma etapa à mão, e isso fica registrado | Gestor | Quadro | should | ✅ |
| UC-PCV-08 | Linha do tempo por máquina com fim de turno, bloqueio por arte e estouro | Gestor | Linha | must | ✅ |
| UC-PCV-09 | Gargalo previsto com sugestão de reprogramação aplicável e reversível | Gestor | Painel · Linha | should | ✅ |
| UC-PCV-55 | A semana de cada pessoa: etapas, instalações, tarefas, férias e a folga de cada dia | Gestor | Pessoas | should | ✅ |
| UC-PCV-56 | Trabalho marcado nas férias gera aviso, e passo para quem está livre | Gestor | Pessoas | should | ✅ |
| UC-PCV-57 | Tarefas de uma OS e tarefas avulsas na mesma lista | Gestor · Balcão | Tarefas · Ficha | should | ✅ |
| UC-PCV-58 | Quem não coordena vê só o que é dele: Meu dia, as OS em que tem etapa, sem valor em dinheiro | Operador | Meu dia · Quadro · Tarefas | must | ✅ |
| UC-PCV-59 | Distribuir a semana: o sistema propõe quem faz e quando, com o motivo, e o gestor confirma | Gestor | Pessoas | should | ✅ |
| UC-PCV-60 | Abrir a tarefa: situação, prazo, quem faz, prioridade, a OS dela e os comentários | Gestor · Operador | Tarefas | should | ✅ |
| UC-PCV-61 | Ver as tarefas por prazo ou por OS, buscar, e saber qual atrasa a OS | Gestor · Balcão | Tarefas | should | ✅ |
| UC-PCV-10 | A OS é um projeto: etapas, responsável, máquina, previsto × apontado | Gestor · Balcão | Ficha | must | ✅ |
| UC-PCV-51 | Tarefas da OS com responsável e prazo, e as duas datas da OS | Gestor · Balcão | Ficha · Painel · Quadro | should | ✅ |
| UC-PCV-11 | A arte aprovada fica travada e anda com a OS | Balcão · Operador | Ficha · Apontamento | must | ✅ |
| UC-PCV-12 | Roteiro por família vira as etapas da OS sem redigitar | Balcão | Roteiros → Ficha | must | ✅ |
| UC-PCV-13 | Roteiro tem no máximo 2 trilhas em paralelo que se juntam | Gestor | Roteiros | must | ✅ |
| UC-PCV-14 | Etapa opcional entra pela opção marcada no orçamento | Balcão | Roteiros → Ficha | must | ✅ |
| UC-PCV-15 | Custo real × esperado para o progresso, por OS | Gestor | Custo | must | ✅ |
| UC-PCV-16 | Material empenhado × consumido, com estouro sinalizado | Gestor | Ficha · Materiais | must | ✅ |
| UC-PCV-52 | Despesas da OS: o instalador lança com recibo, o escritório confere e decide se cobra do cliente | Instalador · Gestor | Celular · Instalação + Ficha · Custo | should | 🟡 |
| UC-PCV-17 | Refugo com motivo entra no custo real | Operador · Gestor | Ficha · Apontamento | must | ✅ |
| UC-PCV-53 | Inspeção da etapa e não conformidade até a ação corretiva | Qualidade · Gestor | Ficha · Painel | should | ✅ |
| UC-PCV-18 | Perdas por motivo e por máquina | Gestor | Custo | should | ✅ |
| UC-PCV-19 | O operador vê só as etapas dele hoje, na ordem | Operador | Apontamento | must | ✅ |
| UC-PCV-20 | QR abre a etapa certa e o cronômetro aponta início, pausa e fim | Operador | Apontamento | must | ✅ |
| UC-PCV-21 | Fechar a etapa passa a OS adiante e avisa o próximo | Operador | Apontamento | must | ✅ |
| UC-PCV-22 | Cronômetro esquecido fecha sozinho no fim do turno | Operador · Gestor | Apontamento · Painel | must | ✅ |
| UC-PCV-23 | Apontamento sem internet guarda e envia depois | Operador | Apontamento | should | ✅ |
| UC-PCV-24 | Agenda de instalação da equipe de campo | Gestor · Instalador | Instalação | must | ✅ |
| UC-PCV-25 | Checklist de campo com foto antes/depois e assinatura gera protocolo | Instalador | Instalação | must | 🟡 |
| UC-PCV-26 | Aproveitamento de mídia (sugestão de encaixe na versão 2) | Gestor | Painel | could | ✅ |
| UC-PCV-27 | Produtividade por setor sem expor o indivíduo sem permissão | Gestor | Painel | should `[LGPD]` | ✅ |
| UC-PCV-28 | Cada empresa vê só a sua produção | todos | todas | must `[T0]` | ⬜ |
| UC-PCV-29 | Uma fonte de eventos alimenta quadro, painel, linha, ficha, celular e instalação | todos | todas | must | ✅ |
| UC-PCV-30 | Reprogramar arrastando o bloco na linha do tempo (ou Alt + setas) | Gestor | Linha | must | ✅ |

---

## Painel

### UC-PCV-01 · Vejo o que trava a produção hoje e ajo dali · `must` · ✅
- **Persona:** Wagner, 8h da manhã.
- **Aceite:** Dado OS atrasadas, OS vencendo hoje, OS travadas por arte e uma máquina acima do turno · Quando abro o Painel · Então vejo os 4 indicadores e um alerta por problema, cada um com **uma ação** (ver na linha do tempo, abrir a OS) · E sem problema nenhum, nenhum alerta aparece (não há alerta decorativo).
- **Teste:** semear um caso de cada tipo + um dia limpo; o dia limpo devolve `alertas = []`.

### UC-PCV-02 · Os indicadores levam ao quadro já filtrado · `should` · ✅
- **Aceite:** Quando clico em "Atrasadas ou vencendo" · Então abre o Quadro com o filtro "Atrasadas ou vencendo" ligado e a contagem do filtro é igual à do indicador · Idem "Arte travando" · "Refugo" leva ao Custo.

### UC-PCV-03 · Um número só para atrasadas · `must` · ✅
- **Aceite:** Dado uma OS pronta com prazo vencido, uma em andamento vencida e uma vencendo hoje · Então o cabeçalho, o indicador e o filtro mostram **2** · E a OS pronta não conta.
- **Regra:** atrasada ou vencendo = prazo ≤ hoje **e** etapa atual ≠ pronto. Uma função só no servidor; as três telas leem dela.

### UC-PCV-04 · Fila de aprovação de arte · `must` · ✅
- **Aceite:** Dado OS com arte "aguardando" e "ajuste pedido" · Então a fila mostra o que o cliente disse e quando · E "Reenviar link" reenvia o **mesmo** link de prova (não gera arte nova) · E "Enviar nova prova" só aparece em "ajuste pedido".
- **No sistema:** a página pública `/arte/{token}` existe desde o #9645 e fica (D-ARTE-PAGINA, [W] 2026-10-21: não se reaproveita o link com código do Repair). O cliente aprova ou pede alteração sem login, o link vale uma resposta só e vence em 7 dias (UC-PCART-01..05). A fila com "Reenviar link" e "Enviar nova prova" está no Painel (UC-PCART-07).
- **No protótipo:** a fila fica no Painel; a página do cliente abre na ficha da OS › Arte › "Ver o que o cliente vê no link" (`producao-cv-prova.jsx`), com o mesmo conteúdo e as mesmas frases da `/arte/{token}`. Aprovar leva a OS para "Arte aprovada"; pedir alteração sem comentário é recusado e, com comentário, leva a OS para "Ajuste pedido". Depois de responder, o link mostra só a mensagem final.

### UC-PCV-54 · Manutenção preventiva · `could` · ✅
- **Origem:** backlog P3 do `ROADMAP.md` da Produção ("Manutenção preventiva máquinas", referência SAP PM e Odoo Maintenance). Ainda sem US no SPEC: o id US-PCP-023 que o ROADMAP usa é hoje o Romaneio de impressão.
- **Aceite:** Dado um plano por horas de uso (Mimaki, a cada 80 h, com 76 h desde a última) e um por dias (CNC, a cada 30 dias, última em 10/09) · Quando abro o Painel em 15/10 · Então aparece um alerta "vence em breve" para a Mimaki e um "vencida" para a CNC, cada um com "Ver o plano" · E os planos em dia não geram alerta · E "Registrar feita" em Postos e cadastros recomeça o plano no dia e tira o alerta.
- **Regra:** a pausa "Manutenção" do celular continua sendo a corretiva (a máquina parou); o plano é a preventiva.

## Quadro e linha do tempo

### UC-PCV-05 · Quadro por setor ou por máquina · `must` · ✅
- **Aceite:** Dado OS em etapas de setores diferentes · Então cada OS aparece **uma vez**, na coluna da etapa atual · E "Por máquina" mostra só máquinas com OS · E o cartão traz nº, prioridade, cliente, etapa atual + máquina, progresso, prazo, pendência de arte e responsável.

### UC-PCV-06 · Filtro igual no quadro e na linha · `must` · ✅
- **Aceite:** Dado o filtro "Travadas por arte" + responsável "Marcos" · Quando troco do Quadro para a Linha · Então o filtro continua e os blocos visíveis são os das mesmas OS · E "Limpar" volta tudo.

### UC-PCV-07 · O PCP move uma etapa à mão · `should` · ✅
- **Aceite:** Dado a OS no setor Impressão · Quando o PCP **arrasta o cartão** para a coluna Acabamento, ou usa ⋮ › "Mover para Acabamento" (teclado) · Então a OS muda de coluna · E o histórico da OS ganha "movida por <nome> de Impressão para Acabamento" · E o apontamento aberto na etapa anterior é fechado com motivo "movida pelo PCP".
- **Onde:** Quadro por setor, arrastando o cartão ou pelo menu ⋮ › "Mover para…". O histórico registra "Movida de <origem> para <destino> (à mão)" com quem moveu. Se a etapa de origem tinha apontamento rodando, ele é fechado e o histórico ganha "Fechou o apontamento aberto de <etapa> (<operador>) — motivo: movida pelo PCP". O aviso no quadro diz as duas coisas. Permissão: `producao.etapa.mover` (aprovada).

### UC-PCV-08 · Linha do tempo por máquina · `must` · ✅
- **Aceite:** Dado blocos programados hoje · Então cada máquina mostra a carga em horas · E o bloco travado por arte aparece tracejado · E o bloco que termina depois das 18h tem borda de estouro · E Hoje/Amanhã troca o dia.

### UC-PCV-09 · Gargalo com sugestão aplicável · `should` · ✅
- **Aceite:** Dado a Roland com 10,4 h para um turno de 10 h e a Latex com folga · Então o alerta diz as duas cargas e sugere mover a OS de menor duração que resolve · Quando aplico · Então o bloco muda de máquina, a Roland cai para 9,3 h, o operador recebe aviso · E "Desfazer" restaura.
- **Regra:** sugestão por regra simples (D5 = a, ADR-PROPOSAL). Nunca move sozinho.

## A OS como projeto

### UC-PCV-10 · Ficha da OS · `must` · ✅
- **Aceite:** Abrir a OS mostra progresso, tempo apontado/previsto, custo real/orçado e as abas Etapas · Arte e arquivos · Materiais · Custo · Refugo · Histórico · Em Etapas cada linha traz setor, máquina, responsável, previsto × apontado (vermelho quando passa) e situação.
- **Forma:** drawer lateral de 760px (PT-02), não modal.
- **Decisão pendente [W] (2026-11-12):** no sistema a Ficha virou **página** (`/producao/ordens/{id}`), declarado no charter `Os/Show.charter.md`, para o Quadro e a Linha abrirem a Ficha por endereço. Pela UI-0029 o protótipo manda na forma e não se abre exceção por tela, então o sistema segue o protótipo, a não ser que o [W] mude o próprio protótipo.
  - **Exemplo.** O Diego vê um problema na OS-2611 e manda o link para a Ana no WhatsApp.
    - *Hoje no sistema (página):* o link abre a Ficha da OS-2611 numa tela separada, fora do Quadro.
    - *Hoje no protótipo (painel lateral):* abrir o painel não muda o endereço, então o link abre a tela inicial da Produção e a Ana precisa achar a OS-2611. F5 fecha o painel (medido no protótipo em 2026-11-12).
    - *Com (B):* o link abre o Quadro com o painel da OS-2611 já aberto, e o F5 mantém o painel aberto. Fica a forma do protótipo e o link continua funcionando.
  - **(B) — recomendada:** o sistema segue o protótipo. A Ficha abre no painel lateral de 760px, por cima do Quadro e da Linha, e o endereço guarda a OS aberta (por exemplo `/producao/quadro?os=2611`). O endereço de hoje, `/producao/ordens/{id}`, passa a levar ao Quadro com o painel aberto, para os links já enviados continuarem valendo.
  - **(A):** o [W] muda o próprio protótipo para desenhar a Ficha como página, e o sistema fica como está.
  - **Merge deste PR = (B).** Para (A), comente no PR.

### UC-PCV-51 · Tarefas da OS · `should` · ✅
- **Origem:** P-099, comparação com concorrentes de 2026-10-23 (Printavo). Backlog em `Modules/Producao/Resources/js/Pages/Producao/Apontamento/Index.casos.md`.
- **Aceite:** Dado uma OS que precisa de "separar as chapas" e "fechar o arquivo de corte" · Quando crio as duas tarefas com responsável e prazo · Então cada responsável é avisado no app (D-AVISO: WhatsApp só para o cliente) · E a aba Tarefas e o cartão do quadro mostram quantas faltam · E a tarefa vencida aparece como atrasada no Painel · E a ficha mostra a data da produção e a combinada com o cliente (decisão [W] de 2026-10-20).
- **Regra:** falta de material não vira tarefa; segue o fluxo de Aguardando material (UC-PCMAT-02), que abre a compra.
- **Teste:** duas tarefas na mesma OS, uma com prazo vencido e uma no prazo; o Painel lista só a vencida. Sem tarefa vencida, o widget não aparece.

### UC-PCV-55 · A semana de cada pessoa · `should` · ✅
- **Origem:** [W] 2026-12-31. As 5 abas do sistema (Painel, Quadro, Linha do tempo, Roteiros, Postos e cadastros) e a entrada no Painel ficam como estão; entram Pessoas e Tarefas. Custo real × orçado e Instalação seguem na barra, e Apontamento e Terminal ficam no botão "Telas do operador" ([W] 2026-12-31).
- **Aceite:** Dado Diego com horário marcado além do turno e Paula com parte do dia livre · Quando abro Pessoas · Então vejo uma linha por pessoa e uma coluna por dia, com o que cada um tem marcado · E a célula do Diego diz "Passa do turno", com o atalho para reprogramar na Linha do tempo, e a da Paula diz quantas horas estão livres · E ando para a semana anterior e a próxima · E clicar em um trabalho abre a ficha da OS.
- **Regra:** a aba só lê; cada módulo segue dono do que é seu. As horas são as já programadas contra o turno da empresa, e duas máquinas no mesmo horário contam uma vez. Não é produtividade individual (`producao.desempenho.ver`, LGPD Art. 7º). Férias aparecem sem o motivo da licença.
- **No sistema:** o formato é o da Agenda de instalação (`/comunicacao-visual`), que hoje mostra só instalações e visitas. Faltam nela as etapas da fábrica, as tarefas e as férias.
- **Teste:** dois blocos sobrepostos de 08h às 10h e de 09h às 11h somam 3 h, não 4. Empresas 98 e 99 com etapa no mesmo dia: a 98 só vê a dela.

### UC-PCV-56 · Trabalho marcado nas férias · `should` · ✅
- **Aceite:** Dado Rafa de férias e com uma instalação e uma tarefa no período · Quando abro Pessoas · Então um aviso no alto lista os dois trabalhos · E cada um tem o botão de passar para alguém livre do mesmo setor · E, ao passar, o trabalho sai da linha dele e entra na da outra pessoa · E a tarefa sem responsável também aparece no alto, para eu escolher quem faz.
- **Teste:** pessoa com outra instalação no mesmo dia não é oferecida; sem ninguém livre, o aviso leva à OS.

### UC-PCV-57 · Tarefas em um lugar · `should` · ✅
- **Aceite:** Quando crio uma tarefa · Então escolho se ela é de uma OS ou avulsa, com responsável opcional e prazo · E a de uma OS aparece também na ficha e no cartão do quadro · E a lista separa atrasadas, para hoje, próximas e concluídas · E concluir pode ser desfeito.
- **No sistema:** a tarefa (`essentials_to_dos`) já guarda a OS (US-ESS-024, 2026-12-31). Falta mostrá-la na Produção e na ficha da OS. Empresa sem o módulo Produção segue com Tarefas e Calendário como estão.
- **Teste:** a tarefa criada na ficha da OS aparece em Tarefas e em Pessoas no dia do prazo; tarefa de outra empresa não aparece nem pelo endereço direto.

### UC-PCV-58 · A visão do operador · `must` · ✅
- **Aceite:** Dado Diego, da impressão, sem permissão de gestão · Quando abre a Produção · Então cai em "Meu dia", com as etapas dele na ordem da hora e a próxima destacada · E Quadro e Tarefas mostram só o que é dele · E ele não move cartão, não passa trabalho a outra pessoa e não vê custo, sinal nem histórico com valores na ficha · E pode assumir uma tarefa sem responsável.
- **Regra:** o servidor filtra; a tela não recebe o que a pessoa não pode ver. Esconder o botão não basta.
- **Teste:** com o usuário do Diego, pedir a etapa da Paula e o custo da OS direto pela rota é recusado; a resposta das abas não traz outro responsável.
- **No sistema:** o "Meu dia" já existe em `/comunicacao-visual/dia`, só com instalações. É ele que passa a mostrar também as etapas da fábrica; não nasce outra tela.
- **No desenho:** a faixa "Ver como" troca o papel e não existe no sistema.

### UC-PCV-59 · Distribuir a semana · `should` · ✅
- **Aceite:** Dado etapas sem dia marcado · Quando o gestor toca em "Distribuir a semana" · Então vê uma prévia dos próximos 5 dias úteis com quem faz, dia, hora e o motivo de cada escolha · E o que não coube aparece em "Ficam sem dia", com a razão · E nada muda até "Confirmar" · E "Desfazer" volta cada responsável ao que era.
- **Regra, na ordem:** a OS que vence antes; a etapa anterior pronta; quem faz aquele setor e tem espaço na jornada; o dia mais cedo; no empate, quem é do setor. Férias, feriado e material a caminho empurram o dia. Arte sem aprovação, sinal não pago e falta de material sem compra deixam a etapa de fora. O que já tem hora marcada ou já começou não sai do lugar. Instalação segue na agenda dela.
- **O gestor manda:** troca a pessoa entre as que fazem aquela etapa, ou tira a etapa; as seguintes da mesma OS são recalculadas. Escolha que passa do prazo é aceita, com o aviso.
- **Teste:** nenhuma pessoa nem máquina com dois trabalhos na mesma hora; nada fora da jornada; nenhuma etapa antes da anterior; confirmar duas vezes programa uma só; se outra pessoa programou a etapa depois da prévia, a confirmação recusa essa etapa e mostra qual; prévia e confirmação só alcançam OS da própria empresa.
- **Medido no desenho (2026-12-31):** de 10 etapas sem dia, 5 distribuídas e 5 de fora com motivo; 0 choque, 0 fora da jornada, 0 fora do prazo.
- **No sistema falta:** a jornada e os setores de cada pessoa no cadastro. O posto já tem operadores (`pcp_posto_operadores`) e a gravação já existe (`AlocacaoDaEtapa`), uma etapa por vez.

### UC-PCV-60 · Abrir a tarefa · `should` · ✅
- **Aceite:** Quando toco no nome da tarefa · Então ela abre ao lado da lista, com a situação (a fazer, em andamento, parada, concluída), o prazo, quem faz (uma ou mais pessoas), a prioridade, a OS com as duas datas, a descrição e os comentários · E "Parada" pede o motivo, que fica como comentário · E a lista mostra "Em andamento", "Parada", "Urgente" e quantos comentários há.
- **Quem não coordena:** muda a situação e comenta nas tarefas dele; prazo, pessoas e prioridade são só leitura.
- **Regra:** nenhum campo novo. São os que `essentials_to_dos` já tem, com os quatro valores de situação e os quatro de prioridade.
- **Teste:** "Parada" sem motivo não grava; quem não tem `essentials.edit_todos` recebe recusa na rota ao mudar o prazo; a tarefa de outra empresa não abre pelo endereço.
- **No sistema falta:** o gestor da Produção que não é administrador só recebe as tarefas que criou ou que são dele (`TodoService::scopedQueryForUser`); a aba precisa mostrar a ele as das OS que ele coordena e as sem responsável. O operador também não recebe hoje a tarefa sem responsável que o UC-PCV-58 deixa assumir.
- **No sistema falta:** mudar só o prazo, só a pessoa ou só a prioridade. Hoje só a situação grava sozinha (`only_status`); o resto passa pelo formulário inteiro.

### UC-PCV-61 · Por prazo ou por OS · `should` · ✅
- **Aceite:** Quando escolho "Por prazo" · Então vejo atrasadas, para hoje e próximas, e no mesmo dia a urgente vem antes · Quando escolho "Por OS" · Então cada OS mostra as tarefas em aberto dela, quantas já foram concluídas e a data que o cliente espera, da que vence antes para a que vence depois, e as sem OS ficam no fim · E a busca acha pelo nome, pelo número da OS ou pelo cliente, com ou sem acento.
- **Aviso:** a tarefa em aberto que vence depois da data da produção da OS diz isso na linha: do jeito que está, ela atrasa a OS.
- **Concluídas:** ficam recolhidas. Concluir mostra "Desfazer".
- **Teste:** a tarefa com prazo no mesmo dia da produção não recebe o aviso; a do dia seguinte recebe; a concluída, não.

### UC-PCV-11 · Arte aprovada travada · `must` · ✅
- **Aceite:** Dado a arte aprovada às 16:40 · Quando alguém troca o arquivo da arte · Então a OS volta para "aguardando aprovação" e um novo link é enviado · E o operador, no celular, abre sempre a versão aprovada.
- **No sistema:** trocar o arquivo depois de aprovada (`POST /producao/ordens/{id}/arte/trocar`) reabre a aprovação com link novo, e a arte que vale (`GET /producao/ordens/{id}/arte`) segue sendo a última aprovada (UC-PCV-11 em `Modules/Producao/Resources/js/Pages/Producao/Apontamento/Index.casos.md`).
- **Onde:** aba "Arte e arquivos" da OS. Com a arte aprovada aparece "Trocar o arquivo da arte": informar o link do arquivo novo cria a versão seguinte, a OS volta para "aguardando aprovação" e sai link novo. A lista "Versões da arte" mostra cada versão com a situação, e marca a que vale para a produção. O celular do operador mostra sempre a última aprovada, mesmo com uma troca esperando o cliente.
- **Recusas (as frases do sistema):** sem arte aprovada, "Ainda não há arte aprovada: peça a aprovação do cliente."; com ajuste pedido, "O cliente pediu ajuste: mande a nova prova pela aprovação pendente."; com o mesmo arquivo, "Este é o arquivo já aprovado."; OS encerrada, "Esta OS já foi encerrada." Na tela só pode aparecer a do mesmo arquivo, porque o botão existe apenas com a arte aprovada.

### UC-PCV-12 · Roteiro vira etapas · `must` · ✅
- **Aceite:** Dado o orçamento aprovado de um produto da família "Projeto com instalação" · Então a OS nasce com as etapas do roteiro, máquinas e tempos calculados (quantidade ÷ capacidade do posto) · E ninguém redigita etapa.
- **Onde:** botão "Nova OS do orçamento" no topo da Produção. O orçamento escolhido traz o roteiro da família, as etapas com máquina e tempo, e a OS entra no quadro.
- **Conversão de unidade:** quando o posto mede em outra unidade, o roteiro diz quanto vale. A Router CNC recebe chapas (chapa de ACM de 6,1 m², arredondando para cima) e o recorte recebe metros lineares (4 m por m² de adesivo, média da família). Posto com unidade diferente e sem conversão no roteiro não ganha tempo inventado: a tela avisa e o tempo fica fora da previsão.

### UC-PCV-13 · No máximo 2 trilhas · `must` · ✅
- **Aceite:** O roteiro aceita até 2 trilhas em paralelo, e elas sempre terminam numa etapa de junção nomeada · Uma 3ª trilha ou trilha sem junção é recusada ao salvar.
- **Por quê:** linha reta faz a impressão esperar a serralheria sem motivo; fluxograma livre ninguém treina.
- **Nas outras telas:** a Ficha da OS mostra as duas trilhas lado a lado com a junção. Na Linha do tempo, cada bloco de etapa em paralelo leva a marca "Trilha A" ou "Trilha B", e o bloco da junção leva "Junta A + B". Ao reprogramar, as duas trilhas podem se sobrepor no horário, mas dentro de cada trilha a ordem vale (a OS-2617 não deixa a Dobra e solda começar antes do fim do Corte CNC das faces) e a junção só começa quando as duas terminam. É a mesma regra do sistema (`ProgramacaoDoRoteiro` e `SituacaoDaOrdem`).

### UC-PCV-14 · Etapa opcional pelo orçamento · `must` · ✅
- **Aceite:** Dado o roteiro de adesivo com "Laminação · só com laminação" · Quando o orçamento vem **sem** laminação · Então a OS nasce sem essa etapa · Com laminação · Então nasce com ela.
- **Regra:** as opções aparecem só para leitura no passo "orçamento aprovado → OS". Ligar uma etapa na hora criaria trabalho que o cliente não pagou; para mudar, refaz-se o orçamento. A etapa opcional dentro de uma trilha paralela continua na trilha dela.
- **Exemplos no protótipo:** ORC-1184 (adesivo com laminação) nasce com a Laminação; ORC-1190 (adesivo sem laminação) nasce sem ela.

## Custo, material e perdas

### UC-PCV-15 · Custo real × esperado · `must` valor · ✅
- **Aceite:** Dado uma OS orçada em 1.000,00, com 50% de progresso e 620,00 gastos · Então "esperado agora" = 500,00 e o desvio = +24% · E com 0% de progresso o esperado é 0,00 (sem dividir por zero).
- **Regra:** custo real = horas apontadas × custo-hora do posto + material baixado + refugo. Custo-hora é cadastro do posto, não constante.

### UC-PCV-16 · Empenhado × consumido · `must` · ✅
- **Aceite:** Dado 124 m² de lona empenhados e 133,4 m² baixados · Então o saldo mostra "estourou 9,4 m²" em vermelho · E o estouro entra no custo real e gera alerta ao PCP.
- **Integração:** empenho nasce do orçamento aprovado e reserva estoque; baixa vem do apontamento.

### UC-PCV-52 · Despesas da OS · `should` valor · 🟡
- **Origem:** P-098, comparação com concorrentes de 2026-10-23 (Omie). Backlog em `Modules/Producao/Resources/js/Pages/Producao/Apontamento/Index.casos.md`.
- **Quem lança:** quem gasta é a equipe de campo. O instalador lança pelo celular, na tela de Instalação, com a foto do recibo obrigatória, e **não** escolhe se a despesa é cobrada do cliente — ele não sabe o que foi combinado no orçamento. Quem cuida do custo confere na ficha da OS (aba Custo) e decide; também lança o que chegou por outro caminho, já conferido.
- **Aceite (campo):** Dado uma instalação fora da cidade · Quando o instalador lança o estacionamento pelo celular sem a foto do recibo · Então o lançamento fica bloqueado · E com a foto a despesa entra na OS como "Aguardando conferência", com o nome dele.
- **Aceite (escritório):** Dado uma despesa aguardando conferência · Quando quem cuida do custo marca "Cobrar do cliente" ou "Só no custo" · Então ela sai de "Aguardando conferência" e soma no total escolhido · E a marcada "cobrar do cliente" vai para o faturamento da venda, separada do serviço · E a não reembolsável entra no custo real · E despesa aguardando não entra em nenhum dos dois totais.
- **Falta (decisão [W]):** como a despesa reembolsável aparece na nota. Se entrar no total da venda, a regra A de 2026-10-21 (`Fiscal/Nfse.casos.md`) divide pelo bruto entre NF-e e NFS-e.
  - **Exemplo (valores de exemplo, 2026-11-12).** Venda de fachada: placa 800 (mercadoria, NF-e) + instalação 200 (serviço, NFS-e) = 1.000. O instalador paga 20 de estacionamento, e o escritório marca "Cobrar do cliente".
  - **(A) Entra na venda como acréscimo:** a venda passa a 1.020. Pela regra A, os 20 se dividem pelo bruto: 80% na NF-e e 20% na NFS-e. Ficam NF-e 816 e NFS-e 204. O cliente recebe uma cobrança só, mas a despesa passa a fazer parte do valor das notas, e o imposto delas é calculado sobre esse valor.
  - **(B) Fica fora das notas:** as notas continuam NF-e 800 e NFS-e 200. Os 20 viram uma cobrança separada no financeiro, "Reembolso de despesa da OS", com o recibo anexado. O cliente recebe dois valores.
  - **Merge não escolhe:** mexe em valor e em imposto. Comente (A) ou (B) no PR; vale conferir com a contabilidade antes. O código só nasce depois, com o antes → depois do faturamento mostrado ao [W].
- **Valor:** regra mestre. A soma dos dois totais tem de bater com a soma das despesas lançadas (dupla prova), e o antes → depois do faturamento vai ao [W] antes de ligar.

### UC-PCV-17 · Refugo com motivo · `must` valor · ✅
- **Aceite:** Quando o operador registra refugo (etapa, motivo da lista fechada, m²) · Então o refugo entra na aba Refugo e no custo real da OS · E o motivo é obrigatório.

### UC-PCV-53 · Inspeção e não conformidade · `should` · ✅
- **Origem:** US-PCP-033 (P2), lacunas de 2026-10-25 (referência TOTVS e SAP).
- **Aceite:** Dado uma etapa já feita ou em andamento · Quando quem tem o papel de qualidade registra a inspeção · Então "aprovada" fica no histórico da OS · E "não conforme" exige motivo e foto e abre uma não conformidade · E a não conformidade passa por "aberta" → "em ação" (ação corretiva com responsável e prazo, avisado no app) → "encerrada" (com a verificação de que resolveu) · E o Painel lista as não encerradas, e não aparece quando não há nenhuma.
- **Regra:** a inspeção não se apaga; corrigir é inspecionar de novo. Refazer a peça continua no "Reprovar no controle" (US-PCP-027), que manda a etapa de origem para retrabalho.
- **Teste:** duas inspeções na mesma OS, uma aprovada e uma não conforme; só a não conforme gera não conformidade. Encerrar sem ação corretiva não é possível.

### UC-PCV-18 · Perdas por motivo e por máquina · `should` · ✅
- **Aceite:** Dado refugos de 30 dias · Então o Custo mostra o total e o ranking por motivo e por máquina · E a soma das barras = o total (dupla prova).

## Celular do operador

### UC-PCV-19 · Minhas etapas de hoje · `must` · ✅
- **Aceite:** Dado o operador Diego · Quando abre o app · Então vê só as etapas atribuídas a ele hoje, na ordem programada, com máquina e horário · E não vê etapas de outro operador.

### UC-PCV-20 · QR e cronômetro · `must` · ✅
- **Aceite:** Quando lê o QR da OS · Então abre a etapa dele naquela OS (não a OS inteira) · E Iniciar/Pausar/Concluir gravam apontamentos append-only com usuário, máquina e horário · E o cronômetro tem `role="timer"` e botões ≥ 44px.

### UC-PCV-21 · Fechar a etapa passa adiante · `must` · ✅
- **Aceite:** Quando o operador conclui a etapa · Então a OS vai para a próxima etapa do roteiro (ou para a junção, se a outra trilha já terminou) · E o responsável seguinte é avisado.

### UC-PCV-22 · Cronômetro esquecido · `must` · ✅
- **Aceite:** Dado um apontamento aberto às 18h · Então o sistema fecha às 18h com marca "fechado automaticamente" e avisa o PCP · E o operador pode corrigir no dia seguinte com justificativa (o original fica).
- **Onde:** o Painel da Produção mostra o aviso "Cronômetro fechado sozinho no fim do turno" com quem, a etapa e o dia, e o botão para abrir a OS. Na ficha da OS › Histórico fica o apontamento "fechado automaticamente" na hora do fim do turno (vem do turno configurado, não de um 18h fixo) e o botão Corrigir, com justificativa obrigatória. A correção entra no histórico, o registro original fica, e o aviso some do Painel.

### UC-PCV-23 · Sem internet · `should` · ✅
- **Aceite:** Dado o celular offline · Quando o operador aponta · Então o evento fica guardado com a hora real · E ao voltar a rede é enviado uma vez só (sem duplicar).
- **Onde:** vista **Apontamento**, caixa "Simular celular sem internet". Sem rede, cada toque (iniciar, pausar, concluir, refugo) fica guardado no celular com a hora em que aconteceu, e o celular mostra "N apontamento(s) guardado(s) no celular · Envia sozinho quando a internet voltar" (as frases da tela real). Concluir a etapa sem rede avisa que a OS só passa adiante quando a internet voltar. Ao voltar, a fila sai na ordem dos toques, o histórico da OS recebe cada um com a hora do toque, e cada toque leva uma chave: reenviar a mesma chave não grava de novo.
- **No sistema:** `Modules/Producao/Resources/js/Pages/Producao/Apontamento/_lib/fila.ts` (fila por usuário no celular) e a idempotência pela chave no servidor (UC-PCV-23 e UC-PCIMP-03 em `Apontamento/Index.casos.md`).

> **Modo terminal (tablet preso à máquina).** O caso é o UC-PCV-41, em `Producao-celular.casos.md` (forma T1 do `Mobile Producao.dc.html`, thread 12). Desde 2026-10-29 ele também está neste protótipo, na vista **Terminal**: romaneio do posto, entrada por crachá ou PIN, recusa de quem não opera o posto (US-PCP-030), botões de 88px e volta ao crachá depois de 2 minutos sem toque.

## Instalação

### UC-PCV-24 · Agenda de instalação · `must` · ✅
- **Aceite:** A agenda mostra dia, hora, cliente, endereço, OS, equipe, duração e veículo · E a OS só entra em "Instalação" quando todas as etapas de fábrica fecharam.

### UC-PCV-25 · Checklist com foto e assinatura · `must` · 🟡
- **Aceite:** Dado o checklist da instalação · Então "Concluir" só habilita com foto antes, foto depois e assinatura · E ao concluir nasce um protocolo (PDF) com fotos, checklist, horário e assinatura, anexado à OS e enviado ao cliente.
- **Falta:** captura real de câmera e assinatura na tela; o protótipo simula com toque.

## Transversais

### UC-PCV-26 · Encaixe de mídia · `could` · ✅
- **Aceite (versão 1, D-ENCAIXE de 15/10):** Dado a mídia que o operador informou no apontamento das OS de uma bobina · Então mostra o % aproveitado e a sobra · E não mostra sugestão de agrupamento.
- **Versão 2:** a sugestão de agrupamento com a economia em m² e R$ (encaixe na bobina).
- **Onde:** widget "Aproveitamento de mídia" do Painel, com a escolha da bobina. O % é a área das peças das OS dividida pela mídia que o operador informou no apontamento, e a sobra é o resto. Só entram as OS com a impressão concluída, porque a impressão em andamento ainda vai gastar mídia. Exemplo: Lona 440 g 1,60 m, OS-2603 (120 m² em 133,4 m²) e OS-2598 (88 m² em 90,8 m²), 92,8% aproveitado.
- **Do apontamento ao Painel:** ao concluir a impressão no celular com "Mídia usada até agora" preenchida, a OS entra na conta da bobina dela. Sem internet, a mídia segue a fila do UC-PCV-23 e só entra quando o toque chega. Mídia informada menor que a área das peças deixa a OS fora da conta, com o aviso "Confira o apontamento".
- **Versão 2 (fora deste caso):** a sugestão de encaixe na bobina. No sistema, o simulador já existe (`AproveitamentoDeMidia`, US-PCP-024); o agregado do Painel ainda não (`PainelDaProducao` o lista como fora do corte).
- **Decisão pendente [W] (2026-11-12):** o simulador de bobina (#9666, 20/10) entrou antes da hora pela D-ENCAIXE, que deixou o encaixe para a versão 2. A versão 1 (o % aproveitado) não existe no sistema e não está em nenhuma etapa. Os dois respondem perguntas diferentes:
  - **Exemplo.** Quatro banners de 0,80 × 6 m numa lona de 1,60 m.
    - *Simulador (antes de imprimir):* "um por vez gasta 24 m de bobina; dois lado a lado, 12 m". Diz quanto **vai** gastar.
    - *Versão 1 (depois de imprimir):* o operador informa que usou 13 m (20,8 m² de mídia). As peças somam 19,2 m², então o Painel mostra **92% aproveitado** e 1,6 m² de sobra. Diz quanto **gastou** de verdade.
  - **(A) — recomendada:** o simulador fica como está, e a versão 1 entra numa etapa do roteiro (widget do Painel, como no protótipo). Os dois convivem: um planeja, o outro mede.
  - **(B):** o simulador substitui a versão 1. O % aproveitado não é feito, e o Painel segue sem mostrar quanto de mídia se perdeu de verdade.
  - **Merge deste PR = (A).** Para (B), comente no PR.

### UC-PCV-27 · Produtividade sem expor o indivíduo · `should` `[LGPD]` · ✅
- **Aceite:** Sem `producao.desempenho.ver` · Então a produtividade aparece só por setor · Com a permissão · Então aparece por pessoa · E o acesso fica no log.
- **Onde:** Painel › "Produtividade por setor (semana)". Sem a permissão, só a tabela por setor, sem nenhum nome (antes ela mostrava uma coluna "Quem" com os nomes, o que contrariava este caso). Com a permissão (no protótipo, o checkbox "Ver como quem tem producao.desempenho.ver"), aparece também a tabela por pessoa, e cada abertura vai para o log em nome de quem abriu. Permissão: `producao.desempenho.ver` (aprovada).

### UC-PCV-28 · Cada empresa vê só a sua produção · `must` `[T0]` · ⬜
- **Aceite:** Dado OS, máquinas, apontamentos e instalações das empresas 98 e 99 · Então nenhuma vista, contagem ou alerta da 98 mostra dado da 99 · E o QR de uma OS da 99 lido por operador da 98 responde "OS não encontrada".

### UC-PCV-30 · Reprogramar arrastando na linha do tempo · `must` · ✅
- **Aceite:** Dado um bloco da Roland às 14:30 · Quando o PCP arrasta para as 15:00 · Então ele encaixa de 15 em 15 min e o horário muda · Quando arrasta para a HP Latex (mesmo setor) · Então muda de máquina · Quando tenta soltar na CNC (outro setor) · Então a linha fica marcada como fora e nada muda · Quando o novo horário choca com outro bloco · Então recusa e diz com qual OS choca · Quando passa das 18h · Então move e marca estouro.
- **Teclado:** foco no bloco + Alt+←/→ (15 min) e Alt+↑/↓ (máquina do mesmo setor). Enter abre a OS.
- **Registro:** cada reprogramação vira evento (UC-PCV-29) e avisa o operador da máquina de destino no app (D-AVISO). Bloco concluído não move; bloco travado por arte move, mas segue travado.
- **Permissão:** `producao.etapa.mover` (a mesma do UC-PCV-07).

### UC-PCV-29 · Uma fonte de eventos para todas as telas · `must` · ✅
- **Aceite:** Dado um evento novo (operador inicia etapa, cliente aprova arte, PCP move ou reprograma, refugo, correção de apontamento, OS criada do orçamento, instalação concluída) · Então ele aparece **sem recarregar** no cartão do quadro (último evento), no painel lateral de Eventos do quadro, em "Acontecendo agora" no Painel, nos "Eventos das máquinas hoje" da Linha (se tiver máquina) e no Histórico da ficha · E é o mesmo registro em todas (append-only; correção é evento novo, não edição).
- **Filtros:** o painel de eventos do quadro mostra só eventos das OS visíveis no filtro; a Linha filtra pela máquina clicada.
- **Teste:** gravar um evento e ler as 5 superfícies pelo mesmo endpoint/consulta; um evento da empresa 99 não aparece em nenhuma (UC-PCV-28).
- **A11y:** as listas de eventos anunciam acréscimos (`aria-live="polite"`).

---

## Bateria a11y no protótipo (2026-10-15)

Sonda nas 7 vistas: elementos com foco sem nome **0** · `th` sem `scope` **0** · imagem sem `alt` **0** · um `h1` por vista · alvo < 44px no celular **1** (link "Abrir no mapa", 32px → corrigido para 44px).
Achado que **não é desta tela**: o ícone do `Alert` tom `info` do DS sai sem `aria-hidden` (1 por vista que usa info — Linha e Roteiros). Vai para `ds-atomos` como pedido de componente; a Page não deve contornar.
Não medido aqui: contraste (exige a sonda do protocolo com caso de sanidade) — fica para a A1 do Code.

## O que ainda falta (fora dos UC acima)

**Decisão [W]** — D-PCP, D1–D5 e permissões aprovados em 2026-10-15 (`_DECISOES-W-2026-10-15.md`). Restam as perguntas do formulário de 15/10 (relação com CV/Repair/Fabricação, piloto, turno, canal de aviso, empenho de estoque, encaixe, ordem das fases). O link de prova já foi decidido em 2026-10-21 (D-ARTE-PAGINA: fica a `/arte/{token}`).

**Forma (dá para fazer aqui, no protótipo)**
Nada pendente. Os estados carregando, vazio e erro ficam no ajuste "Estado dos dados" do painel de ajustes do protótipo. O vazio é próprio de cada vista e fala com quem usa aquela tela; o botão "Nova OS do orçamento" só aparece no Painel e no Quadro.

**Só no Code**
7. Tabelas `pcp_workstations`, `pcp_operations`, `pcp_appointments` (append-only), `pcp_schedules` (SPEC do Pcp).
8. Fechamento automático às 18h, fila offline, envio de aviso ao próximo responsável.
9. Encaixe de mídia (algoritmo), PDF do protocolo de instalação, captura de câmera e assinatura.
