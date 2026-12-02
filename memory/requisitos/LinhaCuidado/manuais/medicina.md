---
id: manual-linhacuidado-medicina
module: LinhaCuidado
type: manual
status: ativo
updated_at: "2026-12-02"
owner: W
related_adrs:
  - 0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
pii: false
---

# Manual — Medicina (médico)

> Para quem atende pela associação na linha de cuidado da fibromialgia, no modelo **certo × errado** lado a lado.
> Conselho: **CRM**. Norma: Res. CFM 1.821/2007 (prontuário eletrônico com ICP-Brasil) e Res. CFM 1.638/2002. Decisão do sistema: [ADR 0472](../../../decisions/0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp.md). Exemplos fictícios, nenhum dado real.

## No prontuário médico

| Situação | ✅ Certo | ❌ Errado |
|---|---|---|
| Consulta | SOAP com CID-10 no formato certo (ex.: M79.7); corrigir é adendo, o original fica. | Apagar ou reescrever a consulta anterior. |
| Nota de psiquiatria | Marco "psiquiatria": só médico lê — nem o Admin da associação nem o suporte da plataforma. | Escrever o conteúdo psiquiátrico no plano de cuidado ou no mural da equipe. |
| Escore (FIQR, PHQ-9) | Registro como escore calculado; o diagnóstico é meu, no texto da consulta. | Copiar o escore como se fosse o diagnóstico. |
## Antes do primeiro atendimento

| Situação | ✅ Certo | ❌ Errado |
|---|---|---|
| Atendo em duas associações | Entro com o meu login de sempre e escolho a associação no seletor de empresa (topo da barra lateral). | Pedir à segunda associação login e senha novos, ou usar o login de um colega de lá. |
| Meu registro no conselho | A associação cadastra número e UF e confere na consulta pública do conselho; na tela Profissionais aparece "Escreve no prontuário: Sim". | Escrever antes da conferência, ou marcar o meu próprio registro como conferido (o sistema recusa). |
| Registro suspenso ou conferência vencida (12 meses) | Leio o que a minha permissão deixa e peço nova conferência à associação. | Pedir a um colega que escreva por mim no prontuário dele. |
| Saí de uma associação | A associação remove o meu acesso; ela some do meu seletor no clique seguinte. | Manter a aba aberta esperando que "ainda funcione". |

## Assinatura ICP-Brasil

| Situação | ✅ Certo | ❌ Errado |
|---|---|---|
| Dispensar o papel | Assino o que escrevi com o meu certificado ICP-Brasil (A1 ou token A3): baixo o documento, assino no meu assinador, envio o .p7s. | Imprimir e assinar à caneta e guardar só o papel; ou deixar sem assinatura. |
| O documento mudou depois de assinado | O sistema mostra "assinatura invalidada"; assino a nova versão. A antiga fica na trilha. | Reenviar a assinatura antiga — ela não confere com o texto novo. |
| Certificado | Só o meu, para o que eu escrevi. | O certificado da clínica ou de um colega. |

## Entre associações

| Situação | ✅ Certo | ❌ Errado |
|---|---|---|
| Paciente de outra associação | Troco de associação no seletor; cada uma vê só os seus pacientes. | Pedir à outra associação o prontuário por WhatsApp ou e-mail. |