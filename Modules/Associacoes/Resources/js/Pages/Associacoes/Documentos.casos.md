---
id: modules-associacoes-pages-associacoes-documentos-casos
casos: Associações · Documentos · /associacoes/documentos
irmaos: Documentos.charter.md (lei) · Documentos.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: documento vencido fecha edital; diretoria errada invalida a ata.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — nasce com o canvas aprovado (ADR 0470). O veredito entra quando a lane MySQL rodar AssociacoesGestaoTelasContratoTest."
related_us: [US-ASSOC-002, US-ASSOC-029]
---

# Casos de Uso & Aceite — Associações · Documentos (`/associacoes/documentos`)

> **Âncora:** ADR 0470 (D0: cada associação é uma empresa). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCD-00 | documentos e diretoria | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCD-01 | trocar diretoria pela ata [T0] | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCD-02 | regra da mensalidade | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCD-03 | aba Dossiê | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCD-04 | Painel da associação | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCD-05 | conta que recebe e gerar para novas | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCD-06 | vazio com próximo passo | must | `AssociacoesGestaoCompletaContratoTest` |

---

## UC-ASSOCD-00 · documentos e diretoria · `must`
- **Aceite:** Quando abre · Então traz a ficha da empresa, os documentos com validade e os cargos da diretoria; enviar documento volta para esta tela.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCD-01 · trocar diretoria pela ata [T0] · `must`
- **Aceite:** Quando troca a diretoria · Então grava nomes e cargos; a 99 não troca a da 98.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCD-02 · regra da mensalidade · `must`
- **Aceite:** Valor e dia (1 a 28) são salvos pelo Painel.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCD-03 · aba Dossiê · `must`
- **Aceite:** A aba Dossiê leva ao dossiê da ficha da empresa.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCD-04 · Painel da associação · `must`
- **Aceite:** O Painel (/associacoes) traz dados, diretoria, regra, KPIs, documentos e atalhos (canvas AssocFicha).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCD-05 · conta que recebe e gerar para novas · `must`
- **Aceite:** Dado contas do Financeiro na 98 e na 99 · Quando a 98 salva a regra da mensalidade no Painel · Então só aceita conta da própria empresa (a da 99 dá erro), grava "Gerar para novas associadas", e quem manda só valor e dia não mexe nas duas.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCD-05` (US-ASSOC-029).
- **Status: 🧪**

## UC-ASSOCD-06 · vazio com próximo passo · `must`
- **Aceite:** Sem documento · Então a tela abre vazia dizendo por onde começar (estatuto, ata, CNPJ, certidões) e, para quem edita, o botão Enviar documento.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCD-06` (US-ASSOC-029).
- **Status: 🧪**
