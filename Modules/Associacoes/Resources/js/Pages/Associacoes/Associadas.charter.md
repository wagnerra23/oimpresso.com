---
id: modules-associacoes-pages-associacoes-associadas-charter
page: /associacoes/associadas
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_prototype: "n/a (herda PT-01 Lista; não há canvas Cowork da área de membros — gerada ancorada no Design System)"
related_adrs: [93, 358, 451, 475]
alcance:
  rota: /associacoes/associadas
  rota_nome: associacoes.associadas.index
  permission: associacoes.access
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
related_us: [US-ASSOC-003, US-ASSOC-005, US-ASSOC-024, US-ASSOC-028]
---

# Page Charter — /associacoes/associadas (DRAFT · associadas e consentimentos)

> Nasce na US-ASSOC-003 (ADR 0451, onda 4), carimbada do PT-01 Lista por `criar-tela.mjs`.
> Casos: [`Associadas.casos.md`](Associadas.casos.md). Non-Goals e Anti-hooks além dos abaixo
> são de [W] — não se inferem aqui.

## Mission

Saber quem faz parte de cada associação da rede e cadastrar uma nova associada com o aceite dela, sem guardar mais dado pessoal do que o necessário.

## Goals — Features (faz)

- **PR U1 (ADR 0475):** título e textos neutros — "Associados", "a pessoa" (U1); no celular a tabela vira cartões com Abrir ficha, Portal, Carteirinha e Desligar (44 px); lista vazia diz o próximo passo com Importar e Cadastrar — UC-ASSOCI-20; o cadastro começa em "Pessoa nova" e esconde a escolha da associação quando há uma só — UC-ASSOCI-19; o nome abre a ficha única (`/associacoes/associados/{id}`); os números do Início chegam filtrados (`?carteirinha=`, `?aceite=pendente`, `?prazo=semana`) com o aviso do filtro.

- Lista de associadas com associação, cidade, situação e data de entrada; filtro por associação e por situação — UC-ASSOCI-03.
- Celular sempre mascarado na lista e na busca de contato — UC-ASSOCI-04.
- Nome visível para a equipe da associação e para quem a representa; na empresa da plataforma, quem não representa a associação não vê a linha (ADR 0469, sem papel de rede) — UC-ASSOCI-04.
- Cadastro a partir de um contato da empresa (busca no servidor) ou de um contato novo (nome, celular, cidade), sem duplicar celular na empresa — UC-ASSOCI-01.
- Aceite por finalidade no cadastro: fazer parte da associação (obrigatório) e WhatsApp (opcional); "aparecer para a rede" saiu na ADR 0469 (os aceites antigos ficam guardados, sem efeito). A versão vem da configuração do módulo — UC-ASSOCI-01, UC-ASSOCI-05.
- Desligar com data, sem apagar — UC-ASSOCI-06.
- Autorizações por finalidade visíveis na lista (sim/não) e retirar uma opcional a pedido da associada, sem apagar — UC-ASSOCI-08.
- Lista só da empresa da sessão; o representante só vê e só cadastra na associação dele — UC-ASSOCI-02, UC-ASSOCI-03.
- Ver exige `associacoes.access`; cadastrar, desligar e retirar autorização exigem `associacoes.editar` — UC-ASSOCI-07, UC-ASSOCI-08.
- Gerar e revogar o link + PIN da área da associada (botão "Área"); a lista só diz até quando o link vale — UC-ASSOCI-09.

## Non-Goals — Features (NÃO faz)

- ❌ Pedir CPF, diagnóstico, laudo ou CID (ADR 0451 D5).
- ❌ Guardar nome ou celular na associada: isso mora no contato do núcleo.
- ❌ Apagar associada ou consentimento: desliga e revoga.
- ❌ Mostrar de novo o PIN ou o link já gerado: o banco só tem os hashes; perdeu, gera outro.
- ❌ Ligar a associada ao paciente do Fisio (outra empresa — ADR 0451, fora da decisão).

## UX Targets

- Cabe em 1280px sem scroll horizontal.
- Textos dos aceites em linguagem simples, lidos para a associada no cadastro.

## Refs

- ADR 0451 (D3, D4, D5) · PT-01 Lista · UI-0013 · molde: `Modules/Fisio/Resources/js/Pages/Fisio/Pacientes/Index.tsx`
