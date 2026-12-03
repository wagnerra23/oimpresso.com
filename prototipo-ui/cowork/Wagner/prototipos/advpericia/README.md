# AdvPerícia — protótipo (canvas AdvPerícia)

Telas do modo escritório do módulo Jurídico (lote J2, [ADR 0468](../../../../../memory/decisions/0468-advpericia-juridico-para-escritorios-emenda-0461.md)),
desenhadas no Artefato de design **AdvPerícia — identidade visual, landing page e protótipo**
(`https://claude.ai/artifact/YMvWE7T3LyAaSgeZz9Qdzc`). Copiadas para o git em 2026-12-02,
da versão `1796248149-7d05` do Artefato: os 18 `project/*.dc.html` e o `canvas.json`.

A partir daqui a fonte é esta pasta ([ADR 0438](../../../../../memory/decisions/0438-artefato-substitui-cowork-como-superficie-do-prototipo.md) D1).
Mudança de tela entra por PR aqui; o Artefato é republicado a partir destes arquivos, nunca o contrário.

## Sincronização de 2026-12-03 (revisão de navegação e usabilidade)

O canvas AdvPerícia foi juntado ao canvas SAÚDE/Associação (`https://claude.ai/artifact/EoRavxWfeUpTZFMqeAv9MB`,
página "Advocacia · AdvPerícia", arquivos com prefixo `Adv`). Esta pasta recebeu a versão revisada, com o prefixo tirado:

- **`Sidebar.dc.html` novo** — menu próprio do escritório (JURÍDICO: Casos, Importar pacote, Quesitos, Prazos, Peças ·
  ESCRITÓRIO: Plano e cobrança, Equipe e acessos, Auditoria). Substitui o `AppSidebar` do DS, que mostrava o ERP inteiro
  (Oficina, Fiscal, Produção) a um escritório de advocacia. É outro componente que o `../saude/Sidebar.dc.html`, não cópia.
- **Lote 4** entra no git: `Caminhos`, `PedidoMedico` e `LaudoPericial`.
- As telas crescem até o conteúdo (antes, rolagem interna escondia o fim — ex. o botão "Importar para o caso").

## O que mudou na cópia

Só os caminhos. No Artefato os arquivos carregam `./support.js` e `ds/oimpresso/*`; aqui apontam para
`../../../../design-system/`, porque o `cowork-ssot-guard` não aceita uma segunda cópia do design system.
O resto é byte a byte o que estava no Artefato.

O menu lateral usa a prop nova `extraGroups` do `AppSidebar` (grupo JURÍDICO, acima do CADASTRO),
incluída no design system no mesmo PR.

## Para ver

Sirva `prototipo-ui/` (não esta pasta, senão o `support.js` não resolve) e abra
`cowork/Wagner/prototipos/advpericia/Casos.dc.html`. Exemplo:
`python -m http.server 5598 --directory prototipo-ui`.

## Telas

Dados fictícios em todas.

| Grupo | Telas | US |
|---|---|---|
| Marca e venda | Main (identidade visual), Landing | — |
| Paciente (celular) | Paciente (gerar link para o advogado), PacientePedido (pedido do advogado) | 015, 018 |
| Entrada do caso (lote 1) | Casos, NovoCaso, Importar, CasoProvas, ProvaAberta | 014, 015, 016 |
| O que o escritório compra (lote 2) | Caso (visão geral), Matriz, Lacunas, Dossie | 017, 018, 019 |
| Conta e conformidade (lote 3) | LinhaTempo, Quesitos, Plano, Equipe, Auditoria | 016, 017, 020, 021 |
| Fibromialgia (lote 4) | Caminhos (entrevista, doenças associadas e benefício sugerido), PedidoMedico (o que pedir ao médico por objetivo), LaudoPericial (pontos frágeis do laudo do perito) | 017, 019 |

O conhecimento de domínio que as telas do lote 4 usam está em `memory/requisitos/Juridico/CONHECIMENTO-FIBROMIALGIA.md`.

O plano das telas secundárias, com prioridade e ordem, está no documento do produto
(aba 6, "Telas secundárias do protótipo"). As US estão em `memory/requisitos/Juridico/SPEC.md` §1A.

## Charters

Ainda não há telas Inertia do modo escritório. Quando o lote J2 criar
`resources/js/Pages/Juridico/Escritorio/*.tsx`, cada charter aponta `related_prototype` para o arquivo
correspondente desta pasta.
