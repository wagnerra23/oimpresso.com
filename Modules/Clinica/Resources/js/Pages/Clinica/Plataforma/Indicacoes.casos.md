---
id: modules-clinica-pages-clinica-plataforma-indicacoes-casos
casos: Indicações · /clinica-plataforma/indicacoes
irmaos: Indicacoes.charter.md (lei) · Indicacoes.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: o modelo comercial depende da indicação; medir sem expor ninguém.
owner: wagner
last_run: "2026-12-22"
revalidacao_2026_12_22: "Só o cabeçalho mudou: ganhou as abas do item da PLATAFORMA (SuperadminTabs, US-SUPER-013), visíveis só para o superadmin. Nenhum caso muda de veredito."
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-CLIN-006]
---

# Casos de Uso & Aceite — Indicações da plataforma

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CLIIND-01 | convites, aceites e clínicas ativas contam certo | must | `ClinicaComercialContratoTest` (C4-13) |
| UC-CLIIND-02 | sem nome nem dado clínico; só o administrador | must | `ClinicaComercialContratoTest` (C4-13) |

---

## UC-CLIIND-01 · Números certos · `must`
- **Aceite:** Dado um convite aceito, um em aberto e uma clínica com atendimento · Quando o administrador abre o painel · Então os números sobem 2, 1, 1 e 1.
- **Status: 🧪**

## UC-CLIIND-02 · Sem ninguém exposto · `must`
- **Aceite:** Dado nomes e texto clínico gravados · Quando o painel abre · Então nenhum aparece, o serviço não toca coluna de nome, contato ou texto; quem não é administrador recebe 403.
- **Status: 🧪**