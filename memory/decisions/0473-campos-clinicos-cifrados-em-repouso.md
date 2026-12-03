---
slug: 0473-campos-clinicos-cifrados-em-repouso
number: 473
title: "Texto clínico cifrado em repouso pela APP_KEY, sem reescrever o legado imutável"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: null
quarter: 2026-Q4
tags: [lgpd, saude, criptografia, linha-de-cuidado, seguranca, vivafibro]
supersedes: []
superseded_by: []
related:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0476-vivafibro-cobranca-teste-gratis-e-somente-leitura
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "rotação da APP_KEY (exige APP_PREVIOUS_KEYS antes de trocar)"
  - "busca por texto livre em prontuário virar requisito"
  - "[W] decidir o destino das linhas legadas travadas por trigger"
---

# ADR 0473 — Texto clínico cifrado em repouso

## Contexto

O plano de comercialização (PR C1) exige que o dado de saúde da linha de cuidado não fique em texto
puro no banco. A Psicologia já cifra o registro privado com chave por empresa
(`CifradoPorEmpresa`) e o Serviço Social cifra o sigiloso. Os demais textos livres de prontuário
(Medicina SOAP, evoluções, laudos, queixa principal) estavam em texto puro. As tabelas têm
**trigger de imutabilidade** (registro assinado não se altera), então reescrever o legado em massa
esbarraria na lei do prontuário e na proibição de remover trigger.

## Decisão

1. Cast `App\Casts\CifradoEmRepouso` (AES-256-CBC + MAC do Laravel, APP_KEY) nos campos do catálogo
   único `App\Support\Clinico\CamposCifrados` — hoje 14 campos em 10 Models (Medicina, Psicologia,
   Nutrição, TO, Serviço Social, Educação Física, Fisio). Número e código (dor 0-10, Borg, CID)
   ficam de fora: são agregados e filtrados pelo banco.
2. **Migração segura:** o cast grava sempre cifrado e lê o cifrado **e** o texto puro legado. Nada é
   reescrito no deploy. `php artisan clinico:cifrar-legado` conta (sem `--aplicar`) e cifra o legado
   onde o banco deixa; a linha que o trigger recusa fica como está e é contada como "travada". Nenhum
   trigger é removido. O destino do legado travado é decisão de [W] (risco residual no RIPD).
3. Duas colunas `VARCHAR` curtas (`psi_evolucoes.texto`, `ef_ajustes_dose.nota`) viram `TEXT`
   (só alarga, MySQL) porque o cifrado ocupa ~2,5x. O limite do que se digita segue na validação.
4. Valor que parece cifrado e não abre lança erro: nunca mostra lixo como prontuário.

## Consequências

- A APP_KEY passa a proteger prontuário: trocar a chave exige `APP_PREVIOUS_KEYS` com a antiga.
  O `.env` não entra no zip do backup; a APP_KEY fica no Vaultwarden (RUNBOOK-backup-restauracao §2).
- `LIKE`/ordenação por esses campos deixam de funcionar (não havia uso; conferido por grep).
- Teste: C1-09 (`tests/Feature/VivaFibro/DadoClinicoCifradoContratoTest.php`).
