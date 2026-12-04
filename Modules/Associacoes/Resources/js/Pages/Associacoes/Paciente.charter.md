---
id: modules-associacoes-pages-associacoes-paciente-charter
page: /associacoes/associados/{id}
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.tsx
related_prototype: "n/a — protótipo do dossiê do paciente aprovado pelo [W] em 2026-12-02 (PR #11779)"
owner: wagner
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_us: [US-ASSOC-020, US-ASSOC-024, US-ASSOC-028]
related_adrs: [93, 451, 459, 461, 463, 475]
alcance:
  rota: /associacoes/associados/{id}
  rota_nome: associacoes.associados.ficha
  permission: associacoes.access
  menu_hook: n/a (abre pela lista de Associados — o id vai na URL)
  pacote: associacoes_module
tier: B
charter_version: 2
---

# Page Charter — /associacoes/associadas/{id}/dossie (DRAFT · dossiê do paciente)

> US-ASSOC-020 · decisão do [W] em 2026-12-02. Casos: [`Paciente.casos.md`](Paciente.casos.md).

## Mission

Mostrar numa tela a associada vista pela associação dela: atendimentos, o caminho até o reconhecimento como pessoa com deficiência, os direitos que valem na cidade dela e os documentos que faltam.

## Goals — Features (faz)

- Visão geral na ordem decidida: atendimentos → caminho PcD (6 etapas da carteirinha) → direitos → documentos
- Acesso em duas camadas: sem o aceite `dossie_saude` da associada, CID, dor e laudo não saem do servidor; o bloco Saúde aparece fechado com "Pedir autorização ao associado"
- A associada autoriza e retira pela área dela (link + PIN)
- Abre pela lista de associadas (botão Dossiê), só para quem vê o nome dela

## Ficha única (PR U1 · U1-06 · [W] 2026-12-02)

- Uma pessoa, uma página: abas **Dados · Saúde · Direitos · Jurídico · Documentos · Autorizações** (`?aba=`); Mensalidade e Portal entram em Dados — UC-PAC-05.
- Cada aba pela porta do módulo dono (`FichaDoAssociado`): Saúde e Documentos só com o LinhaCuidado liberado para o usuário E o aceite `dossie_saude` da pessoa; Direitos e Jurídico com a permissão do módulo; aba fechada diz o motivo e o próximo passo — UC-PAC-05.
- Associados, Pacientes (Fisio) e Linha de cuidado abrem esta ficha no espaço da associação (`/associacoes/associados/do-paciente/{id}`) — UC-PAC-06.
- Celular primeiro: 6 abas em 3 × 2, 44 px por aba; linguagem neutra (associado, pessoa).

## Non-Goals — Features (NÃO faz)

- Não registra atendimento nem dor (US-ASSOC-021)
- Não simula aposentadoria (US-ASSOC-022)
- Não guarda dado clínico no módulo Associações: o dado de saúde é do LinhaCuidado e dos módulos de profissão (ADR 0461)

## UX Targets

- PT-BR em todo label; celular mascarado; nenhum dado clínico sem aceite.
- Mesmo visual do dossiê da associação; leitura em uma tela.

## Refs

- `Modules/Associacoes/Http/Controllers/PacienteDossieController.php`
- `Modules/Associacoes/Services/Consentimentos.php`, `PedidoDeCarteirinha.php`, `FichaDoAssociado.php`
- Camada da associação do Dossiê do paciente: `Modules/LinhaCuidado/Services/DossieDoPaciente.php` (`camadaDaAssociacao`, `saudeDaAssociacao` — ADR 0485 D2)

## Alcance — notas

- Permissão: associacoes.access no AssociacoesLiberado; no PacienteDossieController, na empresa da associação abre para a equipe dela e, na empresa da plataforma, só para quem representa a associação (ADR 0469).
- Endereço antigo: /associacoes/associadas/{id}/dossie (associacoes.associadas.dossie) abre a mesma tela.
