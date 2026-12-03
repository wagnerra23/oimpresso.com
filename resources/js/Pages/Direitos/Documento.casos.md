---
id: pages-direitos-documento-casos
casos: Gerador de documentos · /meus-direitos/planos/{id}/documentos/{modelo}
irmaos: Documento.charter.md (lei) · Documento.tsx (tela)
tecnica: Caso de uso = narrativa de quem prepara o pedido do paciente + critério de aceite verificável (Dado/Quando/Então)
por_que: requerimento com "tenho muita dor" no lugar das limitações concretas é negado; documento editável depois de entregue perde a prova do que foi pedido.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar DireitosDossieTelaContratoTest."
related_us: [US-DIREITOS-004]
---

# Casos de Uso & Aceite — Gerador de documentos

> **Âncora:** ADR 0461 e SPEC US-DIREITOS-004. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-DRDOC-01 | o gerador abre com o nome do paciente e a instrução CERTO × ERRADO de cada campo; modelo inexistente → 404 | must | `DireitosDossieTelaContratoTest` |
| UC-DRDOC-02 | gerar grava campos e texto com o aviso; obrigatório vazio volta com erro; pedido de outro dossiê recusado | must | `DireitosDossieTelaContratoTest` |
| UC-DRDOC-03 | documento de plano fora do alcance ou da 99 → 404 | must | `DireitosDossieTelaContratoTest` |
| UC-DRDOC-04 | o formulário vem preenchido com o cadastro (CPF, nascimento, município, queixa e remédios em uso; remédio tirado da lista fica de fora) | must | `DireitosDossieTelaContratoTest` |
| UC-DRDOC-05 | o documento gerado baixa em PDF A4; documento de outra empresa → 404 | must | `DireitosDossieTelaContratoTest` |
| UC-DRDOC-06 | o relatório à perícia traz o benefício pedido ao INSS no plano e as provas do prontuário com data (pendentes não entram) | must | `DireitosDossieTelaContratoTest` |

---

## UC-DRDOC-01 · Instrução ao lado do campo · `must`
- **Aceite:** Dado o requerimento à UBS · Quando a equipe abre o gerador · Então o nome do paciente já vem preenchido e cada campo mostra como preencher, com um exemplo certo e um errado. Modelo que não existe · Então 404.
- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DRDOC-01`.
- **Status: 🧪**

## UC-DRDOC-02 · Gerar o documento · `must`
- **Aceite:** Dado o roteiro da perícia com campos obrigatórios vazios · Quando gera · Então volta com erro em cada um e nada é gravado. Preenchido · Então grava os campos e o texto, que termina com o aviso educativo, e abre o documento. Pedido de outro plano · Então recusa.
- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DRDOC-02`.
- **Status: 🧪**

## UC-DRDOC-03 · Isolamento do documento · `must`
- **Aceite:** Dado um documento da 99 ou de plano fora da equipe · Quando o usuário tenta abrir ou gerar · Então 404.
- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DRDOC-03`.
- **Status: 🧪**

## UC-DRDOC-04 · Preenchido pelo cadastro · `must`
- **Aceite:** Dado um paciente com CPF, nascimento e cidade no contato, queixa principal e remédios em uso no Fisio · Quando a equipe abre o requerimento da CIPF ou o relatório à perícia · Então CPF, nascimento, município, "Cidade, data", resumo do quadro e a lista de remédios já vêm preenchidos. Remédio tirado da lista não aparece. Campo que o cadastro não tem vem vazio.
- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DRDOC-04`.
- **Status: 🧪**

## UC-DRDOC-05 · Baixar em PDF · `must`
- **Aceite:** Dado um documento gerado · Quando clica em "Baixar PDF" · Então recebe um PDF A4 com o texto do documento. Documento de outra empresa · Então 404.
- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DRDOC-05`.
- **Status: 🧪**

## UC-DRDOC-06 · Relatório à perícia já preenchido · `must`

O campo "Benefício que recebe ou pede" vem dos pedidos ao INSS do plano e "Provas, com data" vem dos documentos do prontuário (data · tipo · observação, do mais recente). Documento pendente do app não entra.

- **Teste:** `DireitosDossieTelaContratoTest` — `UC-DRDOC-06`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Laudo da Lei 15.176, atestado do símbolo PcD e relatório para a CNH, lidos da Medicina (US-DIREITOS-011).

## Trilha do tempo
- 2026-12-02 · [CC] criado com a US-DIREITOS-004 (lote D1 da ADR 0461).
- 2026-12-02 · [W+C] UC-DRDOC-04/05: preenchimento pelo cadastro, modelo "Relatório do segurado à perícia" e PDF.
