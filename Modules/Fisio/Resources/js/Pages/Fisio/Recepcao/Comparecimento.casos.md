---
id: modules-fisio-pages-fisio-recepcao-comparecimento-casos
casos: Fisio · Recepção · /fisio/recepcao
irmaos: Comparecimento.charter.md (lei) · Comparecimento.tsx (tela)
tecnica: Caso de uso = narrativa da recepção + critério de aceite verificável (Dado/Quando/Então)
por_que: a recepção precisa da declaração de comparecimento todo dia, mas não pode ver dado de saúde (LGPD art. 11). Se a tela vazar a queixa ou deixar emitir documento clínico, a permissão própria perde o sentido.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest rodar FisioRecepcaoComparecimentoTest."
related_us: [US-FISIO-085]
---

# Casos de Uso & Aceite — Fisio · Recepção (`/fisio/recepcao`)

> **Âncora:** pedido [W] 2026-12-01 (lote G: "pode ser emitida pela recepção, permissão própria, sem acesso clínico") · Res. CFM 2.381/2024, art. 4º, III · SPEC US-FISIO-085. Os UCs não derivam do `.tsx`. Regras do documento em [`documentos-da-clinica.casos.md`](../../../../../../../memory/requisitos/Fisio/_telas/documentos-da-clinica.casos.md).
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FRC-01 | `fisio.recepcao` abre a tela sem `fisio.access`; ficha e painel fechados; sem permissão ou pacote 403 | must | `FisioRecepcaoComparecimentoTest` |
| UC-FRC-02 | busca e sessões só com nome, data e horário | must | `FisioRecepcaoComparecimentoTest` |
| UC-FRC-03 | emite a declaração (sessão e período); tipo clínico recusado | must | `FisioRecepcaoComparecimentoTest` |
| UC-FRC-04 | reimprime só a declaração; outra empresa 404 | must | `FisioRecepcaoComparecimentoTest` |
| UC-FRC-05 | menu com a aba Recepção (recepção e clínica); permissão nasce desligada | should | `FisioRecepcaoComparecimentoTest` |

## UC-FRC-01 · Entrar sem acesso clínico `[T0]` · `must`
- **Persona:** atendente da recepção.
- **Aceite:** Com `fisio.recepcao` e o pacote `fisio_module`, `/fisio/recepcao` abre; `/fisio` e a ficha do paciente respondem 403. Sem a permissão (e sem `fisio.access`) ou sem o pacote, `/fisio/recepcao` responde 403.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioRecepcaoComparecimentoTest.php`
- **Status: 🧪**

## UC-FRC-02 · Só nome, data e horário `[T0]` · `must`
- **Aceite:** A busca (2 letras ou mais) devolve só `id` e `nome`; as sessões, só `id`, data, entrada e saída. Nada de queixa, programa ou prontuário nas props.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioRecepcaoComparecimentoTest.php`
- **Status: 🧪**

## UC-FRC-03 · Emitir a declaração · `must`
- **Aceite:** Dado o paciente escolhido · Quando clico "Declaração" numa sessão ou "Declaração do período" · Então a declaração é emitida com origem `recepcao`, sem CREFITO, e o PDF abre numa aba; as regras de sessão realizada valem (UC-FDC-01/02). Pedir outro tipo pela rota da recepção → 422; a rota de emissão da ficha → 403. Se o modelo da declaração tem campos (UC-FDC-12), a tela os mostra e a emissão sem eles dá 422 em `campos.N`. Aceita o nome do acompanhante (UC-FDC-15). "WhatsApp" na lista avisa o paciente com as mesmas guardas da ficha (consentimento, telefone, um por dia); documento clínico ou de outra empresa pela rota da recepção → 404.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioRecepcaoComparecimentoTest.php`
- **Status: 🧪**

## UC-FRC-04 · Reimprimir `[T0]` · `must`
- **Aceite:** A lista "Declarações emitidas" reimprime pela rota da recepção; documento clínico por essa rota → 404; a rota de PDF da ficha → 403 para a recepção. A recepção de outra empresa → 404 no PDF, na emissão e no paciente.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioRecepcaoComparecimentoTest.php`
- **Status: 🧪**

## UC-FRC-05 · Menu da recepção · `should`
- **Aceite:** Quem tem só `fisio.recepcao` vê a entrada "Fisio" com uma aba, Recepção (`/fisio/recepcao`). Quem tem `fisio.access` também vê a aba Recepção junto das outras (decisão [W] 2026-12-02). A permissão nasce desligada.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioRecepcaoComparecimentoTest.php`
- **Status: 🧪**

## Trilha do tempo
- 2026-12-25 · volta na clínica de demonstração — a data e a hora passam a ser as da clínica (UC-FAG-10 da Agenda). Casos revalidados com a suíte da Fisio verde: nenhum UC muda.
- 2026-12-02 · Recepção avisa a declaração pelo WhatsApp (`POST /fisio/recepcao/documentos/{id}/enviar`) e informa acompanhante (UC-FRC-03, UC-FDC-15).
- 2026-12-02 · Campos do modelo (UC-FDC-12): se a clínica pôs campos no texto da declaração, a recepção os vê (prop `campos`, só rótulo, tipo e opções) e preenche ao emitir; sem eles, 422 (UC-FRC-03). Nenhum dado do paciente a mais.
- 2026-12-02 · Decisão [W] "tudo ligado": a aba Recepção aparece para quem tem `fisio.access` (UC-FRC-05); `FisioNavegacaoTest` passa a listar a aba.
- 2026-12-01 · US-FISIO-085 (lote G) — tela e contrato nascem com o teste: UC-FRC-01..05.
