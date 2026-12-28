---
title: "RUNBOOK: Gestao/Painel (gestão da clínica, da fisioterapia, da associação, da captação e do escritório)"
module: Clinica
tela: Gestao/Painel
owner: W
status: ativo
last_validated: "2026-12-24"
preconditions:
  - "Migrations de 2026_12_24_3000xx a 2026_12_24_3002xx aplicadas (só criam tabela ou coluna nova)"
  - "Pacote da área na empresa e a permissão da área no papel da pessoa"
steps:
  - "Abrir Gestão no menu da área; com tudo desligado aparecem só as telas de leitura"
  - "Em Funções, ligar uma função por vez, ler o que ela faz e gravar"
  - "Conferir o caso da função em resources/js/Pages/Gestao/Painel.casos.md com dado inventado"
  - "Desligar de novo: a tela some e o que foi gravado continua guardado"
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# RUNBOOK: Gestao/Painel

Uma tela só, montada no servidor por `App\Support\Telas\TelaDeGestao`. Não há protótipo Cowork: a forma vem do PT-01 e do PT-02.

## Onde fica cada coisa

| Área | Endereço | Funções | Rotina do dia |
|---|---|---|---|
| Clínica | `/clinica/gestao` | `config/clinica.funcoes` | não tem |
| Fisioterapia | `/fisio/gestao` | `config/fisio.funcoes` | não tem |
| Associações | `/associacoes/gestao` | `config/associacoes.funcoes` | `associacoes:acertar`, 01:40 |
| Captação | `/captacao/gestao` | `config/captacao.funcoes` | não tem |
| Escritório | `/juridico/escritorio/gestao` | `config/juridico.funcoes` | `juridico:escritorio`, 06:40 |

## Quando algo dá errado

- **404 numa tela de gestão:** a função está desligada para a empresa, ou o registro é de outra empresa.
- **403:** falta a permissão. No escritório, dinheiro, equipe e funções pedem `juridico.gestor`.
- **"O Diário não respondeu":** nada se perde. A marca do último dia não avança e a próxima busca traz o que faltou.
- **"A consulta ao tribunal ainda não foi configurada":** falta `DATAJUD_CHAVE` no ambiente. A chave e o termo de uso são do CNJ e quem aceita é o dono do sistema.
- **Voltar atrás:** desligar a função. Nenhuma migration altera dado gravado.
