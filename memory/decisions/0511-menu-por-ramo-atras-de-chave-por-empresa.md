---
slug: 0511-menu-por-ramo-atras-de-chave-por-empresa
number: 511
title: "Menu por ramo: lugares no lado, telas em abas no alto, busca e barra no celular, atrás de chave por empresa (emenda à 0180)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-25"
module: core
quarter: 2026-Q4
tags: [navegacao, menu, shell, busca, celular, permissao]
supersedes: []
supersedes_partially: []
amends: ["0180-sidebar-v3-5-grupos-ghosts-header"]
superseded_by: []
related:
  - "0180-sidebar-v3-5-grupos-ghosts-header"
  - "0475-espaco-por-tipo-de-empresa-associacao"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
review_triggers:
  - "Ligar a chave em empresa fora das de demonstração"
  - "Apagar uma das telas antigas que hoje só redirecionam"
  - "Menu anterior sem uso por 60 dias nas empresas com a chave ligada"
---

# ADR 0511 · Menu por ramo, atrás de chave por empresa

## Contexto

O menu cresceu por módulo: cada um publica seus itens, e quem usa precisa saber em que módulo a tela mora. Contado no
código em 2026-12-25: mais de 550 páginas, telas antigas convivendo com a nova do mesmo assunto, e três barras de abas
diferentes. Muitas telas só abriam por endereço ou por dentro de outra. Em 2026-12-25 [W] viu a prévia e aprovou construir,
"ligando primeiro só nas empresas de demonstração", sem apagar dado e com o menu antigo a um clique.

## Decisão

1. **O lado mostra lugares, não telas.** Um lugar é um assunto (Vendas, Estoque, Banco). As telas dele são abas numa barra
   única no alto; o que é raro fica em "Mais"; um conjunto fechado vira segunda linha. O desenho fica em
   `config/menu_novo.php`, e o grupo do ramo (oficina, loja, clínica) só aparece para quem tem telas dele.
2. **O menu novo não dá acesso.** Ele só reorganiza o que os módulos já publicaram para aquela pessoa, naquela empresa. Uma
   tela que o menu de hoje não publica entra só com a prova do módulo e a mesma permissão da rota (`junto` e `pede`). A rota
   continua conferindo tudo. A prova é o endereço inteiro: `/pos/create` do PDV não prova `/pos/create?sub_type=repair` da
   Assistência; as abas de uma tela só (`/units?aba=marcas`) dizem isso na linha delas (`caminho`).
3. **Nada se perde.** O que um módulo publica e a config não lista entra ao lado dos irmãos. Um teste compara os dois menus.
4. **Chave por empresa**, `menu_novo.menu_por_ramo` (`FuncoesDaEmpresa`), nasce desligada. Só o superadmin liga, pelo menu
   da conta. Com ela desligada, nada muda: nem o menu, nem a barra, nem os redirecionamentos. O shell só recebe duas
   propriedades nulas e faz uma consulta a mais, e o item antigo dentro do "Mais" das abas passa a recarregar a página,
   como a aba ao lado dele já fazia (antes abria a janela de erro do Inertia).
5. **O menu anterior fica a um clique**, por navegador, e a volta também.
6. **Tela antiga abre a atual**, só com a chave ligada e só para quem tem a atual no menu. Nenhuma tela ou dado é apagado, e
   `?classico=1` ainda abre a antiga nas que têm uma: garantias, variações e grupos de preço não têm mais. O aviso de
   "salvo" ou de erro que a gravação deixou atravessa o redirecionamento.
7. **A busca (Ctrl K) acha telas e ações**, pelo nome novo e pelo antigo, e só entre as que a pessoa pode abrir. No celular,
   uma barra fixa troca o botão flutuante.
8. **A tela que ainda responde Blade abre com o mesmo menu**, montado por `resources/js/menu-na-tela-antiga.tsx` com as peças
   do shell, isolado em shadow root para o Bootstrap dela e o estilo do menu não se misturarem. Se o arquivo não carregar, ou
   faltar no build, o menu de sempre aparece. O cabeçalho antigo vira uma faixa com o título da tela e o que o menu não tem
   (criar, calculadora, lucro do dia, avisos).
9. **Título e blocos na mesma linha das abas.** O shell mede a margem que cada tela já tem e a leva a 24px (16px no celular),
   sem mexer no arquivo dela (`menu-por-ramo/alinhar.ts`); cartão guarda o recuo de dentro, tabela de ponta a ponta fica. O
   título fala o lugar e a aba. Com a chave desligada nada disso roda.

## Consequências

- Módulo novo não precisa mudar: publica no `modifyAdminMenu` como hoje e aparece. Para escolher o lugar, uma linha na config.
- A barra de abas de uma tela some quando todas as abas dela já estão na barra do lugar; o número de cada aba sobe junto.
- Dois menus convivem até a chave valer para todos. O gatilho de revisão acima cobra o fim do antigo.
- Ficam fora do menu, de propósito, duas telas que ainda mostram dado de exemplo ou são só da equipe (`/kb/graph` e
  `/suprimentos/regras`).
- Testes: `tests/Feature/Menu/MenuPorRamoContratoTest.php` e `tests/js/menu-por-ramo.test.tsx`.
