---
slug: 0474-clinica-do-profissional-indicada-pelo-paciente
number: 474
title: "Clínica do profissional indicada pelo paciente: clínica é empresa, convite do paciente, compartilhamento autorizado por profissional e níveis de acesso"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: Clinica
quarter: 2026-Q4
tags: [clinica, nucleopaciente, associacoes, lgpd, multi-tenant, fhir, vivafibro, comercializacao]
supersedes: []
supersedes_partially: []
amends:
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
superseded_by: []
related:
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0466-paciente-comum-no-nucleopaciente-emenda-0461
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
pii: false
review_triggers:
  - "sair o preço do plano de gestão do piloto (o \"em breve\" vira plano pago, com a cobrança da ADR 0471)"
  - "um profissional que já tem conta (C3) aceitar convite de paciente e precisar juntar as contas"
  - "a ANPD, o CFM ou a consultoria LGPD pedirem que a leitura compartilhada vire cópia aceita (ADR 0459 D3)"
---

# ADR 0474 · Clínica do profissional, indicada pelo paciente

> **Status `proposto`.** Decisão de [W] em 2026-12-02 (21h39 e 21h40, aba "Comercialização" do plano,
> seção C4): vender também para cada profissional usar na própria clínica; o paciente indica; grátis até
> o profissional poder pagar; cada pessoa da clínica com nível de acesso. O merge do PR C4 é o ato.

## Contexto

A associação (C1) e o associado (C2) já estão no plano; o profissional entra pela associação (C3, um
login em várias empresas, conselho conferido). Falta o profissional que atende o paciente **fora** da
associação, no consultório dele. O prontuário é do profissional e da clínica (guarda de 20 anos, CFM),
então não pode morar na empresa da associação; e o paciente precisa decidir o que cada profissional vê.

## Decisão

1. **D1 — A clínica é uma empresa (business).** Nasce pelo mesmo caminho da empresa da associação:
   `App\Services\VivaFibro\NovaEmpresa`, extraído de `EmpresaDaAssociacao` (ADR 0464), que continua sendo
   o único caminho da associação e agora usa o serviço comum. O pacote é o do **plano Grátis** (pacote
   ativo de preço zero com `clinica_module`). Tier 0 intacto: tudo da clínica tem `business_id`.
2. **D2 — Convite do paciente.** No portal do associado (link + PIN, C2), "Meus profissionais" gera um
   link **único** (48 caracteres por CSPRNG), de **uso único** e com **validade** (7 dias), por WhatsApp
   (contrato novo `EnviaConviteWhatsapp`, implementado no Modules/Whatsapp, para um número que não vira
   contato) ou e-mail. No banco, só o sha256 do token e o contato mascarado.
3. **D3 — Compartilhamento autorizado, profissional por profissional.** `np_compartilhamentos` mora na
   empresa do paciente, com destino fixo (clínica + usuário do profissional) e 4 permissões: ver
   documentos, ver etapas do laudo, ver evolução da equipe, escrever no plano. O paciente muda e revoga na
   hora; revogado não volta (trigger). Porta única: `Modules\NucleoPaciente\Support\Compartilhamentos`.
4. **D4 — Leitura na hora, sem copiar banco (emenda à ADR 0459 D3).** A 0459 manda cópia aceita; aqui o
   paciente quer **tirar o acesso na hora**, e uma cópia não se desfaz. Para este caso, a clínica **lê**
   da empresa do paciente, por um ponto só (`LeituraCompartilhada`), que relê a autorização a cada
   leitura, pede o dado ao dono pelo contrato `FonteDoPaciente` (Associacoes entrega etapas e documentos
   em FHIR R4: `Task` e `DocumentReference` sem binário) e grava `leitura_compartilhada` nas duas pontas.
   Nenhuma tabela da associação é copiada. A transferência por cópia da 0459 continua valendo para levar o
   histórico de vez.
5. **D5 — Escrever no plano é o fato, não o texto.** Com `escrever_plano`, o atendimento válido vira
   `np_contribuicoes` na empresa do paciente: data, profissão e "Primeiro atendimento"/"Atendimento".
   A evolução clínica nunca sai da clínica. A associação vê só isso, e só o que o paciente liberou.
   Revogar não apaga o que a clínica escreveu no prontuário dela (guarda legal).
6. **D6 — Níveis da clínica = papéis do Spatie.** `clinica.<nivel>#<empresa>`: Responsável técnico (tudo,
   inclusive equipe e plano), Profissional (atende e escreve na própria profissão), Supervisionado
   (escreve, mas o registro fica pendente até o aceite do supervisor), Recepção (pacientes, agenda e
   financeiro — nunca dado clínico, também por URL), Leitura (consulta sem escrever). A matriz nível ×
   ação mora em `clinica.niveis` e é testada como dado.
7. **D7 — Conselho e nota privada.** Escrever exige o registro do conselho conferido pelo serviço único do
   C3 (`ConferenciaDoConselho`, ADR 0472); sem o C3, ninguém escreve (falha fechada). A nota privada
   (psicologia, psiquiatria) só sai para o autor, em qualquer nível. Evolução e nota cifradas em repouso.
8. **D8 — Comercial.** "Sou profissional" no vivafibro.com.br e o link do convite criam a clínica no
   **Grátis, sem prazo** (prontuário e tudo o que é clínico). O plano de gestão (agenda, lembretes por
   WhatsApp, financeiro, NFS-e) aparece **"em breve"**, com lista de interesse, **sem preço e sem
   cobrança** até o preço sair do piloto. A equipe com níveis fica no Grátis enquanto não houver como pagar.
9. **D9 — Painel da plataforma.** Convites, aceites e clínicas ativas, só em número, para o administrador
   do sistema. Nenhum nome de paciente, de profissional ou de clínica, e nenhum dado clínico.

## Consequências

- Dois caminhos entre empresas no NucleoPaciente: cópia aceita (0459) e leitura autorizada (esta). Os
  dois só passam por serviços do núcleo, com auditoria nas duas pontas e `// SUPERADMIN:` comentado.
- O paciente da clínica é o `contact` da clínica (ADR 0466: pessoa = contact); quando o N2 criar
  `np_pacientes`, a clínica passa a usá-lo.
- Dependências: C2 (portal) e C3 (conselho conferido) — o teste do conselho real se pula até o C3 entrar.

## Fora

- Preço e cobrança do plano de gestão (piloto). Exportar/importar prontuário (E1). Profissional com conta
  prévia juntando contas (review trigger).