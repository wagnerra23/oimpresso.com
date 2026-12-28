---
id: modules-fisio-pages-fisio-questionarios-index-charter
page: /fisio/questionarios
component: Modules/Fisio/Resources/js/Pages/Fisio/Questionarios/Index.tsx
related_prototype: prototipo-ui/cowork/Wagner/prototipos/fisio/Questionarios.dc.html
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Fisio
related_adrs: [93, 358, 437]
alcance:
  rota: /fisio/questionarios
  rota_nome: fisio.questionarios.index
  permission: fisio.access
  menu_hook: Modules/Fisio/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: fisio_module
tier: B
charter_version: 2
---

# Page Charter — /fisio/questionarios (DRAFT · catálogo dos questionários)

> Nasce na onda 1 do Fisio premium, lote B (US-FISIO-011). Casos: [`Index.casos.md`](Index.casos.md).
> Non-Goals e Anti-hooks além dos abaixo são de [W] — não se inferem aqui.

## Mission

Mostrar ao fisioterapeuta quais questionários clínicos ele pode usar, com a referência da versão brasileira validada e se o texto já foi conferido — e explicar como o paciente responde pelo link.

## Goals — Features (faz)

- Três grupos, como no protótipo: Liberados (uso livre), Fibromialgia · pesquisa (só em teste) e Bloqueados (licença paga), com região, regra de pontuação, faixa, versão e referência — UC-FQC-01.
- Situação do texto de cada instrumento: "a conferir", "conferido" ou "conferido · vai pelo link". O texto só entra transcrito e conferido pela responsável técnica, completo — UC-FQC-02.
- Abre com `fisio.access`; escolher e colar texto exigem `fisio.editar` — UC-FQC-03.
- O profissional escolhe quais questionários a clínica usa (interruptor por questionário) — UC-FQC-05.
- O profissional cola o texto da versão brasileira validada e confirma que é o original; fica quem e quando, e a impressão digital do texto vai com cada resposta pelo link — UC-FQC-04.
- Painel "Como o paciente responde": uma frase por vez, sem ver a pontuação; o resultado aparece só na ficha.
- Tirar o texto pede confirmação; recusa do servidor e queda de conexão aparecem no editor, que fica aberto — UC-FQC-06.

## Non-Goals — Features (NÃO faz)

- ❌ Pontuar ou interpretar resultado ("melhorou", faixa de gravidade, conduta): SaMD (ADR 0437 §5).
- ❌ Escrever, parafrasear ou traduzir enunciado: o texto é o que a clínica colou da versão brasileira validada e confirmou (ADR 0437 §8). O sistema só confere se está completo.
- ❌ Aplicar ou pedir questionário: isso acontece na ficha do paciente, aba Avaliação.

## Diferença para o protótipo (registrada, não inventada)

- O protótipo tem o grupo "Com autorização dos autores" (Tampa, VISA-P, FAAM) e o bloco "Envio automático por protocolo". Nenhum dos dois existe no domínio hoje (sem instrumento no catálogo, sem agenda por protocolo): ficam para decisão de [W] e não são simulados.
- A aba "Questionários" do submenu do Fisio não existe (as abas vêm do `DataController` e o header é do lote E1): a tela abre pelo link "Ver o catálogo" da aba Avaliação e marca a aba Pacientes.

## Refs

- ADR 0437 §5 e §8 · SPEC US-FISIO-011 · `Modules/Fisio/Services/Questionarios/CatalogoQuestionarios.php`
