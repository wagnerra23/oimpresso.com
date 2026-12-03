---
id: modules-fisio-pages-fisio-prontuario-portabilidade-casos
casos: Fisio · Prontuário que vai e volta · /fisio/prontuario/{id}
irmaos: Portabilidade.charter.md (lei) · Portabilidade.tsx (tela) · Modules/NucleoPaciente/Support/ProntuarioPortatil.php (regra)
tecnica: Caso de uso = narrativa do profissional + critério de aceite verificável (Dado/Quando/Então)
por_que: ninguém troca de sistema para experimentar. Se o prontuário vai e volta com autoria e assinatura, o profissional usa junto, sem medo.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — FisioJornadaE1ContratoTest entra na lane verticais-pest (MySQL) neste PR."
related_us: [US-FISIO-100, US-NP-012]
---

# Casos de Uso & Aceite — Fisio · Prontuário que vai e volta (`/fisio/prontuario/{id}`)

> **Âncora:** E1-09 (exportar/importar FHIR e PDF preservando autoria e assinatura). ADR 0478.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FPO-01 | FHIR com Provenance e assinatura de cada atendimento | must | `FisioJornadaE1ContratoTest` |
| UC-FPO-02 | PDF legível com quem assinou e o sha256 | must | `FisioJornadaE1ContratoTest` |
| UC-FPO-03 | a 99 não exporta o da 98 | must | `FisioJornadaE1ContratoTest` |
| UC-FPO-04 | importar guarda como chegou, com o autor original | must | `FisioJornadaE1ContratoTest` |
| UC-FPO-05 | baixar o importado devolve o mesmo arquivo | must | `FisioJornadaE1ContratoTest` |

## UC-FPO-01 · Exportar em FHIR · `must`

- **Dado** atendimentos assinados,
- **Quando** o profissional baixa em FHIR,
- **Então** cada Encounter tem Provenance com o autor, o conselho, a data e a assinatura (sha256).
- **Status:** 🧪

## UC-FPO-02 · Exportar em PDF · `must`

- **Dado** os mesmos atendimentos,
- **Quando** baixa em PDF,
- **Então** o PDF mostra quem assinou cada um, com conselho, data e sha256.
- **Status:** 🧪

## UC-FPO-03 · Cada empresa só o seu `[T0]` · `must`

- **Dado** paciente da 98,
- **Quando** um usuário da 99 pede a exportação,
- **Então** recebe 404.
- **Status:** 🧪

## UC-FPO-04 · Importar como chegou · `must`

- **Dado** um FHIR ou PDF de outro sistema,
- **Quando** quem edita o prontuário importa,
- **Então** o arquivo fica guardado como chegou, com autores e assinaturas lidos do arquivo, nunca de quem importou.
- **Status:** 🧪

## UC-FPO-05 · Baixar igual · `must`

- **Dado** um arquivo importado,
- **Quando** é baixado,
- **Então** vem com o mesmo sha256 do que entrou.
- **Status:** 🧪
