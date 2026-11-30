---
module: DiagnosticoFibro
purpose: "Apoio à verificação dos critérios ACR 2016 de fibromialgia, dispositivo médico separado do resto da plataforma (ADR 0458). Nasce desligado; o modo (desligado, pesquisa, produção) é guardado por empresa e recusado quando falta condição (D4)."
migracao_ui: "n/a — módulo novo, nasce Inertia (sem Blade)"
contains:
  - "DataController"
  - "InstallController"
  - "DfibModos + DfibLiberado — pacote diagnosticofibro_module, modo efetivo por empresa e permissão dfib.access; recusa automática — US-DFIB-003/004"
  - "PainelController — rota dfib.inicio, que só responde com o módulo ligado e devolve o modo e a faixa do modo pesquisa — US-DFIB-003/004"
  - "Trocas de modo só de inclusão (dfib_modo_trocas) — US-DFIB-004"
  - "ConfirmacaoController + DfibConfirmacao (adaptador único do núcleo, fronteira provada pelo DfibFronteiraNucleoTest — US-DFIB-008) — confirmação item a item, conta e registro, tela DiagnosticoFibro/Confirmacao — US-DFIB-010"
  - "Avaliações e registros só de inclusão (dfib_avaliacoes, dfib_registros) e relatório de discordâncias por versão — US-DFIB-013"
  - "MedicoController"
  - "DfibAssinatura + assinatura só de inclusão (dfib_assinaturas) — o médico que registrou assina; só depois o resultado vai ao prontuário pelo contrato do núcleo App\\Contracts\\Prontuario\\RecebeAvaliacaoAssinada; ao paciente, nunca — US-DFIB-012"
  - "DfibAvaliacaoParaLaudo — avaliação assinada mais recente do contato (critério, data, escores, origem) oferecida ao laudo biopsicossocial pelo contrato do núcleo App\\Contracts\\Prontuario\\ForneceAvaliacaoAssinada; sem matriz IFBr-M nem conclusão — US-DFIB-017"
  - "FichaTecnicaController"
  - "DfibFichaTecnica — ficha técnica em PDF para o comitê de IA da clínica (CFM 2.454), só para o administrador da empresa, rota dfib.ficha_tecnica — US-DFIB-016"
  - "DfibMedico + VerificaCrm (driver manual CrmDeclaradoManual) — rotas de uso só para médico com CRM ativo declarado na empresa; declarações e encerramentos sem uso só de inclusão (dfib_crm_declaracoes, dfib_encerramentos) — US-DFIB-005"
not_contains:
  - "Questionários do paciente e prontuário → Modules/Fisio (lá só o registro das respostas; o cálculo ACR 2016 mora só no núcleo deste módulo desde a US-DFIB-014)"
  - "Gravar no prontuário de outro módulo → quem implementar o contrato App\\Contracts\\Prontuario\\RecebeAvaliacaoAssinada (nenhum hoje); este módulo não importa o Fisio nem é importado por ele"
  - "Laudo biopsicossocial (matriz IFBr-M, conclusão da equipe, PDF) → Modules/Fisio; este módulo só oferece a avaliação assinada pelo contrato App\\Contracts\\Prontuario\\ForneceAvaliacaoAssinada, sem importar o Fisio (US-DFIB-017)"
  - "Qualquer saída ao paciente (portal, mensagem, PDF) com o resultado do critério → proibida (ADR 0458 D6)"
owner: wagner
status: em construção
url_prefixes:
  - /diagnostico-fibro (instalação 1-clique, rota dfib.inicio e ficha técnica dfib.ficha_tecnica)
---

# Modules/DiagnosticoFibro

## Por que existe

A [ADR 0458](../../decisions/0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado.md) separou o
apoio ao diagnóstico de fibromialgia num módulo próprio, para que só ele seja o dispositivo médico.

## Fronteira

O módulo é dono do modo por empresa e, nas próximas US, do núcleo de cálculo, da confirmação item a item e
do registro auditável. Questionário e prontuário ficam no `Modules/Fisio`.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md) · [sistema de qualidade](qms/)
- [ADR 0458](../../decisions/0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado.md) · [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
