---
module: Clinica
purpose: "Clínica do profissional, indicada pelo paciente (PR C4 · ADR 0474): cada clínica é uma empresa que nasce no plano Grátis, pelo convite do paciente ou pelo \"Sou profissional\" do site; prontuário próprio com nota privada e registro do supervisionado; níveis de acesso por pessoa (papéis do Spatie); planos pagos de gestão \"em breve\", sem preço; painel de indicações da plataforma só com números."
migracao_ui: "n/a — módulo novo, nasce Inertia (sem Blade)"
contains:
  - "AgendaDaClinicaNoApp — as consultas da recepção em \"Minhas consultas\" do app do paciente (contrato FonteDeAgendaDoPortal do NucleoPaciente · ADR 0485 D4 · US-NP-015)"
  - "DataController — pacote clinica_module e as permissões dos 5 níveis; itens Hoje, Agenda e Equipe no grupo SAÚDE"
  - "InstallController — instalação 1-clique"
  - "CadastroProfissionalController + CriarClinica — \"Sou profissional\" e aceite do convite: empresa por NovaEmpresa (o mesmo caminho da associação), ficha da clínica, níveis, conselho pelo C3, paciente e compartilhamento — US-CLIN-001"
  - "ClinicaController + Atendimentos — Hoje, ficha do paciente, registrar e aceitar atendimento; nota privada só do autor; supervisionado pendente — US-CLIN-002/003"
  - "EquipeController + NiveisDaClinica + Membro — equipe e nível de cada pessoa (Responsável técnico, Profissional, Supervisionado, Recepção, Leitura) — US-CLIN-004"
  - "PlanosController + Interesse — recursos do plano de gestão \"em breve\" e lista de interesse, sem preço — US-CLIN-005"
  - "PlataformaController + IndicacoesDaPlataforma — convites, aceites e clínicas ativas, só números — US-CLIN-006"
  - "PacientesController + PacientesDaClinica — lista de pacientes com busca por nome, CPF ou telefone; só cadastro e agenda — US-CLIN-007 (PR U2)"
  - "ConsultasController + AgendaDaClinica + Consulta — agenda da recepção: marcar, cancelar com Desfazer — US-CLIN-007 (PR U2)"
  - "RascunhosDeAtendimento + Rascunho — rascunho do atendimento salvo sozinho, cifrado, só do autor — US-CLIN-007 (PR U2)"
  - "ClinicaAcesso — detector do espaço `clinica` (config/espacos.php); PacientesNaBusca — fonte da busca de pessoas (config/busca.php) — ADR 0479"
  - "RegistroProfissional + RegistroPeloConselho — porta para o conselho conferido do C3 (ConferenciaDoConselho); sem o C3, ninguém escreve"
  - "GestaoController — gestão da clínica em /clinica/gestao: as telas das funções que cada clínica liga (agenda, recebimento, repasse, convênio, material, privacidade) — US-CLIN-010"
  - "GestaoAcoesController — as gravações dessa gestão, uma ação por rota, com permissão e função ligada conferidas — US-CLIN-010"
  - "PortasDoPacienteController — páginas por link para o paciente: aceitar a vaga, responder a pesquisa e entrar na consulta por vídeo — US-CLIN-010"
  - "EstoqueClinicoController — telas de lote recolhido, livro de controlados, vacinas e temperatura; lista com paciente deixa registro de acesso — US-CLIN-011/012/013"
  - "EstoqueClinicoAcoesController — as gravações dessas telas: bloquear, lançar, contar, estornar, aplicar e anotar temperatura — US-CLIN-011/012/013"
not_contains:
  - "Envio ao SNGPC e ao sistema oficial de vacinação, livro aceito pela vigilância e cartão de vacina → fora do sistema; o controle daqui é interno"
  - "Convite, compartilhamento, leitura do dado do paciente e escrita no plano → Modules/NucleoPaciente (porta única entre empresas, ADR 0474 D3..D5)"
  - "Tela \"Meus profissionais\" do paciente → Modules/Associacoes (área do associado)"
  - "Regra do conselho → Modules/LinhaCuidado (ConferenciaDoConselho, C3 · ADR 0472)"
  - "Preço e cobrança do plano de gestão → depois do piloto (ADR 0474 D8)"
  - "Título da consulta, da guia e do repasse → Modules/Financeiro: a Clínica só PEDE pelas portas públicas CriaTituloAReceber, RecebeTituloDaOrigem e CancelaTituloDaOrigem; saldo, baixa e caixa são de lá"
  - "Menu do espaço e o recorte do ERP → app/Services/Espaco (config/espacos.php, ADR 0475/0479); busca de pessoas → app/Http/Controllers/Busca (contrato FonteDePessoas)"
owner: wagner
status: em construção
url_prefixes:
  - /clinica (Hoje; /clinica/pacientes e /clinica/pacientes/{id}; PUT /clinica/pacientes/{id}/rascunho; /clinica/consultas; /clinica/equipe; /clinica/{agenda|lembretes|financeiro|nfse} em breve; /clinica/interesse)
  - /cadastro/profissional (pública)
  - /convite/profissional/{token} (pública)
  - /clinica-plataforma/indicacoes (administrador do sistema)
---

# Modules/Clinica

## Por que existe

A [ADR 0474](../../decisions/0474-clinica-do-profissional-indicada-pelo-paciente.md) decidiu vender também
para o profissional usar na própria clínica, indicado pelo paciente, grátis até poder pagar. O prontuário
é da clínica (CFM), então a clínica é uma empresa própria.

## Fronteira

A clínica é dona do prontuário dela (atendimentos, nota privada), da equipe e dos níveis, e do interesse
nos planos. O que é do paciente (convite, autorização, o que ele liberou) é do NucleoPaciente; a clínica
lê o convite por `ConvitesProfissionais`, as autorizações por `Compartilhamentos::daClinica` e o que o
paciente liberou por `LeituraCompartilhada`, e escreve no plano só por `Compartilhamentos::escreverNoPlano`.
Exceção conhecida: o painel de indicações da plataforma (`IndicacoesDaPlataforma`) ainda lê
`np_convites_profissional` e `np_compartilhamentos` direto por `DB::table` — dívida a trocar por
serviço do NucleoPaciente.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md) · [SUPERFÍCIE](SUPERFICIE.md)