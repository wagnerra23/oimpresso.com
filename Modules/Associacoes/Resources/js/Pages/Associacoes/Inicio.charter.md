---
id: modules-associacoes-pages-associacoes-inicio-charter
page: /associacoes/inicio
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Inicio.tsx
owner: wagner
related_us: [US-ASSOC-028]
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_prototype: "n/a — PR U1 (aba Comercialização do plano, [W] 2026-12-02): desenhada no Design System, revisada na grade U1-10"
related_adrs: [93, 451, 464, 469, 470, 475]
alcance:
  rota: /associacoes/inicio
  rota_nome: associacoes.inicio
  permission: associacoes.access
  menu_hook: n/a (menu do espaço da associação em config/espacos.php, montado pelo ShellMenuBuilder — fora do admin-sidebar)
  pacote: associacoes_module (+ flag espaco_associacao para o espaço)
tier: B
charter_version: 1
---

# Page Charter — /associacoes/inicio (DRAFT · Início da associação)

> PR U1 · ADR 0475 (espaço por tipo de empresa). Casos: [`Inicio.casos.md`](Inicio.casos.md).

## Mission

Ser a primeira tela da diretoria de uma associação: o que importa hoje, num toque, no celular — no lugar da visão geral de vendas do ERP.

## Goals — Features (faz)

- Cinco blocos: associados ativos, laudos (pedido da carteirinha) por etapa, prazos de direitos da semana, pendências da diretoria, próximos encontros — UC-INICIO-01.
- Cada número é um link para a lista JÁ filtrada (`?situacao=ativa`, `?carteirinha=N`, `?aceite=pendente`, `?prazo=semana`) — UC-INICIO-01.
- Primeiro uso guiado em 4 passos (diretoria e estatuto · trazer associados · convidar profissionais · enviar o link do portal) que marcam sozinhos, pelo dado — UC-INICIO-02.
- Bloco vazio diz o próximo passo e traz o botão — UC-INICIO-03.
- Só a empresa da sessão — UC-INICIO-04.
- É a porta do espaço da associação: menu só com Início, Associados, Saúde, Direitos, Captação e Associação (até 6 itens; Documentos e Mensalidades nas abas de Associação; o Jurídico entra por Direitos) — ADR 0479; Vendas, Fiscal, Estoque e Produção fora do menu e do endereço — UC-INICIO-05, UC-INICIO-06.

## Non-Goals — Features (NÃO faz)

- ❌ Mostrar dado clínico: laudo aqui é só a ETAPA do pedido.
- ❌ Guardar o progresso dos passos à parte: cada passo é uma pergunta ao banco.

## UX Targets

- Celular primeiro: 390 px sem rolagem lateral, alvos de 44 px (UC-INICIO-07); axe sem violação séria nos dois temas (UC-INICIO-08); grade revisada com nota ≥ 9,75 (UC-INICIO-09).
- Linguagem neutra e sem termo técnico ("Associados", "laudo", "encontro"). Só tokens do Design System.

## Refs

- `Modules/Associacoes/Services/InicioDaAssociacao.php` · `config/espacos.php` · `app/Services/Espaco/EspacoDaEmpresa.php`
- ADR 0475 · ADR 0470 · ADR 0469