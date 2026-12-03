---
id: modules-clinica-pages-clinica-public-souprofissional-casos
casos: Sou profissional · /cadastro/profissional · /convite/profissional/{token}
irmaos: SouProfissional.charter.md (lei) · SouProfissional.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: o profissional indicado pelo paciente desiste se o cadastro for longo ou cobrar antes de ele ver valor.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest publicar o manifesto."
related_us: [US-CLIN-001]
---

# Casos de Uso & Aceite — Sou profissional

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CLINCAD-01 | o link abre enquanto vale, uma vez só | must | `ClinicaConviteContratoTest` (C4-01) |
| UC-CLINCAD-02 | pelo convite, a clínica nasce no Grátis já com o paciente | must | `ClinicaConviteContratoTest` (C4-02) |
| UC-CLINCAD-03 | o conselho é conferido pelo serviço do C3 | must | `ClinicaConviteContratoTest` (C4-02) |
| UC-CLINCAD-04 | pelo site, nasce no Grátis; planos pagos "em breve", sem cobrar | must | `ClinicaConviteContratoTest` (C4-12) |
| UC-CLINCAD-05 | e-mail/usuário repetido e falta de aceite são recusados | must | `ClinicaConviteContratoTest` (C4-12) |

---

## UC-CLINCAD-01 · O link do convite abre uma vez · `must`
- **Aceite:** Dado o link que o paciente mandou · Quando o profissional abre dentro de 7 dias · Então vê o primeiro nome do paciente e o que ele liberou; usado, vencido ou adulterado mostram o mesmo aviso.
- **Status: 🧪**

## UC-CLINCAD-02 · A clínica nasce com o paciente · `must`
- **Aceite:** Dado o convite válido · Quando o profissional cria a conta · Então nasce a empresa da clínica no plano Grátis (pacote de preço zero), ele é Responsável técnico, o paciente é contato da clínica e o compartilhamento tem as permissões que o paciente marcou.
- **Status: 🧪**

## UC-CLINCAD-03 · Conselho conferido · `must`
- **Aceite:** Dado o número do conselho informado · Quando a clínica nasce · Então o registro é conferido pelo C3 e só dá escrita na profissão daquele conselho.
- **Status: 🧪** (pula até o C3 #11838 entrar no main)

## UC-CLINCAD-04 · Sou profissional pelo site · `must`
- **Aceite:** Dado um visitante · Quando cria a clínica sem convite · Então ela nasce no Grátis, nenhuma cobrança é criada e os planos pagos aparecem "em breve", sem valor em reais.
- **Status: 🧪**

## UC-CLINCAD-05 · Cadastro repetido ou sem aceite · `must`
- **Aceite:** Dado e-mail ou usuário já usados, ou sem o aceite · Quando envia · Então volta com a mensagem clara e não cria nada.
- **Status: 🧪**