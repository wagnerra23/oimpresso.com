---
id: requisitos-design-system-adr-ui-0037-painel-do-modulo-vai-para-a-visao-geral
---

# ADR UI-0037 · O módulo não tem aba Painel: os indicadores dele vão para a Visão geral

- **Status**: proposto
- **Data**: 2026-12-18
- **Ratificação**: merge deste PR por [W].
- **Decisão de**: [W], trazida por [L] em 2026-12-18. Palavras de [L]: *"A decisão de remover
  o painel e colocar na visão geral é para todos os módulos."* A origem é a sugestão de [W] na
  revisão de Compras: tirar a linha de abas, *"já que existem os cards e filtros já com as
  opções"*, e levar a aba Painel para a tela de Visão geral.
- **Decisores**: Wagner (decisão + merge), Luiz (registro), Claude Code (levantamento)
- **Categoria**: ui · padrão de tela · módulo
- **Refs**: [UI-0013](0013-constituicao-ui-v2-camadas.md) (camadas) ·
  [UI-0029](0029-prototipo-soberano-sobre-adr-ui.md) (protótipo soberano na forma) ·
  [PT-01 Lista](../../padroes-tela/PT-01-Lista.md)

## Contexto

Vários módulos do protótipo abrem com uma aba **Painel** (gráficos e números do módulo) ao lado
das abas de trabalho. Na lista desses módulos já há cards de indicador que filtram e filtros
com as opções. A aba repete esses números num segundo lugar, e quem abre o módulo cai num
painel em vez de cair no trabalho.

Em Compras a pergunta foi levada a [W] no PR #12695, com três opções para a aba Painel. A
resposta veio para todos os módulos de uma vez.

## Decisão

1. **Nenhum módulo tem aba Painel.** O módulo abre direto na lista de trabalho dele, com os
   cards de indicador e os filtros no topo.
2. **Os indicadores que viviam no Painel de um módulo vão para a Visão geral**
   (`prototipo-ui/cowork/Wagner/dash-legacy-page.jsx`, em produção `Pages/Home/Index.tsx`).
3. **Um PR por módulo.** Cada módulo tira a aba e leva os números dele num PR próprio, de no
   máximo 300 linhas. Este PR só registra a decisão e não muda nenhuma tela.
4. **Número que já está num card da lista não vai para a Visão geral.** Só sobe o que não tem
   lugar na lista do módulo.

## Onde a aba existe hoje

Levantamento no protótipo (`main` em 146e436b6d, busca por `"Painel"` em
`prototipo-ui/cowork/Wagner/*.jsx`):

| módulo | arquivo | observação |
|---|---|---|
| Compras | `compras-page.jsx` | a linha de abas já saiu no #12695; sobrou Painel e Pedidos |
| Estoque | `estoque-page.jsx` | |
| Patrimônio | `patrimonio-page.jsx` | |
| Ponto | `ponto-page.jsx` | |
| Repair | `repair-page.jsx` | aba e item de menu |
| Governança | `governance-page.jsx` | |
| RH | `hrm-page.jsx` | o Painel é a rota `hrm` |
| CRM | `crm-blade.jsx` | vem do `crm_dashboard` do Blade |
| Produção CV | `producao-cv-page.jsx` | |
| Fisio | `fisio-page.jsx` | a ordem da clínica vem da [ADR 0437](../../../../decisions/0437-modulo-fisio-vertical-fisioterapia.md) §3.3 |
| Jana | `jana-merge.jsx` | o PR #12704, aberto, já mexe no Painel das abas antigas |

**Fora do escopo:** a seção "Painel" de `configuracoes-page.jsx`. Ela configura o que a tela
inicial avisa e não é um painel de módulo.

## O que esta ADR não decide

- **Como cada módulo aparece na Visão geral.** Pode ser aba, seção ou filtro por módulo. O protótipo
  da Visão geral tem hoje 8 abas. A forma é decidida no PR de cada módulo, no protótipo
  primeiro (UI-0029).
- **A ordem em que os módulos entram.** Compras é o primeiro, porque a pergunta nasceu lá.

## Consequências

- No Fisio, o Painel é a tela de acompanhamento dos pacientes (ADR 0437, motivo 4: quem vai
  abandonar), não um resumo de números. Antes do PR do Fisio, [W] confirma se ela vai para a
  Visão geral ou vira a lista de trabalho do módulo. Até lá a ordem da 0437 §3.3 fica como está.
- O PR #12704 da Jana está aberto e mexe no Painel. Quem o conduz confere esta ADR antes do merge.
- Teste ou caso de uso que exige a aba Painel num módulo é reescrito no PR daquele módulo,
  sem ser desabilitado (precedência de forma, UI-0029).
