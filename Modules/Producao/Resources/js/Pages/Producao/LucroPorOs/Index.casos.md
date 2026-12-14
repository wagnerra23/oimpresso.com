---
id: modules-producao-pages-producao-lucroporos-index-casos
casos: Lucro por OS · /producao/relatorios/lucro-por-os
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela diz quanto cada OS deu de lucro; número diferente da Ficha da OS, ou OS de outro negócio, é incidente.
sdd: memory/requisitos/Relatorios/SDD-relatorios-grafica-v1.0.md
owner: wagner
last_run: "2026-12-14"
---

<!-- REVALIDAÇÃO 2026-12-09 (G-6, devolução onda 5): decisão do dono do produto — o custo da garantia e
     o abatimento da devolução vão para a margem da OS ORIGINAL. Cada linha ganha as colunas Garantia
     (custo das OS de retrabalho em garantia da mesma linha da venda, não canceladas, pela mesma conta da
     Ficha da OS) e Abatido (abatimento da devolução efetivada na linha, sem imposto, a mesma conta da
     comissão). Lucro = receita − custo − garantia − abatido; a margem é refeita sobre esse lucro e a
     antiga segue em `margem_sem_garantia_pct` (dica ao passar o mouse na margem). A OS de retrabalho em
     garantia sai da lista e do total do período (só fica se a linha não tem OS original viva); a
     cobrável continua como linha própria. Os cartões do topo ganham "Garantia" (com o abatido na
     descrição). Sem garantia nem abatimento os números não mudam: UC-LOS-01..05 intactos (o total do
     período passa a trazer `garantia` e `abatido`). Novo: UC-LOS-08 (nasceu UC-LOS-06; renumerado em 2026-12-14 porque a onda E da main usou o 06 e o 07). -->

# Casos de uso — Lucro por OS

Derivados do §6 do SDD do grupo Gráfica (CU-REL-GRAF-05, 06 e 09). Teste:
`Modules/Producao/Tests/Feature/ProducaoRelatorioLucroPorOsContratoTest.php`.

- **UC-LOS-01 · OS concluída: os números são os da Ficha da OS.** Receita, custo e margem iguais aos de
  `PrevistoRealizadoDaOrdem::daOrdem()` para a mesma OS; lucro = receita − custo; material, máquina, pessoa e
  instalação vêm do custo real e somam o custo. Provado à mão e pelas linhas cruas do banco.
  Status: 🧪 sem veredito
- **UC-LOS-02 · Instalação sai de máquina e de pessoa.** Horas apontadas em posto do setor "Instalação" vão para
  a coluna Instalação e não aparecem em Máquina nem em Pessoa; a soma das colunas não muda.
  Status: 🧪 sem veredito
- **UC-LOS-03 · OS em andamento e OS cancelada.** OS não concluída aparece com o custo de hoje e status
  "em andamento"; OS cancelada não aparece.
  Status: 🧪 sem veredito
- **UC-LOS-04 · Isolamento e permissão.** A empresa 98 não vê OS da 99, e quem não tem
  `producao.desempenho.ver` recebe 403.
  Status: 🧪 sem veredito
- **UC-LOS-05 · Total do período.** Os cartões do topo (Receita das OS, Custo total, Lucro e Margem média) somam
  todas as OS do filtro, não só a página, pelas mesmas contas de cada linha; margem média = lucro ÷ receita.
  Trocar de página não muda os cartões; período sem OS mostra zeros e margem "—". Fonte: protótipo
  `relatorios-data.jsx` (cv_lucro_os) e ADR 0482 §Consequências. A conciliação com o lucro bruto (D-G5) depende
  da D15 e não está aqui.
  Status: 🧪 sem veredito

- **UC-PCTEL-01 · A tela abre para quem vê custo e tem o pacote; sem um ou outro, 403.** 200 com o componente
  `Producao/LucroPorOs/Index` para quem tem `producao.desempenho.ver`; sem a permissão ou sem o módulo no pacote, 403.
  Teste: `Modules/Producao/Tests/Feature/ProducaoTelasNoArContratoTest.php` (`UC-PCTEL-01`).
  Status: 🧪 — teste escrito na onda E; o veredito entra quando a lane MySQL (verticais-pest) rodar.
- **UC-LOS-06 · A OS aparece com o número do Quadro.** A primeira coluna mostra "OP {id}", o mesmo número do Quadro e da
  Ficha, e leva a `/producao/ordens/{id}`.
  Status: 🧪 — comportamento de tela, sem teste automatizado.
- **UC-LOS-07 · Total do período que não carrega vira aviso.** Se a soma do período falha, aparece "Não foi possível somar
  o período" com "Tentar de novo", e a tabela abaixo segue valendo; antes o skeleton girava para sempre.
  Status: 🧪 — comportamento de tela, sem teste automatizado.
- **UC-LOS-08 · Garantia e abatimento entram na margem da OS original.** Quando a devolução manda refazer
  em garantia, o custo da OS de retrabalho aparece na coluna Garantia da OS original (a da mesma linha da
  venda), e o abatimento efetivado nessa linha aparece em Abatido, sem imposto. O lucro e a margem já vêm
  descontados dos dois; a OS de retrabalho em garantia não vira linha própria nem entra duas vezes no total
  do período. OS de retrabalho cancelada, devolução em rascunho ou cancelada e qualquer coisa da empresa 99
  não contam.
  - **Aceite:** Dado a OS original de 4 × 25,00 = 100,00 de receita com custo congelado de 62,00 · E uma OS de
    retrabalho em garantia concluída com custo 15,00 e outra em execução com 5,00 de material, as duas da
    mesma linha · E um abatimento efetivado de 11,00 com imposto numa linha cujo preço é 25,00 sem imposto e
    27,50 com imposto · Quando o gestor abre o Lucro por OS · Então a linha da OS original mostra Garantia
    20,00, Abatido 10,00, Lucro 8,00 e Margem 8,00% (antes: 38,00%) · E as OS de retrabalho em garantia não
    aparecem como linha.
  - **Conta à mão:** garantia = 15,00 + 5,00 = 20,00 · abatido = 11,00 × 25,00 ÷ 27,50 = 10,00 · lucro =
    100,00 − 62,00 − 20,00 − 10,00 = 8,00 · margem = 8,00 ÷ 100,00 = 8,00%. Total do período da venda (com uma
    OS cobrável concluída de 7,00, que segue como linha): receita 240,00 · custo 62,00 + 7,50 + 30,00 + 7,00 =
    106,50 · garantia 20,00 · abatido 10,00 · lucro 103,50 · margem 103,50 ÷ 240,00 = 43,125% → 43,13%.
  Status: 🧪 sem veredito
