---
page: /psicologia/planos/{id}
component: resources/js/Pages/Psicologia/Paciente.tsx
owner: wagner
status: draft
parent_module: Psicologia
related_prototype: prototipo-ui/cowork/Wagner/prototipos/saude/Dossie.dc.html
related_runbook: memory/requisitos/Psicologia/RUNBOOK-paciente.md
alcance:
  rota: /psicologia/planos/{id}
  rota_nome: psicologia.paciente        # name() da rota — é o que o guard procura
  permission: psicologia.access      # declarada em DataController::user_permissions
  menu_hook: n/a (abre pelo plano de cuidado do paciente — o id vai na URL)
  pacote: psicologia_module              # superadmin_package
tier: B
related_us: [US-PSI-001, US-PSI-002, US-PSI-003, US-PSI-004, US-PSI-005]
charter_version: 1
---

# Page Charter — Psicologia/Paciente (DRAFT · carimbado do PT-03)

> Herda o Padrão de Tela **PT-03 Detalhe** (UI-0013 — herança de padrão, NÃO bespoke). Golden do
> arquétipo: [PT-03](../../../../memory/requisitos/_DesignSystem/padroes-tela/PT-03-Detalhe.md).
> Rota real: `/psicologia/planos/{id}`, aberta pela lista. Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Ser o prontuário psicológico do paciente com sigilo em dois níveis: o registro privado da
Res. CFP 001/2009, que só o autor e quem ele autorizar leem — nem a equipe, nem o dono da empresa,
nem o superadmin —, e a evolução curta que o psicólogo publica de propósito para a equipe
(ADR 0461 D4 · US-PSI-001/002/003).

## Goals — Features (faz)

- Registro privado por tipo da Res. CFP 001/2009 (demanda e objetivos, evolução, encaminhamento, encerramento), cifrado com a chave da empresa
- Sem exclusão nem alteração; correção é registro novo que retifica, e o original fica; guarda de 5 anos à vista
- Autorizar e revogar a leitura dos seus registros para outro psicólogo com perfil CRP
- Evolução para a equipe: texto curto digitado pelo psicólogo, publicado só com confirmação explícita
- Exportar o prontuário (os registros do autor) para entregar ao paciente
- Histórico de acesso ao prontuário, inclusive tentativa negada — sem conteúdo
- Cartões no padrão premium do Fisio (rótulo caixa-alta 12px/600, borda e raio do DS, números mono tabulares)
- PT-BR em todo label/placeholder/mensagem

## Non-Goals — Features (NÃO faz)

- ❌ Resumo, sugestão ou cópia automática do registro privado para a evolução — nunca
- ❌ Testes psicológicos restritos do SATEPSI (ex.: BDI-II)
- ❌ Escalas com gráfico e alerta do item 9 do PHQ-9 — US-PSI-004, próximo PR
- ❌ Documentos da Res. CFP 06/2019 com ICP-Brasil — US-PSI-005, próximo PR
- ❌ Mostrar a evolução na tela do plano do LinhaCuidado — US-LC-006 (com o consentimento LGPD); o contrato já existe em `Evolucao::publicadasDoPlano()`

## UX Targets

- Cabe em 1280px sem scroll horizontal (monitor da Larissa/ROTA LIVRE)

## Refs

- Casos: [Paciente.casos.md](Paciente.casos.md) · Lista: [Index.charter.md](Index.charter.md)
- ADR 0461 (D4, D5) · SPEC US-PSI-001, US-PSI-002, US-PSI-003
- Padrão de Tela: PT-03 Detalhe (KpiGrid + seções + histórico)
- Constituição UI v2: UI-0013