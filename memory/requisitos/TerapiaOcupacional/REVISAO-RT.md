---
id: requisitos-terapiaocupacional-revisao-rt
module: TerapiaOcupacional
type: reference
status: aguardando-revisao
updated_at: "2026-12-02"
owner: W
related_us: [US-TO-002, US-TO-003, US-TO-004, US-TO-005]
---

# Revisão da responsável técnica — TerapiaOcupacional

> **Para quem:** a terapeuta ocupacional responsável técnica do VivaFibro.
> **O que fazer:** marcar cada linha como conferida ou escrever o ajuste. Quando terminar, devolva este arquivo (ou um print) para o Wagner; o próximo PR aplica os ajustes no `CatalogoFuncional.php` e muda o `status` acima para `revisado`.
> **Por que:** o mapa item → CIF alimenta a seção funcional do laudo conjunto (Lei 15.176/2025). O software só fornece evidência: não qualifica a CIF, não calcula deficiência e não emite IFBr-M.

## 1. Mapa item → CIF (US-TO-003)

Fonte do código: `Modules/TerapiaOcupacional/Services/Instrumentos/CatalogoFuncional.php`. Itens marcados como de conferência mais delicada: **D3.4** (`d230`, "ficar sozinho alguns dias"), **D6.2** e **D6.3** (`e460`, barreiras e dignidade — fatores ambientais) e **D6.5** (`b152`, função do corpo).

### WHODAS 2.0 (36 itens)

| Item | Domínio | CIF proposto | Título CIF | Conferido? | Ajuste |
|---|---|---|---|---|---|
| D1.1 | D1 Cognição | `d160` | Concentrar a atenção | [ ] | |
| D1.2 | D1 Cognição | `b144` | Funções da memória | [ ] | |
| D1.3 | D1 Cognição | `d175` | Resolver problemas | [ ] | |
| D1.4 | D1 Cognição | `d155` | Adquirir habilidades | [ ] | |
| D1.5 | D1 Cognição | `d310` | Comunicar e receber mensagens orais | [ ] | |
| D1.6 | D1 Cognição | `d350` | Conversação | [ ] | |
| D2.1 | D2 Mobilidade | `d4154` | Permanecer em pé | [ ] | |
| D2.2 | D2 Mobilidade | `d4104` | Pôr-se em pé | [ ] | |
| D2.3 | D2 Mobilidade | `d4600` | Deslocar-se dentro de casa | [ ] | |
| D2.4 | D2 Mobilidade | `d4602` | Deslocar-se fora de casa | [ ] | |
| D2.5 | D2 Mobilidade | `d4501` | Andar distâncias longas | [ ] | |
| D3.1 | D3 Autocuidado | `d5101` | Lavar todo o corpo | [ ] | |
| D3.2 | D3 Autocuidado | `d540` | Vestir-se | [ ] | |
| D3.3 | D3 Autocuidado | `d550` | Comer | [ ] | |
| D3.4 | D3 Autocuidado | `d230` | Realizar a rotina diária | [ ] | |
| D4.1 | D4 Relações interpessoais | `d730` | Relacionar-se com estranhos | [ ] | |
| D4.2 | D4 Relações interpessoais | `d7500` | Relacionamentos informais com amigos | [ ] | |
| D4.3 | D4 Relações interpessoais | `d760` | Relações familiares | [ ] | |
| D4.4 | D4 Relações interpessoais | `d7200` | Estabelecer relacionamentos | [ ] | |
| D4.5 | D4 Relações interpessoais | `d7702` | Relações sexuais | [ ] | |
| D5.1 | D5 Atividades de vida | `d640` | Realizar as tarefas domésticas | [ ] | |
| D5.2 | D5 Atividades de vida | `d640` | Realizar as tarefas domésticas | [ ] | |
| D5.3 | D5 Atividades de vida | `d640` | Realizar as tarefas domésticas | [ ] | |
| D5.4 | D5 Atividades de vida | `d640` | Realizar as tarefas domésticas | [ ] | |
| D5.5 (só quem trabalha) | D5 Atividades de vida | `d850` | Trabalho remunerado | [ ] | |
| D5.6 (só quem trabalha) | D5 Atividades de vida | `d850` | Trabalho remunerado | [ ] | |
| D5.7 (só quem trabalha) | D5 Atividades de vida | `d850` | Trabalho remunerado | [ ] | |
| D5.8 (só quem trabalha) | D5 Atividades de vida | `d850` | Trabalho remunerado | [ ] | |
| D6.1 | D6 Participação | `d910` | Vida comunitária | [ ] | |
| D6.2 | D6 Participação | `e460` | Atitudes sociais | [ ] | |
| D6.3 | D6 Participação | `e460` | Atitudes sociais | [ ] | |
| D6.4 | D6 Participação | `d570` | Cuidar da própria saúde | [ ] | |
| D6.5 | D6 Participação | `b152` | Funções emocionais | [ ] | |
| D6.6 | D6 Participação | `d870` | Autossuficiência econômica | [ ] | |
| D6.7 | D6 Participação | `d760` | Relações familiares | [ ] | |
| D6.8 | D6 Participação | `d920` | Recreação e lazer | [ ] | |

### Índice de Barthel

| Item | Domínio | CIF proposto | Título CIF | Conferido? | Ajuste |
|---|---|---|---|---|---|
| Alimentação | AVD | `d550` | Comer | [ ] | |
| Banho | AVD | `d5101` | Lavar todo o corpo | [ ] | |
| Higiene pessoal | AVD | `d520` | Cuidar de partes do corpo | [ ] | |
| Vestir-se | AVD | `d540` | Vestir-se | [ ] | |
| Controle intestinal | AVD | `b525` | Funções de defecação | [ ] | |
| Controle vesical | AVD | `b620` | Funções urinárias | [ ] | |
| Uso do sanitário | AVD | `d530` | Cuidados relacionados à excreção | [ ] | |
| Transferência cadeira-cama | AVD | `d420` | Transferir a própria posição | [ ] | |
| Mobilidade | AVD | `d450` | Andar | [ ] | |
| Escadas | AVD | `d4551` | Subir e descer escadas | [ ] | |

### Escala de Lawton

| Item | Domínio | CIF proposto | Título CIF | Conferido? | Ajuste |
|---|---|---|---|---|---|
| Usar o telefone | AIVD | `d3600` | Usar dispositivos de telecomunicação | [ ] | |
| Fazer compras | AIVD | `d6200` | Fazer compras | [ ] | |
| Preparar refeições | AIVD | `d630` | Preparar refeições | [ ] | |
| Cuidar da casa | AIVD | `d640` | Realizar as tarefas domésticas | [ ] | |
| Lavar a roupa | AIVD | `d6400` | Lavar e secar roupas | [ ] | |
| Usar transporte | AIVD | `d470` | Usar transporte | [ ] | |
| Tomar os medicamentos | AIVD | `d5702` | Manter a própria saúde (medicação) | [ ] | |
| Cuidar das finanças | AIVD | `d860` | Transações econômicas básicas | [ ] | |

### WHODAS 2.0 (12 itens) — equivalência com o de 36

| Item | Equivale a | CIF | Conferido? |
|---|---|---|---|
| S1 | D2.1 | `d4154` | [ ] |
| S2 | D5.1 | `d640` | [ ] |
| S3 | D1.4 | `d155` | [ ] |
| S4 | D6.1 | `d910` | [ ] |
| S5 | D6.5 | `b152` | [ ] |
| S6 | D1.1 | `d160` | [ ] |
| S7 | D2.5 | `d4501` | [ ] |
| S8 | D3.1 | `d5101` | [ ] |
| S9 | D3.2 | `d540` | [ ] |
| S10 | D4.1 | `d730` | [ ] |
| S11 | D4.2 | `d7500` | [ ] |
| S12 | D5.5 | `d850` | [ ] |


- [ ] Títulos CIF: o catálogo usa títulos curtos. A licença da OMS (CC BY-ND 3.0 IGO) não permite adaptar; trocar cada título pelo oficial da CIF em português e indicar a edição usada.

## 2. Pontuação (US-TO-002)

- [ ] WHODAS 2.0: pontuação **simples** do manual (soma dos itens de 1 a 5); o percentual mostrado é transformação linear da faixa, não o escore IRT da OMS.
- [ ] WHODAS 36: D5.5 a D5.8 só para quem trabalha ou estuda.
- [ ] Barthel: valores por item (0/5/10/15) e total de 0 a 100.
- [ ] Lawton: versão original de 8 itens, 0 ou 1 cada, total de 0 a 8 (Lawton e Brody 1969). Se a equipe usa a versão brasileira de 9 itens (1 a 3), indicar aqui.

## 3. Termo de telessaúde (US-TO-005)

- [ ] Texto-modelo em `Modules/TerapiaOcupacional/Config/config.php` (`termo_telessaude.texto`), com base na Res. COFFITO nº 619/2025 (art. 1º, I a IV; art. 3º a 5º) e na LGPD. Também passa pelo jurídico.

## 4. Pacing (US-TO-004)

- [ ] Bloco de atividade de 30 min e cota diária em blocos.
- [ ] Regra do alerta: pico = blocos do dia acima da cota × 1,5; queda = no dia seguinte, energia cai 3 pontos ou dor sobe 3 (escala 0 a 10). É sinal para conversar, não diagnóstico.
- [ ] Texto do aviso pelo WhatsApp (`DiarioDePacing::mensagem`).