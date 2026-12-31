---
id: resources-js-pages-comunicacao-visual-index-charter
page: /comunicacao-visual
component: resources/js/Pages/ComunicacaoVisual/Index.tsx
bundle_source: prototipo-ui/cowork/Wagner/comunicacao-visual-page.jsx  # 2026-09-06 [C]: porte REVERSO do vivo no Cowork (shell: "Telas que existiam no vivo e faltavam no Cowork") — fonte de bundle, não design aprovado (§5 2026-08-28)
related_us: [US-COMVIS-001, US-COMVIS-003, US-COMVIS-020, US-COMVIS-021, US-COMVIS-022, US-COMVIS-023, US-COMVIS-030, US-COMVIS-032, US-COMVIS-033, US-COMVIS-043, US-COMVIS-044, US-COMVIS-052, US-COMVIS-053, US-COMVIS-059, US-COMVIS-061]
related_us_nota: "2026-09-06 [C]: a tela É a calculadora por m² (US-COMVIS-001 · P0) — declarado ao tocar o charter (charter-us-lint no-new-lie)"
related_prototype: "n/a — ferramenta bespoke (calculadora de m²) construida do Design System; arquetipo unico no repo (so 1 tela do tipo), sem padrao de tela dedicado"
status: draft
---

# Charter — Pages/ComunicacaoVisual/Index.tsx

> Charter MWART F1.5 (ADR 0107 visual-comparison gate) — Comunicação Visual landing.

## Persona-alvo

Larissa-equivalente — dona/operadora gráfica pequena (1-5 funcionários, ~R$ [redacted Tier 0]k/mês). Monitor 1280px típico. Cenário: chega no balcão, precisa abrir orçamento ou checar PCP rápido.

## Objetivo desta página

Calculadora de orçamento por m² do vertical ComVis (US-COMVIS-001 · P0). É o que a tela faz hoje:

1. **Peças do orçamento** — linhas com material (catálogo do business), descrição, largura × altura × qtd e R$/m²; área e subtotal por peça calculados na hora.
1b. **Acabamentos por peça** (BRIEFING I2, 2026-12-11) — cada peça escolhe acabamentos do catálogo da empresa (ilhós, bainha, solda), com metros ou quantidade opcionais; a prévia soma pela mesma base do servidor e, ao conferir, a peça mostra a área cobrada e a emenda que o servidor acrescentou (UC-CVACB-01, 03, 05).
2. **Ajustes gerais** — Instalação, Entrega, Outros acréscimos e Desconto, cada um no seu campo em R$ (UC-CVACB-02). Até 2026-12-11 instalação e entrega não tinham campo e iam misturadas num campo manual.
3. **Prévia × oficial** — o total da tela é prévia; o botão "Conferir" chama `POST /comunicacao-visual/api/calcular` e o valor do servidor é o oficial (UC-CV-01).
3b. **Salvar e reabrir** (US-COMVIS-021) — "Salvar orçamento" sempre passa pela conferência: sem ela na tela, o próprio clique confere antes e só grava se passou (UC-CVSAL-07); a URL ganha `?orcamento={id}` e o cartão "Orçamentos salvos" reabre qualquer um. Reaberto e alterado, "Salvar alterações" regrava o mesmo número; aprovado/recusado/expirado não muda mais (UC-CVSAL-01..07).
3c. **Aprovar e criar OS** (US-COMVIS-020 · UC-FLX-01) — orçamento gravado e igual à tela troca "Salvar" por "Aprovar e criar OS"; o segundo clique confirma. A OS sai com o total gravado; o reaberto mostra o número dela (UC-CVOS-08), com link para abrir. Sem cliente, ou faltando a aprovação interna, o botão fica travado e a tela diz o motivo (UC-CVOS-12). Numa versão nova o botão é "Aprovar e mudar a OS" (UC-CVOS-13).
3d. **Arquivos do orçamento** (US-COMVIS-020) — com o orçamento salvo, "Anexar arquivo" grava a arte/foto em `media`; ao aprovar vai para a OS. Depois da OS não se anexa nem remove (UC-CVARQ-01..06). Até 50 MB por arquivo, um envio por arquivo (UC-CVARQ-08).
3e. **Mandar ao cliente** (US-COMVIS-023) — orçamento gravado, igual à tela e ainda não aprovado mostra "Link para o cliente": gera o link de aceite (7 dias, uma resposta) e oferece "Copiar link" e "Abrir no WhatsApp" (o WhatsApp do próprio vendedor, com a mensagem pronta; nada sai do sistema). O orçamento passa a enviado (UC-CVACE-03). Salvar uma alteração fecha o link e tira ele da tela (UC-CVACE-04).
3f. **Roteiro da produção** (US-COMVIS-003, decisão [W] 2026-10-26) — para quem cuida do catálogo, o cartão escolhe o roteiro padrão com que toda OS nasce no quadro do PCP (UC-CVOS-11).
3h. **PDF do orçamento** (BRIEFING I3, 2026-12-11) — orçamento salvo e sem mudança pendente mostra "Baixar PDF"; o mesmo PDF o cliente baixa pela página do link (UC-CVPDF-01/02).
3g. **Custo e margem por peça** (US-COMVIS-022 · UC-FLX-03) — ao conferir, quem gerencia materiais vê custo e margem de cada peça e do orçamento (peças menos desconto). Peça sem custo cadastrado fica sem margem. Preço e total não mudam (UC-CVMRG-01..06).
4. **Outras áreas** — Ordens de serviço, Materiais e acabamentos e Apontamentos com link (o apontamento mora na ficha da OS, [`Ordem.charter.md`](Ordem.charter.md), desde 2026-12-14). As abas do módulo ficam no topo, as mesmas do menu.

Contrato comportamental: [`Index.casos.md`](Index.casos.md).

- A lista de orçamentos salvos mostra um cartão por orçamento, com cliente, opção, versão e OS, e busca por cliente ou número no servidor (UC-CVSAL-11).
- Na lista de orçamentos salvos, com a função ligada: Repetir (preço de hoje, com antes e depois) e Perdido, com motivo (UC-CVVER-01, 05). Ao abrir a versão nova de um pedido, a tela diz de qual OS ela é (UC-CVVER-02)

- Com "Regras de preço" ligada (UC-CVREG-01..14): preço da tabela ou da regra por peça, material do cliente, dificuldade e impressão, urgência, instalação por componente e "Começar de um modelo". Com a função ligada a tela confere sozinha e mostra só a conta do servidor; desligada, nada muda. A conferência automática espera a que já está em curso: "Salvar orçamento" clicado logo depois de mudar um campo grava (UC-CVREG-23).

## Estado atual

Tela Inertia **no ar** (`Index.tsx`), servida pela rota `comunicacao-visual.index`. Não é stub.

- Só abre para empresa com o pacote `comunicacao_visual_module` (UC-CVPAC-01); a API também. O link público do cliente fica fora.
- A rota entrega `bizName`, `materiais`, `acabamentos` (ativos da empresa, desde 2026-12-11), `podeCriar`, `orcamento` (reaberto, eager) e `recentes` (deferido). Até 2026-09-23 entregava só `bizName`.
- Com o orçamento salvo ou reaberto, o bloco "O gerente propõe" mostra os cartões do motor da Forja sobre ele e sobre as OS dele, que o dono decide ali mesmo (UC-CVGER-01, desde 2026-12-14): `GET /comunicacao-visual/orcamentos/{id}/cartoes-do-gerente` (`comunicacao-visual.orcamento.cartoes-do-gerente`, permissão de abrir orçamento; lista pelo contrato do núcleo `CartoesDoTrabalho`, quem não é dono recebe lista vazia, outra empresa 404); a decisão é o `POST /forja/motor/{id}/decidir` de sempre.
- Salvar e reabrir existem desde 2026-10-21. O link de aceite pelo WhatsApp existe desde 2026-10-26; o PDF do orçamento desde 2026-12-11. O WhatsApp leva o link, não o arquivo.

## Próximo (não está na tela — não assuma que está)

Os 3 widgets que este charter descrevia até 2026-09-23 **não existem na tela**; ficam como próximo, cada um na sua US:

- Orçamentos pendentes de aprovação do cliente — salvar existe desde 2026-10-21 e o cartão "Orçamentos salvos" mostra o status de cada um; uma lista só dos que esperam o cliente não existe
- OS em produção / PCP em miniatura dentro desta tela — US-COMVIS-003 (a tela de Ordens existe à parte desde 2026-12-06)
- Apontamentos do dia (m² produzido + drift) — US-COMVIS-004

## Anti-padrões (Tier 0)

- ⛔ Auto-refresh polling — usar Centrifugo subscription quando ativar
- ⛔ Carregar listas grandes sem `Inertia::defer()` (skill `inertia-defer-default`)
- ⛔ Renderizar `business_id` no HTML — usar slug/contexto session

## Fase MWART aplicável

- F2 backend baseline: ✅ API JSON (`/comunicacao-visual/api/*`)
- F3 frontend: ✅ calculadora no ar — os 3 widgets do "Próximo" não
- F4 QA: parcial — trio completo (charter · casos · teste). UC-CV-07 está 🧪 no `Index.casos.md`: verde no CT 100 desde 2026-09-23, sem veredito ✅ no manifesto. Até 2026-09-23 era vermelho esperado
- F5 cutover: aguarda piloto (ADR 0105)

## Wave histórica

- Wave 25 (2026-05-16): charter criado pra fundação MWART futura.
- 2026-12-11: acabamentos por peça, instalação e entrega com campo próprio, PDF do orçamento; o cartão "em breve" passou a linkar Ordens e Materiais (BRIEFING I2/I3).
- 2026-09-23: Objetivo/Estado reescritos pro que a tela faz (playbook comunicacao-visual thread 01, R7). Até aqui se declarava stub com UI não ativada e listava 3 widgets inexistentes.
