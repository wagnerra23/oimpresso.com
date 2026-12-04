---
module: TerapiaOcupacional
purpose: "Mede o que a Lei 15.176/2025 exige comprovar: trabalho, locomoção e autocuidado. Alimenta a parte funcional do laudo conjunto com série histórica, não com uma foto única. Planejado pela ADR 0461; lote 8 em construção em Modules/TerapiaOcupacional."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
  - "Prontuário de TO (perfil ocupacional, diagnóstico e prognóstico terapêutico-ocupacional) — ProntuarioController"
  - "Instrumentos funcionais: WHODAS 2.0 (12 e 36 itens), Barthel, Lawton"
  - "Diário de pacing (app do paciente) — PortalPacienteController"
  - "TelessaudePacingController — lado da TO do termo de telessaúde e da cota de pacing (US-TO-004/005)"
  - "Termo de telessaúde da Res. COFFITO 619/2025"
  - "Mapeamento CIF para a seção funcional do laudo"
  - "Instalação 1-clique, pacote e menu — InstallController, DataController"
  - "TelessaudePacingController — termo de telessaúde (Res. COFFITO 619/2025) e diário de pacing no app (US-TO-004/005 · ADR 0461)"
not_contains:
  - "IFBr-M oficial e cálculo da deficiência (só subsídio à equipe) → ServicoSocial"
  - "COPM e MIF copiadas sem licença"
  - "App do paciente: link + PIN, aparelhos, sessão e o contrato do cartão → Modules/NucleoPaciente (US-NP-014 · ADR 0485 D4); telas, consentimento e WhatsApp do app seguem em Modules/Fisio até a etapa 2. A TO só põe o cartão (CartaoDoPortal do núcleo) e a tela dela"
  - "Laudo conjunto → ServicoSocial (a seção funcional é lida pelo Model deste módulo)"
  - "Envio do lembrete de pacing por WhatsApp → Modules/Whatsapp (despacha o SendWhatsappMessageJob do dono)"
depends_on:
  - "LinhaCuidado"
  - "ServicoSocial (laudo conjunto)"
  - "NucleoPaciente (contrato do cartão do app do paciente)"
  - "Fisio (app)"
owner: W
status: ativo
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# TerapiaOcupacional

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Prontuário de TO (perfil ocupacional, diagnóstico e prognóstico terapêutico-ocupacional) — ProntuarioController
- Instrumentos funcionais: WHODAS 2.0 (12 e 36 itens), Barthel, Lawton
- Diário de pacing (app do paciente) — PortalPacienteController, TelessaudePacingController
- Termo de telessaúde da Res. COFFITO 619/2025
- Mapeamento CIF para a seção funcional do laudo
- Instalação 1-clique, pacote e menu — InstallController, DataController

## Não contém

- IFBr-M oficial e cálculo da deficiência (só subsídio à equipe) → ServicoSocial
- COPM e MIF copiadas sem licença
- App do paciente (portal, PIN, consentimento, WhatsApp) → Modules/Fisio; a TO só põe o cartão e a tela dela
- Laudo conjunto → ServicoSocial (a seção funcional é lida pelo Model deste módulo)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Models e serviços de outro módulo que este módulo usa

Só estes, e só para ler (nenhuma escrita em tabela alheia):

| Dono | Model / serviço | Para quê |
|---|---|---|
| LinhaCuidado | `Modules\LinhaCuidado\Entities\Plano` | o plano de cuidado do paciente (alcance e paciente do prontuário) |
| LinhaCuidado | `Modules\LinhaCuidado\Entities\Membro` | quem é terapeuta ocupacional ativo na equipe e o CREFITO dele (registro e UF) |
| LinhaCuidado | `Modules\LinhaCuidado\Services\LinhaCuidadoAcesso::pacoteAtivo` | o TerapiaOcupacional só abre com o pacote do LinhaCuidado ativo |
| LinhaCuidado | `Modules\LinhaCuidado\Services\PacientesDaLinha` | nome do paciente (o LinhaCuidado lê pelo Model do Fisio, dono do cadastro) |
| Fisio | `Modules\Fisio\Contracts\CartaoDoPortal` (implementado por `CartaoDiarioDePacing`, registrado em `fisio.portal_extensoes`) | o cartão do diário no app do paciente (US-TO-004) |
| Fisio | `Modules\Fisio\Services\PortalTokenService`, `SessaoDoPortal`, `Consentimentos` e `Modules\Fisio\Entities\Patient` | os mesmos portões do app (token, PIN, consentimento de teleatendimento) e o paciente do link |
| Fisio | `Modules\Fisio\Services\Whatsapp\EnvioWhatsappFisio` | dia da clínica e as regras de WhatsApp do app (canal, autorização, telefone, ritmo de envio) para o aviso de pico seguido de queda |
| Whatsapp | `Modules\Whatsapp\Jobs\SendWhatsappMessageJob` | enfileirar o aviso ao paciente (o mesmo job que o Fisio usa) |

As tabelas `to_*` guardam `plano_id` e `paciente_id` sem FK para `lc_planos` nem para o paciente (ADR 0461 D5).

## O que este módulo expõe a outro módulo

| Quem lê | Serviço deste módulo | Para quê |
|---|---|---|
| ServicoSocial (laudo conjunto, US-SS-003) | `Modules\TerapiaOcupacional\Services\SecaoFuncionalDoLaudo::resumo` | a seção `terapeuta_ocupacional` pré-preenchida com a série dos instrumentos e os códigos CIF (forma do contrato `FonteDaSecao`). Lida por `Modules/ServicoSocial/Services/Fontes/FonteTerapiaOcupacional.php` (US-TO-011) |

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
