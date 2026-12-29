---
authority: generated
---

<!-- GERADO por scripts/governance/requisitos-status.mjs — NÃO editar à mão.
     Status é DERIVADO da cadeia US→CU→UC→teste. Editar aqui não muda nada:
     mude o SPEC/SDD/casos/teste e re-rode. (ADR 0256: derivado sobrevive.) -->

# Requisitos — Associacoes · status derivado

> **Cadeia medida:** `US (SPEC) → CU (SDD §6) → UC (casos.md) → teste → veredito`.
> O veredito final (✅/❌) vem da **lane de CI**, nunca deste gerador — status aqui
> nunca afirma verde sem execução (G-7 · [ADR 0264](../../decisions/0264-governanca-executavel-trio-dominio-e2e.md)).

## Placar da cadeia

| Elo | Quantidade |
|---|---:|
| US no SPEC | 54 |
| CU no SDD | 0 |
| Telas (.tsx) | 28 |
| Telas com `casos.md` | 28 |
| UC declarados | 297 |
| UC com teste que os cita | 296 |

## Onde a cadeia QUEBRA — esta é a fila de crescimento

| Lacuna | O que falta escrever |
|---|---|
| `US-ASSOC-004` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Painel da associação — **P1** |
| `US-ASSOC-016` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Associação como empresa própria: dossiê só dela — **P1** |
| `US-ASSOC-017` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Entrada com a marca VivaFibro — **P1** |
| `US-ASSOC-018` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Cobrança dos planos VivaFibro — **P1** |
| `US-ASSOC-019` **entregue sem contrato** (`status: review`) | UC que prove o que foi entregue — Portal do associado: carteirinha e laudo em 6 etapas — **P2* |
| `US-ASSOC-023` **entregue sem contrato** (`status: doing`) | UC que prove o que foi entregue — Dossiê de cada profissão: o paciente visto pela equipe clíni |
| `US-ASSOC-033` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Vender sozinho: cadastro, cobrança, contratos e segurança (P |
| `US-ASSOC-040` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Meus exercícios do fisioterapeuta — **P1** |
| `US-ASSOC-041` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Documentos pela foto e Meus remédios — **P1** |
| `US-ASSOC-042` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Resultado do exame digitado pela pessoa — **P2** |
| `US-ASSOC-043` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Relatório para a consulta, linha do tempo e meu histórico —  |
| `US-ASSOC-050` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Colar a tabela de preços do parceiro de uma vez — **P1** |
| `US-ASSOC-051` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Descontos agrupados por parceiro — **P2** |
| `US-ASSOC-060` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Gestão da associação: quadro social, votação, contas, doaçõe |
| `US-ASSOC-061` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Alimentos doados e cestas — **P1** |
| `US-ASSOC-062` **entregue sem contrato** (`status: done`) | UC que prove o que foi entregue — Empréstimo de bens a associado — **P1** |

### Backlog — NÃO é lacuna

> US ainda não entregue (`todo`/`backlog`) **não deve** ganhar UC agora: caso sem código vira
> **UC órfão**, que o `casos-gate` G-2 pune e que bloqueia o merge de quem for implementar
> ([proibicoes §5](../../proibicoes.md) 2026-07-16 — UC não é canal de pedido). O contrato
> nasce **junto** com a implementação, não antes.

| US | status | Título |
|---|---|---|
| US-ASSOC-001 | `desconhecido` | Camada de dados da rede — **P0** |
| US-ASSOC-020 | `planned` | Dossiê do paciente na associação: tela, duas camadas e dados que já existem — ** |
| US-ASSOC-021 | `cancelled` | Atendimentos no dossiê — **P1** |
| US-ASSOC-022 | `cancelled` | Aposentadoria no dossiê pela LC 142/2013 — **P2** |

## UC por status

| UC | Tela | Status |
|---|---|---|
| UC-AADES-03 | ParaOAssociado | 📝 sem_teste |
| UC-ACAD-01 | Public/Cadastro | 🧪 aguarda veredito da lane |
| UC-ACAD-02 | Public/Cadastro | 🧪 aguarda veredito da lane |
| UC-ACAD-03 | Public/Cadastro | 🧪 aguarda veredito da lane |
| UC-ACAD-04 | Public/Cadastro | 🧪 aguarda veredito da lane |
| UC-ACAD-05 | Public/Cadastro | 🧪 aguarda veredito da lane |
| UC-ACAD-06 | Public/Cadastro | 🧪 aguarda veredito da lane |
| UC-ACQ-01 | CadastroPeloLink | 🧪 aguarda veredito da lane |
| UC-ACQ-02 | CadastroPeloLink | 🧪 aguarda veredito da lane |
| UC-ACQ-03 | CadastroPeloLink | 🧪 aguarda veredito da lane |
| UC-AMAPOS-01 | Public/MinhaAposentadoria | 🧪 aguarda veredito da lane |
| UC-AMAPOS-02 | Public/MinhaAposentadoria | 🧪 aguarda veredito da lane |
| UC-AMAPOS-03 | Public/MinhaAposentadoria | 🧪 aguarda veredito da lane |
| UC-AMAPOS-04 | Public/MinhaAposentadoria | 🧪 aguarda veredito da lane |
| UC-AMAPOS-05 | Public/MinhaAposentadoria | 🧪 aguarda veredito da lane |
| UC-AMAPOS-06 | Public/MinhaAposentadoria | 🧪 aguarda veredito da lane |
| UC-AMB-01 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-02 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-03 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-04 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-05 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-06 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-07 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-08 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-09 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-10 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-11 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-12 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-13 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-14 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-15 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-16 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-17 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-18 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-19 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-20 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-21 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-22 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-23 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-24 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-25 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-26 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-27 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-28 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-29 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-30 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-31 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-32 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-40 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-41 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-42 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-43 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-44 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-45 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-46 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-47 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-48 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-50 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-60 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-61 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-62 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-63 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-64 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-65 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-66 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-67 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-68 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-69 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-70 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-71 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-75 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-76 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-77 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-AMB-78 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-AMDOC-01 | Public/MeusDocumentos | 🧪 aguarda veredito da lane |
| UC-AMDOC-02 | Public/MeusDocumentos | 🧪 aguarda veredito da lane |
| UC-AMDOC-03 | Public/MeusDocumentos | 🧪 aguarda veredito da lane |
| UC-AMEXT-01 | Public/DaAssociacao | 🧪 aguarda veredito da lane |
| UC-AMEXT-02 | Public/DaAssociacao | 🧪 aguarda veredito da lane |
| UC-AMEXT-03 | Public/DaAssociacao | 🧪 aguarda veredito da lane |
| UC-AMEXT-04 | Public/DaAssociacao | 🧪 aguarda veredito da lane |
| UC-AMPROF-01 | Public/MeusProfissionais | 🧪 aguarda veredito da lane |
| UC-AMPROF-02 | Public/MeusProfissionais | 🧪 aguarda veredito da lane |
| UC-AMPROF-03 | Public/MeusProfissionais | 🧪 aguarda veredito da lane |
| UC-AMPROF-04 | Public/MeusProfissionais | 🧪 aguarda veredito da lane |
| UC-AMPROF-05 | Public/MeusProfissionais | 🧪 aguarda veredito da lane |
| UC-AMPROF-06 | Public/MeusProfissionais | 🧪 aguarda veredito da lane |
| UC-AMPROF-07 | Public/MeusProfissionais | 🧪 aguarda veredito da lane |
| UC-ASSJOR-01 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOC-00 | Index | 🧪 aguarda veredito da lane |
| UC-ASSOC-01 | Index | 🧪 aguarda veredito da lane |
| UC-ASSOC-02 | Index | 🧪 aguarda veredito da lane |
| UC-ASSOC-03 | Index | 🧪 aguarda veredito da lane |
| UC-ASSOC-04 | Index | 🧪 aguarda veredito da lane |
| UC-ASSOC-05 | Index | 🧪 aguarda veredito da lane |
| UC-ASSOC-06 | Index | 🧪 aguarda veredito da lane |
| UC-ASSOC-07 | Index | 🧪 aguarda veredito da lane |
| UC-ASSOC-08 | Index | 🧪 aguarda veredito da lane |
| UC-ASSOC-09 | Index | 🧪 aguarda veredito da lane |
| UC-ASSOCA-00 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-01 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-02 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-03 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-04 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-05 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-06 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-07 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-08 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-09 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-10 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCA-11 | Atividades | 🧪 aguarda veredito da lane |
| UC-ASSOCD-00 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-01 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-02 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-03 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-04 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-05 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-06 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-07 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-08 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-09 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-10 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-11 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-12 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCD-13 | Documentos | 🧪 aguarda veredito da lane |
| UC-ASSOCE-00 | Empresas | 🧪 aguarda veredito da lane |
| UC-ASSOCE-01 | Empresas | 🧪 aguarda veredito da lane |
| UC-ASSOCE-02 | Empresas | 🧪 aguarda veredito da lane |
| UC-ASSOCE-03 | Empresas | 🧪 aguarda veredito da lane |
| UC-ASSOCE-04 | Empresas | 🧪 aguarda veredito da lane |
| UC-ASSOCE-05 | Empresas | 🧪 aguarda veredito da lane |
| UC-ASSOCE-06 | Empresas | 🧪 aguarda veredito da lane |
| UC-ASSOCE-07 | Empresas | 🧪 aguarda veredito da lane |
| UC-ASSOCE-08 | Empresas | 🧪 aguarda veredito da lane |
| UC-ASSOCG-00 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-01 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-02 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-03 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-04 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-05 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-06 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-07 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-08 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-09 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-10 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-11 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-12 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-13 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCG-14 | Assembleias | 🧪 aguarda veredito da lane |
| UC-ASSOCI-00 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-01 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-02 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-03 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-04 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-05 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-06 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-07 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-08 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-09 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-10 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-11 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-12 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-13 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-14 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-15 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-16 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-17 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-18 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-19 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-20 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-21 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-22 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCI-23 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCL-00 | Lembretes | 🧪 aguarda veredito da lane |
| UC-ASSOCL-01 | Lembretes | 🧪 aguarda veredito da lane |
| UC-ASSOCL-02 | Lembretes | 🧪 aguarda veredito da lane |
| UC-ASSOCL-03 | Lembretes | 🧪 aguarda veredito da lane |
| UC-ASSOCM-00 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCM-01 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCM-02 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCM-03 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCM-04 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCM-05 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCM-06 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCM-07 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCM-08 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCM-09 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCM-10 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCP-01 | Processos | 🧪 aguarda veredito da lane |
| UC-ASSOCP-02 | Processos | 🧪 aguarda veredito da lane |
| UC-ASSOCP-03 | Processos | 🧪 aguarda veredito da lane |
| UC-ASSOCR-00 | Relatorios | 🧪 aguarda veredito da lane |
| UC-ASSOCR-01 | Relatorios | 🧪 aguarda veredito da lane |
| UC-ASSOCR-02 | Relatorios | 🧪 aguarda veredito da lane |
| UC-ASSOCR-03 | Relatorios | 🧪 aguarda veredito da lane |
| UC-ASSOCR-04 | Relatorios | 🧪 aguarda veredito da lane |
| UC-ASSOCR-05 | Relatorios | 🧪 aguarda veredito da lane |
| UC-ASSOCR-20 | Relatorios | 🧪 aguarda veredito da lane |
| UC-ASSOCR-21 | Relatorios | 🧪 aguarda veredito da lane |
| UC-ASSOCV-06 | Mensalidades | 🧪 aguarda veredito da lane |
| UC-ASSOCV-16 | Associadas | 🧪 aguarda veredito da lane |
| UC-ASSOCX-00 | Dossie | 🧪 aguarda veredito da lane |
| UC-ASSOCX-01 | Dossie | 🧪 aguarda veredito da lane |
| UC-ASSOCX-02 | Dossie | 🧪 aguarda veredito da lane |
| UC-ASSOCX-03 | Dossie | 🧪 aguarda veredito da lane |
| UC-ASSOCX-04 | Dossie | 🧪 aguarda veredito da lane |
| UC-CONTOP-01 | ContratoOperador | 🧪 aguarda veredito da lane |
| UC-CONTOP-02 | ContratoOperador | 🧪 aguarda veredito da lane |
| UC-CONTOP-03 | ContratoOperador | 🧪 aguarda veredito da lane |
| UC-DOSSIE-01 | Dossie | 🧪 aguarda veredito da lane |
| UC-DOSSIE-02 | Dossie | 🧪 aguarda veredito da lane |
| UC-ENT-00 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-01 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-02 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-03 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-04 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-05 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-06 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-07 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-08 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-09 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-10 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-11 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-12 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENT-13 | Entidade | 🧪 aguarda veredito da lane |
| UC-ENTDOS-00 | EntidadeDossie | 🧪 aguarda veredito da lane |
| UC-ENTDOS-01 | EntidadeDossie | 🧪 aguarda veredito da lane |
| UC-ENTDOS-02 | EntidadeDossie | 🧪 aguarda veredito da lane |
| UC-ENTDOS-03 | EntidadeDossie | 🧪 aguarda veredito da lane |
| UC-ENTDOS-04 | EntidadeDossie | 🧪 aguarda veredito da lane |
| UC-ENTDOS-05 | EntidadeDossie | 🧪 aguarda veredito da lane |
| UC-ENTDOS-06 | EntidadeDossie | 🧪 aguarda veredito da lane |
| UC-ENTDOS-07 | EntidadeDossie | 🧪 aguarda veredito da lane |
| UC-FPP-01 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-FPP-22 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-FPP-63 | Public/Membro | 🧪 aguarda veredito da lane |
| UC-IMPORT-01 | Importar | 🧪 aguarda veredito da lane |
| UC-IMPORT-02 | Importar | 🧪 aguarda veredito da lane |
| UC-INICIO-01 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-02 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-03 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-04 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-05 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-06 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-07 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-08 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-09 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-10 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-11 | Inicio | 🧪 aguarda veredito da lane |
| UC-INICIO-30 | Inicio | 🧪 aguarda veredito da lane |
| UC-LEIS-01 | Leis | 🧪 aguarda veredito da lane |
| UC-LEIS-02 | Leis | 🧪 aguarda veredito da lane |
| UC-LEIS-03 | Leis | 🧪 aguarda veredito da lane |
| UC-MAPA-01 | Mapa | 🧪 aguarda veredito da lane |
| UC-MAPA-02 | Mapa | 🧪 aguarda veredito da lane |
| UC-MAPA-03 | Mapa | 🧪 aguarda veredito da lane |
| UC-MAPA-04 | Mapa | 🧪 aguarda veredito da lane |
| UC-MAPA-05 | Mapa | 🧪 aguarda veredito da lane |
| UC-MAPA-06 | Mapa | 🧪 aguarda veredito da lane |
| UC-PAC-01 | Paciente | 🧪 aguarda veredito da lane |
| UC-PAC-02 | Paciente | 🧪 aguarda veredito da lane |
| UC-PAC-03 | Paciente | 🧪 aguarda veredito da lane |
| UC-PAC-04 | Paciente | 🧪 aguarda veredito da lane |
| UC-PAC-05 | Paciente | 🧪 aguarda veredito da lane |
| UC-PAC-06 | Paciente | 🧪 aguarda veredito da lane |
| UC-PAC-08 | Paciente | 🧪 aguarda veredito da lane |
| UC-PACDOC-01 | Paciente | 🧪 aguarda veredito da lane |
| UC-PACDOC-02 | Paciente | 🧪 aguarda veredito da lane |
| UC-PACDOC-03 | Paciente | 🧪 aguarda veredito da lane |
| UC-PACLD-01 | Paciente | 🧪 aguarda veredito da lane |
| UC-PACMEN-01 | Paciente | 🧪 aguarda veredito da lane |
| UC-PACPR-01 | Paciente | 🧪 aguarda veredito da lane |
| UC-PAINEL-00 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-01 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-02 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-03 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-04 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-05 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-06 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-07 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-08 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-09 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-10 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-11 | Painel | 🧪 aguarda veredito da lane |
| UC-PAINEL-12 | Painel | 🧪 aguarda veredito da lane |
| UC-PARAAS-01 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-02 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-03 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-04 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-05 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-06 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-07 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-08 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-09 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-10 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-11 | ParaOAssociado | 🧪 aguarda veredito da lane |
| UC-PARAAS-12 | ParaOAssociado | 🧪 aguarda veredito da lane |

---

**Como este arquivo cresce:** cada linha da tabela "onde a cadeia quebra" é o **próximo
requisito a escrever**. Fechou? Re-rode e ela some. Descobriu que NÃO se deve fazer?
Então não é lacuna — é **Non-Goal no charter** (só [W] preenche) ou entrada no **§5 de
`proibicoes.md`** se for padrão a nunca repetir. As duas saídas são legítimas; deixar
a lacuna aberta sem decisão é a única que não é.
