---
id: modules-associacoes-pages-associacoes-empresas-charter
page: /associacoes/empresas
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Empresas.tsx
owner: wagner
status: draft
last_validated: "2026-12-02"
parent_module: Associacoes
related_prototype: "n/a (herda PT-02 Form/Drawer; não há canvas Cowork — gerada ancorada no Design System)"
related_adrs: [93, 451, 463, 464]
alcance:
  rota: /associacoes/empresas
  rota_nome: associacoes.empresas.index
  permission: associacoes.access
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/empresas (DRAFT · empresa de cada associação)

> Nasce no lote T1 da plataforma VivaFibro (US-ASSOC-006 · [ADR 0464](../../../../../../memory/decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md)),
> carimbada do PT-02 por `criar-tela.mjs`. Casos: [`Empresas.casos.md`](Empresas.casos.md).
> Non-Goals e Anti-hooks além dos abaixo são de [W] — não se inferem aqui.

## Mission

Ligar cada associação da rede à empresa dela no sistema, por adesão da própria associação, para que
associados, planos e prontuários fiquem só com a associação e a rede veja só os números.

## Goals — Features (faz)

- Mostra o papel da empresa da sessão: **rede** (federação), **associação** (já aderiu) ou **avulsa**
- Rede: lista as associações-membro com a situação do vínculo (empresa própria · código enviado · sem empresa)
- Rede: gera o código de adesão (vale 7 dias; aparece uma vez; o banco guarda só o hash)
- Rede: desfaz o vínculo sem apagar nada (as associadas continuam na empresa da associação)
- Superadmin: vincula direto pelo número da empresa; para criar a empresa, o link leva ao dossiê da
  associação, onde está o único caminho de criação (`EmpresaDaAssociacao`, do #11766) — a tela não cria empresa
- Associação avulsa: digita o código e entra na rede; a ficha dela é criada na empresa dela
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Mostrar à rede qualquer dado de associada ou dado clínico — isso é do Painel, e só agregado (ADR 0464 D4)
- ❌ Listar as empresas do sistema para escolher (seria ver outras empresas): o vínculo é por código ou pelo número que o superadmin já conhece
- ❌ Seletor de empresa para profissional que atende duas associações — fica para depois (ADR 0464, trade-off)

## UX Targets

- Cabe em 1280px sem scroll horizontal

## Refs

- Casos: [Empresas.casos.md](Empresas.casos.md) · Teste: `Modules/Associacoes/Tests/Feature/AssociacoesEmpresasContratoTest.php`
- ADR 0464 (D2, D3, D5, D6) · ADR 0463 D1/D2 · SPEC US-ASSOC-006
- Padrão de Tela: PT-02 Form/Drawer · Constituição UI v2: UI-0013
