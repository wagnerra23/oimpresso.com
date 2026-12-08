---
id: requisitos-servicosocial-spec
module: ServicoSocial
version: "0.3.0"
last_updated: "2026-12-08"
owners: [W]
status: ativo
status_nota: "Lote 5: US-SS-001 a 005 entregues (MVP); Premium backlog"
type: spec
scope: "Serviço social e laudo biopsicossocial conjunto"
pii: false
us_count: 10
us_list:
  - US-SS-001
  - US-SS-002
  - US-SS-003
  - US-SS-004
  - US-SS-005
  - US-SS-006
  - US-SS-007
  - US-SS-008
  - US-SS-009
  - US-SS-010
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
  - 0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada
---

# Especificação funcional — Serviço social e laudo biopsicossocial conjunto

> **Decisão:** [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) — decidida por [W] em 2026-12-01.
> **Convenção do ID:** `US-SS-NNN`. MVP = `status: todo`; Premium = `status: backlog`.
> **Fronteira:** acesso a outro módulo só pelo Model do dono ([SCOPE](SCOPE.md)).
> **Testes:** quando houver código, Pest no tenant fictício 98, com 99 nos testes de isolamento (ADR 0358).
> **Fonte:** doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas", aba ServicoSocial.

**Critério de pronto do MVP:** uma associação monta o laudo de um paciente com 4 seções assinadas por 4 profissionais e gera o dossiê para a carteira da FCEE.

## 1. User stories — MVP (lote 5, fase 1)

### US-SS-001 · Compartimento sigiloso do assistente social — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 5 · ADR 0461

**Implementado em:** `Modules/ServicoSocial/Services/CompartimentoSigiloso.php` · `Modules/ServicoSocial/Services/ServicoSocialAcesso.php` · `Modules/ServicoSocial/Services/Auditar.php` · `Modules/ServicoSocial/Entities/Perfil.php` · `Modules/ServicoSocial/Entities/Sigiloso.php` · `Modules/ServicoSocial/Entities/Transferencia.php` · `Modules/ServicoSocial/Entities/Auditoria.php` · `Modules/ServicoSocial/Http/Controllers/PerfisController.php` · `Modules/ServicoSocial/Http/Controllers/CasoController.php` · `resources/js/Pages/ServicoSocial/Caso.tsx` · `resources/js/Pages/ServicoSocial/Index.tsx`

**Testado em:** `Modules/ServicoSocial/Tests/Feature/ServicoSocialSigilosoContratoTest.php` · `Modules/ServicoSocial/Tests/Feature/ServicoSocialIndexTelaContratoTest.php` · `Modules/ServicoSocial/Tests/Feature/ServicoSocialEsquemaContratoTest.php`

**Objetivo:** guardar o material sigiloso só para assistentes sociais, com auditoria e transferência formal no desligamento.

**DoD:**
- teste de acesso: nenhum outro papel lê;
- transferência formal registrada (Res. CFESS 556/2009).

**Casos:** `resources/js/Pages/ServicoSocial/Caso.casos.md` (UC-SSC-01..04) · `resources/js/Pages/ServicoSocial/Index.casos.md` (UC-SS-03).

**Nota de entrega:** abre só quem tem perfil CRESS ativo na empresa e é o assistente social do caso (papel na equipe do LinhaCuidado) ou o custodiante do registro; nem superadmin nem `servicosocial.gerir` leem. O texto é cifrado e não se apaga (trigger). O gestor registra o perfil de outro usuário (ninguém registra o próprio) e, no desligamento, transfere ao substituto ou lacra para o CRESS sem ler o conteúdo. Toda abertura e toda tentativa negada ficam em `ss_auditoria` (só inclusão).

### US-SS-002 · Estudo social e parecer social no padrão CFESS — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 5 · ADR 0461

**Implementado em:** `Modules/ServicoSocial/Services/DocumentosSociais.php` · `Modules/ServicoSocial/Services/AssinaturaIcpBrasil.php` · `Modules/ServicoSocial/Entities/Documento.php` · `Modules/ServicoSocial/Entities/Assinatura.php` · `Modules/ServicoSocial/Config/config.php` (modelos) · `Modules/ServicoSocial/Http/Controllers/CasoController.php` · `resources/js/Pages/ServicoSocial/Caso.tsx` · `resources/js/Pages/ServicoSocial/_components/AssinarIcp.tsx`

**Testado em:** `Modules/ServicoSocial/Tests/Feature/ServicoSocialSigilosoContratoTest.php`

**Objetivo:** oferecer os modelos de estudo social e de parecer social.

**DoD:**
- assinados com ICP-Brasil.

**Casos:** `resources/js/Pages/ServicoSocial/Caso.casos.md` (UC-SSC-05).

**Nota de entrega:** a assinatura é o CMS destacado (.p7s) que o profissional gera no assinador dele sobre o documento exato que a tela entrega; o servidor confere a assinatura contra o documento, exige emissor ICP-Brasil e certificado na validade. A cadeia até a AC Raiz só é conferida com `SERVICOSOCIAL_ICP_CADEIA` configurado; sem ela, a assinatura fica marcada "cadeia a conferir" [a conferir com o CRESS-SC].

### US-SS-003 · Laudo biopsicossocial conjunto em seções — **P0**

> owner: — · priority: p0 · status: done · done_at: 2026-12-01 · type: story · fase: MVP · lote: 5 · ADR 0461

**Implementado em:** `Modules/ServicoSocial/Services/LaudoConjunto.php` · `Modules/ServicoSocial/Services/FontesDaSecao.php` · `Modules/ServicoSocial/Services/Fontes/FonteFisio.php` · `Modules/ServicoSocial/Contracts/FonteDaSecao.php` · `Modules/ServicoSocial/Services/AssinaturaIcpBrasil.php` · `Modules/ServicoSocial/Entities/Laudo.php` · `Modules/ServicoSocial/Entities/Secao.php` · `Modules/ServicoSocial/Http/Controllers/LaudosController.php` · `resources/js/Pages/ServicoSocial/Laudo.tsx` · `resources/js/Pages/ServicoSocial/Index.tsx`

**Testado em:** `Modules/ServicoSocial/Tests/Feature/ServicoSocialLaudoConjuntoContratoTest.php` · `Modules/ServicoSocial/Tests/Feature/ServicoSocialIndexTelaContratoTest.php` · `Modules/ServicoSocial/Tests/Feature/ServicoSocialEsquemaContratoTest.php`

**Objetivo:** montar o laudo com seções de médico, assistente social, psicólogo, fisio e TO, cada uma travada para os demais e assinada com ICP-Brasil.

**DoD:**
- a conclusão só sai com todas as assinaturas;
- cada seção é lida do módulo dono pelo Model dele;
- substitui o laudo SES-SC atual do Fisio (ver US-FISIO-084);
- formato da Lei 15.176/2025.

**Casos:** `resources/js/Pages/ServicoSocial/Laudo.casos.md` (UC-SSL-01..06) · `resources/js/Pages/ServicoSocial/Index.casos.md` (UC-SS-00..02).

**Nota de entrega:** seções de médico, assistente social, psicólogo, fisioterapeuta e TO (médico e assistente social obrigatórias); cada uma é escrita e assinada só por quem tem aquele papel na equipe do plano e trava depois de assinada. A seção do fisio lê o laudo SES-SC finalizado pelo Model do Fisio; Medicina, Psicologia e TO ainda não existem, então as seções delas são texto livre e passam a receber dados quando o módulo registrar a sua `FonteDaSecao` (lotes 2 e 3). A conclusão conjunta abre com todas as seções assinadas e fecha com a assinatura de todas as profissões. O laudo SES-SC do Fisio continua funcionando: "substitui" vira caminho preferido; a migração dos laudos antigos fica na US-FISIO-084. O laudo sai como subsídio técnico, nunca certificação da deficiência.

### US-SS-004 · Checklist de direitos com encaminhamentos — **P1**

**Implementado em:** `Modules/ServicoSocial/Services/Encaminhamentos.php` · `Modules/ServicoSocial/Entities/Encaminhamento.php` · `Modules/ServicoSocial/Database/Migrations/2026_12_08_000001_create_ss_encaminhamentos.php` · `Modules/ServicoSocial/Http/Controllers/CasoController.php` (`encaminhar`, `atualizarEncaminhamento`) · `Modules/ServicoSocial/Config/config.php` (`encaminhamentos.destinos`) · `resources/js/Pages/ServicoSocial/_components/Encaminhamentos.tsx` · `resources/js/Pages/ServicoSocial/Caso.tsx`

**Testado em:** `Modules/ServicoSocial/Tests/Feature/ServicoSocialEncaminhamentosContratoTest.php`

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 5 · ADR 0461

**Objetivo:** aplicar regras simples (BPC, aposentadoria PcD da LC 142, isenções, cotas, passe livre, carteira FCEE) que geram encaminhamentos à rede com status e retorno.

**Regras:** vêm do `Modules/Direitos` (`ChecklistDireitos`, versionado · US-DIREITOS-002); o ServicoSocial faz só o encaminhamento, sem catálogo próprio.

**DoD:**
- regra explícita e versionada;
- encaminhamento com status e retorno.

**Entregue:** no caso do assistente social, o checklist com as perguntas e as regras do `ChecklistDireitos` (Direitos) mostra o que pode se aplicar; cada direito é encaminhado à rede com o destino padrão (configurável na hora). O encaminhamento guarda a versão da regra e as respostas, anda de enviado → em andamento → atendido ou não atendido, pede o retorno para encerrar (cifrado), não se apaga e vai para a auditoria. Só o assistente social do caso escreve.

**Casos:** `resources/js/Pages/ServicoSocial/Caso.casos.md` (UC-SSC-06..07).

### US-SS-005 · Ficha socioeconômica compatível com o CadÚnico — **P1**

**Implementado em:** `Modules/ServicoSocial/Services/FichasSocioeconomicas.php` · `Modules/ServicoSocial/Entities/FichaSocioeconomica.php` · `Modules/ServicoSocial/Database/Migrations/2026_12_08_000002_create_ss_fichas_socioeconomicas.php` · `Modules/ServicoSocial/Http/Controllers/CasoController.php` (`registrarFicha`) · `Modules/ServicoSocial/Config/config.php` (`cadunico`) · `resources/js/Pages/ServicoSocial/_components/FichaSocioeconomica.tsx` · `resources/js/Pages/ServicoSocial/Caso.tsx`

**Testado em:** `Modules/ServicoSocial/Tests/Feature/ServicoSocialFichaCadunicoContratoTest.php`

> owner: — · priority: p1 · status: done · done_at: 2026-12-08 · type: story · fase: MVP · lote: 5 · ADR 0461

**Objetivo:** registrar a ficha socioeconômica por importação manual da folha resumo do CadÚnico.

**DoD:**
- sem integração automática (não há API).

**Entregue:** no caso do assistente social, a ficha é digitada da folha resumo (última atualização no CadÚnico, pessoas, renda per capita, faixa, benefícios, moradia, código familiar e observação opcionais). Faixa, benefícios e moradia são listas fechadas em `servicosocial.cadunico`. Só inclusão (model e trigger): registrar de novo cria outra linha e a vigente é a mais recente. Código familiar e observação cifrados. Passados `validade_meses` (24) da última atualização, a tela avisa para atualizar no CRAS. Só o assistente social do caso registra; vai para a auditoria.

**Casos:** `resources/js/Pages/ServicoSocial/Caso.casos.md` (UC-SSC-08).

## 1b. User stories — E1 · Encantar e vender (ADR 0478)

### US-SS-010 · Laudo conjunto que se monta sozinho, com rascunho da Jana revisado (PR E1) — **P0**

> owner: wagner · priority: p0 · status: done · type: story · fase: Encantar e vender · ADR 0478

**Implementado em:** `Modules/ServicoSocial/Services/RascunhoDaJana.php` · `Modules/ServicoSocial/Services/LinguagemDoRascunho.php` · `Modules/ServicoSocial/Services/EstadoDoLaudo.php` · `Modules/ServicoSocial/Ai/Agents/RascunhoDaSecaoAgent.php` · `Modules/ServicoSocial/Listeners/AvisarLaudoPronto.php` · `Modules/ServicoSocial/Http/Controllers/RascunhoJanaController.php` · `resources/js/Pages/ServicoSocial/_components/RascunhoDaJana.tsx` · `resources/js/Pages/ServicoSocial/_components/EstadoDoLaudoConjunto.tsx`

**Testado em:** `Modules/ServicoSocial/Tests/Feature/LaudoQueSeMontaE1ContratoTest.php` (UC-SSL-07..11)

**Objetivo:** a Jana escreve o rascunho de cada seção com o que já foi registrado; o texto fica marcado até o profissional revisar e assinar; a equipe vê o estado de cada seção; quando a última assina, o paciente recebe "seu laudo ficou pronto".

**DoD:**
- E1-04 · rascunho só com a autorização `rascunho_ia`; linguagem sem "diagnóstico" nem cura ("escore calculado"); seção com texto da Jana não assina antes do "Revisei"; descartar um rascunho em revisão tira o texto da IA da seção (volta o texto anterior do profissional, ou fica vazia e não assina) (UC-SSL-07..09).
- E1-05 · faixa "Onde o laudo está" e aviso único pelo `AvisaClienteWhatsapp` (UC-SSL-10..11) — `LaudoQueSeMontaE1ContratoTest`.

## 2. User stories — Premium

### US-SS-006 · IFBr-M digital com dois avaliadores — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** aplicar o IFBr-M com dois avaliadores que não se veem, prazo de 10 dias, tela de consenso e pontuação automática.

**DoD:**
- pontuação configurável e versionada;
- sai como "subsídio técnico" enquanto não houver decreto.

### US-SS-007 · Simulador do grau da LC 142 — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** simular o grau de deficiência para a aposentadoria PcD.

**DoD:**
- resultado marcado como simulação.

### US-SS-008 · Dossiê para FCEE, INSS e Defensoria — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

> Nota 2026-12-02: usar o dossiê da Direitos (US-DIREITOS-003) e o laudo das US-ASSOC-010/013 como fonte; não criar terceira versão do dossiê.

**Objetivo:** gerar o dossiê pronto para FCEE, INSS e Defensoria.

**DoD:**
- confirmar se a FCEE e o INSS aceitam laudo de entidade [a conferir].

### US-SS-009 · Painel anônimo de funcionalidade para a associação — **P2**

**Implementado em:** _pendente_

> owner: — · priority: p2 · status: backlog · type: story · fase: Premium · ADR 0461

**Objetivo:** mostrar à associação a funcionalidade dos associados de forma anônima.

**DoD:**
- sem dado identificável.
