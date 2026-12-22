---
id: requisitos-superadmin-pacotes-gap
tela: superadmin/Pacotes/Index (/superadmin/packages)
prototipo: prototipo-ui/cowork/Wagner/superadmin-page.jsx
tela_viva: Modules/Superadmin/Resources/js/Pages/superadmin/Pacotes/Index.tsx
gerado_em: 2026-12-22
---

# GAP-SPEC — superadmin/Pacotes/Index

> **Reescrito em 2026-12-22:** a grade de cards virou lista agrupada, por decisão [W], no protótipo e na tela viva no mesmo PR. A tabela anterior (leitura de 2026-09-06, sobre os cards) está no histórico do git. "Paridade" abaixo é leitura de código mais conferência visual dos dois lados, não medição com sonda; a comparação medida de [`Pacotes-visual-comparison.md`](Pacotes-visual-comparison.md) é de 2026-11-16 e descreve os cards.

> Charter: `Modules/Superadmin/Resources/js/Pages/superadmin/Pacotes/Index.charter.md` (Non-Goals e Anti-hooks respeitados).

**Veredito:** paridade na leitura (lista, busca, comparação, detalhe) · vivo à frente em carregando e catálogo vazio · nenhum item a decidir.

| Parte | Estado no vivo | Ação |
|---|---|---|
| Cabeçalho com título, subtítulo e Novo pacote | Mesmo título, subtítulo fixo e botão nos dois lados | Nada — paridade |
| Barra de busca, filtro e vista | Busca por pacote, cliente ou módulo; Todos, Pacotes, Contratos; Lista, Comparar módulos | Nada — paridade |
| Lista de pacotes e contratos (`superadmin.pacotes.grid`) | Duas seções; contratos iguais numa linha que abre a lista de clientes | Nada — paridade |
| Comparar módulos | Uma coluna por pacote, módulos por área, "Só diferenças" | Nada — paridade |
| Detalhe do pacote | Preço, limites, teste, assinaturas, visibilidade, módulos por área, Editar pacote | Nada — paridade |
| Duplicar, desativar e excluir | Ausentes nos dois lados desde o desenho de 2026-12-22 | Nada — decisão já registrada (charter §Divergências declaradas contra o F1) |
| Estado carregando | `GridEsqueleto` sob `<Deferred>` | Nada — vivo à frente (o protótipo não simula carga nesta vista) |
| Estado vazio do catálogo | "Nenhum pacote cadastrado" | Nada — vivo à frente (o protótipo só tem o vazio da busca) |
