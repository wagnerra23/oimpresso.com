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

## Lote recolhido, controlados e vacinas

| Tela | Quem abre | O que grava |
|---|---|---|
| `/clinica/gestao/lotes` | responsável técnico | bloqueio e liberação do lote |
| `/clinica/gestao/lotes/{id}/pacientes` | `clinica.lote.pacientes`, ou a recepção se a clínica ligar o ajuste | quem já foi avisado |
| `/clinica/gestao/controlados` | responsável técnico e profissional | uso e perda; entrada, contagem e estorno só o responsável |
| `/clinica/gestao/vacinas` | responsável técnico e profissional | dose, descarte e temperatura; cadastro, entrada e estorno só o responsável |

**O que não faz.** É controle interno. Não envia ao SNGPC. Não envia ao sistema oficial de vacinação. Não emite cartão de vacina, balanço nem termo de abertura. Não substitui o livro aceito pela vigilância local nem o responsável técnico. Não confere prescrição, idade, intervalo entre doses nem a bula.

**Normas usadas para escolher os campos** (lidas em 2026-12-28):

| Norma | O que orientou |
|---|---|
| [Portaria SVS/MS 344/1998](https://bvsms.saude.gov.br/bvs/saudelegis/svs/1998/prt0344_12_05_1998_rep.html), arts. 62 a 67 e Anexo XVIII | escriturar entradas, saídas e perdas em ordem, sem rasura; colunas da folha do livro |
| RDC Anvisa 22/2014, art. 3º, citada no [Ofício Anvisa de 2024](https://www.cofen.gov.br/wp-content/uploads/2024/10/Oficio-ANVISA.pdf) | SNGPC obrigatório para farmácia e drogaria privada |
| [RDC Anvisa 197/2017](https://bvsms.saude.gov.br/bvs/saudelegis/anvisa/2017/rdc0197_26_12_2017.pdf), arts. 7, 11, 14, 15 e 16 | temperatura máxima e mínima todo dia; vacina, dose, data, lote, fabricante, vacinador e próxima dose |

**Dúvidas para o responsável técnico, antes de ligar numa clínica:**
- As normas acima continuam com este texto?
- A vigilância local aceita livro informatizado? O art. 63 da Portaria 344 pede aprovação.
- A clínica está mesmo fora do SNGPC?
- Qual a faixa de cada vacina na bula? O padrão da geladeira é de 2 a 8 °C.
- Quantas leituras por dia? O manual da rede de frio do Ministério da Saúde recomenda no mínimo duas. O sistema aceita várias e cobra uma.
- Quem pode aplicar e registrar? Enfermagem ainda não está nas profissões da clínica.
- A segunda pessoa na perda é proposta nossa, não exigência que tenhamos lido em norma.

## Quando algo dá errado

- **404 numa tela de gestão:** a função está desligada para a empresa, ou o registro é de outra empresa.
- **403:** falta a permissão. No escritório, dinheiro, equipe e funções pedem `juridico.gestor`.
- **"O Diário não respondeu":** nada se perde. A marca do último dia não avança e a próxima busca traz o que faltou.
- **"A consulta ao tribunal ainda não foi configurada":** falta `DATAJUD_CHAVE` no ambiente. A chave e o termo de uso são do CNJ e quem aceita é o dono do sistema.
- **Voltar atrás:** desligar a função. Nenhuma migration altera dado gravado.
