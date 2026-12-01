---
id: requisitos-associacoes-briefing
module: Associacoes
status: em-construcao
status_nota: "ADR 0451 proposta em 2026-11-13; onda 2 = esqueleto + camada de dados (US-ASSOC-001), sem rota de negócio nem tela."
updated_at: "2026-12-01"
---

# BRIEFING — Associações

## O que é

Cadastro de uma rede de associações: as associações-membro e os documentos delas, as associadas
com consentimento LGPD por finalidade e a visão consolidada da rede. A primeira rede é a
Uniafibro-SC, em formação. A rede inteira é uma empresa no oimpresso.

## Estado

- **Decisão:** [ADR 0451](../../decisions/0451-associacoes-rede-uniafibro-area-de-membros.md), D1–D7.
- **Código:** `Modules/Associacoes` com instalação 1-clique, pacote `associacoes_module` (desligado
  por padrão) e as tabelas `assoc_*` (US-ASSOC-001). Tela `/associacoes/lista` com a lista, a ficha, os
  documentos e a pendência de ata da diretoria (US-ASSOC-002).
- **Próximas ondas:** associações e documentos (US-ASSOC-002) → associadas (003) → painel (004) →
  área no app (005). Ordem e escopo no [SPEC](SPEC.md).
- **Prontidão (2026-12-01, [W] "faça todos"):** a ficha guarda a data de fundação e 6 documentos novos
  da Lei 13.019/2014 (art. 34); o painel mostra, por associação, o que já pode pedir, o que falta e a
  partir de quando cumpre o tempo de CNPJ (art. 33, V, a). Catálogo único em
  `resources/uniafibro/oportunidades.php`, o mesmo da página pública uniafibro.com.br/oportunidades.

## O que depende de [W]

- Criar a empresa da Uniafibro-SC no superadmin (pode ser sem CNPJ enquanto o registro não sai) e
  ligar o pacote para ela.

## Regras que não mudam

- Tudo com `business_id` e escopo global (ADR 0093); nada cruza com a empresa da clínica (Fisio).
- Associada sem CPF e sem dado clínico; dado pessoal nunca em log, commit ou PR.
- Consentimento e documento não se apagam.
