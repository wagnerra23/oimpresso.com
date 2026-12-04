---
id: modules-producao-pages-producao-lucroporos-index-casos
casos: Lucro por OS · /producao/relatorios/lucro-por-os
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a tela diz quanto cada OS deu de lucro; número diferente da Ficha da OS, ou OS de outro negócio, é incidente.
sdd: memory/requisitos/Relatorios/SDD-relatorios-grafica-v1.0.md
owner: wagner
last_run: "2026-12-03"
---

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
