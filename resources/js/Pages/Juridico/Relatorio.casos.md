---
id: pages-juridico-relatorio-casos
casos: Jurídico · relatório · /juridico/relatorio
irmaos: Relatorio.charter.md (lei) · Relatorio.tsx (tela)
tecnica: Caso de uso = narrativa da equipe da associação + critério de aceite verificável (Dado/Quando/Então)
por_que: um relatório com nome, dado de saúde ou o que o advogado escreve expõe o associado e quebra o sigilo profissional; um número pequeno aponta a pessoa mesmo sem nome.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar JuridicoRelatorioContratoTest."
related_us: [US-JURIDICO-008]
---

# Casos de Uso & Aceite — Jurídico · relatório (`/juridico/relatorio`)

> **Âncora:** ADR 0461, LGPD art. 6º III (necessidade), Lei 8.906/94 art. 7º II (sigilo) e SPEC US-JURIDICO-008. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-JURR-01 | conta abertos, deferidos, negados e sem decisão por tipo, só da própria empresa | must | `JuridicoRelatorioContratoTest` |
| UC-JURR-02 | número abaixo do mínimo sai protegido, e o total da coluna também | must | `JuridicoRelatorioContratoTest` |
| UC-JURR-03 | sem nome, sem dado de saúde e sem nada do que o advogado escreve | must | `JuridicoRelatorioContratoTest` |
| UC-JURR-04 | só a equipe da associação abre; o advogado não | must | `JuridicoRelatorioContratoTest` |
| UC-JURR-05 | o mínimo padrão é 5: de 1 a 4 sai "menos de 5" | must | `JuridicoRelatorioContratoTest` |

---

## UC-JURR-01 · Contagens por tipo · `must`
- **Aceite:** Dado na 98 três casos de aposentadoria PcD abertos e três deferidos, e de BPC quatro negados e três em andamento, e na 99 três de revisão · Quando a equipe da 98 abre o relatório · Então duas linhas, na ordem dos tipos, com 3/3/0/0 e 3/0/4/0, e totais 6/3/4/0. A equipe da 99 vê só revisão.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURR-01`.
- **Status: 🧪**

## UC-JURR-02 · Número pequeno protegido · `must`
- **Aceite:** Dado o mínimo 3, três deferidos de aposentadoria PcD e um deferido e um sem decisão de BPC · Então os de BPC saem protegidos (`null`) e os totais de deferidos e de sem decisão também — senão a subtração revelaria o número.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURR-02`.
- **Status: 🧪**

## UC-JURR-03 · Sem identificar ninguém · `must`
- **Aceite:** Dado o caso com prazo escrito pelo advogado · Quando a equipe abre o relatório · Então as props da tela não têm o texto do prazo, a OAB, o nome do associado nem a palavra paciente; cada linha tem só tipo, rótulo e as quatro contagens.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURR-03`.
- **Status: 🧪**

## UC-JURR-04 · Quem abre · `must`
- **Aceite:** Advogado ou usuário sem permissão · Então 403. A equipe com `juridico.autorizar` · Então abre, e o menu Jurídico dela tem a aba Relatório.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURR-04` (aba do menu em `JuridicoConsentimentoContratoTest` — UC-JUR-00).
- **Status: 🧪**

## UC-JURR-05 · Mínimo padrão 5 · `must`
- **Aceite:** Dado o mínimo do arquivo de configuração (5), quatro negados de BPC e cinco abertos de aposentadoria PcD · Quando a equipe abre o relatório · Então os negados de BPC saem protegidos e o total de negados também; os cinco abertos aparecem. Com 3, numa associação pequena, "2 negados de um tipo" já aponta alguém; 5 é o piso usual de supressão de célula pequena.
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURR-05`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Recorte por ano, se a associação pedir para prestar contas de edital.

## Trilha do tempo
- 2026-12-04 · [CC] criado com a US-JURIDICO-008 (fim do lote J1 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
