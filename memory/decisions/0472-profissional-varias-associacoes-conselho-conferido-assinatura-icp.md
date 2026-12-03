---
slug: 0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp
number: 472
title: "Profissionais da linha de cuidado: um login em várias associações, registro do conselho conferido e assinatura ICP-Brasil"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: null
quarter: 2026-Q4
tags: [linha-de-cuidado, profissionais, multi-tenant, conselho, icp-brasil, assinatura, lgpd, vivafibro]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0093-multi-tenant-isolation-tier-0
  - 0305-modo-suporte-superadmin
pii: false
review_triggers:
  - "um conselho publicar API de consulta estável (trocar o driver manual por um automático)"
  - "contrato com um PSC de certificado em nuvem (trocar o driver `nuvem`)"
  - "profissional pedir para ver as associações lado a lado, sem trocar de empresa"
  - "a ANPD ou um conselho exigirem consentimento do profissional antes do convite"
---

# ADR 0472 · Profissionais: um login, várias associações; conselho conferido; assinatura ICP-Brasil

> **Status `aceito`.** Decisão de [W] em 2026-12-02 no plano VivaFibro (aba "Comercialização", PR C3
> "Profissionais", lista fechada C3-01..C3-07). O merge é o ato. Detalha para o código o trade-off
> que a ADR 0464 deixou aberto ("o seletor de empresa fica para depois").

## Contexto

Cada associação é uma empresa (ADR 0464 D1). O profissional que atende em mais de uma precisava de um
login em cada empresa. O core só tinha o desenho do seletor (CompanyPicker da barra lateral, com um
`alert` de "em breve") e o "Acessar como" do Modo Suporte, que é do superadmin (ADR 0305) e não serve ao
profissional. Os módulos de profissão aceitavam qualquer número de registro digitado no papel da equipe
como prova de habilitação, e a assinatura ICP-Brasil existia só no Serviço Social (laudo conjunto) e
no PDF do Fisio, cada uma com o seu código.

## Decisão

1. **D1 — Um login, várias associações, sem afrouxar o Tier 0.** A sessão continua com UMA empresa
   ativa e um usuário DAQUELA empresa. A associação convida o profissional pelo login dele
   (`lc_vinculos_profissionais`); o convite cria, nela, um usuário novo para o profissional (sem senha
   conhecida por ninguém). Trocar de associação (`POST /profissional/empresas/{id}/entrar`, chamado
   pelo CompanyPicker que já existia) é entrar com esse usuário, regenerando a sessão; o
   `SetSessionData` remonta empresa, moeda e ano a partir dele. A empresa ativa decide tudo o que o
   profissional vê — nenhuma consulta muda, o `HasBusinessScope` faz o resto.
2. **D2 — O convite nunca entrega conta que já existia.** Por isso o usuário nasce com o vínculo: o
   vínculo não pode ser usado por um Admin para "assumir" a conta de uma psicóloga e ler a nota
   privada dela. Convidar um login da própria empresa é recusado. A 1ª entrada do profissional pelo
   seletor é o aceite do convite (`aceito_em`).
3. **D3 — Vínculo removido corta na hora.** O middleware `VinculoDoProfissionalVigente` (grupo `web`)
   confere em todo request de uma sessão que entrou pelo seletor se o vínculo ainda vale e se o
   usuário de destino continua ativo. Se não, a sessão volta para o login de origem antes de qualquer
   rota rodar (redireciona; JSON → 403).
4. **D4 — Registro do conselho conferido, num serviço só.** `ConferenciaDoConselho` (LinhaCuidado)
   guarda, por usuário e empresa, o registro (CRM, CRP, CRN, CREFITO, CREF, CRESS), a UF, a situação e a
   data, a fonte e quem conferiu (`lc_registros_conselho`). Os 7 módulos de profissão perguntam a ele
   antes de escrever (`podeEscreverNaProfissao`) — Medicina, Psicologia, Nutricao, ServicoSocial,
   EducacaoFisica (no pilates, o CREFITO do fisioterapeuta), TerapiaOcupacional e Fisio (o prontuário; laudo BPS,
   programas e medicamentos do Fisio no próximo lote). Pendente, suspenso, cancelado, não encontrado ou
   conferência vencida (365 dias): lê o que a permissão deixa e não escreve.
5. **D5 — Consulta do conselho atrás de contrato.** `ConsultaDoConselho` com driver por config. O
   padrão é `manual`: nenhum conselho tem API pública estável e o sistema não raspa site; uma pessoa
   com `linhacuidado.profissionais` confere na consulta pública e grava a situação com a fonte (URL),
   e ninguém confere o próprio registro (nem pelo usuário que tem em outra associação). O convite é só pelo
   usuário (login, único), e só para login ativo. O driver `teste` existe só fora de produção.
6. **D6 — Vale onde há linha de cuidado.** A exigência vale na empresa com o pacote
   `linhacuidado_module` e com `LC_CONSELHO_EXIGE_CONFERENCIA` ligado (padrão). Clínica de fisioterapia
   sem a linha de cuidado segue com o CREFITO do perfil (US-FISIO-005).
7. **D7 — Assinatura ICP-Brasil por um serviço só.** `AssinaturaDeDocumento` assina o prontuário e o
   laudo conjunto (Res. CFM 1.821/2007): o módulo dono monta o documento exato e decide o alcance
   (`DocumentoAssinavel`, registrado em `AlvosAssinaveis`: `nutricao-registro`, `medicina-registro`,
   `servicosocial-laudo`); o fornecedor credenciado vem do contrato `AssinadorIcpBrasil` (`a1a3`: o
   .p7s do assinador do profissional, conferido byte a byte — a conferência que nasceu no Serviço
   Social e agora é de todos; `nuvem`: recusa até haver contrato com um PSC; `teste`: fora de produção).
   `lc_assinaturas` guarda o hash, a versão, o CMS do fornecedor e os dados do certificado — nunca o texto clínico. O laudo conjunto só recebe a assinatura final depois de concluído, por um membro da equipe (as assinaturas por profissão seguem nas seções e na conclusão). O `a1a3` exige a cadeia da AC Raiz configurada (`LC_ICP_CADEIA`; `LC_ICP_EXIGE_CADEIA` só se desliga fora de produção) e grava `cadeia_verificada`: sem ela, um autoassinado com O=ICP-Brasil passaria. Conferir o CPF do titular contra o profissional fica para quando o cadastro do profissional tiver CPF. Cada `DocumentoAssinavel` confere o pacote e a permissão do módulo dono. Documento alterado depois → a assinatura é marcada
   invalidada e só uma nova versão assinada vale; a anterior fica na trilha e nada se apaga.
8. **D8 — Sigilo intacto.** A nota privada de psicologia (Res. CFP 001/2009) e a de psiquiatria
   continuam ilegíveis para Admin e superadmin; o seletor, o convite e a assinatura não abrem porta
   nova (C3-06).

## Trade-off aceito

- Duas contas por profissional por baixo (uma por associação), uma só para ele. Prontuário, papel e
  log ficam na empresa certa sem mudar consulta nenhuma. Ver as associações lado a lado não existe.
- A conferência do conselho é humana até haver API. É lenta, mas é rastreável (data, fonte, quem).
- O Admin da associação ainda pode, pela gestão de usuários do UltimatePOS, trocar a senha de
  qualquer usuário da empresa. Isso é anterior a esta ADR e vale para qualquer conta; o vínculo não
  amplia esse poder.

## Alternativas recusadas

- **Usuário único com papéis em várias empresas.** O Spatie do UltimatePOS soma os papéis do usuário
  sem olhar a empresa da sessão: um papel da associação A valeria na B. Recusada.
- **Raspar o site dos conselhos.** Frágil, sem garantia jurídica e proibido nos testes. Recusada.
- **Uma assinatura por módulo.** Repetiria a conferência do CMS em cada lugar. Recusada.

## Consequências

- Testes C3-01..C3-07 em `Modules/LinhaCuidado/Tests/Feature/` (lista no PR).
- Os testes antigos dos módulos rodam com `LC_CONSELHO_EXIGE_CONFERENCIA=false` (phpunit.xml); os
  testes do C3 ligam a chave e provam a regra. Produção nasce com a regra ligada.
- Manuais por profissão no modelo certo × errado: `memory/requisitos/LinhaCuidado/manuais/`.