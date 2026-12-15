---
id: requisitos-jana-runbook-conectar-modulo
slug: jana-runbook-conectar-modulo
title: "Jana — Como conectar um módulo ao núcleo"
type: runbook
module: Jana
owner: W
status: ativo
date: "2026-12-14"
last_validated: "2026-12-14"
related_adrs:
  - 0093-multi-tenant-isolation-tier-0
  - 0500-motor-de-decisao-muda-da-forja-para-a-jana
  - 0501-jana-modulo-nucleo-todo-modulo-se-conecta
preconditions:
  - "O módulo já guarda as configurações dele em algum lugar, por empresa"
steps:
  - "Criar a classe que implementa App\\Contracts\\Jana\\ModuloConectado"
  - "Marcar a classe com a etiqueta no ServiceProvider do módulo"
  - "Tirar o módulo da lista do que falta e testar"
---

# Como conectar um módulo à Jana

A Jana é o núcleo (ADR 0501). O módulo entrega; a Jana mostra, confere, pergunta e registra. **Quem guarda o
dado é sempre o módulo.**

## 1. Os cinco encaixes

| Encaixe | Para quê | Contrato | Situação |
|---|---|---|---|
| **Configurar** | A pessoa ajusta o módulo pela Jana | `App\Contracts\Jana\ModuloConectado` | Pronto, obrigatório |
| **Avisar** | O módulo conta o que pede atenção | `App\Contracts\Motor\SinaisDoModulo` | Pronto, 7 módulos usam |
| **Fazer** | O sim do dono executa algo no módulo | `AcaoExecutavel`, hoje dentro do motor | Vira contrato do núcleo na mudança do motor |
| **Responder** | A conversa lê dados do módulo | `FerramentaDeLeitura`, hoje dentro do motor | Idem |
| **Abrir ao lado** | Um registro do módulo abre junto da conversa | `App\Contracts\Jana\FichaAoLado` | Pronto, título, cliente, venda, OS, produto e caixa usam |

Só o primeiro é obrigatório. Os outros entram quando o módulo tem o que avisar, fazer, responder ou mostrar.

## 2. Conectar

Exemplo pronto: `Modules/Manufacturing/Services/Jana/FabricacaoNaJana.php`.

1. Crie `Modules/<Modulo>/Services/Jana/<Nome>NaJana.php` implementando `ModuloConectado`.
   - `modulo()`: o nome da pasta em `Modules/`. `nome()`: como a pessoa chama o módulo.
   - `podeConfigurar()`: a mesma conferência da tela de configurações do módulo, com pacote e permissão.
   - `ajustes()`: lê de onde o módulo já guarda. Use as mesmas palavras da tela dele.
   - `salvar()`: muda só aquele ajuste, só naquela empresa, no mesmo lugar.
   - `telaCompleta()`: o endereço da tela, quando há algo que não é ajuste simples (modelo de texto, lista).
2. No `register()` do ServiceProvider do módulo:

```php
$this->app->tag([\Modules\X\Services\Jana\XNaJana::class], \App\Contracts\Jana\ModuloConectado::TAG);
```

3. Tire o módulo de `JANA_FALTA_CONECTAR` em `Modules/Jana/Tests/Feature/ModulosConectadosTest.php`.
4. Teste no módulo: lê o que está gravado; salvar não muda os outros ajustes nem outra empresa (98 × 99);
   quem não tem a permissão não vê.

Módulo sem configuração nenhuma também se conecta: `ajustes()` devolve lista vazia.

## 3. Tipos de ajuste

| Tipo | Uso |
|---|---|
| `Ajuste::liga` | Ligado ou desligado |
| `Ajuste::numero` | Inteiro com mínimo e máximo |
| `Ajuste::texto` | Texto curto com tamanho máximo |
| `Ajuste::escolha` | Uma opção de uma lista |

`pedeConfirmacao: true` quando a mudança altera preço, valor, estoque ou algo que sai da empresa. A frase de
`ajuda` é o que a pessoa lê antes de dizer sim.

## 4. O que não fazer

- Importar `Modules\Jana` no módulo, ou o módulo na Jana.
- Guardar cópia da configuração na Jana.
- Entregar senha, chave de acesso ou certificado como ajuste. Isso fica na tela do módulo.
- Usar sessão ou `auth()` para descobrir a empresa: ela chega em `$businessId`.
- Esconder no navegador o que a pessoa não pode ver. `podeConfigurar()` decide no servidor.

## 5. Ordem sugerida para os que faltam

1. Financeiro, Produção e Whatsapp: já avisam o motor e são os mais usados nos cartões.
2. Compras, Crm, NfeBrasil, Fiscal, Repair, OficinaAuto, Ponto, ComunicacaoVisual e RecurringBilling.
3. Os outros, quando alguém mexer neles.

## 6. Um dono para cada função

Lido no código em 2026-12-14, sem rodar. "Juntar" é trabalho a fazer, não feito.

| Função | Onde existe hoje | Situação |
|---|---|---|
| **Memória** | `copiloto_memoria_facts` (a Jana tira da conversa) e `forja_motor_memoria` (regras, pessoas e pendências do dono) | **Juntada** em 2026-12-14 (#12405): na conversa, o que o dono disse vale; o que a IA tirou é palpite até ele confirmar |
| **Conversa** | `jana_conversas` e `jana_mensagens` | **Juntada** em 2026-12-14 (UC-MOTOR-417): a pergunta ao motor entra na conversa da pessoa com a Jana. `forja_motor_conversas` ficou só com as antigas, já copiadas |
| **Fila do sim** | `/ia/acoes` (`jana_acao_aprovacoes`) e os cartões (`forja_motor_tarefas`) | **Repetida.** Ficam os cartões |
| **Cobrança** | Régua do Financeiro e cartão do motor | **Repetida.** O motor espera 48 h depois da régua; a régua não olha o que o motor enviou |
| **NFS-e** | `NFSe` e `NfeBrasil` emitem na mesma tabela | **Repetida.** Já decidido: fica no NfeBrasil |
| **Base de conhecimento** | `Essentials` e `KB` | **Repetida.** Decidir se a do Essentials sai |
| **Lembrete** | `essentials_reminders`, `whatsapp_reminders`, rotinas do motor | Parecida. A Jana mostra todos; cada um continua no dono |
| **Tarefa** | `essentials_to_dos` (equipe da empresa), `forja_motor_tarefas` (decisão do dono), `forja_motor_trabalhos` (trabalho longo da Jana), `mcp_tasks` (time que desenvolve o oimpresso) | Finalidades diferentes com o mesmo nome. Na tela, "Tarefas" da Jana não inclui `mcp_tasks` |
| **Memória do cliente** | `customer_memory` no Whatsapp | Outra finalidade: o que se sabe de quem é atendido |
| **Documentos do time** | `mcp_memory_documents` | Outra finalidade: conhecimento do projeto, fica na Forja |

Antes de conectar um módulo, confira nesta tabela se a função já tem dono. Função nova entra aqui.

## 5. Abrir ao lado

Exemplo pronto: `Modules/Financeiro/Services/Jana/TituloAoLado.php`. O que é do núcleo mora em `app/Services/Jana/`, como `ClienteAoLado` e `VendaAoLado`.

1. Crie `Modules/<Modulo>/Services/Jana/<Registro>AoLado.php` implementando `FichaAoLado`.
   - `tipo()`: nome curto em minúsculas, que vira o endereço. Ex.: `titulo`.
   - `ficha()`: filtra por `$businessId` na consulta e usa a mesma regra de permissão da tela. O que não
     existe, é de outra empresa ou a pessoa não pode ver devolve `null`, sem explicar qual.
   - Campos já escritos para ler (data, valor em reais). Só leitura: mudar é na tela, pelo `href`.
2. Marque a classe com `\App\Contracts\Jana\FichaAoLado::TAG` no ServiceProvider do módulo.
3. Para um cartão oferecer o registro, inclua-o em `TelaDoCartao::ligadas()`.
4. Teste: o que aparece, outra empresa (98 × 99) e pessoa sem permissão.
