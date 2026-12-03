---
id: modules-fisio-pages-fisio-preparo-casos
casos: Fisio · Preparo da consulta · /fisio/agenda/atendimentos/{id}/preparo
irmaos: Preparo.charter.md (lei) · Preparo.tsx (tela) · Modules/Fisio/Services/Jornada/JornadaDoPaciente.php (regra)
tecnica: Caso de uso = narrativa da profissional + critério de aceite verificável (Dado/Quando/Então)
por_que: tudo anda sozinho — a consulta feita entra na linha do tempo e empurra o laudo, e a profissional não repete pergunta que o paciente já respondeu.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — FisioJornadaE1ContratoTest e CadastroPeloLinkE1ContratoTest entram na lane verticais-pest (MySQL) neste PR."
related_us: [US-FISIO-100]
---

# Casos de Uso & Aceite — Fisio · Preparo da consulta (`/fisio/agenda/atendimentos/{id}/preparo`)

> **Âncora:** E1-03 e E1-07. ADR 0478.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FPRP-01 | escalas de hoje, da vez anterior e a diferença; a 99 não abre | must | `FisioJornadaE1ContratoTest` |
| UC-FPRP-02 | o resumo não traz juízo (RDC 657/2022) | must | `FisioJornadaE1ContratoTest` |
| UC-FPRP-03 | consulta realizada entra na linha do tempo, uma vez | must | `FisioJornadaE1ContratoTest` |
| UC-FPRP-04 | a etapa do laudo só avança, nunca recua nem abre pedido | must | `FisioJornadaE1ContratoTest`, `CadastroPeloLinkE1ContratoTest` |

## UC-FPRP-01 · O que mudou `[T0]` · `must`

- **Dado** escalas respondidas hoje e na consulta anterior,
- **Quando** a profissional abre o preparo,
- **Então** vê os valores, a diferença e quantos check-ins entraram desde a última consulta; outra empresa recebe 404.
- **Status:** 🧪

## UC-FPRP-02 · Só fatos · `must`

- **Dado** o resumo do preparo,
- **Quando** é montado,
- **Então** não contém "melhor", "pior" nem "diagnóstico".
- **Status:** 🧪

## UC-FPRP-03 · Linha do tempo sozinha · `must`

- **Dado** um atendimento marcado como realizado,
- **Quando** o status muda (mesmo duas vezes),
- **Então** entra um evento `consulta_realizada` na linha do tempo.
- **Status:** 🧪

## UC-FPRP-04 · A etapa do laudo anda sozinha · `must`

- **Dado** o pedido de carteirinha do paciente numa etapa antes da 4 (1 "Pedido feito", 2 "Documentos entregues" ou 3 "Encaminhada pela UBS"),
- **Quando** a consulta do Fisio é realizada (e depois o laudo é assinado por todos),
- **Então** a etapa vai para 4 "Avaliação biopsicossocial" (e depois para 5 "Laudo pronto"), nunca recua e nunca abre pedido novo.
- **Status:** 🧪
