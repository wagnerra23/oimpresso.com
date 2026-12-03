---
page: /linha-cuidado/pacientes
component: resources/js/Pages/LinhaCuidado/Dossie.tsx
owner: wagner
status: draft
parent_module: LinhaCuidado
related_us: [US-ASSOC-020]
related_prototype: n/a (desenho aprovado no canvas Claude Design "Dossiê do paciente", artefato 6fc22ac3, perfil paciente — fora do espelho prototipo-ui; segue o PT-03)
alcance:
  rota: /linha-cuidado/pacientes
  rota_nome: linha-cuidado.paciente.dossie        # name() da rota — é o que o guard procura
  permission: linhacuidado.access      # declarada em DataController::user_permissions
  menu_hook: Modules/Fisio/Http/Controllers/DataController.php::modifyAdminMenu   # item "Pacientes" do grupo SAÚDE → lista → link "Dossiê"
  pacote: linhacuidado_module              # superadmin_package
tier: B
charter_version: 1
---

# Page Charter — LinhaCuidado/Dossie (DRAFT · lote N3 da ADR 0466)

> Carimbada do Padrão de Tela **PT-03 Detalhe** via `criar-tela.mjs` (UI-0013) e preenchida com o
> desenho aprovado no canvas "Dossiê do paciente". Rota real: `/linha-cuidado/pacientes/{id}`, aberta
> pelo link "Dossiê" da lista e da ficha de pacientes do Fisio. Sobe de `draft` → `live` com
> screenshot aprovado por Wagner.

## Mission

Ser a ficha única do paciente para a equipe da linha de cuidado (ADR 0466 D5): o que fazer agora,
o paciente como um todo com a origem de cada dado (ADR 0467 D1), documentos, remédios, plano de
cuidado e direitos — só leitura, cada item levando à tela do módulo dono para corrigir.

## Goals — Features (faz)

- Cabeçalho: nome, idade (contacts.dob), cidade/UF, "linha de cuidado desde" (início do plano), alertas (fisio_patients.condition_flags), responsável (coordenação do plano e fisio responsável)
- "O que fazer agora" no topo (padrão Epic MyChart): receitas da IA para conferir, documentos do app para aceitar, remédios não conferidos, CPF faltando, pedidos de direitos em preparação, plano sem profissional
- "O paciente como um todo" com a legenda "Quem lançou" (médico · CRM / equipe / paciente · app / manual): autorrelato de dor do app, laudos e exames anexados (manual · não conferido), remédios conferidos (equipe)
- Linha do tempo de documentos com filtro por categoria (Exames de imagem, Laboratório, Laudos e atestados, Receitas, Outros), agrupada por mês; mês com 6 ou mais documentos nasce recolhido; cada item abre o arquivo pela rota do Fisio
- Remédios em três grupos: Em uso · Suspensos ou encerrados · Histórico (tirados da lista), com link para editar no Fisio
- Plano de cuidado: equipe e metas; sem plano, o próximo passo é criar; sem profissional, "Inclua o primeiro profissional da equipe"
- Direitos, só se o módulo estiver liberado: pedidos e situação, link para o dossiê de direitos
- Cartão "Apoio ao diagnóstico · IA — em pesquisa" com "Analisar com IA" desabilitado (ADR 0467)
- Cores só por token do DS; PT-BR em todo texto

## Non-Goals — Features (NÃO faz)

- ❌ Editar qualquer dado — a edição fica no módulo dono (Fisio, LinhaCuidado, Direitos)
- ❌ Chamar a IA ou imprimir o relatório para o médico — etapa 2 da ADR 0467 (modo pesquisa)
- ❌ Registro de psicologia ou qualquer conteúdo sigiloso de profissão (ADR 0461 D4)
- ❌ Abas por profissão, agenda da equipe, gráfico de FIQR e registro rápido do desenho — entram quando Medicina/Nutrição/etc. publicarem dados (lotes seguintes)
- ❌ Exportar o dossiê em PDF

## UX Targets

- Cabe em 1280px sem scroll horizontal
- Estado vazio diz o próximo passo; nunca dado de exemplo

## Refs

- Casos: [Dossie.casos.md](Dossie.casos.md) · Plano: [Plano.charter.md](Plano.charter.md)
- ADR 0461 (D4), 0462, 0466 (D5), 0471 (onde mora o dossiê), 0467 (D1, D2, D4)
- Padrão de Tela: PT-03 Detalhe
