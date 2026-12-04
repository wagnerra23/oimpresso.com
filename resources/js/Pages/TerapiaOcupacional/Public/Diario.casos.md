---
id: pages-terapiaocupacional-public-diario-casos
casos: App do paciente da TO · /terapia-ocupacional/p/{token}
irmaos: Diario.charter.md (lei) · Diario.tsx (tela)
tecnica: Caso de uso = narrativa do paciente com fibromialgia e da terapeuta ocupacional + critério de aceite verificável (Dado/Quando/Então)
por_que: atendimento a distância sem consentimento fere a Res. COFFITO 619/2025; dado clínico antes do PIN expõe o paciente; o dia bom que vira dia ruim (pico seguido de queda) é o que o pacing tenta evitar e a TO precisa ver.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar TerapiaOcupacionalAppPacienteContratoTest."
related_us: [US-TO-004, US-TO-005]
---

# Casos de Uso & Aceite — App do paciente da TO (`/terapia-ocupacional/p/{token}`)

> **Âncora:** ADR 0461 D5, Res. COFFITO nº 619/2025 e SPEC US-TO-004 e US-TO-005. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-TOD-01 | o portal do Fisio mostra o cartão do diário só para paciente com TO no plano e com os pacotes | must | `TerapiaOcupacionalAppPacienteContratoTest` |
| UC-TOD-02 | portões: link, PIN, consentimento e plano com TO; sem termo, o diário não grava | must | `TerapiaOcupacionalAppPacienteContratoTest` |
| UC-TOD-03 | termo: a TO emite, o paciente aceita no app com hash; evolução por telessaúde só com o termo aceito; revogado, volta a ser recusada | must | `TerapiaOcupacionalAppPacienteContratoTest` |
| UC-TOD-04 | pico acima da cota seguido de queda vira um alerta; corrigir não duplica; WhatsApp só com canal e autorização | must | `TerapiaOcupacionalAppPacienteContratoTest` |
| UC-TOD-05 | a TO vê cota, dias e alertas no prontuário; só ela combina a cota; outra profissão e a 99 recebem 404 | must | `TerapiaOcupacionalAppPacienteContratoTest` |
| UC-TOD-06 | paciente só da TO, sem ficha no Fisio, entra pelo app do núcleo e abre o diário | must | `TerapiaOcupacionalAppPacienteContratoTest` |

---

## UC-TOD-01 · Cartão no app · `must`
- **Aceite:** Dado o paciente com plano ativo e TO na equipe · Quando abre o portal do Fisio · Então vê o cartão "Diário de energia e dor" apontando para `/terapia-ocupacional/p/{token}`. Paciente cujo plano só tem fisioterapeuta, ou empresa sem o pacote da TO · Então sem cartão.
- **Teste:** `TerapiaOcupacionalAppPacienteContratoTest` — `UC-TOD-01`.
- **Status: 🧪**

## UC-TOD-02 · Portões do app · `must`
- **Aceite:** Link inválido → `link_invalido`; sem PIN → `pin_pendente`; sem consentimento de teleatendimento → `consentimento_pendente`; plano sem TO → `indisponivel`. Com tudo, mas sem termo da TO · Quando o paciente lança o diário · Então 403 `termo_pendente` e nada é gravado.
- **Teste:** `TerapiaOcupacionalAppPacienteContratoTest` — `UC-TOD-02`.
- **Status: 🧪**

## UC-TOD-03 · Termo de telessaúde · `must`
- **Aceite:** Sem termo, a evolução por telessaúde é recusada e a presencial grava. A TO emite; o paciente aceita no app → o evento guarda nome, papel e hash de 64 caracteres na empresa do plano; o texto cita a Res. 619/2025 e não a 516/2020. A evolução por telessaúde grava com o termo e a assinatura confere. O paciente revoga → nova evolução remota recusada.
- **Teste:** `TerapiaOcupacionalAppPacienteContratoTest` — `UC-TOD-03`.
- **Status: 🧪**

## UC-TOD-04 · Pico seguido de queda · `must`
- **Aceite:** Dado a cota de 4 blocos · Quando o paciente lança 7 blocos ontem (energia 7) e energia 3 hoje · Então um alerta (pico 13/10, 7 blocos), com WhatsApp `sem_canal`; corrigir o lançamento de hoje não cria outro. Anteontem e amanhã são recusados. Com canal e autorização, a dor que sobe de 2 para 6 depois de um pico enfileira o aviso no módulo Whatsapp.
- **Teste:** `TerapiaOcupacionalAppPacienteContratoTest` — `UC-TOD-04`.
- **Status: 🧪**

## UC-TOD-05 · Lado da TO · `must`
- **Aceite:** A TO combina a cota (99 blocos é recusado), vê 2 dias e 1 alerta no prontuário. Outro usuário da 98 sem vínculo e a TO da 99 recebem 404 ao combinar cota ou emitir termo.
- **Teste:** `TerapiaOcupacionalAppPacienteContratoTest` — `UC-TOD-05`.
- **Status: 🧪**

## UC-TOD-06 · Paciente só da TO no app do núcleo · `must`
- **Aceite:** Dado um paciente do núcleo sem ficha no Fisio, com plano ativo e TO na equipe · Quando entra por `/paciente/{token}` (PIN e teleatendimento) · Então o início mostra o cartão do diário e não o da Fisioterapia, a tela da TO abre sem erro e o "voltar" leva ao início do app (ADR 0485 D4). Sem ficha, o aviso de pico seguido de queda fica `sem_ficha` (o envio do WhatsApp é do Fisio).
- **Teste:** `TerapiaOcupacionalAppPacienteContratoTest` — `UC-TOD-06`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Rotina semanal com cotas sugeridas pela IA e aprovadas pela TO (US-TO-009).

## Trilha do tempo
- 2026-12-02 · [CC] criado com a US-TO-004/005 (lote 8 da ADR 0461).
- 2026-12-04 · [CC] UC-TOD-06: portões pelo app do núcleo (ADR 0485 D4, etapa 3); voltar leva ao início do app.
