---
module: Psicologia
purpose: "Prontuário psicológico com sigilo em dois níveis: um registro privado que só o psicólogo autor (e quem ele autorizar) lê, mais uma evolução para a equipe que ele mesmo publica. Planejado pela ADR 0461; lote 3 em construção em Modules/Psicologia."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
  - "Perfil CRP do psicólogo e painel dos casos dele (PainelController)"
  - "Prontuário do paciente com os dois níveis de sigilo (PacienteController)"
  - "Registro privado (Res. CFP 001/2009), cifrado com chave da empresa, sem exclusão e com guarda de 5 anos (RegistrosController)"
  - "Exportação do prontuário ao paciente (ExportacaoController)"
  - "Autorização do autor para outro psicólogo ler os registros dele de um paciente (AutorizacoesController)"
  - "Evolução para a equipe, escrita e publicada pelo psicólogo (EvolucoesController)"
  - "Log de todo acesso ao prontuário psicológico, inclusive tentativa negada"
  - "Escalas PHQ-9, GAD-7 e PCS com alerta restrito (EscalasController; HADS e escala de sono desligados na chave; licença obtida em 2026-12-08, ligar é PR na chave)"
  - "Documentos da Res. CFP 06/2019 assinados com ICP-Brasil (DocumentosController; declaração sem sintoma nem CID, atestado, relatório e relatório multiprofissional)"
  - "Grupos terapêuticos com registro individual"
not_contains:
  - "Testes psicológicos restritos do SATEPSI (ex.: BDI-II)"
  - "Resumo gerado automaticamente a partir do registro privado"
  - "Plano, equipe e instrumentos comuns → LinhaCuidado"
  - "Laudo biopsicossocial conjunto → ServicoSocial (o bloco psicológico entra como seção)"
depends_on:
  - "LinhaCuidado"
owner: W
status: ativo
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Psicologia

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Perfil CRP do psicólogo e painel dos casos dele (`PainelController`)
- Prontuário do paciente com os dois níveis de sigilo (`PacienteController`)
- Registro privado (Res. CFP 001/2009), cifrado com chave da empresa, sem exclusão e com guarda de 5 anos (`RegistrosController`)
- Exportação do prontuário ao paciente (`ExportacaoController`)
- Autorização do autor para outro psicólogo ler os registros dele de um paciente (`AutorizacoesController`)
- Evolução para a equipe, escrita e publicada pelo psicólogo (`EvolucoesController`)
- Log de todo acesso ao prontuário psicológico, inclusive tentativa negada
- Escalas PHQ-9, GAD-7 e PCS com alerta restrito (EscalasController; HADS e escala de sono desligados na chave; licença obtida em 2026-12-08, ligar é PR na chave)
- Documentos da Res. CFP 06/2019 assinados com ICP-Brasil (`DocumentosController`; declaração sem sintoma nem CID, atestado, relatório e relatório multiprofissional)
- Grupos terapêuticos com registro individual

## Não contém

- Testes psicológicos restritos do SATEPSI (ex.: BDI-II)
- Resumo gerado automaticamente a partir do registro privado
- Plano, equipe e instrumentos comuns → LinhaCuidado
- Laudo biopsicossocial conjunto → ServicoSocial (o bloco psicológico entra como seção)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo: o registro privado só é lido por `PsicologiaAcesso::registrosVisiveis()`, que olha o perfil CRP de quem pede (autor ou autorizado), nunca o papel. Nem o dono da empresa nem o superadmin passam.
- Para a equipe sai só o que o psicólogo publicar: o LinhaCuidado lê a evolução pelo Model dono, `Evolucao::publicadasDoPlano()` (US-LC-006).
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Leituras de outros módulos (declaradas)

Nenhuma leitura de tabela de outro módulo. O que o Psicologia usa de fora, e por onde:

| O quê | Dono | Por onde | Onde no código |
|---|---|---|---|
| Plano do paciente e a equipe (o psicólogo é membro com papel `psicologo`) | Modules/LinhaCuidado | Models `Modules\LinhaCuidado\Entities\Plano` e `Membro` (escopo `ativos`), com o escopo de empresa do próprio Model | `Modules/Psicologia/Services/PsicologiaAcesso.php` · `Modules/Psicologia/Http/Controllers/PainelController.php` |
| Nome do paciente comum | Modules/Fisio (o portal do Fisio é o app do paciente, ADR 0461 D5) | Model `Modules\Fisio\Entities\Patient` e a relação `contact` | `Modules/Psicologia/Services/PacientesDoPsicologo.php` (porta única) |
| Usuário do psicólogo e nome no histórico | núcleo (`App\User`) | Model do núcleo | `Modules/Psicologia/Entities/Psicologo.php` · `Http/Controllers/PacienteController.php` |
| Pacote e permissão | núcleo (`App\Utils\ModuleUtil`) | serviço do núcleo | `Modules/Psicologia/Services/PsicologiaAcesso.php` |

`psi_registros.plano_id`, `psi_registros.paciente_id` e os mesmos campos de `psi_evolucoes` não têm FK para tabela de outro módulo.

## O que outros módulos leem daqui

| O quê | Quem lê | Por onde |
|---|---|---|
| Evolução publicada para a equipe | LinhaCuidado (US-LC-005/006) | `Modules\Psicologia\Entities\Evolucao::publicadasDoPlano(int $planoId)` |

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)