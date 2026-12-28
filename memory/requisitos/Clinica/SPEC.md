---
id: requisitos-clinica-spec
module: Clinica
version: "0.2.0"
last_updated: "2026-12-24"
owners: [W]
status: rascunho
status_nota: "PR C4: US-CLIN-001 a 006 construídas; o conselho conferido usa o serviço do C3 (#11838, já no main)."
type: spec
scope: clínica do profissional indicada pelo paciente
pii: false
anchor_format: "v1"
us_count: 7
us_list:
  - US-CLIN-001
  - US-CLIN-002
  - US-CLIN-003
  - US-CLIN-004
  - US-CLIN-005
  - US-CLIN-006
  - US-CLIN-007
  - US-CLIN-010
related_adrs:
  - 0479-usabilidade-tres-publicos-espaco-clinica-busca-plataforma
  - 0474-clinica-do-profissional-indicada-pelo-paciente
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# Especificação funcional — Clínica do profissional

> **Decisão:** [ADR 0474](../../decisions/0474-clinica-do-profissional-indicada-pelo-paciente.md).
> **Lista fechada do PR C4:** C4-01..C4-13 (aba "Comercialização" do plano); cada teste cita o id no nome.
> **Testes:** Pest com a associação na 98 (ADR 0358) e cada clínica nascendo no teste pelo cadastro público.

## 1. User stories

### US-CLIN-001 · Clínica nasce no Grátis, pelo site ou pelo convite do paciente — **P0**

> owner: wagner · priority: p0 · status: done · type: story · ADR 0474 D1, D2, D7, D8 · C4-01, C4-02, C4-12

**Implementado em:** `Modules/Clinica/Http/Controllers/CadastroProfissionalController.php` · `Modules/Clinica/Services/CriarClinica.php` · `app/Services/VivaFibro/NovaEmpresa.php` · `Modules/Clinica/Resources/js/Pages/Clinica/Public/SouProfissional.tsx` · verificado@99cf2da (2026-12-03)

**Testado em:** `Modules/Clinica/Tests/Feature/ClinicaConviteContratoTest.php`

**DoD:** o link do convite abre enquanto vale e uma vez só; usado, vencido ou adulterado dá o mesmo aviso; a
empresa nasce por `NovaEmpresa` com o pacote de preço zero; a ficha da clínica guarda origem, plano `gratis`
e aceite; o dono é Responsável técnico; o registro do conselho vai ao C3; pelo convite, o paciente vira
contato da clínica e nasce o compartilhamento; e-mail ou usuário repetido e falta de aceite são recusados;
nenhum preço nem cobrança.

### US-CLIN-002 · Hoje da clínica — **P0**

> owner: wagner · priority: p0 · status: done · type: story · ADR 0474 D6 · C4-06, C4-09

**Implementado em:** `Modules/Clinica/Http/Controllers/ClinicaController.php` · `Modules/Clinica/Resources/js/Pages/Clinica/Hoje.tsx` · `Modules/Clinica/Http/Middleware/ClinicaLiberada.php` · verificado@99cf2da (2026-12-03)

**Testado em:** `Modules/Clinica/Tests/Feature/ClinicaNiveisContratoTest.php` · `Modules/Clinica/Tests/Feature/ClinicaCompartilhamentoContratoTest.php`

**DoD:** pacientes da própria clínica (indicados e atendidos), registros pendentes para quem supervisiona e o
plano; a Recepção vê só nomes; a clínica A nunca lista paciente da B.

### US-CLIN-003 · Ficha do paciente e prontuário da clínica — **P0**

> owner: wagner · priority: p0 · status: done · type: story · ADR 0474 D4, D5, D7 · C4-03, C4-04, C4-05, C4-08, C4-10, C4-11

**Implementado em:** `Modules/Clinica/Services/Atendimentos.php` · `Modules/Clinica/Entities/Atendimento.php` · `Modules/Clinica/Resources/js/Pages/Clinica/Paciente.tsx` · verificado@99cf2da (2026-12-03)

**Testado em:** `Modules/Clinica/Tests/Feature/ClinicaCompartilhamentoContratoTest.php` · `Modules/Clinica/Tests/Feature/ClinicaNiveisContratoTest.php` · `Modules/Clinica/Tests/Feature/ClinicaFluxoIndicacaoContratoTest.php`

**DoD:** só o que o paciente liberou para ESTE profissional aparece, lido na hora; revogado some na hora e o
que a clínica escreveu fica; escrever exige nível e conselho conferido; supervisionado fica pendente até o
aceite; nota privada só do autor; evolução e nota cifradas; atendimento válido com `escrever_plano` vai ao
plano só como fato.

### US-CLIN-004 · Equipe e níveis de acesso — **P0**

> owner: wagner · priority: p0 · status: done · type: story · ADR 0474 D6 · C4-09, C4-10

**Implementado em:** `Modules/Clinica/Http/Controllers/EquipeController.php` · `Modules/Clinica/Services/NiveisDaClinica.php` · `Modules/Clinica/Config/config.php` · `Modules/Clinica/Resources/js/Pages/Clinica/Equipe.tsx` · verificado@99cf2da (2026-12-03)

**Testado em:** `Modules/Clinica/Tests/Feature/ClinicaNiveisContratoTest.php`

**DoD:** 5 níveis como papéis do Spatie por clínica; a matriz nível × ação é dado e é testada pela rota; só o
Responsável técnico mexe na equipe; supervisor tem de ser da mesma clínica.

### US-CLIN-005 · Planos: Grátis e gestão "em breve" — **P1**

> owner: wagner · priority: p1 · status: done · type: story · ADR 0474 D8 · C4-07, C4-12

**Implementado em:** `Modules/Clinica/Http/Controllers/PlanosController.php` · `Modules/Clinica/Entities/Interesse.php` · `Modules/Clinica/Resources/js/Pages/Clinica/EmBreve.tsx` · verificado@99cf2da (2026-12-03)

**Testado em:** `Modules/Clinica/Tests/Feature/ClinicaComercialContratoTest.php`

**DoD:** agenda, lembretes, financeiro e NFS-e abrem a tela do que a clínica ganha, sem preço; "Quero saber
quando sair" grava uma linha por clínica; o prontuário continua livre.

### US-CLIN-006 · Painel de indicações da plataforma — **P1**

> owner: wagner · priority: p1 · status: done · type: story · ADR 0474 D9 · C4-13

**Implementado em:** `Modules/Clinica/Http/Controllers/PlataformaController.php` · `Modules/Clinica/Services/IndicacoesDaPlataforma.php` · `Modules/Clinica/Resources/js/Pages/Clinica/Plataforma/Indicacoes.tsx` · verificado@99cf2da (2026-12-03)

**Testado em:** `Modules/Clinica/Tests/Feature/ClinicaComercialContratoTest.php`

**DoD:** convites (enviados, aceitos, em aberto, vencidos), clínicas (total, ativas em 30 dias, por origem),
autorizações e interesse, por semana; só o administrador do sistema; nenhum nome nem dado clínico.

### US-CLIN-007 · Usabilidade da clínica: menu pelo nível, pacientes, agenda da recepção, rascunho e busca (PR U2) — **P0**

> owner: wagner · priority: p0 · status: done · type: story · ADR 0479 (proposta) · U2-01, U2-02, U2-04, U2-05, U2-06, U2-07, U2-08

**Implementado em:** `config/espacos.php` · `Modules/Clinica/Services/ClinicaAcesso.php` · `Modules/Clinica/Http/Controllers/PacientesController.php` · `Modules/Clinica/Http/Controllers/ConsultasController.php` · `Modules/Clinica/Services/AgendaDaClinica.php` · `Modules/Clinica/Services/RascunhosDeAtendimento.php` · `Modules/Clinica/Services/PacientesNaBusca.php` · `Modules/Clinica/Resources/js/Pages/Clinica/Pacientes.tsx` · `Modules/Clinica/Resources/js/Pages/Clinica/Consultas.tsx` · verificado@aa90e15 (2026-12-03)

**Testado em:** `Modules/Clinica/Tests/Feature/UsabilidadeU2ContratoTest.php` · `e2e/u2/usabilidade-u2.spec.ts`

**Meta:** cada pessoa da clínica abre no celular e acha em segundos o que é dela — sem ver o que não é.

**DoD:** a empresa da clínica é um espaço (menu pelo nível, até 6 itens: Hoje · Pacientes · Agenda · Equipe
(Financeiro só como "em breve" no Hoje, para quem tem clinica.financeiro); Vendas, Fiscal, Estoque e Produção
fora, também por URL); Pacientes com busca por nome, CPF ou
telefone; a recepção marca uma consulta em até 30 segundos (paciente novo só com nome e celular) e cancela com
Desfazer; o atendimento ficou pela metade volta (rascunho cifrado, só do autor) e aparece no Hoje; nenhuma
mensagem de erro com nome técnico de campo; toda tela vazia com próximo passo; letra ≥ 16 px e toque ≥ 44 px no
celular; axe sem violação séria nos dois temas. Casos: `Pacientes.casos.md` (UC-CLILIS-*), `Consultas.casos.md`
(UC-CLICON-*), `Hoje.casos.md` (UC-CLIHOJ-05..09), `Paciente.casos.md` (UC-CLIPAC-07..08).

### US-CLIN-010 · Gestão da clínica: agenda completa, cobrança, repasse, convênio, espera, material e privacidade — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-24 · type: story

**Implementado em:** `Modules/Clinica/Http/Controllers/GestaoController.php` · `Modules/Clinica/Http/Controllers/GestaoAcoesController.php` · `Modules/Clinica/Services/` · `resources/js/Pages/Gestao/Painel.tsx`

**Testado em:** `Modules/Clinica/Tests/Feature/GestaoDaClinicaContratoTest.php`

**Objetivo:** a clínica marca, atende, cobra, paga o profissional e responde ao paciente sem planilha ao lado.

**DoD:**
- consulta atendida cobra uma vez, mesmo com clique repetido, e desfazer cancela a cobrança;
- abertura de prontuário de qualquer profissão fica gravada em tabela só de inclusão;
- o repasse segue o que foi recebido: estorno desconta, receber de novo não dobra;
- o mesmo paciente aberto em duas janelas não perde o texto de nenhuma;
- cada função nasce desligada e a empresa liga em Gestão › Funções; desligada, a rota responde 404;
- tudo por `business_id`, provado na empresa 98 contra a 99;
- o sistema prepara o texto e a pessoa envia: nada sai sozinho para paciente, associado ou cliente.

**Casos:** `resources/js/Pages/Gestao/Painel.casos.md`.

## Histórico

- 2026-12-03 · v0.1.0 — criada com o PR C4 (ADR 0474): US-CLIN-001 a 006.
- 2026-12-03 · v0.2.0 — PR U2 (ADR 0479, proposta): US-CLIN-007, usabilidade da clínica.
- 2026-12-24 · v0.3.0 — US-CLIN-010, gestão da clínica.
