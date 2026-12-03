---
id: modules-clinica-pages-clinica-plataforma-indicacoes-casos
casos: Indicações · /clinica-plataforma/indicacoes
irmaos: Indicacoes.charter.md (lei) · Indicacoes.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: o modelo comercial depende da indicação; medir sem expor ninguém.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-CLIN-006]
---

# Casos de Uso & Aceite — Indicações da plataforma

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CLINPLAT-01 | convites, aceites e clínicas ativas contam certo | must | `ClinicaComercialContratoTest` (C4-13) |
| UC-CLINPLAT-02 | sem nome nem dado clínico; só o administrador | must | `ClinicaComercialContratoTest` (C4-13) |

---

## UC-CLINPLAT-01 · Números certos · `must`
- **Aceite:** Dado um convite aceito, um em aberto e uma clínica com atendimento · Quando o administrador abre o painel · Então os números sobem 2, 1, 1 e 1.
- **Status: 🧪**

## UC-CLINPLAT-02 · Sem ninguém exposto · `must`
- **Aceite:** Dado nomes e texto clínico gravados · Quando o painel abre · Então nenhum aparece, o serviço não toca coluna de nome, contato ou texto; quem não é administrador recebe 403.
- **Status: 🧪**